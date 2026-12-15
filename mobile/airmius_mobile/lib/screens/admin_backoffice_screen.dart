import 'package:flutter/material.dart';
import '../widgets/admin_invoice_download.dart';
import '../widgets/airmius_form.dart';
import 'package:intl/intl.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/form_text_limits.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/commerce_payment_confirmation.dart';

typedef _Json = Map<String, dynamic>;

class _BackofficeLookupDialog extends StatefulWidget {
  const _BackofficeLookupDialog({
    required this.client,
    required this.kind,
    this.clubId,
    this.userId,
  });
  final AirmiusApiClient client;
  final String kind;
  final int? clubId;
  final int? userId;

  @override
  State<_BackofficeLookupDialog> createState() =>
      _BackofficeLookupDialogState();
}

class _BackofficeLookupDialogState extends State<_BackofficeLookupDialog> {
  final _search = TextEditingController();
  late Future<_Json> _future;
  int _page = 1;
  String _query = '';

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<_Json> _load() => widget.client.adminBackofficeLookup(
    widget.kind,
    query: _query,
    page: _page,
    clubId: widget.clubId,
    userId: widget.userId,
  );

  void _reload() {
    setState(() {
      // FutureBuilder subscribes on the next frame, after a fast error can arrive.
      _future = _load()..ignore();
    });
  }

