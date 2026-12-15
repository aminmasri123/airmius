import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../widgets/airmius_widgets.dart';
import 'support_helpdesk_screen.dart';

/// Permission-scoped support operations for support staff and platform admins.
///
/// The screen deliberately exposes only ticket workflow data. User secrets,
/// authentication tokens and internal diagnostics stay on the server.
class AdminSupportTicketScreen extends StatefulWidget {
  const AdminSupportTicketScreen({super.key, this.initialInbox = 'general'});
  final String initialInbox;

  @override
  State<AdminSupportTicketScreen> createState() =>
      _AdminSupportTicketScreenState();
}

class _AdminSupportTicketScreenState extends State<AdminSupportTicketScreen> {
  Future<AirmiusJson>? _future;
  static const _categories = [
    'technical',
    'club',
    'membership',
    'payment',
    'privacy',
    'safety',
  ];
  final _search = TextEditingController();
  String _query = '';
  String _priority = '';
  String _category = '';
  int? _clubId;
  bool _overdue = false;
  String _filter = 'all';
  int _page = 1;
  int _tenantPage = 1;
  bool _busy = false;
  late String _inbox = widget.initialInbox;
  int? _currentUserId;
  Map<String, dynamic> _inboxCopy = {};
  bool _canSafety = false;
  bool _canConfigureAlerts = false;
  bool _adminAlerts = true;

  String inboxText(String key) => _inboxCopy[key]?.toString() ?? key;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String t(String key) => AirmiusScope.of(context).t(key);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  Future<AirmiusJson> _load() async {
    final result = await _client.adminSupportTickets(
      page: _page,
      tenantPage: _tenantPage,
      inbox: _inbox,
      overdue: _overdue,
      status: _filter == 'all' ? null : _filter,
      query: _query,
      category: _category,
      priority: _priority,
      clubId: _clubId,
    );
    final data = result['data'] as Map<String, dynamic>? ?? {};
    final meta = data['pagination'] as Map?;
    _page = (meta?['current_page'] as num?)?.toInt() ?? _page;
    final tenantMeta = data['tenant_pagination'] as Map?;
    _tenantPage = (tenantMeta?['current_page'] as num?)?.toInt() ?? 1;
    _inboxCopy = Map<String, dynamic>.from(data['inbox_copy'] as Map? ?? {});
    final abilities = data['abilities'] as Map? ?? {};
    _canSafety = abilities['safety'] == true;
    _canConfigureAlerts = abilities['admin_alerts_configurable'] == true;
    _adminAlerts = data['support_admin_alerts'] != false;
    _currentUserId = data['current_user_id'] as int?;
    return result;
  }

