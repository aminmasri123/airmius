import 'package:flutter/material.dart';

import '../core/commerce_product_draft.dart';
import 'commerce_product_image.dart';

class CommerceProductVariantsEditor extends StatefulWidget {
  const CommerceProductVariantsEditor({
    super.key,
    required this.draft,
    required this.onPickImage,
    required this.onUploading,
  });
  final CommerceProductDraft draft;
  final Future<String?> Function() onPickImage;
  final ValueChanged<bool> onUploading;

  @override
  State<CommerceProductVariantsEditor> createState() =>
      _CommerceProductVariantsEditorState();
}

class _CommerceProductVariantsEditorState
    extends State<CommerceProductVariantsEditor> {
  String? _error;

  Widget _text(
    String label,
    String value,
    ValueChanged<String> changed, {
    bool number = false,
  }) => Padding(
    padding: const EdgeInsets.only(bottom: 12),
    child: TextFormField(
      key: ValueKey(label),
      initialValue: value,
      decoration: InputDecoration(labelText: label),
      keyboardType: number
          ? const TextInputType.numberWithOptions(decimal: true)
          : TextInputType.text,
      onChanged: changed,
    ),
  );

  @override
  Widget build(BuildContext context) {
    final draft = widget.draft;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          'Größen, Farben und Varianten',
          style: Theme.of(context).textTheme.titleLarge,
        ),
        const Text(
          'Werte durch Komma trennen. Kombinationen ergänzen behält vorhandene Preise, Bestände und Bilder. Maximal 80 Varianten.',
        ),
        for (final option in draft.options)
          Card(
            key: ObjectKey(option),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Column(
                children: [
                  _text(
                    'Merkmal (z. B. Größe oder Farbe)',
                    option.name,
                    (v) => setState(() => option.name = v),
                  ),
                  _text(
                    'Werte (z. B. S, M, L)',
                    option.valuesText,
                    (v) => setState(() => option.valuesText = v),
                  ),
                  TextButton.icon(
                    onPressed: () =>
                        setState(() => draft.options.remove(option)),
                    icon: const Icon(Icons.delete_outline),
                    label: const Text('Merkmal entfernen'),
                  ),
                ],
              ),
            ),
          ),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            OutlinedButton(
              onPressed: draft.options.length >= 20
                  ? null
                  : () => setState(() {
                      draft.options.add(
                        CommerceProductOption(
                          draft.options.isEmpty
                              ? 'Größe'
                              : draft.options.length == 1
                              ? 'Farbe'
                              : '',
                          '',
                        ),
                      );
                    }),
              child: const Text('Merkmal hinzufügen'),
            ),
            FilledButton.tonal(
              onPressed: () => setState(() => _error = draft.generate()),
              child: const Text('Kombinationen ergänzen'),
            ),
            OutlinedButton(
              onPressed: draft.variants.length >= 80
                  ? null
                  : () => setState(() {
                      _error = draft.validateOptions();
                      if (_error == null) {
                        draft.variants.add(CommerceProductVariant());
                      }
                    }),
              child: const Text('Einzelne Variante hinzufügen'),
            ),
          ],
        ),
        if (_error != null)
          Text(
            _error!,
            style: TextStyle(color: Theme.of(context).colorScheme.error),
          ),
        const SizedBox(height: 12),
        Text('${draft.variants.length} Varianten'),
        const Text(
          'Preis leer: Beim Speichern Produktpreis übernehmen. Bestand leer: kein eigener Bestand angegeben. Bestand 0: keine Einheiten vorhanden.',
        ),
        for (var i = 0; i < draft.variants.length; i++)
          _variant(draft.variants[i], i),
      ],
    );
  }

  Widget _variant(CommerceProductVariant variant, int index) {
    final options = widget.draft.options;
    return Card(
      key: ObjectKey(variant),
      child: ExpansionTile(
        maintainState: true,
        title: Text(
          'Variante ${index + 1}: ${variant.attributes.values.join(' / ')}',
        ),
        subtitle: Text(
          '${variant.price.isEmpty ? 'Produktpreis' : variant.price} · Bestand: ${variant.stock.isEmpty ? 'nicht angegeben' : variant.stock}',
        ),
        childrenPadding: const EdgeInsets.all(12),
        children: [
          if (variant.attributes.keys.any(
            (name) => !options.any((o) => o.name.trim() == name),
          ))
            TextButton(
              onPressed: () => setState(
                () => variant.attributes.removeWhere(
                  (name, _) => !options.any((o) => o.name.trim() == name),
                ),
              ),
              child: const Text('Zuordnung entfernter Merkmale löschen'),
            ),
          for (final option in options)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: DropdownButtonFormField<String>(
                key: ValueKey(
                  '${option.name}:${option.valuesText}:${variant.attributes[option.name.trim()]}',
                ),
                initialValue:
                    option.values.contains(
                      variant.attributes[option.name.trim()],
                    )
                    ? variant.attributes[option.name.trim()]
                    : null,
                isExpanded: true,
                decoration: InputDecoration(
                  labelText: option.name,
                  helperText: 'Wert für diese Variante',
                ),
                items: option.values
                    .map((v) => DropdownMenuItem(value: v, child: Text(v)))
                    .toList(),
                onChanged: (v) => setState(() {
                  if (v != null) variant.attributes[option.name.trim()] = v;
                }),
              ),
            ),
          _text(
            'Variantenpreis (in Produktwährung)',
            variant.price,
            (v) => setState(() => variant.price = v),
            number: true,
          ),
          _text(
            'Variantenbestand',
            variant.stock,
            (v) => setState(() => variant.stock = v),
            number: true,
          ),
          _text('Varianten-SKU', variant.sku, (v) => variant.sku = v),
          CommerceProductImageField(
            value: variant.imageUrl,
            onChanged: (v) => variant.imageUrl = v,
            onPickImage: widget.onPickImage,
            onUploading: widget.onUploading,
          ),
          TextButton.icon(
            onPressed: () =>
                setState(() => widget.draft.variants.remove(variant)),
            icon: const Icon(Icons.delete_outline),
            label: const Text('Variante entfernen'),
          ),
        ],
      ),
    );
  }
}
