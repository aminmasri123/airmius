import 'package:flutter/foundation.dart' show setEquals;
import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';

class RoleAssignmentScreen extends StatefulWidget {
  const RoleAssignmentScreen({
    super.key,
    required this.client,
    this.userId,
    this.roleName,
  });

  final AirmiusApiClient client;
  final int? userId;
  final String? roleName;

  @override
  State<RoleAssignmentScreen> createState() => _RoleAssignmentScreenState();
}

class _RoleAssignmentScreenState extends State<RoleAssignmentScreen> {
  final _search = TextEditingController();
  final _scroll = ScrollController();
  List<Map<String, dynamic>> _users = [];
  List<Map<String, dynamic>> _roles = [];
  Map<String, dynamic>? _target;
  Set<String> _selected = {};
  bool _busy = false;
  bool _assignedOnly = false;
  String? _error;
  String? _message;
  int _page = 1;
  int _lastPage = 1;
  bool _confirming = false;
  int _revision = 0;

  bool get _dirty =>
      _target != null &&
      !setEquals(_strings(_target!['roles']).toSet(), _selected);

  Future<bool> _canDiscard() async {
    if (!_dirty) return true;
    if (_confirming || _busy) return false;
    _confirming = true;
    final language = context
        .getInheritedWidgetOfExactType<AirmiusScope>()
        ?.language;
    final (question, stay, discard) = switch (language) {
      AirmiusLanguage.en => (
        'Discard unsaved changes?',
        'Keep editing',
        'Discard',
      ),
      AirmiusLanguage.fr => (
        'Abandonner les modifications non enregistrées ?',
        'Continuer',
        'Abandonner',
      ),
      AirmiusLanguage.ar => (
        'هل تريد تجاهل التغييرات غير المحفوظة؟',
        'متابعة التعديل',
        'تجاهل التغييرات',
      ),
      _ => (
        'Ungespeicherte Änderungen verwerfen?',
        'Weiter bearbeiten',
        'Verwerfen',
      ),
    };
    final revision = _revision;
    final result = await showDialog<bool>(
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
    _confirming = false;
    return mounted && !_busy && revision == _revision && result == true;
  }

  void _clear() {
    _users = [];
    _roles = [];
    _target = null;
    _selected = {};
    _message = null;
    _error = null;
  }

  @override
  void didUpdateWidget(covariant RoleAssignmentScreen oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.userId != oldWidget.userId ||
        widget.roleName != oldWidget.roleName ||
        widget.client.token != oldWidget.client.token ||
        widget.client.baseUrl != oldWidget.client.baseUrl) {
      _revision++;
      _busy = false;
      _search.clear();
      _assignedOnly = false;
      _clear();
      _load();
    }
  }

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  List<Map<String, dynamic>> _maps(dynamic value) => value is List
      ? value.whereType<Map>().map((e) => Map<String, dynamic>.from(e)).toList()
      : [];

  List<String> _strings(dynamic value) =>
      value is List ? value.map((e) => e.toString()).toList() : [];

  Future<void> _load([int page = 1]) async {
    if (_busy) return;
    if (_dirty && !await _canDiscard()) return;
    final revision = ++_revision;
    setState(() {
      _busy = true;
      _clear();
    });
    try {
      final response = await widget.client.adminRoleAssignments({
        'q': _search.text.trim(),
        'page': '$page',
        if (widget.userId != null) 'user_id': '${widget.userId}',
        if (widget.roleName != null) 'role': widget.roleName!,
        'assigned_only': _assignedOnly ? '1' : '0',
      });
      if (!mounted || revision != _revision) return;
      final data = response['data'] as Map;
      final users = data['users'] as Map;
      setState(() {
        _roles = _maps(data['roles']);
        _users = _maps(users['data']);
        _page = (users['current_page'] as num).toInt();
        _lastPage = (users['last_page'] as num).toInt();
        if (widget.userId != null && _users.isNotEmpty) _choose(_users.first);
      });
    } catch (error) {
      if (!mounted || revision != _revision) return;
      setState(
        () => _error = error is AirmiusApiException
            ? error.userMessage
            : 'Nutzer konnten nicht geladen werden.',
      );
    } finally {
      if (mounted && revision == _revision) setState(() => _busy = false);
    }
  }

  void _choose(Map<String, dynamic> user) {
    if (_scroll.hasClients) _scroll.jumpTo(0);
    _target = user;
    _selected = _strings(user['roles']).toSet();
    _message = null;
  }

