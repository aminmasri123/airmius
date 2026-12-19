import 'dart:convert';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import '../widgets/airmius_form.dart';
import 'package:flutter/services.dart';
import 'package:url_launcher/url_launcher.dart';
import 'package:intl/intl.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_api_models.dart' show AirmiusEvent;
import '../core/airmius_club_task_attachment_service.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../core/pending_submission.dart';
import '../models/club_summary.dart';
import 'club_membership_management_screen.dart';
import 'club_request_inbox_screen.dart';
import 'file_preview_screen.dart';
import 'my_club_tasks_screen.dart';
import 'teams_center_screen.dart';
import 'training_event_detail_screen.dart';

class ClubTasksScreen extends StatefulWidget {
  const ClubTasksScreen({
    super.key,
    required this.clubId,
    this.initialCalendar = false,
    this.initialTaskId,
  });

  final int clubId;
  final bool initialCalendar;
  final int? initialTaskId;

  @override
  State<ClubTasksScreen> createState() => _ClubTasksScreenState();
}

class _ClubTasksScreenState extends State<ClubTasksScreen> {
  ClubSummary? _club;
  List<ClubSummary> _availableClubs = [];
  List<AirmiusJson> _tasks = [];
  List<AirmiusJson> _members = [];
  List<AirmiusJson> _teams = [];
  List<String> _visibilities = const ['personal', 'shared', 'team', 'club'];
  List<AirmiusJson> _events = [];
  _ClubTaskView _view = _ClubTaskView.tasks;
  _ClubTaskScope _scope = _ClubTaskScope.all;
  _ClubCalendarView _calendarView = _ClubCalendarView.week;
  DateTime _calendarCursor = DateTime.now();
  bool _loaded = false;
  bool _loading = true;
  bool _saving = false;
  bool _openedInitialTask = false;
  bool _accessDenied = false;
  String? _error;
  String? _actionError;
  final _detailsRevision = ValueNotifier<int>(0);

  @override
  void dispose() {
    _detailsRevision.dispose();
    super.dispose();
  }

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  AirmiusClubTaskAttachmentService get _attachmentService {
    final services = AirmiusServicesScope.of(context);
    final client = services.clientForSession(services.authState.session);
    return AirmiusClubTaskAttachmentService(
      baseUrl: client.baseUrl,
      token: client.token,
      locale: client.locale,
    );
  }

  String _t(String key) => AirmiusScope.of(context).t(key);

