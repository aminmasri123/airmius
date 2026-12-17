import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/form_text_limits.dart';
import '../core/airmius_services_scope.dart';
import '../core/challenge_input.dart';
import '../core/challenge_feedback.dart';
import '../core/pending_submission.dart';
import '../widgets/draft_leave_guard.dart';
import 'badges_center_screen.dart';
import 'challenge_people_picker.dart';

String _challengeStateLabel(BuildContext context, String state) {
  String label(String de, String en, String fr, String ar) =>
      switch (AirmiusScope.of(context).language) {
        AirmiusLanguage.de => de,
        AirmiusLanguage.en => en,
        AirmiusLanguage.fr => fr,
        AirmiusLanguage.ar => ar,
      };
  return switch (state) {
    'upcoming' => label('Demnächst', 'Upcoming', 'À venir', 'قريبًا'),
    'finished' => label('Beendet', 'Finished', 'Terminé', 'منتهٍ'),
    'cancelled' => label('Abgebrochen', 'Cancelled', 'Annulé', 'ملغى'),
    'draft' => label('Entwurf', 'Draft', 'Brouillon', 'مسودة'),
    _ => label('Aktiv', 'Active', 'Actif', 'نشط'),
  };
}

class ChallengesScreen extends StatefulWidget {
  const ChallengesScreen({super.key});

  @override
  State<ChallengesScreen> createState() => _ChallengesScreenState();
}

class _ChallengesScreenState extends State<ChallengesScreen> {
  Future<AirmiusJson>? _future;
  String _filter = '';
  String _section = 'public';
  final _responding = <int>{};
  int _page = 1;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String _c(String de, String en, String fr, String ar) =>
      switch (AirmiusScope.of(context).language) {
        AirmiusLanguage.de => de,
        AirmiusLanguage.en => en,
        AirmiusLanguage.fr => fr,
        AirmiusLanguage.ar => ar,
      };

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _future ??= _loadList();
  }

  Future<AirmiusJson> _loadList() =>
      _client.challenges(status: _filter, section: _section, page: _page);

  void _reload() {
    if (!mounted) return;
    setState(() {
      _future = _loadList();
    });
  }

  void _selectSection(String section) {
    _section = section;
    _filter = '';
    _page = 1;
    _reload();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: Text(
        _c('Challenges', 'Challenges', 'Défis', 'التحديات'),
        style: const TextStyle(fontWeight: FontWeight.w900),
      ),
      actions: [
        IconButton(
          tooltip: _c('Aktualisieren', 'Refresh', 'Actualiser', 'تحديث'),
          onPressed: _reload,
          icon: const Icon(Icons.refresh),
        ),
      ],
    ),
    floatingActionButton: FloatingActionButton.extended(
      onPressed: _openCreate,
      icon: const Icon(Icons.add),
      label: Text(_c('Erstellen', 'Create', 'Créer', 'إنشاء')),
    ),
    body: FutureBuilder<AirmiusJson>(
      future: _future,
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return _ErrorState(error: snapshot.error, onRetry: _reload);
        }
        final response = snapshot.data ?? const <String, dynamic>{};
        final challenges = _maps(response['data']);
        final meta = response['meta'] is AirmiusJson
            ? response['meta'] as AirmiusJson
            : <String, dynamic>{};
        return RefreshIndicator(
          onRefresh: () async {
            _reload();
            try {
              await _future;
            } catch (_) {
              // FutureBuilder displays the error and retry action.
            }
          },
          child: ListView(
            key: ValueKey((_section, _filter, _page)),
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 100),
            children: [
              _HeroCard(
                title: _c(
                  'Gemeinsam dranbleiben',
                  'Stay consistent together',
                  'Restez motivés ensemble',
                  'استمروا معًا',
                ),
                subtitle: _c(
                  'Tägliche und wöchentliche Ziele mit Freunden, Teams und Vereinen.',
                  'Daily and weekly goals with friends, teams and clubs.',
                  'Des objectifs quotidiens et hebdomadaires entre amis, équipes et clubs.',
                  'أهداف يومية وأسبوعية مع الأصدقاء والفرق والأندية.',
                ),
              ),
              const SizedBox(height: 16),
              Wrap(
                spacing: 8,
                runSpacing: 4,
                children: [
                  for (final section in {
                    'public': _c('Öffentlich', 'Public', 'Publics', 'عامة'),
                    'mine': _c('Meine', 'Mine', 'Mes challenges', 'تحدياتي'),
                    'invited': _c(
                      'Teilnahme & Einladungen',
                      'Joined & invited',
                      'Participation et invitations',
                      'مشاركتي ودعواتي',
                    ),
                    'club_team': _c(
                      'Verein & Team',
                      'Club & team',
                      'Club et équipe',
                      'النادي والفريق',
                    ),
                  }.entries)
                    ChoiceChip(
                      selected: section.key == _section,
                      label: Text(section.value),
                      onSelected: (_) => _selectSection(section.key),
                    ),
                ],
              ),
              const SizedBox(height: 12),
              SegmentedButton<String>(
                expandedInsets: EdgeInsets.zero,
                showSelectedIcon: false,
                style: ButtonStyle(
                  visualDensity: VisualDensity.compact,
                  padding: const WidgetStatePropertyAll(
                    EdgeInsets.symmetric(horizontal: 4, vertical: 12),
                  ),
                  textStyle: const WidgetStatePropertyAll(
                    TextStyle(fontSize: 12, fontWeight: FontWeight.w800),
                  ),
                ),
                segments: [
                  ButtonSegment(
                    value: '',
                    label: Text(_c('Alle', 'All', 'Tous', 'الكل')),
                  ),
                  ButtonSegment(
                    value: 'active',
                    label: Text(_c('Aktiv', 'Active', 'Actifs', 'نشط')),
                  ),
                  ButtonSegment(
                    value: 'upcoming',
                    label: Text(
                      _c('Demnächst', 'Upcoming', 'À venir', 'قريبًا'),
                    ),
                  ),
                  ButtonSegment(
                    value: 'finished',
                    label: Text(_c('Beendet', 'Finished', 'Terminés', 'منتهٍ')),
                  ),
                  ButtonSegment(
                    value: 'draft',
                    label: Text(
                      _c('Entwürfe', 'Drafts', 'Brouillons', 'مسودات'),
                    ),
                  ),
                ],
                selected: {_filter},
                onSelectionChanged: (selected) {
                  _filter = selected.first;
                  if (_filter == 'draft') _section = 'mine';
                  _page = 1;
                  _reload();
                },
              ),
              const SizedBox(height: 16),
              if (challenges.isEmpty)
                _EmptyState(
                  text: _c(
                    'Noch keine Challenges in diesem Bereich.',
                    'No challenges in this section yet.',
                    'Aucun défi dans cette section.',
                    'لا توجد تحديات في هذا القسم.',
                  ),
                )
              else
                for (final challenge in challenges) ...[
                  _ChallengeCard(
                    challenge: challenge,
                    metricLabel: _metricLabel('${challenge['metric']}'),
                    frequencyLabel: _frequencyLabel(
                      '${challenge['frequency']}',
                    ),
                    stateLabel: _challengeStateLabel(
                      context,
                      '${challenge['state']}',
                    ),
                    onOpen: () => _openChallenge(_int(challenge['id'])),
                    onAccept:
                        _openForParticipation(challenge) &&
                            !_responding.contains(_int(challenge['id'])) &&
                            _status(challenge) == 'pending'
                        ? () => _respond(_int(challenge['id']), 'accepted')
                        : null,
                  ),
                  const SizedBox(height: 12),
                ],
              if (_page > 1 || meta['has_more'] == true)
                Wrap(
                  alignment: WrapAlignment.center,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  spacing: 12,
                  children: [
                    IconButton(
                      tooltip: _c(
                        'Vorherige Seite',
                        'Previous page',
                        'Page précédente',
                        'الصفحة السابقة',
                      ),
                      onPressed: _page <= 1
                          ? null
                          : () {
                              _page--;
                              _reload();
                            },
                      icon: const Icon(Icons.arrow_back),
                    ),
                    Text('${_c('Seite', 'Page', 'Page', 'الصفحة')} $_page'),
                    IconButton(
                      tooltip: _c(
                        'Nächste Seite',
                        'Next page',
                        'Page suivante',
                        'الصفحة التالية',
                      ),
                      onPressed: meta['has_more'] != true
                          ? null
                          : () {
                              _page++;
                              _reload();
                            },
                      icon: const Icon(Icons.arrow_forward),
                    ),
                  ],
                ),
            ],
          ),
        );
      },
    ),
  );

  Future<void> _respond(int id, String status) async {
    if (!_responding.add(id)) return;
    setState(() {});
    try {
      await _client.respondToChallenge(id, status);
      _reload();
    } catch (error) {
      _showError(error);
    } finally {
      if (mounted) setState(() => _responding.remove(id));
    }
  }

  Future<void> _openChallenge(int id) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => ChallengeDetailScreen(challengeId: id)),
    );
    if (mounted) _reload();
  }

  Future<void> _openCreate() async {
    AirmiusJson response;
    try {
      response = await _client.challenges();
    } catch (error) {
      _showError(error);
      return;
    }
    if (!mounted) return;
    final created = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) => ChallengeCreateScreen(
          client: _client,
          meta: response['meta'] is AirmiusJson
              ? response['meta'] as AirmiusJson
              : <String, dynamic>{},
        ),
      ),
    );
    if (created == true && mounted) _selectSection('mine');
  }

  String _metricLabel(String metric) => switch (metric) {
    'steps' => _c('Schritte', 'Steps', 'Pas', 'خطوات'),
    'distance_meters' => _c('Distanz', 'Distance', 'Distance', 'المسافة'),
    'duration_minutes' => _c(
      'Trainingszeit',
      'Training time',
      'Durée',
      'مدة التدريب',
    ),
    'sessions' => _c('Einheiten', 'Sessions', 'Séances', 'حصص'),
    'repetitions' => _c(
      'Wiederholungen',
      'Repetitions',
      'Répétitions',
      'تكرارات',
    ),
    'calories' => _c('Kalorien', 'Calories', 'Calories', 'سعرات'),
    _ => _c('Eigenes Ziel', 'Custom goal', 'Objectif libre', 'هدف مخصص'),
  };

  String _frequencyLabel(String frequency) => switch (frequency) {
    'weekly' => _c('Wöchentlich', 'Weekly', 'Hebdomadaire', 'أسبوعي'),
    'once' => _c('Einmalig', 'Once', 'Une fois', 'مرة واحدة'),
    _ => _c('Täglich', 'Daily', 'Quotidien', 'يومي'),
  };

  void _showError(Object error) {
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(
          challengeErrorMessage(error, AirmiusScope.of(context).language),
        ),
      ),
    );
  }
}

