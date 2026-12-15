import 'package:flutter/material.dart';
import '../widgets/airmius_form.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_date_input.dart';
import '../core/airmius_l10n.dart';
import '../core/form_text_limits.dart';
import '../core/airmius_services_scope.dart';

class AdminMembersScreen extends StatelessWidget {
  const AdminMembersScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = AirmiusServicesScope.of(context).authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) => _MemberDirectory(key: ObjectKey(auth.session)),
    );
  }
}

class _MemberDirectory extends StatefulWidget {
  const _MemberDirectory({required super.key});

  @override
  State<_MemberDirectory> createState() => _MembersState();
}

class _MembersState extends State<_MemberDirectory> {
  final _search = TextEditingController();
  Future<AirmiusJson>? _future;
  int _page = 1;
  String _status = 'all';
  String _section = 'users';
  String _inactiveStage = 'all';
  String _warningCategory = 'all';
  bool _busy = false;
  String t(String key) => AirmiusScope.of(context).t(key);
  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  bool can(String permission) =>
      AirmiusServicesScope.of(context).authState.user?.can(permission) == true;
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<AirmiusJson> _load() async => Map<String, dynamic>.from(
    (await _client.adminMembers(
          page: _section == 'warnings' ? 1 : _page,
          warningsPage: _section == 'warnings' ? _page : null,
          warningsCategory: _warningCategory,
          search: _search.text.trim(),
          status: _status,
          inactiveStage: _inactiveStage,
        ))['data']
        as Map,
  );
  void _reload() {
    final future = _load()..ignore();
    setState(() {
      _future = future;
    });
  }