  @override
  void initState() {
    super.initState();
    if (widget.initialCalendar) {
      _view = _ClubTaskView.calendar;
    }
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_loaded) {
      _loaded = true;
      _load();
    }
  }

  int _loadVersion = 0;

  void _clearAccess() {
    _tasks = [];
    _members = [];
    _teams = [];
    _events = [];
    _club = null;
    _availableClubs = [];
    _visibilities = const ['personal'];
  }

  Future<void> _load({bool clearAccess = false}) async {
    final version = ++_loadVersion;
    setState(() {
      if (clearAccess) _clearAccess();
      _loading = true;
      _error = null;
      _accessDenied = false;
    });
    if (clearAccess) _detailsRevision.value += 1;
    try {
      final services = AirmiusServicesScope.of(context);
      final club = ClubSummary.fromAirmiusClub(
        await services.repositories.clubs.club(widget.clubId),
      );
      final clubsPage = await services.repositories.clubs.searchClubs(
        mine: true,
      );
      if (!mounted || version != _loadVersion) return;
      final response = await _client.clubTasks(widget.clubId);
      final meta = (response['meta'] as AirmiusJson?) ?? const {};
      if (!mounted || version != _loadVersion) return;
      setState(() {
        _club = club;
        _availableClubs = clubsPage.items
            .map(ClubSummary.fromAirmiusClub)
            .toList();
        _tasks = ((response['data'] as List?) ?? const []).cast<AirmiusJson>();
        _members = ((meta['members'] as List?) ?? const []).cast<AirmiusJson>();
        _teams = ((meta['teams'] as List?) ?? const []).cast<AirmiusJson>();
        if (meta['visibilities'] is List) {
          final allowed = (meta['visibilities'] as List)
              .whereType<String>()
              .where(const ['personal', 'shared', 'team', 'club'].contains)
              .toSet();
          _visibilities = allowed.isEmpty
              ? const ['personal']
              : allowed.toList();
        }
        _events = ((meta['calendar_events'] as List?) ?? const [])
            .cast<AirmiusJson>();
      });
      _detailsRevision.value += 1;
      _openInitialTaskIfNeeded();
    } catch (error) {
      if (mounted && version == _loadVersion) {
        setState(() {
          if (error is AirmiusApiException &&
              const [401, 403, 404].contains(error.statusCode)) {
            _clearAccess();
            _accessDenied = true;
          }
          _error = error is AirmiusApiException
              ? error.userMessage
              : _t('common.errorDetails');
        });
        _detailsRevision.value += 1;
      }
    } finally {
      if (mounted && version == _loadVersion) setState(() => _loading = false);
    }
  }

  Future<void> _showTaskContextPicker() async {
    final clubs = _availableClubs.isEmpty && _club != null
        ? <ClubSummary>[_club!]
        : _availableClubs;
    await showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: ListView(
          shrinkWrap: true,
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
          children: [
            Text(
              _t('clubTasks.context.title'),
              style: Theme.of(context).textTheme.titleLarge,
            ),
            const SizedBox(height: 8),
            ListTile(
              leading: const Icon(Icons.all_inclusive_outlined),
              title: Text(_t('clubTasks.context.all')),
              subtitle: Text(_t('clubTasks.context.allSubtitle')),
              onTap: () {
                Navigator.of(context).pop();
                Navigator.of(context).pushReplacement(
                  MaterialPageRoute<void>(
                    builder: (_) => const MyClubTasksScreen(initialArea: 'all'),
                  ),
                );
              },
            ),
            ListTile(
              leading: const Icon(Icons.person_outline),
              title: Text(_t('clubTasks.context.personal')),
              subtitle: Text(_t('clubTasks.context.personalSubtitle')),
              onTap: () {
                Navigator.of(context).pop();
                Navigator.of(context).pushReplacement(
                  MaterialPageRoute<void>(
                    builder: (_) =>
                        const MyClubTasksScreen(initialArea: 'personal'),
                  ),
                );
              },
            ),
            const Divider(height: 28),
            Text(
              _t('clubTasks.context.clubs'),
              style: Theme.of(context).textTheme.titleSmall,
            ),
            const SizedBox(height: 8),
            for (final club in clubs)
              ListTile(
                leading: const Icon(Icons.domain_outlined),
                title: Text(club.name),
                subtitle: Text(_t('clubTasks.activeClub')),
                trailing: club.id == widget.clubId
                    ? const Icon(Icons.check_circle_outline)
                    : const Icon(Icons.chevron_right),
                onTap: () {
                  Navigator.of(context).pop();
                  if (club.id == widget.clubId) return;
                  Navigator.of(context).pushReplacement(
                    MaterialPageRoute<void>(
                      builder: (_) => ClubTasksScreen(
                        clubId: club.id,
                        initialCalendar: _view == _ClubTaskView.calendar,
                      ),
                    ),
                  );
                },
              ),
          ],
        ),
      ),
    );
  }

  AirmiusJson? get _linkedTask => _tasks
      .where(
        (task) =>
            task['id'] == widget.initialTaskId &&
            (task['club_id'] == null || task['club_id'] == widget.clubId),
      )
      .firstOrNull;

  void _openInitialTaskIfNeeded() {
    if (_openedInitialTask ||
        widget.initialTaskId == null ||
        _linkedTask == null) {
      return;
    }
    _openedInitialTask = true;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      final task = _linkedTask;
      if (task != null) _showDetails(task);
    });
  }

  Future<void> _save(
    Future<void> Function() action, {
    bool retryable = false,
  }) async {
    if (_saving) return;
    _actionError = null;
    setState(() => _saving = true);
    _detailsRevision.value += 1;
    try {
      await action();
    } catch (error) {
      if (mounted) {
        _actionError = retryable && submissionConfirmationMissing(error)
            ? submissionRetryHint(AirmiusScope.of(context).language)
            : error is AirmiusApiException
            ? error.statusCode == 409
                  ? _t('clubTasks.conflict')
                  : error.userMessage
            : _t('common.errorDetails');
        if (ModalRoute.of(context)?.isCurrent == true) {
          ScaffoldMessenger.of(
            context,
          ).showSnackBar(SnackBar(content: Text(_actionError!)));
        }
        if (error is AirmiusApiException &&
            const [401, 403, 404, 409].contains(error.statusCode)) {
          await _load(clearAccess: error.statusCode != 409);
        }
      }
    } finally {
      if (mounted) {
        setState(() => _saving = false);
        _detailsRevision.value += 1;
      }
    }
  }

  Future<void> _edit([AirmiusJson? task]) async {
    if (_saving) return;
    final attempt = PendingSubmission();
    final uploaded = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => _ClubTaskEditor(
          members: _members,
          teams: _teams,
          visibilities: _visibilities,
          task: task,
          t: _t,
          onSave: (result) => _saveEditedTask(task, result, attempt),
        ),
      ),
    );
    if (mounted && uploaded == false) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(_t('clubTasks.editor.attachmentFailed'))),
      );
    }
  }

  // A failed task request leaves the editor open. After a successful request
  // retrying the editor would create a duplicate, even if a file failed.
  Future<bool> _saveEditedTask(
    AirmiusJson? task,
    _ClubTaskEditorResult result,
    PendingSubmission attempt,
  ) async {
    if (!mounted || _saving) throw StateError('Task editor unavailable');
    setState(() => _saving = true);
    _detailsRevision.value += 1;
    try {
      final payload = Map<String, dynamic>.from(result.payload);
      if (task?['revision'] != null) payload['revision'] = task!['revision'];
      if (task != null && _text(task, 'updated_at').isNotEmpty) {
        payload['updated_at'] = _text(task, 'updated_at');
      }
      final response = task == null
          ? await _client.createClubTask(
              widget.clubId,
              payload,
              idempotencyKey: attempt.forPayload(payload),
            )
          : await _client.updateClubTask(
              widget.clubId,
              task['id'] as int,
              payload,
            );
      if (!mounted) return true;
      final updated = response['data'] as AirmiusJson;
      _upsert(updated);
      if (result.attachments.isEmpty) return true;
      try {
        await _attachmentService.upload(
          clubId: widget.clubId,
          taskId: updated['id'] as int,
          attachments: result.attachments,
        );
      } catch (error) {
        if (error is AirmiusApiException &&
            const [401, 403, 404].contains(error.statusCode)) {
          rethrow;
        }
        // The task itself was accepted. Do not retry its creation on an upload error.
        return false;
      }
      if (mounted) await _load();
      return true;
    } on AirmiusApiException catch (error) {
      if (mounted && const [401, 403, 404, 409].contains(error.statusCode)) {
        await _load(clearAccess: error.statusCode != 409);
      }
      rethrow;
    } finally {
      if (mounted) {
        setState(() => _saving = false);
        _detailsRevision.value += 1;
      }
    }
  }

  Future<void> _toggle(AirmiusJson task, bool completed) => _save(() async {
    final response = await _client
        .updateClubTask(widget.clubId, task['id'] as int, {
          'completed': completed,
          if (task['revision'] != null) 'revision': task['revision'],
          if (_text(task, 'updated_at').isNotEmpty)
            'updated_at': _text(task, 'updated_at'),
        });
    if (!mounted) return;
    _upsert(response['data'] as AirmiusJson);
  });

  Future<void> _setStatus(AirmiusJson task, String status) => _save(() async {
    final response = task['can_update_progress'] == true
        ? await _client.updateClubTaskProgress(
            widget.clubId,
            task['id'] as int,
            status,
            expectedStatus: _text(task, 'my_progress', fallback: 'open'),
          )
        : await _client.updateClubTask(widget.clubId, task['id'] as int, {
            'status': status,
            if (task['revision'] != null) 'revision': task['revision'],
            if (_text(task, 'updated_at').isNotEmpty)
              'updated_at': _text(task, 'updated_at'),
          });
    if (!mounted) return;
    _upsert(response['data'] as AirmiusJson);
  });

  Future<void> _toggleChecklistItem(AirmiusJson task, int index, bool done) =>
      _save(() async {
        final checklist = _list(
          task['checklist'],
        ).map((item) => Map<String, dynamic>.from(item)).toList();
        if (index < 0 || index >= checklist.length) return;
        checklist[index]['done'] = done;
        final response = await _client
            .updateClubTask(widget.clubId, task['id'] as int, {
              'checklist': checklist,
              if (task['revision'] != null) 'revision': task['revision'],
              if (_text(task, 'updated_at').isNotEmpty)
                'updated_at': _text(task, 'updated_at'),
            });
        if (!mounted) return;
        _upsert(response['data'] as AirmiusJson);
      });

  Future<bool> _comment(
    AirmiusJson task,
    String body,
    PendingSubmission attempt,
  ) async {
    var sent = false;
    await _save(() async {
      await _client.commentClubTask(
        widget.clubId,
        task['id'] as int,
        body,
        idempotencyKey: attempt.forPayload({'body': body}),
      );
      attempt.clear();
      sent = true;
      if (mounted) await _load();
    }, retryable: true);
    return sent;
  }

  Future<void> _attach(AirmiusJson task) async {
    final picked = await FilePicker.platform.pickFiles(
      allowMultiple: true,
      withData: true,
    );
    if (picked == null || picked.files.isEmpty || !mounted) return;
    await _save(() async {
      await _attachmentService.upload(
        clubId: widget.clubId,
        taskId: task['id'] as int,
        attachments: picked.files,
      );
      await _load();
    });
  }

  Future<void> _detach(AirmiusJson task, int fileId) => _save(() async {
    await _client.deleteClubTaskAttachment(
      widget.clubId,
      task['id'] as int,
      fileId,
    );
    await _load();
  });

  Future<void> _respondToAssignment(AirmiusJson task, bool accepted) =>
      _save(() async {
        final response = accepted
            ? await _client.acceptClubTaskAssignment(
                widget.clubId,
                task['id'] as int,
              )
            : await _client.declineClubTaskAssignment(
                widget.clubId,
                task['id'] as int,
              );
        if (!mounted) return;
        if (accepted) {
          _upsert(response['data'] as AirmiusJson);
        } else {
          await _load();
        }
      });

  Future<void> _removeOrDelete(AirmiusJson task) async {
    final canDelete = task['can_delete'] == true;
    final titleKey = canDelete
        ? 'clubTasks.delete'
        : 'clubTasks.removeFromMyList';
    final actionKey = canDelete ? 'common.delete' : 'clubTasks.remove';
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(_t(titleKey)),
        content: Text(_text(task, 'title')),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(_t('common.cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: Text(_t(actionKey)),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    await _save(() async {
      if (canDelete) {
        await _client.deleteClubTask(
          widget.clubId,
          task['id'] as int,
          revision: task['revision'] as String?,
        );
      } else {
        await _client.leaveClubTask(widget.clubId, task['id'] as int);
      }
      if (mounted) {
        setState(() => _tasks.removeWhere((item) => item['id'] == task['id']));
      }
    });
  }

  Future<void> _open(Widget screen) async {
    await Navigator.of(
      context,
    ).push(MaterialPageRoute<void>(builder: (_) => screen));
    if (mounted) await _load();
  }

  void _upsert(AirmiusJson updated) {
    setState(() {
      _tasks = [
        updated,
        ..._tasks.where((item) => item['id'] != updated['id']),
      ];
    });
    _detailsRevision.value += 1;
  }

  @override
  Widget build(BuildContext context) {
    final club = _club;
    final pendingMembers = club?.pendingMembershipRequests ?? 0;
    final pendingTeams = club?.pendingTeamJoinRequests ?? 0;
    final invoices = club?.management?.openInvoicesCount ?? 0;
    final scopedTasks = _tasks.where(_matchesScope);
    final openTasks = scopedTasks.where(
      (task) => _text(task, 'status') != 'done',
    );
    final doneTasks = scopedTasks.where(
      (task) => _text(task, 'status') == 'done',
    );

    return Scaffold(
      appBar: AppBar(title: Text(_t('clubTasks.title'))),
      bottomNavigationBar: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
          child: FilledButton.icon(
            key: const ValueKey('calendar-add-task'),
            onPressed: _saving || _loading || _error != null
                ? null
                : () => _edit(),
            icon: const Icon(Icons.add_task_outlined),
            label: Padding(
              padding: const EdgeInsets.symmetric(vertical: 12),
              child: Text(_t('clubTasks.add')),
            ),
          ),
        ),
      ),
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
          children: [
            if (_loading) const LinearProgressIndicator(),
            if (!_loading &&
                widget.initialTaskId != null &&
                (_accessDenied || (_error == null && _linkedTask == null)))
              Semantics(
                liveRegion: true,
                child: Text(switch (AirmiusScope.of(context).language) {
                  AirmiusLanguage.de =>
                    'Diese Aufgabe ist nicht verfügbar. Prüfe, ob du das passende Konto und den richtigen Verein verwendest.',
                  AirmiusLanguage.en =>
                    'This task is unavailable. Check that you are using the right account and club.',
                  AirmiusLanguage.fr =>
                    'Cette tâche est indisponible. Vérifiez le compte et le club sélectionnés.',
                  AirmiusLanguage.ar =>
                    'هذه المهمة غير متاحة. تحقق من استخدام الحساب والنادي الصحيحين.',
                }),
              ),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final option in _ClubTaskView.values)
                  ChoiceChip(
                    selected: _view == option,
                    label: Text(_t(option.labelKey)),
                    onSelected: (_) => setState(() => _view = option),
                  ),
              ],
            ),
            const SizedBox(height: 16),
            if (club != null) ...[
              Card(
                child: ListTile(
                  onTap: _showTaskContextPicker,
                  leading: const Icon(Icons.domain_outlined),
                  title: Text(club.name),
                  subtitle: Text(
                    _t('clubTasks.activeClub'),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                  ),
                  trailing: const Icon(Icons.expand_more),
                ),
              ),
              const SizedBox(height: 20),
            ],
            if (_view == _ClubTaskView.calendar) ...[
              _ClubTaskCalendar(
                tasks: scopedTasks.toList(),
                events: _events,
                view: _calendarView,
                cursor: _calendarCursor,
                t: _t,
                onViewChanged: (value) => setState(() => _calendarView = value),
                onSelect: (date, view) => setState(() {
                  _calendarCursor = date;
                  _calendarView = view;
                }),
                onOpenTask: _showDetails,
                onOpenEvent: _showCalendarEvent,
                onMove: (delta) => setState(() {
                  _calendarCursor = switch (_calendarView) {
                    _ClubCalendarView.day => DateTime(
                      _calendarCursor.year,
                      _calendarCursor.month,
                      _calendarCursor.day + delta,
                    ),
                    _ClubCalendarView.week => DateTime(
                      _calendarCursor.year,
                      _calendarCursor.month,
                      _calendarCursor.day + (delta * 7),
                    ),
                    _ClubCalendarView.month => _shiftCalendarMonths(
                      _calendarCursor,
                      delta,
                    ),
                    _ClubCalendarView.year => _shiftCalendarMonths(
                      _calendarCursor,
                      delta * 12,
                    ),
                  };
                }),
              ),
            ] else ...[
              if (club != null) ...[
                Text(
                  _t('clubTasks.clubActions'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                if (pendingMembers > 0)
                  ListTile(
                    leading: const Icon(Icons.person_add_outlined),
                    title: Text(_t('clubHub.pendingApplications')),
                    trailing: Text('$pendingMembers'),
                    onTap: () => _open(
                      ClubRequestInboxScreen(initialClubId: widget.clubId),
                    ),
                  ),
                if (pendingTeams > 0)
                  ListTile(
                    leading: const Icon(Icons.groups_outlined),
                    title: Text(_t('clubHub.pendingTeamRequests')),
                    trailing: Text('$pendingTeams'),
                    onTap: () =>
                        _open(TeamsCenterScreen(initialClubId: widget.clubId)),
                  ),
                if (invoices > 0)
                  ListTile(
                    leading: const Icon(Icons.receipt_long_outlined),
                    title: Text(_t('clubHub.openPayments')),
                    trailing: Text('$invoices'),
                    onTap: () => _open(
                      ClubMembershipManagementScreen(
                        initialClubId: widget.clubId,
                        initialSection: 'payments',
                      ),
                    ),
                  ),
                if (pendingMembers + pendingTeams + invoices == 0)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    child: Text(_t('clubHub.noOpenTasksBody')),
                  ),
              ],
              const Divider(height: 32),
              DropdownButtonFormField<_ClubTaskScope>(
                initialValue: _scope,
                isExpanded: true,
                decoration: InputDecoration(
                  labelText: _t('clubTasks.scope'),
                  prefixIcon: const Icon(Icons.filter_list_outlined),
                ),
                items: _ClubTaskScope.values
                    .map(
                      (scope) => DropdownMenuItem(
                        value: scope,
                        child: Text(_t(scope.labelKey)),
                      ),
                    )
                    .toList(),
                onChanged: (value) {
                  if (value != null) setState(() => _scope = value);
                },
              ),
              const SizedBox(height: 20),
              Text(
                _t('clubTasks.ownTasks'),
                style: Theme.of(context).textTheme.titleMedium,
              ),
              const SizedBox(height: 8),
              if (_error != null) ...[
                Text(_error!),
                TextButton(
                  onPressed: _loading ? null : _load,
                  child: Text(_t('common.retry')),
                ),
              ],
              if (_saving) const LinearProgressIndicator(),
              if (!_loading && _error == null && scopedTasks.isEmpty)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 16),
                  child: Text(_t('clubTasks.empty')),
                ),
              if (openTasks.isNotEmpty) _SectionTitle(_t('clubTasks.open')),
              for (final task in openTasks)
                _TaskTile(
                  task: task,
                  completed: false,
                  t: _t,
                  onTap: () => _showDetails(task),
                  onToggle: (value) => _toggle(task, value),
                  onEdit: () => _edit(task),
                  onRemoveOrDelete: () => _removeOrDelete(task),
                ),
              if (doneTasks.isNotEmpty)
                _SectionTitle(_t('clubTasks.completed')),
              for (final task in doneTasks)
                _TaskTile(
                  task: task,
                  completed: true,
                  t: _t,
                  onTap: () => _showDetails(task),
                  onToggle: (value) => _toggle(task, value),
                  onEdit: () => _edit(task),
                  onRemoveOrDelete: () => _removeOrDelete(task),
                ),
            ],
          ],
        ),
      ),
    );
  }

  bool _matchesScope(AirmiusJson task) {
    final visibility = _text(task, 'visibility', fallback: 'personal');
    return switch (_scope) {
      _ClubTaskScope.all => true,
      _ClubTaskScope.personal => const {
        'personal',
        'shared',
      }.contains(visibility),
      _ClubTaskScope.team => visibility == 'team',
      _ClubTaskScope.club => visibility == 'club',
    };
  }

  Future<void> _showCalendarEvent(AirmiusJson event) async {
    await Navigator.of(context).push<void>(
      MaterialPageRoute(
        builder: (_) => TrainingEventDetailScreen(
          event: AirmiusEvent.fromJson(event),
          summaryOnly: true,
          fallbackBody: '',
        ),
      ),
    );
    if (mounted) await _load();
  }

  Future<void> _showDetails(AirmiusJson task) async {
    final commentAttempt = PendingSubmission();
    _actionError = null;
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      useSafeArea: true,
      builder: (context) => ValueListenableBuilder<int>(
        valueListenable: _detailsRevision,
        builder: (context, revision, child) {
          final current = _tasks
              .where((item) => item['id'] == task['id'])
              .firstOrNull;
          if (current == null) {
            return SafeArea(
              child: ListTile(
                title: Text(_t('clubTasks.unavailable')),
                trailing: const CloseButton(),
              ),
            );
          }
          return _ClubTaskDetails(
            task: current,
            actionError: _actionError,
            t: _t,
            saving: _saving,
            onComment: (body) => _comment(current, body, commentAttempt),
            onAttach: () => _attach(current),
            onRemoveAttachment: (fileId) => _detach(current, fileId),
            onOpenAttachment: _openAttachment,
            onOpenUrl: _openUrl,
            onEdit: () => _edit(current),
            onRemoveOrDelete: () => _removeOrDelete(current),
            onAssignmentResponse: (accepted) =>
                _respondToAssignment(current, accepted),
            onChecklistChanged: (index, done) =>
                _toggleChecklistItem(current, index, done),
            onStatusChanged: (status) => _setStatus(current, status),
          );
        },
      ),
    );
    if (mounted) await _load();
  }

  Future<void> _openUrl(String value) async {
    final uri = Uri.tryParse(value);
    if (uri == null || !uri.hasScheme) return;
    await launchUrl(uri, mode: LaunchMode.externalApplication);
  }

  Future<void> _openAttachment(AirmiusJson attachment) async {
    final fileId = attachment['id'] is int ? attachment['id'] as int : null;
    final title = _text(
      attachment,
      'display_name',
      fallback: _text(
        attachment,
        'path',
        fallback: _t('clubTasks.attachments'),
      ),
    );
    final type = _text(attachment, 'type');
    final previewUrl = _text(attachment, 'preview_url');
    final fileUrl = _text(attachment, 'url', fallback: previewUrl);
    final thumbnailUrl = _text(attachment, 'thumbnail_url');
    final uploadedAt = DateTime.tryParse(_text(attachment, 'created_at'));

    await Navigator.of(context).push(
      MaterialPageRoute<void>(
        builder: (_) => FilePreviewScreen(
          title: title,
          body: title,
          status: type.isNotEmpty ? type : _t('clubTasks.attachments'),
          icon: Icons.insert_drive_file_outlined,
          fileId: fileId,
          fileMeta: type,
          fileUrl: fileUrl.isNotEmpty ? fileUrl : previewUrl,
          previewUrl: previewUrl,
          thumbnailUrl: thumbnailUrl,
          uploadedAt: uploadedAt,
        ),
      ),
    );
  }
}

