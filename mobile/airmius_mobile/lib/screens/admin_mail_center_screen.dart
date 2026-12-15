import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../widgets/airmius_widgets.dart';

class AdminMailCenterScreen extends StatefulWidget {
  const AdminMailCenterScreen({super.key});

  @override
  State<AdminMailCenterScreen> createState() => _AdminMailCenterScreenState();
}

class _AdminMailCenterScreenState extends State<AdminMailCenterScreen> {
  Future<AirmiusJson>? _future;
  String _section = 'deliveries';
  bool _busy = false;
  bool _choosingSender = false;
  static const _statuses = [
    'sent',
    'failed',
    'skipped',
    'resolved',
    'queued',
    'scheduled',
    'cancelled',
  ];
  String _status = '';
  String _type = '';
  int _page = 1;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String t(String key) => AirmiusScope.of(context).t(key);

  String _deliveryTime(Object? value) {
    final time = DateTime.tryParse('$value')?.toLocal();
    if (time == null) return '—';
    final labels = MaterialLocalizations.of(context);
    final clock = labels.formatTimeOfDay(
      TimeOfDay.fromDateTime(time),
      alwaysUse24HourFormat: MediaQuery.alwaysUse24HourFormatOf(context),
    );
    return '${labels.formatShortDate(time)} · $clock';
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  final _queueSearch = TextEditingController();
  String _queueName = '';
  String _auditCategory = '';
  final _pages = <String, int>{};
  int _loadVersion = 0;

  @override
  void dispose() {
    _queueSearch.dispose();
    super.dispose();
  }

  Future<AirmiusJson> _load() async {
    final version = ++_loadVersion;
    final result = await _client.adminMailDashboard(
      status: _status,
      type: _type,
      page: _page,
      auditCategory: _auditCategory,
      queueName: _queueName,
      auditPage: _pages['audit'],
      jobsPage: _pages['jobs'],
      groupsPage: _pages['groups'],
      failuresPage: _pages['failures'],
    );
    if (!mounted || version != _loadVersion) return result;
    final data = _mailMap(result['data']);
    final queue = _mailMap(data['queue']);
    int current(dynamic pagination) {
      final value = _mailInt(_mailMap(pagination)['current_page']);
      return value > 0 ? value : 1;
    }

    _page = current(data['pagination']);
    for (final section in ['groups', 'jobs', 'failures']) {
      _pages[section] = current(queue['${section}_pagination']);
    }
    if (_mailMap(data['abilities'])['manage_secrets'] == true) {
      _pages['audit'] = current(data['audit_pagination']);
    } else {
      _pages.remove('audit');
      _auditCategory = '';
      if (_section == 'audit') _section = 'senders';
    }
    return result;
  }

  String get _auditLabel => switch (AirmiusScope.of(context).language) {
    AirmiusLanguage.de => 'Mailbox-Audit',
    AirmiusLanguage.fr => 'Journal des expéditeurs',
    AirmiusLanguage.ar => 'سجل المرسلين',
    _ => 'Sender audit',
  };

  Widget _historyPages(String name, dynamic raw) {
    final meta = _mailMap(raw);
    final current = _mailInt(meta['current_page']);
    final last = _mailInt(meta['last_page']);
    if (last <= 1) return const SizedBox.shrink();
    final labels = MaterialLocalizations.of(context);
    void go(int page) {
      _pages[name] = page;
      _reload();
    }

    return Wrap(
      alignment: WrapAlignment.center,
      crossAxisAlignment: WrapCrossAlignment.center,
      children: [
        IconButton(
          key: ValueKey('mail-$name-prev'),
          tooltip: labels.previousPageTooltip,
          icon: const Icon(Icons.chevron_left),
          onPressed: _busy || current <= 1 ? null : () => go(current - 1),
        ),
        Semantics(
          liveRegion: true,
          child: Text(
            '$current / $last · ${meta['total']}',
            textDirection: TextDirection.ltr,
          ),
        ),
        IconButton(
          key: ValueKey('mail-$name-next'),
          tooltip: labels.nextPageTooltip,
          icon: const Icon(Icons.chevron_right),
          onPressed: _busy || current >= last ? null : () => go(current + 1),
        ),
      ],
    );
  }

  Widget _audits(AirmiusJson data) {
    if (_mailMap(data['abilities'])['manage_secrets'] != true) {
      return const SizedBox.shrink();
    }
    final audits = _mailList(data['audits']);
    final categories = <String>{
      ..._mailList(
        data['audit_categories'],
      ).whereType<String>().where((s) => s.isNotEmpty),
      if (_auditCategory.isNotEmpty) _auditCategory,
    };
    final passwordChanged = switch (AirmiusScope.of(context).language) {
      AirmiusLanguage.de => 'Passwort wurde neu gesetzt.',
      AirmiusLanguage.fr => 'Mot de passe modifié.',
      AirmiusLanguage.ar => 'تم تغيير كلمة المرور.',
      _ => 'Password changed.',
    };
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        DropdownButtonFormField<String>(
          key: const ValueKey('mail-audit-category'),
          initialValue: _auditCategory,
          isExpanded: true,
          itemHeight: null,
          decoration: InputDecoration(labelText: t('platformAdmin.category')),
          items: [
            DropdownMenuItem(value: '', child: Text(t('adminNative.all'))),
            for (final category in categories)
              DropdownMenuItem(value: category, child: Text(category)),
          ],
          onChanged: _busy
              ? null
              : (value) {
                  _auditCategory = value ?? '';
                  _pages['audit'] = 1;
                  _reload();
                },
        ),
        _historyPages('audit', data['audit_pagination']),
        if (audits.isEmpty) EmptyPanel(t('mailAdmin.noResults')),
        for (final entry in audits.map(_mailMap))
          Padding(
            padding: const EdgeInsets.only(top: 12),
            child: AirmiusPanel(
              title: '${entry['category']} · ${entry['action']}',
              child: Text(
                [
                  _deliveryTime(entry['created_at']),
                  if (entry['actor_id'] != null) '#${entry['actor_id']}',
                  if (_mailMap(entry['after'])['password_changed'] == true)
                    passwordChanged,
                  if (_mailMap(entry['after'])['from_address'] != null)
                    '${_mailMap(entry['after'])['from_address']}',
                  if (_mailMap(entry['after'])['error'] != null)
                    '${_mailMap(entry['after'])['error']}',
                ].join('\n'),
              ),
            ),
          ),
      ],
    );
  }

  void _reload() {
    setState(() {
      _future = _load();
    });
  }

  Future<void> _run(
    Future<AirmiusJson> Function() action,
    String success, {
    bool requireReceipt = false,
  }) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final result = await action();
      if (!mounted) return;
      final confirmed =
          result['queued'] != true &&
          (!requireReceipt || _mailMap(result['data'])['processed'] == true);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(confirmed ? success : t('mailAdmin.failed'))),
      );
      _reload();
    } on AirmiusApiException catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(
          context,
        ).showSnackBar(SnackBar(content: Text(error.userMessage)));
        if (error.statusCode == 403 || error.statusCode == 409) _reload();
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(
          t('mailAdmin.title'),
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
            final denied =
                error is AirmiusApiException && error.statusCode == 403;
            return Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(24),
                child: Column(
                  children: [
                    Text(
                      t(
                        denied
                            ? 'adminHub.forbiddenBody'
                            : 'adminHub.loadFailed',
                      ),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 12),
                    FilledButton.icon(
                      onPressed: _reload,
                      icon: const Icon(Icons.refresh_outlined),
                      label: Text(t('common.retry')),
                    ),
                  ],
                ),
              ),
            );
          }
          final data = _mailMap(snapshot.data?['data']);
          return PageFrame(
            title: t('mailAdmin.title'),
            subtitle: t('mailAdmin.subtitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _hero(data),
                const SizedBox(height: 14),
                _tabs(data),
                if (_busy) ...[
                  const SizedBox(height: 10),
                  const LinearProgressIndicator(minHeight: 3),
                ],
                const SizedBox(height: 14),
                if (_section == 'deliveries') _deliveryFilters(data),
                _content(data),
              ],
            ),
          );
        },
      ),
    );
  }

  Widget _hero(AirmiusJson data) {
    final summary = _mailMap(data['summary']);
    final queue = _mailMap(data['queue']);
    return AirmiusPanel(
      gradient: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Eyebrow(t('mailAdmin.eyebrow')),
          const SizedBox(height: 7),
          Text(
            t('mailAdmin.headline'),
            style: Theme.of(
              context,
            ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 7),
          Text(t('mailAdmin.body')),
          const SizedBox(height: 15),
          Wrap(
            spacing: 9,
            runSpacing: 9,
            children: [
              _MailMetric(
                value: '${_mailInt(summary['last_24h'])}',
                label: t('mailAdmin.last24h'),
              ),
              _MailMetric(
                value: '${_mailInt(summary['failed'])}',
                label: t('mailAdmin.failed'),
              ),
              _MailMetric(
                value: '${_mailInt(queue['pending_jobs'])}',
                label: t('mailAdmin.pendingJobs'),
              ),
              _MailMetric(
                value: '${_mailInt(queue['failed_jobs'])}',
                label: t('mailAdmin.failedJobs'),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _tabs(AirmiusJson data) {
    final tabs = {
      'deliveries': t('mailAdmin.deliveries'),
      'senders': t('mailAdmin.senders'),
      'rules': t('mailAdmin.rules'),
      'queue': t('mailAdmin.queue'),
      if (_mailMap(data['abilities'])['manage_secrets'] == true)
        'audit': _auditLabel,
    };
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: tabs.entries
            .map(
              (entry) => Padding(
                padding: const EdgeInsetsDirectional.only(end: 8),
                child: ChoiceChip(
                  selected: _section == entry.key,
                  label: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 7),
                    child: Text(entry.value),
                  ),
                  onSelected: (_) => setState(() => _section = entry.key),
                ),
              ),
            )
            .toList(),
      ),
    );
  }

  Widget _content(AirmiusJson data) => switch (_section) {
    'senders' => _senders(data),
    'rules' => _rules(data),
    'queue' => _queue(data),
    'audit' => _audits(data),
    _ => _deliveries(data),
  };

  Widget _deliveryFilters(AirmiusJson data) {
    final meta = _mailMap(data['pagination']);
    final current = _mailInt(meta['current_page']);
    final last = _mailInt(meta['last_page']);
    final types = <String>{
      ..._mailList(
        data['types'],
      ).whereType<String>().where((s) => s.isNotEmpty),
      if (_type.isNotEmpty) _type,
    };
    final labels = MaterialLocalizations.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        DropdownButtonFormField<String>(
          key: const ValueKey('mail-status-filter'),
          initialValue: _status,
          isExpanded: true,
          itemHeight: null,
          decoration: InputDecoration(labelText: t('adminNative.status')),
          items: [
            DropdownMenuItem(value: '', child: Text(t('adminNative.all'))),
            for (final status in _statuses)
              DropdownMenuItem(
                value: status,
                child: Text(t('mailAdmin.status.$status')),
              ),
          ],
          onChanged: _busy
              ? null
              : (value) {
                  _status = value ?? '';
                  _page = 1;
                  _reload();
                },
        ),
        if (types.isNotEmpty) ...[
          const SizedBox(height: 10),
          DropdownButtonFormField<String>(
            key: const ValueKey('mail-type-filter'),
            initialValue: _type,
            isExpanded: true,
            itemHeight: null,
            decoration: InputDecoration(labelText: t('commerceOps.type')),
            items: [
              DropdownMenuItem(value: '', child: Text(t('adminNative.all'))),
              for (final type in types)
                DropdownMenuItem(value: type, child: Text(type)),
            ],
            onChanged: _busy
                ? null
                : (value) {
                    _type = value ?? '';
                    _page = 1;
                    _reload();
                  },
          ),
        ],
        Wrap(
          alignment: WrapAlignment.spaceBetween,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            if (meta['total'] != null)
              Semantics(
                liveRegion: true,
                child: Text("${t('mailAdmin.count')} · ${meta['total']}"),
              ),
            if (_status.isNotEmpty || _type.isNotEmpty)
              TextButton(
                key: const ValueKey('mail-reset'),
                onPressed: _busy
                    ? null
                    : () {
                        _status = '';
                        _type = '';
                        _page = 1;
                        _reload();
                      },
                child: Text(t('mailAdmin.resetFilters')),
              ),
          ],
        ),
        if (last > 1)
          Wrap(
            alignment: WrapAlignment.center,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              IconButton(
                tooltip: labels.previousPageTooltip,
                icon: const Icon(Icons.chevron_left),
                onPressed: _busy || current <= 1
                    ? null
                    : () {
                        _page = current - 1;
                        _reload();
                      },
              ),
              Semantics(
                liveRegion: true,
                child: Text(
                  '$current / $last',
                  textDirection: TextDirection.ltr,
                ),
              ),
              IconButton(
                tooltip: labels.nextPageTooltip,
                icon: const Icon(Icons.chevron_right),
                onPressed: _busy || current >= last
                    ? null
                    : () {
                        _page = current + 1;
                        _reload();
                      },
              ),
            ],
          ),
        const SizedBox(height: 14),
      ],
    );
  }

  Widget _deliveries(AirmiusJson data) {
    final values = _mailList(data['deliveries']);
    final categories = _mailList(
      data['categories'],
    ).map((value) => '$value').toList();
    if (values.isEmpty) {
      return EmptyPanel(
        t(
          _type.isNotEmpty || _status.isNotEmpty
              ? 'mailAdmin.noResults'
              : 'mailAdmin.noDeliveries',
        ),
      );
    }
    return Column(
      children: values.map((raw) {
        final item = _mailMap(raw);
        final recipient = _mailMap(item['recipient']);
        final status = _statuses.contains(item['status'])
            ? item['status'] as String
            : 'unknown';
        final canResolve =
            (status == 'failed' || status == 'skipped') &&
            item['resolvable'] != false;
        return Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: AirmiusPanel(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  '${item['mail_type'] ?? '—'}',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w900,
                  ),
                ),
                const SizedBox(height: 8),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: StatusPill(t('mailAdmin.status.$status')),
                ),
                const SizedBox(height: 10),
                Text(
                  '${recipient['name'] ?? '—'} · ${recipient['email'] ?? '—'}\n'
                  '${item['used_category'] ?? item['primary_category'] ?? '—'} · '
                  '${_deliveryTime(item['sent_at'] ?? item['created_at'])}',
                ),
                if ('${item['error_message'] ?? ''}'.isNotEmpty) ...[
                  const SizedBox(height: 8),
                  Text(
                    '${item['error_message']}',
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ],
                ExpansionTile(
                  key: ValueKey("mail-details-${item['id']}"),
                  tilePadding: EdgeInsets.zero,
                  expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
                  title: Text(t('mailAdmin.details')),
                  children: [
                    Text(
                      "${t('mailAdmin.attempts')} · ${item['attempts'] ?? 0}",
                    ),
                    if (item['from_address'] != null)
                      Text(
                        "${t('mailAdmin.address')} · ${item['from_address']}",
                      ),
                    if (item['mailer'] != null) Text("${item['mailer']}"),
                    if (item['last_attempt_at'] != null)
                      Text(
                        "${t('mailAdmin.lastAttempt')} · ${_deliveryTime(item['last_attempt_at'])}",
                      ),
                    if (item['scheduled_at'] != null)
                      Text(
                        "${t('mailAdmin.status.scheduled')} · ${_deliveryTime(item['scheduled_at'])}",
                      ),
                    if (item['cancelled_at'] != null)
                      Text(
                        "${t('mailAdmin.status.cancelled')} · ${_deliveryTime(item['cancelled_at'])}",
                      ),
                  ],
                ),
                if (canResolve)
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      if (item['resendable'] == true)
                        OutlinedButton.icon(
                          onPressed: _busy
                              ? null
                              : () => _resend(item, categories),
                          icon: const Icon(Icons.replay_outlined),
                          label: Text(t('mailAdmin.resend')),
                        ),
                      OutlinedButton.icon(
                        onPressed: _busy ? null : () => _resolve(item),
                        icon: const Icon(Icons.task_alt_outlined),
                        label: Text(t('mailAdmin.resolve')),
                      ),
                    ],
                  ),
              ],
            ),
          ),
        );
      }).toList(),
    );
  }

  Widget _senders(AirmiusJson data) {
    final canManageSecrets =
        _mailMap(data['abilities'])['manage_secrets'] == true;
    final values = _mailList(data['senders']);
    if (values.isEmpty) return EmptyPanel(t('mailAdmin.noSenders'));
    return Column(
      children: values.map((raw) {
        final sender = _mailMap(raw);
        return Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: AirmiusPanel(
            title: '${sender['category'] ?? '—'}',
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  '${sender['name'] ?? '—'} · ${sender['address'] ?? '—'}\n'
                  '${sender['mailer'] ?? '—'} · ${sender['host'] ?? '—'}:${sender['port'] ?? '—'}',
                ),
                const SizedBox(height: 10),
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: StatusPill(
                    sender['ready'] == true
                        ? t('mailAdmin.ready')
                        : t('mailAdmin.notReady'),
                  ),
                ),
                if (canManageSecrets) ...[
                  const SizedBox(height: 12),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      OutlinedButton.icon(
                        onPressed: _busy ? null : () => _editSender(sender),
                        icon: const Icon(Icons.edit_outlined),
                        label: Text(t('common.edit')),
                      ),
                      OutlinedButton.icon(
                        onPressed: _busy
                            ? null
                            : () => _run(
                                () => _client.adminTestMailSender(
                                  '${sender['category']}',
                                ),
                                t('mailAdmin.testSent'),
                                requireReceipt: true,
                              ),
                        icon: const Icon(Icons.mark_email_read_outlined),
                        label: Text(t('mailAdmin.sendTest')),
                      ),
                    ],
                  ),
                ],
              ],
            ),
          ),
        );
      }).toList(),
    );
  }

  Widget _rules(AirmiusJson data) {
    final preferences = _mailMap(data['preferences']);
    return AirmiusPanel(
      title: t('mailAdmin.invoiceRouting'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            '${t('mailAdmin.primary')}: ${preferences['invoice_primary_category'] ?? '—'}\n'
            '${t('mailAdmin.fallback')}: ${preferences['invoice_fallback_category'] ?? '—'}\n'
            '${t('mailAdmin.disabled')}: ${_mailList(preferences['disabled_categories']).join(', ')}',
          ),
          const SizedBox(height: 14),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: FilledButton.icon(
              onPressed: _busy ? null : () => _editRules(data),
              icon: const Icon(Icons.alt_route_outlined),
              label: Text(t('mailAdmin.editRules')),
            ),
          ),
        ],
      ),
    );
  }

  Widget _queue(AirmiusJson data) {
    final queue = _mailMap(data['queue']);
    final failures = _mailList(queue['recent_failed_jobs']);
    final groups = _mailList(queue['job_types']);
    final recent = _mailList(queue['recent_jobs']);
    void apply({bool clear = false}) {
      if (clear) _queueSearch.clear();
      if (_queueSearch.text.trim().runes.length > 120) return;
      _queueName = _queueSearch.text.trim();
      _pages.removeWhere((name, _) => name != 'audit');
      _reload();
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ValueListenableBuilder<TextEditingValue>(
          valueListenable: _queueSearch,
          builder: (context, value, child) {
            final length = value.text.trim().runes.length;
            return TextField(
              controller: _queueSearch,
              key: const ValueKey('mail-queue-search'),
              enabled: !_busy,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => apply(),
              decoration: InputDecoration(
                labelText: t('mailAdmin.queueName'),
                errorText: length > 120 ? '$length / 120' : null,
                suffixIcon: IconButton(
                  tooltip: t('adminNative.search'),
                  onPressed: _busy || length > 120 ? null : () => apply(),
                  icon: const Icon(Icons.search),
                ),
              ),
            );
          },
        ),
        if (_queueName.isNotEmpty)
          TextButton(
            onPressed: _busy ? null : () => apply(clear: true),
            child: Text(t('mailAdmin.resetFilters')),
          ),
        const SizedBox(height: 12),
        AirmiusPanel(
          title: t('mailAdmin.queue'),
          child: Text(
            '${t('mailAdmin.pendingJobs')}: ${_mailInt(queue['pending_jobs'])}\n'
            '${t('mailAdmin.failedJobs')}: ${_mailInt(queue['failed_jobs'])}',
          ),
        ),
        const SizedBox(height: 12),
        if (groups.isNotEmpty) ...[
          _historyPages('groups', queue['groups_pagination']),
          ...groups.map((raw) {
            final item = _mailMap(raw);
            return Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: AirmiusPanel(
                title: '${item['type'] ?? t('mailAdmin.unknownJob')}',
                child: Text(
                  '${t('mailAdmin.queueName')}: ${item['queue'] ?? '—'}\n'
                  '${t('mailAdmin.count')}: ${_mailInt(item['total'])}\n'
                  '${t('mailAdmin.oldest')}: ${_deliveryTime(item['oldest_at'])}\n'
                  '${t('mailAdmin.attempts')}: ${_mailInt(item['max_attempts'])}',
                ),
              ),
            );
          }),
        ],
        if (recent.isNotEmpty)
          Material(
            type: MaterialType.transparency,
            child: ExpansionTile(
              initiallyExpanded: _pages['jobs'] != null && _pages['jobs']! > 1,
              title: Text(t('mailAdmin.recentJobs')),
              children: [
                _historyPages('jobs', queue['jobs_pagination']),
                ...recent.map((raw) {
                  final item = _mailMap(raw);
                  return ListTile(
                    dense: true,
                    title: Text('#${item['id']} · ${item['type'] ?? '—'}'),
                    subtitle: Text(
                      '${item['queue'] ?? '—'} · ${_deliveryTime(item['created_at'])} · '
                      '${t('mailAdmin.attempts')}: ${_mailInt(item['attempts'])}',
                    ),
                  );
                }),
              ],
            ),
          ),
        const SizedBox(height: 12),
        Text(t('mailAdmin.failedJobs')),
        _historyPages('failures', queue['failures_pagination']),
        if (failures.isEmpty)
          EmptyPanel(t('mailAdmin.noQueueErrors'))
        else
          ...failures.map((raw) {
            final item = _mailMap(raw);
            return Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: AirmiusPanel(
                title:
                    '#${item['id']} · ${item['queue'] ?? t('mailAdmin.queue')}',
                child: Text(
                  '${_deliveryTime(item['failed_at'])}\n${item['error'] ?? '—'}',
                ),
              ),
            );
          }),
      ],
    );
  }

  Future<void> _resolve(AirmiusJson item) async {
    final yes = await _confirm(
      t('mailAdmin.resolve'),
      t('mailAdmin.resolveBody'),
    );
    if (!yes) return;
    await _run(
      () => _client.adminResolveMailDelivery(_mailInt(item['id'])),
      t('mailAdmin.resolved'),
    );
  }

  Future<void> _resend(AirmiusJson item, List<String> categories) async {
    if (_busy || _choosingSender || categories.isEmpty) return;
    _choosingSender = true;
    final selected = await showDialog<String>(
      context: context,
      builder: (dialogContext) => SimpleDialog(
        title: Text(t('mailAdmin.selectSender')),
        children: categories
            .map(
              (value) => SimpleDialogOption(
                onPressed: () => Navigator.pop(dialogContext, value),
                child: Padding(
                  padding: const EdgeInsets.symmetric(vertical: 8),
                  child: Text(value),
                ),
              ),
            )
            .toList(),
      ),
    );
    _choosingSender = false;
    if (selected == null || !mounted) return;
    await _run(
      () => _client.adminResendMailDelivery(_mailInt(item['id']), selected),
      t('mailAdmin.resent'),
      requireReceipt: true,
    );
  }

  Future<void> _editRules(AirmiusJson data) async {
    final categories = _mailList(
      data['categories'],
    ).map((value) => '$value').toList();
    if (categories.isEmpty) return;
    final current = _mailMap(data['preferences']);
    var primary = '${current['invoice_primary_category'] ?? categories.first}';
    var fallback =
        '${current['invoice_fallback_category'] ?? categories.first}';
    final result = await showDialog<List<String>>(
      context: context,
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(t('mailAdmin.editRules')),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              DropdownButtonFormField<String>(
                initialValue: primary,
                decoration: InputDecoration(labelText: t('mailAdmin.primary')),
                items: _options(categories),
                onChanged: (value) =>
                    setDialogState(() => primary = value ?? primary),
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: fallback,
                decoration: InputDecoration(labelText: t('mailAdmin.fallback')),
                items: _options(categories),
                onChanged: (value) =>
                    setDialogState(() => fallback = value ?? fallback),
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              onPressed: () =>
                  Navigator.pop(dialogContext, [primary, fallback]),
              child: Text(t('common.save')),
            ),
          ],
        ),
      ),
    );
    if (result == null) return;
    await _run(
      () => _client.adminUpdateMailPreferences({
        'invoice_primary_category': result[0],
        'invoice_fallback_category': result[1],
        'disabled_categories': current['disabled_categories'] ?? [],
      }),
      t('mailAdmin.rulesSaved'),
    );
  }

  Future<void> _editSender(AirmiusJson sender) async {
    final address = TextEditingController(text: '${sender['address'] ?? ''}');
    final name = TextEditingController(text: '${sender['name'] ?? ''}');
    final host = TextEditingController(text: '${sender['host'] ?? ''}');
    final port = TextEditingController(text: '${sender['port'] ?? ''}');
    final username = TextEditingController(text: '${sender['username'] ?? ''}');
    final password = TextEditingController();
    var active = sender['active'] == true;
    final result = await showModalBottomSheet<AirmiusJson>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (sheetContext) => StatefulBuilder(
        builder: (context, setSheetState) => Padding(
          padding: EdgeInsets.fromLTRB(
            18,
            18,
            18,
            18 + MediaQuery.viewInsetsOf(sheetContext).bottom,
          ),
          child: SingleChildScrollView(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  t('mailAdmin.editSender'),
                  style: Theme.of(
                    context,
                  ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
                ),
                const SizedBox(height: 14),
                for (final pair in [
                  (address, t('mailAdmin.address')),
                  (name, t('mailAdmin.name')),
                  (host, t('mailAdmin.host')),
                  (port, t('mailAdmin.port')),
                  (username, t('mailAdmin.username')),
                  (password, t('mailAdmin.newPassword')),
                ]) ...[
                  TextField(
                    controller: pair.$1,
                    obscureText: pair.$1 == password,
                    autocorrect: false,
                    enableSuggestions: pair.$1 != password,
                    decoration: InputDecoration(labelText: pair.$2),
                  ),
                  const SizedBox(height: 10),
                ],
                SwitchListTile.adaptive(
                  contentPadding: EdgeInsets.zero,
                  value: active,
                  title: Text(t('mailAdmin.active')),
                  onChanged: (value) => setSheetState(() => active = value),
                ),
                FilledButton(
                  onPressed: () => Navigator.pop(sheetContext, {
                    'from_address': address.text.trim(),
                    'from_name': name.text.trim(),
                    'host': host.text.trim(),
                    'port': port.text.trim().isEmpty ? null : port.text.trim(),
                    'username': username.text.trim(),
                    if (password.text.trim().isNotEmpty)
                      'new_password': password.text,
                    'scheme': sender['scheme'] ?? '',
                    'active': active,
                  }),
                  child: Text(t('common.save')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    for (final controller in [address, name, host, port, username, password]) {
      controller.dispose();
    }
    if (result == null) return;
    await _run(
      () => _client.adminUpdateMailSender('${sender['category']}', result),
      t('mailAdmin.senderSaved'),
    );
  }

  Future<bool> _confirm(String title, String body) async =>
      await showDialog<bool>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: Text(title),
          content: Text(body),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialogContext, true),
              child: Text(t('common.confirm')),
            ),
          ],
        ),
      ) ??
      false;

  List<DropdownMenuItem<String>> _options(List<String> values) => values
      .map((value) => DropdownMenuItem(value: value, child: Text(value)))
      .toList();
}

class _MailMetric extends StatelessWidget {
  const _MailMetric({required this.value, required this.label});

  final String value;
  final String label;

  @override
  Widget build(BuildContext context) {
    return ConstrainedBox(
      constraints: const BoxConstraints(minWidth: 130),
      child: DecoratedBox(
        decoration: BoxDecoration(
          color: Theme.of(context).colorScheme.surface.withValues(alpha: .72),
          borderRadius: BorderRadius.circular(16),
        ),
        child: Padding(
          padding: const EdgeInsets.all(12),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                value,
                style: Theme.of(
                  context,
                ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
              ),
              Text(label),
            ],
          ),
        ),
      ),
    );
  }
}

AirmiusJson _mailMap(dynamic value) =>
    value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

List<dynamic> _mailList(dynamic value) => value is List ? value : const [];

int _mailInt(dynamic value) =>
    value is num ? value.toInt() : int.tryParse('$value') ?? 0;
