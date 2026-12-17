import 'package:flutter/material.dart';
import '../widgets/airmius_form.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

class AdminTrainerApplicationsScreen extends StatefulWidget {
  const AdminTrainerApplicationsScreen({
    super.key,
    this.sponsor = false,
    this.applicationId,
  });

  final bool sponsor;
  final int? applicationId;

  @override
  State<AdminTrainerApplicationsScreen> createState() => _ApplicationsState();
}

class _ApplicationsState extends State<AdminTrainerApplicationsScreen> {
  Future<AirmiusJson>? _future;
  int _page = 1;
  String? _status;
  bool _busy = false;
  final _search = TextEditingController();
  String _query = '';

  ({
    String reviewed,
    String nameOrEmail,
    String reset,
    String total,
    String revokeRole,
    String revoked,
    String approveReopen,
  })
  get _labels => switch (AirmiusScope.of(context).language) {
    AirmiusLanguage.de => (
      reviewed: 'Bearbeitet',
      nameOrEmail: 'Name oder E-Mail',
      reset: 'Filter zurücksetzen',
      total: 'Gesamt',
      revokeRole: 'Trainerrolle entziehen',
      revoked: 'Trainerrolle wurde entzogen.',
      approveReopen: 'Nachträglich freigeben',
    ),
    AirmiusLanguage.en => (
      reviewed: 'Reviewed',
      nameOrEmail: 'Name or email',
      reset: 'Reset filters',
      total: 'Total',
      revokeRole: 'Revoke trainer role',
      revoked: 'Trainer role revoked.',
      approveReopen: 'Approve anyway',
    ),
    AirmiusLanguage.fr => (
      reviewed: 'Traités',
      nameOrEmail: 'Nom ou e-mail',
      reset: 'Réinitialiser les filtres',
      total: 'Total',
      revokeRole: 'Retirer le rôle d’entraîneur',
      revoked: 'Rôle d’entraîneur retiré.',
      approveReopen: 'Approuver finalement',
    ),
    AirmiusLanguage.ar => (
      reviewed: 'تمت المراجعة',
      nameOrEmail: 'الاسم أو البريد الإلكتروني',
      reset: 'إعادة ضبط الفلاتر',
      total: 'الإجمالي',
      revokeRole: 'سحب دور المدرب',
      revoked: 'تم سحب دور المدرب.',
      approveReopen: 'الموافقة لاحقاً',
    ),
  };

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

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

  Future<AirmiusJson> _load() {
    final load = widget.sponsor
        ? _client.adminSponsorApplications
        : _client.adminTrainerApplications;
    return load(
      page: _page,
      status: _status,
      query: _query,
      applicationId: widget.applicationId,
    );
  }

  void _applyFilters({bool clear = false}) {
    if (_busy) return;
    FocusScope.of(context).unfocus();
    if (clear) {
      _status = null;
      _search.clear();
    }
    _query = _search.text.trim();
    _page = 1;
    _reload();
  }

  void _reload() {
    setState(() {
      _future = _load();
    });
  }