  void _submitSearch() {
    final query = _search.text.trim();
    if (query.runes.length > 120) return;
    FocusScope.of(context).unfocus();
    _query = query;
    _page = 1;
    _reload();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return AlertDialog(
      title: Text(
        t(
          widget.kind.endsWith('users')
              ? 'backoffice.user'
              : widget.kind.endsWith('clubs')
              ? 'backoffice.club'
              : 'backoffice.invoice',
        ),
      ),
      content: SizedBox(
        width: 480,
        height: MediaQuery.sizeOf(context).height * 0.55,
        child: Column(
          children: [
            TextField(
              key: const ValueKey('lookup-search'),
              controller: _search,
              maxLength: 120,
              textInputAction: TextInputAction.search,
              onSubmitted: (_) => _submitSearch(),
              decoration: InputDecoration(
                labelText: t('adminNative.search'),
                suffixIcon: IconButton(
                  tooltip: t('adminNative.search'),
                  icon: const Icon(Icons.search),
                  onPressed: _submitSearch,
                ),
              ),
            ),
            Expanded(
              child: FutureBuilder<_Json>(
                future: _future,
                builder: (context, snapshot) {
                  if (snapshot.connectionState != ConnectionState.done) {
                    return const Center(child: CircularProgressIndicator());
                  }
                  if (snapshot.hasError) {
                    return Center(
                      child: TextButton.icon(
                        onPressed: _reload,
                        icon: const Icon(Icons.refresh),
                        label: Text(t('common.retry')),
                      ),
                    );
                  }
                  final records = _maps(snapshot.data?['data']);
                  final meta = _map(snapshot.data?['meta']);
                  return Column(
                    children: [
                      Text('${_integer(meta['total'])}'),
                      Expanded(
                        child: ListView.builder(
                          itemCount: records.length,
                          itemBuilder: (context, index) {
                            final record = records[index];
                            return ListTile(
                              key: ValueKey('lookup-record-${record['id']}'),
                              title: Text(
                                _text(
                                  record['name'],
                                  fallback: _text(record['number']),
                                ),
                              ),
                              subtitle: Text(
                                [
                                  _text(
                                    record['email'],
                                    fallback: _text(record['title']),
                                  ),
                                  if (record.containsKey('subscriptions'))
                                    if (_maps(record['subscriptions']).isEmpty)
                                      t('backoffice.noSubscriptions')
                                    else
                                      ..._maps(record['subscriptions']).map(
                                        (item) =>
                                            _text(_map(item['plan'])['name']),
                                      ),
                                ].where((s) => s.isNotEmpty).join(' · '),
                              ),
                              onTap: () => Navigator.pop(context, record),
                            );
                          },
                        ),
                      ),
                      Row(
                        mainAxisAlignment: MainAxisAlignment.center,
                        children: [
                          IconButton(
                            key: const ValueKey('lookup-previous'),
                            tooltip: t('adminNative.previous'),
                            icon: const Icon(Icons.chevron_left),
                            onPressed: _page > 1
                                ? () {
                                    _page--;
                                    _reload();
                                  }
                                : null,
                          ),
                          Flexible(
                            child: Text(
                              '$_page / ${_integer(meta['last_page'], fallback: 1)}',
                              textAlign: TextAlign.center,
                            ),
                          ),
                          IconButton(
                            key: const ValueKey('lookup-next'),
                            tooltip: t('adminNative.next'),
                            icon: const Icon(Icons.chevron_right),
                            onPressed: _page < _integer(meta['last_page'])
                                ? () {
                                    _page++;
                                    _reload();
                                  }
                                : null,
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
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context),
          child: Text(t('common.cancel')),
        ),
      ],
    );
  }
}

class AdminBackofficeScreen extends StatelessWidget {
  const AdminBackofficeScreen({super.key, this.initialSection = 'overview'});

  final String initialSection;

  @override
  Widget build(BuildContext context) {
    final auth = AirmiusServicesScope.of(context).authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (_, _) => KeyedSubtree(
        key: ObjectKey(auth.session?.token),
        child: _BackofficeSession(
          key: ValueKey(auth.user?.id),
          initialSection: initialSection,
        ),
      ),
    );
  }
}

class _BackofficeSession extends StatefulWidget {
  const _BackofficeSession({super.key, required this.initialSection});

  final String initialSection;

  @override
  State<_BackofficeSession> createState() => _AdminBackofficeScreenState();
}

class _AdminBackofficeScreenState extends State<_BackofficeSession> {
  Future<_Json>? _future;
  final _dialogs = <DialogRoute<dynamic>>{};
  String _section = 'overview';
  bool _busy = false;
  int _contractsPage = 1;
  String _contractsStatus = 'all';
  String _contractsCategory = 'all';
  final _contractsSearch = TextEditingController();
  String _contractsQuery = '';
  String _invoiceStatus = '';
  String _planTarget = '';
  String _userSubscriptionStatus = '';
  final _appliedSearch = <String, String>{};
  final _pages = <String, int>{};
  final _subscriptionSearch = <String, TextEditingController>{
    'pending_transfers': TextEditingController(),
    'user_subscriptions': TextEditingController(),
    'club_subscriptions': TextEditingController(),
    'subscription_invoices': TextEditingController(),
  };

  @override
  void dispose() {
    // Dialogs are on the root navigator, outside this account's widget tree.
    final dialogs = _dialogs.toList().reversed;
    if (dialogs.isNotEmpty) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        for (final dialog in dialogs) {
          if (dialog.isActive) dialog.navigator?.removeRoute(dialog);
        }
      });
    }
    _contractsSearch.dispose();
    for (final controller in _subscriptionSearch.values) {
      controller.dispose();
    }
    super.dispose();
  }

  @override
  void initState() {
    super.initState();
    _section = widget.initialSection;
  }

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
  }

  Future<_Json> _load() async {
    final response = await _client.adminBackofficeDashboard(
      pages: _pages,
      pendingTransfersQuery: _appliedSearch['pending_transfers'] ?? '',
      userSubscriptionsQuery: _appliedSearch['user_subscriptions'] ?? '',
      userSubscriptionsStatus: _userSubscriptionStatus,
      clubSubscriptionsQuery: _appliedSearch['club_subscriptions'] ?? '',
      subscriptionInvoicesQuery: _appliedSearch['subscription_invoices'] ?? '',
      subscriptionInvoicesStatus: _invoiceStatus,
      contractsPage: _contractsPage,
      contractsStatus: _contractsStatus,
      contractsCategory: _contractsCategory,
      contractsQuery: _contractsQuery,
    );
    return _map(response['data']);
  }

  void _clearFilters() {
    _pages.clear();
    _appliedSearch.clear();
    _invoiceStatus = '';
    _userSubscriptionStatus = '';
    for (final controller in _subscriptionSearch.values) {
      controller.clear();
    }
    _contractsPage = 1;
    _contractsStatus = 'all';
    _contractsCategory = 'all';
    _contractsQuery = '';
    _contractsSearch.clear();
    _reload();
  }

  void _searchContracts() {
    final query = _contractsSearch.text.trim();
    if (query.runes.length > 120) return;
    _contractsQuery = query;
    _contractsPage = 1;
    _reload();
  }

  void _reload() {
    setState(() {
      // Keep errors on the original future for the next FutureBuilder frame.
      _future = _load()..ignore();
    });
  }

  Future<void> _run(
    Future<dynamic> Function() action, {
    required String success,
  }) async {
    if (!mounted || _busy) return;
    setState(() => _busy = true);
    try {
      await action();
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(success)));
      _reload();
    } on AirmiusApiException catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(error.userMessage)));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Scaffold(
      appBar: AppBar(
        title: Text(
          t('backoffice.title'),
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
      body: FutureBuilder<_Json>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done &&
              !snapshot.hasData) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            final error = snapshot.error;
            return _BackofficeMessage(
              icon: Icons.cloud_off_outlined,
              title: error is AirmiusApiException
                  ? error.userMessage
                  : t('backoffice.loadFailed'),
              action: Wrap(
                children: [
                  FilledButton.icon(
                    onPressed: _reload,
                    icon: const Icon(Icons.refresh_outlined),
                    label: Text(t('common.retry')),
                  ),
                  IconButton(
                    key: const ValueKey('backoffice-clear-filters'),
                    tooltip: t('events.resetFilters'),
                    onPressed: _clearFilters,
                    icon: const Icon(Icons.filter_alt_off_outlined),
                  ),
                ],
              ),
            );
          }
          final data = snapshot.requireData;
          final sections = _availableSections(data);
          if (!sections.containsKey(_section)) {
            _section = sections.keys.first;
          }
          return PageFrame(
            title: t('backoffice.title'),
            subtitle: t('backoffice.subtitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _hero(data),
                const SizedBox(height: 14),
                _sectionPicker(sections),
                if (_busy ||
                    snapshot.connectionState != ConnectionState.done) ...[
                  const SizedBox(height: 10),
                  const LinearProgressIndicator(minHeight: 3),
                ],
                const SizedBox(height: 14),
                _content(data),
              ],
            ),
          );
        },
      ),
    );
  }

  Map<String, String> _availableSections(_Json data) {
    final t = AirmiusScope.of(context).t;
    final abilities = _map(data['abilities']);
    return {
      'overview': t('backoffice.overview'),
      if (abilities['subscriptions_manage'] == true)
        'subscriptions': t('backoffice.subscriptions'),
      if (abilities['billing_manage'] == true ||
          abilities['subscriptions_manage'] == true)
        'billing': t('backoffice.billing'),
      if (abilities['finance_view'] == true ||
          abilities['billing_manage'] == true)
        'contracts': t('backoffice.contracts'),
    };
  }

  Widget _hero(_Json data) {
    final t = AirmiusScope.of(context).t;
    final summary = _map(data['summary']);
    return AirmiusPanel(
      gradient: true,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Eyebrow(t('backoffice.eyebrow')),
          const SizedBox(height: 7),
          Text(
            t('backoffice.headline'),
            style: Theme.of(
              context,
            ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 7),
          Text(t('backoffice.body')),
          const SizedBox(height: 15),
          Wrap(
            spacing: 9,
            runSpacing: 9,
            children: [
              _BackofficeMetric(
                value:
                    '${_integer(summary['active_user_subscriptions']) + _integer(summary['active_club_subscriptions'])}',
                label: t('backoffice.activeSubscriptions'),
                icon: Icons.verified_outlined,
              ),
              _BackofficeMetric(
                value: '${_integer(summary['pending_transfers'])}',
                label: t('backoffice.pendingTransfers'),
                icon: Icons.account_balance_outlined,
              ),
              _BackofficeMetric(
                value:
                    '${_map(data['abilities'])['billing_manage'] == true ? _integer(summary['open_invoices']) : _integer(summary['open_subscription_invoices'])}',
                label: t('backoffice.openInvoices'),
                icon: Icons.receipt_long_outlined,
              ),
              _BackofficeMetric(
                value:
                    _map(data['billing_summary'])['revenue']?.toString() ??
                    _money(
                      _integer(summary['subscription_revenue_cents']) +
                          _integer(summary['payment_revenue_cents']),
                    ),
                label: t('backoffice.revenue'),
                icon: Icons.payments_outlined,
              ),
              _BackofficeMetric(
                value: _money(_integer(summary['monthly_contract_cost_cents'])),
                label: t('backoffice.monthlyCosts'),
                icon: Icons.description_outlined,
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _sectionPicker(Map<String, String> sections) {
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      child: Row(
        children: sections.entries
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

  Widget _content(_Json data) => switch (_section) {
    'subscriptions' => _subscriptions(data),
    'billing' => _billing(data),
    'contracts' => _contracts(data),
    _ => _overview(data),
  };

  Widget _overview(_Json data) {
    final t = AirmiusScope.of(context).t;
    final abilities = _map(data['abilities']);
    final rows = <({IconData icon, String title, String value})>[
      (
        icon: Icons.sell_outlined,
        title: t('backoffice.plans'),
        value: '${_maps(data['plans']).length}',
      ),
      (
        icon: Icons.people_outline,
        title: t('backoffice.userSubscriptions'),
        value: '${_listTotal(data, 'user_subscriptions')}',
      ),
      (
        icon: Icons.apartment_outlined,
        title: t('backoffice.clubSubscriptions'),
        value: '${_listTotal(data, 'club_subscriptions')}',
      ),
      (
        icon: Icons.payments_outlined,
        title: t('backoffice.payments'),
        value: '${_listTotal(data, 'payments')}',
      ),
      (
        icon: Icons.description_outlined,
        title: t('backoffice.contracts'),
        value: '${_integer(_map(data['summary'])['contracts'])}',
      ),
    ];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        LayoutBuilder(
          builder: (context, constraints) {
            final columns = constraints.maxWidth >= 640 ? 2 : 1;
            const gap = 10.0;
            final width =
                (constraints.maxWidth - gap * (columns - 1)) / columns;
            return Wrap(
              spacing: gap,
              runSpacing: gap,
              children: rows
                  .map(
                    (item) => SizedBox(
                      width: width,
                      child: _BackofficeOverviewTile(
                        icon: item.icon,
                        title: item.title,
                        value: item.value,
                      ),
                    ),
                  )
                  .toList(),
            );
          },
        ),
        const SizedBox(height: 14),
        AirmiusPanel(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(
                Icons.security_outlined,
                color: Theme.of(context).colorScheme.primary,
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      t('backoffice.secureTitle'),
                      style: const TextStyle(fontWeight: FontWeight.w900),
                    ),
                    const SizedBox(height: 5),
                    Text(t('backoffice.secureBody')),
                    const SizedBox(height: 8),
                    Text(
                      [
                        if (abilities['subscriptions_manage'] == true)
                          t('backoffice.permissionSubscriptions'),
                        if (abilities['billing_manage'] == true)
                          t('backoffice.permissionBilling'),
                        if (abilities['finance_view'] == true)
                          t('backoffice.permissionFinance'),
                      ].join(' · '),
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.primary,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  int _listTotal(_Json data, String list) => _integer(
    _map(_map(data['pagination'])[list])['total'],
    fallback: _maps(data[list]).length,
  );

  Widget _listControls(_Json data, String list) {
    final t = AirmiusScope.of(context).t;
    final meta = _map(_map(data['pagination'])[list]);
    final page = _integer(meta['current_page'], fallback: 1);
    final last = _integer(meta['last_page'], fallback: 1);
    final search = _subscriptionSearch[list];
    final limit = switch (list) {
      'pending_transfers' || 'user_subscriptions' => 200,
      'subscription_invoices' => 150,
      _ => 120,
    };
    void find() {
      final query = trimFormText(search?.text ?? '');
      if (query.runes.length > limit) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              textLimitMessage(AirmiusScope.of(context).language, limit),
            ),
          ),
        );
        return;
      }
      _appliedSearch[list] = query;
      _pages[list] = 1;
      _reload();
    }

    return Column(
      children: [
        if (search != null)
          TextField(
            key: ValueKey('$list-search'),
            controller: search,
            maxLength: limit,
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => find(),
            decoration: InputDecoration(
              labelText: t('adminNative.search'),
              suffixIcon: IconButton(
                tooltip: t('adminNative.search'),
                icon: const Icon(Icons.search),
                onPressed: find,
              ),
            ),
          ),
        if (search != null &&
            (_appliedSearch[list]?.isNotEmpty == true ||
                (list == 'user_subscriptions' &&
                    _userSubscriptionStatus.isNotEmpty) ||
                (list == 'subscription_invoices' && _invoiceStatus.isNotEmpty)))
          TextButton.icon(
            key: ValueKey('$list-reset'),
            onPressed: () {
              if (list == 'user_subscriptions') _userSubscriptionStatus = '';
              if (list == 'subscription_invoices') _invoiceStatus = '';
              search.clear();
              find();
            },
            icon: const Icon(Icons.filter_alt_off_outlined),
            label: Text(t('events.resetFilters')),
          ),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            IconButton(
              key: ValueKey('$list-previous'),
              tooltip: t('adminNative.previous'),
              icon: const Icon(Icons.chevron_left),
              onPressed: !_busy && page > 1
                  ? () {
                      _pages[list] = page - 1;
                      _reload();
                    }
                  : null,
            ),
            Text('$page / $last'),
            IconButton(
              key: ValueKey('$list-next'),
              tooltip: t('adminNative.next'),
              icon: const Icon(Icons.chevron_right),
              onPressed: !_busy && page < last
                  ? () {
                      _pages[list] = page + 1;
                      _reload();
                    }
                  : null,
            ),
          ],
        ),
      ],
    );
  }

  Widget _documentButton(String type, int id) => IconButton.filledTonal(
    key: ValueKey('document-$type-$id'),
    tooltip: AirmiusScope.of(context).t('application.downloadDocument'),
    icon: const Icon(Icons.download_outlined),
    onPressed: _busy ? null : () => _saveDocument(type, id),
  );

  Future<void> _saveDocument(String type, int id) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await saveAdminInvoice(context, _client, type, id);
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              error is AirmiusApiException
                  ? error.userMessage
                  : AirmiusScope.of(context).t('common.errorDetails'),
            ),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<_Json?> _selectRecord(String kind, {int? clubId, int? userId}) =>
      _accountDialog<_Json>(
        builder: (_) => _BackofficeLookupDialog(
          client: _client,
          kind: kind,
          clubId: clubId,
          userId: userId,
        ),
      );

  Widget _lookupButton(
    String kind,
    String label,
    String value,
    ValueChanged<_Json> onSelected, {
    int? clubId,
    int? userId,
  }) => OutlinedButton.icon(
    key: ValueKey('select-$kind'),
    icon: const Icon(Icons.search),
    label: Text(value.isEmpty ? label : '$label: $value', softWrap: true),
    onPressed: kind == 'invoices' && (clubId == null || userId == null)
        ? null
        : () async {
            final record = await _selectRecord(
              kind,
              clubId: clubId,
              userId: userId,
            );
            if (record != null && mounted) onSelected(record);
          },
  );

  Widget _subscriptions(_Json data) {
    final t = AirmiusScope.of(context).t;
    final catalog = _maps(data['plans']);
    final targets = {
      for (final p in catalog)
        if (_text(p['target_actor']).isNotEmpty) _text(p['target_actor']),
    };
    final target = targets.contains(_planTarget) ? _planTarget : '';
    final plans = catalog
        .where((p) => target.isEmpty || p['target_actor'] == target)
        .toList();
    final userSubscriptions = _maps(data['user_subscriptions']);
    final clubSubscriptions = _maps(data['club_subscriptions']);
    final transfers = _maps(data['pending_transfers']);
    final statuses = _strings(
      _map(_map(data['pagination'])['user_subscriptions'])['statuses'],
    );
    final filteredTransfers =
        _appliedSearch['pending_transfers']?.isNotEmpty == true;
    final filteredUsers =
        _userSubscriptionStatus.isNotEmpty ||
        _appliedSearch['user_subscriptions']?.isNotEmpty == true;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Align(
          alignment: AlignmentDirectional.centerStart,
          child: FilledButton.icon(
            onPressed: _busy ? null : () => _assignSubscription(data),
            icon: const Icon(Icons.add_circle_outline),
            label: Text(t('backoffice.assignSubscription')),
          ),
        ),
        const SizedBox(height: 14),
        _BackofficeHeading(title: t('backoffice.plans'), count: plans.length),
        const SizedBox(height: 9),
        if (targets.isNotEmpty)
          DropdownButtonFormField<String>(
            key: ValueKey('plans-filter-$target'),
            initialValue: target,
            isExpanded: true,
            decoration: InputDecoration(labelText: t('backoffice.target')),
            items: [
              DropdownMenuItem(value: '', child: Text(t('backoffice.plans'))),
              for (final key in targets)
                DropdownMenuItem(value: key, child: Text(_actorLabel(key))),
            ],
            onChanged: (value) => setState(() => _planTarget = value ?? ''),
          ),
        if (plans.isEmpty)
          _empty(Icons.sell_outlined, t('backoffice.noPlans'))
        else
          ...plans.map(
            (plan) => _cardSpacing(
              _BackofficeCard(
                icon: Icons.sell_outlined,
                title: _text(plan['name'], fallback: t('backoffice.plan')),
                subtitle:
                    '${_money(_integer(plan['monthly_price_cents']))} / ${t('backoffice.month')} · ${_money(_integer(plan['yearly_price_cents']))} / ${t('backoffice.year')}',
                status: plan['is_active'] == true
                    ? t('backoffice.status.active')
                    : t('backoffice.status.inactive'),
                details: [
                  _text(plan['description']),
                  '${t('backoffice.target')}: ${_text(plan['target_actor'], fallback: '–')}',
                  '${t('backoffice.usage')}: ${_integer(plan['user_subscriptions_count']) + _integer(plan['club_subscriptions_count'])}',
                ],
                actions: [
                  OutlinedButton.icon(
                    onPressed: _busy ? null : () => _editPlan(plan),
                    icon: const Icon(Icons.edit_outlined),
                    label: Text(t('common.edit')),
                  ),
                ],
              ),
            ),
          ),
        const SizedBox(height: 8),
        _BackofficeHeading(
          title: t('backoffice.pendingTransfers'),
          count: _listTotal(data, 'pending_transfers'),
        ),
        _listControls(data, 'pending_transfers'),
        const SizedBox(height: 9),
        if (transfers.isEmpty)
          filteredTransfers
              ? _empty(Icons.search_off, t('search.directory.noResults'))
              : _empty(
                  Icons.check_circle_outline,
                  t('backoffice.noPendingTransfers'),
                )
        else
          ...transfers.map(
            (transfer) => _cardSpacing(
              _BackofficeCard(
                icon: Icons.account_balance_outlined,
                title: _ownerLabel(transfer),
                subtitle:
                    '${_money(_integer(transfer['amount_cents']), currency: _text(transfer['currency'], fallback: 'EUR'))} · ${_text(transfer['payment_reference'])}',
                status: t('backoffice.status.awaiting_transfer'),
                details: [
                  _text(_map(transfer['plan'])['name']),
                  '${t('backoffice.due')}: ${_date(transfer['due_at'])}',
                ],
                actions: [
                  FilledButton.icon(
                    onPressed: _busy ? null : () => _confirmTransfer(transfer),
                    icon: const Icon(Icons.done_all_outlined),
                    label: Text(t('backoffice.markPaid')),
                  ),
                ],
              ),
            ),
          ),
        const SizedBox(height: 8),
        _BackofficeHeading(
          title: t('backoffice.userSubscriptions'),
          count: _listTotal(data, 'user_subscriptions'),
        ),
        if (statuses.isNotEmpty || _userSubscriptionStatus.isNotEmpty) ...[
          DropdownButtonFormField<String>(
            key: const ValueKey('user-subscriptions-status'),
            initialValue: _userSubscriptionStatus,
            isExpanded: true,
            decoration: InputDecoration(labelText: t('backoffice.status')),
            items: [
              for (final status in {'', ...statuses, _userSubscriptionStatus})
                DropdownMenuItem(
                  value: status,
                  child: Text(
                    status.isEmpty
                        ? t('editorial.status.all')
                        : _status(status),
                  ),
                ),
            ],
            onChanged: (value) {
              if (value == null || value == _userSubscriptionStatus) return;
              _userSubscriptionStatus = value;
              _pages['user_subscriptions'] = 1;
              _reload();
            },
          ),
          const SizedBox(height: 8),
        ],
        _listControls(data, 'user_subscriptions'),
        const SizedBox(height: 9),
        if (userSubscriptions.isEmpty)
          filteredUsers
              ? _empty(Icons.search_off, t('search.directory.noResults'))
              : _empty(Icons.person_outline, t('backoffice.noSubscriptions'))
        else
          ...userSubscriptions.map(
            (subscription) =>
                _subscriptionCard(data, subscription, isClub: false),
          ),
        const SizedBox(height: 8),
        _BackofficeHeading(
          title: t('backoffice.clubSubscriptions'),
          count: _listTotal(data, 'club_subscriptions'),
        ),
        _listControls(data, 'club_subscriptions'),
        const SizedBox(height: 9),
        if (clubSubscriptions.isEmpty)
          _empty(Icons.apartment_outlined, t('backoffice.noSubscriptions'))
        else
          ...clubSubscriptions.map(
            (subscription) =>
                _subscriptionCard(data, subscription, isClub: true),
          ),
      ],
    );
  }

  Widget _subscriptionCard(
    _Json data,
    _Json subscription, {
    required bool isClub,
  }) {
    final t = AirmiusScope.of(context).t;
    final status = _text(subscription['status'], fallback: 'active');
    final owner = isClub
        ? _map(subscription['club'])
        : _map(subscription['user']);
    return _cardSpacing(
      _BackofficeCard(
        icon: isClub ? Icons.apartment_outlined : Icons.person_outline,
        title: _text(owner['name'], fallback: t('backoffice.subscription')),
        subtitle: _text(
          _map(subscription['plan'])['name'],
          fallback: t('backoffice.plan'),
        ),
        status: _status(status),
        details: [
          '${t('backoffice.provider')}: ${_text(subscription['payment_provider'], fallback: '–')}',
          '${t('backoffice.periodEnds')}: ${_date(subscription['current_period_ends_at'])}',
        ],
        actions: [
          if (_integer(owner['id']) > 0)
            OutlinedButton.icon(
              key: ValueKey("edit-subscription-$isClub-${subscription['id']}"),
              onPressed: _busy
                  ? null
                  : () => _assignSubscription(
                      data,
                      editing: subscription,
                      club: isClub,
                    ),
              icon: const Icon(Icons.edit_outlined),
              label: Text(t('common.edit')),
            ),
          if (status != 'cancelled' && status != 'cancels_at_period_end')
            OutlinedButton.icon(
              onPressed: _busy
                  ? null
                  : () => _cancelSubscription(subscription, isClub: isClub),
              icon: const Icon(Icons.cancel_outlined),
              label: Text(t('backoffice.cancel')),
            ),
          FilledButton.tonalIcon(
            onPressed: _busy
                ? null
                : () => _renewSubscription(subscription, isClub: isClub),
            icon: const Icon(Icons.update_outlined),
            label: Text(t('backoffice.renew')),
          ),
        ],
      ),
    );
  }

  Widget _billing(_Json data) {
    final t = AirmiusScope.of(context).t;
    final abilities = _map(data['abilities']);
    final canBilling = abilities['billing_manage'] == true;
    final subscriptionInvoices = _maps(data['subscription_invoices']);
    final invoices = _maps(data['invoices']);
    final payments = _maps(data['payments']);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (canBilling)
          Wrap(
            spacing: 9,
            runSpacing: 9,
            children: [
              FilledButton.icon(
                onPressed: _busy ? null : () => _createInvoice(data),
                icon: const Icon(Icons.note_add_outlined),
                label: Text(t('backoffice.newInvoice')),
              ),
              OutlinedButton.icon(
                onPressed: _busy ? null : () => _createPayment(data),
                icon: const Icon(Icons.add_card_outlined),
                label: Text(t('backoffice.newPayment')),
              ),
            ],
          ),
        if (canBilling) const SizedBox(height: 14),
        _BackofficeHeading(
          title: t('backoffice.subscriptionInvoices'),
          count: _listTotal(data, 'subscription_invoices'),
        ),
        DropdownButtonFormField<String>(
          key: const ValueKey('subscription-invoices-status'),
          initialValue: _invoiceStatus,
          isExpanded: true,
          decoration: InputDecoration(labelText: t('backoffice.status')),
          items: [
            for (final status in const [
              '',
              'open',
              'awaiting_transfer',
              'overdue',
              'paid',
              'cancelled',
            ])
              DropdownMenuItem(
                value: status,
                child: Text(
                  status.isEmpty ? t('editorial.status.all') : _status(status),
                ),
              ),
          ],
          onChanged: (value) {
            if (value == null || value == _invoiceStatus) return;
            _invoiceStatus = value;
            _pages['subscription_invoices'] = 1;
            _reload();
          },
        ),
        const SizedBox(height: 8),
        _listControls(data, 'subscription_invoices'),
        const SizedBox(height: 9),
        if (subscriptionInvoices.isEmpty)
          _empty(Icons.receipt_outlined, t('backoffice.noInvoices'))
        else
          ...subscriptionInvoices.map(
            (invoice) => _cardSpacing(
              _BackofficeCard(
                icon: Icons.receipt_outlined,
                title: _text(
                  invoice['number'],
                  fallback: t('backoffice.invoice'),
                ),
                subtitle:
                    '${_ownerLabel(invoice)} · ${_money(_integer(invoice['amount_cents']), currency: _text(invoice['currency'], fallback: 'EUR'))}',
                status: _status(_text(invoice['status'])),
                details: [
                  _text(invoice['title']),
                  '${t('backoffice.due')}: ${_date(invoice['due_at'])}',
                ],
                actions: [
                  if (invoice['can_download'] == true)
                    _documentButton('subscription', _integer(invoice['id'])),
                  if (const [
                    'open',
                    'awaiting_transfer',
                    'overdue',
                  ].contains(invoice['status']))
                    FilledButton.icon(
                      onPressed: _busy
                          ? null
                          : () => _markSubscriptionInvoicePaid(invoice),
                      icon: const Icon(Icons.done_all_outlined),
                      label: Text(t('backoffice.markPaid')),
                    ),
                ],
              ),
            ),
          ),
        if (canBilling) ...[
          const SizedBox(height: 8),
          _BackofficeHeading(
            title: t('backoffice.billing'),
            count: _listTotal(data, 'invoices'),
          ),
          _listControls(data, 'invoices'),
          const SizedBox(height: 9),
          if (invoices.isEmpty)
            _empty(Icons.description_outlined, t('backoffice.noInvoices'))
          else
            ...invoices.map(
              (invoice) => _cardSpacing(
                _BackofficeCard(
                  icon: Icons.description_outlined,
                  title: _text(
                    invoice['number'],
                    fallback: t('backoffice.invoice'),
                  ),
                  subtitle:
                      '${_ownerLabel(invoice)} · ${_text(invoice['amount_display'], fallback: _decimalMoney(invoice['amount']))}',
                  status: _status(_text(invoice['status'])),
                  details: [
                    _text(invoice['title']),
                    _text(invoice['type_label']),
                    if (invoice['received_payment_method'] != null)
                      commerceReceivedMethodLabel(
                        context,
                        _text(invoice['received_payment_method']),
                      ),
                    '${t('backoffice.paidAmount')}: ${_text(invoice['paid_amount_display'], fallback: _decimalMoney(invoice['paid_amount']))}',
                    '${t('backoffice.due')}: ${_date(invoice['due_date'])}',
                  ],
                  actions: [
                    if (invoice['can_download'] == true)
                      _documentButton(
                        _text(invoice['type']),
                        _integer(invoice['raw_id']),
                      ),
                    if (invoice['can_update_status'] == true)
                      OutlinedButton.icon(
                        onPressed: _busy
                            ? null
                            : () => _chooseInvoiceStatus(invoice),
                        icon: const Icon(Icons.sync_outlined),
                        label: Text(t('backoffice.changeStatus')),
                      ),
                    if (invoice['can_confirm_payment'] == true)
                      FilledButton.icon(
                        onPressed: _busy
                            ? null
                            : () => _confirmCommerceInvoice(invoice),
                        icon: const Icon(Icons.done_all_outlined),
                        label: Text(commercePaymentLabel(context)),
                      ),
                    if (invoice['can_delete'] == true)
                      IconButton.filledTonal(
                        tooltip: t('common.delete'),
                        onPressed: _busy ? null : () => _deleteInvoice(invoice),
                        icon: const Icon(Icons.delete_outline),
                      ),
                  ],
                ),
              ),
            ),
          const SizedBox(height: 8),
          _BackofficeHeading(
            title: t('backoffice.payments'),
            count: _listTotal(data, 'payments'),
          ),
          _listControls(data, 'payments'),
          const SizedBox(height: 9),
          if (payments.isEmpty)
            _empty(Icons.payments_outlined, t('backoffice.noPayments'))
          else
            ...payments.map(
              (payment) => _cardSpacing(
                _BackofficeCard(
                  icon: Icons.payments_outlined,
                  title: _ownerLabel(payment),
                  subtitle: _decimalMoney(payment['amount']),
                  status: _paymentLabel(_text(payment['status'])),
                  details: [
                    if (_map(payment['user']).isNotEmpty)
                      _assignmentLabel(_map(payment['user'])),
                    if (_map(payment['invoice']).isNotEmpty)
                      '${t('backoffice.invoice')}: ${_text(_map(payment['invoice'])['number'])}',
                    '${t('backoffice.method')}: ${_translatedValue('backoffice.method', payment['method'])}',
                    '${t('backoffice.reference')}: ${_text(payment['reference'], fallback: '–')}',
                    '${t('backoffice.paidAt')}: ${_date(payment['paid_at'])}',
                  ],
                  actions: [
                    IconButton.filledTonal(
                      tooltip: t('common.delete'),
                      onPressed: _busy ? null : () => _deletePayment(payment),
                      icon: const Icon(Icons.delete_outline),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ],
    );
  }

  Widget _contracts(_Json data) {
    final t = AirmiusScope.of(context).t;
    final abilities = _map(data['abilities']);
    final canEdit = abilities['finance_edit'] == true;
    final contracts = _maps(data['contracts']);
    final meta = _map(data['contracts_meta']);
    final options = _map(data['options']);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        TextField(
          key: const ValueKey('contract-search'),
          controller: _contractsSearch,
          maxLength: 120,
          textInputAction: TextInputAction.search,
          onSubmitted: (_) => _searchContracts(),
          decoration: InputDecoration(
            labelText: t('adminNative.search'),
            suffixIcon: IconButton(
              tooltip: t('adminNative.search'),
              icon: const Icon(Icons.search),
              onPressed: _searchContracts,
            ),
          ),
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          initialValue: _contractsStatus,
          isExpanded: true,
          decoration: InputDecoration(labelText: t('backoffice.status')),
          items: ['all', ..._strings(options['contract_statuses'])]
              .map(
                (value) => DropdownMenuItem(
                  value: value,
                  child: Text(
                    value == 'all'
                        ? t('editorial.status.all')
                        : _translatedValue('backoffice.status', value),
                  ),
                ),
              )
              .toList(),
          onChanged: (value) {
            if (value == null) return;
            _contractsStatus = value;
            _contractsPage = 1;
            _reload();
          },
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          initialValue: _contractsCategory,
          isExpanded: true,
          decoration: InputDecoration(labelText: t('backoffice.category')),
          items: ['all', ..._strings(options['contract_categories'])]
              .map(
                (value) => DropdownMenuItem(
                  value: value,
                  child: Text(
                    value == 'all'
                        ? t('editorial.status.all')
                        : _translatedValue('backoffice.category', value),
                  ),
                ),
              )
              .toList(),
          onChanged: (value) {
            if (value == null) return;
            _contractsCategory = value;
            _contractsPage = 1;
            _reload();
          },
        ),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            IconButton(
              tooltip: t('adminNative.previous'),
              onPressed: _contractsPage > 1
                  ? () {
                      _contractsPage--;
                      _reload();
                    }
                  : null,
              icon: const Icon(Icons.chevron_left),
            ),
            Text(
              '${_integer(meta['current_page'], fallback: 1)} / ${_integer(meta['last_page'], fallback: 1)}',
            ),
            IconButton(
              tooltip: t('adminNative.next'),
              onPressed: _contractsPage < _integer(meta['last_page'])
                  ? () {
                      _contractsPage++;
                      _reload();
                    }
                  : null,
              icon: const Icon(Icons.chevron_right),
            ),
          ],
        ),
        if (canEdit) ...[
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: FilledButton.icon(
              onPressed: _busy ? null : () => _editContract(data),
              icon: const Icon(Icons.add_circle_outline),
              label: Text(t('backoffice.newContract')),
            ),
          ),
          const SizedBox(height: 14),
        ],
        if (contracts.isEmpty)
          _empty(Icons.description_outlined, t('backoffice.noContracts'))
        else
          ...contracts.map(
            (contract) => _cardSpacing(
              _BackofficeCard(
                icon: Icons.description_outlined,
                title: _text(
                  contract['name'],
                  fallback: t('backoffice.contract'),
                ),
                subtitle:
                    '${_decimalMoney(contract['amount'], currency: _text(contract['currency'], fallback: 'EUR'))} · ${_translatedValue('backoffice.interval', contract['billing_interval'])}',
                status: _status(_text(contract['status'])),
                details: [
                  _text(contract['vendor']),
                  if (_map(contract['owner']).isNotEmpty)
                    '${t('clubTasks.assignee')}: ${_assignmentLabel(_map(contract['owner']))}',
                  '${t('backoffice.monthlyEquivalent')}: ${_decimalMoney(contract['monthly_equivalent'], currency: _text(contract['currency'], fallback: 'EUR'))}',
                  '${t('backoffice.nextDue')}: ${_date(contract['next_due_on'])}',
                  if (_text(contract['notice_until_on']).isNotEmpty)
                    '${t('backoffice.noticeUntil')}: ${_date(contract['notice_until_on'])}',
                ],
                actions: canEdit
                    ? [
                        OutlinedButton.icon(
                          key: ValueKey("edit-contract-${contract['id']}"),
                          onPressed: _busy
                              ? null
                              : () => _editContract(data, contract: contract),
                          icon: const Icon(Icons.edit_outlined),
                          label: Text(t('common.edit')),
                        ),
                        IconButton.filledTonal(
                          tooltip: t('common.delete'),
                          onPressed: _busy
                              ? null
                              : () => _deleteContract(contract),
                          icon: const Icon(Icons.delete_outline),
                        ),
                      ]
                    : const [],
              ),
            ),
          ),
      ],
    );
  }

  Widget _empty(IconData icon, String title) =>
      _BackofficeMessage(icon: icon, title: title);

  Widget _cardSpacing(Widget child) =>
      Padding(padding: const EdgeInsets.only(bottom: 11), child: child);

  static const _actors = [
    'sportler',
    'trainer',
    'verein',
    'eltern',
    'sponsor',
    'anbieter',
    'enterprise',
  ];
  String _actorLabel(String key) {
    final language = AirmiusScope.of(context).language;
    final labels = switch (language) {
      AirmiusLanguage.en => [
        'Athletes',
        'Coaches',
        'Clubs',
        'Parents',
        'Sponsors',
        'Providers',
        'Enterprise',
      ],
      AirmiusLanguage.fr => [
        'Sportifs',
        'Entraîneurs',
        'Clubs',
        'Parents',
        'Sponsors',
        'Prestataires',
        'Entreprises',
      ],
      AirmiusLanguage.ar => [
        'الرياضيون',
        'المدربون',
        'الأندية',
        'الآباء',
        'الرعاة',
        'مقدمو الخدمات',
        'الشركات',
      ],
      _ => [
        'Sportler',
        'Trainer',
        'Vereine',
        'Eltern',
        'Sponsoren',
        'Anbieter',
        'Enterprise',
      ],
    };
    return _actors.contains(key) ? labels[_actors.indexOf(key)] : key;
  }

  Future<void> _editPlan(_Json plan) async {
    var target = _text(plan['target_actor'], fallback: 'sportler');
    final form = GlobalKey<FormState>();
    String? validate(String? text) {
      final value = (text ?? '').trim();
      return RegExp(r'^\d+([.,]\d{1,2})?$').hasMatch(value) &&
              _decimal(value) <= 999999
          ? null
          : "${AirmiusScope.of(context).t('backoffice.rangeAmount')} 0 – 999999,00";
    }

    final t = AirmiusScope.of(context).t;
    final monthly = TextEditingController(
      text: (_integer(plan['monthly_price_cents']) / 100).toStringAsFixed(2),
    );
    final yearly = TextEditingController(
      text: (_integer(plan['yearly_price_cents']) / 100).toStringAsFixed(2),
    );
    var active = plan['is_active'] == true;
    var isPublic = plan['is_public'] == true;
    final saved = await _accountDialog<bool>(
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(t('backoffice.editPlan')),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  _text(plan['name']),
                  style: const TextStyle(fontWeight: FontWeight.w900),
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  key: const ValueKey('edit-plan-target'),
                  initialValue: target,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: t('backoffice.target'),
                  ),
                  items: [
                    for (final key in {..._actors, target})
                      DropdownMenuItem(
                        value: key,
                        child: Text(_actorLabel(key)),
                      ),
                  ],
                  onChanged: (value) =>
                      setDialogState(() => target = value ?? target),
                ),
                Form(
                  key: form,
                  child: Column(
                    children: [
                      TextFormField(
                        validator: validate,
                        controller: monthly,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: InputDecoration(
                          labelText: t('backoffice.monthlyPrice'),
                          prefixIcon: const Icon(Icons.euro_outlined),
                        ),
                      ),
                      const SizedBox(height: 10),
                      TextFormField(
                        validator: validate,
                        controller: yearly,
                        keyboardType: const TextInputType.numberWithOptions(
                          decimal: true,
                        ),
                        decoration: InputDecoration(
                          labelText: t('backoffice.yearlyPrice'),
                          prefixIcon: const Icon(Icons.euro_outlined),
                        ),
                      ),
                    ],
                  ),
                ),
                SwitchListTile.adaptive(
                  contentPadding: EdgeInsets.zero,
                  title: Text(t('backoffice.active')),
                  value: active,
                  onChanged: (value) => setDialogState(() => active = value),
                ),
                SwitchListTile.adaptive(
                  contentPadding: EdgeInsets.zero,
                  title: Text(t('backoffice.public')),
                  value: isPublic,
                  onChanged: (value) => setDialogState(() => isPublic = value),
                ),
              ],
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext, false),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              onPressed: () {
                if (form.currentState!.validate()) {
                  Navigator.pop(dialogContext, true);
                }
              },
              child: Text(t('common.save')),
            ),
          ],
        ),
      ),
    );
    if (saved != true) {
      monthly.dispose();
      yearly.dispose();
      return;
    }
    final monthlyCents = _amountCents(monthly.text);
    final yearlyCents = _amountCents(yearly.text);
    monthly.dispose();
    yearly.dispose();
    await _run(
      () => _client.adminUpdateSubscriptionPlan(_integer(plan['id']), {
        'target_actor': target,
        'description': _nullableText(plan['description']),
        'monthly_price_cents': monthlyCents,
        'yearly_price_cents': yearlyCents,
        'member_limit': plan['member_limit'],
        'team_limit': plan['team_limit'],
        'storage_gb': _integer(plan['storage_gb'], fallback: 1),
        'minimum_term_months': plan['minimum_term_months'],
        'cancellation_notice_days': plan['cancellation_notice_days'],
        'cta_label': _nullableText(plan['cta_label']),
        'badge': _nullableText(plan['badge']),
        'is_public': isPublic,
        'is_active': active,
        'country_prices': _maps(plan['country_prices']),
      }),
      success: t('backoffice.planSaved'),
    );
  }

  Future<void> _assignSubscription(
    _Json data, {
    _Json? editing,
    bool club = false,
  }) async {
    final t = AirmiusScope.of(context).t;
    final catalog = _maps(data['plans']);
    if (catalog.isEmpty) return;
    String actor = club ? 'club' : 'user';
    _Json? owner = editing == null ? null : _map(editing[actor]);
    _Json? existing = editing;
    int? planId;
    var status = 'active';
    String? period;
    List<_Json> options() => catalog
        .where((p) => (p['target_actor'] == 'verein') == (actor == 'club'))
        .toList();
    void select(int? id) {
      final items = _maps(owner?['subscriptions']);
      existing =
          editing ??
          (actor == 'club'
              ? items.firstOrNull
              : items.where((s) => _map(s['plan'])['id'] == id).firstOrNull);
      planId = id;
      status = _text(existing?['status'], fallback: 'active');
      period = _nullableText(existing?['current_period_ends_at']);
    }

    void resetPlan() {
      final current = editing ?? _maps(owner?['subscriptions']).firstOrNull;
      final id = _map(current?['plan'])['id'];
      final eligible = options();
      select(
        eligible.any((p) => p['id'] == id)
            ? id as int
            : current != null
            ? null
            : eligible.firstOrNull?['id'] as int?,
      );
    }

    resetPlan();
    final saved = await _accountDialog<bool>(
      builder: (dialog) => StatefulBuilder(
        builder: (context, change) => AlertDialog(
          title: Text(t('backoffice.assignSubscription')),
          scrollable: true,
          content: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              if (editing == null) ...[
                SegmentedButton<String>(
                  segments: [
                    ButtonSegment(
                      value: 'user',
                      label: Text(t('backoffice.user')),
                    ),
                    ButtonSegment(
                      value: 'club',
                      label: Text(t('backoffice.club')),
                    ),
                  ],
                  selected: {actor},
                  onSelectionChanged: (v) => change(() {
                    actor = v.first;
                    owner = null;
                    resetPlan();
                  }),
                ),
                const SizedBox(height: 12),
                _lookupButton(
                  actor == 'club' ? 'subscription_clubs' : 'subscription_users',
                  t('backoffice.recipient'),
                  owner == null ? '' : _assignmentLabel(owner!),
                  (record) {
                    if (context.mounted) {
                      change(() {
                        owner = record;
                        resetPlan();
                      });
                    }
                  },
                ),
              ] else
                Text(_assignmentLabel(owner!)),
              const SizedBox(height: 12),
              DropdownButtonFormField<int>(
                key: ValueKey("assign-plan-$actor-${owner?['id']}"),
                initialValue: planId,
                isExpanded: true,
                decoration: InputDecoration(labelText: t('backoffice.plan')),
                items: [
                  for (final p in options())
                    DropdownMenuItem(
                      value: _integer(p['id']),
                      child: Text(
                        _text(p['name']),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                ],
                onChanged: (v) => change(() => select(v)),
              ),
              if (existing != null)
                Text(
                  '${_text(_map(existing?['plan'])['name'])} · ${_status(_text(existing?['status']))}',
                ),
              DropdownButtonFormField<String>(
                key: ValueKey("assign-status-$actor-${owner?['id']}-$planId"),
                initialValue: status,
                isExpanded: true,
                decoration: InputDecoration(labelText: t('backoffice.status')),
                items: [
                  for (final value in {
                    'trialing',
                    'active',
                    'past_due',
                    'cancelled',
                    'cancels_at_period_end',
                    status,
                  })
                    DropdownMenuItem(
                      value: value,
                      child: Text(
                        _status(value),
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                ],
                onChanged: (v) => change(() => status = v ?? status),
              ),
              _dateChoice(
                context,
                'current_period_ends_at',
                t('backoffice.periodEnds'),
                period,
                (v) {
                  if (context.mounted) change(() => period = v);
                },
              ),
            ],
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              key: const ValueKey('confirm-assignment'),
              onPressed: owner == null || planId == null
                  ? null
                  : () => Navigator.pop(dialog, true),
              child: Text(t('common.save')),
            ),
          ],
        ),
      ),
    );
    if (saved != true || !mounted || owner == null || planId == null) return;
    final body = {
      'user_subscription_id': actor == 'user' ? (existing?['id']) : null,
      'subscription_plan_id': planId,
      'status': status,
      'trial_ends_at': existing?['trial_ends_at'],
      'current_period_ends_at': period,
      'payment_provider': existing == null
          ? 'manual'
          : existing?['payment_provider'],
    };
    await _run(
      () => actor == 'user'
          ? _client.adminAssignUserSubscription(_integer(owner!['id']), body)
          : _client.adminAssignClubSubscription(_integer(owner!['id']), body),
      success: t('backoffice.subscriptionSaved'),
    );
  }

  Future<void> _confirmTransfer(_Json transfer) async {
    final t = AirmiusScope.of(context).t;
    if (!await _confirm(
      title: t('backoffice.confirmPaymentTitle'),
      body: [
        _text(transfer['payment_reference']),
        _ownerLabel(transfer),
        _money(
          _integer(transfer['amount_cents']),
          currency: _text(transfer['currency'], fallback: 'EUR'),
        ),
        t('backoffice.confirmPaymentBody'),
      ].join('\n'),
      confirmLabel: t('backoffice.markPaid'),
    )) {
      return;
    }
    await _run(
      () => _client.adminMarkSubscriptionTransferPaid(_integer(transfer['id'])),
      success: t('backoffice.paymentConfirmed'),
    );
  }

  Future<void> _cancelSubscription(
    _Json subscription, {
    required bool isClub,
  }) async {
    final t = AirmiusScope.of(context).t;
    if (!await _confirm(
      title: t('backoffice.cancelTitle'),
      body: t('backoffice.cancelBody'),
      confirmLabel: t('backoffice.cancel'),
      destructive: true,
    )) {
      return;
    }
    await _run(
      () => isClub
          ? _client.adminCancelClubSubscription(_integer(subscription['id']))
          : _client.adminCancelUserSubscription(_integer(subscription['id'])),
      success: t('backoffice.subscriptionSaved'),
    );
  }

  Future<void> _renewSubscription(
    _Json subscription, {
    required bool isClub,
  }) async {
    final t = AirmiusScope.of(context).t;
    await _run(
      () => isClub
          ? _client.adminRenewClubSubscription(_integer(subscription['id']))
          : _client.adminRenewUserSubscription(_integer(subscription['id'])),
      success: t('backoffice.subscriptionSaved'),
    );
  }

  Future<void> _markSubscriptionInvoicePaid(_Json invoice) async {
    final t = AirmiusScope.of(context).t;
    final amount = _money(
      _integer(invoice['amount_cents']),
      currency: _text(invoice['currency'], fallback: 'EUR'),
    );
    if (!await _confirm(
      title: t('backoffice.confirmPaymentTitle'),
      body: [
        _text(invoice['number']),
        '${_ownerLabel(invoice)} · $amount',
        t('backoffice.confirmPaymentBody'),
      ].join('\n'),
      confirmLabel: t('backoffice.markPaid'),
    )) {
      return;
    }
    await _run(
      () => _client.adminMarkSubscriptionInvoicePaid(_integer(invoice['id'])),
      success: t('backoffice.paymentConfirmed'),
    );
  }

  Future<void> _createInvoice(_Json data) async {
    final t = AirmiusScope.of(context).t;
    final sources = _strings(_map(data['options'])['invoice_sources']);
    var actor = 'user';
    int? ownerId;
    String ownerName = '';
    var source = sources.isEmpty ? 'custom' : sources.first;
    final title = TextEditingController();
    final amount = TextEditingController();
    final description = TextEditingController();
    final result = await _accountDialog<_Json>(
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) {
          return AlertDialog(
            title: Text(t('backoffice.newInvoice')),
            content: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  SegmentedButton<String>(
                    segments: [
                      ButtonSegment(
                        value: 'user',
                        label: Text(t('backoffice.user')),
                        icon: const Icon(Icons.person_outline),
                      ),
                      ButtonSegment(
                        value: 'club',
                        label: Text(t('backoffice.club')),
                        icon: const Icon(Icons.apartment_outlined),
                      ),
                    ],
                    selected: {actor},
                    onSelectionChanged: (value) => setDialogState(() {
                      actor = value.first;
                      ownerId = null;
                      ownerName = '';
                    }),
                  ),
                  const SizedBox(height: 10),
                  _lookupButton(
                    actor == 'user' ? 'users' : 'clubs',
                    t('backoffice.recipient'),
                    ownerName,
                    (record) => setDialogState(() {
                      ownerId = _integer(record['id']);
                      ownerName = _text(record['name']);
                    }),
                  ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    initialValue: source,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: t('backoffice.invoiceType'),
                    ),
                    items: sources
                        .map(
                          (value) => DropdownMenuItem(
                            value: value,
                            child: Text(
                              _translatedValue('backoffice.source', value),
                            ),
                          ),
                        )
                        .toList(),
                    onChanged: (value) =>
                        setDialogState(() => source = value ?? source),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: title,
                    textCapitalization: TextCapitalization.sentences,
                    decoration: InputDecoration(
                      labelText: t('backoffice.invoiceTitle'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: amount,
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: InputDecoration(
                      labelText: t('backoffice.amount'),
                      prefixIcon: const Icon(Icons.euro_outlined),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextField(
                    controller: description,
                    minLines: 2,
                    maxLines: 4,
                    decoration: InputDecoration(
                      labelText: t('backoffice.description'),
                    ),
                  ),
                ],
              ),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(dialogContext),
                child: Text(t('common.cancel')),
              ),
              FilledButton(
                onPressed: () {
                  if (ownerId == null ||
                      title.text.trim().isEmpty ||
                      _decimal(amount.text) <= 0) {
                    showFormFeedback(context, formMessage(context, 'required'));
                    return;
                  }
                  Navigator.pop(dialogContext, {
                    'source': source,
                    'club_id': actor == 'club' ? ownerId : null,
                    'user_id': actor == 'user' ? ownerId : null,
                    'number': null,
                    'title': title.text.trim(),
                    'description': description.text.trim().isEmpty
                        ? null
                        : description.text.trim(),
                    'amount': _decimal(amount.text),
                    'status': 'open',
                    'due_date': DateTime.now()
                        .add(const Duration(days: 14))
                        .toIso8601String()
                        .split('T')
                        .first,
                    'issued_at': DateTime.now()
                        .toIso8601String()
                        .split('T')
                        .first,
                  });
                },
                child: Text(t('common.save')),
              ),
            ],
          );
        },
      ),
    );
    title.dispose();
    amount.dispose();
    description.dispose();
    if (result == null) return;
    await _run(
      () => _client.adminCreateInvoice(result),
      success: t('backoffice.invoiceSaved'),
    );
  }

  Future<void> _confirmCommerceInvoice(_Json invoice) async {
    final body = await confirmCommercePayment(
      context,
      orderLabel: _text(invoice['number']),
      amountLabel: _text(invoice['amount_display']),
    );
    if (body == null || !mounted) return;
    await _run(
      () => _client.adminMarkCommerceOrderPaid(
        _integer(invoice['raw_id']),
        body: body,
      ),
      success: AirmiusScope.of(context).t('backoffice.paymentSaved'),
    );
  }

  Future<void> _chooseInvoiceStatus(_Json invoice) async {
    final t = AirmiusScope.of(context).t;
    final status = await showModalBottomSheet<String>(
      context: context,
      showDragHandle: true,
      builder: (sheetContext) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 4, 20, 12),
              child: Text(
                t('backoffice.changeStatus'),
                style: Theme.of(
                  context,
                ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
              ),
            ),
            ...const ['open', 'pending', 'paid', 'overdue', 'cancelled'].map(
              (value) => ListTile(
                minTileHeight: 52,
                leading: Icon(_statusIcon(value)),
                title: Text(_status(value)),
                onTap: () => Navigator.pop(sheetContext, value),
              ),
            ),
          ],
        ),
      ),
    );
    if (status == null) return;
    await _run(
      () => _client.adminUpdateInvoiceStatus(
        _integer(invoice['raw_id'] ?? invoice['id']),
        status,
      ),
      success: t('backoffice.invoiceSaved'),
    );
  }

  Future<void> _deleteInvoice(_Json invoice) async {
    final t = AirmiusScope.of(context).t;
    if (!await _confirm(
      title: t('backoffice.deleteInvoiceTitle'),
      body: t('backoffice.deleteInvoiceBody'),
      confirmLabel: t('common.delete'),
      destructive: true,
    )) {
      return;
    }
    await _run(
      () => _client.adminDeleteInvoice(
        _integer(invoice['raw_id'] ?? invoice['id']),
      ),
      success: t('backoffice.invoiceDeleted'),
    );
  }

  // The text fields stay mounted while the closing animation runs.
  Future<T?> _accountDialog<T>({required WidgetBuilder builder}) async {
    final dialog = DialogRoute<T>(context: context, builder: builder);
    _dialogs.add(dialog);
    try {
      final result = await Navigator.of(
        context,
        rootNavigator: true,
      ).push(dialog);
      await dialog.completed;
      return mounted ? result : null;
    } finally {
      _dialogs.remove(dialog);
    }
  }

  String _assignmentLabel(_Json user) => [
    _text(user['name']),
    _text(user['email']),
  ].where((value) => value.isNotEmpty).join(' · ');

  String? _fieldLength(BuildContext context, String? raw, int limit) =>
      trimFormText(raw ?? '').runes.length > limit
      ? textLimitMessage(AirmiusScope.of(context).language, limit)
      : null;

  String? _amountError(BuildContext context, String? raw, double minimum) {
    final value = double.tryParse((raw ?? '').trim().replaceAll(',', '.'));
    if (value != null &&
        value.isFinite &&
        value >= minimum &&
        value <= 999999.99) {
      return null;
    }
    final label = AirmiusScope.of(context).t('backoffice.rangeAmount');
    final formatter = NumberFormat.decimalPatternDigits(
      locale: Localizations.localeOf(context).toLanguageTag(),
      decimalDigits: 2,
    );
    return '$label ${formatter.format(minimum)} – ${formatter.format(999999.99)}';
  }

  Widget _dateChoice(
    BuildContext context,
    String field,
    String label,
    String? value,
    ValueChanged<String?> onChanged, {
    bool optional = true,
  }) => Row(
    children: [
      Expanded(
        child: OutlinedButton(
          key: ValueKey('choose-$field'),
          onPressed: () async {
            final chosen = await _accountDialog<DateTime>(
              builder: (_) => DatePickerDialog(
                initialDate: DateTime.tryParse(value ?? '') ?? DateTime.now(),
                firstDate: DateTime(1),
                lastDate: DateTime(9999, 12, 31),
                helpText: label,
              ),
            );
            if (chosen != null && context.mounted) {
              onChanged(chosen.toIso8601String().substring(0, 10));
            }
          },
          child: Text(
            '$label · ${value == null ? '–' : MaterialLocalizations.of(context).formatCompactDate(DateTime.parse(value))}',
          ),
        ),
      ),
      if (optional && value != null)
        IconButton(
          tooltip: MaterialLocalizations.of(context).deleteButtonTooltip,
          onPressed: () => onChanged(null),
          icon: const Icon(Icons.clear),
        ),
    ],
  );

  String _paymentLabel(String status) => status == 'cancelled'
      ? AirmiusScope.of(context).t('backoffice.paymentCancelled')
      : _status(status);

  Future<void> _createPayment(_Json data) async {
    final t = AirmiusScope.of(context).t;
    int? userId;
    int? clubId;
    int? invoiceId;
    String userName = '';
    String clubName = '';
    String invoiceNumber = '';
    var method = 'bank_transfer';
    var status = 'paid';
    var paidAt = DateTime.now().toIso8601String().substring(0, 10);
    final notes = TextEditingController();
    final formKey = GlobalKey<FormState>();
    final amount = TextEditingController();
    final reference = TextEditingController();
    final result = await _accountDialog<_Json>(
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(t('backoffice.newPayment')),
          content: SingleChildScrollView(
            child: AirmiusForm(
              key: formKey,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  _lookupButton(
                    'users',
                    t('backoffice.user'),
                    userName,
                    (record) => setDialogState(() {
                      if (userId != _integer(record['id'])) {
                        invoiceId = null;
                        invoiceNumber = '';
                      }
                      userId = _integer(record['id']);
                      userName = _assignmentLabel(record);
                    }),
                  ),
                  const SizedBox(height: 10),
                  _lookupButton(
                    'clubs',
                    t('backoffice.club'),
                    clubName,
                    (record) => setDialogState(() {
                      if (clubId != _integer(record['id'])) {
                        invoiceId = null;
                        invoiceNumber = '';
                      }
                      clubId = _integer(record['id']);
                      clubName = _text(record['name']);
                    }),
                  ),
                  const SizedBox(height: 10),
                  _lookupButton(
                    'invoices',
                    t('backoffice.invoiceOptional'),
                    invoiceNumber,
                    (record) => setDialogState(() {
                      invoiceId = _integer(record['id']);
                      invoiceNumber = _text(
                        record['number'],
                        fallback: '#$invoiceId',
                      );
                    }),
                    clubId: clubId,
                    userId: userId,
                  ),
                  if (invoiceId != null)
                    TextButton(
                      onPressed: () => setDialogState(() {
                        invoiceId = null;
                        invoiceNumber = '';
                      }),
                      child: Text(t('backoffice.noInvoice')),
                    ),
                  const SizedBox(height: 10),
                  TextFormField(
                    key: const ValueKey('payment-amount'),
                    controller: amount,
                    validator: (value) => _amountError(context, value, 0.01),
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: InputDecoration(
                      labelText: t('backoffice.amount'),
                      prefixIcon: const Icon(Icons.euro_outlined),
                    ),
                  ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    key: const ValueKey('payment-status'),
                    initialValue: status,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: t('backoffice.status'),
                    ),
                    items: [
                      for (final value in [
                        'paid',
                        'pending',
                        'open',
                        'failed',
                        'cancelled',
                      ])
                        DropdownMenuItem(
                          value: value,
                          child: Text(_paymentLabel(value)),
                        ),
                    ],
                    onChanged: (value) =>
                        setDialogState(() => status = value ?? status),
                  ),
                  if (status == 'paid')
                    _dateChoice(
                      context,
                      'paid_at',
                      t('backoffice.paidAt'),
                      paidAt,
                      (value) => setDialogState(() => paidAt = value!),
                      optional: false,
                    ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    key: const ValueKey('payment-method'),
                    isExpanded: true,
                    initialValue: method,
                    decoration: InputDecoration(
                      labelText: t('backoffice.method'),
                    ),
                    items:
                        const [
                              'bank_transfer',
                              'cash',
                              'card',
                              'paypal',
                              'stripe',
                              'manual',
                            ]
                            .map(
                              (value) => DropdownMenuItem(
                                value: value,
                                child: Text(
                                  _translatedValue('backoffice.method', value),
                                ),
                              ),
                            )
                            .toList(),
                    onChanged: (value) =>
                        setDialogState(() => method = value ?? method),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: reference,
                    validator: (value) => _fieldLength(context, value, 255),
                    decoration: InputDecoration(
                      labelText: t('backoffice.reference'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    key: const ValueKey('payment-notes'),
                    controller: notes,
                    minLines: 2,
                    maxLines: 4,
                    validator: (value) => _fieldLength(context, value, 2000),
                    decoration: InputDecoration(
                      labelText: t('backoffice.notes'),
                    ),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              onPressed: userId == null || clubId == null
                  ? null
                  : () {
                      if (!formKey.currentState!.validate()) return;
                      Navigator.pop(dialogContext, {
                        'club_id': clubId,
                        'user_id': userId,
                        'invoice_id': invoiceId,
                        'amount': _decimal(amount.text),
                        'status': status,
                        'method': method,
                        'reference': reference.text.trim().isEmpty
                            ? null
                            : reference.text.trim(),
                        'paid_at': status == 'paid' ? paidAt : null,
                        'notes': _nullableText(notes.text),
                      });
                    },
              child: Text(t('common.save')),
            ),
          ],
        ),
      ),
    );
    amount.dispose();
    reference.dispose();
    notes.dispose();
    if (result == null) return;
    await _run(
      () => _client.adminCreatePayment(result),
      success: t('backoffice.paymentSaved'),
    );
  }

  Future<void> _deletePayment(_Json payment) async {
    final t = AirmiusScope.of(context).t;
    if (!await _confirm(
      title: t('backoffice.deletePaymentTitle'),
      body: t('backoffice.deletePaymentBody'),
      confirmLabel: t('common.delete'),
      destructive: true,
    )) {
      return;
    }
    await _run(
      () => _client.adminDeletePayment(_integer(payment['id'])),
      success: t('backoffice.paymentDeleted'),
    );
  }

  Future<void> _editContract(_Json data, {_Json? contract}) async {
    final t = AirmiusScope.of(context).t;
    final options = _map(data['options']);
    final categories = _strings(options['contract_categories']);
    final statuses = _strings(options['contract_statuses']);
    final intervals = _strings(options['billing_intervals']);
    final methods = _strings(options['payment_methods']);
    final name = TextEditingController(text: _text(contract?['name']));
    final vendor = TextEditingController(text: _text(contract?['vendor']));
    final amount = TextEditingController(
      text: contract == null
          ? ''
          : _decimal(contract['amount']).toStringAsFixed(2),
    );
    final number = TextEditingController(
      text: _text(contract?['contract_number']),
    );
    final notes = TextEditingController(text: _text(contract?['notes']));
    final formKey = GlobalKey<FormState>();
    final fields = {
      'currency': _text(contract?['currency'], fallback: 'EUR'),
      for (final key in [
        'cancellation_period_days',
        'account_reference',
        'contact_email',
        'website',
        'document_url',
      ])
        key: _text(contract?[key]),
    };
    final dates = {
      for (final key in [
        'next_due_on',
        'starts_on',
        'ends_on',
        'notice_until_on',
      ])
        key: _nullableText(contract?[key]),
    };
    final labels = {
      'currency': 'currency',
      'cancellation_period_days': 'noticeDays',
      'account_reference': 'accountRef',
      'contact_email': 'contactEmail',
      'website': 'website',
      'document_url': 'documentUrl',
      'next_due_on': 'nextDue',
      'starts_on': 'startDate',
      'ends_on': 'endDate',
      'notice_until_on': 'noticeUntil',
    };
    String? validateDetail(String field, String? raw) {
      final value = trimFormText(raw ?? '');
      if (value.isEmpty) return null;
      if (field == 'currency' && value.runes.length != 3) {
        return t('backoffice.currencyFormat');
      }
      if (field == 'cancellation_period_days') {
        final days = int.tryParse(value);
        if (days == null || days < 0 || days > 3650) {
          return t('backoffice.noticeRange');
        }
      }
      if (field == 'contact_email' &&
          !RegExp(r'^[^\s@]+@[^\s@]+$').hasMatch(value)) {
        return t('backoffice.invalidEmail');
      }
      if (field == 'website') {
        final uri = Uri.tryParse(value);
        if (uri == null || !uri.hasScheme || uri.host.isEmpty) {
          return t('backoffice.invalidUrl');
        }
      }
      return _fieldLength(context, value, field == 'document_url' ? 2048 : 255);
    }

    var category = _validOption(
      categories,
      _text(contract?['category']),
      'other',
    );
    var status = _validOption(statuses, _text(contract?['status']), 'active');
    var interval = _validOption(
      intervals,
      _text(contract?['billing_interval']),
      'monthly',
    );
    var method = contract == null
        ? _validOption(methods, 'invoice', '')
        : _validOption(['', ...methods], _text(contract['payment_method']), '');
    var autoRenews = contract?['auto_renews'] != false;
    _Json? owner = contract?['owner'] is Map ? _map(contract!['owner']) : null;
    final result = await _accountDialog<_Json>(
      builder: (dialogContext) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(
            contract == null
                ? t('backoffice.newContract')
                : t('backoffice.editContract'),
          ),
          content: SingleChildScrollView(
            child: AirmiusForm(
              key: formKey,
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  TextFormField(
                    controller: name,
                    validator: (value) => trimFormText(value ?? '').isEmpty
                        ? formMessage(context, 'required')
                        : _fieldLength(context, value, 255),
                    textCapitalization: TextCapitalization.words,
                    decoration: InputDecoration(
                      labelText: t('backoffice.contractName'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: vendor,
                    validator: (value) => _fieldLength(context, value, 255),
                    textCapitalization: TextCapitalization.words,
                    decoration: InputDecoration(
                      labelText: t('backoffice.vendor'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  _lookupButton(
                    'users',
                    t('clubTasks.assignee'),
                    owner == null ? '' : _assignmentLabel(owner!),
                    (record) => setDialogState(() => owner = record),
                  ),
                  if (owner != null)
                    TextButton(
                      onPressed: () => setDialogState(() => owner = null),
                      child: Text(t('clubTasks.unassigned')),
                    ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    initialValue: category,
                    decoration: InputDecoration(
                      labelText: t('backoffice.category'),
                    ),
                    items: categories
                        .map(
                          (value) => DropdownMenuItem(
                            value: value,
                            child: Text(
                              _translatedValue('backoffice.category', value),
                            ),
                          ),
                        )
                        .toList(),
                    onChanged: (value) =>
                        setDialogState(() => category = value ?? category),
                  ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    initialValue: status,
                    decoration: InputDecoration(
                      labelText: t('backoffice.status'),
                    ),
                    items: statuses
                        .map(
                          (value) => DropdownMenuItem(
                            value: value,
                            child: Text(_status(value)),
                          ),
                        )
                        .toList(),
                    onChanged: (value) =>
                        setDialogState(() => status = value ?? status),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    key: const ValueKey('contract-amount'),
                    controller: amount,
                    validator: (value) => _amountError(context, value, 0),
                    keyboardType: const TextInputType.numberWithOptions(
                      decimal: true,
                    ),
                    decoration: InputDecoration(
                      labelText: t('backoffice.amount'),
                      prefixIcon: const Icon(Icons.euro_outlined),
                    ),
                  ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    initialValue: interval,
                    decoration: InputDecoration(
                      labelText: t('backoffice.billingInterval'),
                    ),
                    items: intervals
                        .map(
                          (value) => DropdownMenuItem(
                            value: value,
                            child: Text(
                              _translatedValue('backoffice.interval', value),
                            ),
                          ),
                        )
                        .toList(),
                    onChanged: (value) =>
                        setDialogState(() => interval = value ?? interval),
                  ),
                  const SizedBox(height: 10),
                  DropdownButtonFormField<String>(
                    isExpanded: true,
                    key: const ValueKey('contract-method'),
                    initialValue: method,
                    decoration: InputDecoration(
                      labelText: t('backoffice.method'),
                    ),
                    items: ['', ...methods]
                        .map(
                          (value) => DropdownMenuItem(
                            value: value,
                            child: Text(
                              value.isEmpty
                                  ? t('backoffice.unknownMethod')
                                  : _translatedValue(
                                      'backoffice.method',
                                      value,
                                    ),
                            ),
                          ),
                        )
                        .toList(),
                    onChanged: (value) =>
                        setDialogState(() => method = value ?? method),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: number,
                    validator: (value) => _fieldLength(context, value, 255),
                    decoration: InputDecoration(
                      labelText: t('backoffice.contractNumber'),
                    ),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: notes,
                    validator: (value) => _fieldLength(context, value, 5000),
                    minLines: 2,
                    maxLines: 4,
                    decoration: InputDecoration(
                      labelText: t('backoffice.notes'),
                    ),
                  ),
                  for (final field in dates.keys) ...[
                    const SizedBox(height: 10),
                    _dateChoice(
                      context,
                      field,
                      t('backoffice.${labels[field]}'),
                      dates[field],
                      (date) => setDialogState(() => dates[field] = date),
                    ),
                  ],
                  for (final field in fields.keys) ...[
                    const SizedBox(height: 10),
                    TextFormField(
                      key: ValueKey('contract-$field'),
                      initialValue: fields[field],
                      onChanged: (value) => fields[field] = value,
                      validator: (value) => validateDetail(field, value),
                      textCapitalization: field == 'currency'
                          ? TextCapitalization.characters
                          : TextCapitalization.none,
                      keyboardType: switch (field) {
                        'contact_email' => TextInputType.emailAddress,
                        'website' || 'document_url' => TextInputType.url,
                        'cancellation_period_days' => TextInputType.number,
                        _ => TextInputType.text,
                      },
                      decoration: InputDecoration(
                        labelText: t('backoffice.${labels[field]}'),
                      ),
                    ),
                  ],
                  SwitchListTile.adaptive(
                    contentPadding: EdgeInsets.zero,
                    title: Text(t('backoffice.autoRenews')),
                    value: autoRenews,
                    onChanged: (value) =>
                        setDialogState(() => autoRenews = value),
                  ),
                ],
              ),
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(t('common.cancel')),
            ),
            FilledButton(
              onPressed: () {
                if (!formKey.currentState!.validate()) return;
                if (dates['starts_on'] != null &&
                    dates['ends_on'] != null &&
                    dates['ends_on']!.compareTo(dates['starts_on']!) < 0) {
                  showFormFeedback(context, t('backoffice.badEndDate'));
                  return;
                }
                Navigator.pop(dialogContext, {
                  'owner_user_id': owner?['id'],
                  'name': name.text.trim(),
                  'vendor': vendor.text.trim().isEmpty
                      ? null
                      : vendor.text.trim(),
                  'category': category,
                  'status': status,
                  'amount': _decimal(amount.text),
                  'currency': _text(
                    fields['currency'],
                    fallback: 'EUR',
                  ).toUpperCase(),
                  'billing_interval': interval,
                  'payment_method': _nullableText(method),
                  ...dates,
                  'cancellation_period_days': int.tryParse(
                    fields['cancellation_period_days']!.trim(),
                  ),
                  'auto_renews': autoRenews,
                  'contract_number': number.text.trim().isEmpty
                      ? null
                      : number.text.trim(),
                  for (final key in [
                    'account_reference',
                    'contact_email',
                    'website',
                    'document_url',
                  ])
                    key: _nullableText(fields[key]),
                  'notes': notes.text.trim().isEmpty ? null : notes.text.trim(),
                });
              },
              child: Text(t('common.save')),
            ),
          ],
        ),
      ),
    );
    name.dispose();
    vendor.dispose();
    amount.dispose();
    number.dispose();
    notes.dispose();
    if (result == null) return;
    await _run(
      () => contract == null
          ? _client.adminCreateContract(result)
          : _client.adminUpdateContract(_integer(contract['id']), result),
      success: t('backoffice.contractSaved'),
    );
  }

  Future<void> _deleteContract(_Json contract) async {
    final t = AirmiusScope.of(context).t;
    if (!await _confirm(
      title: t('backoffice.deleteContractTitle'),
      body: t('backoffice.deleteContractBody'),
      confirmLabel: t('common.delete'),
      destructive: true,
    )) {
      return;
    }
    await _run(
      () => _client.adminDeleteContract(_integer(contract['id'])),
      success: t('backoffice.contractDeleted'),
    );
  }

  Future<bool> _confirm({
    required String title,
    required String body,
    required String confirmLabel,
    bool destructive = false,
  }) async {
    final result = await _accountDialog<bool>(
      builder: (dialogContext) => AlertDialog(
        title: Text(title),
        content: Text(body),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(AirmiusScope.of(context).t('common.cancel')),
          ),
          FilledButton(
            style: destructive
                ? FilledButton.styleFrom(
                    backgroundColor: Theme.of(context).colorScheme.error,
                  )
                : null,
            onPressed: () => Navigator.pop(dialogContext, true),
            child: Text(confirmLabel),
          ),
        ],
      ),
    );
    return result == true;
  }

  String _money(int cents, {String currency = 'EUR'}) {
    final language = AirmiusScope.of(context).language;
    return NumberFormat.simpleCurrency(
      locale: language.locale.toLanguageTag(),
      name: currency,
    ).format(cents / 100);
  }

  String _decimalMoney(dynamic value, {String currency = 'EUR'}) {
    final language = AirmiusScope.of(context).language;
    return NumberFormat.simpleCurrency(
      locale: language.locale.toLanguageTag(),
      name: currency,
    ).format(_decimal(value));
  }

  String _date(dynamic value) {
    final raw = _text(value);
    if (raw.isEmpty) return '–';
    final parsed = DateTime.tryParse(raw);
    if (parsed == null) return raw;
    return MaterialLocalizations.of(context).formatMediumDate(parsed.toLocal());
  }

  String _status(String value) {
    if (value.isEmpty) return '–';
    return AirmiusScope.of(context).t('backoffice.status.$value');
  }

  String _translatedValue(String prefix, dynamic value) {
    final raw = _text(value);
    if (raw.isEmpty) return '–';
    return AirmiusScope.of(context).t('$prefix.$raw');
  }

  String _ownerLabel(_Json item) {
    final t = AirmiusScope.of(context).t;
    final user = _map(item['user']);
    final club = _map(item['club']);
    if (club.isNotEmpty) {
      return _text(club['name'], fallback: t('backoffice.club'));
    }
    return _text(
      user['name'],
      fallback: _text(user['email'], fallback: t('backoffice.user')),
    );
  }
}

