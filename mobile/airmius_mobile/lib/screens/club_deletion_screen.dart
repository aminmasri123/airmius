import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:intl/intl.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import 'deletion_guide_screen.dart';

class ClubDeletionScreen extends StatefulWidget {
  const ClubDeletionScreen({
    super.key,
    required this.clubId,
    required this.clubName,
  });

  final int clubId;
  final String clubName;

  @override
  State<ClubDeletionScreen> createState() => _ClubDeletionScreenState();
}

class _ClubDeletionScreenState extends State<ClubDeletionScreen> {
  final _scroll = ScrollController();
  final _identity = TextEditingController();
  final _code = TextEditingController();
  final _confirmation = TextEditingController();
  Map<String, dynamic>? _status;
  String? _error;
  bool _busy = false;
  bool _loading = true;
  bool _fetching = false;
  bool _codeSent = false;
  bool _archiveConfirmed = false;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_loading && _status == null && _error == null) _load();
  }

  void _clearChallenge() {
    _identity.clear();
    _confirmation.clear();
    _code.clear();
    _codeSent = false;
  }

  Future<void> _refresh() async {
    if (_busy || _fetching) return;
    setState(() => _busy = true);
    try {
      await _load();
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _load() async {
    if (_fetching) return;
    _fetching = true;
    try {
      final result = await _client.clubDeletionStatus(widget.clubId);
      if (!mounted) return;
      setState(() {
        _status = Map<String, dynamic>.from(result['data'] as Map);
        if (_status?['requested_at'] != null ||
            _status?['scheduled_at'] != null ||
            _status?['can_request'] != true) {
          _clearChallenge();
        }
        _archiveConfirmed = false;
        _loading = false;
        _error = null;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = error is AirmiusApiException
            ? error.userMessage
            : AirmiusScope.of(context).t('clubHub.loadFailed');
      });
    } finally {
      _fetching = false;
    }
  }

  Future<void> _submit(bool cancel) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = cancel
          ? await _client.cancelClubDeletion(widget.clubId)
          : await _client.deleteClub(
              widget.clubId,
              confirmation: _confirmation.text.trim(),
              code: _code.text.trim(),
            );
      if (!mounted) return;
      FocusScope.of(context).unfocus();
      if (_scroll.hasClients) _scroll.jumpTo(0);
      setState(() {
        _status = Map<String, dynamic>.from(result['data'] as Map);
        _clearChallenge();
        _archiveConfirmed = false;
      });
      if (cancel) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(AirmiusScope.of(context).t('clubDeletion.cancelled')),
          ),
        );
      }
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error is AirmiusApiException
            ? error.userMessage
            : AirmiusScope.of(context).t('clubs.deleteFailed');
      });
    } finally {
      if (mounted) {
        setState(() {
          _busy = false;
        });
      }
    }
  }

  Future<void> _sendCode() async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await _client.requestClubDeletionCode(
        widget.clubId,
        _identity.text.trim(),
      );
      if (!mounted) return;
      _identity.clear();
      _code.clear();
      setState(() => _codeSent = true);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(AirmiusScope.of(context).t('clubDeletion.codeSent')),
        ),
      );
    } catch (error) {
      if (!mounted) return;
      setState(
        () => _error = error is AirmiusApiException
            ? error.userMessage
            : AirmiusScope.of(context).t('clubs.deleteFailed'),
      );
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _downloadFinancialExport() async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final services = AirmiusServicesScope.of(context);
      final base = Uri.parse(services.environment.apiBaseUrl);
      final prefix = base.path.endsWith('/') ? base.path : '${base.path}/';
      final path = 'api/v1/clubs/${widget.clubId}/deletion-financial-export';
      final uri = base.replace(
        path: '$prefix$path',
        query: null,
        fragment: null,
      );
      final response = await http.get(
        uri,
        headers: {
          'Accept': 'application/zip',
          'Authorization': 'Bearer ${services.authState.session!.token}',
        },
      );
      if (response.statusCode < 200 || response.statusCode >= 300) {
        throw AirmiusApiException(
          statusCode: response.statusCode,
          body: response.body,
          path: '/$path',
        );
      }
      final saved = await FilePicker.platform.saveFile(
        fileName: 'airmius-verein-${widget.clubId}-finanzdaten.zip',
        type: FileType.custom,
        allowedExtensions: const ['zip'],
        bytes: Uint8List.fromList(response.bodyBytes),
      );
      if (!mounted) return;
      setState(() => _archiveConfirmed = false);
      await _load();
      if (saved == null) return;
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            response.headers['x-airmius-export-complete'] == 'false'
                ? AirmiusScope.of(context).t('clubDeletion.exportIncomplete')
                : AirmiusScope.of(context).t('clubDeletion.exportSaved'),
          ),
        ),
      );
    } catch (error) {
      if (mounted) {
        setState(
          () => _error = error is AirmiusApiException
              ? error.userMessage
              : AirmiusScope.of(context).t('clubs.deleteFailed'),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _confirmArchive() async {
    if (_busy || !_archiveConfirmed) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final result = await _client.confirmClubDeletionArchive(widget.clubId);
      if (mounted) {
        setState(
          () => _status = Map<String, dynamic>.from(result['data'] as Map),
        );
      }
    } catch (error) {
      if (mounted) {
        setState(
          () => _error = error is AirmiusApiException
              ? error.userMessage
              : AirmiusScope.of(context).t('clubs.deleteFailed'),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  void dispose() {
    _scroll.dispose();
    _identity.dispose();
    _code.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final scope = AirmiusScope.of(context);
    final t = scope.t;
    final scheme = Theme.of(context).colorScheme;
    final scheduled = DateTime.tryParse('${_status?['scheduled_at'] ?? ''}');
    final phrase = '${_status?['confirmation'] ?? ''}';
    final blocker = _status?['blocker'] as String?;
    final pending = _status?['requested_at'] != null || scheduled != null;
    final daysRemaining = _status?['days_remaining'] as int?;
    final preflightChecks =
        (_status?['preflight_checks'] as List?)
            ?.whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList() ??
        const <Map<String, dynamic>>[];
    final review = switch (_status?['review_status']) {
      'not_required' => t('clubDeletion.reviewNotRequired'),
      'export_required' => t('clubDeletion.reviewExportRequired'),
      'archive_required' => t('clubDeletion.reviewArchiveRequired'),
      'passed' => t('clubDeletion.reviewPassed'),
      _ => null,
    };
    return PopScope(
      canPop: !_busy,
      child: Scaffold(
        appBar: AppBar(title: Text(t('clubDeletion.settingsTitle'))),
        body: _loading
            ? const Center(child: CircularProgressIndicator())
            : Align(
                alignment: Alignment.topCenter,
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 640),
                  child: ListView(
                    controller: _scroll,
                    padding: const EdgeInsets.all(24),
                    children: [
                      Text(
                        widget.clubName,
                        style: Theme.of(context).textTheme.headlineSmall,
                      ),
                      const SizedBox(height: 20),
                      if (_status != null) ...[
                        Text(
                          t(
                            pending
                                ? 'clubDeletion.pending'
                                : 'clubDeletion.reviewStatus',
                          ),
                          style: Theme.of(context).textTheme.titleLarge,
                        ),
                        if (review != null) Text(review),
                        if (scheduled != null)
                          Text(
                            '${t('clubDeletion.date')}: ${DateFormat.yMMMd(scope.language.locale.toLanguageTag()).add_Hm().format(scheduled.toLocal())}',
                          )
                        else if (pending)
                          Text(t('clubDeletion.datePending')),
                        if (pending && daysRemaining != null) ...[
                          const SizedBox(height: 6),
                          Align(
                            alignment: Alignment.centerLeft,
                            child: Chip(
                              backgroundColor: scheme.errorContainer,
                              label: Text(
                                scope.language.locale.languageCode == 'de'
                                    ? (daysRemaining == 1
                                          ? 'Noch 1 Tag bis zur Löschung'
                                          : 'Noch $daysRemaining Tage bis zur Löschung')
                                    : (daysRemaining == 1
                                          ? '1 day until deletion'
                                          : '$daysRemaining days until deletion'),
                                style: TextStyle(
                                  color: scheme.onErrorContainer,
                                  fontWeight: FontWeight.w600,
                                ),
                              ),
                            ),
                          ),
                        ],
                        if (blocker != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 8),
                            child: Text(
                              blocker,
                              style: TextStyle(
                                color: scheme.error,
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                          ),
                        if (preflightChecks.isNotEmpty) ...[
                          const SizedBox(height: 12),
                          for (final check in preflightChecks)
                            Card(
                              margin: const EdgeInsets.only(bottom: 8),
                              child: ListTile(
                                dense: true,
                                leading: Icon(
                                  check['status'] == 'blocked'
                                      ? Icons.error_outline
                                      : Icons.check_circle_outline,
                                  color: check['status'] == 'blocked'
                                      ? scheme.error
                                      : Colors.green.shade700,
                                ),
                                title: Text(
                                  (check['label'] ?? '').toString(),
                                  style: Theme.of(context).textTheme.titleSmall,
                                ),
                                subtitle: Text(
                                  (check['detail'] ?? '').toString(),
                                ),
                              ),
                            ),
                        ],
                        if (pending)
                          OutlinedButton.icon(
                            onPressed: _busy ? null : () => _submit(true),
                            icon: const Icon(Icons.undo),
                            label: Text(t('clubDeletion.cancel')),
                          ),
                        TextButton.icon(
                          onPressed: _busy ? null : _refresh,
                          icon: const Icon(Icons.refresh),
                          label: Text(t('common.refresh')),
                        ),
                        const SizedBox(height: 16),
                      ],
                      Text(t('clubDeletion.warning')),
                      const SizedBox(height: 16),
                      Text(t('clubDeletion.data')),
                      const SizedBox(height: 16),
                      Text(t('clubDeletion.notice')),
                      TextButton.icon(
                        onPressed: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => const DeletionGuideScreen(
                              kind: DeletionGuideKind.club,
                            ),
                          ),
                        ),
                        icon: const Icon(Icons.info_outline),
                        label: Text(t('clubDeletion.guide')),
                      ),
                      const SizedBox(height: 24),
                      if (_status?['has_financial_records'] == true) ...[
                        Text(t('clubDeletion.archiveNotice')),
                        const SizedBox(height: 12),
                        OutlinedButton.icon(
                          onPressed: _busy ? null : _downloadFinancialExport,
                          icon: const Icon(Icons.download_outlined),
                          label: Text(t('clubDeletion.downloadFinance')),
                        ),
                        if (_status?['financial_exported_at'] != null)
                          Text(t('clubDeletion.exportReady')),
                        if (_status?['financial_exported_at'] != null &&
                            _status?['archive_confirmed_at'] == null) ...[
                          CheckboxListTile(
                            contentPadding: EdgeInsets.zero,
                            value: _archiveConfirmed,
                            onChanged: _busy
                                ? null
                                : (value) => setState(
                                    () => _archiveConfirmed = value ?? false,
                                  ),
                            title: Text(t('clubDeletion.archiveConfirm')),
                          ),
                          OutlinedButton.icon(
                            onPressed: _busy || !_archiveConfirmed
                                ? null
                                : _confirmArchive,
                            icon: const Icon(Icons.verified_outlined),
                            label: Text(t('clubDeletion.confirmArchive')),
                          ),
                        ],
                        if (_status?['archive_confirmed_at'] != null)
                          Text(t('clubDeletion.archiveConfirmed')),
                        const SizedBox(height: 16),
                      ],
                      if (_error != null) ...[
                        Text(_error!, style: TextStyle(color: scheme.error)),
                        const SizedBox(height: 12),
                        if (_status == null)
                          TextButton.icon(
                            onPressed: _busy ? null : _refresh,
                            icon: const Icon(Icons.refresh),
                            label: Text(t('common.refresh')),
                          ),
                      ],
                      if (!pending && _status?['can_request'] == true) ...[
                        TextField(
                          controller: _identity,
                          enabled: !_busy,
                          obscureText: _status?['requires_password'] == true,
                          keyboardType: _status?['requires_password'] == true
                              ? TextInputType.text
                              : TextInputType.emailAddress,
                          decoration: InputDecoration(
                            labelText: t(
                              _status?['requires_password'] == true
                                  ? 'clubDeletion.password'
                                  : 'clubDeletion.email',
                            ),
                            border: const OutlineInputBorder(),
                          ),
                          onChanged: (_) => setState(() {}),
                        ),
                        const SizedBox(height: 12),
                        OutlinedButton.icon(
                          onPressed: _busy || _identity.text.trim().isEmpty
                              ? null
                              : _sendCode,
                          icon: const Icon(Icons.mail_outline),
                          label: Text(t('clubDeletion.sendCode')),
                        ),
                        if (_codeSent) ...[
                          const SizedBox(height: 16),
                          TextField(
                            controller: _code,
                            enabled: !_busy,
                            keyboardType: TextInputType.number,
                            autofillHints: const [AutofillHints.oneTimeCode],
                            maxLength: 6,
                            decoration: InputDecoration(
                              labelText: t('clubDeletion.code'),
                              border: const OutlineInputBorder(),
                            ),
                            onChanged: (_) => setState(() {}),
                          ),
                          const SizedBox(height: 16),
                          Text(t('clubDeletion.phrase')),
                          const SizedBox(height: 8),
                          Text(
                            phrase,
                            style: const TextStyle(fontWeight: FontWeight.bold),
                          ),
                          const SizedBox(height: 16),
                          TextField(
                            controller: _confirmation,
                            enabled: !_busy,
                            autocorrect: false,
                            enableSuggestions: false,
                            decoration: InputDecoration(
                              labelText: t('clubDeletion.confirm'),
                              border: const OutlineInputBorder(),
                            ),
                            onChanged: (_) => setState(() {}),
                          ),
                          const SizedBox(height: 24),
                          FilledButton.icon(
                            style: FilledButton.styleFrom(
                              backgroundColor: scheme.error,
                              foregroundColor: scheme.onError,
                            ),
                            onPressed:
                                _busy ||
                                    _confirmation.text.trim() != phrase ||
                                    !RegExp(
                                      r'^\d{6}$',
                                    ).hasMatch(_code.text.trim())
                                ? null
                                : () => _submit(false),
                            icon: const Icon(Icons.delete_outline),
                            label: Text(
                              t('clubDeletion.request'),
                              textAlign: TextAlign.center,
                            ),
                          ),
                        ],
                      ],
                      if (_busy)
                        const Padding(
                          padding: EdgeInsets.all(16),
                          child: Center(child: CircularProgressIndicator()),
                        ),
                    ],
                  ),
                ),
              ),
      ),
    );
  }
}
