import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/subscription_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _PlanServer extends AirmiusApiTransport {
  final saved = <Map<String, dynamic>>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    Object data = <String, dynamic>{};
    if (request.path.endsWith('/subscription-plans')) {
      data = [
        {
          'id': 42,
          'target_actor': 'verein',
          'name': 'QA Team',
          'monthly_price_cents': 1200,
          'yearly_price_cents': 12000,
          'is_active': true,
          'currency': 'EUR',
        },
      ];
    } else if (request.path.contains('/clubs')) {
      data = [
        {'id': 21, 'name': 'Anderer Verein', 'can_edit_subscriptions': true},
        {'id': 31, 'name': 'Mein Verein', 'can_edit_subscriptions': true},
      ];
    } else if (request.path.endsWith('/subscription-plans/42/checkout')) {
      saved.add(request.body!);
      data = {
        'id': 57,
        'amount_cents': 11850,
        'currency': 'EUR',
        'payment_reference': 'QA-TRANSFER',
        'payment_action': {'type': 'bank_transfer'},
      };
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  testWidgets('T31 club coupon and annual interval need fresh acceptance', (
    tester,
  ) async {
    final server = _PlanServer();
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
            home: SubscriptionCenterScreen(initialClubId: 31),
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

    Finder field(String key) => find.byKey(ValueKey('subscription-$key'));
    await tap(find.text('Plan auswählen'));
    await tap(find.textContaining('Monatlich').last);
    await tap(find.textContaining('Jährlich').last);
    await tap(field('terms'));
    await tester.ensureVisible(field('coupon'));
    await tester.enterText(field('coupon'), ' TESTABO ');
    await tester.pumpAndSettle();
    expect(tester.widget<CheckboxListTile>(field('terms')).value, isFalse);
    expect(tester.widget<FilledButton>(field('checkout')).onPressed, isNull);
    expect(server.saved, isEmpty);
    await tap(field('terms'));
    await tap(field('checkout'));
    expect(server.saved.single, containsPair('billing_interval', 'yearly'));
    expect(server.saved.single, containsPair('club_id', 31));
    expect(server.saved.single, containsPair('coupon_code', 'TESTABO'));
    expect(server.saved.single, containsPair('accepted_terms', true));
  });
}