  Future<void> _edit([int? id]) async {
    if (_busy) return;
    final auth = AirmiusServicesScope.of(context).authState;
    final session = auth.session;
    await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => ListenableBuilder(
          listenable: auth,
          builder: (context, _) => auth.session?.token == session?.token
              ? _MemberEditor(id: id)
              : Scaffold(
                  appBar: AppBar(),
                  body: Center(
                    child: Text(
                      AirmiusScope.of(context).t('platformAdmin.loadFailed'),
                    ),
                  ),
                ),
        ),
      ),
    );
    if (mounted) _reload();
  }

  Future<void> _delete(Map user) async {
    if (_busy || user['can_delete'] == false) return;
    final client = _client;
    final userId = (user['id'] as num).toInt();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) {
        final colors = Theme.of(dialogContext).colorScheme;
        return AlertDialog(
          title: Text(t('adminNative.deleteUser')),
          content: Text(
            '${user['name']}\n${user['email']}\n\n'
            '${t('adminNative.deleteUserWarning')}',
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              style: FilledButton.styleFrom(
                backgroundColor: colors.error,
                foregroundColor: colors.onError,
              ),
              onPressed: () => Navigator.pop(dialogContext, true),
              child: Text(t('common.delete')),
            ),
          ],
        );
      },
    );
    if (confirmed != true ||
        !mounted ||
        _busy ||
        client.token == null ||
        _client.token != client.token) {
      return;
    }
    setState(() => _busy = true);
    try {
      await client.adminDeleteMember(userId);
      if (mounted) _reload();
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

  Future<void> _notice(Map user, String stage) async {
    final client = _client;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(t('adminNative.notice')),
        content: Text(
          '${user['name']}\n${user['email']}\n\n${t('adminNative.notice_$stage')}',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(t('common.cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: Text(t('adminNative.send')),
          ),
        ],
      ),
    );
    if (confirmed != true ||
        !mounted ||
        _busy ||
        client.token == null ||
        _client.token != client.token) {
      return;
    }
    setState(() => _busy = true);
    try {
      await client.adminSendInactivityNotice(
        (user['id'] as num).toInt(),
        stage,
      );
      if (mounted) _reload();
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

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(t('platformAdmin.users')),
      actions: [
        if (can('users.create') && can('system.manage'))
          IconButton(
            tooltip: t('adminNative.createUser'),
            onPressed: _busy ? null : () => _edit(),
            icon: const Icon(Icons.person_add_outlined),
          ),
        IconButton(
          tooltip: t('common.refresh'),
          onPressed: _busy ? null : _reload,
          icon: const Icon(Icons.refresh),
        ),
      ],
    ),
    body: Column(
      children: [
        Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            children: [
              SingleChildScrollView(
                scrollDirection: Axis.horizontal,
                child: Row(
                  children: [
                    for (final section in [
                      'users',
                      'warnings',
                      if (can('system.manage')) 'inactivity',
                    ])
                      Padding(
                        padding: const EdgeInsetsDirectional.only(end: 8),
                        child: ChoiceChip(
                          label: Text(t('adminNative.$section')),
                          selected: _section == section,
                          onSelected: (_) {
                            setState(() {
                              _section = section;
                              _page = 1;
                            });
                            _reload();
                          },
                        ),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                key: const ValueKey('member-search'),
                controller: _search,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  labelText: t('adminNative.search'),
                  suffixIcon: IconButton(
                    tooltip: t('adminNative.search'),
                    onPressed: () {
                      _page = 1;
                      _reload();
                    },
                    icon: const Icon(Icons.search),
                  ),
                ),
                onSubmitted: (_) {
                  _page = 1;
                  _reload();
                },
              ),
              const SizedBox(height: 12),
              if (_section == 'users')
                DropdownButtonFormField<String>(
                  key: const ValueKey('member-status'),
                  isExpanded: true,
                  initialValue: _status,
                  items: [
                    for (final status in ['all', 'active', 'suspended'])
                      DropdownMenuItem(
                        value: status,
                        child: Text(t('adminNative.$status')),
                      ),
                  ],
                  onChanged: (value) {
                    _status = value!;
                    _page = 1;
                    _reload();
                  },
                ),
              if (_section == 'inactivity')
                DropdownButtonFormField<String>(
                  key: const ValueKey('member-inactivity-stage'),
                  isExpanded: true,
                  initialValue: _inactiveStage,
                  items: [
                    for (final value in [
                      'all',
                      '12',
                      '18',
                      '24',
                      '36',
                      'mail_failed',
                    ])
                      DropdownMenuItem(
                        value: value,
                        child: Text(t('adminNative.stage_$value')),
                      ),
                  ],
                  onChanged: (value) {
                    _inactiveStage = value!;
                    _page = 1;
                    _reload();
                  },
                ),
            ],
          ),
        ),
        if (_busy) const LinearProgressIndicator(),
        Expanded(
          child: FutureBuilder<AirmiusJson>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState != ConnectionState.done) {
                return const Center(child: CircularProgressIndicator());
              }
              if (snapshot.hasError) {
                return Center(
                  child: Text(
                    snapshot.error is AirmiusApiException
                        ? (snapshot.error as AirmiusApiException).userMessage
                        : t('platformAdmin.loadFailed'),
                  ),
                );
              }
              if (_section == 'warnings') {
                final warnings = (snapshot.data?['warnings'] as List? ?? [])
                    .whereType<Map>();
                final meta = snapshot.data?['warningsMeta'] as Map? ?? {};
                final page = (meta['current_page'] as num?)?.toInt() ?? 1;
                final last = (meta['last_page'] as num?)?.toInt() ?? 1;
                final categories = {
                  'all',
                  _warningCategory,
                  ...(snapshot.data?['warningCategories'] as List? ?? [])
                      .whereType<String>(),
                };
                return ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    DropdownButtonFormField<String>(
                      key: const ValueKey('member-warning-category'),
                      isExpanded: true,
                      initialValue: _warningCategory,
                      decoration: InputDecoration(
                        labelText: t('backoffice.category'),
                      ),
                      items: [
                        for (final category in categories)
                          DropdownMenuItem(
                            value: category,
                            child: Text(
                              category == 'all'
                                  ? t('adminNative.all')
                                  : category,
                            ),
                          ),
                      ],
                      onChanged: (value) {
                        _warningCategory = value ?? 'all';
                        _page = 1;
                        _reload();
                      },
                    ),
                    if (last > 1)
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          IconButton(
                            tooltip: t('adminNative.previous'),
                            onPressed: page <= 1
                                ? null
                                : () {
                                    _page = page - 1;
                                    _reload();
                                  },
                            icon: const Icon(Icons.chevron_left),
                          ),
                          Flexible(
                            child: Text('$page / $last · ${meta['total']}'),
                          ),
                          IconButton(
                            key: const ValueKey('member-warning-next'),
                            tooltip: t('adminNative.next'),
                            onPressed: page >= last
                                ? null
                                : () {
                                    _page = page + 1;
                                    _reload();
                                  },
                            icon: const Icon(Icons.chevron_right),
                          ),
                        ],
                      ),
                    if (warnings.isEmpty) Text(t('adminNative.empty')),
                    for (final warning in warnings)
                      ListTile(
                        title: Text(
                          '${(warning['user'] as Map?)?['name'] ?? ''}',
                        ),
                        subtitle: Text(
                          '${warning['reason'] ?? ''}\n${warning['severity']} · ${warning['points']}',
                        ),
                        onTap:
                            can('users.edit') &&
                                (warning['user'] as Map?)?['can_edit'] !=
                                    false &&
                                (warning['user'] as Map?)?['id'] != null
                            ? () =>
                                  _edit((warning['user']['id'] as num).toInt())
                            : null,
                      ),
                  ],
                );
              }
              final page =
                  snapshot.data?[_section == 'inactivity'
                          ? 'inactiveUsers'
                          : 'users']
                      as Map? ??
                  {};
              final current = (page['current_page'] as num?)?.toInt() ?? _page;
              final users = (page['data'] as List? ?? []).whereType<Map>();
              final inactivityRules =
                  (snapshot.data?['inactiveRules'] as List? ?? [])
                      .whereType<Map>();
              return ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (_section == 'inactivity' &&
                      inactivityRules.isNotEmpty) ...[
                    Card(
                      margin: const EdgeInsets.only(bottom: 16),
                      child: Padding(
                        padding: const EdgeInsets.all(16),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              children: [
                                const Icon(Icons.schedule_outlined),
                                const SizedBox(width: 10),
                                Expanded(
                                  child: Text(
                                    t('adminNative.inactivityRules'),
                                    style: Theme.of(
                                      context,
                                    ).textTheme.titleMedium,
                                  ),
                                ),
                              ],
                            ),
                            const SizedBox(height: 6),
                            Text(
                              t('adminNative.inactivityRulesHelp'),
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                            const SizedBox(height: 12),
                            for (final rule in inactivityRules) ...[
                              Text(
                                '${rule['month'] ?? ''} · ${rule['title'] ?? ''}',
                                style: Theme.of(context).textTheme.titleSmall,
                              ),
                              const SizedBox(height: 3),
                              Text('${rule['description'] ?? ''}'),
                              if (rule != inactivityRules.last)
                                const Divider(height: 20),
                            ],
                          ],
                        ),
                      ),
                    ),
                  ],
                  if (users.isEmpty) Text(t('platformAdmin.noUsers')),
                  for (final user in users) ...[
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text('${user['name']}'),
                      subtitle: Text(
                        '${user['email']}\n${t('adminNative.${user['account_status'] ?? 'active'}')}',
                      ),
                      onTap: can('users.edit') && user['can_edit'] != false
                          ? () => _edit((user['id'] as num).toInt())
                          : null,
                      trailing:
                          can('users.delete') &&
                              user['can_delete'] != false &&
                              user['id'] !=
                                  AirmiusServicesScope.of(
                                    context,
                                  ).authState.user?.id
                          ? IconButton(
                              tooltip: t('common.delete'),
                              onPressed: _busy ? null : () => _delete(user),
                              icon: const Icon(Icons.delete_outline),
                            )
                          : null,
                    ),
                    if (_section == 'inactivity') ...[
                      Text(
                        '${t('adminNative.inactiveDays')}: ${user['inactive_days'] ?? '—'}',
                      ),
                      if (user['deletion_scheduled_at'] != null)
                        Text(
                          '${t('adminNative.scheduledDeletion')}: ${user['deletion_scheduled_at']}',
                        ),
                      if (user['last_mail'] is Map)
                        Text(
                          '${t('adminNative.lastMail')}: ${user['last_mail']['status']}',
                        ),
                      Wrap(
                        spacing: 8,
                        children: [
                          for (final stage in ['first', 'second', 'scheduled'])
                            TextButton(
                              onPressed: _busy
                                  ? null
                                  : () => _notice(user, stage),
                              child: Text(t('adminNative.notice_$stage')),
                            ),
                        ],
                      ),
                    ],
                    const Divider(height: 1),
                  ],
                  Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      IconButton(
                        tooltip: t('adminNative.previous'),
                        key: const ValueKey('member-prev'),
                        onPressed: current <= 1
                            ? null
                            : () {
                                _page = current - 1;
                                _reload();
                              },
                        icon: const Icon(Icons.chevron_left),
                      ),
                      Text('$current / ${page['last_page'] ?? 1}'),
                      IconButton(
                        tooltip: t('adminNative.next'),
                        key: const ValueKey('member-next'),
                        onPressed: current >= (page['last_page'] as num? ?? 1)
                            ? null
                            : () {
                                _page = current + 1;
                                _reload();
                              },
                        icon: const Icon(Icons.chevron_right),
                      ),
                    ],
                  ),
                ],
              );
            },
          ),
        ),
      ],
    ),
  );
}