class ChallengeDetailScreen extends StatefulWidget {
  const ChallengeDetailScreen({super.key, required this.challengeId, this.commentId});
  final int challengeId;
  final int? commentId;

  @override
  State<ChallengeDetailScreen> createState() => _ChallengeDetailScreenState();
}

class _ChallengeDetailScreenState extends State<ChallengeDetailScreen> {
  final Map<String, TextEditingController> _values = {};
  final Set<String> _drafts = {};
  String? _selectedDay;
  final _comment = TextEditingController();
  final _targetCommentKey = GlobalKey();
  bool _targetRevealed = false;
  final _scroll = ScrollController(keepScrollOffset: false);
  bool _revealComment = false;
  final _commentAttempt = PendingSubmission();
  bool _commentUnconfirmed = false;
  Future<AirmiusJson>? _future;
  bool _busy = false;

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  String _c(String de, String en, String fr, String ar) =>
      switch (AirmiusScope.of(context).language) {
        AirmiusLanguage.de => de,
        AirmiusLanguage.en => en,
        AirmiusLanguage.fr => fr,
        AirmiusLanguage.ar => ar,
      };

  @override
  void dispose() {
    for (final controller in _values.values) {
      controller.dispose();
    }
    _comment.dispose();
    _scroll.dispose();
    super.dispose();
  }

  void _reload() {
    final expired = _values.keys
        .where((key) => !_drafts.contains(key))
        .toList();
    for (final key in expired) {
      final controller = _values.remove(key)!;
      WidgetsBinding.instance.addPostFrameCallback((_) => controller.dispose());
    }
    setState(() => _future = null);
  }

