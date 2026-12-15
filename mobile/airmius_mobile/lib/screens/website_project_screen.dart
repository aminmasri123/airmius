import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:file_picker/file_picker.dart';
import 'package:intl/intl.dart';
import 'package:url_launcher/url_launcher.dart';
import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/website_project_copy.dart';
import '../core/website_project_upload.dart';
import '../widgets/airmius_widgets.dart';

class WebsiteProjectScreen extends StatelessWidget {
  const WebsiteProjectScreen({
    super.key,
    required this.projectId,
    this.admin = false,
  });
  final int projectId;
  final bool admin;

  @override
  Widget build(BuildContext context) {
    final services = AirmiusServicesScope.of(context);
    final auth = services.authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (_, _) => KeyedSubtree(
        key: ObjectKey(auth.session?.token),
        child: _WebsiteProjectSession(
          key: ValueKey((auth.user?.id, projectId, admin)),
          projectId: projectId,
          admin: admin,
          client: services.clientForSession(auth.session),
        ),
      ),
    );
  }
}

class _WebsiteProjectSession extends StatefulWidget {
  const _WebsiteProjectSession({
    super.key,
    required this.projectId,
    required this.admin,
    required this.client,
  });
  final int projectId;
  final bool admin;
  final AirmiusApiClient client;

  @override
  State<_WebsiteProjectSession> createState() => _WebsiteProjectScreenState();
}