class _TaskTile extends StatelessWidget {
  const _TaskTile({
    required this.task,
    required this.completed,
    required this.t,
    required this.onTap,
    required this.onToggle,
    required this.onEdit,
    required this.onRemoveOrDelete,
  });

  final AirmiusJson task;
  final bool completed;
  final String Function(String key) t;
  final VoidCallback onTap;
  final ValueChanged<bool> onToggle;
  final VoidCallback onEdit;
  final VoidCallback onRemoveOrDelete;

  @override
  Widget build(BuildContext context) {
    final canUpdate = task['can_update'] == true;
    final canRemoveOrDelete =
        task['can_delete'] == true || task['can_leave'] == true;
    final assignee = (task['assignee'] as AirmiusJson?)?['name'] as String?;
    final participantNames = _list(task['participants'])
        .map((member) => _text(member, 'name'))
        .where((name) => name.isNotEmpty)
        .toList();
    final responsible = assignee?.trim().isNotEmpty == true
        ? assignee
        : participantNames.join(', ');
    final dueAt = _text(task, 'due_at');
    final dueTime = _text(task, 'due_time');
    final visibility = _text(task, 'visibility', fallback: 'personal');
    final meta = [
      t('clubTasks.visibility.$visibility'),
      t('clubTasks.priority.${_text(task, 'priority', fallback: 'normal')}'),
      if (responsible != null && responsible.trim().isNotEmpty) responsible,
      if (dueAt.isNotEmpty)
        '${t('clubTasks.due')}: ${_formatTaskDateForInput(dueAt)}${dueTime.isNotEmpty ? ' $dueTime' : ''}',
    ].join(' · ');
    return Card(
      margin: const EdgeInsets.symmetric(vertical: 5),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Checkbox(
                value: completed,
                semanticLabel: _text(task, 'title'),
                onChanged: canUpdate
                    ? (value) => onToggle(value ?? false)
                    : null,
              ),
              const SizedBox(width: 4),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      _text(task, 'title'),
                      style: TextStyle(
                        decoration: completed
                            ? TextDecoration.lineThrough
                            : null,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(meta),
                  ],
                ),
              ),
              if (canUpdate || canRemoveOrDelete)
                PopupMenuButton<String>(
                  onSelected: (value) =>
                      value == 'edit' ? onEdit() : onRemoveOrDelete(),
                  itemBuilder: (_) => [
                    if (canUpdate)
                      PopupMenuItem(
                        value: 'edit',
                        child: Text(t('clubTasks.edit')),
                      ),
                    if (canRemoveOrDelete)
                      PopupMenuItem(
                        value: 'remove',
                        child: Text(
                          task['can_delete'] == true
                              ? t('common.delete')
                              : t('clubTasks.removeFromMyList'),
                        ),
                      ),
                  ],
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _ClubTaskDetails extends StatefulWidget {
  const _ClubTaskDetails({
    required this.task,
    required this.t,
    required this.saving,
    required this.onComment,
    required this.actionError,
    required this.onAttach,
    required this.onRemoveAttachment,
    required this.onOpenAttachment,
    required this.onOpenUrl,
    required this.onEdit,
    required this.onRemoveOrDelete,
    required this.onAssignmentResponse,
    required this.onChecklistChanged,
    required this.onStatusChanged,
  });

  final AirmiusJson task;
  final String Function(String key) t;
  final bool saving;
  final String? actionError;
  final Future<bool> Function(String body) onComment;
  final Future<void> Function() onAttach;
  final Future<void> Function(int fileId) onRemoveAttachment;
  final Future<void> Function(AirmiusJson attachment) onOpenAttachment;
  final Future<void> Function(String url) onOpenUrl;
  final Future<void> Function() onEdit;
  final Future<void> Function() onRemoveOrDelete;
  final Future<void> Function(bool accepted) onAssignmentResponse;
  final Future<void> Function(int index, bool done) onChecklistChanged;
  final Future<void> Function(String status) onStatusChanged;

  @override
  State<_ClubTaskDetails> createState() => _ClubTaskDetailsState();
}

class _ClubTaskDetailsState extends State<_ClubTaskDetails> {
  final _comment = TextEditingController();

  @override
  void dispose() {
    _comment.dispose();
    super.dispose();
  }

  Future<void> _confirmDetach(AirmiusJson file) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        title: Text(widget.t('clubTasks.confirmDetach')),
        content: Text(_text(file, 'display_name')),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: Text(widget.t('common.cancel')),
          ),
          TextButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: Text(widget.t('clubTasks.detach')),
          ),
        ],
      ),
    );
    if (!mounted ||
        confirmed != true ||
        widget.saving ||
        widget.task['can_update'] != true) {
      return;
    }
    await widget.onRemoveAttachment(file['id'] as int);
  }

  @override
  Widget build(BuildContext context) {
    final comments = _list(widget.task['comments']);
    final attachments = _list(widget.task['attachments']);
    final attachmentLinks = _list(widget.task['attachment_links']);
    final checklist = _list(widget.task['checklist']);
    final participantProgress = _list(widget.task['participant_progress']);
    final activity = _list(widget.task['activity']).reversed.take(20).toList();
    final assignmentStatus = _text(widget.task, 'my_assignment_status');
    final status = _text(widget.task, 'status', fallback: 'open');
    final canUpdate = widget.task['can_update'] == true;
    final canRemoveOrDelete =
        widget.task['can_delete'] == true || widget.task['can_leave'] == true;
    final canUpdateProgress = widget.task['can_update_progress'] == true;
    final actionStatus = canUpdateProgress
        ? _text(widget.task, 'my_progress', fallback: status)
        : status;
    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.88,
      minChildSize: 0.55,
      maxChildSize: 0.96,
      builder: (context, controller) => Column(
        children: [
          if (widget.actionError != null)
            Padding(
              padding: const EdgeInsets.all(12),
              child: Semantics(
                liveRegion: true,
                child: Text(
                  widget.actionError!,
                  style: TextStyle(color: Theme.of(context).colorScheme.error),
                ),
              ),
            ),
          Expanded(
            child: ListView(
              controller: controller,
              padding: EdgeInsets.only(
                left: 16,
                right: 16,
                top: 12,
                bottom: MediaQuery.of(context).viewInsets.bottom + 16,
              ),
              children: [
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Expanded(
                      child: Text(
                        _text(widget.task, 'title'),
                        style: Theme.of(context).textTheme.titleLarge,
                      ),
                    ),
                    if (canUpdate)
                      IconButton.filledTonal(
                        onPressed: widget.saving ? null : widget.onEdit,
                        tooltip: widget.t('clubTasks.edit'),
                        icon: const Icon(Icons.edit_outlined),
                      ),
                    if (canRemoveOrDelete) ...[
                      const SizedBox(width: 8),
                      IconButton.filledTonal(
                        onPressed: widget.saving
                            ? null
                            : widget.onRemoveOrDelete,
                        tooltip: widget.task['can_delete'] == true
                            ? widget.t('common.delete')
                            : widget.t('clubTasks.removeFromMyList'),
                        icon: Icon(
                          widget.task['can_delete'] == true
                              ? Icons.delete_outline
                              : Icons.person_remove_outlined,
                        ),
                      ),
                    ],
                  ],
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    Chip(label: Text(widget.t('clubTasks.status.$status'))),
                    Chip(
                      label: Text(
                        widget.t(
                          'clubTasks.assignmentMode.${_text(widget.task, 'assignment_mode', fallback: 'single')}',
                        ),
                      ),
                    ),
                    Chip(
                      label: Text(
                        widget.t(
                          'clubTasks.priority.${_text(widget.task, 'priority', fallback: 'normal')}',
                        ),
                      ),
                    ),
                    if (_text(widget.task, 'due_at').isNotEmpty)
                      Chip(
                        label: Text(
                          '${widget.t('clubTasks.due')}: ${_text(widget.task, 'due_at')}',
                        ),
                      ),
                  ],
                ),
                const SizedBox(height: 10),
                if (assignmentStatus != 'pending' &&
                    (canUpdate || canUpdateProgress))
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      for (final action in const [
                        ('read', Icons.mark_email_read_outlined),
                        ('in_progress', Icons.play_arrow_outlined),
                        ('done', Icons.check_circle_outline),
                      ])
                        ActionChip(
                          avatar: Icon(action.$2, size: 18),
                          label: Text(
                            widget.t('clubTasks.status.${action.$1}'),
                          ),
                          onPressed: widget.saving || actionStatus == action.$1
                              ? null
                              : () => widget.onStatusChanged(action.$1),
                        ),
                      if (actionStatus != 'open')
                        ActionChip(
                          avatar: const Icon(Icons.undo_outlined, size: 18),
                          label: Text(widget.t('clubTasks.status.open')),
                          onPressed: widget.saving
                              ? null
                              : () => widget.onStatusChanged('open'),
                        ),
                    ],
                  ),
                if (_text(widget.task, 'description').isNotEmpty) ...[
                  const SizedBox(height: 16),
                  Text(_text(widget.task, 'description')),
                ],
                if (participantProgress.isNotEmpty) ...[
                  const SizedBox(height: 18),
                  Text(
                    widget.t('clubTasks.participantProgress'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  for (final participant in participantProgress)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.person_outline),
                      title: Text(_text(participant, 'name')),
                      subtitle: Text(
                        widget.t(
                          'clubTasks.assignment.${_text(participant, 'assignment_status', fallback: 'pending')}',
                        ),
                      ),
                      trailing: Chip(
                        label: Text(
                          widget.t(
                            'clubTasks.status.${_text(participant, 'status', fallback: 'open')}',
                          ),
                        ),
                      ),
                    ),
                ],
                if (assignmentStatus == 'pending') ...[
                  const SizedBox(height: 16),
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(
                            widget.t('clubTasks.assignmentRequest'),
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          const SizedBox(height: 12),
                          Wrap(
                            spacing: 10,
                            runSpacing: 10,
                            children: [
                              FilledButton.icon(
                                onPressed: widget.saving
                                    ? null
                                    : () => widget.onAssignmentResponse(true),
                                icon: const Icon(Icons.check_circle_outline),
                                label: Text(
                                  widget.t('clubTasks.acceptAssignment'),
                                ),
                              ),
                              OutlinedButton.icon(
                                onPressed: widget.saving
                                    ? null
                                    : () => widget.onAssignmentResponse(false),
                                icon: const Icon(Icons.cancel_outlined),
                                label: Text(
                                  widget.t('clubTasks.declineAssignment'),
                                ),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ],
                if (checklist.isNotEmpty) ...[
                  const SizedBox(height: 18),
                  Builder(
                    builder: (context) {
                      final doneCount = checklist
                          .where((item) => item['done'] == true)
                          .length;
                      final percent = ((doneCount / checklist.length) * 100)
                          .round();
                      return Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Row(
                            mainAxisAlignment: MainAxisAlignment.spaceBetween,
                            children: [
                              Text(
                                '${widget.t('clubTasks.checklist')} · $doneCount/${checklist.length}',
                                style: Theme.of(context).textTheme.titleMedium,
                              ),
                              Text(
                                '$percent%',
                                style: Theme.of(context).textTheme.labelMedium,
                              ),
                            ],
                          ),
                          const SizedBox(height: 6),
                          ClipRRect(
                            borderRadius: BorderRadius.circular(999),
                            child: LinearProgressIndicator(
                              value: doneCount / checklist.length,
                              minHeight: 6,
                            ),
                          ),
                          const SizedBox(height: 6),
                        ],
                      );
                    },
                  ),
                  for (var index = 0; index < checklist.length; index += 1)
                    CheckboxListTile(
                      value: checklist[index]['done'] == true,
                      onChanged: !canUpdate || widget.saving
                          ? null
                          : (value) => widget.onChecklistChanged(
                              index,
                              value ?? false,
                            ),
                      dense: true,
                      title: Text(_text(checklist[index], 'title')),
                      subtitle: _checklistAssigneeName(checklist[index]).isEmpty
                          ? null
                          : Text(
                              '${widget.t('clubTasks.assignedTo')}: ${_checklistAssigneeName(checklist[index])}',
                            ),
                    ),
                ],
                if (activity.isNotEmpty) ...[
                  const SizedBox(height: 18),
                  Text(
                    widget.t('clubTasks.activity'),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  for (final entry in activity)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      dense: true,
                      leading: const Icon(Icons.history, size: 20),
                      title: Text(
                        '${_text(entry['user'], 'name', fallback: widget.t('clubTasks.unknown'))}: ${widget.t('clubTasks.activity.${_text(entry, 'type')}')}',
                      ),
                      subtitle: Text(_text(entry, 'created_at')),
                    ),
                ],
                const SizedBox(height: 18),
                Row(
                  children: [
                    Expanded(
                      child: Text(
                        widget.t('clubTasks.attachments'),
                        style: Theme.of(context).textTheme.titleMedium,
                      ),
                    ),
                    IconButton.filledTonal(
                      onPressed: widget.saving ? null : widget.onAttach,
                      tooltip: widget.t('clubTasks.addAttachment'),
                      icon: const Icon(Icons.attach_file),
                    ),
                  ],
                ),
                if (attachments.isEmpty && attachmentLinks.isEmpty)
                  Text(widget.t('clubTasks.noAttachments'))
                else
                  for (final attachment in attachments)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      leading: const Icon(Icons.insert_drive_file_outlined),
                      title: Text(
                        _text(
                          attachment,
                          'display_name',
                          fallback: _text(attachment, 'path'),
                        ),
                      ),
                      subtitle: Text(_text(attachment, 'type')),
                      onTap: () => widget.onOpenAttachment(attachment),
                      trailing: canUpdate && attachment['id'] is int
                          ? IconButton(
                              tooltip: widget.t('clubTasks.detach'),
                              onPressed: widget.saving
                                  ? null
                                  : () => _confirmDetach(attachment),
                              icon: const Icon(Icons.link_off),
                            )
                          : null,
                    ),
                for (final link in attachmentLinks)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const Icon(Icons.link_outlined),
                    title: Text(
                      _text(link, 'title', fallback: _text(link, 'url')),
                    ),
                    subtitle: Text(_text(link, 'url')),
                    onTap: () {
                      final url = _text(link, 'url');
                      if (url.isNotEmpty) widget.onOpenUrl(url);
                    },
                  ),
                const SizedBox(height: 18),
                Text(
                  widget.t('clubTasks.comments'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                if (comments.isEmpty)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    child: Text(widget.t('clubTasks.noComments')),
                  ),
                for (final comment in comments)
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    leading: const CircleAvatar(
                      child: Icon(Icons.comment_outlined),
                    ),
                    title: Text(
                      _text(
                        comment['user'] as AirmiusJson? ?? const {},
                        'name',
                        fallback: widget.t('clubTasks.unknown'),
                      ),
                    ),
                    subtitle: Text(_text(comment, 'body')),
                  ),
                const SizedBox(height: 8),
                TextField(
                  controller: _comment,
                  readOnly: widget.saving,
                  minLines: 1,
                  maxLines: 4,
                  decoration: InputDecoration(
                    labelText: widget.t('clubTasks.commentPlaceholder'),
                    suffixIcon: IconButton(
                      onPressed: widget.saving
                          ? null
                          : () async {
                              final body = _comment.text.trim();
                              if (body.isEmpty) return;
                              final sent = await widget.onComment(body);
                              if (mounted &&
                                  sent &&
                                  _comment.text.trim() == body) {
                                _comment.clear();
                              }
                            },
                      icon: const Icon(Icons.send_outlined),
                    ),
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

enum _ClubTaskView { tasks, calendar }

extension _ClubTaskViewLabel on _ClubTaskView {
  String get labelKey => switch (this) {
    _ClubTaskView.tasks => 'clubTasks.tab.tasks',
    _ClubTaskView.calendar => 'clubTasks.tab.calendar',
  };
}

enum _ClubTaskScope {
  all('clubTasks.scope.all'),
  personal('clubTasks.scope.personal'),
  team('clubTasks.scope.team'),
  club('clubTasks.scope.club');

  const _ClubTaskScope(this.labelKey);

  final String labelKey;
}

enum _ClubCalendarView { day, week, month, year }

extension _ClubCalendarViewLabel on _ClubCalendarView {
  String get labelKey => switch (this) {
    _ClubCalendarView.day => 'clubTasks.calendar.day',
    _ClubCalendarView.week => 'clubTasks.calendar.week',
    _ClubCalendarView.month => 'clubTasks.calendar.month',
    _ClubCalendarView.year => 'clubTasks.calendar.year',
  };
}

class _ClubTaskCalendar extends StatelessWidget {
  const _ClubTaskCalendar({
    required this.tasks,
    required this.events,
    required this.view,
    required this.cursor,
    required this.t,
    required this.onViewChanged,
    required this.onMove,
    required this.onSelect,
    required this.onOpenTask,
    required this.onOpenEvent,
  });

  final List<AirmiusJson> tasks;
  final List<AirmiusJson> events;
  final _ClubCalendarView view;
  final DateTime cursor;
  final String Function(String key) t;
  final ValueChanged<_ClubCalendarView> onViewChanged;
  final ValueChanged<int> onMove;
  final void Function(DateTime, _ClubCalendarView) onSelect;
  final ValueChanged<AirmiusJson> onOpenTask;
  final ValueChanged<AirmiusJson> onOpenEvent;

  @override
  Widget build(BuildContext context) {
    final items = _calendarItems();
    final localizations = MaterialLocalizations.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: [
            for (final option in _ClubCalendarView.values)
              ChoiceChip(
                selected: view == option,
                label: Text(t(option.labelKey)),
                onSelected: (_) => onViewChanged(option),
              ),
          ],
        ),
        const SizedBox(height: 12),
        Align(
          alignment: AlignmentDirectional.centerEnd,
          child: TextButton(
            key: const ValueKey('calendar-today'),
            onPressed: () => onSelect(_dateOnly(DateTime.now()), view),
            child: Text(localizations.currentDateLabel),
          ),
        ),
        Row(
          children: [
            IconButton.filledTonal(
              tooltip: MaterialLocalizations.of(context).previousPageTooltip,
              onPressed: () => onMove(-1),
              icon: const BackButtonIcon(),
            ),
            Expanded(
              child: Center(
                child: Text(
                  _rangeLabel(context),
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleMedium,
                ),
              ),
            ),
            IconButton.filledTonal(
              tooltip: MaterialLocalizations.of(context).nextPageTooltip,
              onPressed: () => onMove(1),
              icon: Transform.flip(flipX: true, child: const BackButtonIcon()),
            ),
          ],
        ),
        const SizedBox(height: 12),
        if (view == _ClubCalendarView.week) _weekStrip(context, items),
        if (view == _ClubCalendarView.month) _monthGrid(context, items),
        if (view == _ClubCalendarView.year)
          _yearGrid(context, items)
        else ...[
          const SizedBox(height: 12),
          _CalendarBucket(
            title: localizations.formatFullDate(cursor),
            items: items.where((item) => item.occursOn(cursor)).toList(),
            t: t,
          ),
        ],
      ],
    );
  }

  List<DateTime> _localizedWeek(BuildContext context) {
    final first = MaterialLocalizations.of(context).firstDayOfWeekIndex;
    final offset = (cursor.weekday % 7 - first + 7) % 7;
    final start = DateTime(cursor.year, cursor.month, cursor.day - offset);
    return List.generate(
      7,
      (i) => DateTime(start.year, start.month, start.day + i),
    );
  }

  Widget _dayCell(
    BuildContext context,
    DateTime date,
    List<_CalendarItem> items, {
    bool weekday = false,
  }) {
    final localizations = MaterialLocalizations.of(context);
    final selected = _sameDay(date, cursor);
    final today = _sameDay(date, DateTime.now());
    final count = items.where((item) => item.occursOn(date)).length;
    final colors = Theme.of(context).colorScheme;
    return Semantics(
      label: '${localizations.formatFullDate(date)}, $count',
      selected: selected,
      child: Material(
        color: selected ? colors.primaryContainer : colors.surfaceContainerLow,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(12),
          side: BorderSide(
            color: today ? colors.primary : Colors.transparent,
            width: 2,
          ),
        ),
        child: InkWell(
          key: ValueKey('calendar-day-${date.year}-${date.month}-${date.day}'),
          borderRadius: BorderRadius.circular(12),
          onTap: () => onSelect(date, view),
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 6, horizontal: 2),
            child: Column(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                if (weekday)
                  FittedBox(
                    child: Text(
                      DateFormat.E(
                        Localizations.localeOf(context).toString(),
                      ).format(date),
                      style: Theme.of(context).textTheme.labelSmall,
                    ),
                  ),
                FittedBox(
                  child: Text(
                    localizations.formatDecimal(date.day),
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(
                      color: selected ? colors.onPrimaryContainer : null,
                    ),
                  ),
                ),
                SizedBox(
                  height: 16,
                  child: count == 0
                      ? null
                      : FittedBox(
                          child: Text(
                            localizations.formatDecimal(count),
                            style: TextStyle(
                              fontSize: 11,
                              fontWeight: FontWeight.bold,
                              color: selected
                                  ? colors.onPrimaryContainer
                                  : colors.primary,
                            ),
                          ),
                        ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _weekStrip(BuildContext context, List<_CalendarItem> items) => Row(
    key: const ValueKey('calendar-week-strip'),
    children: [
      for (final day in _localizedWeek(context))
        Expanded(
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 2),
            child: _dayCell(context, day, items, weekday: true),
          ),
        ),
    ],
  );

  Widget _monthGrid(BuildContext context, List<_CalendarItem> items) {
    final localizations = MaterialLocalizations.of(context);
    final first = DateTime(cursor.year, cursor.month);
    final offset =
        (first.weekday % 7 - localizations.firstDayOfWeekIndex + 7) % 7;
    final length = DateUtils.getDaysInMonth(cursor.year, cursor.month);
    final cells = ((offset + length) / 7).ceil() * 7;
    return Column(
      children: [
        Row(
          children: [
            for (var i = 0; i < 7; i++)
              Expanded(
                child: Center(
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 8),
                    child: Text(
                      localizations.narrowWeekdays[(localizations
                                  .firstDayOfWeekIndex +
                              i) %
                          7],
                      style: Theme.of(context).textTheme.labelMedium,
                    ),
                  ),
                ),
              ),
          ],
        ),
        GridView.builder(
          key: const ValueKey('calendar-month-grid'),
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 7,
            mainAxisExtent: MediaQuery.textScalerOf(context).scale(24) + 32,
            crossAxisSpacing: 3,
            mainAxisSpacing: 4,
          ),
          itemCount: cells,
          itemBuilder: (context, index) =>
              index < offset || index >= offset + length
              ? const SizedBox.shrink()
              : _dayCell(
                  context,
                  DateTime(cursor.year, cursor.month, index - offset + 1),
                  items,
                ),
        ),
      ],
    );
  }

  Widget _yearGrid(BuildContext context, List<_CalendarItem> items) =>
      LayoutBuilder(
        builder: (context, constraints) => Wrap(
          key: const ValueKey('calendar-year-grid'),
          spacing: 10,
          runSpacing: 10,
          children: [
            for (var month = 1; month <= 12; month++)
              SizedBox(
                width: (constraints.maxWidth - 10) / 2,
                child: Card(
                  margin: EdgeInsets.zero,
                  child: InkWell(
                    key: ValueKey('calendar-month-$month'),
                    borderRadius: BorderRadius.circular(12),
                    onTap: () => onSelect(
                      DateTime(cursor.year, month),
                      _ClubCalendarView.month,
                    ),
                    child: Padding(
                      padding: const EdgeInsets.all(14),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            MaterialLocalizations.of(
                              context,
                            ).formatMonthYear(DateTime(cursor.year, month)),
                            style: Theme.of(context).textTheme.titleSmall,
                          ),
                          const SizedBox(height: 10),
                          Row(
                            children: [
                              const Icon(Icons.event_note_outlined, size: 18),
                              const SizedBox(width: 8),
                              Text(
                                MaterialLocalizations.of(context).formatDecimal(
                                  items
                                      .where(
                                        (item) => item.overlaps(
                                          DateTime(cursor.year, month),
                                          DateTime(cursor.year, month + 1),
                                        ),
                                      )
                                      .length,
                                ),
                                style: Theme.of(context).textTheme.titleMedium,
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
          ],
        ),
      );

  List<_CalendarItem> _calendarItems() {
    final result = <_CalendarItem>[];
    for (final task in tasks) {
      final date = DateTime.tryParse(_text(task, 'due_at'));
      if (date == null) continue;
      result.add(
        _CalendarItem(
          title: _text(task, 'title'),
          date: _dateOnly(date),
          type: [
            t('clubTasks.calendar.task'),
            if (task['status'] == 'done') t('clubTasks.status.done'),
            if (_text(task, 'due_time').length >= 5)
              _text(task, 'due_time').substring(0, 5),
          ].join(' · '),
          icon: Icons.check_circle_outline,
          onTap: () => onOpenTask(task),
        ),
      );
    }
    for (final event in events) {
      final date = DateTime.tryParse(_text(event, 'start_time'));
      if (date == null) continue;
      result.add(
        _CalendarItem(
          title: _text(event, 'title'),
          date: date.toLocal(),
          end: DateTime.tryParse(_text(event, 'end_time'))?.toLocal(),
          type: t('clubTasks.calendar.event'),
          onTap: () => onOpenEvent(event),
          icon: Icons.event_available_outlined,
        ),
      );
    }
    result.sort((a, b) => a.date.compareTo(b.date));
    return result;
  }

  String _rangeLabel(BuildContext context) {
    final localizations = MaterialLocalizations.of(context);
    return switch (view) {
      _ClubCalendarView.day => localizations.formatFullDate(cursor),
      _ClubCalendarView.week =>
        '${localizations.formatShortDate(_localizedWeek(context).first)} – ${localizations.formatShortDate(_localizedWeek(context).last)}',
      _ClubCalendarView.month => localizations.formatMonthYear(cursor),
      _ClubCalendarView.year => localizations.formatYear(cursor),
    };
  }
}

class _CalendarBucket extends StatelessWidget {
  const _CalendarBucket({
    required this.title,
    required this.items,
    required this.t,
  });

  final String title;
  final List<_CalendarItem> items;
  final String Function(String key) t;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: Theme.of(context).textTheme.titleSmall),
            const SizedBox(height: 8),
            if (items.isEmpty)
              Text(t('clubTasks.calendar.empty'))
            else
              for (final item in items)
                ListTile(
                  onTap: item.onTap,
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  leading: Icon(item.icon),
                  title: Text(item.title),
                  subtitle: Text(
                    '${item.type} · ${MaterialLocalizations.of(context).formatShortDate(item.date)}',
                  ),
                ),
          ],
        ),
      ),
    );
  }
}