  Future<void> _openBadges() async {
    ScaffoldMessenger.of(context).hideCurrentSnackBar();
    await Navigator.of(
      context,
    ).push(MaterialPageRoute(builder: (_) => const BadgesCenterScreen()));
    if (mounted) _reload();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(_c('Challenge', 'Challenge', 'Défi', 'التحدي'))),
    body: FutureBuilder<AirmiusJson>(
      future: _future ??= _client.challenge(widget.challengeId, commentId: widget.commentId),
      builder: (context, snapshot) {
        if (snapshot.connectionState == ConnectionState.waiting) {
          return const Center(child: CircularProgressIndicator());
        }
        if (snapshot.hasError) {
          return _ErrorState(error: snapshot.error, onRetry: _reload);
        }
        final envelope = snapshot.data ?? const <String, dynamic>{};
        final challenge = envelope['data'] is AirmiusJson
            ? envelope['data'] as AirmiusJson
            : envelope;
        final participation = challenge['my_participation'] is AirmiusJson
            ? challenge['my_participation'] as AirmiusJson
            : null;
        final progress = challenge['progress'] is AirmiusJson
            ? challenge['progress'] as AirmiusJson
            : const <String, dynamic>{};
        final comments = _maps(challenge['comments']);
        if (widget.commentId != null && !_targetRevealed) {
          WidgetsBinding.instance.addPostFrameCallback((_) {
            final target = _targetCommentKey.currentContext;
            if (mounted && target != null) {
              _targetRevealed = true;
              Scrollable.ensureVisible(target, alignment: 0.5);
            }
          });
        }
        final participants = _maps(challenge['participants']);
        final checkins = _maps(challenge['my_checkins']);
        final last = DateTime.parse(challenge['checkin_today'] ?? _today());
        final first = DateTime.parse(challenge['starts_on']);
        final selected = DateTime.tryParse(_selectedDay ?? '');
        final day =
            selected == null ||
                selected.isBefore(first) ||
                selected.isAfter(last)
            ? _date(last)
            : _date(selected);
        var period = DateTime.parse(day);
        if (challenge['frequency'] == 'weekly') {
          final offset =
              (period.weekday - _int(challenge['week_start'] ?? 1)) % 7;
          period = DateTime(period.year, period.month, period.day - offset);
        }
        if (period.isBefore(first) || challenge['frequency'] == 'once') {
          period = first;
        }
        final entries = {
          for (final item in checkins)
            if (item['date'] == _date(period)) item['slot'] ?? 'anytime': item,
        };
        final leave = _c(
          'Teilnahme beenden',
          'Leave challenge',
          'Quitter le défi',
          'مغادرة التحدي',
        );
        final slots = _strings(challenge['checkin_slots']).isEmpty
            ? const ['anytime']
            : _strings(challenge['checkin_slots']);
        if (_revealComment) {
          _revealComment = false;
          WidgetsBinding.instance.addPostFrameCallback((_) {
            if (mounted && _scroll.hasClients) {
              _scroll.jumpTo(_scroll.position.maxScrollExtent);
            }
          });
        }
        return ListView(
          controller: _scroll,
          padding: const EdgeInsets.all(16),
          children: [
            Text(
              '${challenge['visibility'] == 'official' ? '🏅 Airmius · ' : ''}${challenge['title'] ?? ''}',
              style: Theme.of(
                context,
              ).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w900),
            ),
            const SizedBox(height: 8),
            Text(
              '${challenge['description'] ?? ''}',
              style: Theme.of(context).textTheme.bodyLarge,
            ),
            if (challenge['state'] != null)
              Text(
                _challengeStateLabel(context, challenge['state'].toString()),
                style: Theme.of(context).textTheme.labelLarge,
              ),
            if (challenge['can_cancel'] == true ||
                challenge['can_edit'] == true ||
                challenge['can_delete'] == true) ...[
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  if (challenge['can_edit'] == true)
                    FilledButton.tonalIcon(
                      onPressed: _busy ? null : () => _edit(challenge),
                      icon: const Icon(Icons.edit_outlined),
                      label: Text(
                        _c('Bearbeiten', 'Edit', 'Modifier', 'تعديل'),
                      ),
                    ),
                  if (challenge['can_publish'] == true)
                    FilledButton.icon(
                      onPressed: _busy
                          ? null
                          : () => _saveStatus(challenge, 'published'),
                      icon: const Icon(Icons.publish_outlined),
                      label: Text(
                        _c('Veröffentlichen', 'Publish', 'Publier', 'نشر'),
                      ),
                    ),
                  if (challenge['can_cancel'] == true &&
                      _openForParticipation(challenge))
                    OutlinedButton.icon(
                      onPressed: _busy ? null : _cancel,
                      icon: const Icon(Icons.event_busy_outlined),
                      label: Text(_cancelLabel),
                    ),
                  if (challenge['can_delete'] == true)
                    OutlinedButton.icon(
                      onPressed: _busy ? null : () => _delete(challenge),
                      icon: const Icon(Icons.delete_outline),
                      label: Text(_c('Löschen', 'Delete', 'Supprimer', 'حذف')),
                    ),
                ],
              ),
            ],
            const SizedBox(height: 16),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      '${challenge['target_value']} ${challenge['unit'] ?? ''}',
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(fontWeight: FontWeight.w900),
                    ),
                    const SizedBox(height: 8),
                    LinearProgressIndicator(
                      value: (_num(progress['percentage']) / 100).clamp(0, 1),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      '${progress['completed'] ?? 0}/${progress['total'] ?? 0} · ${progress['percentage'] ?? 0}%',
                    ),
                    TextButton.icon(
                      onPressed: _busy ? null : _openBadges,
                      icon: const Icon(Icons.workspace_premium_outlined),
                      label: Text(AirmiusScope.of(context).t('badges.title')),
                    ),
                  ],
                ),
              ),
            ),
            const SizedBox(height: 12),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Icon(
                      Icons.date_range_outlined,
                      color: Theme.of(context).colorScheme.primary,
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            _c('Zeitraum', 'Period', 'Période', 'الفترة'),
                            style: Theme.of(context).textTheme.titleMedium
                                ?.copyWith(fontWeight: FontWeight.w900),
                          ),
                          const SizedBox(height: 4),
                          Text(
                            '${_formatChallengeDate(challenge['starts_on'])} ${_c('bis', 'to', 'au', 'إلى')} ${_formatChallengeDate(challenge['ends_on'])}',
                          ),
                          const SizedBox(height: 4),
                          Text(
                            _frequencyLabel('${challenge['frequency']}'),
                            style: Theme.of(context).textTheme.bodySmall,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
            if (_openForParticipation(challenge) &&
                participation?['status'] == 'pending') ...[
              const SizedBox(height: 12),
              Row(
                children: [
                  Expanded(
                    child: FilledButton(
                      onPressed: _busy ? null : () => _respond('accepted'),
                      child: Text(_c('Annehmen', 'Accept', 'Accepter', 'قبول')),
                    ),
                  ),
                  const SizedBox(width: 8),
                  OutlinedButton(
                    onPressed: _busy ? null : () => _respond('declined'),
                    child: Text(_c('Ablehnen', 'Decline', 'Refuser', 'رفض')),
                  ),
                ],
              ),
            ] else if (challenge['can_join'] == true) ...[
              const SizedBox(height: 12),
              FilledButton(
                onPressed: _busy ? null : _join,
                child: Text(_c('Teilnehmen', 'Join', 'Participer', 'انضمام')),
              ),
            ],
            if (challenge['can_checkin'] == true) ...[
              const SizedBox(height: 16),
              OutlinedButton.icon(
                icon: const Icon(Icons.calendar_today),
                label: Text(
                  MaterialLocalizations.of(
                    context,
                  ).formatFullDate(DateTime.parse(day)),
                ),
                onPressed: _busy
                    ? null
                    : () async {
                        final picked = await showDatePicker(
                          context: context,
                          initialDate: DateTime.parse(day),
                          firstDate: first,
                          lastDate: last,
                        );
                        if (mounted && picked != null) {
                          setState(() => _selectedDay = _date(picked));
                        }
                      },
              ),
              for (final slot in slots) ...[
                _CheckinCard(
                  title: _slotLabel(slot),
                  target:
                      '${challenge['target_value']} ${challenge['unit'] ?? ''}',
                  valueLabel:
                      '${challenge['unit'] ?? _c('Wert', 'Value', 'Valeur', 'القيمة')}',
                  controller: _controllerForSlot(
                    '${_date(period)}/$slot',
                    '${entries[slot]?['value'] ?? ''}',
                  ),
                  done: entries[slot]?['completed'] == true,
                  recorded: entries[slot]?['value'] != null,
                  busy: _busy,
                  onChanged: (_) => _drafts.add('${_date(period)}/$slot'),
                  onToggle: (undo) => _checkin(_date(period), slot, !undo),
                  doneLabel: _c('Geschafft', 'Completed', 'Terminé', 'مكتمل'),
                  confirmLabel: _c('Speichern', 'Save', 'Enregistrer', 'حفظ'),
                  undoLabel: _c(
                    'Eintrag zurücksetzen',
                    'Remove confirmation',
                    'Retirer la confirmation',
                    'إزالة التأكيد',
                  ),
                ),
                const SizedBox(height: 10),
              ],
            ],
            if (participation?['status'] == 'accepted' &&
                _openForParticipation(challenge))
              TextButton(
                onPressed: _busy
                    ? null
                    : () async {
                        final confirmed = await showDialog<bool>(
                          context: context,
                          builder: (ctx) => AlertDialog(
                            title: Text(leave),
                            content: Text(
                              _c(
                                'Nur deine Teilnahme endet. Deine bisherigen Einträge bleiben erhalten.',
                                'Only your participation ends. Your entries are retained.',
                                'Seule ta participation prend fin. Tes saisies sont conservées.',
                                'ستنتهي مشاركتك فقط وستبقى سجلاتك محفوظة.',
                              ),
                            ),
                            actions: [
                              TextButton(
                                onPressed: () => Navigator.pop(ctx, false),
                                child: Text(
                                  MaterialLocalizations.of(
                                    ctx,
                                  ).cancelButtonLabel,
                                ),
                              ),
                              FilledButton(
                                onPressed: () => Navigator.pop(ctx, true),
                                child: Text(leave),
                              ),
                            ],
                          ),
                        );
                        if (mounted && confirmed == true) {
                          await _respond('declined');
                        }
                      },
                child: Text(leave),
              ),
            const SizedBox(height: 20),
            Text(
              _c('Teilnehmer', 'Participants', 'Participants', 'المشاركون'),
              style: Theme.of(
                context,
              ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w900),
            ),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final item in participants)
                  Chip(
                    label: Text(
                      '${(item['user'] as AirmiusJson?)?['name'] ?? ''} · ${_participantLabel(item['status'])}',
                    ),
                  ),
              ],
            ),
            const SizedBox(height: 20),
            Text(
              _c('Kommentare', 'Comments', 'Commentaires', 'التعليقات'),
              style: Theme.of(
                context,
              ).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w900),
            ),
            const SizedBox(height: 8),
            if (comments.isEmpty)
              Text(
                _c(
                  'Noch keine Kommentare.',
                  'No comments yet.',
                  'Aucun commentaire.',
                  'لا تعليقات بعد.',
                ),
              ),
            for (final item in comments)
              ListTile(
                key: item['id'] == widget.commentId ? _targetCommentKey : null,
                selected: item['id'] == widget.commentId,
                contentPadding: EdgeInsets.zero,
                leading: const CircleAvatar(child: Icon(Icons.person_outline)),
                title: Text(
                  '${(item['user'] as AirmiusJson?)?['name'] ?? ''}',
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
                subtitle: Text('${item['content'] ?? ''}'),
              ),
            if (challenge['can_comment'] == true)
              Column(
                children: [
                  Row(
                    children: [
                      Expanded(
                        child: TextField(
                          controller: _comment,
                          readOnly: _busy || _commentUnconfirmed,
                          maxLength: 1500,
                          decoration: InputDecoration(
                            hintText: _c(
                              'Kommentar schreiben …',
                              'Write a comment …',
                              'Écrire un commentaire…',
                              'اكتب تعليقًا…',
                            ),
                          ),
                        ),
                      ),
                      if (!_commentUnconfirmed)
                        IconButton(
                          tooltip: _c(
                            'Kommentar senden',
                            'Send comment',
                            'Envoyer le commentaire',
                            'إرسال التعليق',
                          ),
                          onPressed: _busy ? null : _sendComment,
                          icon: const Icon(Icons.send),
                        ),
                    ],
                  ),
                  if (_commentUnconfirmed)
                    _RetrySubmission(busy: _busy, retry: _sendComment),
                ],
              ),
          ],
        );
      },
    ),
  );

  Future<void> _run(
    Future<void> Function() action, {
    VoidCallback? onUnconfirmed,
  }) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      await action();
      if (mounted) {
        _reload();
        await WidgetsBinding.instance.endOfFrame;
      }
    } catch (error) {
      if (mounted) {
        if (onUnconfirmed != null && submissionConfirmationMissing(error)) {
          onUnconfirmed();
          return;
        }
        if (error is AirmiusApiException &&
            [403, 404, 422].contains(error.statusCode)) {
          _reload();
        }
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              challengeErrorMessage(error, AirmiusScope.of(context).language),
            ),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _respond(String status) => _run(() async {
    await _client.respondToChallenge(widget.challengeId, status);
  });
  Future<void> _join() => _run(() async {
    await _client.joinChallenge(widget.challengeId);
  });

  Future<void> _edit(AirmiusJson challenge) async {
    AirmiusJson response;
    try {
      response = await _client.challenges();
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              challengeErrorMessage(error, AirmiusScope.of(context).language),
            ),
          ),
        );
      }
      return;
    }
    if (!mounted) return;
    final updated = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        fullscreenDialog: true,
        builder: (_) => ChallengeCreateScreen(
          client: _client,
          meta: response['meta'] is AirmiusJson
              ? response['meta'] as AirmiusJson
              : <String, dynamic>{},
          initialChallenge: challenge,
        ),
      ),
    );
    if (updated == true && mounted) _reload();
  }

  Future<void> _saveStatus(AirmiusJson challenge, String status) => _run(
    () => _client.updateChallenge(_int(challenge['id']), {
      ..._challengePayload(challenge),
      'status': status,
    }),
  );

  String get _cancelLabel => _c(
    'Challenge abbrechen',
    'Cancel challenge',
    'Annuler le défi',
    'إلغاء التحدي',
  );

  Future<void> _cancel() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: Text(_cancelLabel),
        content: Text(
          _c(
            'Die Challenge endet für alle. Bisherige Einträge bleiben erhalten.',
            'The challenge ends for everyone. Existing entries are kept.',
            'Le défi prend fin pour tous. Les saisies sont conservées.',
            'ينتهي التحدي للجميع وتبقى السجلات السابقة.',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(ctx, false),
            child: Text(_c('Zurück', 'Back', 'Retour', 'رجوع')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(ctx, true),
            child: Text(_cancelLabel),
          ),
        ],
      ),
    );
    if (!mounted || confirmed != true) return;
    await _run(() async {
      await _client.cancelChallenge(widget.challengeId);
    });
  }

  Future<void> _delete(AirmiusJson challenge) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(
          _c(
            'Challenge löschen?',
            'Delete challenge?',
            'Supprimer le défi ?',
            'حذف التحدي؟',
          ),
        ),
        content: Text(
          _c(
            'Diese Challenge wird dauerhaft gelöscht.',
            'This challenge will be permanently deleted.',
            'Ce défi sera supprimé définitivement.',
            'سيتم حذف هذا التحدي نهائيًا.',
          ),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: Text(_c('Abbrechen', 'Cancel', 'Annuler', 'إلغاء')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: Text(_c('Löschen', 'Delete', 'Supprimer', 'حذف')),
          ),
        ],
      ),
    );
    if (confirmed != true) return;
    await _run(() async {
      await _client.deleteChallenge(_int(challenge['id']));
      if (mounted) Navigator.pop(context, true);
    });
  }

  AirmiusJson _challengePayload(AirmiusJson challenge) => {
    if (challenge['edit_version'] != null)
      'edit_version': challenge['edit_version'],
    'title': '${challenge['title'] ?? ''}',
    'description': '${challenge['description'] ?? ''}',
    'sport_id': _nullableInt(_map(challenge['sport'])['id']),
    'visibility': '${challenge['visibility'] ?? 'invite_only'}',
    'club_id': _nullableInt(_map(challenge['club'])['id']),
    'team_id': _nullableInt(_map(challenge['team'])['id']),
    'metric': '${challenge['metric'] ?? 'steps'}',
    'target_value': _num(challenge['target_value']),
    'unit': '${challenge['unit'] ?? ''}',
    'frequency': '${challenge['frequency'] ?? 'daily'}',
    'checkin_slots': _strings(challenge['checkin_slots']),
    'verification': '${challenge['verification'] ?? 'manual'}',
    'starts_on': '${challenge['starts_on'] ?? _today()}',
    'ends_on': '${challenge['ends_on'] ?? _today()}',
    'invitee_ids': _maps(challenge['participants'])
        .where((item) => '${item['status']}' == 'pending')
        .map((item) => _int(_map(item['user'])['id']))
        .where((id) => id > 0)
        .toList(),
  };

  TextEditingController _controllerForSlot(String slot, String target) =>
      _values.putIfAbsent(slot, () => TextEditingController(text: target));

  String _slotLabel(String slot) => switch (slot) {
    'morning' => _c('Morgens', 'Morning', 'Matin', 'صباحًا'),
    'midday' => _c('Mittags', 'Midday', 'Midi', 'ظهرًا'),
    'evening' => _c('Abends', 'Evening', 'Soir', 'مساءً'),
    _ => _c('Ziel', 'Goal', 'Objectif', 'الهدف'),
  };

  String _frequencyLabel(String frequency) => switch (frequency) {
    'weekly' => _c('Wöchentlich', 'Weekly', 'Hebdomadaire', 'أسبوعي'),
    'once' => _c('Einmalig', 'Once', 'Une fois', 'مرة واحدة'),
    _ => _c('Täglich', 'Daily', 'Quotidien', 'يومي'),
  };

  String _participantLabel(dynamic status) => switch (status) {
    'accepted' => _c('Dabei', 'Joined', 'Inscrit', 'مشارك'),
    'pending' => _c('Eingeladen', 'Invited', 'Invité', 'مدعو'),
    'declined' => _c('Abgelehnt', 'Declined', 'Refusé', 'مرفوض'),
    _ => _c('Unbekannt', 'Unknown', 'Inconnu', 'غير معروف'),
  };

  Future<void> _checkin(String day, String slot, bool completed) async {
    final parsed = parseChallengeValue(
      _controllerForSlot('$day/$slot', '').text,
    );
    if (completed && parsed == null) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            _c(
              'Gib eine Zahl von 0 bis 999999999 mit höchstens zwei Nachkommastellen ein.',
              'Enter a number between 0 and 999999999 with up to two decimal places.',
              'Saisis un nombre entre 0 et 999999999 avec deux décimales au maximum.',
              'أدخل رقمًا بين 0 و999999999 بمنزلتين عشريتين على الأكثر.',
            ),
          ),
        ),
      );
      return;
    }
    await _run(() async {
      await _client.checkInChallenge(
        widget.challengeId,
        day,
        completed: completed,
        value: completed ? parsed : null,
        slot: slot,
      );
      _drafts.remove('$day/$slot');
    });
  }

  Future<void> _sendComment() async {
    final content = _comment.text.trim();
    if (content.isEmpty || _busy) return;
    FocusScope.of(context).unfocus();
    _commentUnconfirmed = false;
    await _run(
      () async {
        await _client.addChallengeComment(
          widget.challengeId,
          content,
          idempotencyKey: _commentAttempt.forPayload({'content': content}),
        );
        _commentAttempt.clear();
        if (mounted) {
          _comment.clear();
          _revealComment = true;
        }
      },
      onUnconfirmed: () {
        _commentUnconfirmed = true;
        _revealComment = true;
      },
    );
  }
}

