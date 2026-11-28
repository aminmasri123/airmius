import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/screens/product_logistics_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _LogisticsServer extends AirmiusApiTransport {
  Map<String, dynamic>? saved;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'PUT') {
      saved = request.body;
      return AirmiusApiResponse(statusCode: 200, body: '{"data":{}}');
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'product': {
            'title': 'Shirt',
            'currency': 'EUR',
            'variants': [
              {
                'key': 'small',
                'attributes': [
                  {'value': 'S'},
                ],
              },
            ],
            'inventories': [
              {
                'id': 3,
                'commerce_warehouse_id': 7,
                'country_code': 'DE',
                'variant_key': 'small',
                'stock_quantity': 20,
                'reserved_quantity': 2,
                'lead_time_days': 3,
                'is_active': true,
                'warehouse': {
                  'id': 7,
                  'name': 'Grenzlager',
                  'country_code': 'DE',
                  'type': 'warehouse',
                  'delivery_countries': ['DE', 'FR'],
                },
              },
            ],
            'shipping_rules': [
              {
                'name': 'Europa',
                'countries': ['DE', 'FR'],
                'amount_cents': 990,
              },
            ],
          },
          'warehouses': [
            {
              'id': 7,
              'name': 'Grenzlager',
              'country_code': 'DE',
              'type': 'warehouse',
              'delivery_countries': ['DE', 'FR'],
            },
          ],
          'shipments': [],
        },
      }),
    );
  }
}

void main() {
  testWidgets('seller edits shared country stock and own shipping price', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(900, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final server = _LogisticsServer();
    final client = AirmiusApiClient(
      transport: server,
      baseUrl: 'https://example.test',
    );
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => Scaffold(
            body: TextButton(
              onPressed: () => Navigator.of(context).push(
                MaterialPageRoute(
                  builder: (_) =>
                      ProductLogisticsScreen(client: client, productId: 1),
                ),
              ),
              child: const Text('Öffnen'),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Öffnen'));
    await tester.pumpAndSettle();
    expect(find.text('DE, FR'), findsNWidgets(2));
    expect(find.text('Reserviert: 2'), findsOneWidget);
    final stock = find.byWidgetPredicate(
      (w) => w is TextField && w.decoration?.labelText == 'Physischer Bestand',
    );
    await tester.enterText(stock, '25');
    final price = find.byWidgetPredicate(
      (w) =>
          w is TextField && w.decoration?.labelText == 'Versandpreis in Cent',
    );
    await tester.ensureVisible(price);
    await tester.enterText(price, '1290');
    final save = find.widgetWithText(FilledButton, 'Speichern');
    await tester.ensureVisible(save);
    await tester.tap(save);
    await tester.pumpAndSettle();
    expect(server.saved?['inventories'][0]['delivery_countries'], ['DE', 'FR']);
    expect(server.saved?['inventories'][0]['variant_key'], 'small');
    expect(server.saved?['inventories'][0]['stock_quantity'], 25);
    expect(server.saved?['shipping_rules'][0]['amount_cents'], 1290);
    expect(tester.takeException(), isNull);
  });
}