class _CalendarItem {
  const _CalendarItem({
    required this.title,
    required this.date,
    required this.type,
    required this.icon,
    required this.onTap,
    this.end,
  });

  final String title;
  final DateTime date;
  final String type;
  final IconData icon;
  final VoidCallback onTap;
  final DateTime? end;

  bool overlaps(DateTime start, DateTime until) =>
      date.isBefore(until) &&
      (!date.isBefore(start) || (end?.isAfter(start) ?? false));

  bool occursOn(DateTime day) =>
      overlaps(_dateOnly(day), DateTime(day.year, day.month, day.day + 1));
}

class _ClubTaskEditor extends StatefulWidget {
  final Future<bool> Function(_ClubTaskEditorResult result) onSave;

  const _ClubTaskEditor({
    required this.onSave,
    required this.visibilities,
    required this.members,
    required this.teams,
    required this.task,
    required this.t,
  });

  final List<AirmiusJson> members;
  final List<AirmiusJson> teams;
  final List<String> visibilities;
  final AirmiusJson? task;
  final String Function(String key) t;

  @override
  State<_ClubTaskEditor> createState() => _ClubTaskEditorState();
}

class _ClubTaskEditorResult {
  const _ClubTaskEditorResult({
    required this.payload,
    required this.attachments,
  });