class _RetrySubmission extends StatelessWidget {
  const _RetrySubmission({required this.busy, required this.retry});
  final bool busy;
  final VoidCallback retry;

  @override
  Widget build(BuildContext context) {
    final language = AirmiusScope.of(context).language;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Semantics(liveRegion: true, child: Text(submissionRetryHint(language))),
        const SizedBox(height: 8),
        FilledButton.icon(
          onPressed: busy ? null : retry,
          icon: const Icon(Icons.refresh),
          label: Text(challengeRetryLabel(language)),
        ),
      ],
    );
  }
}

class ChallengeCreateScreen extends StatefulWidget {
  const ChallengeCreateScreen({
    super.key,
    required this.client,
    required this.meta,
    this.initialChallenge,
  });
  final AirmiusApiClient client;
  final AirmiusJson meta;
  final AirmiusJson? initialChallenge;

  @override
  State<ChallengeCreateScreen> createState() => _ChallengeCreateScreenState();
}

class _ChallengeCreateScreenState extends State<ChallengeCreateScreen> {
  String _text(TextEditingController field) => trimFormText(field.text);

  String? _lengthError(TextEditingController field, int limit) {
    if (_text(field).runes.length <= limit) return null;
    return textLimitMessage(AirmiusScope.of(context).language, limit);
  }