class _WebsiteProjectScreenState extends State<_WebsiteProjectSession> {
  final _message = TextEditingController();
  Map<String, dynamic>? _project;
  final _entries = <Map<String, dynamic>>[];
  int _page = 1;
  bool _more = false, _busy = false;
  String? _error, _requestKey, _retryBody;
  String? _reviewNotice;
  final _files = <PlatformFile>[];
  bool _draftSelection = false, _fileError = false;
  ModalRoute<dynamic>? _modal;
  AirmiusApiClient get _client => widget.client;
  bool get _draft => _project?['status'] == 'draft';
  bool get _canManageFiles =>
      _draft &&
      _project?['withdrawn_at'] == null &&
      _project?['can_edit'] == true &&
      _project?['can_manage_draft_files'] == true;
  String w(String key) => websiteText(context, key);
  String t(String key) => AirmiusScope.of(context).t(key);
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_project == null && !_busy && _error == null) _load();
  }

  @override
  void dispose() {
    // The editor and confirmation routes live outside this session's subtree.
    final modal = _modal;
    if (modal != null) {
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (modal.isActive) modal.navigator?.removeRoute(modal);
      });
    }
    _message.dispose();
    super.dispose();
  }

  void _discardSelection() {
    _files.clear();
    _draftSelection = false;
    _requestKey = null;
    _retryBody = null;
    _message.clear();
  }

  void _failure(
    Object error, {
    bool loading = false,
    String? fallback,
    bool fileAction = false,
  }) {
    if (!mounted) return;
    final denied =
        error is AirmiusApiException &&
        const [401, 403, 404].contains(error.statusCode);
    setState(() {
      if (denied) _discardSelection();
      if (denied || loading) {
        _project = null;
        _entries.clear();
        _more = false;
      }
      _fileError = fileAction && _canManageFiles;
      _error = error is AirmiusApiException && error.statusCode != 0
          ? error.userMessage
          : fallback ?? w('saveError');
    });
  }

  Future<void> _load({bool more = false}) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      var page = more ? _page + 1 : 1;
      final response = await _client.websiteProject(
        widget.projectId,
        page: page,
      );
      if (!mounted) return;
      final messages = Map<String, dynamic>.from(response['messages'] as Map);
      final project = Map<String, dynamic>.from(response['data'] as Map);
      if (project['id'] != widget.projectId) throw StateError('Wrong project');
      if (more &&
          (_project?['status'] != project['status'] ||
              _project?['draft_files_revision'] !=
                  project['draft_files_revision'])) {
        _reviewNotice = 'draftChanged';
        await _load();
        return;
      }
      final pendingKey = _draftSelection ? _requestKey : null;
      final entries = (messages['data'] as List)
          .map((e) => Map<String, dynamic>.from(e as Map))
          .toList();
      bool recovered() =>
          pendingKey != null &&
          entries.any(
            (entry) =>
                entry['kind'] == 'draft_files' &&
                entry['request_key'] == pendingKey,
          );
      final lastPage = messages['last_page'] as num;
      // Another editor may have moved the uncertain upload to an older page.
      while (!more &&
          pendingKey != null &&
          !recovered() &&
          project['can_manage_draft_files'] == true &&
          page < lastPage) {
        final next = await _client.websiteProject(
          widget.projectId,
          page: ++page,
        );
        if (!mounted) return;
        if (next['data']['id'] != widget.projectId ||
            next['data']['can_manage_draft_files'] != true ||
            next['data']['draft_files_revision'] !=
                project['draft_files_revision']) {
          throw StateError('Draft changed during reconciliation');
        }
        entries.addAll(
          (next['messages']['data'] as List).map(
            (e) => Map<String, dynamic>.from(e as Map),
          ),
        );
      }
      setState(() {
        _project = project;
        if (!_draft) _reviewNotice = null;
        if (_canManageFiles && recovered()) {
          _discardSelection();
          _reviewNotice = 'recoveredFiles';
        }
        // Never reinterpret unsaved private files as a public reply on refresh.
        if (_draftSelection
            ? !_canManageFiles
            : _draft || project['can_comment'] != true) {
          _discardSelection();
        }
        if (!more) _entries.clear();
        _entries.addAll(entries);
        _page = page;
        _more = page < lastPage;
      });
    } catch (e) {
      if (mounted) {
        _failure(e, loading: true, fallback: t('common.errorDetails'));
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _download(Map file) async {
    if (_busy) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final bytes = await downloadWebsiteProjectFile(
        _client,
        widget.projectId,
        file['id'] as int,
        file['download_url'] as String,
      );
      if (!mounted) return;
      final name = (file['name'] as String).split(RegExp(r'[/\\]')).last;
      await FilePicker.platform.saveFile(fileName: name, bytes: bytes);
    } catch (e) {
      if (mounted) _failure(e, fallback: w('downloadError'), fileAction: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _send() async {
    final draft = _draft;
    if (draft ? !_canManageFiles : _project?['can_comment'] != true) return;
    final body = draft ? '' : _message.text.trim();
    if (_busy || (body.isEmpty && _files.isEmpty)) return;
    if (_files.isNotEmpty && _draftSelection != draft) return;
    if (_retryBody != body) {
      _retryBody = body;
      _requestKey =
          '${widget.projectId}-${DateTime.now().microsecondsSinceEpoch}';
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      if (_files.isEmpty) {
        await _client.sendWebsiteProjectMessage(widget.projectId, {
          'body': body,
          'request_key': _requestKey,
        });
      } else {
        await sendWebsiteProjectFiles(
          _client,
          widget.projectId,
          body,
          _requestKey!,
          _files,
          draftFiles: draft,
        );
      }
      if (!mounted) return;
      _discardSelection();
      await _load();
    } catch (e) {
      if (mounted && draft && e is AirmiusApiException && e.statusCode == 409) {
        _reviewNotice = 'draftChanged';
        await _load();
      } else {
        _failure(e, fileAction: true);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _status(String value) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await _client.adminUpdateWebsiteRequest(widget.projectId, {
        'status': value,
      });
      if (mounted) await _load();
    } catch (e) {
      _failure(e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  // A lost response can leave the entire selection on the server. Keep its
  // original key until a successful read proves it is still local.
  Future<bool> _beforeSelectionChange() async {
    if (_busy) return false;
    if (!_draftSelection || _requestKey == null) return true;
    await _load();
    return mounted && _canManageFiles && _requestKey != null;
  }

  Future<void> _unselect(PlatformFile file) async {
    if (!await _beforeSelectionChange() || !mounted) return;
    setState(() {
      _files.remove(file);
      _requestKey = null;
      _retryBody = null;
      _error = null;
    });
  }

  Future<void> _pickFiles() async {
    if (!await _beforeSelectionChange() || !mounted) return;
    setState(() {
      _busy = true;
      _fileError = _canManageFiles;
      _error = null;
    });
    try {
      final result = await FilePicker.platform.pickFiles(
        allowMultiple: true,
        type: FileType.custom,
        allowedExtensions: [
          'pdf',
          'jpg',
          'jpeg',
          'png',
          'webp',
          'docx',
          'pptx',
          'xlsx',
          'zip',
        ],
      );
      if (!mounted || result == null) return;
      if (result.files.length + _files.length > 5 ||
          result.files.any((file) => file.size > 10 * 1024 * 1024)) {
        setState(() => _error = w('fileLimits'));
        return;
      }
      setState(() {
        _files.addAll(result.files);
        _draftSelection = _draft;
        _requestKey = null;
        _retryBody = null;
        _error = null;
      });
    } catch (_) {
      if (mounted) setState(() => _error = w('saveError'));
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _change(
    Future<dynamic> Function() action, {
    bool fileAction = false,
    bool submitting = false,
  }) async {
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await action();
      if (mounted) await _load();
    } catch (e) {
      if (mounted && submitting && _draftConflict(e)) {
        _reviewNotice = 'draftChanged';
        await _load();
      } else {
        _failure(e, fileAction: fileAction);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  bool _draftConflict(Object error) {
    if (error is! AirmiusApiException || error.statusCode != 409) return false;
    try {
      final data = jsonDecode(error.body);
      return data is Map && data['code'] == 'draft_files_changed';
    } on FormatException {
      return false;
    }
  }

  Future<bool> _confirm(String action, String explanation) async {
    final cancel = w('cancel');
    final answer = await showDialog<bool>(
      context: context,
      builder: (dialog) {
        _modal = ModalRoute.of(dialog);
        return AlertDialog(
          scrollable: true,
          title: Text(action),
          content: Text(explanation),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: Text(cancel),
            ),
            FilledButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: Text(action),
            ),
          ],
        );
      },
    );
    _modal = null;
    return mounted && answer == true;
  }

  Future<void> _submit() async {
    if (_busy ||
        !_draft ||
        _files.isNotEmpty ||
        _project?['can_edit'] != true) {
      return;
    }
    final revision = _project?['draft_files_revision'];
    final details = [
      if (_reviewNotice != null) w(_reviewNotice!),
      w('submitConfirm'),
      for (final entry in _entries)
        if (entry['kind'] == 'draft_files')
          for (final file in entry['attachments'] as List? ?? [])
            '• ${file['name']}',
      if (_more) w('moreFiles'),
    ].join('\n');
    if (await _confirm(w('submit'), details) && mounted) {
      await _change(
        () => _client.updateWebsiteProject(widget.projectId, {
          'status': 'new',
          if (revision is String) 'draft_files_revision': revision,
        }),
        submitting: true,
      );
    }
  }

  Future<void> _removeAttachment(Map file) async {
    if (_busy || !_canManageFiles) return;
    if (await _confirm(
          w('removeFile'),
          "${w('removeConfirm')}\n\n${file['name']}",
        ) &&
        mounted) {
      await _change(() async {
        final response = await _client.removeWebsiteDraftAttachment(
          widget.projectId,
          file['id'] as int,
        );
        if (response['ok'] != true) throw StateError('Removal not confirmed');
      }, fileAction: true);
    }
  }

  Future<void> _withdraw() async {
    if (await _confirm(w('withdraw'), w('withdrawConfirm')) && mounted) {
      await _change(() => _client.withdrawWebsiteProject(widget.projectId));
    }
  }

  Future<void> _edit() async {
    final project = _project!;
    final value = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      builder: (sheet) {
        _modal = ModalRoute.of(sheet);
        return Padding(
          padding: EdgeInsets.only(
            bottom: MediaQuery.viewInsetsOf(sheet).bottom,
          ),
          child: _WebsiteProjectEditor(project: project),
        );
      },
    );
    _modal = null;
    if (value != null && mounted) {
      await _change(
        () => _client.updateWebsiteProject(widget.projectId, value),
      );
    }
  }

  String _statusLabel(dynamic status) =>
      status == 'draft' ? w('draft') : t('commerceAdv.websiteStatus.$status');

  String _date(dynamic value) {
    final date = DateTime.tryParse('$value');
    return date == null
        ? ''
        : DateFormat.yMd(
            AirmiusScope.of(context).language.locale.languageCode,
          ).add_Hm().format(date.toLocal());
  }

  @override
  Widget build(BuildContext context) {
    final project = _project;
    return Scaffold(
      appBar: AppBar(
        title: Text('${w('project')} #${widget.projectId}'),
        actions: [
          IconButton(
            tooltip: t('common.refresh'),
            onPressed: _busy ? null : () => _load(),
            icon: const Icon(Icons.refresh),
          ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            if (_busy) const LinearProgressIndicator(),
            if (_error != null && !_fileError)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: 16),
                child: Text(
                  _error!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            if (project == null && _error != null && !_busy)
              OutlinedButton(
                onPressed: () => _load(),
                child: Text(t('common.retry')),
              ),
            if (project != null) ...[
              const SizedBox(height: 16),
              AirmiusPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text(
                      '${project['project_title'] ?? project['domain'] ?? w('project')}',
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                    const SizedBox(height: 16),
                    Text(
                      project['withdrawn_at'] != null
                          ? w('withdrawn')
                          : _statusLabel(project['status']),
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                    const SizedBox(height: 12),
                    Text(w('steps')),
                    const SizedBox(height: 12),
                    Text('${w('created')}: ${_date(project['created_at'])}'),
                    const SizedBox(height: 16),
                    Text(w('noCharge')),
                  ],
                ),
              ),
              if (_draft) ...[
                const SizedBox(height: 20),
                Text(
                  w('privateDraft'),
                  style: Theme.of(context).textTheme.bodyLarge,
                ),
                if (_files.isNotEmpty) Text(w('pendingFiles')),
                if (_reviewNotice != null)
                  Semantics(liveRegion: true, child: Text(w(_reviewNotice!))),
              ],
              const SizedBox(height: 20),
              Wrap(
                spacing: 12,
                runSpacing: 12,
                children: [
                  if (project['can_edit'] == true)
                    OutlinedButton.icon(
                      onPressed: _busy ? null : _edit,
                      icon: const Icon(Icons.edit_outlined),
                      label: Text(w('edit')),
                    ),
                  if (project['status'] == 'draft' &&
                      project['can_edit'] == true)
                    FilledButton(
                      onPressed: _busy || _files.isNotEmpty ? null : _submit,
                      child: Text(w('submit')),
                    ),
                  if (project['can_withdraw'] == true)
                    OutlinedButton.icon(
                      onPressed: _busy ? null : _withdraw,
                      icon: const Icon(Icons.undo),
                      label: Text(w('withdraw')),
                    ),
                ],
              ),
              if (project['can_edit'] != true && !_draft)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 16),
                  child: Text(w('editLocked')),
                ),
              AirmiusPanel(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    for (final entry in {
                      'request_type': websiteText(context, 'requestType'),
                      'domain': t('commerceAdv.domain'),
                      'goals': w('brief'),
                      'target_audience': w('audience'),
                      'budget_range': websiteText(context, 'budget'),
                      'desired_deadline': websiteText(context, 'deadline'),
                      'brand_guidelines': websiteText(
                        context,
                        'brandGuidelines',
                      ),
                      'contact_preference': websiteText(
                        context,
                        'contactPreference',
                      ),
                      'notes': t('commerceAdv.notes'),
                    }.entries)
                      if ('${project[entry.key] ?? ''}'.isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                entry.value,
                                style: Theme.of(context).textTheme.titleSmall,
                              ),
                              const SizedBox(height: 6),
                              SelectableText(
                                entry.key == 'request_type'
                                    ? websiteText(
                                        context,
                                        'type.${project[entry.key]}',
                                      )
                                    : entry.key == 'contact_preference'
                                    ? websiteText(
                                        context,
                                        'contact.${project[entry.key]}',
                                      )
                                    : '${project[entry.key]}',
                              ),
                            ],
                          ),
                        ),
                    if ((project['quote_details'] as Map? ?? {}).isNotEmpty)
                      for (final entry
                          in (project['quote_details'] as Map).entries)
                        if ('${entry.value}'.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(bottom: 16),
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(
                                  '${entry.key}',
                                  style: Theme.of(context).textTheme.titleSmall,
                                ),
                                const SizedBox(height: 6),
                                SelectableText('${entry.value}'),
                              ],
                            ),
                          ),
                    for (final entry in {
                      'deliverables': websiteText(context, 'deliverables'),
                      'channels': websiteText(context, 'channels'),
                    }.entries)
                      if ((project[entry.key] as List? ?? []).isNotEmpty)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 16),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              Text(
                                entry.value,
                                style: Theme.of(context).textTheme.titleSmall,
                              ),
                              const SizedBox(height: 6),
                              SelectableText(
                                (project[entry.key] as List)
                                    .map(
                                      (value) => websiteText(
                                        context,
                                        '${entry.key == 'deliverables' ? 'deliverable' : 'channel'}.$value',
                                      ),
                                    )
                                    .join(' · '),
                              ),
                            ],
                          ),
                        ),
                    if ((project['inspiration_urls'] as List? ?? []).isNotEmpty)
                      Text(
                        w('inspiration'),
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                    for (final link
                        in project['inspiration_urls'] as List? ?? [])
                      TextButton.icon(
                        icon: const Icon(Icons.open_in_new),
                        label: Text('$link'),
                        onPressed: () async {
                          final uri = Uri.tryParse('$link');
                          if (uri != null &&
                              ['http', 'https'].contains(uri.scheme)) {
                            await launchUrl(
                              uri,
                              mode: LaunchMode.externalApplication,
                            );
                          }
                        },
                      ),
                  ],
                ),
              ),
              if ((widget.admin || project['is_admin'] == true) &&
                  project['status'] != 'draft' &&
                  project['withdrawn_at'] == null) ...[
                const SizedBox(height: 24),
                DropdownButtonFormField<String>(
                  key: ValueKey(project['status']),
                  initialValue: '${project['status']}',
                  isExpanded: true,
                  decoration: InputDecoration(labelText: w('status')),
                  items: [
                    for (final status in [
                      'new',
                      'contacted',
                      'quoted',
                      'in_progress',
                      'done',
                      'cancelled',
                    ])
                      DropdownMenuItem(
                        value: status,
                        child: Text(t('commerceAdv.websiteStatus.$status')),
                      ),
                  ],
                  onChanged: _busy
                      ? null
                      : (value) {
                          if (value != null && value != project['status']) {
                            _status(value);
                          }
                        },
                ),
              ],
              const SizedBox(height: 24),
              Text(
                w(_draft ? 'draftFiles' : 'conversation'),
                style: Theme.of(context).textTheme.titleLarge,
              ),
              const SizedBox(height: 8),
              if (!_draft) Text(w('shared')),
              const SizedBox(height: 20),
              if (!_draft && project['can_comment'] == true) ...[
                TextField(
                  controller: _message,
                  enabled: !_busy,
                  minLines: 2,
                  maxLines: 5,
                  maxLength: 4000,
                  decoration: InputDecoration(labelText: w('message')),
                ),
                const SizedBox(height: 12),
              ],
              if (_canManageFiles ||
                  (!_draft && project['can_comment'] == true)) ...[
                OutlinedButton.icon(
                  onPressed: _busy ? null : _pickFiles,
                  icon: const Icon(Icons.attach_file),
                  label: Text(w('attach')),
                ),
                Text(
                  '${w('fileLimits')} PDF, JPG, PNG, WEBP, DOCX, PPTX, XLSX, ZIP.',
                ),
                if (_draft) ...[
                  Text(w('projectLimit')),
                  if (_reviewNotice != null) Text(w(_reviewNotice!)),
                  if (_files.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 12),
                      child: Text(w('pendingFiles')),
                    ),
                ],
                for (final file in _files)
                  ListTile(
                    title: Text(file.name),
                    trailing: IconButton(
                      tooltip: w('unselect'),
                      icon: const Icon(Icons.close),
                      onPressed: _busy ? null : () => _unselect(file),
                    ),
                  ),
                if (_fileError && _error != null)
                  Semantics(
                    liveRegion: true,
                    child: Text(
                      _error!,
                      style: TextStyle(
                        color: Theme.of(context).colorScheme.error,
                      ),
                    ),
                  ),
                FilledButton.icon(
                  onPressed: _busy || (_draft && _files.isEmpty) ? null : _send,
                  icon: Icon(
                    _draft ? Icons.save_outlined : Icons.send_outlined,
                  ),
                  label: Text(w(_draft ? 'saveFiles' : 'send')),
                ),
              ],
              const SizedBox(height: 24),
              if (_entries.isEmpty) Text(w(_draft ? 'emptyDraft' : 'empty')),
              for (final entry in _entries)
                Padding(
                  padding: const EdgeInsets.only(bottom: 16),
                  child: AirmiusPanel(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Text(
                          '${entry['author'] ?? w('unknown')} · ${_date(entry['created_at'])}',
                          style: Theme.of(context).textTheme.labelLarge,
                        ),
                        const SizedBox(height: 10),
                        SelectableText(
                          entry['kind'] == 'draft_files'
                              ? w('savedFiles')
                              : entry['kind'] == 'status'
                              ? '${w('statusChanged')}: ${_statusLabel(entry['status'])}'
                              : entry['kind'] == 'updated'
                              ? w('edited')
                              : '${entry['body'] ?? ''}',
                        ),
                        for (final file
                            in entry['attachments'] as List? ?? []) ...[
                          TextButton.icon(
                            icon: const Icon(Icons.download_outlined),
                            label: Text('${file['name']}'),
                            onPressed: _busy
                                ? null
                                : () => _download(file as Map),
                          ),
                          if (_canManageFiles && entry['kind'] == 'draft_files')
                            OutlinedButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _removeAttachment(file as Map),
                              icon: const Icon(Icons.delete_outline),
                              label: Text(w('removeFile')),
                            ),
                        ],
                      ],
                    ),
                  ),
                ),
              if (_more)
                OutlinedButton(
                  onPressed: _busy ? null : () => _load(more: true),
                  child: Text(w('more')),
                ),
            ],
          ],
        ),
      ),
    );
  }
}