  final AirmiusJson payload;
  final List<PlatformFile> attachments;
}

class _ChecklistDraft {
  _ChecklistDraft({String title = '', this.done = false, this.assignedTo})
    : title = TextEditingController(text: title);

  final TextEditingController title;
  bool done;
  int? assignedTo;

  AirmiusJson toJson() => <String, dynamic>{
    'title': title.text.trim(),
    'done': done,
    'assigned_to': assignedTo,
  };

  void dispose() => title.dispose();
}

class _ClubTaskEditorState extends State<_ClubTaskEditor> {
  final _formKey = GlobalKey<FormState>();
  late final TextEditingController _title;
  late final TextEditingController _description;
  late final TextEditingController _dueAt;
  late final TextEditingController _dueTime;
  late final TextEditingController _attachmentLinks;
  final List<_ChecklistDraft> _checklistItems = [];
  final List<PlatformFile> _pendingAttachments = [];
  late final String _initialDraft;
  bool _submitting = false;
  String _status = 'open';
  String _priority = 'normal';
  String _visibility = 'club';
  String _assignmentMode = 'single';
  int? _assignedTo;
  late List<int> _participantIds;
  int? _teamId;

  @override
  void initState() {
    super.initState();
    final task = widget.task;
    _title = TextEditingController(text: _text(task ?? const {}, 'title'));
    _description = TextEditingController(
      text: _text(task ?? const {}, 'description'),
    );
    _dueAt = TextEditingController(
      text: _formatTaskDateForInput(_text(task ?? const {}, 'due_at')),
    );
    final dueTime = _text(task ?? const {}, 'due_time');
    _dueTime = TextEditingController(
      text: dueTime.length == 8 ? dueTime.substring(0, 5) : dueTime,
    );
    _status = _text(task ?? const {}, 'status', fallback: 'open');
    _priority = _text(task ?? const {}, 'priority', fallback: 'normal');
    final visibility = _text(task ?? const {}, 'visibility', fallback: 'club');
    _visibility = widget.visibilities.contains(visibility)
        ? visibility
        : widget.visibilities.first;
    _assignmentMode = _text(
      task ?? const {},
      'assignment_mode',
      fallback: _intList(task?['participant_ids']).length > 1
          ? 'open_claim'
          : 'single',
    );
    _assignedTo = task?['assigned_to'] as int?;
    _participantIds = _intList(task?['participant_ids']);
    if (_assignedTo != null && !_participantIds.contains(_assignedTo)) {
      _participantIds.add(_assignedTo!);
    }
    _teamId = task?['team_id'] as int?;
    if (!widget.teams.any((team) => team['id'] == _teamId)) _teamId = null;
    _checklistItems.addAll(
      _list(task?['checklist']).map(
        (item) => _ChecklistDraft(
          title: _text(item, 'title'),
          done: item['done'] == true,
          assignedTo: item['assigned_to'] is int
              ? item['assigned_to'] as int
              : int.tryParse('${item['assigned_to'] ?? ''}'),
        ),
      ),
    );
    _attachmentLinks = TextEditingController(
      text: _list(task?['attachment_links'])
          .map((item) => _text(item, 'url'))
          .where((url) => url.isNotEmpty)
          .join('\n'),
    );
    _initialDraft = _snapshot();
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    _dueAt.dispose();
    _dueTime.dispose();
    _attachmentLinks.dispose();
    for (final item in _checklistItems) {
      item.dispose();
    }
    super.dispose();
  }

