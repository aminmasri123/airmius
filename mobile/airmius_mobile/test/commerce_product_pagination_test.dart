import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/commerce_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ProductsTransport implements AirmiusApiTransport {
  _ProductsTransport({this.legacy = false});
  final bool legacy;
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final current = int.tryParse(request.query['products_page'] ?? '') ?? 1;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'seller_can_sell': true,
          if (!legacy)
            'products_meta': {
              'current_page': current,
              'per_page': 20,
              'last_page': 2,
              'total': 21,
            },
          'products': [
            for (var i = 0; i < (current == 1 ? 20 : 1); i++)
              {
                'id': current == 1 ? i + 2 : 1,
                'title': current == 1 ? 'Angebot $i' : 'Ältester 🏓',
                'price_cents': 1250,
                'status': 'published',
              },
          ],
        },
      }),
    );
  }
}

Future<void> _pump(
  WidgetTester tester,
  _ProductsTransport transport,
  AirmiusLanguage language,
) async {
  tester.view.physicalSize = const Size(320, 640);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: AirmiusMemoryTokenStore(),
  );
  addTearDown(services.authState.dispose);
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: const TextScaler.linear(1.3)),
            child: child!,
          ),
          home: const CommerceCenterScreen(initialSection: 'products'),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _show(WidgetTester tester, Finder target) async {
  await tester.scrollUntilVisible(
    target,
    200,
    scrollable: find.byType(Scrollable).first,
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'Eigene Angebote blättern auf 320 px bis zum ältesten Import und zurück',
    (tester) async {
      final transport = _ProductsTransport();
      await _pump(tester, transport, AirmiusLanguage.de);
      expect(transport.requests.single.path, '/api/v1/commerce/seller');
      expect(transport.requests.single.query, {
        'products_page': '1',
        'products_per_page': '20',
      });
      await _show(tester, find.text('Angebot 0'));
      final next = find.byIcon(Icons.arrow_forward).first;
      await Scrollable.ensureVisible(tester.element(next), alignment: 0.5);
      await tester.pumpAndSettle();
      expect(find.text('1 / 2'), findsWidgets);
      await tester.tap(next);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['products_page'], '2');
      await _show(tester, find.text('Ältester 🏓'));
      expect(find.text('Ältester 🏓'), findsOneWidget);
      expect(find.text('Angebot 0'), findsNothing);
      final previous = find.byIcon(Icons.arrow_back).first;
      await Scrollable.ensureVisible(tester.element(previous), alignment: 0.5);
      await tester.pumpAndSettle();
      await tester.tap(previous);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['products_page'], '1');
      await _show(tester, find.text('Angebot 0'));
      expect(find.text('Angebot 0'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('Eine alte Antwort ohne Seiten bleibt lesbar', (tester) async {
    await _pump(tester, _ProductsTransport(legacy: true), AirmiusLanguage.de);
    await _show(tester, find.text('Angebot 0'));
    expect(find.text('Angebot 0'), findsOneWidget);
    expect(find.byIcon(Icons.arrow_forward), findsNothing);
    expect(tester.takeException(), isNull);
  });

  test('Altaufrufe und Vereinsshop behalten ihren Vertrag', () async {
    final transport = _ProductsTransport();
    final client = AirmiusApiClient(
      transport: transport,
      baseUrl: 'https://example.test',
      token: 'test',
    );
    await client.commerceSellerDashboard();
    expect(transport.requests.single.query, isEmpty);
    await client.commerceSellerDashboard(
      clubId: 7,
      productsPage: 2,
      productsPerPage: 20,
    );
    expect(transport.requests.last.path, '/api/v1/clubs/7/shop');
    expect(transport.requests.last.query, isEmpty);
  });
}