  final _title = TextEditingController();
  final _description = TextEditingController();
  final _target = TextEditingController(text: '10000');
  final _unit = TextEditingController();
  bool _unitInitialized = false;
  String _visibility = 'invite_only';
  final _createAttempt = PendingSubmission();
  String? _unconfirmedStatus;
  String _metric = 'steps';
  String _frequency = 'daily';
  final Set<String> _checkinSlots = {'anytime'};
  int? _sportId;
  int? _clubId;
  int? _teamId;
  final Set<int> _invitees = {};
  DateTime _start = DateTime.now();
  DateTime _end = DateTime.now().add(const Duration(days: 29));
  bool _busy = false;
  bool get _editing => widget.initialChallenge != null;

  String _c(String de, String en, String fr, String ar) =>
      switch (AirmiusScope.of(context).language) {
        AirmiusLanguage.de => de,
        AirmiusLanguage.en => en,
        AirmiusLanguage.fr => fr,
        AirmiusLanguage.ar => ar,
      };

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_unitInitialized && !_editing) _unit.text = _metricLabel('steps');
    _unitInitialized = true;
  }

  @override
  void initState() {
    super.initState();
    final challenge = widget.initialChallenge;
    if (challenge == null) return;
    _title.text = '${challenge['title'] ?? ''}';
    _description.text = '${challenge['description'] ?? ''}';
    _target.text = '${challenge['target_value'] ?? '1'}';
    _unit.text = '${challenge['unit'] ?? ''}';
    _visibility = '${challenge['visibility'] ?? 'invite_only'}';
    _metric = '${challenge['metric'] ?? 'steps'}';
    _frequency = '${challenge['frequency'] ?? 'daily'}';
    _sportId = _nullableInt(
      challenge['sport_id'] ?? _map(challenge['sport'])['id'],
    );
    _clubId = _nullableInt(
      challenge['club_id'] ?? _map(challenge['club'])['id'],
    );
    _teamId = _nullableInt(
      challenge['team_id'] ?? _map(challenge['team'])['id'],
    );
    _start = DateTime.tryParse('${challenge['starts_on'] ?? ''}') ?? _start;
    _end = DateTime.tryParse('${challenge['ends_on'] ?? ''}') ?? _end;
    _checkinSlots
      ..clear()
      ..addAll(_strings(challenge['checkin_slots']));
    if (_checkinSlots.isEmpty) _checkinSlots.add('anytime');
    _invitees.addAll(
      _maps(challenge['participants'])
          .where((item) => '${item['status']}' == 'pending')
          .map((item) => _int(_map(item['user'])['id']))
          .where((id) => id > 0),
    );
  }

  @override
  void dispose() {
    _title.dispose();
    _description.dispose();
    _target.dispose();
    _unit.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final sports = _maps(widget.meta['sports']);
    final friends = _maps(widget.meta['people']).isNotEmpty
        ? _maps(widget.meta['people'])
        : _maps(widget.meta['friends']);
    final clubs = _maps(
      widget.meta['clubs'],
    ).where((item) => item['can_create'] == true).toList();
    final teams = _maps(
      widget.meta['teams'],
    ).where((item) => item['can_create'] == true).toList();
    final visibilities = <String>[
      'invite_only',
      if (clubs.isNotEmpty) 'club',
      if (teams.isNotEmpty) 'team',
      if (widget.meta['can_create_public'] == true) 'public',
      if (widget.meta['can_create_official'] == true) 'official',
    ];
    final dates = [
      _DateTile(
        label: _c('Start', 'Start', 'Début', 'البدء'),
        date: _start,
        onTap: () => _pickDate(true),
      ),
      _DateTile(
        label: _c('Ende', 'End', 'Fin', 'النهاية'),
        date: _end,
        onTap: () => _pickDate(false),
      ),
    ];
    final editor = ListView(
      padding: const EdgeInsets.all(16),
      children: [
        TextField(
          controller: _title,
          onChanged: (_) => setState(() {}),
          decoration: InputDecoration(
            errorText: _lengthError(_title, 140),
            errorMaxLines: 3,
            counterText: '${_text(_title).runes.length}/140',
            labelText: _c('Titel', 'Title', 'Titre', 'العنوان'),
            hintText: _c(
              '30 Tage – 10.000 Schritte',
              '30 days – 10,000 steps',
              '30 jours – 10 000 pas',
              '30 يومًا – 10000 خطوة',
            ),
          ),
        ),
        TextField(
          controller: _description,
          onChanged: (_) => setState(() {}),
          maxLines: 3,
          decoration: InputDecoration(
            errorText: _lengthError(_description, 3000),
            errorMaxLines: 3,
            counterText: '${_text(_description).runes.length}/3000',
            labelText: _c(
              'Beschreibung',
              'Description',
              'Description',
              'الوصف',
            ),
          ),
        ),
        DropdownButtonFormField<String>(
          initialValue: _visibility,
          isExpanded: true,
          decoration: InputDecoration(
            labelText: _c('Sichtbarkeit', 'Visibility', 'Visibilité', 'الظهور'),
          ),
          items: [
            for (final item in visibilities)
              DropdownMenuItem(
                value: item,
                child: Text(_visibilityLabel(item)),
              ),
          ],
          onChanged: (value) =>
              setState(() => _visibility = value ?? _visibility),
        ),
        const SizedBox(height: 12),

        DropdownButtonFormField<int?>(
          initialValue: _sportId,
          isExpanded: true,
          itemHeight: null,
          decoration: InputDecoration(
            labelText: _c('Sportart', 'Sport', 'Sport', 'الرياضة'),
          ),
          items: [
            DropdownMenuItem(
              value: null,
              child: Text(
                _c(
                  'Sportübergreifend',
                  'All sports',
                  'Tous sports',
                  'كل الرياضات',
                ),
              ),
            ),
            for (final item in sports)
              DropdownMenuItem(
                value: _int(item['id']),
                child: Text(
                  '${item['name']}',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ),
          ],
          onChanged: (value) => setState(() => _sportId = value),
        ),
        if (_visibility == 'club') ...[
          const SizedBox(height: 12),
          DropdownButtonFormField<int>(
            initialValue: _clubId,
            isExpanded: true,
            itemHeight: null,
            decoration: InputDecoration(
              labelText: _c('Verein', 'Club', 'Club', 'النادي'),
            ),
            items: [
              for (final item in clubs)
                DropdownMenuItem(
                  value: _int(item['id']),
                  child: Text(
                    '${item['name']}',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
            ],
            onChanged: (value) => setState(() => _clubId = value),
          ),
        ],
        if (_visibility == 'team') ...[
          const SizedBox(height: 12),
          DropdownButtonFormField<int>(
            initialValue: _teamId,
            isExpanded: true,
            itemHeight: null,
            decoration: InputDecoration(
              labelText: _c('Team', 'Team', 'Équipe', 'الفريق'),
            ),
            items: [
              for (final item in teams)
                DropdownMenuItem(
                  value: _int(item['id']),
                  child: Text(
                    '${item['name']}',
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
            ],
            onChanged: (value) => setState(() => _teamId = value),
          ),
        ],
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          initialValue: _metric,
          isExpanded: true,
          itemHeight: null,
          decoration: InputDecoration(
            labelText: _c(
              'Zieltyp',
              'Goal type',
              'Type d’objectif',
              'نوع الهدف',
            ),
          ),
          items: [
            for (final item in [
              'steps',
              'distance_meters',
              'duration_minutes',
              'sessions',
              'repetitions',
              'calories',
              'custom',
            ])
              DropdownMenuItem(value: item, child: Text(_metricLabel(item))),
          ],
          onChanged: (value) {
            if (value == null) return;
            setState(() {
              _metric = value;
              final defaults = {
                'steps': ['10000', _metricLabel('steps')],
                'distance_meters': ['5000', 'm'],
                'duration_minutes': [
                  '30',
                  _c('Minuten', 'Minutes', 'Minutes', 'دقائق'),
                ],
                'sessions': ['1', _metricLabel('sessions')],
                'repetitions': ['50', _metricLabel('repetitions')],
                'calories': ['500', 'kcal'],
                'custom': ['1', ''],
              };
              _target.text = defaults[value]![0];
              _unit.text = defaults[value]![1];
            });
          },
        ),
        const SizedBox(height: 12),
        Row(
          children: [
            Expanded(
              child: TextField(
                controller: _target,
                keyboardType: const TextInputType.numberWithOptions(
                  decimal: true,
                ),
                decoration: InputDecoration(
                  labelText: _c(
                    'Zielwert',
                    'Target',
                    'Objectif',
                    'القيمة المستهدفة',
                  ),
                ),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: TextField(
                controller: _unit,
                onChanged: (_) => setState(() {}),
                decoration: InputDecoration(
                  errorText: _lengthError(_unit, 24),
                  errorMaxLines: 5,
                  labelText: _c('Einheit', 'Unit', 'Unité', 'الوحدة'),
                ),
              ),
            ),
          ],
        ),
        const SizedBox(height: 12),
        DropdownButtonFormField<String>(
          initialValue: _frequency,
          isExpanded: true,
          itemHeight: null,
          decoration: InputDecoration(
            labelText: _c('Rhythmus', 'Frequency', 'Fréquence', 'التكرار'),
          ),
          items: [
            DropdownMenuItem(
              value: 'daily',
              child: Text(_c('Täglich', 'Daily', 'Quotidien', 'يومي')),
            ),
            DropdownMenuItem(
              value: 'weekly',
              child: Text(
                _c('Wöchentlich', 'Weekly', 'Hebdomadaire', 'أسبوعي'),
              ),
            ),
            DropdownMenuItem(
              value: 'once',
              child: Text(_c('Einmalig', 'Once', 'Une fois', 'مرة واحدة')),
            ),
          ],
          onChanged: (value) =>
              setState(() => _frequency = value ?? _frequency),
        ),
        if (_frequency == 'daily') ...[
          const SizedBox(height: 16),
          Text(
            _c(
              'Bestätigungen pro Tag',
              'Confirmations per day',
              'Confirmations par jour',
              'التأكيدات اليومية',
            ),
            style: const TextStyle(fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 4),
          Text(
            _c(
              'Wähle mehrere Tagesabschnitte, wenn das Ziel jedes Mal bestätigt werden soll.',
              'Select multiple times of day when the goal must be confirmed each time.',
              'Sélectionnez plusieurs moments si l’objectif doit être confirmé à chaque fois.',
              'اختر عدة أوقات إذا كان يجب تأكيد الهدف في كل مرة.',
            ),
          ),
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            children: [
              for (final slot in ['anytime', 'morning', 'midday', 'evening'])
                FilterChip(
                  label: Text(_slotLabel(slot)),
                  selected: _checkinSlots.contains(slot),
                  onSelected: (selected) => _toggleSlot(slot, selected),
                ),
            ],
          ),
        ],
        const SizedBox(height: 12),
        if (MediaQuery.sizeOf(context).width < 500 ||
            MediaQuery.textScalerOf(context).scale(14) > 18) ...[
          dates.first,
          const SizedBox(height: 8),
          dates.last,
        ] else
          Row(
            children: [
              Expanded(child: dates.first),
              const SizedBox(width: 12),
              Expanded(child: dates.last),
            ],
          ),
        if (friends.isNotEmpty) ...[
          const SizedBox(height: 20),
          Text(
            _c(
              'Personen einladen',
              'Invite people',
              'Inviter des personnes',
              'دعوة أشخاص',
            ),
            style: const TextStyle(fontWeight: FontWeight.w900),
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            icon: const Icon(Icons.person_add_alt_1_outlined),
            label: Text(
              '${_c('Personen auswählen', 'Choose people', 'Choisir des personnes', 'اختيار الأشخاص')} (${_invitees.length})',
            ),
            onPressed: _busy
                ? null
                : () async {
                    final selected = await Navigator.of(context).push<Set<int>>(
                      MaterialPageRoute(
                        builder: (_) => ChallengePeoplePicker(
                          people: friends,
                          selected: _invitees,
                          copy: _c,
                        ),
                      ),
                    );
                    if (selected == null || !mounted) return;
                    setState(() {
                      _invitees.clear();
                      _invitees.addAll(selected);
                    });
                  },
          ),
          if (_invitees.isNotEmpty)
            Text(
              friends
                      .where((person) => _invitees.contains(_int(person['id'])))
                      .take(3)
                      .map((person) => '${person['name']}')
                      .join(', ') +
                  (_invitees.length > 3 ? ' … (+${_invitees.length - 3})' : ''),
            ),
        ],
        const SizedBox(height: 24),
        Text(
          _c(
            'Entwürfe sind nur für dich sichtbar. Einladungen gehen erst beim Veröffentlichen raus.',
            'Only you can see drafts. Invitations are sent when you publish.',
            'Toi seul peux voir tes brouillons. Les invitations sont envoyées à la publication.',
            'أنت وحدك ترى المسودات. تُرسل الدعوات عند النشر.',
          ),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        const SizedBox(height: 8),
        FilledButton.icon(
          onPressed: _busy ? null : () => _submit('published'),
          icon: const Icon(Icons.flag_outlined),
          label: Text(_c('Veröffentlichen', 'Publish', 'Publier', 'نشر')),
        ),
        const SizedBox(height: 8),
        OutlinedButton.icon(
          onPressed: _busy ? null : () => _submit('draft'),
          icon: const Icon(Icons.edit_note_outlined),
          label: Text(
            _c(
              'Als Entwurf speichern',
              'Save as draft',
              'Enregistrer comme brouillon',
              'حفظ كمسودة',
            ),
          ),
        ),
        if (_busy) const LinearProgressIndicator(),
      ],
    );
    final page = Scaffold(
      appBar: AppBar(
        title: Text(
          _editing
              ? _c(
                  'Challenge bearbeiten',
                  'Edit challenge',
                  'Modifier le défi',
                  'تعديل التحدي',
                )
              : _c(
                  'Challenge erstellen',
                  'Create challenge',
                  'Créer un défi',
                  'إنشاء تحدٍ',
                ),
        ),
      ),
      body: _unconfirmedStatus != null
          ? ListView(
              padding: const EdgeInsets.all(16),
              children: [
                Text(
                  _title.text.trim(),
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 12),
                Text(
                  _unconfirmedStatus == 'draft'
                      ? _c('Entwurf', 'Draft', 'Brouillon', 'مسودة')
                      : _c('Veröffentlichen', 'Publish', 'Publier', 'نشر'),
                ),
                const SizedBox(height: 12),
                _RetrySubmission(
                  busy: _busy,
                  retry: () => _submit(_unconfirmedStatus!),
                ),
              ],
            )
          : AbsorbPointer(absorbing: _busy, child: editor),
    );
    return DraftLeaveGuard(
      busy: _busy,
      fields: [_title, _description, _target, _unit],
      options: (
        _visibility,
        _metric,
        _frequency,
        _sportId,
        _clubId,
        _teamId,
        _start,
        _end,
        (_checkinSlots.toList()..sort()).join(','),
        (_invitees.toList()..sort()).join(','),
      ),
      child: page,
    );
  }

  Future<void> _pickDate(bool start) async {
    final initial = start ? _start : _end;
    final earliest = DateTime.now().subtract(const Duration(days: 1));
    final latest = DateTime.now().add(const Duration(days: 730));
    final selected = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: initial.isBefore(earliest) ? initial : earliest,
      lastDate: initial.isAfter(latest) ? initial : latest,
    );
    if (selected == null) return;
    setState(() {
      if (start) {
        _start = selected;
        if (_end.isBefore(_start)) _end = _start;
      } else {
        _end = selected;
      }
    });
  }

  Future<void> _submit(String status) async {
    if (_busy) return;
    FocusScope.of(context).unfocus();
    final message =
        _lengthError(_title, 140) ??
        _lengthError(_description, 3000) ??
        _lengthError(_unit, 24);
    if (message != null) {
      ScaffoldMessenger.of(
        context,
      ).showSnackBar(SnackBar(content: Text(message)));
      return;
    }
    final target = parseChallengeValue(_target.text);
    if (target == null || target <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            _c(
              'Gib ein Ziel von 0,01 bis 999999999 mit höchstens zwei Nachkommastellen ein.',
              'Enter a goal between 0.01 and 999999999 with up to two decimal places.',
              'Saisis un objectif de 0,01 à 999999999 avec deux décimales au maximum.',
              'أدخل هدفًا بين ٠٫٠١ و٩٩٩٩٩٩٩٩٩ بمنزلتين عشريتين على الأكثر.',
            ),
          ),
        ),
      );
      return;
    }
    if (_text(_title).isEmpty ||
        (_visibility == 'club' && _clubId == null) ||
        (_visibility == 'team' && _teamId == null)) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(
          content: Text(
            _c(
              'Bitte fülle alle Pflichtfelder aus.',
              'Please complete all required fields.',
              'Veuillez remplir les champs requis.',
              'يرجى إكمال الحقول المطلوبة.',
            ),
          ),
        ),
      );
      return;
    }
    setState(() => _busy = true);
    try {
      final payload = {
        if (widget.initialChallenge?['edit_version'] != null)
          'edit_version': widget.initialChallenge?['edit_version'],
        'title': _text(_title),
        'description': _text(_description),
        'sport_id': _sportId,
        'visibility': _visibility,
        'club_id': _visibility == 'club' ? _clubId : null,
        'team_id': _visibility == 'team' ? _teamId : null,
        'metric': _metric,
        'target_value': target,
        'unit': _text(_unit),
        'frequency': _frequency,
        'checkin_slots': _frequency == 'daily'
            ? _checkinSlots.toList()
            : ['anytime'],
        'verification': 'manual',
        'status': status,
        'starts_on': _date(_start),
        'ends_on': _date(_end),
        'invitee_ids': _invitees.toList(),
      };
      if (_editing) {
        await widget.client.updateChallenge(
          _int(widget.initialChallenge?['id']),
          payload,
        );
      } else {
        await widget.client.createChallenge(
          payload,
          idempotencyKey: _createAttempt.forPayload(payload),
        );
      }
      if (mounted) Navigator.pop(context, true);
    } catch (error) {
      if (mounted) {
        _unconfirmedStatus = !_editing && submissionConfirmationMissing(error)
            ? status
            : null;
        if (_unconfirmedStatus != null) return;
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(
            content: Text(
              challengeErrorMessage(error, AirmiusScope.of(context).language),
            ),
          ),
        );
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  void _toggleSlot(String slot, bool selected) {
    setState(() {
      if (slot == 'anytime' && selected) {
        _checkinSlots
          ..clear()
          ..add('anytime');
        return;
      }
      _checkinSlots.remove('anytime');
      if (selected) {
        _checkinSlots.add(slot);
      } else {
        _checkinSlots.remove(slot);
      }
      if (_checkinSlots.isEmpty) _checkinSlots.add('anytime');
    });
  }

  String _slotLabel(String slot) => switch (slot) {
    'morning' => _c('Morgens', 'Morning', 'Matin', 'صباحًا'),
    'midday' => _c('Mittags', 'Midday', 'Midi', 'ظهرًا'),
    'evening' => _c('Abends', 'Evening', 'Soir', 'مساءً'),
    _ => _c('Einmal täglich', 'Once daily', 'Une fois par jour', 'مرة يوميًا'),
  };

  String _visibilityLabel(String item) => switch (item) {
    'official' => _c(
      'Offizielle Airmius-Challenge',
      'Official Airmius challenge',
      'Défi officiel Airmius',
      'تحدي Airmius الرسمي',
    ),
    'public' => _c('Öffentlich', 'Public', 'Public', 'عام'),
    'club' => _c('Verein', 'Club', 'Club', 'نادي'),
    'team' => _c('Team', 'Team', 'Équipe', 'فريق'),
    _ => _c(
      'Privat / Einladungen',
      'Private / invites',
      'Privé / invitations',
      'خاص / دعوات',
    ),
  };
  String _metricLabel(String item) => switch (item) {
    'steps' => _c('Schritte', 'Steps', 'Pas', 'خطوات'),
    'distance_meters' => _c('Distanz', 'Distance', 'Distance', 'المسافة'),
    'duration_minutes' => _c(
      'Trainingszeit',
      'Training time',
      'Durée',
      'مدة التدريب',
    ),
    'sessions' => _c('Einheiten', 'Sessions', 'Séances', 'حصص'),
    'repetitions' => _c(
      'Wiederholungen',
      'Repetitions',
      'Répétitions',
      'تكرارات',
    ),
    'calories' => _c('Kalorien', 'Calories', 'Calories', 'سعرات'),
    _ => _c('Eigenes Ziel', 'Custom goal', 'Objectif libre', 'هدف مخصص'),
  };
}

class _ChallengeCard extends StatelessWidget {
  const _ChallengeCard({
    required this.challenge,
    required this.metricLabel,
    required this.frequencyLabel,
    required this.stateLabel,
    required this.onOpen,
    this.onAccept,
  });
  final AirmiusJson challenge;
  final String metricLabel;
  final String frequencyLabel;
  final String stateLabel;
  final VoidCallback onOpen;
  final VoidCallback? onAccept;

  @override
  Widget build(BuildContext context) {
    final progress = challenge['progress'] is AirmiusJson
        ? challenge['progress'] as AirmiusJson
        : const <String, dynamic>{};
    return Card(
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onOpen,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      '${challenge['visibility'] == 'official' ? '🏅 Airmius · ' : ''}${challenge['title'] ?? ''}',
                      style: Theme.of(context).textTheme.titleLarge?.copyWith(
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                  Chip(label: Text(stateLabel)),
                ],
              ),
              if ('${challenge['description'] ?? ''}'.isNotEmpty) ...[
                const SizedBox(height: 6),
                Text(
                  '${challenge['description']}',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
              ],
              const SizedBox(height: 12),
              Text(
                '${challenge['target_value']} ${challenge['unit'] ?? ''}',
                style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w900,
                  color: Theme.of(context).colorScheme.primary,
                ),
              ),
              Text('$metricLabel · $frequencyLabel'),
              if (_status(challenge) == 'accepted') ...[
                const SizedBox(height: 12),
                LinearProgressIndicator(
                  value: (_num(progress['percentage']) / 100).clamp(0, 1),
                ),
                const SizedBox(height: 5),
                Text(
                  '${progress['completed'] ?? 0}/${progress['total'] ?? 0} · ${progress['percentage'] ?? 0}%',
                ),
              ],
              if (onAccept != null) ...[
                const SizedBox(height: 12),
                FilledButton.icon(
                  onPressed: onAccept,
                  icon: const Icon(Icons.check),
                  label: const Text('Annehmen'),
                ),
              ],
            ],
          ),
        ),
      ),
    );
  }
}