  _ClubTaskEditorResult _draft() {
    final participantIds = _participantIds.toSet().toList();
    return _ClubTaskEditorResult(
      attachments: List<PlatformFile>.unmodifiable(_pendingAttachments),
      payload: <String, dynamic>{
        'title': _title.text.trim(),
        'description': _description.text.trim(),
        'status': _status,
        'priority': _priority,
        'visibility': _visibility,
        'assigned_to': participantIds.length == 1 && _assignmentMode == 'single'
            ? participantIds.first
            : null,
        'assignment_mode': _assignmentMode,
        'team_id': _teamId,
        'due_at': _dueAt.text.trim().isEmpty
            ? null
            : _formatTaskDateForPayload(_dueAt.text),
        'due_time': _dueTime.text.trim().isEmpty
            ? null
            : _parseTaskTimeInput(_dueTime.text),
        'participant_ids': participantIds,
        'checklist': _checklistItems
            .map((item) => item.toJson())
            .where((item) => _text(item, 'title').isNotEmpty)
            .toList(),
        'attachment_links': _parseAttachmentLinks(_attachmentLinks.text),
      },
    );
  }

  String _snapshot() => jsonEncode([
    _draft().payload,
    _dueAt.text,
    _dueTime.text,
    _attachmentLinks.text,
    _checklistItems.map((item) => item.toJson()).toList(),
  ]);