class _MemberEditor extends StatefulWidget {
  const _MemberEditor({this.id});
  final int? id;
  @override
  State<_MemberEditor> createState() => _EditorState();
}

class _EditorState extends State<_MemberEditor> {
  final _form = GlobalKey<FormState>();
  final _fields = {
    for (final key in [
      'name',
      'first_name',
      'last_name',
      'email',
      'birth_date',
      'bio',
      'password',
      'password_confirmation',
      'suspension_reason',
    ])
      key: TextEditingController(),
  };
  Future<void>? _future;
  List<String> _availableRoles = [];
  Set<String> _roles = {};
  bool _canManageRoles = false;
  bool _canChangeStatus = false;
  bool _canManageSubscriptions = false;
  List<Map<String, dynamic>> _subscriptionPlans = [];
  Map<String, dynamic>? _subscription;
  int _selectedPlanId = 0;
  int _originalPlanId = 0;
  String _subscriptionStatus = 'active';
  String _originalSubscriptionStatus = 'active';
  String _registeredAt = '';
  String _visibility = 'private';
  String _suspension = '';
  bool _sendCredentials = false;
  bool _generatePassword = false;
  bool _busy = false;
  String? _error;
  String t(String key) => AirmiusScope.of(context).t(key);
  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  @override
  void dispose() {
    for (final field in _fields.values) {
      field.dispose();
    }
    super.dispose();
  }

