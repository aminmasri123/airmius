import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import 'search_session_route.dart';

class SavedViewChip extends StatelessWidget {
  const SavedViewChip({
    super.key,
    required this.view,
    required this.onPressed,
    required this.onDeleted,
    required this.onRenamed,
  });

  final AirmiusSavedView view;
  final VoidCallback onPressed;
  final VoidCallback onDeleted;
  final ValueChanged<AirmiusSavedView> onRenamed;

  Future<void> _rename(BuildContext context) async {
    final services = AirmiusServicesScope.of(context);
    final session = services.authState.session;
    final repository = services.repositories.search;
    final result = await pushSearchRoute(
      context,
      DialogRoute<AirmiusSavedView>(
        context: context,
        barrierDismissible: false,
        builder: (context) => _RenameViewDialog(
          view: view,
          save: (name) => repository.renameSavedView(view.id, name),
        ),
      ),
    );
    if (context.mounted &&
        identical(session, services.authState.session) &&
        result != null &&
        result.id == view.id &&
        result.workspace == view.workspace) {
      onRenamed(result);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Flexible(
          child: InputChip(
            avatar: const Icon(Icons.star, size: 16),
            label: Text(view.name, overflow: TextOverflow.ellipsis),
            onPressed: onPressed,
            onDeleted: onDeleted,
          ),
        ),
        IconButton(
          tooltip: '${t('search.savedViews.rename')} · ${view.name}',
          icon: const Icon(Icons.edit_outlined, size: 20),
          onPressed: () => _rename(context),
        ),
      ],
    );
  }
}

class _RenameViewDialog extends StatefulWidget {
  const _RenameViewDialog({required this.view, required this.save});

  final AirmiusSavedView view;
  final Future<AirmiusSavedView> Function(String) save;

  @override
  State<_RenameViewDialog> createState() => _RenameViewDialogState();
}

class _RenameViewDialogState extends State<_RenameViewDialog> {
  late String _name = widget.view.name;
  String? _error;
  bool _pending = false;

  Future<void> _save() async {
    final name = _name.trim();
    if (_pending || name.isEmpty) return;
    if (name == widget.view.name) {
      Navigator.pop(context);
      return;
    }
    if (widget.view.workspace == 'global_search' &&
        AirmiusServicesScope.of(context).isOffline) {
      setState(
        () => _error = AirmiusScope.of(context).t('common.errorDetails'),
      );
      return;
    }
    setState(() {
      _pending = true;
      _error = null;
    });
    try {
      final result = await widget.save(name);
      if (mounted) Navigator.pop(context, result);
    } on AirmiusApiException catch (error) {
      if (!mounted) return;
      setState(() {
        _pending = false;
        _error = error.userMessage;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return AlertDialog(
      scrollable: true,
      title: Text(t('search.savedViews.rename')),
      content: TextFormField(
        initialValue: _name,
        enabled: !_pending,
        maxLength: 80,
        autofocus: true,
        decoration: InputDecoration(
          labelText: t('search.savedViews.name'),
          errorText: _error,
          errorMaxLines: 5,
        ),
        onChanged: (value) => setState(() {
          _name = value;
          _error = null;
        }),
        onFieldSubmitted: (_) => _save(),
      ),
      actions: [
        TextButton(
          onPressed: _pending ? null : () => Navigator.pop(context),
          child: Text(t('common.cancel')),
        ),
        FilledButton(
          onPressed: _pending || _name.trim().isEmpty ? null : _save,
          child: Text(t('common.save')),
        ),
      ],
    );
  }
}