class _HeroCard extends StatelessWidget {
  const _HeroCard({required this.title, required this.subtitle});
  final String title;
  final String subtitle;
  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: BoxDecoration(
      gradient: LinearGradient(
        colors: [
          Theme.of(context).colorScheme.primaryContainer,
          Theme.of(context).colorScheme.surface,
        ],
      ),
      borderRadius: BorderRadius.circular(24),
    ),
    child: Padding(
      padding: const EdgeInsets.all(22),
      child: Row(
        children: [
          Icon(
            Icons.flag_circle,
            size: 48,
            color: Theme.of(context).colorScheme.primary,
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  title,
                  style: Theme.of(
                    context,
                  ).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w900),
                ),
                const SizedBox(height: 5),
                Text(subtitle),
              ],
            ),
          ),
        ],
      ),
    ),
  );
}

class _DateTile extends StatelessWidget {
  const _DateTile({
    required this.label,
    required this.date,
    required this.onTap,
  });
  final String label;
  final DateTime date;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => ListTile(
    onTap: onTap,
    shape: RoundedRectangleBorder(
      side: BorderSide(color: Theme.of(context).dividerColor),
      borderRadius: BorderRadius.circular(12),
    ),
    title: Text(label),
    subtitle: Text(_date(date)),
    trailing: const Icon(Icons.calendar_month),
  );
}

