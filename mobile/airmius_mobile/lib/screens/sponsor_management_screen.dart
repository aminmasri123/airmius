import 'package:file_picker/file_picker.dart';
import '../core/sponsor_contract_client.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart' hide TextDirection;
import '../widgets/airmius_form.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/airmius_theme.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/country_field.dart';
import 'sponsor_profile_review_screen.dart';

class SponsorManagementScreen extends StatefulWidget {
  const SponsorManagementScreen({
    super.key,
    this.initialSponsorId,
    this.initialPartnershipId,
  });

  final int? initialSponsorId;
  final int? initialPartnershipId;

  @override
  State<SponsorManagementScreen> createState() =>
      _SponsorManagementScreenState();
}

class _SponsorManagementScreenState extends State<SponsorManagementScreen> {
  Future<JsonMap>? _future;
  bool _busy = false;
  bool _openedInitialReview = false;
  bool _openedInitialPartnership = false;
  int _sponsorPage = 1;
  int _partnershipPage = 1;
  String _search = '';
  String _partnershipSearch = '';
  String _scope = 'all';

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String t(String key) => AirmiusScope.of(context).t(key);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _loadManagement();
  }

  Future<JsonMap> _loadManagement() {
    if (widget.initialSponsorId != null && !_openedInitialReview) {
      return _client.sponsorManagement(sponsorId: widget.initialSponsorId);
    }
    if (widget.initialPartnershipId != null && !_openedInitialPartnership) {
      return _client.sponsorManagement(
        partnershipId: widget.initialPartnershipId,
      );
    }
    return _client.sponsorManagement(
      page: _sponsorPage,
      partnershipsPage: _partnershipPage,
      search: _search,
      scope: _scope,
      partnershipSearch: _partnershipSearch,
      partnershipId: widget.initialPartnershipId,
    );
  }

  void _reload() {
    setState(() {
      _future = _loadManagement();
    });
  }

  Future<void> _openReview(JsonMap sponsor, bool canReview) async {
    final changed = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) =>
            SponsorProfileReviewScreen(sponsor: sponsor, canReview: canReview),
      ),
    );
    if (mounted && (changed == true || widget.initialSponsorId != null)) {
      _reload();
    }
  }

  Future<void> _run(
    Future<AirmiusJson> Function() action,
    String success,
  ) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
      if (!mounted) return;
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(success)));
      _reload();
    } catch (error) {
      if (mounted) {
        if (error is AirmiusApiException &&
            [401, 403, 404, 409].contains(error.statusCode)) {
          _reload();
        }
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              '${t('sponsorAdmin.actionError')} ${error is AirmiusApiException ? error.userMessage : t('common.errorDetails')}',
            ),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _edit(
    List<JsonMap> clubs, {
    JsonMap? sponsor,
    bool allowGlobalScopes = false,
  }) async {
    final saved = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => _SponsorEditorScreen(
          clubs: clubs,
          sponsor: sponsor,
          allowGlobalScopes: allowGlobalScopes,
          client: _client,
        ),
      ),
    );
    if (!mounted) return;
    _reload();
    if (saved == true) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            t(
              sponsor == null ? 'sponsorAdmin.created' : 'sponsorAdmin.updated',
            ),
          ),
        ),
      );
    }
  }

  Future<void> _delete(JsonMap sponsor) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(t('sponsorAdmin.deleteTitle')),
        content: Text(t('sponsorAdmin.deleteQuestion')),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: Text(t('cancel')),
          ),
          FilledButton(
            style: FilledButton.styleFrom(
              backgroundColor: Theme.of(context).colorScheme.error,
              foregroundColor: Theme.of(context).colorScheme.onError,
            ),
            onPressed: () => Navigator.pop(context, true),
            child: Text(t('delete')),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    await _run(
      () => _client.deleteManagedSponsor(_adminInt(sponsor['id'])),
      t('sponsorAdmin.deleted'),
    );
  }

  String _partnershipTitle(JsonMap request) =>
      '${_adminText(_adminMap(request['sponsor'])['name'])} → ${_adminText(_adminMap(request['club'])['name'])}'
      '${_adminMap(request['club'])['id'] == null ? '' : " · #${_adminMap(request['club'])['id']}"}';

  Future<void> _openPartnership(JsonMap request) async {
    final locale = Localizations.localeOf(context).languageCode;
    final material = MaterialLocalizations.of(context);
    String date(Object? value) {
      final parsed = DateTime.tryParse(_adminText(value));
      return parsed == null ? '' : material.formatMediumDate(parsed);
    }

    final rights = request['rights_package'];
    final budget = request['budget_cents'];
    final details = {
      'sponsorCockpit.packageName': _adminText(request['package_code']),
      'sponsorCockpit.agreementMessage': _adminText(
        request['individual_offer_terms'],
      ),
      'sponsorCockpit.rights': rights is List
          ? rights.whereType<String>().join('\n')
          : '',
      'sponsorCockpit.start': date(request['starts_at']),
      'sponsorCockpit.end': date(request['ends_at']),
      'sponsorCockpit.renewalDeadline': date(request['renewal_deadline']),
      'outfitAdmin.noticeDays': _adminText(request['renewal_notice_days']),
      'sponsorCockpit.budget': budget is num
          ? NumberFormat.currency(
              locale: locale,
              name: 'EUR',
            ).format(budget / 100)
          : '',
      'sponsorAdmin.contractVersion': _adminText(request['contract_version']),
    };
    final decision = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        scrollable: true,
        title: Text(_partnershipTitle(request)),
        content: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (details.values.every((value) => value.isEmpty))
              Text(t('sponsorAdmin.partnershipNoDetails')),
            for (final entry in details.entries)
              if (entry.value.isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(bottom: 12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        t(entry.key),
                        style: const TextStyle(fontWeight: FontWeight.bold),
                      ),
                      SelectableText(entry.value),
                    ],
                  ),
                ),
          ],
        ),
        actions: [
          if (request['can_respond'] == false)
            TextButton(
              onPressed: () => Navigator.pop(dialogContext),
              child: Text(t('common.close')),
            )
          else
            Row(
              children: [
                Expanded(
                  child: OutlinedButton(
                    style: OutlinedButton.styleFrom(
                      minimumSize: const Size(0, 48),
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 10,
                      ),
                    ),
                    onPressed: () => Navigator.pop(dialogContext, false),
                    child: Text(
                      t('sponsorAdmin.partnershipReject'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: FilledButton(
                    style: FilledButton.styleFrom(
                      minimumSize: const Size(0, 48),
                      padding: const EdgeInsets.symmetric(
                        horizontal: 8,
                        vertical: 10,
                      ),
                    ),
                    onPressed: () => Navigator.pop(dialogContext, true),
                    child: Text(
                      t('sponsorAdmin.partnershipApprove'),
                      textAlign: TextAlign.center,
                    ),
                  ),
                ),
              ],
            ),
        ],
      ),
    );
    if (decision != null && mounted) {
      await _decidePartnership(request, decision);
    }
  }

  Future<void> _decidePartnership(JsonMap request, bool approve) async {
    var responseNote = '';
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        scrollable: true,
        title: Text(
          t(
            approve
                ? 'sponsorAdmin.partnershipApproveTitle'
                : 'sponsorAdmin.partnershipRejectTitle',
          ),
        ),
        content: TextField(
          onChanged: (value) => responseNote = value,
          maxLength: 2000,
          maxLines: 3,
          decoration: InputDecoration(
            labelText: t('sponsorAdmin.partnershipNote'),
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(t('cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: Text(
              t(
                approve
                    ? 'sponsorAdmin.partnershipApprove'
                    : 'sponsorAdmin.partnershipReject',
              ),
            ),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    await _run(
      () => _client.decideSponsorPartnership(
        _adminInt(request['id']),
        approve: approve,
        note: responseNote,
      ),
      t('sponsorAdmin.partnershipDecided'),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        backgroundColor:
            Theme.of(context).appBarTheme.backgroundColor ??
            airmiusSurfaceColor(context),
        surfaceTintColor: Colors.transparent,
        title: Text(
          t('sponsorAdmin.title'),
          style: const TextStyle(fontWeight: FontWeight.w900),
        ),
        actions: [
          IconButton(
            tooltip: t('sponsorAdmin.reload'),
            onPressed: _busy ? null : _reload,
            icon: const Icon(Icons.refresh_outlined),
          ),
        ],
      ),
      body: FutureBuilder<JsonMap>(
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
                    Text(
                      snapshot.error is AirmiusApiException
                          ? (snapshot.error as AirmiusApiException).userMessage
                          : 'Sponsorverwaltung konnte nicht geladen werden.',
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 16),
                    AirmiusButton(
                      label: t('sponsorAdmin.retry'),
                      icon: Icons.refresh_outlined,
                      onPressed: _reload,
                    ),
                  ],
                ),
              ),
            );
          }
          final sponsors = _adminList(snapshot.data?['data']);
          final pagination = _adminMap(snapshot.data?['pagination']);
          final sponsorMeta = _adminMap(pagination['sponsors']);
          final requestMeta = _adminMap(pagination['partnership_requests']);
          final clubs = _adminList(snapshot.data?['clubs']);
          final partnershipRequests = _adminList(
            snapshot.data?['partnership_requests'],
          );
          if (!_openedInitialPartnership &&
              widget.initialPartnershipId != null) {
            _openedInitialPartnership = true;
            final request = partnershipRequests
                .where(
                  (item) =>
                      _adminInt(item['id']) == widget.initialPartnershipId,
                )
                .firstOrNull;
            WidgetsBinding.instance.addPostFrameCallback((_) {
              if (!mounted) return;
              if (request != null) {
                _openPartnership(request);
              } else {
                ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(
                    content: Text(t('sponsorAdmin.partnershipUnavailable')),
                  ),
                );
              }
            });
          }
          final editableClubs = clubs
              .where((club) => _adminBool(club['can_edit_sponsors']))
              .toList();
          final stats = _adminMap(snapshot.data?['stats']);
          final capabilities = _adminMap(snapshot.data?['can']);
          final canReview = _adminBool(capabilities['review']);
          if (!_openedInitialReview && widget.initialSponsorId != null) {
            _openedInitialReview = true;
            final target = sponsors
                .where(
                  (item) => _adminInt(item['id']) == widget.initialSponsorId,
                )
                .firstOrNull;
            if (target != null) {
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (mounted) _openReview(target, canReview);
              });
            }
          }
          final canCreate = _adminBool(capabilities['create']);
          final canCreateGlobal = _adminBool(capabilities['create_global']);
          return PageFrame(
            title: t('sponsorAdmin.title'),
            subtitle: t('sponsorAdmin.subtitle'),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                AirmiusPanel(
                  gradient: true,
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Eyebrow(t('sponsorAdmin.secure')),
                      const SizedBox(height: 8),
                      Text(
                        t('sponsorAdmin.hero'),
                        style: TextStyle(
                          color: airmiusTextColor(context),
                          fontSize: 22,
                          fontWeight: FontWeight.w900,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        t('sponsorAdmin.accessHint'),
                        style: TextStyle(
                          color: airmiusMutedColor(context),
                          height: 1.4,
                        ),
                      ),
                      const SizedBox(height: 14),
                      if (canCreate)
                        AirmiusButton(
                          label: t('sponsorAdmin.create'),
                          icon: Icons.add_business_outlined,
                          onPressed: _busy
                              ? null
                              : () => _edit(
                                  editableClubs,
                                  allowGlobalScopes: canCreateGlobal,
                                ),
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: 14),
                if (partnershipRequests.isNotEmpty ||
                    _partnershipSearch.isNotEmpty) ...[
                  AirmiusPanel(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Row(
                          children: [
                            Expanded(
                              child: Text(
                                t('sponsorAdmin.partnershipRequests'),
                                style: TextStyle(
                                  color: airmiusTextColor(context),
                                  fontSize: 18,
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                            ),
                            IconButton(
                              tooltip: t('sponsorAdmin.partnershipHelpTitle'),
                              icon: const Icon(Icons.help_outline),
                              onPressed: () => showDialog<void>(
                                context: context,
                                builder: (dialogContext) => AlertDialog(
                                  title: Text(
                                    t('sponsorAdmin.partnershipHelpTitle'),
                                  ),
                                  content: Text(
                                    t('sponsorAdmin.partnershipHelpBody'),
                                  ),
                                  actions: [
                                    TextButton(
                                      onPressed: () =>
                                          Navigator.pop(dialogContext),
                                      child: Text(t('common.close')),
                                    ),
                                  ],
                                ),
                              ),
                            ),
                          ],
                        ),
                        const SizedBox(height: 10),
                        if (requestMeta.isNotEmpty)
                          _SponsorListControls(
                            key: const ValueKey('partnership-search'),
                            meta: requestMeta,
                            busy: _busy,
                            query: _partnershipSearch,
                            label: t('sponsorAdmin.partnershipRequests'),
                            onChange: (page, query) {
                              _partnershipPage = page;
                              _partnershipSearch = query;
                              _reload();
                            },
                          ),
                        ...partnershipRequests.map(
                          (request) => Card(
                            color: airmiusSurfaceSoftColor(context),
                            margin: const EdgeInsets.only(bottom: 10),
                            child: ListTile(
                              title: Text(
                                _partnershipTitle(request),
                                style: const TextStyle(
                                  fontWeight: FontWeight.w900,
                                ),
                              ),
                              subtitle: Text(
                                t('sponsorAdmin.partnershipDetails'),
                              ),
                              trailing: const Icon(Icons.chevron_right),
                              onTap: _busy
                                  ? null
                                  : () => _openPartnership(request),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: 14),
                ],
                Row(
                  children: [
                    Expanded(
                      child: MetricCard(
                        value: '${_adminInt(stats['total'])}',
                        label: t('sponsors.all'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: MetricCard(
                        value: '${_adminInt(stats['platform'])}',
                        label: t('sponsors.platform'),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: MetricCard(
                        value: '${_adminInt(stats['club'])}',
                        label: t('sponsors.clubs'),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 14),
                if (sponsorMeta.isNotEmpty) ...[
                  DropdownButtonFormField<String>(
                    initialValue: _scope,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: t('sponsorAdmin.scope'),
                    ),
                    items: [
                      DropdownMenuItem(
                        value: 'all',
                        child: Text(t('sponsors.all')),
                      ),
                      for (final scope in [
                        'platform',
                        'outfit_subscription',
                        'club',
                      ])
                        DropdownMenuItem(
                          value: scope,
                          child: Text(t('sponsors.scope.$scope')),
                        ),
                    ],
                    onChanged: _busy
                        ? null
                        : (value) {
                            if (value == null || value == _scope) return;
                            _sponsorPage = 1;
                            _scope = value;
                            _reload();
                          },
                  ),
                  _SponsorListControls(
                    key: const ValueKey('sponsor-search'),
                    meta: sponsorMeta,
                    busy: _busy,
                    query: _search,
                    label: t('sponsors.title'),
                    onChange: (page, query) {
                      _sponsorPage = page;
                      _search = query;
                      _reload();
                    },
                  ),
                ],
                if (sponsors.isEmpty)
                  AirmiusPanel(
                    child: Text(
                      t('sponsorAdmin.empty'),
                      textAlign: TextAlign.center,
                      style: TextStyle(color: airmiusMutedColor(context)),
                    ),
                  )
                else
                  ...sponsors.map(
                    (sponsor) => Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: AirmiusPanel(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Row(
                              children: [
                                const Icon(
                                  Icons.handshake_outlined,
                                  color: AirmiusColors.green,
                                  size: 28,
                                ),
                                const SizedBox(width: 12),
                                Expanded(
                                  child: Text(
                                    _adminText(sponsor['name']),
                                    style: TextStyle(
                                      color: airmiusTextColor(context),
                                      fontSize: 17,
                                      fontWeight: FontWeight.w900,
                                    ),
                                  ),
                                ),
                                StatusPill(
                                  t(
                                    'sponsors.scope.${_adminText(sponsor['scope'], fallback: 'platform')}',
                                  ),
                                ),
                              ],
                            ),
                            if (_adminText(sponsor['email']).isNotEmpty) ...[
                              const SizedBox(height: 8),
                              Text(
                                _adminText(sponsor['email']),
                                style: TextStyle(
                                  color: airmiusMutedColor(context),
                                ),
                              ),
                            ],
                            const SizedBox(height: 8),
                            StatusPill(
                              t(
                                'sponsorAdmin.verification.${_adminText(sponsor['verification_status'], fallback: 'pending_review')}',
                              ),
                            ),
                            if (_adminText(
                              sponsor['verification_note'],
                            ).isNotEmpty) ...[
                              const SizedBox(height: 8),
                              Text(
                                _adminText(sponsor['verification_note']),
                                style: TextStyle(
                                  color: airmiusMutedColor(context),
                                ),
                              ),
                            ],
                            const SizedBox(height: 12),
                            Wrap(
                              spacing: 10,
                              runSpacing: 10,
                              children: [
                                if (_adminText(
                                      sponsor['verification_status'],
                                    ) ==
                                    'pending_review')
                                  AirmiusButton(
                                    label: 'Änderungen prüfen',
                                    icon: Icons.fact_check_outlined,
                                    onPressed: _busy
                                        ? null
                                        : () => _openReview(sponsor, canReview),
                                  ),
                                if (_adminBool(sponsor['can_edit']))
                                  AirmiusButton(
                                    label: t('edit'),
                                    icon: Icons.edit_outlined,
                                    secondary: true,
                                    onPressed: _busy
                                        ? null
                                        : () => _edit(
                                            editableClubs,
                                            sponsor: sponsor,
                                            allowGlobalScopes: canCreateGlobal,
                                          ),
                                  ),
                                if (_adminBool(sponsor['can_delete']))
                                  AirmiusButton(
                                    label: t('delete'),
                                    icon: Icons.delete_outline,
                                    danger: true,
                                    onPressed: _busy
                                        ? null
                                        : () => _delete(sponsor),
                                  ),
                              ],
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _SponsorListControls extends StatelessWidget {
  const _SponsorListControls({
    super.key,
    required this.meta,
    required this.busy,
    required this.query,
    required this.label,
    required this.onChange,
  });

  final JsonMap meta;
  final bool busy;
  final String query;
  final String label;
  final void Function(int, String) onChange;

  @override
  Widget build(BuildContext context) {
    final current = _adminInt(meta['current_page']);
    final last = _adminInt(meta['last_page']);
    final labels = MaterialLocalizations.of(context);
    final search = labels.searchFieldLabel;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        const SizedBox(height: 12),
        TextFormField(
          key: ValueKey(query),
          initialValue: query,
          enabled: !busy,
          maxLength: 120,
          textInputAction: TextInputAction.search,
          onFieldSubmitted: (value) => onChange(1, value.trim()),
          decoration: InputDecoration(
            labelText: '$search · $label',
            counterText: '',
            prefixIcon: const Icon(Icons.search),
            suffixIcon: query.isEmpty
                ? null
                : IconButton(
                    tooltip: labels.clearButtonTooltip,
                    onPressed: busy ? null : () => onChange(1, ''),
                    icon: const Icon(Icons.clear),
                  ),
          ),
        ),
        Wrap(
          alignment: WrapAlignment.center,
          crossAxisAlignment: WrapCrossAlignment.center,
          children: [
            Text('$label · ${_adminInt(meta['total'])}'),
            if (last > 1) ...[
              IconButton(
                tooltip: labels.previousPageTooltip,
                onPressed: busy || current <= 1
                    ? null
                    : () => onChange(current - 1, query),
                icon: const Icon(Icons.chevron_left),
              ),
              Text('$current / $last', textDirection: TextDirection.ltr),
              IconButton(
                tooltip: labels.nextPageTooltip,
                onPressed: busy || current >= last
                    ? null
                    : () => onChange(current + 1, query),
                icon: const Icon(Icons.chevron_right),
              ),
            ],
          ],
        ),
        const SizedBox(height: 12),
      ],
    );
  }
}

class _SponsorClubPicker extends StatefulWidget {
  const _SponsorClubPicker({required this.client, this.selected});
  final AirmiusApiClient client;
  final int? selected;

  @override
  State<_SponsorClubPicker> createState() => _SponsorClubPickerState();
}

class _SponsorClubPickerState extends State<_SponsorClubPicker> {
  late Future<JsonMap> _future = _load();
  int _page = 1;
  String _query = '';

  Future<JsonMap> _load() => widget.client.sponsorManagement(
    clubsPage: _page,
    clubSearch: _query,
    clubPicker: true,
  );
  void _search(int page, String query) {
    setState(() {
      _page = page;
      _query = query;
      _future = _load();
    });
  }

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Scaffold(
      appBar: AppBar(title: Text(t('sponsorAdmin.club'))),
      body: SafeArea(
        child: FutureBuilder<JsonMap>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(
                child: FilledButton(
                  onPressed: () => _search(_page, _query),
                  child: Text(t('common.retry')),
                ),
              );
            }
            final pagination = _adminMap(snapshot.data?['pagination']);
            final clubs = _adminList(snapshot.data?['clubs']);
            return ListView(
              padding: const EdgeInsets.all(16),
              children: [
                _SponsorListControls(
                  key: const ValueKey('club-search'),
                  meta: _adminMap(pagination['clubs']),
                  busy: false,
                  query: _query,
                  label: "${t('sponsors.clubs')} · #ID",
                  onChange: _search,
                ),
                for (final club in clubs)
                  if (_adminBool(club['can_edit_sponsors']))
                    ListTile(
                      title: Text(_adminText(club['name'])),
                      subtitle: Text(
                        "#${club['id']}",
                        textDirection: TextDirection.ltr,
                      ),
                      selected: widget.selected == _adminInt(club['id']),
                      onTap: () => Navigator.pop(context, club),
                    ),
              ],
            );
          },
        ),
      ),
    );
  }
}

class _SponsorEditorScreen extends StatefulWidget {
  const _SponsorEditorScreen({
    required this.clubs,
    required this.allowGlobalScopes,
    required this.client,
    this.sponsor,
  });

  final List<JsonMap> clubs;
  final bool allowGlobalScopes;
  final AirmiusApiClient client;
  final JsonMap? sponsor;

  @override
  State<_SponsorEditorScreen> createState() => _SponsorEditorScreenState();
}

class _SponsorEditorScreenState extends State<_SponsorEditorScreen> {
  final _formKey = GlobalKey<FormState>();
  bool _saving = false;
  String? _saveError;
  PlatformFile? _contractFile;
  late final TextEditingController _name;
  late final TextEditingController _legalName;
  late final TextEditingController _country;
  late final TextEditingController _registration;
  late final TextEditingController _vat;
  late final TextEditingController _contact;
  late final TextEditingController _email;
  late final TextEditingController _website;
  late final TextEditingController _logoLight;
  late final TextEditingController _logoDark;
  late final TextEditingController _amount;
  late String _scope;
  int? _clubId;
  String _clubName = '';
  DateTime? _starts;
  DateTime? _ends;

  String t(String key) => AirmiusScope.of(context).t(key);

  @override
  void initState() {
    super.initState();
    final sponsor = widget.sponsor ?? const <String, dynamic>{};
    _name = TextEditingController(text: _adminText(sponsor['name']));
    _legalName = TextEditingController(text: _adminText(sponsor['legal_name']));
    _country = TextEditingController(
      text: _adminText(sponsor['country_code'], fallback: 'DE'),
    );
    _registration = TextEditingController(
      text: _adminText(sponsor['registration_number']),
    );
    _vat = TextEditingController(text: _adminText(sponsor['vat_id']));
    _contact = TextEditingController(text: _adminText(sponsor['contact_name']));
    _email = TextEditingController(text: _adminText(sponsor['email']));
    _website = TextEditingController(text: _adminText(sponsor['website']));
    _logoLight = TextEditingController(text: _adminText(sponsor['logo_light']));
    _logoDark = TextEditingController(text: _adminText(sponsor['logo_dark']));
    _amount = TextEditingController(text: _adminText(sponsor['amount']));
    _scope = _adminText(
      sponsor['scope'],
      fallback: widget.allowGlobalScopes ? 'platform' : 'club',
    );
    _clubId = _adminNullableInt(sponsor['club_id']);
    final existingClub = widget.clubs
        .where((c) => _adminInt(c['id']) == _clubId)
        .firstOrNull;
    _clubName = _adminText(
      _adminMap(sponsor['club'])['name'] ?? existingClub?['name'],
    );
    _starts = DateTime.tryParse(_adminText(sponsor['starts_at']));
    _ends = DateTime.tryParse(_adminText(sponsor['ends_at']));
  }

  @override
  void dispose() {
    for (final controller in [
      _name,
      _legalName,
      _country,
      _registration,
      _vat,
      _contact,
      _email,
      _website,
      _logoLight,
      _logoDark,
      _amount,
    ]) {
      controller.dispose();
    }
    super.dispose();
  }

  Future<void> _pickDate(bool start) async {
    final current = start ? _starts : _ends;
    final selected = await showDatePicker(
      context: context,
      initialDate: current ?? DateTime.now(),
      firstDate: DateTime(2020),
      lastDate: DateTime.now().add(const Duration(days: 3650)),
    );
    if (selected == null || !mounted) return;
    setState(() {
      if (start) {
        _starts = selected;
        if (_ends != null && _ends!.isBefore(selected)) _ends = selected;
      } else {
        _ends = selected;
      }
    });
  }

  Future<void> _pickContract() async {
    try {
      final result = await FilePicker.platform.pickFiles(
        type: FileType.custom,
        allowedExtensions: ['pdf', 'doc', 'docx'],
        withData: true,
      );
      if (result == null || !mounted) return;
      if (result.files.single.size > 20 * 1024 * 1024) {
        setState(
          () => _saveError = 'Der Vertrag darf maximal 20 MB groß sein.',
        );
        return;
      }
      setState(() {
        _contractFile = result.files.single;
        _saveError = null;
      });
    } catch (_) {
      if (mounted) {
        setState(() => _saveError = 'Datei konnte nicht geöffnet werden.');
      }
    }
  }

  bool _lostAccess(Object error) {
    if (error is! AirmiusApiException ||
        ![401, 403, 404].contains(error.statusCode)) {
      return false;
    }
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(error.userMessage)));
    Navigator.pop(context, false);
    return true;
  }

  Future<void> _downloadContract() async {
    if (_saving) return;
    setState(() {
      _saving = true;
      _saveError = null;
    });
    try {
      final result = await downloadSponsorContract(
        widget.client,
        _adminInt(widget.sponsor!['id']),
      );
      if (!mounted) return;
      final auth = AirmiusServicesScope.of(context).authState;
      if (widget.client.token != auth.session?.token) {
        Navigator.pop(context, false);
        return;
      }
      await FilePicker.platform.saveFile(
        fileName: result.name,
        bytes: result.bytes,
      );
    } catch (error) {
      if (mounted && !_lostAccess(error)) {
        setState(() => _saveError = t('sponsorAdmin.actionError'));
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _submit() async {
    if (_saving) return;
    if (!_formKey.currentState!.validate()) return;
    if (_scope == 'club' && _clubId == null) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(t('sponsorAdmin.clubRequired'))));
      return;
    }
    final payload = <String, dynamic>{
      'scope': _scope,
      'club_id': _scope == 'club' ? _clubId : null,
      'name': _name.text.trim(),
      'legal_name': _adminNull(_legalName.text),
      'country_code': _country.text.trim().toUpperCase(),
      'registration_number': _adminNull(_registration.text),
      'vat_id': _adminNull(_vat.text),
      'contact_name': _adminNull(_contact.text),
      'email': _adminNull(_email.text),
      'website': _adminNull(_website.text),
      'logo_light': _adminNull(_logoLight.text),
      'logo_dark': _adminNull(_logoDark.text),
      'amount': double.tryParse(_amount.text.replaceAll(',', '.')),
      'starts_at': _dateString(_starts),
      'ends_at': _dateString(_ends),
    };
    setState(() {
      _saving = true;
      _saveError = null;
    });
    try {
      final id = widget.sponsor == null
          ? null
          : _adminInt(widget.sponsor!['id']);
      if (_contractFile != null) {
        await saveSponsorWithContract(
          widget.client,
          payload,
          id,
          _contractFile!,
        );
      } else if (id == null) {
        await widget.client.createManagedSponsor(payload);
      } else {
        await widget.client.updateManagedSponsor(id, payload);
      }
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted && !_lostAccess(error)) {
        setState(
          () => _saveError = error is AirmiusApiException
              ? error.userMessage
              : 'Speichern fehlgeschlagen. Bitte erneut versuchen.',
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: !_saving,
      child: Scaffold(
        appBar: AppBar(
          title: Text(
            t(
              widget.sponsor == null
                  ? 'sponsorAdmin.createTitle'
                  : 'sponsorAdmin.editTitle',
            ),
          ),
        ),
        body: AirmiusForm(
          key: _formKey,
          child: SingleChildScrollView(
            padding: EdgeInsets.fromLTRB(
              20,
              12,
              20,
              24 + MediaQuery.viewInsetsOf(context).bottom,
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        t(
                          widget.sponsor == null
                              ? 'sponsorAdmin.createTitle'
                              : 'sponsorAdmin.editTitle',
                        ),
                        style: TextStyle(
                          color: airmiusTextColor(context),
                          fontSize: 22,
                          fontWeight: FontWeight.w900,
                        ),
                      ),
                    ),
                    IconButton(
                      tooltip: t('close'),
                      onPressed: _saving ? null : () => Navigator.pop(context),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _scope,
                  decoration: InputDecoration(
                    labelText: t('sponsorAdmin.scope'),
                  ),
                  items:
                      (widget.allowGlobalScopes
                              ? ['club', 'platform', 'outfit_subscription']
                              : ['club'])
                          .map(
                            (scope) => DropdownMenuItem(
                              value: scope,
                              child: Text(t('sponsors.scope.$scope')),
                            ),
                          )
                          .toList(),
                  onChanged: (value) =>
                      setState(() => _scope = value ?? 'club'),
                ),
                if (_scope == 'club') ...[
                  const SizedBox(height: 12),
                  OutlinedButton.icon(
                    key: const ValueKey('sponsor-club-picker'),
                    icon: const Icon(Icons.search),
                    label: Column(
                      children: [
                        Text(
                          _clubName.isEmpty
                              ? t('sponsorCockpit.clubSearch')
                              : _clubName,
                        ),
                        if (_clubId != null)
                          Text('#$_clubId', textDirection: TextDirection.ltr),
                      ],
                    ),
                    onPressed: _saving
                        ? null
                        : () async {
                            final choice = await Navigator.push<JsonMap>(
                              context,
                              MaterialPageRoute(
                                builder: (_) => _SponsorClubPicker(
                                  client: widget.client,
                                  selected: _clubId,
                                ),
                              ),
                            );
                            if (!mounted || choice == null) return;
                            setState(() {
                              _clubId = _adminInt(choice['id']);
                              _clubName = _adminText(choice['name']);
                            });
                          },
                  ),
                ],
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _name,
                  label: t('sponsorAdmin.name'),
                  required: true,
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _legalName,
                  label: 'Rechtlicher Unternehmensname',
                ),
                const SizedBox(height: 12),
                CountryField(
                  controller: _country,
                  label: 'Land',
                  required: true,
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _registration,
                  label: 'Registernummer',
                ),
                const SizedBox(height: 12),
                _SponsorField(controller: _vat, label: 'USt-IdNr.'),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _contact,
                  label: t('sponsorAdmin.contact'),
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _email,
                  label: t('sponsorAdmin.email'),
                  keyboardType: TextInputType.emailAddress,
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _website,
                  label: t('sponsorAdmin.website'),
                  keyboardType: TextInputType.url,
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _amount,
                  label: t('sponsorAdmin.amount'),
                  keyboardType: const TextInputType.numberWithOptions(
                    decimal: true,
                  ),
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _logoLight,
                  label: t('sponsorAdmin.logoLight'),
                  keyboardType: TextInputType.url,
                ),
                const SizedBox(height: 12),
                _SponsorField(
                  controller: _logoDark,
                  label: t('sponsorAdmin.logoDark'),
                  keyboardType: TextInputType.url,
                ),
                const SizedBox(height: 14),
                Row(
                  children: [
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () => _pickDate(true),
                        icon: const Icon(Icons.date_range_outlined),
                        label: Text(
                          _starts == null
                              ? t('sponsorAdmin.start')
                              : _dateString(_starts)!,
                        ),
                      ),
                    ),
                    const SizedBox(width: 10),
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: () => _pickDate(false),
                        icon: const Icon(Icons.event_busy_outlined),
                        label: Text(
                          _ends == null
                              ? t('sponsorAdmin.end')
                              : _dateString(_ends)!,
                        ),
                      ),
                    ),
                  ],
                ),
                const SizedBox(height: 18),
                OutlinedButton.icon(
                  onPressed: _saving ? null : _pickContract,
                  icon: const Icon(Icons.attach_file),
                  label: Text(
                    _contractFile?.name ?? 'Partnerschaftsvertrag hochladen',
                  ),
                ),
                const Text('PDF, DOC oder DOCX, maximal 20 MB.'),
                if (_contractFile != null)
                  TextButton(
                    onPressed: _saving
                        ? null
                        : () => setState(() => _contractFile = null),
                    child: const Text('Auswahl entfernen'),
                  ),
                if (widget.sponsor?['contract_file_name'] != null)
                  TextButton.icon(
                    onPressed: _saving ? null : _downloadContract,
                    icon: const Icon(Icons.download),
                    label: Text(
                      widget.sponsor!['contract_file_name'].toString(),
                    ),
                  ),
                if (_saveError != null)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    child: Text(
                      '$_saveError\nDeine Eingaben bleiben erhalten.',
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  ),
                if (_saving) const LinearProgressIndicator(),
                AirmiusButton(
                  label: t('save'),
                  icon: Icons.save_outlined,
                  onPressed: _saving ? null : _submit,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

class _SponsorField extends StatelessWidget {
  const _SponsorField({
    required this.controller,
    required this.label,
    this.required = false,
    this.keyboardType,
  });

  final TextEditingController controller;
  final String label;
  final bool required;
  final TextInputType? keyboardType;

  @override
  Widget build(BuildContext context) {
    return TextFormField(
      controller: controller,
      keyboardType: keyboardType,
      decoration: InputDecoration(labelText: label),
      validator: (value) {
        if (required && (value == null || value.trim().isEmpty)) {
          return AirmiusScope.of(context).t('required');
        }
        return null;
      },
    );
  }
}

JsonMap _adminMap(Object? value) =>
    value is Map<String, dynamic> ? value : <String, dynamic>{};

List<JsonMap> _adminList(Object? value) => value is List
    ? value
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList()
    : <JsonMap>[];

String _adminText(Object? value, {String fallback = ''}) {
  final text = value?.toString().trim() ?? '';
  return text.isEmpty ? fallback : text;
}

int _adminInt(Object? value) =>
    value is int ? value : int.tryParse('${value ?? ''}') ?? 0;

int? _adminNullableInt(Object? value) {
  final parsed = _adminInt(value);
  return parsed == 0 ? null : parsed;
}

bool _adminBool(Object? value) => value == true || value == 1 || value == '1';

String? _adminNull(String value) {
  final text = value.trim();
  return text.isEmpty ? null : text;
}

String? _dateString(DateTime? date) {
  if (date == null) return null;
  return '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
}
