import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_team_choices.dart';
import '../core/airmius_theme.dart';
import '../core/paged_choices.dart';
import '../widgets/airmius_widgets.dart';

class TeamBulkOrdersScreen extends StatelessWidget {
  const TeamBulkOrdersScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = AirmiusServicesScope.of(context).authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (_, _) => _OrderWorkspace(key: ObjectKey(auth.session)),
    );
  }
}

class _OrderWorkspace extends StatefulWidget {
  const _OrderWorkspace({super.key});
  @override
  State<_OrderWorkspace> createState() => _OrderWorkspaceState();
}

class _OrderWorkspaceState extends State<_OrderWorkspace> {
  Future<List<JsonMap>>? _clubsFuture;
  Future<_BulkOrderBundle>? _future;
  bool _busy = false;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String _copy(String de, String en) =>
      Localizations.localeOf(context).languageCode == 'de' ? de : en;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _load();
    _clubsFuture ??= _loadClubs();
  }

  int _page = 1;
  int _request = 0;
  Timer? _boundary;

  @override
  void dispose() {
    _boundary?.cancel();
    super.dispose();
  }

  // Refresh only at the next opening or closing, without another network request.
  void _scheduleBoundary(List<JsonMap> orders) {
    _boundary?.cancel();
    final now = DateTime.now();
    DateTime? next;
    for (final order in orders) {
      if (order['status'] != 'open') continue;
      for (final key in ['order_window_starts_at', 'order_deadline_at']) {
        final date = DateTime.tryParse(_text(order[key]));
        if (date != null &&
            !date.isBefore(now) &&
            (next == null || date.isBefore(next))) {
          next = date;
        }
      }
    }
    if (next == null) return;
    _boundary = Timer(
      next.difference(now) + const Duration(milliseconds: 10),
      () {
        if (!mounted) return;
        setState(() {});
        _scheduleBoundary(orders);
      },
    );
  }

  Future<_BulkOrderBundle> _load() async {
    _boundary?.cancel();
    final request = ++_request;
    final client = _client;
    final result = await client.commerceTeamBulkOrders(
      page: _page,
      perPage: 25,
    );
    final list = AirmiusPage<JsonMap>.fromJson(result, (row) => row);
    if (mounted && request == _request) {
      if (_page > list.lastPage && list.lastPage >= 1) {
        _page = list.lastPage;
        return _load();
      }
      _scheduleBoundary(list.items);
    }
    return _BulkOrderBundle(
      orders: list.items,
      page: list.currentPage,
      lastPage: list.lastPage,
    );
  }

  Future<List<JsonMap>> _loadClubs() async {
    final client = _client;
    final clubs = await pagedChoices(
      path: '/api/v1/commerce/team-bulk-orders',
      fetch: (page) =>
          client.commerceTeamBulkOrders(page: page, choices: 'clubs'),
      stillActive: () => mounted,
    );
    return clubs
        .where((club) => _bool(club['can_manage_shop_products']))
        .toList();
  }

  void _reload() => setState(() {
    _future = _load();
    _clubsFuture = _loadClubs();
  });

  void _goTo(int page) => setState(() {
    _page = page;
    _future = _load();
  });

  Future<void> _create(List<JsonMap> clubs) async {
    final created = await _sheet(
      (client) => _CreateBulkOrderSheet(client: client, clubs: clubs),
    );
    if (created == true && mounted) _goTo(1);
  }

  Future<void> _order(JsonMap order) async {
    final saved = await _sheet(
      (client) => _BulkOrderItemSheet(client: client, order: order),
    );
    if (saved == true && mounted) _goTo(_page);
  }

  Future<bool?> _sheet(Widget Function(AirmiusApiClient) buildSheet) {
    final auth = AirmiusServicesScope.of(context).authState;
    final client = _client;
    return showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      backgroundColor: airmiusSurfaceColor(context),
      builder: (context) => ListenableBuilder(
        listenable: auth,
        builder: (context, child) {
          if (client.token == auth.session?.token) return child!;
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (context.mounted && ModalRoute.of(context)?.isCurrent == true) {
              Navigator.of(context).pop(false);
            }
          });
          return const SizedBox.shrink();
        },
        child: buildSheet(client),
      ),
    );
  }

  Future<void> _export(JsonMap order) async {
    if (_busy) return;
    final auth = AirmiusServicesScope.of(context).authState;
    final client = _client;
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(_copy('Lieferantenexport', 'Supplier export')),
        content: Text(
          _copy(
            'Der Export enthält Namen, E-Mail-Adressen und Bestelldaten. In die Zwischenablage kopieren?',
            'The export contains names, email addresses and order details. Copy to clipboard?',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text(_copy('Abbrechen', 'Cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(context, true),
            child: Text(_copy('Kopieren', 'Copy')),
          ),
        ],
      ),
    );
    if (!mounted || confirmed != true || auth.session?.token != client.token) {
      return;
    }
    setState(() => _busy = true);
    try {
      final response = await client.commerceTeamBulkOrderSupplierExport(
        _int(order['id']),
      );
      if (!mounted || auth.session?.token != client.token) return;
      final content = const JsonEncoder.withIndent(
        '  ',
      ).convert(response['data']);
      await Clipboard.setData(ClipboardData(text: content));
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            _copy(
              'Lieferantenexport wurde in die Zwischenablage kopiert.',
              'Supplier export copied to the clipboard.',
            ),
          ),
        ),
      );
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

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_copy('Teamsammelbestellungen', 'Team bulk orders')),
        actions: [
          IconButton(
            tooltip: _copy('Aktualisieren', 'Refresh'),
            onPressed: _busy ? null : _reload,
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: FutureBuilder<_BulkOrderBundle>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    const Icon(Icons.error_outline, size: 42),
                    const SizedBox(height: 12),
                    Text(
                      snapshot.error is AirmiusApiException
                          ? (snapshot.error! as AirmiusApiException).userMessage
                          : _copy(
                              'Sammelbestellungen konnten nicht geladen werden.',
                              'Bulk orders could not be loaded.',
                            ),
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 16),
                    FilledButton.icon(
                      onPressed: _reload,
                      icon: const Icon(Icons.refresh),
                      label: Text(_copy('Erneut versuchen', 'Try again')),
                    ),
                  ],
                ),
              ),
            );
          }
          final bundle = snapshot.data ?? const _BulkOrderBundle();
          return ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 110),
            children: [
              AirmiusPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Icon(
                          Icons.groups_2_outlined,
                          color: airmiusAccentColor(context),
                        ),
                        const SizedBox(width: 10),
                        Expanded(
                          child: Text(
                            _copy(
                              'Größen und Mengen gemeinsam erfassen',
                              'Collect sizes and quantities together',
                            ),
                            style: TextStyle(
                              color: airmiusTextColor(context),
                              fontSize: 19,
                              fontWeight: FontWeight.w900,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Text(
                      _copy(
                        'Mitglieder tragen ihre Position bis zur Frist ein. Preise werden beim Anlegen festgeschrieben; nur Berechtigte erhalten den Lieferantenexport.',
                        'Members submit their line before the deadline. Prices are frozen when created; only authorized managers can export supplier data.',
                      ),
                      style: TextStyle(
                        color: airmiusMutedColor(context),
                        height: 1.4,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
              if (bundle.lastPage > 1)
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    IconButton(
                      tooltip: _copy('Zurück', 'Previous'),
                      onPressed: _busy || bundle.page <= 1
                          ? null
                          : () => _goTo(bundle.page - 1),
                      icon: const Icon(Icons.chevron_left),
                    ),
                    Semantics(
                      liveRegion: true,
                      child: Text('${bundle.page} / ${bundle.lastPage}'),
                    ),
                    IconButton(
                      tooltip: _copy('Weiter', 'Next'),
                      onPressed: _busy || bundle.page >= bundle.lastPage
                          ? null
                          : () => _goTo(bundle.page + 1),
                      icon: const Icon(Icons.chevron_right),
                    ),
                  ],
                ),
              if (bundle.orders.isEmpty)
                AirmiusPanel(
                  child: Text(
                    _copy(
                      'Noch keine Sammelbestellung für deine Vereine oder Teams.',
                      'No bulk order for your clubs or teams yet.',
                    ),
                  ),
                )
              else
                for (final order in bundle.orders) ...[
                  _BulkOrderCard(
                    order: order,
                    busy: _busy,
                    onOrder: () => _order(order),
                    onExport: () => _export(order),
                  ),
                  const SizedBox(height: 12),
                ],
            ],
          );
        },
      ),
      floatingActionButton: FutureBuilder<List<JsonMap>>(
        future: _clubsFuture,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const SizedBox.shrink();
          }
          if (snapshot.hasError) {
            return FloatingActionButton.extended(
              onPressed: () => setState(() {
                _clubsFuture = _loadClubs();
              }),
              label: Text(_copy('Vereine erneut laden', 'Reload clubs')),
              icon: const Icon(Icons.refresh),
            );
          }
          final clubs = snapshot.data ?? const <JsonMap>[];
          if (clubs.isEmpty) return const SizedBox.shrink();
          return FloatingActionButton.extended(
            onPressed: _busy ? null : () => _create(clubs),
            icon: const Icon(Icons.add_shopping_cart),
            label: Text(_copy('Sammelauftrag', 'Bulk order')),
          );
        },
      ),
    );
  }
}