class _BackofficeMetric extends StatelessWidget {
  const _BackofficeMetric({
    required this.value,
    required this.label,
    required this.icon,
  });

  final String value;
  final String label;
  final IconData icon;

  @override
  Widget build(BuildContext context) => Container(
    constraints: const BoxConstraints(minWidth: 145),
    padding: const EdgeInsets.all(13),
    decoration: BoxDecoration(
      color: Theme.of(
        context,
      ).colorScheme.surfaceContainerHighest.withValues(alpha: 0.72),
      borderRadius: BorderRadius.circular(15),
      border: Border.all(color: Theme.of(context).dividerColor),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icon, size: 22, color: Theme.of(context).colorScheme.primary),
        const SizedBox(width: 9),
        Flexible(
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
      ],
    ),
  );
}

class _BackofficeOverviewTile extends StatelessWidget {
  const _BackofficeOverviewTile({
    required this.icon,
    required this.title,
    required this.value,
  });

  final IconData icon;
  final String title;
  final String value;

  @override
  Widget build(BuildContext context) => AirmiusPanel(
    child: Row(
      children: [
        Container(
          width: 48,
          height: 48,
          decoration: BoxDecoration(
            color: Theme.of(
              context,
            ).colorScheme.primary.withValues(alpha: 0.12),
            borderRadius: BorderRadius.circular(15),
          ),
          child: Icon(icon, color: Theme.of(context).colorScheme.primary),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Text(
            title,
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
        ),
        Text(
          value,
          style: Theme.of(
            context,
          ).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w900),
        ),
      ],
    ),
  );
}