  Future<void> _requestClose() async {
    if (_submitting) return;
    if (_pendingAttachments.isNotEmpty || _snapshot() != _initialDraft) {
      final discard = await showDialog<bool>(
        context: context,
        builder: (dialog) => AlertDialog(
          scrollable: true,
          title: Text(widget.t('clubTasks.editor.ask')),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(dialog, false),
              child: Text(widget.t('clubTasks.editor.keep')),
            ),
            TextButton(
              onPressed: () => Navigator.pop(dialog, true),
              child: Text(widget.t('clubTasks.editor.remove')),
            ),
          ],
        ),
      );
      if (!mounted || discard != true) return;
    }
    Navigator.pop(context);
  }

  Future<void> _submit() async {
    if (_submitting) return;
    final invalid = _title.text.trim().isEmpty
        ? 'clubTasks.required'
        : _dueAt.text.trim().isNotEmpty &&
              _parseTaskDateInput(_dueAt.text) == null
        ? 'clubTasks.invalidDate'
        : _dueTime.text.trim().isNotEmpty &&
              _parseTaskTimeInput(_dueTime.text) == null
        ? 'clubTasks.invalidTime'
        : null;
    // TabBarView can unmount fields which are more than one tab away.
    if (invalid != null) {
      DefaultTabController.of(
        _formKey.currentContext!,
      ).animateTo(invalid == 'clubTasks.required' ? 0 : 1);
      _formKey.currentState!.validate();
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(widget.t(invalid))));
      return;
    }
    if (!_formKey.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() => _submitting = true);
    try {
      final uploaded = await widget.onSave(_draft());
      if (mounted) Navigator.pop(context, uploaded);
    } catch (error) {
      if (!mounted) return;
      if (error is AirmiusApiException &&
          const [401, 403, 404].contains(error.statusCode)) {
        Navigator.pop(context);
        return;
      }
      setState(() => _submitting = false);
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            widget.task == null && submissionConfirmationMissing(error)
                ? submissionRetryHint(AirmiusScope.of(context).language)
                : error is AirmiusApiException
                ? error.statusCode == 409
                      ? widget.t('clubTasks.conflict')
                      : error.userMessage
                : widget.t('common.errorDetails'),
          ),
        ),
      );
    }
  }

  @override
  Widget build(BuildContext context) => PopScope<bool>(
    canPop: false,
    onPopInvokedWithResult: (didPop, _) {
      if (!didPop) _requestClose();
    },
    child: AbsorbPointer(absorbing: _submitting, child: _editor()),
  );

  Widget _editor() {
    return DefaultTabController(
      length: 3,
      child: Scaffold(
        appBar: AppBar(
          title: Text(
            widget.t(widget.task == null ? 'clubTasks.add' : 'clubTasks.edit'),
          ),
        ),
        body: SafeArea(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: AirmiusForm(
              key: _formKey,
              child: Column(
                children: [
                  TabBar(
                    isScrollable: true,
                    tabAlignment: TabAlignment.start,
                    tabs: [
                      Tab(text: widget.t('clubTasks.editor.basic')),
                      Tab(text: widget.t('clubTasks.editor.planning')),
                      Tab(text: widget.t('clubTasks.editor.checklist')),
                    ],
                  ),
                  const SizedBox(height: 12),
                  Expanded(
                    child: TabBarView(
                      children: [
                        _EditorTab(
                          children: [
                            TextFormField(
                              controller: _title,
                              autofocus: true,
                              maxLength: 255,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.task'),
                                prefixIcon: const Icon(
                                  Icons.edit_note_outlined,
                                ),
                              ),
                              validator: (value) =>
                                  value == null || value.trim().isEmpty
                                  ? widget.t('clubTasks.required')
                                  : null,
                            ),
                            TextFormField(
                              controller: _description,
                              minLines: 4,
                              maxLines: 8,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.description'),
                                alignLabelWithHint: true,
                                prefixIcon: const Icon(Icons.notes_outlined),
                              ),
                            ),
                          ],
                        ),
                        _EditorTab(
                          children: [
                            DropdownButtonFormField<String>(
                              initialValue: _status,
                              isExpanded: true,
                              isDense: false,
                              itemHeight: null,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.status'),
                                prefixIcon: const Icon(Icons.flag_outlined),
                              ),
                              items:
                                  [
                                        'open',
                                        'read',
                                        'in_progress',
                                        'waiting',
                                        'done',
                                      ]
                                      .map(
                                        (value) => DropdownMenuItem(
                                          value: value,
                                          child: Text(
                                            widget.t('clubTasks.status.$value'),
                                          ),
                                        ),
                                      )
                                      .toList(),
                              onChanged: (value) =>
                                  setState(() => _status = value ?? 'open'),
                            ),
                            DropdownButtonFormField<String>(
                              initialValue: _priority,
                              isExpanded: true,
                              isDense: false,
                              itemHeight: null,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.priority'),
                                prefixIcon: const Icon(Icons.priority_high),
                              ),
                              items: ['low', 'normal', 'high', 'urgent']
                                  .map(
                                    (value) => DropdownMenuItem(
                                      value: value,
                                      child: Text(
                                        widget.t('clubTasks.priority.$value'),
                                      ),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) =>
                                  setState(() => _priority = value ?? 'normal'),
                            ),
                            TextFormField(
                              controller: _dueAt,
                              keyboardType: TextInputType.number,
                              inputFormatters: [_TaskDateInputFormatter()],
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.dueDate'),
                                hintText: '15.10.2026',
                                prefixIcon: const Icon(
                                  Icons.event_available_outlined,
                                ),
                                suffixIcon: IconButton(
                                  onPressed: _pickDueDate,
                                  tooltip: widget.t('clubTasks.pickDueDate'),
                                  icon: const Icon(
                                    Icons.calendar_month_outlined,
                                  ),
                                ),
                              ),
                              validator: (value) =>
                                  _parseTaskDateInput(value ?? '') == null &&
                                      value != null &&
                                      value.trim().isNotEmpty
                                  ? widget.t('clubTasks.invalidDate')
                                  : null,
                            ),
                            TextFormField(
                              controller: _dueTime,
                              keyboardType: TextInputType.datetime,
                              inputFormatters: [_TaskTimeInputFormatter()],
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.dueTime'),
                                hintText: '14:30',
                                prefixIcon: const Icon(Icons.schedule_outlined),
                                suffixIcon: IconButton(
                                  onPressed: _pickDueTime,
                                  tooltip: widget.t('clubTasks.pickDueTime'),
                                  icon: const Icon(Icons.access_time_outlined),
                                ),
                              ),
                              validator: (value) =>
                                  _parseTaskTimeInput(value ?? '') == null &&
                                      value != null &&
                                      value.trim().isNotEmpty
                                  ? widget.t('clubTasks.invalidTime')
                                  : null,
                            ),
                            _AssigneeMultiPicker(
                              members: widget.members,
                              selectedIds: _participantIds,
                              label: widget.t('clubTasks.assignees'),
                              emptyLabel: widget.t('clubTasks.unassigned'),
                              searchLabel: widget.t('membership.search'),
                              searchHint: widget.t(
                                'membership.memberSearchHint',
                              ),
                              noResultsLabel: widget.t(
                                'membership.noSearchResults',
                              ),
                              doneLabel: widget.t('clubTasks.applySelection'),
                              clearLabel: widget.t('clubTasks.clearSelection'),
                              onChanged: (value) => setState(() {
                                _participantIds = value;
                                if (value.length > 1 &&
                                    _assignmentMode == 'single') {
                                  _assignmentMode = 'shared_all';
                                }
                                _assignedTo =
                                    _assignmentMode == 'single' &&
                                        value.length == 1
                                    ? value.first
                                    : null;
                              }),
                            ),
                            DropdownButtonFormField<String>(
                              initialValue: _assignmentMode,
                              isExpanded: true,
                              isDense: false,
                              itemHeight: null,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.assignmentMode'),
                                prefixIcon: const Icon(
                                  Icons.account_tree_outlined,
                                ),
                                helperText: widget.t(
                                  'clubTasks.assignmentMode.$_assignmentMode.help',
                                ),
                                helperMaxLines: 8,
                              ),
                              items: ['single', 'shared_all', 'open_claim']
                                  .map(
                                    (value) => DropdownMenuItem(
                                      value: value,
                                      child: Text(
                                        widget.t(
                                          'clubTasks.assignmentMode.$value',
                                        ),
                                      ),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) => setState(() {
                                _assignmentMode = value ?? 'single';
                                if (_assignmentMode == 'single' &&
                                    _participantIds.length > 1) {
                                  _participantIds = [_participantIds.first];
                                }
                                _assignedTo =
                                    _assignmentMode == 'single' &&
                                        _participantIds.length == 1
                                    ? _participantIds.first
                                    : null;
                              }),
                            ),
                            DropdownButtonFormField<int?>(
                              initialValue: _teamId,
                              isExpanded: true,
                              isDense: false,
                              itemHeight: null,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.team'),
                                prefixIcon: const Icon(Icons.groups_outlined),
                              ),
                              items: [
                                DropdownMenuItem<int?>(
                                  value: null,
                                  child: Text(widget.t('clubTasks.noTeam')),
                                ),
                                ...widget.teams.map(
                                  (team) => DropdownMenuItem<int?>(
                                    value: team['id'] as int,
                                    child: Text(_text(team, 'name')),
                                  ),
                                ),
                              ],
                              onChanged: (value) =>
                                  setState(() => _teamId = value),
                            ),
                            DropdownButtonFormField<String>(
                              initialValue: _visibility,
                              isExpanded: true,
                              isDense: false,
                              itemHeight: null,
                              decoration: InputDecoration(
                                labelText: widget.t('clubTasks.visibility'),
                                helperText: switch (_visibility) {
                                  'personal' => 'Nur für dich sichtbar.',
                                  'shared' =>
                                    'Nur für dich und zugewiesene Personen sichtbar.',
                                  'team' =>
                                    'Für das gewählte Team und die Vereinsleitung sichtbar.',
                                  'club' =>
                                    'Für alle Mitglieder dieses Vereins sichtbar.',
                                  _ => null,
                                },
                                helperMaxLines: 2,
                                prefixIcon: const Icon(
                                  Icons.visibility_outlined,
                                ),
                              ),
                              items: widget.visibilities
                                  .map(
                                    (value) => DropdownMenuItem(
                                      value: value,
                                      child: Text(
                                        widget.t('clubTasks.visibility.$value'),
                                      ),
                                    ),
                                  )
                                  .toList(),
                              onChanged: (value) => setState(
                                () => _visibility =
                                    value ?? widget.visibilities.first,
                              ),
                            ),
                          ],
                        ),
                        _EditorTab(
                          children: [
                            Text(
                              widget.t('clubTasks.checklistHelp'),
                              style: Theme.of(context).textTheme.bodySmall,
                            ),
                            if (_checklistItems.isEmpty)
                              Card(
                                child: Padding(
                                  padding: const EdgeInsets.all(14),
                                  child: Text(
                                    widget.t('clubTasks.checklistEmpty'),
                                  ),
                                ),
                              ),
                            for (
                              var index = 0;
                              index < _checklistItems.length;
                              index += 1
                            )
                              _ChecklistEditorItem(
                                item: _checklistItems[index],
                                members: widget.members,
                                t: widget.t,
                                onChanged: () => setState(() {}),
                                onDelete: () => setState(() {
                                  final removed = _checklistItems.removeAt(
                                    index,
                                  );
                                  removed.dispose();
                                }),
                              ),
                            Align(
                              alignment: AlignmentDirectional.centerStart,
                              child: OutlinedButton.icon(
                                onPressed: _addChecklistLine,
                                icon: const Icon(Icons.add_task_outlined),
                                label: Text(
                                  widget.t('clubTasks.checklistHint'),
                                ),
                              ),
                            ),
                            const Divider(height: 28),
                            Text(
                              widget.t('clubTasks.attachments'),
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                            Wrap(
                              spacing: 8,
                              runSpacing: 8,
                              children: [
                                for (final file in _pendingAttachments)
                                  InputChip(
                                    avatar: const Icon(
                                      Icons.insert_drive_file_outlined,
                                      size: 18,
                                    ),
                                    label: Text(file.name),
                                    onDeleted: () => setState(
                                      () => _pendingAttachments.remove(file),
                                    ),
                                  ),
                              ],
                            ),
                            Align(
                              alignment: AlignmentDirectional.centerStart,
                              child: OutlinedButton.icon(
                                onPressed: _pickAttachments,
                                icon: const Icon(Icons.attach_file),
                                label: Text(
                                  widget.t('clubTasks.addAttachment'),
                                ),
                              ),
                            ),
                            TextFormField(
                              controller: _attachmentLinks,
                              minLines: 3,
                              maxLines: 6,
                              keyboardType: TextInputType.url,
                              decoration: InputDecoration(
                                labelText: widget.t(
                                  'clubTasks.attachmentLinks',
                                ),
                                hintText: 'https://example.com/datei.pdf',
                                alignLabelWithHint: true,
                                prefixIcon: const Icon(Icons.link_outlined),
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        bottomNavigationBar: SafeArea(
          child: Padding(
            padding: EdgeInsets.fromLTRB(
              16,
              8,
              16,
              MediaQuery.viewInsetsOf(context).bottom + 16,
            ),
            child: Wrap(
              alignment: WrapAlignment.end,
              spacing: 12,
              runSpacing: 8,
              children: [
                TextButton(
                  onPressed: _submitting ? null : _requestClose,
                  child: Text(widget.t('common.cancel')),
                ),
                FilledButton(
                  onPressed: _submitting ? null : _submit,
                  child: _submitting
                      ? const SizedBox.square(
                          dimension: 20,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : Text(widget.t('common.save')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  void _addChecklistLine() {
    setState(() => _checklistItems.add(_ChecklistDraft()));
  }

  Future<void> _pickDueDate() async {
    final now = DateTime.now();
    final current =
        _parseTaskDateInput(_dueAt.text) ??
        DateTime(now.year, now.month, now.day);
    final picked = await showDatePicker(
      context: context,
      initialDate: current,
      firstDate: DateTime(now.year - 5),
      lastDate: DateTime(now.year + 10),
    );
    if (picked == null || !mounted) return;
    setState(() => _dueAt.text = _formatTaskDateForInputDate(picked));
  }

  Future<void> _pickDueTime() async {
    final current = _parseTaskTimeOfDay(_dueTime.text) ?? TimeOfDay.now();
    final picked = await showTimePicker(context: context, initialTime: current);
    if (picked == null || !mounted) return;
    setState(() => _dueTime.text = _formatTaskTimeOfDay(picked));
  }

  Future<void> _pickAttachments() async {
    final picked = await FilePicker.platform.pickFiles(
      allowMultiple: true,
      withData: true,
    );
    if (picked == null || picked.files.isEmpty || !mounted) return;
    setState(() => _pendingAttachments.addAll(picked.files));
  }

  List<AirmiusJson> _parseAttachmentLinks(String value) => value
      .split('\n')
      .map((line) => line.trim())
      .where((line) => line.isNotEmpty)
      .map((line) {
        final separator = line.indexOf('|');
        if (separator > 0 && separator < line.length - 1) {
          return <String, dynamic>{
            'title': line.substring(0, separator).trim(),
            'url': line.substring(separator + 1).trim(),
          };
        }

        return <String, dynamic>{'url': line};
      })
      .where((item) => _text(item, 'url').isNotEmpty)
      .toList();
}

class _ChecklistEditorItem extends StatelessWidget {
  const _ChecklistEditorItem({
    required this.item,
    required this.members,
    required this.t,
    required this.onChanged,
    required this.onDelete,
  });

  final _ChecklistDraft item;
  final List<AirmiusJson> members;
  final String Function(String key) t;
  final VoidCallback onChanged;
  final VoidCallback onDelete;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          children: [
            Row(
              children: [
                Checkbox(
                  value: item.done,
                  onChanged: (value) {
                    item.done = value ?? false;
                    onChanged();
                  },
                ),
                Expanded(
                  child: TextFormField(
                    controller: item.title,
                    decoration: InputDecoration(
                      labelText: t('clubTasks.checklistHint'),
                      prefixIcon: const Icon(Icons.task_alt_outlined),
                    ),
                  ),
                ),
                IconButton(
                  tooltip: t('common.delete'),
                  onPressed: onDelete,
                  icon: const Icon(Icons.delete_outline),
                ),
              ],
            ),
            const SizedBox(height: 10),
            DropdownButtonFormField<int?>(
              initialValue: item.assignedTo,
              isExpanded: true,
              isDense: false,
              itemHeight: null,
              decoration: InputDecoration(
                labelText: t('clubTasks.assignedTo'),
                prefixIcon: const Icon(Icons.person_outline),
              ),
              items: [
                DropdownMenuItem<int?>(
                  value: null,
                  child: Text(t('clubTasks.unassigned')),
                ),
                ...members.map(
                  (member) => DropdownMenuItem<int?>(
                    value: member['id'] as int,
                    child: Text(_text(member, 'name')),
                  ),
                ),
              ],
              onChanged: (value) {
                item.assignedTo = value;
                onChanged();
              },
            ),
          ],
        ),
      ),
    );
  }
}

class _AssigneeMultiPicker extends StatelessWidget {
  const _AssigneeMultiPicker({
    required this.members,
    required this.selectedIds,
    required this.label,
    required this.emptyLabel,
    required this.searchLabel,
    required this.searchHint,
    required this.noResultsLabel,
    required this.doneLabel,
    required this.clearLabel,
    required this.onChanged,
  });

  final List<AirmiusJson> members;
  final List<int> selectedIds;
  final String label;
  final String emptyLabel;
  final String searchLabel;
  final String searchHint;
  final String noResultsLabel;
  final String doneLabel;
  final String clearLabel;
  final ValueChanged<List<int>> onChanged;

  @override
  Widget build(BuildContext context) {
    final selected = members
        .where((member) => selectedIds.contains(member['id']))
        .map((member) => _text(member, 'name'))
        .where((name) => name.isNotEmpty)
        .toList();
    return InkWell(
      borderRadius: BorderRadius.circular(4),
      onTap: () async {
        final value = await showModalBottomSheet<List<int>>(
          context: context,
          isScrollControlled: true,
          builder: (context) => _AssigneeMultiSearchSheet(
            members: members,
            selectedIds: selectedIds,
            title: label,
            searchLabel: searchLabel,
            searchHint: searchHint,
            noResultsLabel: noResultsLabel,
            doneLabel: doneLabel,
            clearLabel: clearLabel,
          ),
        );
        if (value != null) onChanged(value);
      },
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          prefixIcon: const Icon(Icons.group_add_outlined),
          suffixIcon: const Icon(Icons.expand_more),
        ),
        child: Text(selected.isEmpty ? emptyLabel : selected.join(', ')),
      ),
    );
  }
}

class _AssigneeMultiSearchSheet extends StatefulWidget {
  const _AssigneeMultiSearchSheet({
    required this.members,
    required this.selectedIds,
    required this.title,
    required this.searchLabel,
    required this.searchHint,
    required this.noResultsLabel,
    required this.doneLabel,
    required this.clearLabel,
  });

  final List<AirmiusJson> members;
  final List<int> selectedIds;
  final String title;
  final String searchLabel;
  final String searchHint;
  final String noResultsLabel;
  final String doneLabel;
  final String clearLabel;

  @override
  State<_AssigneeMultiSearchSheet> createState() =>
      _AssigneeMultiSearchSheetState();
}

class _AssigneeMultiSearchSheetState extends State<_AssigneeMultiSearchSheet> {
  late final Set<int> _selected = widget.selectedIds.toSet();
  String _query = '';

  @override
  Widget build(BuildContext context) {
    final query = _query.trim().toLowerCase();
    final filtered = widget.members.where((member) {
      if (query.isEmpty) return true;
      return '${_text(member, 'name')} ${_text(member, 'email')}'
          .toLowerCase()
          .contains(query);
    }).toList();
    return SafeArea(
      child: Padding(
        padding: EdgeInsets.fromLTRB(
          16,
          16,
          16,
          MediaQuery.viewInsetsOf(context).bottom + 16,
        ),
        child: ConstrainedBox(
          constraints: BoxConstraints(
            maxHeight: MediaQuery.sizeOf(context).height * 0.82,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(widget.title, style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 12),
              TextField(
                autofocus: true,
                decoration: InputDecoration(
                  labelText: widget.searchLabel,
                  hintText: widget.searchHint,
                  prefixIcon: const Icon(Icons.search),
                ),
                onChanged: (value) => setState(() => _query = value),
              ),
              const SizedBox(height: 8),
              Flexible(
                child: ListView(
                  shrinkWrap: true,
                  children: [
                    if (filtered.isEmpty)
                      Padding(
                        padding: const EdgeInsets.symmetric(vertical: 24),
                        child: Text(
                          widget.noResultsLabel,
                          textAlign: TextAlign.center,
                          style: Theme.of(context).textTheme.bodyMedium,
                        ),
                      ),
                    for (final member in filtered)
                      CheckboxListTile(
                        value: _selected.contains(member['id']),
                        onChanged: (checked) {
                          final id = member['id'];
                          if (id is! int) return;
                          setState(() {
                            if (checked ?? false) {
                              _selected.add(id);
                            } else {
                              _selected.remove(id);
                            }
                          });
                        },
                        secondary: const CircleAvatar(
                          child: Icon(Icons.person_outline),
                        ),
                        title: Text(_text(member, 'name')),
                        subtitle: _text(member, 'email').isEmpty
                            ? null
                            : Text(_text(member, 'email')),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              Wrap(
                alignment: WrapAlignment.end,
                spacing: 10,
                runSpacing: 8,
                children: [
                  TextButton(
                    onPressed: () => setState(_selected.clear),
                    child: Text(widget.clearLabel),
                  ),
                  FilledButton(
                    onPressed: () =>
                        Navigator.pop(context, _selected.toList()..sort()),
                    child: Text(widget.doneLabel),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _SectionTitle extends StatelessWidget {
  const _SectionTitle(this.label);

  final String label;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: 16, bottom: 8),
    child: Text(label, style: Theme.of(context).textTheme.labelLarge),
  );
}

class _EditorTab extends StatelessWidget {
  const _EditorTab({required this.children});

  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    return SingleChildScrollView(
      child: Padding(
        padding: const EdgeInsets.only(top: 14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final child in children) ...[
              child,
              const SizedBox(height: 14),
            ],
          ],
        ),
      ),
    );
  }
}

class _TaskDateInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    final limited = digits.length > 8 ? digits.substring(0, 8) : digits;
    final buffer = StringBuffer();
    for (var index = 0; index < limited.length; index += 1) {
      if (index == 2 || index == 4) buffer.write('.');
      buffer.write(limited[index]);
    }
    final text = buffer.toString();
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}

class _TaskTimeInputFormatter extends TextInputFormatter {
  @override
  TextEditingValue formatEditUpdate(
    TextEditingValue oldValue,
    TextEditingValue newValue,
  ) {
    final digits = newValue.text.replaceAll(RegExp(r'\D'), '');
    final limited = digits.length > 4 ? digits.substring(0, 4) : digits;
    final buffer = StringBuffer();
    for (var index = 0; index < limited.length; index += 1) {
      if (index == 2) buffer.write(':');
      buffer.write(limited[index]);
    }
    final text = buffer.toString();
    return TextEditingValue(
      text: text,
      selection: TextSelection.collapsed(offset: text.length),
    );
  }
}

DateTime? _parseTaskDateInput(String value) {
  final normalized = value.trim();
  if (normalized.isEmpty) return null;
  final match = RegExp(r'^(\d{2})\.(\d{2})\.(\d{4})$').firstMatch(normalized);
  if (match != null) {
    final day = int.parse(match.group(1)!);
    final month = int.parse(match.group(2)!);
    final year = int.parse(match.group(3)!);
    final date = DateTime(year, month, day);
    return date.year == year && date.month == month && date.day == day
        ? date
        : null;
  }
  final iso = RegExp(r'^(\d{4})-(\d{2})-(\d{2})$').firstMatch(normalized);
  if (iso == null) return null;
  final year = int.parse(iso.group(1)!);
  final month = int.parse(iso.group(2)!);
  final day = int.parse(iso.group(3)!);
  final date = DateTime(year, month, day);
  return date.year == year && date.month == month && date.day == day
      ? date
      : null;
}

String _formatTaskDateForInput(String value) {
  final date = _parseTaskDateInput(value);
  return date == null ? value : _formatTaskDateForInputDate(date);
}

String _formatTaskDateForInputDate(DateTime date) =>
    '${date.day.toString().padLeft(2, '0')}.${date.month.toString().padLeft(2, '0')}.${date.year.toString().padLeft(4, '0')}';

String? _formatTaskDateForPayload(String value) {
  final date = _parseTaskDateInput(value);
  if (date == null) return null;
  return '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
}

String? _parseTaskTimeInput(String value) {
  final normalized = value.trim();
  if (normalized.isEmpty) return null;
  final match = RegExp(r'^(\d{2}):(\d{2})$').firstMatch(normalized);
  if (match == null) return null;
  final hour = int.parse(match.group(1)!);
  final minute = int.parse(match.group(2)!);
  if (hour > 23 || minute > 59) return null;
  return '${hour.toString().padLeft(2, '0')}:${minute.toString().padLeft(2, '0')}';
}

TimeOfDay? _parseTaskTimeOfDay(String value) {
  final time = _parseTaskTimeInput(value);
  if (time == null) return null;
  final parts = time.split(':');
  return TimeOfDay(hour: int.parse(parts[0]), minute: int.parse(parts[1]));
}

String _formatTaskTimeOfDay(TimeOfDay value) =>
    '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';

String _text(AirmiusJson json, String key, {String fallback = ''}) {
  final value = json[key];
  if (value == null) return fallback;
  return '$value';
}

List<AirmiusJson> _list(Object? value) {
  if (value is! List) return const [];
  return value.whereType<AirmiusJson>().toList();
}

List<int> _intList(Object? value) {
  if (value is! List) return const [];
  return value
      .map((item) => item is int ? item : int.tryParse('$item'))
      .whereType<int>()
      .toList();
}

String _checklistAssigneeName(AirmiusJson item) {
  final name = _text(item, 'assigned_name');
  if (name.isNotEmpty) return name;
  final assignedTo = _text(item, 'assigned_to');
  return assignedTo.isEmpty ? '' : '#$assignedTo';
}

DateTime _dateOnly(DateTime value) =>
    DateTime(value.year, value.month, value.day);

bool _sameDay(DateTime a, DateTime b) =>
    a.year == b.year && a.month == b.month && a.day == b.day;

DateTime _shiftCalendarMonths(DateTime cursor, int months) {
  final target = DateTime(cursor.year, cursor.month + months);
  final lastDay = DateUtils.getDaysInMonth(target.year, target.month);
  return DateTime(
    target.year,
    target.month,
    cursor.day > lastDay ? lastDay : cursor.day,
  );
}