  Future<void> _review(
    Map<String, dynamic> item,
    bool approve, {
    bool revoke = false,
  }) async {
    if (_busy) return;
    var text = '';
    final form = GlobalKey<FormState>();
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(
          revoke
              ? _labels.revokeRole
              : t(approve ? 'platformAdmin.approve' : 'platformAdmin.reject'),
        ),
        content: AirmiusForm(
          key: form,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('${(item['user'] as Map?)?['name'] ?? ''}'),
                const SizedBox(height: 16),
                TextFormField(
                  onChanged: (value) => text = value.trim(),
                  minLines: 2,
                  maxLines: 5,
                  maxLength: 2000,
                  decoration: InputDecoration(
                    labelText: t(
                      approve
                          ? 'platformAdmin.noteOptional'
                          : 'platformAdmin.reason',
                    ),
                  ),
                  validator: (value) =>
                      !approve && (value?.trim().isEmpty ?? true)
                      ? t('platformAdmin.reason')
                      : null,
                ),
              ],
            ),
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
    );
    if (confirmed != true || !mounted) return;
    setState(() => _busy = true);
    try {
      late final AirmiusJson response;
      if (widget.sponsor) {
        response = await _client.adminReviewSponsor(
          (item['id'] as num).toInt(),
          approve: approve,
          notes: text,
        );
      } else if (revoke) {
        response = await _client.adminRevokeTrainer(
          (item['id'] as num).toInt(),
          notes: text,
        );
      } else {
        response = await _client.adminReviewTrainer(
          (item['id'] as num).toInt(),
          approve: approve,
          notes: text,
        );
      }
      if (!mounted) return;
      final payload = response['data'] as Map?;
      // A decision may remove the final row from the filtered page.
      _reload();
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            '${payload?['message'] ?? (revoke ? _labels.revoked : t(approve ? 'adminNative.approved' : 'adminNative.rejected'))}',
          ),
        ),
      );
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
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(
        t(
          widget.sponsor
              ? 'adminNative.sponsorApplications'
              : 'adminNative.trainerApplications',
        ),
      ),
      actions: [
        IconButton(
          tooltip: t('common.refresh'),
          onPressed: _busy ? null : _reload,
          icon: const Icon(Icons.refresh),
        ),
      ],
    ),
    body: Column(
      children: [
        if (widget.applicationId == null)
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 0),
            child: Column(
              children: [
                TextField(
                  key: const ValueKey('application-search'),
                  controller: _search,
                  enabled: !_busy,
                  textInputAction: TextInputAction.search,
                  onSubmitted: (_) => _applyFilters(),
                  decoration: InputDecoration(
                    labelText: _labels.nameOrEmail,
                    suffixIcon: IconButton(
                      tooltip: t('adminNative.search'),
                      onPressed: _busy ? null : () => _applyFilters(),
                      icon: const Icon(Icons.search),
                    ),
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(
                      child: DropdownButtonFormField<String>(
                        key: ValueKey('application-status-${_status ?? "all"}'),
                        initialValue: _status ?? 'all',
                        isExpanded: true,
                        itemHeight: null,
                        decoration: InputDecoration(
                          labelText: t('adminNative.status'),
                        ),
                        items: [
                          for (final status in [
                            'all',
                            'pending',
                            'reviewed',
                            'approved',
                            'rejected',
                            if (widget.sponsor) 'withdrawn',
                          ])
                            DropdownMenuItem(
                              value: status,
                              child: Text(
                                status == 'reviewed'
                                    ? _labels.reviewed
                                    : t('adminNative.$status'),
                              ),
                            ),
                        ],
                        onChanged: _busy
                            ? null
                            : (value) {
                                _status = value == 'all' ? null : value;
                                _applyFilters();
                              },
                      ),
                    ),
                    if (_query.isNotEmpty || _status != null)
                      IconButton(
                        key: const ValueKey('application-reset'),
                        tooltip: _labels.reset,
                        onPressed: _busy
                            ? null
                            : () => _applyFilters(clear: true),
                        icon: const Icon(Icons.filter_alt_off_outlined),
                      ),
                  ],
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
              final data = snapshot.data ?? {};
              final items = (data['data'] as List? ?? []).whereType<Map>();
              final current = (data['current_page'] as num?)?.toInt() ?? _page;
              final last = (data['last_page'] as num?)?.toInt() ?? 1;
              return ListView(
                key: ValueKey((_query, _status, current)),
                padding: const EdgeInsets.all(16),
                children: [
                  if (data['total'] != null)
                    Semantics(
                      liveRegion: true,
                      child: Text("${_labels.total} · ${data['total']}"),
                    ),
                  if (last > 1)
                    Wrap(
                      alignment: WrapAlignment.center,
                      crossAxisAlignment: WrapCrossAlignment.center,
                      children: [
                        IconButton(
                          tooltip: t('adminNative.previous'),
                          onPressed: current <= 1 || _busy
                              ? null
                              : () {
                                  _page = current - 1;
                                  _reload();
                                },
                          icon: const Icon(Icons.chevron_left),
                        ),
                        Text(
                          '$current / $last',
                          textDirection: TextDirection.ltr,
                        ),
                        IconButton(
                          tooltip: t('adminNative.next'),
                          onPressed: current >= last || _busy
                              ? null
                              : () {
                                  _page = current + 1;
                                  _reload();
                                },
                          icon: const Icon(Icons.chevron_right),
                        ),
                      ],
                    ),
                  if (items.isEmpty)
                    Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(t('adminNative.empty')),
                    ),
                  for (final raw in items) ...[
                    Builder(
                      builder: (context) {
                        final item = Map<String, dynamic>.from(raw);
                        final user = item['user'] as Map? ?? {};
                        final rawDetails = item['application_data'];
                        final details = rawDetails is Map
                            ? rawDetails
                            : const {};
                        return ExpansionTile(
                          key: ValueKey(item['id']),
                          initiallyExpanded: widget.applicationId != null,
                          tilePadding: EdgeInsets.zero,
                          title: Text('${user['name'] ?? ''}'),
                          subtitle: Text(
                            '${user['email'] ?? ''}\n${t('adminNative.${item['status']}')}',
                          ),
                          children: [
                            if ('${item['message'] ?? ''}'.isNotEmpty)
                              ListTile(title: Text('${item['message']}')),
                            for (final key
                                in (widget.sponsor
                                    ? [
                                        'company_name',
                                        'legal_name',
                                        'website',
                                        'country_code',
                                        'contact_name',
                                        'contact_email',
                                        'phone',
                                        'interests',
                                        'goals',
                                      ]
                                    : [
                                        'specialties',
                                        'sports',
                                        'experience',
                                        'certification',
                                      ]))
                              if ('${details[key] ?? ''}'.isNotEmpty)
                                ListTile(
                                  title: Text(t('adminNative.$key')),
                                  subtitle: Text(
                                    details[key] is List
                                        ? (details[key] as List).join(', ')
                                        : '${details[key]}',
                                  ),
                                ),
                            if ('${item['review_notes'] ?? ''}'.isNotEmpty)
                              ListTile(
                                title: Text(t('platformAdmin.reason')),
                                subtitle: Text('${item['review_notes']}'),
                              ),
                            if (!widget.sponsor && item['status'] == 'approved')
                              Padding(
                                padding: const EdgeInsets.symmetric(
                                  vertical: 12,
                                ),
                                child: OutlinedButton.icon(
                                  onPressed: _busy
                                      ? null
                                      : () => _review(item, false, revoke: true),
                                  icon: const Icon(Icons.person_remove_outlined),
                                  label: Text(_labels.revokeRole),
                                ),
                              ),
                            if (!widget.sponsor && item['status'] == 'rejected')
                              Padding(
                                padding: const EdgeInsets.symmetric(
                                  vertical: 12,
                                ),
                                child: FilledButton.icon(
                                  onPressed: _busy
                                      ? null
                                      : () => _review(item, true),
                                  icon: const Icon(Icons.check),
                                  label: Text(_labels.approveReopen),
                                ),
                              ),
                            if (item['status'] == 'pending')
                              Padding(
                                padding: const EdgeInsets.symmetric(
                                  vertical: 12,
                                ),
                                child: Wrap(
                                  spacing: 8,
                                  runSpacing: 8,
                                  children: [
                                    FilledButton.icon(
                                      onPressed: _busy
                                          ? null
                                          : () => _review(item, true),
                                      icon: const Icon(Icons.check),
                                      label: Text(t('platformAdmin.approve')),
                                    ),
                                    OutlinedButton.icon(
                                      onPressed: _busy
                                          ? null
                                          : () => _review(item, false),
                                      icon: const Icon(Icons.close),
                                      label: Text(t('platformAdmin.reject')),
                                    ),
                                  ],
                                ),
                              ),
                          ],
                        );
                      },
                    ),
                    const Divider(),
                  ],
                ],
              );
            },
          ),
        ),
      ],
    ),
  );
}