class _BackofficeHeading extends StatelessWidget {
  const _BackofficeHeading({required this.title, required this.count});

  final String title;
  final int count;

  @override
  Widget build(BuildContext context) => Row(
    children: [
      Expanded(
        child: Text(
          title,
          style: Theme.of(
            context,
          ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
        ),
      ),
      Badge(label: Text('$count')),
    ],
  );
}

class _BackofficeCard extends StatelessWidget {
  const _BackofficeCard({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.status,
    required this.details,
    required this.actions,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final String status;
  final List<String> details;
  final List<Widget> actions;

  @override
  Widget build(BuildContext context) {
    final cleanDetails = details.where((detail) => detail.trim().isNotEmpty);
    return AirmiusPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Container(
                width: 48,
                height: 48,
                decoration: BoxDecoration(
                  color: Theme.of(
                    context,
                  ).colorScheme.primary.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(15),
                ),
                child: Icon(icon, color: Theme.of(context).colorScheme.primary),
              ),
              const SizedBox(width: 12),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: const TextStyle(
                        fontSize: 16,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    if (subtitle.isNotEmpty) ...[
                      const SizedBox(height: 4),
                      Text(subtitle),
                    ],
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          Align(
            alignment: AlignmentDirectional.centerStart,
            child: StatusPill(status),
          ),
          if (cleanDetails.isNotEmpty) ...[
            const SizedBox(height: 12),
            ...cleanDetails.map(
              (detail) => Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text(
                  detail,
                  style: TextStyle(
                    color: Theme.of(context).colorScheme.onSurfaceVariant,
                  ),
                ),
              ),
            ),
          ],
          if (actions.isNotEmpty) ...[
            const SizedBox(height: 12),
            Wrap(spacing: 8, runSpacing: 8, children: actions),
          ],
        ],
      ),
    );
  }
}

