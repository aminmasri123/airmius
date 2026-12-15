import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';

import '../core/airmius_l10n.dart';

/// Compare only input values, never cursor positions, validation messages or loaded choices.
/// Cancel buttons must use Navigator.maybePop. Successful writes pop explicitly with their result.
class DraftLeaveGuard extends StatefulWidget {
  const DraftLeaveGuard({
    super.key,
    required this.fields,
    required this.options,
    required this.child,
    this.busy = false,
  });

  final List<TextEditingController> fields;
  final Object options;
  final Widget child;
  final bool busy;

  @override
  State<DraftLeaveGuard> createState() => _DraftLeaveGuardState();
}

class _DraftLeaveGuardState extends State<DraftLeaveGuard> {
  late final List<String> _original;
  late final Object _options;
  bool _confirming = false;

  List<String> get _text => [for (final field in widget.fields) field.text];
  bool get _changed =>
      widget.options != _options || !listEquals(_original, _text);

  @override
  void initState() {
    super.initState();
    _original = _text;
    _options = widget.options;
  }

  Future<void> _confirmExit() async {
    if (_confirming || widget.busy) return;
    _confirming = true;
    final (question, stay, discard) = switch (AirmiusScope.of(
      context,
    ).language) {
      AirmiusLanguage.de => (
        'Ungespeicherte Änderungen verwerfen?',
        'Weiter bearbeiten',
        'Verwerfen',
      ),
      AirmiusLanguage.en => (
        'Discard unsaved changes?',
        'Keep editing',
        'Discard',
      ),
      AirmiusLanguage.fr => (
        'Abandonner les modifications non enregistrées ?',
        'Continuer à modifier',
        'Abandonner',
      ),
      AirmiusLanguage.ar => (
        'هل تريد تجاهل التغييرات غير المحفوظة؟',
        'متابعة التعديل',
        'تجاهل التغييرات',
      ),
    };
    try {
      final leave = await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          scrollable: true,
          title: Text(question),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: Text(stay),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: Text(discard),
            ),
          ],
        ),
      );
      if (mounted &&
          leave == true &&
          !widget.busy &&
          ModalRoute.of(context)?.isCurrent == true) {
        Navigator.pop(context);
      }
    } finally {
      _confirming = false;
    }
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: Listenable.merge(widget.fields),
    child: widget.child,
    builder: (context, child) => PopScope<Object?>(
      canPop: !widget.busy && !_changed,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop && _changed) _confirmExit();
      },
      child: child!,
    ),
  );
}
