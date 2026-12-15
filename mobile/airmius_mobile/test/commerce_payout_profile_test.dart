import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/commerce_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _PayoutServer extends AirmiusApiTransport {
  final saved = <Map<String, dynamic>>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path.endsWith('/payout-profile')) {
      saved.add(request.body!);
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'payout_profile': {
            'account_holder': 'Shop QA',
            'paypal_email': 'shop@airmius.test',
            'country_code': 'FR',
            'beneficial_owner_confirmed': true,
            'terms_version': 'old',
          },
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'T30-15 personal payout requires fresh confirmations and sends tax status',
    (tester) async {
      final server = _PayoutServer();
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: server,
        tokenStore: AirmiusMemoryTokenStore(),
      );
      addTearDown(services.authState.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: const MaterialApp(
              locale: Locale('de'),
              supportedLocales: [Locale('de')],
              localizationsDelegates: GlobalMaterialLocalizations.delegates,
              home: CommerceCenterScreen(initialSection: 'payouts'),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder finder) async {
        await tester.ensureVisible(finder);
        await tester.pumpAndSettle();
        await tester.tap(finder);
        await tester.pumpAndSettle();
      }

      Finder item(String key) => find.byKey(ValueKey('payout-$key'));
      await tap(find.text('Auszahlungsdaten').last);
      expect(tester.widget<CheckboxListTile>(item('owner')).value, isFalse);
      expect(tester.widget<CheckboxListTile>(item('terms')).value, isFalse);
      await tester.enterText(item('country'), 'de');
      await tap(item('tax-status'));
      await tap(find.text('Private gelegentliche Verkäufe').last);
      await tap(item('owner'));
      expect(tester.widget<FilledButton>(item('save')).onPressed, isNull);
      expect(server.saved, isEmpty);
      await tap(item('terms'));
      await tap(item('save'));
      expect(
        server.saved.single,
        containsPair('tax_status', 'private_occasional'),
      );
      expect(server.saved.single, containsPair('country_code', 'DE'));
      expect(
        server.saved.single,
        containsPair('beneficial_owner_confirmed', true),
      );
      expect(server.saved.single, containsPair('payout_terms_accepted', true));
      expect(
        server.saved.single,
        containsPair('paypal_email', 'shop@airmius.test'),
      );
      expect(tester.takeException(), isNull);
    },
  );
}
