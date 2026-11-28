import 'package:flutter/material.dart';

import '../core/commerce_product_draft.dart';

class CommerceProductImage extends StatelessWidget {
  const CommerceProductImage({super.key, required this.url, this.size = 64});
  final String url;
  final double size;

  @override
  Widget build(BuildContext context) {
    final placeholder = ColoredBox(
      color: Theme.of(context).colorScheme.surfaceContainerHighest,
      child: const Center(child: Icon(Icons.image_outlined)),
    );
    return ClipRRect(
      borderRadius: BorderRadius.circular(8),
      child: SizedBox(
        width: size,
        height: size,
        child: url.trim().isEmpty || !commerceImageUrlValid(url)
            ? placeholder
            : Image.network(
                url.trim(),
                fit: BoxFit.cover,
                errorBuilder: (_, _, _) => placeholder,
                loadingBuilder: (_, child, progress) =>
                    progress == null ? child : placeholder,
              ),
      ),
    );
  }
}

class CommerceProductImageField extends StatefulWidget {
  const CommerceProductImageField({
    super.key,
    required this.value,
    required this.onChanged,
    required this.onPickImage,
    required this.onUploading,
    this.label = 'Bild-URL',
  });
  final String value;
  final String label;
  final ValueChanged<String> onChanged;
  final Future<String?> Function() onPickImage;
  final ValueChanged<bool> onUploading;

  @override
  State<CommerceProductImageField> createState() =>
      _CommerceProductImageFieldState();
}

class _CommerceProductImageFieldState extends State<CommerceProductImageField> {
  late final _controller = TextEditingController(text: widget.value);
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _pick() async {
    setState(() {
      _busy = true;
      _error = null;
    });
    widget.onUploading(true);
    try {
      final url = await widget.onPickImage();
      if (!mounted || url == null) return;
      _controller.text = url;
      widget.onChanged(url);
    } catch (_) {
      if (mounted) {
        _error =
            'Bild konnte nicht hochgeladen werden. Bitte JPEG, PNG oder WebP bis 8 MB wählen und erneut versuchen.';
      }
    } finally {
      widget.onUploading(false);
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      TextField(
        controller: _controller,
        enabled: !_busy,
        decoration: InputDecoration(labelText: widget.label),
        keyboardType: TextInputType.url,
        onChanged: (value) {
          widget.onChanged(value);
          setState(() {});
        },
      ),
      const SizedBox(height: 8),
      Wrap(
        spacing: 12,
        crossAxisAlignment: WrapCrossAlignment.center,
        children: [
          CommerceProductImage(url: _controller.text),
          OutlinedButton.icon(
            onPressed: _busy ? null : _pick,
            icon: Icon(
              _busy
                  ? Icons.hourglass_empty
                  : Icons.add_photo_alternate_outlined,
            ),
            label: Text(_busy ? 'Bild wird hochgeladen …' : 'Bild auswählen'),
          ),
        ],
      ),
      if (_error != null)
        Text(
          _error!,
          style: TextStyle(color: Theme.of(context).colorScheme.error),
        ),
    ],
  );
}