class _BackofficeMessage extends StatelessWidget {
  const _BackofficeMessage({
    required this.icon,
    required this.title,
    this.action,
  });

  final IconData icon;
  final String title;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 52, color: Theme.of(context).colorScheme.primary),
          const SizedBox(height: 12),
          Text(
            title,
            textAlign: TextAlign.center,
            style: Theme.of(
              context,
            ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
          ),
          if (action != null) ...[const SizedBox(height: 14), action!],
        ],
      ),
    ),
  );
}

_Json _map(dynamic value) => value is Map
    ? value.map((key, entry) => MapEntry(key.toString(), entry))
    : <String, dynamic>{};

List<_Json> _maps(dynamic value) => value is List
    ? value.map(_map).where((item) => item.isNotEmpty).toList()
    : [];

List<String> _strings(dynamic value) =>
    value is List ? value.map((item) => item.toString()).toList() : [];

String _text(dynamic value, {String fallback = ''}) {
  final text = value?.toString().trim() ?? '';
  return text.isEmpty ? fallback : text;
}

String? _nullableText(dynamic value) {
  final text = _text(value);
  return text.isEmpty ? null : text;
}

int _integer(dynamic value, {int fallback = 0}) =>
    value is num ? value.toInt() : int.tryParse('$value') ?? fallback;

double _decimal(dynamic value) {
  if (value is num) return value.toDouble();
  return double.tryParse(
        '$value'.trim().replaceAll(RegExp(r'\s'), '').replaceAll(',', '.'),
      ) ??
      0;
}

int _amountCents(String value) => (_decimal(value) * 100).round();

String _validOption(List<String> values, String current, String fallback) {
  if (values.contains(current)) return current;
  if (values.contains(fallback)) return fallback;
  return values.isEmpty ? fallback : values.first;
}

IconData _statusIcon(String status) => switch (status) {
  'paid' => Icons.check_circle_outline,
  'overdue' => Icons.warning_amber_outlined,
  'cancelled' => Icons.cancel_outlined,
  'pending' => Icons.schedule_outlined,
  _ => Icons.radio_button_unchecked,
};
