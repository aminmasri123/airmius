import 'dart:async';

import 'package:flutter/material.dart';

import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

class ChatContactPicker extends StatefulWidget {
  const ChatContactPicker({
    super.key,
    required this.selected,
    required this.onToggle,
    this.conversationId,
    this.initialUserId,
    this.initialUserName,
  });

  final Set<int> selected;
  final ValueChanged<int>? onToggle;
  final int? conversationId;
  final int? initialUserId;
  final String? initialUserName;

  @override
  State<ChatContactPicker> createState() => _ChatContactPickerState();
}

class _ChatContactPickerState extends State<ChatContactPicker> {
  Timer? _timer;
  String _query = '';
  int _revision = 0;
  int _page = 1;
  int _last = 1;
  bool _pending = true;
  bool _failed = false;
  Map<int, String> _contacts = {};

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_revision == 0) _load(1);
  }

  @override
  void dispose() {
    _timer?.cancel();
    super.dispose();
  }

  void _search(String query) {
    if (query.trim() == _query) return;
    _timer?.cancel();
    setState(() {
      _query = query.trim();
      _pending = true;
      _revision++;
    });
    _timer = Timer(const Duration(milliseconds: 260), () => _load(1));
  }

  Future<void> _load(int page) async {
    final services = AirmiusServicesScope.of(context);
    final session = services.authState.session;
    final revision = ++_revision;
    bool current() =>
        mounted &&
        _revision == revision &&
        session?.token == services.authState.session?.token;
    setState(() {
      _page = page;
      _pending = true;
      _failed = false;
    });
    try {
      final result = await services
          .clientForSession(session)
          .chatContactChoices(
            page: page,
            search: _query,
            conversationId: widget.conversationId,
          );
      if (!current()) return;
      final data = result['data'];
      final meta = result['meta'];
      if (data is! Map ||
          data['friends'] is! List ||
          meta is! Map ||
          meta['current_page'] != page ||
          meta['last_page'] is! int ||
          (meta['last_page'] as int) < 1) {
        throw const FormatException();
      }
      final last = meta['last_page'] as int;
      if (page > last) {
        await _load(last);
        return;
      }
      final contacts = {
        if (page == 1 && _query.isEmpty && widget.initialUserId != null)
          widget.initialUserId!: widget.initialUserName ?? '',
        for (final row in data['friends'] as List)
          row['id'] as int: row['name'] as String,
      };
      setState(() {
        _contacts = contacts;
        _last = last;
        _pending = false;
      });
    } catch (_) {
      if (current()) {
        setState(() {
          _pending = false;
          _failed = true;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        TextField(
          onChanged: _search,
          maxLength: 120,
          decoration: InputDecoration(
            labelText: t('chat.searchContacts'),
            counterText: '',
            prefixIcon: const Icon(Icons.search),
          ),
        ),
        if (_pending)
          const LinearProgressIndicator()
        else if (_failed)
          TextButton.icon(
            icon: const Icon(Icons.refresh),
            label: Text(t('common.retry')),
            onPressed: () => _load(_page),
          )
        else ...[
          if (_contacts.isEmpty)
            Padding(
              padding: const EdgeInsets.all(12),
              child: Text(t('chat.noContacts')),
            )
          else
            ConstrainedBox(
              constraints: BoxConstraints(
                maxHeight: MediaQuery.sizeOf(context).height * .35,
              ),
              child: Material(
                type: MaterialType.transparency,
                child: ListView(
                  key: ValueKey((_page, _query)),
                  primary: false,
                  shrinkWrap: true,
                  children: [
                    for (final contact in _contacts.entries)
                      ListTile(
                        key: ValueKey(contact.key),
                        contentPadding: const EdgeInsets.symmetric(
                          horizontal: 6,
                        ),
                        title: Text(
                          contact.value.isEmpty
                              ? t('chat.contact')
                              : contact.value,
                        ),
                        selected: widget.selected.contains(contact.key),
                        trailing: Icon(
                          widget.selected.contains(contact.key)
                              ? Icons.check_circle
                              : Icons.circle_outlined,
                        ),
                        onTap: widget.onToggle == null
                            ? null
                            : () => widget.onToggle!(contact.key),
                      ),
                  ],
                ),
              ),
            ),
          if (_last > 1)
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                IconButton(
                  tooltip: t('chat.previousContacts'),
                  onPressed: _page <= 1 ? null : () => _load(_page - 1),
                  icon: const Icon(Icons.chevron_left),
                ),
                Flexible(
                  child: Text(
                    '$_page / $_last',
                    textDirection: TextDirection.ltr,
                  ),
                ),
                IconButton(
                  tooltip: t('chat.nextContacts'),
                  onPressed: _page >= _last ? null : () => _load(_page + 1),
                  icon: const Icon(Icons.chevron_right),
                ),
              ],
            ),
        ],
      ],
    );
  }
}
