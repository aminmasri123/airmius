import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_commerce_operations_screen.dart';
import 'package:airmius/widgets/commerce_product_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  bool failSave = false;
  final writes = <AirmiusApiRequest>[];
  Map<String, dynamic> product = {
    'id': 42,
    'title': 'T-Shirt',
    'category': 'product',
    'product_type': 'variable',
    'price_cents': 1995,
    'currency': 'EUR',
    'status': 'draft',
    'image_url': 'https://example.test/main.png',
    'gallery_images': [
      'https://example.test/main.png',
      'https://example.test/gallery.png',
    ],
    'features': ['Baumwolle'],
    'product_attributes': [
      {'name': 'Material', 'value': 'Baumwolle'},
    ],
    'attribute_options': [
      {
        'name': 'Größe',
        'values': ['M'],
      },
      {
        'name': 'Farbe',
        'values': ['Rot'],
      },
    ],
    'variants': [
      {
        'sku': 'M-ROT',
        'price_cents': 2599,
        'stock_quantity': 8,
        'image_url': 'https://example.test/red.png',
        'attributes': [
          {'name': 'Größe', 'value': 'M'},
          {'name': 'Farbe', 'value': 'Rot'},
        ],
      },
    ],
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') {
      writes.add(request);
      if (failSave) {
        return const AirmiusApiResponse(
          statusCode: 422,
          body: '{"message":"Speichern abgelehnt"}',
        );
      }
      product = {...product, ...request.body!};
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({'data': product}),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.path.endsWith('/catalog')
            ? {'product_clubs': []}
            : {
                'products': {
                  'data': [product],
                },
                'orders': {'data': []},
              },
      }),
    );
  }
}

Future<void> _mount(WidgetTester tester, _Transport transport) async {
  await tester.binding.setSurfaceSize(const Size(390, 844));
  addTearDown(() => tester.binding.setSurfaceSize(null));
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
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: const MaterialApp(home: AdminCommerceOperationsScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<void> _enter(WidgetTester tester, String label, String value) async {
  final field = find.widgetWithText(TextFormField, label);
  await tester.ensureVisible(field);
  await tester.enterText(field, value);
  await tester.pumpAndSettle();
}

final _page = find.byKey(const ValueKey('commerce-product-editor-page'));
final _save = find.widgetWithText(FilledButton, 'Speichern');

void main() {
  testWidgets(
    'full page edits variant; failure retains inputs; retry and reopen round trip',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport);
      final thumb = tester.widget<CommerceProductImage>(
        find.byKey(const ValueKey('commerce-product-image-42')),
      );
      expect(thumb.url, 'https://example.test/main.png');
      expect(find.byType(CommerceProductImage), findsOneWidget);
      await _tap(tester, find.text('Bearbeiten').first);
      expect(_page, findsOneWidget);
      expect(find.byType(Dialog), findsNothing);
      await _tap(tester, find.text('Variante 1: M / Rot'));
      await _enter(tester, 'Variantenpreis (in Produktwährung)', '31,49');
      await _enter(tester, 'Variantenbestand', '0');
      await _enter(tester, 'Varianten-SKU', 'NEU-M-ROT');
      final variantImage = find.widgetWithText(TextField, 'Bild-URL');
      await tester.ensureVisible(variantImage);
      await tester.enterText(variantImage, 'https://example.test/new-red.png');
      await tester.pumpAndSettle();
      transport.failSave = true;
      await _tap(tester, _save);
      expect(_page, findsOneWidget);
      expect(transport.writes.last.body!['variants'][0]['price_cents'], 3149);
      expect(transport.writes.last.body!['variants'][0]['stock_quantity'], 0);
      expect(
        transport.writes.last.body!['variants'][0]['image_url'],
        'https://example.test/new-red.png',
      );
      expect(
        transport.writes.last.body!['attributes_text'],
        'Material: Baumwolle',
      );
      expect(transport.writes.last.body!['features_text'], 'Baumwolle');
      transport.failSave = false;
      await _tap(tester, _save);
      expect(_page, findsNothing);
      await _tap(tester, find.text('Bearbeiten').first);
      await _tap(tester, find.text('Variante 1: M / Rot'));
      expect(find.text('31.49'), findsOneWidget);
      expect(find.text('NEU-M-ROT'), findsOneWidget);
      expect(find.text('https://example.test/new-red.png'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'create page generates combinations and saves own prices and stock',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport);
      await _tap(tester, find.byIcon(Icons.add).first);
      expect(_page, findsOneWidget);
      expect(find.byType(Dialog), findsNothing);
      await _enter(tester, 'Name', 'Neues Shirt');
      await _tap(
        tester,
        find.widgetWithText(DropdownButtonFormField<String>, 'Produkttyp'),
      );
      await tester.tap(find.text('Produkt mit Varianten').last);
      await tester.pumpAndSettle();
      await _tap(tester, find.text('Merkmal hinzufügen'));
      await _enter(tester, 'Werte (z. B. S, M, L)', 'S, M');
      await _tap(tester, find.text('Kombinationen ergänzen'));
      expect(find.text('2 Varianten'), findsOneWidget);
      await _tap(tester, find.text('Variante 1: S'));
      await _enter(tester, 'Variantenpreis (in Produktwährung)', '24,90');
      await _enter(tester, 'Variantenbestand', '5');
      await _tap(tester, _save);
      expect(_page, findsNothing);
      expect(transport.writes.single.method, 'POST');
      expect(transport.writes.single.body!['variants'], hasLength(2));
      expect(transport.writes.single.body!['variants'][0]['price_cents'], 2490);
      expect(transport.writes.single.body!['variants'][0]['stock_quantity'], 5);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'invalid hidden variant blocks save and cancel sends no mutation',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport);
      await _tap(tester, find.text('Bearbeiten').first);
      await _tap(tester, find.text('Variante 1: M / Rot'));
      await _enter(tester, 'Variantenbestand', '-1');
      await _tap(tester, find.text('Variante 1: M / Rot'));
      await _tap(tester, _save);
      expect(transport.writes, isEmpty);
      expect(_page, findsOneWidget);
      await _tap(tester, find.widgetWithText(TextButton, 'Abbrechen'));
      expect(_page, findsNothing);
      expect(transport.writes, isEmpty);
    },
  );
}