class _CheckinCard extends StatelessWidget {
  const _CheckinCard({
    required this.onChanged,
    required this.title,
    required this.target,
    required this.valueLabel,
    required this.controller,
    required this.done,
    required this.recorded,
    required this.busy,
    required this.onToggle,
    required this.doneLabel,
    required this.confirmLabel,
    required this.undoLabel,
  });

  final String title;
  final String target;
  final String valueLabel;
  final TextEditingController controller;
  final bool recorded;
  final bool done;
  final bool busy;
  final ValueChanged<bool> onToggle;
  final ValueChanged<String> onChanged;
  final String doneLabel;
  final String confirmLabel;
  final String undoLabel;

  @override
  Widget build(BuildContext context) => Card(
    color: done ? Theme.of(context).colorScheme.primaryContainer : null,
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Icon(done ? Icons.check_circle : Icons.schedule),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  done ? '$title · $doneLabel' : title,
                  style: const TextStyle(fontWeight: FontWeight.w900),
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Text(target),
          const SizedBox(height: 10),
          TextField(
            controller: controller,
            onChanged: onChanged,
            enabled: !busy,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: InputDecoration(labelText: valueLabel),
          ),
          const SizedBox(height: 10),
          FilledButton.icon(
            onPressed: busy ? null : () => onToggle(false),
            icon: Icon(Icons.save_outlined),
            label: Text(confirmLabel),
          ),
          if (done || recorded)
            TextButton(
              onPressed: busy ? null : () => onToggle(true),
              child: Text(undoLabel),
            ),
        ],
      ),
    ),
  );
}