  Future<void> _load() async {
    if (widget.id == null) return;
    final data = (await _client.adminMember(widget.id!))['data'] as Map;
    if (!mounted) return;
    final user = data['user'] as Map;
    _canChangeStatus = data['canChangeStatus'] == true;
    for (final entry in _fields.entries) {
      final rawValue = '${user[entry.key] ?? ''}';
      entry.value.text = entry.key == 'birth_date'
          ? formatAirmiusDate(parseAirmiusDate(rawValue))
          : rawValue;
    }
    _visibility = '${user['profile_visibility'] ?? 'private'}';
    _roles = (user['roles'] as List? ?? []).cast<String>().toSet();
    _availableRoles = (data['availableRoles'] as List? ?? []).cast<String>();
    _canManageRoles = data['canManageRoles'] == true;
    _registeredAt = formatAirmiusDate(
      parseAirmiusDate('${user['created_at'] ?? ''}'),
    );
    _canManageSubscriptions = data['canManageSubscriptions'] == true;
    _subscriptionPlans = (data['subscriptionPlans'] as List? ?? [])
        .whereType<Map>()
        .map((plan) => Map<String, dynamic>.from(plan))
        .toList();
    if (data['subscription'] is Map) {
      _subscription = Map<String, dynamic>.from(data['subscription'] as Map);
      _selectedPlanId =
          (_subscription?['subscription_plan_id'] as num?)?.toInt() ?? 0;
      _subscriptionStatus = '${_subscription?['status'] ?? 'active'}';
    }
    _originalPlanId = _selectedPlanId;
    _originalSubscriptionStatus = _subscriptionStatus;
  }

  String? _fieldError(String key, String? raw) {
    final text = trimFormText(raw ?? '');
    if (['name', 'email', 'password', 'password_confirmation'].contains(key) &&
        text.isEmpty) {
      return t('adminNative.required');
    }
    const limits = {
      'name': 255,
      'first_name': 120,
      'last_name': 120,
      'email': 255,
      'bio': 1000,
      'suspension_reason': 500,
    };
    final limit = limits[key];
    if (widget.id != null && limit != null && text.runes.length > limit) {
      return textLimitMessage(AirmiusScope.of(context).language, limit);
    }
    return null;
  }