class _BulkOrderCard extends StatelessWidget {
  const _BulkOrderCard({
    required this.order,
    required this.busy,
    required this.onOrder,
    required this.onExport,
  });

  final JsonMap order;
  final bool busy;
  final VoidCallback onOrder;
  final VoidCallback onExport;

  @override
  Widget build(BuildContext context) {
    final viewer = _map(order['viewer']);
    final item = _map(viewer['item']);
    final deadline = DateTime.tryParse(_text(order['order_deadline_at']));
    final currency = _text(order['currency'], fallback: 'EUR');
    final formatter = NumberFormat.simpleCurrency(name: currency);
    final now = DateTime.now();
    final starts = DateTime.tryParse(_text(order['order_window_starts_at']));
    final pending =
        order['status'] == 'open' && starts != null && starts.isAfter(now);
    final deadlineOpen =
        !pending &&
        (order['status'] ?? 'open') == 'open' &&
        deadline != null &&
        !deadline.isBefore(now);
    return AirmiusPanel(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Icon(
                Icons.inventory_2_outlined,
                color: airmiusAccentColor(context),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _text(order['title']),
                      style: TextStyle(
                        color: airmiusTextColor(context),
                        fontSize: 18,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                    Text(
                      _text(_map(order['team'])['name'], fallback: 'Team'),
                      style: TextStyle(color: airmiusMutedColor(context)),
                    ),
                  ],
                ),
              ),
              Chip(
                label: Text(
                  pending
                      ? (Localizations.localeOf(context).languageCode == 'de'
                            ? 'Geplant'
                            : 'Scheduled')
                      : deadlineOpen
                      ? (Localizations.localeOf(context).languageCode == 'de'
                            ? 'Offen'
                            : 'Open')
                      : (Localizations.localeOf(context).languageCode == 'de'
                            ? 'Beendet'
                            : 'Closed'),
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            '${formatter.format(_int(order['payable_unit_price_cents']) / 100)} · ${deadline == null ? '-' : DateFormat('dd.MM.yyyy, HH:mm').format(deadline.toLocal())}',
            style: TextStyle(
              color: airmiusTextColor(context),
              fontWeight: FontWeight.w700,
            ),
          ),
          if (_int(order['team_members_count']) > 0) ...[
            const SizedBox(height: 10),
            Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  Localizations.localeOf(context).languageCode == 'de'
                      ? 'Rückmeldungen im Team'
                      : 'Team responses',
                  style: TextStyle(
                    color: airmiusMutedColor(context),
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Text(
                  '${_int(order['items_count'])} / ${_int(order['team_members_count'])} (${_int(order['completion_percent'])}%)',
                  style: TextStyle(
                    color: airmiusMutedColor(context),
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
            const SizedBox(height: 6),
            ClipRRect(
              borderRadius: BorderRadius.circular(999),
              child: LinearProgressIndicator(
                value: (_int(order['completion_percent']).clamp(0, 100)) / 100,
                minHeight: 6,
              ),
            ),
          ],
          if (pending)
            Text(
              (Localizations.localeOf(context).languageCode == 'de'
                      ? 'Bestellstart '
                      : 'Orders open ') +
                  DateFormat('dd.MM.yyyy, HH:mm').format(starts.toLocal()),
            ),
          if (item.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(
              '${Localizations.localeOf(context).languageCode == 'de' ? 'Deine Position' : 'Your line'}: ${_int(item['quantity'])}',
              style: const TextStyle(fontWeight: FontWeight.w800),
            ),
          ],
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              if (_bool(viewer['is_team_member']))
                FilledButton.icon(
                  onPressed: busy || !deadlineOpen ? null : onOrder,
                  icon: const Icon(Icons.edit_outlined),
                  label: Text(
                    item.isEmpty
                        ? (Localizations.localeOf(context).languageCode == 'de'
                              ? 'Position erfassen'
                              : 'Add line')
                        : (Localizations.localeOf(context).languageCode == 'de'
                              ? 'Position ändern'
                              : 'Edit line'),
                  ),
                ),
              if (_bool(viewer['can_manage']))
                OutlinedButton.icon(
                  onPressed: busy ? null : onExport,
                  icon: const Icon(Icons.download_outlined),
                  label: Text(
                    Localizations.localeOf(context).languageCode == 'de'
                        ? 'Lieferantenexport'
                        : 'Supplier export',
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }
}

class _CreateBulkOrderSheet extends StatefulWidget {
  const _CreateBulkOrderSheet({required this.client, required this.clubs});

  final AirmiusApiClient client;
  final List<JsonMap> clubs;

  @override
  State<_CreateBulkOrderSheet> createState() => _CreateBulkOrderSheetState();
}

class _CreateBulkOrderSheetState extends State<_CreateBulkOrderSheet> {
  final _title = TextEditingController();
  int? _clubId;
  int? _teamId;
  int? _productId;
  DateTime _deadline = DateTime.now().add(const Duration(days: 7));
  List<JsonMap> _teams = const [];
  List<JsonMap> _products = const [];
  int _teamRevision = 0;
  bool _loadingTeams = false;
  bool _teamError = false;
  bool _busy = false;
  String? _error;

  String _copy(String de, String en) =>
      Localizations.localeOf(context).languageCode == 'de' ? de : en;

  @override
  void dispose() {
    _title.dispose();
    super.dispose();
  }

  Future<void> _selectClub(int? value) async {
    final revision = ++_teamRevision;
    bool current() => mounted && revision == _teamRevision;
    setState(() {
      _loadingTeams = value != null;
      _teamError = false;
      if (_clubId != value) _productId = null;
      _clubId = value;
      _teamId = null;
      _teams = const [];
      _products = const [];
      _error = null;
    });
    if (value == null) return;
    try {
      final choices = await Future.wait([
        widget.client.teamChoices(clubId: value, stillActive: current),
        pagedChoices(
          path: '/api/v1/commerce/team-bulk-orders',
          fetch: (page) => widget.client.commerceTeamBulkOrders(
            page: page,
            choices: 'products',
            clubId: value,
          ),
          clubId: value,
          stillActive: current,
        ),
      ]);
      if (current()) {
        setState(() {
          _teams = choices[0];
          _products = choices[1];
        });
      }
    } on AirmiusApiException catch (error) {
      if (current()) {
        setState(() {
          _error = error.userMessage;
          _teamError = true;
        });
      }
    } finally {
      if (current()) setState(() => _loadingTeams = false);
    }
  }

  Future<void> _pickDeadline() async {
    final date = await showDatePicker(
      context: context,
      initialDate: _deadline,
      firstDate: DateTime.now(),
      lastDate: DateTime.now().add(const Duration(days: 730)),
    );
    if (date == null || !mounted) return;
    final time = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(_deadline),
    );
    if (!mounted || time == null) return;
    setState(() {
      _deadline = DateTime(
        date.year,
        date.month,
        date.day,
        time.hour,
        time.minute,
      );
    });
  }

  Future<void> _submit() async {
    if (_busy || _loadingTeams) return;
    if (_clubId == null ||
        _teamId == null ||
        _productId == null ||
        !_teams.any((team) => _int(team['id']) == _teamId) ||
        !_products.any(
          (product) =>
              _int(product['id']) == _productId &&
              _int(product['club_id']) == _clubId,
        )) {
      setState(
        () => _error = _copy(
          'Bitte alle Pflichtfelder wählen.',
          'Please select all required fields.',
        ),
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.client.createCommerceTeamBulkOrder({
        'club_id': _clubId,
        'team_id': _teamId,
        'marketplace_product_id': _productId,
        if (_title.text.trim().isNotEmpty) 'title': _title.text.trim(),
        'order_deadline_at': _deadline.toUtc().toIso8601String(),
      });
      if (mounted) Navigator.pop(context, true);
    } on AirmiusApiException catch (error) {
      if (mounted) setState(() => _error = error.userMessage);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final products = _products
        .where((item) => _int(item['club_id']) == _clubId)
        .toList();
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: .9,
      minChildSize: .65,
      maxChildSize: .98,
      builder: (context, controller) => ListView(
        controller: controller,
        padding: EdgeInsets.fromLTRB(
          18,
          10,
          18,
          30 + MediaQuery.viewInsetsOf(context).bottom,
        ),
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  _copy('Sammelauftrag anlegen', 'Create bulk order'),
                  style: const TextStyle(
                    fontSize: 22,
                    fontWeight: FontWeight.w900,
                  ),
                ),
              ),
              IconButton(
                onPressed: () => Navigator.pop(context),
                icon: const Icon(Icons.close),
              ),
            ],
          ),
          const SizedBox(height: 14),
          DropdownButtonFormField<int>(
            isExpanded: true,
            initialValue: _clubId,
            decoration: InputDecoration(labelText: _copy('Verein', 'Club')),
            items: widget.clubs
                .map(
                  (club) => DropdownMenuItem(
                    value: _int(club['id']),
                    child: Text(
                      _text(club['name']),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                )
                .toList(),
            onChanged: _busy ? null : _selectClub,
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<int>(
            isExpanded: true,
            key: ValueKey('bulk-teams-$_teamRevision'),
            initialValue: _teamId,
            decoration: InputDecoration(labelText: _copy('Team', 'Team')),
            items: _teams
                .map(
                  (team) => DropdownMenuItem(
                    value: _int(team['id']),
                    child: Text(
                      _text(team['name']),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                )
                .toList(),
            onChanged: _busy || _teams.isEmpty
                ? null
                : (value) => setState(() => _teamId = value),
          ),
          if (_loadingTeams) const LinearProgressIndicator(),
          if (_teamError)
            TextButton(
              onPressed: () => _selectClub(_clubId),
              child: Text(_copy('Erneut versuchen', 'Try again')),
            )
          else if (!_loadingTeams && _clubId != null && _teams.isEmpty)
            Text(_copy('Keine Teams verfügbar.', 'No teams available.')),
          const SizedBox(height: 12),
          DropdownButtonFormField<int>(
            isExpanded: true,
            key: ValueKey('bulk-products-$_clubId'),
            initialValue: _productId,
            decoration: InputDecoration(
              labelText: _copy('Teamwear-Produkt', 'Teamwear product'),
            ),
            items: products
                .map(
                  (product) => DropdownMenuItem(
                    value: _int(product['id']),
                    child: Text(
                      _text(product['title']),
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                )
                .toList(),
            onChanged: _busy
                ? null
                : (value) => setState(() => _productId = value),
          ),
          if (!_loadingTeams &&
              !_teamError &&
              _clubId != null &&
              products.isEmpty) ...[
            const SizedBox(height: 8),
            Text(
              _copy(
                'Für diesen Verein ist noch kein freigegebenes Teamwear-Produkt verfügbar.',
                'No approved teamwear product is available for this club.',
              ),
              style: TextStyle(color: Theme.of(context).colorScheme.error),
            ),
          ],
          const SizedBox(height: 12),
          TextField(
            controller: _title,
            maxLength: 160,
            decoration: InputDecoration(
              labelText: _copy('Titel (optional)', 'Title (optional)'),
            ),
          ),
          const SizedBox(height: 12),
          ListTile(
            contentPadding: const EdgeInsets.symmetric(horizontal: 12),
            shape: RoundedRectangleBorder(
              borderRadius: BorderRadius.circular(8),
              side: BorderSide(color: airmiusBorderColor(context)),
            ),
            leading: const Icon(Icons.event_outlined),
            title: Text(_copy('Bestellfrist', 'Order deadline')),
            subtitle: Text(DateFormat('dd.MM.yyyy, HH:mm').format(_deadline)),
            trailing: const Icon(Icons.chevron_right),
            onTap: _busy ? null : _pickDeadline,
          ),
          if (_error != null) ...[
            const SizedBox(height: 12),
            Text(
              _error!,
              style: TextStyle(
                color: Theme.of(context).colorScheme.error,
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
          const SizedBox(height: 18),
          FilledButton.icon(
            onPressed: _busy || _loadingTeams ? null : _submit,
            icon: _busy
                ? const SizedBox.square(
                    dimension: 18,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Icon(Icons.check),
            label: Text(_copy('Sammelauftrag speichern', 'Save bulk order')),
          ),
        ],
      ),
    );
  }
}

class _BulkOrderItemSheet extends StatefulWidget {
  const _BulkOrderItemSheet({required this.client, required this.order});

  final AirmiusApiClient client;
  final JsonMap order;

  @override
  State<_BulkOrderItemSheet> createState() => _BulkOrderItemSheetState();
}

class _BulkOrderItemSheetState extends State<_BulkOrderItemSheet> {
  late final TextEditingController _quantity;
  late final TextEditingController _size;
  late final TextEditingController _name;
  late final TextEditingController _number;
  bool _busy = false;
  String? _error;

  String _copy(String de, String en) =>
      Localizations.localeOf(context).languageCode == 'de' ? de : en;

  @override
  void initState() {
    super.initState();
    final viewer = _map(widget.order['viewer']);
    final item = _map(viewer['item']);
    final defaults = _map(viewer['defaults']);
    final personalization = _map(item['personalization']);
    _quantity = TextEditingController(
      text: '${_int(item['quantity']).clamp(1, 99)}',
    );
    _size = TextEditingController(text: _text(personalization['size']));
    _name = TextEditingController(
      text: _text(
        personalization['name'],
        fallback: _text(defaults['name']),
      ),
    );
    _number = TextEditingController(text: _text(personalization['number']));
  }

  @override
  void dispose() {
    _quantity.dispose();
    _size.dispose();
    _name.dispose();
    _number.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final quantity = int.tryParse(_quantity.text.trim()) ?? 0;
    if (quantity < 1 || quantity > 99) {
      setState(
        () => _error = _copy(
          'Menge muss zwischen 1 und 99 liegen.',
          'Quantity must be between 1 and 99.',
        ),
      );
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.client.saveCommerceTeamBulkOrderItem(
        _int(widget.order['id']),
        quantity: quantity,
        personalization: {
          if (_size.text.trim().isNotEmpty) 'size': _size.text.trim(),
          if (_name.text.trim().isNotEmpty) 'name': _name.text.trim(),
          if (_number.text.trim().isNotEmpty) 'number': _number.text.trim(),
        },
      );
      if (mounted) Navigator.pop(context, true);
    } on AirmiusApiException catch (error) {
      if (mounted) setState(() => _error = error.userMessage);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: EdgeInsets.fromLTRB(
        18,
        18,
        18,
        MediaQuery.viewInsetsOf(context).bottom + 24,
      ),
      child: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(
              _copy('Deine Bestellposition', 'Your order line'),
              style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w900),
            ),
            const SizedBox(height: 14),
            TextField(
              controller: _quantity,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(
                labelText: _copy('Menge', 'Quantity'),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _size,
              decoration: InputDecoration(
                labelText: _copy('Größe (optional)', 'Size (optional)'),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _name,
              decoration: InputDecoration(
                labelText: _copy(
                  'Name auf Produkt (optional)',
                  'Name on product (optional)',
                ),
              ),
            ),
            const SizedBox(height: 10),
            TextField(
              controller: _number,
              keyboardType: TextInputType.number,
              decoration: InputDecoration(
                labelText: _copy('Nummer (optional)', 'Number (optional)'),
              ),
            ),
            if (_error != null) ...[
              const SizedBox(height: 10),
              Text(
                _error!,
                style: TextStyle(
                  color: Theme.of(context).colorScheme.error,
                  fontWeight: FontWeight.w700,
                ),
              ),
            ],
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: _busy ? null : _submit,
              icon: const Icon(Icons.save_outlined),
              label: Text(_copy('Position speichern', 'Save line')),
            ),
          ],
        ),
      ),
    );
  }
}

class _BulkOrderBundle {
  const _BulkOrderBundle({
    this.orders = const [],
    this.page = 1,
    this.lastPage = 1,
  });

  final List<JsonMap> orders;
  final int page;
  final int lastPage;
}

JsonMap _map(Object? value) =>
    value is Map ? Map<String, dynamic>.from(value) : <String, dynamic>{};

String _text(Object? value, {String fallback = ''}) {
  final text = value?.toString().trim() ?? '';
  return text.isEmpty ? fallback : text;
}

int _int(Object? value) =>
    value is num ? value.toInt() : int.tryParse(value?.toString() ?? '') ?? 0;
bool _bool(Object? value) => value == true || value == 1 || value == '1';