class _WebsiteProjectEditor extends StatefulWidget {
  const _WebsiteProjectEditor({required this.project});
  final Map<String, dynamic> project;
  @override
  State<_WebsiteProjectEditor> createState() => _WebsiteProjectEditorState();
}

class _WebsiteProjectEditorState extends State<_WebsiteProjectEditor> {
  final _form = GlobalKey<FormState>();
  late final _fields = {
    for (final key in [
      'project_title',
      'domain',
      'goals',
      'target_audience',
      'notes',
    ])
      key: TextEditingController(text: '${widget.project[key] ?? ''}'),
  };
  late final _links = TextEditingController(
    text: (widget.project['inspiration_urls'] as List? ?? []).join('\n'),
  );
  @override
  void dispose() {
    for (final controller in _fields.values) {
      controller.dispose();
    }
    _links.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    String w(String key) => websiteText(context, key);
    return SingleChildScrollView(
      padding: const EdgeInsets.all(24),
      child: Form(
        key: _form,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(w('edit'), style: Theme.of(context).textTheme.titleLarge),
            for (final entry in {
              'project_title': w('title'),
              'domain': AirmiusScope.of(context).t('commerceAdv.domain'),
              'goals': w('brief'),
              'target_audience': w('audience'),
              'notes': AirmiusScope.of(context).t('commerceAdv.notes'),
            }.entries)
              Padding(
                padding: const EdgeInsets.only(top: 16),
                child: TextFormField(
                  controller: _fields[entry.key],
                  maxLength: ['domain', 'project_title'].contains(entry.key)
                      ? 255
                      : 2000,
                  minLines: 1,
                  maxLines: 4,
                  decoration: InputDecoration(labelText: entry.value),
                ),
              ),
            TextFormField(
              controller: _links,
              minLines: 2,
              maxLines: 5,
              decoration: InputDecoration(
                labelText: w('inspiration'),
                helperText: w('linksHelp'),
                helperMaxLines: 4,
              ),
              validator: (value) {
                final links = (value ?? '')
                    .split('\n')
                    .map((e) => e.trim())
                    .where((e) => e.isNotEmpty)
                    .toList();
                return links.length > 5 ||
                        links.any((link) {
                          final uri = Uri.tryParse(link);
                          return uri == null ||
                              !['http', 'https'].contains(uri.scheme) ||
                              uri.host.isEmpty;
                        })
                    ? w('invalidLinks')
                    : null;
              },
            ),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: () {
                if (_form.currentState!.validate()) {
                  Navigator.pop(context, {
                    for (final field in _fields.entries)
                      field.key: field.value.text.trim(),
                    'inspiration_urls': _links.text
                        .split('\n')
                        .map((e) => e.trim())
                        .where((e) => e.isNotEmpty)
                        .toList(),
                  });
                }
              },
              child: Text(w('save')),
            ),
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: Text(w('cancel')),
            ),
          ],
        ),
      ),
    );
  }
}
