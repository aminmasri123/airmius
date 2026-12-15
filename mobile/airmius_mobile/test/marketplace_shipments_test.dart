import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/marketplace_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _ShipmentServer extends AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    const order = {
      'id': 42,
      'status': 'completed',
      'shipping_status': 'shipped',
      'currency': 'EUR',
      'items': [
        {
          'id': 12,
          'title': 'Trikot S',
          'quantity': 2,
          'shipping_status': 'delivered',
          'shipping_carrier': 'Lokaler Kurier',
          'tracking_number': 'QA111',
        },
        {
          'id': 13,
          'title': 'Trikot M',
          'quantity': 1,
          'shipping_status': 'shipped',
          'shipping_carrier': 'DHL',
          'tracking_number': 'QA222',
          'tracking_url': 'https://example.test/QA222',
        },
      ],
      'return_requests': [
        {
          'commerce_order_item_id': 12,
          'status': 'approved',
          'quantity': 1,
          'reason': 'Naht offen',
          'resolution_note': 'Rücksendung genehmigt',
        },
      ],
    };
    final Object data = request.path.endsWith('/orders')
        ? [order]
        : request.path.endsWith('/orders/42')
        ? order
        : [];
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  testWidgets(
    'T43-06 separate shipment details with and without a tracking URL',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: _ShipmentServer(),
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
              home: MarketplaceScreen(initialSection: 'orders'),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final order = find.textContaining('#42');
      await tester.ensureVisible(order);
      await tester.tap(order);
      await tester.pumpAndSettle();
      for (final (name, status, carrier, number) in [
        ('Trikot S', 'Zugestellt', 'Lokaler Kurier', 'QA111'),
        ('Trikot M', 'Versendet', 'DHL', 'QA222'),
      ]) {
        final tile = find.widgetWithText(ListTile, name);
        for (final label in [status, carrier, number]) {
          expect(
            find.descendant(of: tile, matching: find.textContaining(label)),
            findsOneWidget,
          );
        }
      }
      expect(find.byTooltip('Sendung verfolgen'), findsOneWidget);
      await tester.scrollUntilVisible(find.textContaining('Naht offen'), 130,
          scrollable: find.byType(Scrollable).last);
      final response = find.textContaining('1 × Trikot S\nNaht offen\nAntwort: Rücksendung genehmigt');
      expect(response, findsOneWidget);
      expect(find.textContaining('Trikot M\nNaht offen'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );
}