  Future<void> _save() async {
    if (_busy) return;
    if (widget.id != null) {
      // A lazy list can dispose fields as they scroll off-screen.
      for (final entry in _fields.entries) {
        if (entry.key.startsWith('password') ||
            entry.key == 'suspension_reason' &&
                (_suspension.isEmpty || _suspension == 'lift')) {
          continue;
        }
        final issue = _fieldError(entry.key, entry.value.text);
        if (issue != null) {
          showFormFeedback(context, '${t('adminNative.${entry.key}')}: $issue');
          _form.currentState!.validate();
          return;
        }
      }
    }
    if (!_form.currentState!.validate()) return;
    final client = _client;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final payload = <String, dynamic>{
        for (final entry in _fields.entries)
          if (!['password', 'password_confirmation'].contains(entry.key) ||
              (widget.id == null && !_generatePassword))
            entry.key: entry.key.startsWith('password')
                ? entry.value.text
                : entry.key == 'birth_date'
                ? formatAirmiusApiDate(parseAirmiusDate(entry.value.text))
                : trimFormText(entry.value.text),
        'profile_visibility': _visibility,
        if (widget.id == null) ...{
          'generate_password': _generatePassword,
          'send_credentials': _sendCredentials,
        },
        if (widget.id != null && _canChangeStatus)
          'suspension_action': _suspension,
        if (_canManageRoles) 'roles': _roles.toList(),
      };
      if (widget.id == null) {
        final result = await client.adminCreatePlatformUser(payload);
        final password = (result['data'] as Map?)?['generated_password'];
        if (password is String && mounted) {
          await showDialog<void>(
            context: context,
            builder: (dialogContext) => AlertDialog(
              title: Text(t('adminNative.password')),
              content: SelectableText(password),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(dialogContext),
                  child: Text(t('common.close')),
                ),
              ],
            ),
          );
        }
      } else {
        await client.adminUpdateMember(widget.id!, payload);
        if (!mounted || client.token != _client.token) return;
        if (_canManageSubscriptions &&
            _selectedPlanId > 0 &&
            (_selectedPlanId != _originalPlanId ||
                _subscriptionStatus != _originalSubscriptionStatus)) {
          await client.adminAssignUserSubscription(widget.id!, {
            'user_subscription_id': _subscription?['id'],
            'subscription_plan_id': _selectedPlanId,
            'status': _subscriptionStatus,
            'trial_ends_at': _subscription?['trial_ends_at'],
            'current_period_ends_at': _subscription?['current_period_ends_at'],
            'payment_provider': _subscription?['payment_provider'] ?? 'manual',
          });
        }
      }
      if (mounted) Navigator.pop(context, true);
    } on AirmiusApiException catch (error) {
      if (!mounted) return;
      if ([401, 403, 404].contains(error.statusCode)) {
        Navigator.pop(context, false);
        return;
      }
      showFormFeedback(context, error.userMessage);
      setState(() => _error = error.userMessage);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(
        t(
          widget.id == null ? 'adminNative.createUser' : 'adminNative.editUser',
        ),
      ),
    ),
    body: FutureBuilder<void>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState != ConnectionState.done) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return Center(
            child: Text(
              snapshot.error is AirmiusApiException
                  ? (snapshot.error as AirmiusApiException).userMessage
                  : t('platformAdmin.loadFailed'),
            ),
          );
        }
        return AirmiusForm(
          key: _form,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (_error != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 16),
                  child: Text(
                    _error!,
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                ),
              for (final key
                  in widget.id == null
                      ? [
                          'name',
                          'email',
                          if (!_generatePassword) ...[
                            'password',
                            'password_confirmation',
                          ],
                        ]
                      : [
                          'name',
                          'first_name',
                          'last_name',
                          'email',
                          'birth_date',
                          'bio',
                        ])
                Padding(
                  padding: const EdgeInsets.only(bottom: 16),
                  child: TextFormField(
                    key: ValueKey('member-field-$key'),
                    controller: _fields[key],
                    enabled: !_busy,
                    obscureText: key.startsWith('password'),
                    autocorrect: !key.startsWith('password'),
                    enableSuggestions: !key.startsWith('password'),
                    maxLines: key == 'bio' ? 4 : 1,
                    decoration: InputDecoration(
                      labelText: t('adminNative.$key'),
                      hintText: key == 'birth_date' ? 'DD.MM.YYYY' : null,
                    ),
                    keyboardType: key == 'email'
                        ? TextInputType.emailAddress
                        : key == 'birth_date'
                        ? TextInputType.datetime
                        : TextInputType.text,
                    inputFormatters: key == 'birth_date'
                        ? const [AirmiusDateInputFormatter()]
                        : null,
                    validator: (value) => _fieldError(key, value),
                  ),
                ),
              if (widget.id == null)
                SwitchListTile(
                  title: Text(t('adminNative.generatePassword')),
                  value: _generatePassword,
                  onChanged: _busy
                      ? null
                      : (value) => setState(() => _generatePassword = value),
                ),
              DropdownButtonFormField<String>(
                initialValue: _visibility,
                decoration: InputDecoration(
                  labelText: t('adminNative.visibility'),
                ),
                items: [
                  for (final value in ['private', 'public', 'friends'])
                    DropdownMenuItem(
                      value: value,
                      child: Text(
                        t(
                          value == 'friends'
                              ? 'privacy.friendsOnly'
                              : 'adminNative.visibility_$value',
                        ),
                      ),
                    ),
                ],
                onChanged: _busy
                    ? null
                    : (value) => setState(() => _visibility = value!),
              ),
              if (widget.id == null)
                SwitchListTile(
                  title: Text(t('adminNative.sendCredentials')),
                  value: _sendCredentials,
                  onChanged: _busy
                      ? null
                      : (value) => setState(() => _sendCredentials = value),
                ),
              if (widget.id != null) ...[
                if (_registeredAt.isNotEmpty) ...[
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.calendar_month_outlined),
                    title: Text(t('adminNative.registrationDate')),
                    subtitle: Text(_registeredAt),
                  ),
                  const Divider(),
                ],
                if (_canManageSubscriptions) ...[
                  Text(
                    t('adminNative.subscription'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<int>(
                    initialValue: _selectedPlanId,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: t('adminNative.subscriptionPlan'),
                    ),
                    items: [
                      if (_originalPlanId == 0)
                        DropdownMenuItem(
                          value: 0,
                          child: Text(t('adminNative.noSubscription')),
                        ),
                      for (final plan in _subscriptionPlans)
                        DropdownMenuItem(
                          value: (plan['id'] as num).toInt(),
                          child: Text('${plan['name']}'),
                        ),
                    ],
                    onChanged: _busy
                        ? null
                        : (value) =>
                              setState(() => _selectedPlanId = value ?? 0),
                  ),
                  if (_selectedPlanId > 0) ...[
                    const SizedBox(height: 16),
                    DropdownButtonFormField<String>(
                      initialValue: _subscriptionStatus,
                      isExpanded: true,
                      decoration: InputDecoration(
                        labelText: t('adminNative.subscriptionStatus'),
                      ),
                      items: [
                        for (final status in [
                          'trialing',
                          'active',
                          'past_due',
                          'cancels_at_period_end',
                          'cancelled',
                        ])
                          DropdownMenuItem(
                            value: status,
                            child: Text(t('adminNative.subscription_$status')),
                          ),
                      ],
                      onChanged: _busy
                          ? null
                          : (value) => setState(
                              () => _subscriptionStatus = value ?? 'active',
                            ),
                    ),
                  ],
                  const SizedBox(height: 16),
                  const Divider(),
                ],
                const SizedBox(height: 16),
                if (_canChangeStatus)
                  DropdownButtonFormField<String>(
                    initialValue: _suspension,
                    decoration: InputDecoration(
                      labelText: t('adminNative.suspension'),
                    ),
                    items: [
                      DropdownMenuItem(
                        value: '',
                        child: Text(t('adminNative.unchanged')),
                      ),
                      DropdownMenuItem(
                        value: 'lift',
                        child: Text(t('adminNative.lift')),
                      ),
                      for (final days in [1, 3, 7, 10, 14, 30, 60, 90])
                        DropdownMenuItem(
                          value: '$days',
                          child: Text('$days ${t('adminNative.days')}'),
                        ),
                    ],
                    onChanged: _busy
                        ? null
                        : (value) => setState(() => _suspension = value!),
                  ),
                if (_suspension != '' && _suspension != 'lift')
                  Padding(
                    padding: const EdgeInsets.only(top: 16),
                    child: TextFormField(
                      controller: _fields['suspension_reason'],
                      decoration: InputDecoration(
                        labelText: t('platformAdmin.reason'),
                      ),
                    ),
                  ),
                if (_canManageRoles) ...[
                  const SizedBox(height: 16),
                  Text(
                    t('platformAdmin.roles'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  for (final role in _availableRoles)
                    CheckboxListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(role),
                      value: _roles.contains(role),
                      onChanged: _busy
                          ? null
                          : (value) => setState(() {
                              if (value == true) {
                                _roles.add(role);
                              } else {
                                _roles.remove(role);
                              }
                            }),
                    ),
                ],
              ],
              const SizedBox(height: 24),
              FilledButton.icon(
                onPressed: _busy ? null : _save,
                icon: const Icon(Icons.save_outlined),
                label: Text(t('common.save')),
              ),
              if (_busy) const LinearProgressIndicator(),
            ],
          ),
        );
      },
    ),
  );
}