class _EmptyState extends StatelessWidget {
  const _EmptyState({required this.text});
  final String text;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.all(40),
    child: Column(
      children: [
        Icon(
          Icons.flag_outlined,
          size: 52,
          color: Theme.of(context).colorScheme.primary,
        ),
        const SizedBox(height: 12),
        Text(text, textAlign: TextAlign.center),
      ],
    ),
  );
}

class _ErrorState extends StatelessWidget {
  const _ErrorState({required this.error, required this.onRetry});
  final Object? error;
  final VoidCallback onRetry;
  @override
  Widget build(BuildContext context) => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.error_outline, size: 48),
          const SizedBox(height: 12),
          Text(
            challengeErrorMessage(error, AirmiusScope.of(context).language),
            textAlign: TextAlign.center,
          ),
          const SizedBox(height: 12),
          FilledButton(
            onPressed: onRetry,
            child: Text(challengeRetryLabel(AirmiusScope.of(context).language)),
          ),
        ],
      ),
    ),
  );
}

List<AirmiusJson> _maps(dynamic value) => value is List
    ? value
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList()
    : const [];
Map<String, dynamic> _map(dynamic value) =>
    value is Map ? Map<String, dynamic>.from(value) : const {};
List<String> _strings(dynamic value) =>
    value is List ? value.whereType<String>().toList() : const [];
int _int(dynamic value) =>
    value is num ? value.toInt() : int.tryParse('$value') ?? 0;
int? _nullableInt(dynamic value) {
  if (value == null) return null;
  final parsed = _int(value);
  return parsed == 0 ? null : parsed;
}

double _num(dynamic value) =>
    value is num ? value.toDouble() : double.tryParse('$value') ?? 0;
bool _openForParticipation(AirmiusJson challenge) =>
    challenge['state'] == 'active' || challenge['state'] == 'upcoming';

String _status(AirmiusJson challenge) =>
    challenge['my_participation'] is AirmiusJson
    ? '${(challenge['my_participation'] as AirmiusJson)['status'] ?? ''}'
    : '';
String _today() => _date(DateTime.now());
String _date(DateTime date) =>
    '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';
String _formatChallengeDate(dynamic value) {
  final parsed = DateTime.tryParse('$value');
  if (parsed == null) return '$value';
  return '${parsed.day.toString().padLeft(2, '0')}.${parsed.month.toString().padLeft(2, '0')}.${parsed.year.toString().padLeft(4, '0')}';
}
