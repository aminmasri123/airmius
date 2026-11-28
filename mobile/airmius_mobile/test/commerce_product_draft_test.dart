import 'package:airmius/core/commerce_product_draft.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'existing option values containing punctuation round trip unchanged',
    () {
      final original = {
        'attribute_options': [
          {
            'name': 'Farbe',
            'values': ['Rot, Weiß', 'Blau; Grau'],
          },
        ],
        'variants': [
          {
            'sku': null,
            'price_cents': 1234,
            'stock_quantity': null,
            'image_url': null,
            'attributes': [
              {'name': 'Farbe', 'value': 'Rot, Weiß'},
            ],
          },
        ],
      };
      final data = CommerceProductDraft.fromProduct(original);
      expect(data.validate(), isNull);
      expect(data.toJson(), original);
    },
  );
  CommerceProductDraft draft() =>
      CommerceProductDraft.fromProduct(null)
        ..options.addAll([
          CommerceProductOption('Größe', 'XS, S, M, L, XL, XXL'),
          CommerceProductOption(
            'Farbe',
            'Rot, Blau, Grün, Weiß, Schwarz, Gelb, Rosa, Grau',
          ),
        ]);

  test('6 sizes x 8 colors generate 48; repeating preserves edits', () {
    final data = draft();
    expect(data.generate(), isNull);
    expect(data.variants, hasLength(48));
    final first = data.variants.first
      ..price = '29,95'
      ..stock = '0'
      ..sku = 'XS-ROT'
      ..imageUrl = 'https://example.test/red.png';
    expect(data.generate(), isNull);
    expect(data.variants, hasLength(48));
    expect(data.variants.first, same(first));
    expect(data.validate(), isNull);
    final rows = data.toJson()['variants'] as List;
    expect(rows.first['price_cents'], 2995);
    expect(rows.first['stock_quantity'], 0);
    expect(rows.last['stock_quantity'], isNull);
    expect(rows.last['price_cents'], isNull);
    final restored = CommerceProductDraft.fromProduct(data.toJson());
    expect(restored.toJson(), data.toJson());
  });

  test('append missing combinations and reject overflow without mutation', () {
    final data = draft()..generate();
    data.options.last.valuesText += ', Orange';
    expect(data.generate(), isNull);
    expect(data.variants, hasLength(54));
    data.options.last.valuesText = List.generate(
      30,
      (i) => 'Color$i',
    ).join(',');
    expect(data.generate(), contains('80'));
    expect(data.variants, hasLength(54));
  });

  test('reject duplicate, incomplete and stale combinations', () {
    final data = draft()..generate();
    data.variants.add(
      CommerceProductVariant(
        attributes: Map.of(data.variants.first.attributes),
      ),
    );
    expect(data.validate(), contains('bereits vorhanden'));
    data.variants.removeLast();
    data.variants.first.attributes.remove('Farbe');
    expect(data.validate(), contains('gültigen Wert'));
    data.variants.first.attributes['Farbe'] = 'Removed';
    expect(data.validate(), contains('gültigen Wert'));
  });

  test(
    'validate money, stock, options and image addresses before serialization',
    () {
      final data = draft()..generate();
      data.variants.last.price = '-1';
      expect(data.validate(), contains('Preis'));
      data.variants.last.price = '1,001';
      expect(data.validate(), contains('Preis'));
      data.variants.last.price = '0';
      data.variants.last.stock = '1.5';
      expect(data.validate(), contains('ganze Zahl'));
      data.variants.last.stock = '';
      data.variants.last.imageUrl = 'file:///private/image.png';
      expect(data.validate(), contains('HTTP(S)'));
      data.variants.last.imageUrl = '';
      expect(data.validate(), isNull);
      data.options.last.name = 'Größe';
      expect(data.validate(), contains('eindeutig'));
      expect(commercePriceCents('19,99'), 1999);
      expect(commercePriceCents('0.01'), 1);
      expect(commercePriceCents('1.234,50'), isNull);
    },
  );
}
