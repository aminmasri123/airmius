/// Editable values are kept as text until validated, including hidden variants.
class CommerceProductOption {
  CommerceProductOption(this.name, this.valuesText);
  CommerceProductOption.fromValues(this.name, List<String> values)
    : valuesText = values.join(', '),
      _originalText = values.join(', '),
      _originalValues = List.of(values);
  String name;
  String valuesText;
  String? _originalText;
  List<String>? _originalValues;
  List<String> get values => valuesText == _originalText
      ? List.of(_originalValues!)
      : valuesText
            .split(RegExp(r'[,;\n]'))
            .map((v) => v.trim())
            .where((v) => v.isNotEmpty)
            .toSet()
            .toList();
}

class CommerceProductVariant {
  CommerceProductVariant({
    Map<String, String>? attributes,
    this.price = '',
    this.stock = '',
    this.sku = '',
    this.imageUrl = '',
  }) : attributes = attributes ?? {};
  final Map<String, String> attributes;
  String price;
  String stock;
  String sku;
  String imageUrl;
}

int? commercePriceCents(String text) {
  final value = text.trim().replaceAll(',', '.');
  if (!RegExp(r'^\d{1,9}(\.\d{1,2})?$').hasMatch(value)) return null;
  final parts = value.split('.');
  return int.parse(parts[0]) * 100 +
      (parts.length == 1 ? 0 : int.parse(parts[1].padRight(2, '0')));
}

bool commerceImageUrlValid(String value) {
  if (value.trim().isEmpty) return true;
  final uri = Uri.tryParse(value.trim());
  return uri != null &&
      ['https', 'http'].contains(uri.scheme) &&
      uri.host.isNotEmpty &&
      value.trim().length <= 2048;
}

class CommerceProductDraft {
  CommerceProductDraft.fromProduct(Map<String, dynamic>? product) {
    for (final raw in product?['attribute_options'] as List? ?? const []) {
      options.add(
        CommerceProductOption.fromValues(
          '${raw['name']}',
          (raw['values'] as List? ?? const []).map((v) => '$v').toList(),
        ),
      );
    }
    for (final raw in product?['variants'] as List? ?? const []) {
      variants.add(
        CommerceProductVariant(
          attributes: {
            for (final attr in raw['attributes'] as List? ?? const [])
              '${attr['name']}': '${attr['value']}',
          },
          price: raw['price_cents'] == null
              ? ''
              : ((raw['price_cents'] as num) / 100).toStringAsFixed(2),
          stock: raw['stock_quantity']?.toString() ?? '',
          sku: raw['sku']?.toString() ?? '',
          imageUrl: raw['image_url']?.toString() ?? '',
        ),
      );
    }
  }

  final options = <CommerceProductOption>[];
  final variants = <CommerceProductVariant>[];

  String? validateOptions() {
    if (options.isEmpty) {
      return 'Bitte zuerst Größe, Farbe oder ein anderes Merkmal hinzufügen.';
    }
    if (options.length > 20) return 'Maximal 20 Merkmale sind möglich.';
    final names = <String>{};
    for (final option in options) {
      final name = option.name.trim();
      if (name.isEmpty || name.length > 80 || !names.add(name)) {
        return 'Merkmalsnamen müssen eindeutig sein und 1–80 Zeichen enthalten.';
      }
      if (option.values.isEmpty ||
          option.values.length > 30 ||
          option.values.any((v) => v.length > 80)) {
        return '$name: Bitte 1–30 Werte mit jeweils höchstens 80 Zeichen eingeben.';
      }
    }
    return null;
  }

  String? validate() {
    if (options.isEmpty && variants.isEmpty) return null;
    final error = validateOptions();
    if (error != null) return error;
    if (variants.length > 80) return 'Maximal 80 Varianten sind möglich.';
    final combinations = <String>{};
    for (var i = 0; i < variants.length; i++) {
      final row = variants[i];
      final prefix = 'Variante ${i + 1}: ';
      if (row.attributes.length != options.length ||
          options.any(
            (o) => !o.values.contains(row.attributes[o.name.trim()]),
          )) {
        return '${prefix}Bitte für jedes Merkmal einen gültigen Wert wählen. Entfernte Merkmale dürfen nicht mehr zugeordnet sein.';
      }
      if (!combinations.add(_signature(row.attributes))) {
        return '${prefix}Diese Kombination ist bereits vorhanden.';
      }
      if (row.price.trim().isNotEmpty &&
          commercePriceCents(row.price) == null) {
        return '${prefix}Preis muss positiv oder null sein und darf höchstens zwei Nachkommastellen haben.';
      }
      if (row.stock.trim().isNotEmpty &&
          (!RegExp(r'^\d{1,9}$').hasMatch(row.stock.trim()))) {
        return '${prefix}Lagerbestand muss eine ganze Zahl ab 0 sein.';
      }
      if (row.sku.trim().length > 80) {
        return '${prefix}SKU darf höchstens 80 Zeichen enthalten.';
      }
      if (!commerceImageUrlValid(row.imageUrl)) {
        return '${prefix}Bitte eine gültige HTTP(S)-Bildadresse eingeben.';
      }
    }
    return null;
  }

  // Length-prefixed entries avoid collisions even with punctuation in names.
  String _signature(Map<String, String> attributes) {
    final names = attributes.keys.toList()..sort();
    return names
        .map((n) => '${n.length}:$n${attributes[n]!.length}:${attributes[n]}')
        .join();
  }

  /// Append only missing combinations; never replace prices, images or stock.
  String? generate() {
    final error = validateOptions();
    if (error != null) return error;
    var count = 1;
    for (final option in options) {
      count *= option.values.length;
      if (count > 80) {
        return 'Diese Auswahl ergibt mehr als 80 Varianten. Bitte weniger Werte wählen.';
      }
    }
    var combinations = <Map<String, String>>[{}];
    for (final option in options) {
      combinations = [
        for (final previous in combinations)
          for (final value in option.values)
            {...previous, option.name.trim(): value},
      ];
    }
    final existing = variants.map((v) => _signature(v.attributes)).toSet();
    final missing = combinations
        .where((c) => !existing.contains(_signature(c)))
        .toList();
    if (variants.length + missing.length > 80) {
      return 'Mit den vorhandenen Varianten wären es mehr als 80. Bitte zuerst überzählige Varianten entfernen.';
    }
    variants.addAll(missing.map((c) => CommerceProductVariant(attributes: c)));
    return null;
  }

  Map<String, dynamic> toJson() => {
    'attribute_options': [
      for (final o in options) {'name': o.name.trim(), 'values': o.values},
    ],
    'variants': [
      for (final v in variants)
        {
          'sku': v.sku.trim().isEmpty ? null : v.sku.trim(),
          'price_cents': v.price.trim().isEmpty
              ? null
              : commercePriceCents(v.price),
          'stock_quantity': v.stock.trim().isEmpty
              ? null
              : int.parse(v.stock.trim()),
          'image_url': v.imageUrl.trim().isEmpty ? null : v.imageUrl.trim(),
          'attributes': [
            for (final e in v.attributes.entries)
              {'name': e.key, 'value': e.value},
          ],
        },
    ],
  };
}