  Future<void> _saveAdminAlerts(bool value) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await _client.updateSupportInboxPreferences(value);
      if (mounted) setState(() => _adminAlerts = value);
    } on AirmiusApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _reload() {
    setState(() {
      // Keep fast errors on the original future until FutureBuilder subscribes next frame.
      _future = _load()..ignore();
    });
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  void _applyFilters({bool reset = false}) {
    if (_busy) return;
    if (reset) {
      _search.clear();
      _priority = '';
      _category = '';
      _filter = 'all';
      _overdue = false;
      _clubId = null;
      _tenantPage = 1;
    }
    _query = _search.text.trim();
    _page = 1;
    _reload();
  }

  Future<void> _updateTicket(
    AirmiusSupportTicket ticket, {
    Map<String, dynamic>? values,
  }) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await _client.adminUpdateSupportTicket(ticket.id, values ?? {});
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(t('support.admin.saved'))));
      _reload();
    } on AirmiusApiException catch (error) {
      if (mounted) {
        if (error.statusCode == 403) _reload();
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _openEditor(AirmiusSupportTicket ticket) async {
    if (_busy) return;
    List<Map<String, dynamic>> assignees = [];
    if (ticket.canAssign) {
      setState(() => _busy = true);
      try {
        final result = await _client.supportTicket(ticket.id);
        final data = result['data'] as Map? ?? {};
        assignees = (data['assignees'] as List? ?? [])
            .whereType<Map>()
            .map((value) => Map<String, dynamic>.from(value))
            .toList();
      } on AirmiusApiException catch (error) {
        if (mounted) {
          ScaffoldMessenger.of(
            context,
          ).showSnackBar(SnackBar(content: Text(error.userMessage)));
          if (error.statusCode == 403) _reload();
        }
        return;
      } finally {
        if (mounted) setState(() => _busy = false);
      }
      if (!mounted) return;
    }
    var assigneeId =
        assignees.any((person) => person['id'] == ticket.assigneeId)
        ? ticket.assigneeId
        : null;
    final initialAssigneeId = assigneeId;
    var status = ticket.status;
    var priority = ticket.priority;
    var escalated = ticket.escalatedAt != null;
    var note = ticket.adminNote ?? '';
    final values = await showDialog<Map<String, dynamic>>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          scrollable: true,
          actionsPadding: const EdgeInsets.fromLTRB(12, 0, 12, 8),
          insetPadding: const EdgeInsets.symmetric(
            horizontal: 16,
            vertical: 12,
          ),
          title: Text(t('support.admin.editTitle')),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              if (ticket.canAssign)
                DropdownButtonFormField<int>(
                  initialValue: assigneeId,
                  isExpanded: true,
                  itemHeight: null,
                  decoration: InputDecoration(labelText: inboxText('assignee')),
                  items: [
                    DropdownMenuItem<int>(
                      value: null,
                      child: Text(inboxText('unassigned')),
                    ),
                    ...assignees.map(
                      (person) => DropdownMenuItem<int>(
                        value: person['id'] as int,
                        child: Text(person['name'].toString()),
                      ),
                    ),
                  ],
                  onChanged: (value) =>
                      setDialogState(() => assigneeId = value),
                ),
              DropdownButtonFormField<String>(
                initialValue: status,
                isExpanded: true,
                itemHeight: null,
                decoration: InputDecoration(
                  labelText: t('support.admin.status'),
                ),
                items:
                    [
                          'open',
                          'in_progress',
                          'waiting_user',
                          'resolved',
                          'closed',
                        ]
                        .map(
                          (value) => DropdownMenuItem(
                            value: value,
                            enabled: ticket.canSetStatus(value),
                            child: Text(_statusLabel(value)),
                          ),
                        )
                        .toList(),
                onChanged:
                    ticket.withdrawnAt != null ||
                        !(ticket.canEdit || ticket.canResolve)
                    ? null
                    : (value) => setDialogState(() {
                        if (value != null) status = value;
                      }),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: priority,
                isExpanded: true,
                itemHeight: null,
                decoration: InputDecoration(
                  labelText: t('support.admin.priority'),
                ),
                items: ['low', 'normal', 'high', 'urgent']
                    .map(
                      (value) => DropdownMenuItem(
                        value: value,
                        child: Text(_priorityLabel(value)),
                      ),
                    )
                    .toList(),
                onChanged: !ticket.canEdit
                    ? null
                    : (value) => setDialogState(() {
                        if (value != null) priority = value;
                      }),
              ),
              const SizedBox(height: 12),
              SwitchListTile.adaptive(
                contentPadding: EdgeInsets.zero,
                title: Text(t('support.admin.escalated')),
                value: escalated,
                onChanged: ticket.canEdit
                    ? (value) => setDialogState(() => escalated = value)
                    : null,
              ),
              TextFormField(
                initialValue: ticket.adminNote ?? '',
                onChanged: (value) => note = value,
                enabled: ticket.canEdit,
                minLines: 2,
                maxLines: 5,
                decoration: InputDecoration(
                  labelText: t('support.admin.note'),
                  hintText: t('support.admin.noteHint'),
                ),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, {
                if (status != ticket.status && ticket.canSetStatus(status))
                  'status': status,
                if (ticket.canEdit && priority != ticket.priority)
                  'priority': priority,
                if (ticket.canEdit && escalated != (ticket.escalatedAt != null))
                  'escalated': escalated,
                if (ticket.canEdit &&
                    note.trim() != (ticket.adminNote ?? '').trim())
                  'admin_note': note.trim(),
                if (ticket.canAssign && assigneeId != initialAssigneeId)
                  'assigned_to': assigneeId,
              }),
              child: Text(t('common.save')),
            ),
          ],
        ),
      ),
    );
    if (values != null && values.isNotEmpty && mounted) {
      await _updateTicket(ticket, values: values);
    }
  }

  String _statusLabel(String value) {
    return switch (value) {
      'in_progress' => t('support.ticketStatus.inProgress'),
      'waiting_user' => t('support.ticketStatus.waiting'),
      'resolved' => t('support.ticketStatus.resolved'),
      'closed' => t('support.ticketStatus.closed'),
      _ => t('support.ticketStatus.open'),
    };
  }

  String _priorityLabel(String value) => t('support.priority.$value');

  ({String subject, String total, String reset}) get _labels =>
      switch (AirmiusScope.of(context).language) {
        AirmiusLanguage.de => (
          subject: 'Betreff oder #Ticketnummer',
          total: 'Gesamt',
          reset: 'Filter zurücksetzen',
        ),
        AirmiusLanguage.en => (
          subject: 'Subject or #ticket number',
          total: 'Total',
          reset: 'Reset filters',
        ),
        AirmiusLanguage.fr => (
          subject: 'Objet ou n° de ticket (#)',
          total: 'Total',
          reset: 'Réinitialiser les filtres',
        ),
        AirmiusLanguage.ar => (
          subject: 'الموضوع أو رقم التذكرة مع #',
          total: 'الإجمالي',
          reset: 'إعادة ضبط عوامل التصفية',
        ),
      };

  Widget _selectFilter(
    String name,
    String label,
    String selected,
    Map<String, String> items,
    ValueChanged<String> change,
  ) {
    return DropdownButtonFormField<String>(
      key: ValueKey('support-$name'),
      initialValue: selected,
      decoration: InputDecoration(labelText: label),
      isExpanded: true,
      itemHeight: null,
      items: [
        DropdownMenuItem(value: '', child: Text(t('adminNative.all'))),
        for (final item in items.entries)
          DropdownMenuItem(
            value: item.key,
            child: Text(
              item.value,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
            ),
          ),
      ],
      onChanged: _busy
          ? null
          : (next) {
              if (next == null || next == selected) return;
              change(next);
              _applyFilters();
            },
    );
  }

  Widget _ticketFilters(
    List<JsonMap> tenants,
    Map? pagination,
    Map? tenantMeta,
  ) {
    final last = (tenantMeta?['last_page'] as num?)?.toInt() ?? 1;
    final labels = MaterialLocalizations.of(context);
    final clubs = {
      for (final tenant in tenants)
        if (tenant['club_id'] != null)
          tenant['club_id'].toString(): tenant['club_name']?.toString() ?? '–',
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          key: const ValueKey('support-search'),
          enabled: !_busy,
          controller: _search,
          textInputAction: TextInputAction.search,
          maxLength: 120,
          decoration: InputDecoration(
            labelText: _labels.subject,
            suffixIcon: IconButton(
              icon: const Icon(Icons.search),
              tooltip: MaterialLocalizations.of(context).searchFieldLabel,
              onPressed: _busy ? null : () => _applyFilters(),
            ),
          ),
          onSubmitted: (_) => _applyFilters(),
        ),
        _selectFilter('priority', t('support.priority'), _priority, {
          for (final value in ['low', 'normal', 'high', 'urgent'])
            value: _priorityLabel(value),
        }, (value) => _priority = value),
        _selectFilter('category', t('support.category'), _category, {
          for (final value in _categories) value: t('support.category.$value'),
        }, (value) => _category = value),
        if (clubs.isNotEmpty &&
            (_clubId == null || clubs.containsKey('$_clubId')))
          _selectFilter(
            'club',
            t('support.category.club'),
            _clubId?.toString() ?? '',
            clubs,
            (value) => _clubId = int.tryParse(value),
          ),
        if (last > 1)
          Wrap(
            key: const ValueKey('support-club-pager'),
            alignment: WrapAlignment.center,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              Text(
                "${t('support.category.club')} · ${_labels.total} ${tenantMeta?['total']}",
              ),
              IconButton(
                key: const ValueKey('support-club-prev'),
                tooltip:
                    "${t('support.category.club')} · ${labels.previousPageTooltip}",
                onPressed: _busy || _tenantPage <= 1
                    ? null
                    : () {
                        _tenantPage--;
                        _reload();
                      },
                icon: const Icon(Icons.chevron_left),
              ),
              Text('$_tenantPage / $last', textDirection: TextDirection.ltr),
              IconButton(
                key: const ValueKey('support-club-next'),
                tooltip:
                    "${t('support.category.club')} · ${labels.nextPageTooltip}",
                onPressed: _busy || _tenantPage >= last
                    ? null
                    : () {
                        _tenantPage++;
                        _reload();
                      },
                icon: const Icon(Icons.chevron_right),
              ),
            ],
          ),
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            FilterChip(
              label: Text(t('support.admin.filterOverdue')),
              selected: _overdue,
              onSelected: _busy
                  ? null
                  : (value) {
                      _overdue = value;
                      _applyFilters();
                    },
            ),
            TextButton(
              key: const ValueKey('support-reset'),
              onPressed: _busy ? null : () => _applyFilters(reset: true),
              child: Text(_labels.reset),
            ),
          ],
        ),
        if (pagination?['total'] != null)
          Text(
            '${_labels.total} · ${pagination!['total']}',
            semanticsLabel: '${_labels.total} ${pagination['total']}',
          ),
      ],
    );
  }

  String _date(DateTime? value) {
    if (value == null) return '–';
    final local = value.toLocal();
    return '${local.day.toString().padLeft(2, '0')}.${local.month.toString().padLeft(2, '0')}.${local.year} ${local.hour.toString().padLeft(2, '0')}:${local.minute.toString().padLeft(2, '0')}';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          t('support.admin.title'),
          style: const TextStyle(fontWeight: FontWeight.w900),
        ),
        actions: [
          IconButton(
            tooltip: t('common.refresh'),
            onPressed: _busy ? null : _reload,
            icon: const Icon(Icons.refresh_outlined),
          ),
        ],
      ),
      body: FutureBuilder<AirmiusJson>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final error = snapshot.error;
            final forbidden =
                error is AirmiusApiException && error.statusCode == 403;
            return Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(16),
                child: Column(
                  children: [
                    if (forbidden)
                      Text(t('adminHub.forbiddenBody'))
                    else
                      FilledButton.icon(
                        onPressed: _reload,
                        icon: const Icon(Icons.refresh_outlined),
                        label: Text(t('common.retry')),
                      ),
                    // A specific club or the safety inbox can be revoked while the general inbox is still available.
                    if (_clubId != null ||
                        _inbox != 'general' ||
                        _query.isNotEmpty)
                      TextButton(
                        key: const ValueKey('support-reset'),
                        onPressed: () {
                          _inbox = 'general';
                          _applyFilters(reset: true);
                        },
                        child: Text(_labels.reset),
                      ),
                  ],
                ),
              ),
            );
          }
          final data = snapshot.data?['data'] is JsonMap
              ? snapshot.data!['data'] as JsonMap
              : <String, dynamic>{};
          final summary = data['summary'] is JsonMap
              ? data['summary'] as JsonMap
              : <String, dynamic>{};
          final rawTickets = data['tickets'];
          final pagination = data['pagination'] as Map?;
          final last = (pagination?['last_page'] as num?)?.toInt() ?? 1;
          final labels = MaterialLocalizations.of(context);
          final tickets = rawTickets is List
              ? rawTickets
                    .whereType<JsonMap>()
                    .map(AirmiusSupportTicket.fromJson)
                    .toList()
              : const <AirmiusSupportTicket>[];
          final tenantMeta = data['tenant_pagination'] as Map?;
          final tenantLast = (tenantMeta?['last_page'] as num?)?.toInt() ?? 1;
          final selected = data['selected_tenant'];
          final rawTenants = data['tenants'];
          final tenants = rawTenants is List
              ? rawTenants.whereType<JsonMap>().toList()
              : const <JsonMap>[];
          return PageFrame(
            title: t('support.admin.title'),
            subtitle: t('support.admin.subtitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AirmiusPanel(
                  gradient: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Eyebrow(t('support.admin.eyebrow')),
                      DropdownButtonFormField<String>(
                        initialValue: _inbox,
                        isExpanded: true,
                        itemHeight: null,
                        items: [
                          DropdownMenuItem(
                            value: 'general',
                            child: Text(inboxText('general')),
                          ),
                          if (_canSafety)
                            DropdownMenuItem(
                              value: 'safety',
                              child: Text(inboxText('safety')),
                            ),
                        ],
                        onChanged: _busy
                            ? null
                            : (value) {
                                if (value != null) {
                                  _inbox = value;
                                  _applyFilters(reset: true);
                                }
                              },
                      ),
                      if (_canConfigureAlerts)
                        SwitchListTile.adaptive(
                          title: Text(inboxText('admin_alerts')),
                          subtitle: Text(inboxText('admin_alerts_hint')),
                          value: _adminAlerts,
                          onChanged: _busy ? null : _saveAdminAlerts,
                        ),
                      const SizedBox(height: 7),
                      Text(
                        t('support.admin.headline'),
                        style: Theme.of(context).textTheme.headlineSmall
                            ?.copyWith(fontWeight: FontWeight.w900),
                      ),
                      const SizedBox(height: 7),
                      Text(t('support.admin.body')),
                      const SizedBox(height: 14),
                      Wrap(
                        spacing: 10,
                        runSpacing: 10,
                        children: [
                          Metric(
                            value: '${summary['open'] ?? 0}',
                            label: t('support.admin.metricOpen'),
                          ),
                          Metric(
                            value: '${summary['urgent'] ?? 0}',
                            label: t('support.admin.metricUrgent'),
                          ),
                          Metric(
                            value: '${summary['overdue'] ?? 0}',
                            label: t('support.admin.metricOverdue'),
                          ),
                          Metric(
                            value: '${summary['escalated'] ?? 0}',
                            label: t('support.admin.metricEscalated'),
                          ),
                          Metric(
                            value: '${summary['response_overdue'] ?? 0}',
                            label: t('support.admin.metricResponseOverdue'),
                          ),
                        ],
                      ),
                    ],
                  ),
                ),
                if (tenants.isNotEmpty) ...[
                  const SizedBox(height: 14),
                  AirmiusPanel(
                    child: ExpansionTile(
                      tilePadding: EdgeInsets.zero,
                      initiallyExpanded: tenants.length <= 5 && tenantLast == 1,
                      title: Text(t('support.admin.tenants')),
                      subtitle: tenantLast > 1
                          ? Text(
                              '$_tenantPage / $tenantLast',
                              textDirection: TextDirection.ltr,
                            )
                          : null,
                      children: [
                        Text(t('support.admin.tenantsBody')),
                        const SizedBox(height: 10),
                        for (final tenant in tenants) ...[
                          ListTile(
                            contentPadding: EdgeInsets.zero,
                            leading: const Icon(Icons.apartment_outlined),
                            title: Text(
                              '${tenant['club_name'] ?? ''}',
                              style: const TextStyle(
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                            subtitle: Text(
                              '${tenant['open'] ?? 0} ${t('support.admin.filterOpen').toLowerCase()} · ${tenant['overdue'] ?? 0} ${t('support.admin.filterOverdue').toLowerCase()}',
                            ),
                            trailing: StatusPill(
                              '${tenant['sla_health_percent'] ?? 100}%',
                              color:
                                  (tenant['overdue'] is num &&
                                      (tenant['overdue'] as num) > 0)
                                  ? Theme.of(context).colorScheme.error
                                  : Theme.of(context).colorScheme.secondary,
                            ),
                          ),
                          if (tenant != tenants.last) const Divider(height: 1),
                        ],
                      ],
                    ),
                  ),
                ],
                const SizedBox(height: 14),
                _ticketFilters(
                  [...tenants, if (selected is JsonMap) selected],
                  pagination,
                  tenantMeta,
                ),
                SingleChildScrollView(
                  scrollDirection: Axis.horizontal,
                  child: Row(
                    children: [
                      _filterChip('all', t('adminNative.all')),
                      _filterChip('open', t('support.admin.filterOpen')),
                      _filterChip(
                        'in_progress',
                        t('support.ticketStatus.inProgress'),
                      ),
                      _filterChip(
                        'waiting_user',
                        t('support.ticketStatus.waiting'),
                      ),
                      _filterChip(
                        'resolved',
                        t('support.ticketStatus.resolved'),
                      ),
                      _filterChip('closed', _statusLabel('closed')),
                    ],
                  ),
                ),
                if (last > 1)
                  Wrap(
                    alignment: WrapAlignment.center,
                    crossAxisAlignment: WrapCrossAlignment.center,
                    children: [
                      IconButton(
                        tooltip: labels.previousPageTooltip,
                        onPressed: _busy || _page <= 1
                            ? null
                            : () {
                                _page--;
                                _reload();
                              },
                        icon: const Icon(Icons.chevron_left),
                      ),
                      Text('$_page / $last', textDirection: TextDirection.ltr),
                      IconButton(
                        tooltip: labels.nextPageTooltip,
                        onPressed: _busy || _page >= last
                            ? null
                            : () {
                                _page++;
                                _reload();
                              },
                        icon: const Icon(Icons.chevron_right),
                      ),
                    ],
                  ),
                if (_busy) ...[
                  const SizedBox(height: 10),
                  const LinearProgressIndicator(minHeight: 3),
                ],
                const SizedBox(height: 14),
                if (tickets.isEmpty)
                  AirmiusPanel(child: Text(t('support.admin.empty')))
                else
                  ...tickets.map(_ticketCard),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _filterChip(String value, String label) {
    return Padding(
      padding: const EdgeInsetsDirectional.only(end: 8),
      child: ChoiceChip(
        selected: _filter == value,
        label: Text(label),
        onSelected: (_) {
          if (_busy || _filter == value) return;
          _filter = value;
          _applyFilters();
        },
      ),
    );
  }

  Widget _ticketCard(AirmiusSupportTicket ticket) {
    final theme = Theme.of(context);
    final requester =
        ticket.requesterName ?? t('support.admin.unknownRequester');
    return Padding(
      key: ValueKey('support-ticket-${ticket.id}'),
      padding: const EdgeInsets.only(bottom: 12),
      child: AirmiusPanel(
        borderColor: ticket.isOverdue
            ? theme.colorScheme.error
            : ticket.priority == 'urgent'
            ? theme.colorScheme.secondary
            : null,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    ticket.subject,
                    style: theme.textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                ),
                if (ticket.canEdit ||
                    ticket.canAssign ||
                    (ticket.canResolve && ticket.withdrawnAt == null))
                  IconButton(
                    tooltip: t('support.admin.edit'),
                    onPressed: _busy ? null : () => _openEditor(ticket),
                    icon: const Icon(Icons.edit_outlined),
                  ),
              ],
            ),
            if (ticket.canAssign &&
                _currentUserId != null &&
                ticket.assigneeId != _currentUserId)
              TextButton.icon(
                onPressed: _busy
                    ? null
                    : () => _updateTicket(
                        ticket,
                        values: {'assigned_to': _currentUserId},
                      ),
                icon: const Icon(Icons.person_add_alt_1),
                label: Text(inboxText('assign_me')),
              ),
            const SizedBox(height: 5),
            TextButton.icon(
              onPressed: () => Navigator.of(context)
                  .push(
                    MaterialPageRoute<void>(
                      builder: (_) =>
                          SupportTicketDetailScreen(ticketId: ticket.id),
                    ),
                  )
                  .then((_) {
                    if (mounted) _reload();
                  }),
              icon: const Icon(Icons.forum_outlined),
              label: Text(t('support.reply')),
            ),
            Text(
              [
                requester,
                '#${ticket.id}',
                _categories.contains(ticket.category)
                    ? t('support.category.${ticket.category}')
                    : ticket.category,
                if (ticket.clubName?.isNotEmpty == true) ticket.clubName!,
              ].join(' · '),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                Chip(
                  label: Text(
                    ticket.withdrawnAt != null
                        ? AirmiusScope.of(
                            context,
                          ).t('support.lifecycle.withdrawn')
                        : _statusLabel(ticket.status),
                  ),
                ),
                Chip(label: Text(_priorityLabel(ticket.priority))),
                if (ticket.isOverdue)
                  Chip(
                    avatar: const Icon(Icons.warning_amber_outlined, size: 18),
                    label: Text(t('support.admin.overdue')),
                  ),
                if (ticket.responseOverdue)
                  Chip(
                    avatar: const Icon(Icons.reply_all_outlined, size: 18),
                    label: Text(t('support.admin.responseOverdue')),
                  ),
                if (ticket.resolutionOverdue)
                  Chip(
                    avatar: const Icon(Icons.timer_off_outlined, size: 18),
                    label: Text(t('support.admin.resolutionOverdue')),
                  ),
                if (ticket.escalatedAt != null)
                  Chip(
                    avatar: const Icon(Icons.trending_up_outlined, size: 18),
                    label: Text(t('support.admin.escalated')),
                  ),
              ],
            ),
            const SizedBox(height: 7),
            Text(
              t(
                'support.admin.slaDue',
              ).replaceFirst('{date}', _date(ticket.dueAt)),
              style: theme.textTheme.bodySmall,
            ),
            const SizedBox(height: 3),
            Text(
              t(
                'support.admin.responseDue',
              ).replaceFirst('{date}', _date(ticket.responseDueAt)),
              style: theme.textTheme.bodySmall,
            ),
            if (ticket.assigneeName != null) ...[
              const SizedBox(height: 3),
              Text(
                t(
                  'support.admin.assignedTo',
                ).replaceFirst('{name}', ticket.assigneeName!),
                style: theme.textTheme.bodySmall,
              ),
            ],
            if (ticket.adminNote?.isNotEmpty == true) ...[
              const SizedBox(height: 8),
              Text(ticket.adminNote!),
            ],
            const SizedBox(height: 8),
            Text(ticket.message, maxLines: 4, overflow: TextOverflow.ellipsis),
          ],
        ),
      ),
    );
  }
}