  Future<void> _save() async {
    final target = _target;
    if (_busy || target == null || !_dirty) return;
    final revision = ++_revision;
    setState(() {
      _busy = true;
      _error = null;
      _message = null;
    });
    try {
      final response = await widget.client.adminAssignUserRoles(
        (target['id'] as num).toInt(),
        {
          'roles': _selected.toList(),
          'expected_roles': _strings(target['roles']),
        },
      );
      if (!mounted || revision != _revision) return;
      final data = response['data'] as Map;
      setState(() {
        target['roles'] = _strings(data['roles']);
        _selected = _strings(data['roles']).toSet();
        _message =
            'Rollen gespeichert. Die Person wird über Änderungen benachrichtigt.';
      });
    } catch (error) {
      if (!mounted || revision != _revision) return;
      if (error is AirmiusApiException &&
          [401, 403, 404, 409].contains(error.statusCode)) {
        _clear();
      }
      setState(
        () => _error = error is AirmiusApiException
            ? error.userMessage
            : 'Rollen konnten nicht gespeichert werden.',
      );
    } finally {
      if (mounted && revision == _revision) {
        setState(() => _busy = false);
        if (_scroll.hasClients) _scroll.jumpTo(0);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final target = _target;
    return PopScope(
      canPop: !_busy && !_dirty,
      onPopInvokedWithResult: (popped, _) async {
        if (!popped && !_busy && await _canDiscard() && context.mounted) {
          Navigator.pop(context);
        }
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(
            widget.userId != null ? 'Rollen verwalten' : 'Nutzer zuweisen',
          ),
          actions: [
            IconButton(
              onPressed: _busy ? null : () => _load(_page),
              icon: const Icon(Icons.refresh),
              tooltip: 'Neu laden',
            ),
          ],
        ),
        body: SafeArea(
          child: Column(
            children: [
              if (target != null)
                Padding(
                  padding: const EdgeInsets.all(16),
                  child: SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: _busy || !_dirty ? null : _save,
                      icon: const Icon(Icons.save_outlined),
                      label: const Text('Rollen speichern'),
                    ),
                  ),
                ),
              if (_busy) const LinearProgressIndicator(),
              Expanded(
                child: ListView(
                  controller: _scroll,
                  padding: const EdgeInsets.all(16),
                  children: [
                    const Text(
                      'Änderungen gelten auf Plattformebene. Die Person erhält eine Benachrichtigung mit ihren aktuellen Berechtigungen.',
                    ),
                    const SizedBox(height: 12),
                    if (widget.userId == null && target == null) ...[
                      TextField(
                        controller: _search,
                        maxLength: 255,
                        enabled: !_busy,
                        decoration: const InputDecoration(
                          labelText: 'Name oder E-Mail suchen',
                        ),
                        onSubmitted: (_) => _load(),
                      ),
                      if (widget.roleName != null)
                        CheckboxListTile(
                          title: const Text(
                            'Nur dieser Rolle zugewiesene Personen',
                          ),
                          value: _assignedOnly,
                          onChanged: _busy
                              ? null
                              : (value) {
                                  _assignedOnly = value ?? false;
                                  _load();
                                },
                        ),
                      OutlinedButton.icon(
                        onPressed: _busy ? null : () => _load(),
                        icon: const Icon(Icons.search),
                        label: const Text('Suchen'),
                      ),
                      for (final user in _users)
                        Card(
                          child: ListTile(
                            title: Text('${user['name']}'),
                            subtitle: Text(
                              '${user['email']}\n${_strings(user['roles']).join(', ')}',
                            ),
                            selected: target?['id'] == user['id'],
                            trailing: const Icon(
                              Icons.manage_accounts_outlined,
                            ),
                            onTap: _busy
                                ? null
                                : () => setState(() => _choose(user)),
                          ),
                        ),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          IconButton(
                            onPressed: _busy || _page <= 1
                                ? null
                                : () => _load(_page - 1),
                            icon: const Icon(Icons.chevron_left),
                            tooltip: 'Zurück',
                          ),
                          Flexible(child: Text('$_page / $_lastPage')),
                          IconButton(
                            onPressed: _busy || _page >= _lastPage
                                ? null
                                : () => _load(_page + 1),
                            icon: const Icon(Icons.chevron_right),
                            tooltip: 'Weiter',
                          ),
                        ],
                      ),
                    ],
                    if (_error != null)
                      Text(
                        _error!,
                        style: TextStyle(
                          color: Theme.of(context).colorScheme.error,
                        ),
                      ),
                    if (_message != null) Text(_message!),
                    if (!_busy && _users.isEmpty && _error == null)
                      const Text('Keine zuweisbaren Personen gefunden.'),
                    if (target != null) ...[
                      if (widget.userId == null)
                        TextButton(
                          onPressed: _busy ? null : () => _load(_page),
                          child: const Text('Andere Person wählen'),
                        ),
                      Text(
                        'Rollen für ${target['name']}',
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                      if (widget.roleName != null)
                        Text(
                          'Gewünschte Rolle: ${widget.roleName}. Bestehende Rollen bleiben ausgewählt.',
                        ),
                      const SizedBox(height: 12),
                      for (final role in _roles)
                        Card(
                          child: CheckboxListTile(
                            title: Text('${role['name']}'),
                            subtitle: Text(
                              [
                                if (role['description'] != null)
                                  '${role['description']}',
                                ..._maps(
                                  role['permissions'],
                                ).map((p) => '${p['description']}'),
                              ].join('\n'),
                            ),
                            value: _selected.contains(role['name']),
                            onChanged: _busy || role['can_assign'] == false
                                ? null
                                : (value) => setState(() {
                                    if (value == true) {
                                      _selected.add('${role['name']}');
                                    } else {
                                      _selected.remove('${role['name']}');
                                    }
                                  }),
                          ),
                        ),
                    ],
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
