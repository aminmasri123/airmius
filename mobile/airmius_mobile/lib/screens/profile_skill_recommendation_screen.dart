import 'dart:math';

import 'package:flutter/material.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_auth_state.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/draft_leave_guard.dart';

const _copy = {
  'title': [
    'Empfehlungen und Skills',
    'Recommendations and skills',
    'Recommandations et compétences',
    'التوصيات والمهارات',
  ],
  'write': [
    'Empfehlung schreiben',
    'Write a recommendation',
    'Rédiger une recommandation',
    'كتابة توصية',
  ],
  'pending': [
    'Wartet auf Freigabe',
    'Pending approval',
    'En attente de publication',
    'بانتظار الموافقة',
  ],
  'approved': ['Veröffentlicht', 'Published', 'Publiée', 'منشورة'],
  'approve': ['Freigeben', 'Publish', 'Publier', 'نشر'],
  'reject': ['Ablehnen', 'Reject', 'Refuser', 'رفض'],
  'publishQuestion': [
    'Diese Empfehlung auf deinem Profil veröffentlichen?',
    'Publish this recommendation on your profile?',
    'Publier cette recommandation sur votre profil ?',
    'هل تريد نشر هذه التوصية في ملفك الشخصي؟',
  ],
  'rejectQuestion': [
    'Diese Empfehlung endgültig ablehnen?',
    'Reject this recommendation permanently?',
    'Refuser définitivement cette recommandation ?',
    'هل تريد رفض هذه التوصية نهائيًا؟',
  ],
  'hint': [
    'Nach Freigabe sind dein Name und dein Text im Profil sichtbar.',
    'Once approved, your name and text will appear on the profile.',
    'Une fois approuvés, votre nom et votre texte apparaîtront sur le profil.',
    'سيظهر اسمك ونصك في الملف الشخصي بعد الموافقة.',
  ],
  'endorseHint': [
    'Dein Name und deine Beziehung werden im Profil angezeigt.',
    'Your name and relationship will appear on the profile.',
    'Votre nom et votre lien apparaîtront sur le profil.',
    'سيظهر اسمك وعلاقتك في الملف الشخصي.',
  ],
  'empty': [
    'Noch keine Empfehlungen sichtbar.',
    'No recommendations to show yet.',
    'Aucune recommandation à afficher.',
    'لا توجد توصيات لعرضها.',
  ],
  'endorse': ['Bestätigen', 'Endorse', 'Confirmer', 'تأكيد'],
  'done': ['Bestätigt', 'Endorsed', 'Confirmée', 'تم التأكيد'],
  'send': ['Senden', 'Send', 'Envoyer', 'إرسال'],
  'comment': [
    'Kommentar (optional)',
    'Comment (optional)',
    'Commentaire (facultatif)',
    'تعليق (اختياري)',
  ],
  'relationship': ['Beziehung', 'Relationship', 'Lien', 'العلاقة'],
  'visitor': ['Besucher', 'Visitor', 'Visiteur', 'زائر'],
  'friend': ['Freund', 'Friend', 'Ami', 'صديق'],
  'team_member': ['Teammitglied', 'Teammate', 'Coéquipier', 'زميل في الفريق'],
  'trainer': ['Trainer', 'Coach', 'Entraîneur', 'مدرب'],
  'club_admin': [
    'Vereinsleitung',
    'Club management',
    'Direction du club',
    'إدارة النادي',
  ],
  'level': ['Einschätzung', 'Assessment', 'Évaluation', 'التقييم'],
  'confirmed': [
    'Kann ich bestätigen',
    'I can confirm',
    'Je confirme',
    'أؤكد ذلك',
  ],
  'good': ['Gut', 'Good', 'Bien', 'جيد'],
  'strong': ['Stark', 'Strong', 'Très bien', 'قوي'],
  'exceptional': ['Außergewöhnlich', 'Exceptional', 'Exceptionnel', 'استثنائي'],
  'body': ['Empfehlung', 'Recommendation', 'Recommandation', 'توصية'],
  'limit': [
    '20 bis 1000 Zeichen',
    '20 to 1000 characters',
    '20 à 1000 caractères',
    'من 20 إلى 1000 حرف',
  ],
  'max': [
    'Maximal 400 Zeichen',
    'Up to 400 characters',
    '400 caractères au maximum',
    'حتى 400 حرف',
  ],
  'failed': [
    'Verbindung und Eingaben prüfen. Bitte erneut versuchen.',
    'Check your connection and input, then try again.',
    'Vérifiez votre connexion et votre saisie, puis réessayez.',
    'تحقق من الاتصال والبيانات ثم أعد المحاولة.',
  ],
  'changed': [
    'Bereits entschieden. Die Liste wurde aktualisiert.',
    'Already decided. The list has been refreshed.',
    'Décision déjà prise. La liste a été actualisée.',
    'تم اتخاذ القرار مسبقًا وتحديث القائمة.',
  ],
  'denied': [
    'Dieses Profil ist nicht mehr verfügbar.',
    'This profile is no longer available.',
    'Ce profil n’est plus disponible.',
    'لم يعد هذا الملف الشخصي متاحًا.',
  ],
  'more': ['Weitere anzeigen', 'Show more', 'Afficher plus', 'عرض المزيد'],
  'skills': ['Fähigkeiten', 'Skills', 'Compétences', 'المهارات'],
};

String _label(BuildContext context, String key) {
  final index = switch (AirmiusScope.of(context).language) {
    AirmiusLanguage.de => 0,
    AirmiusLanguage.en => 1,
    AirmiusLanguage.fr => 2,
    AirmiusLanguage.ar => 3,
  };
  return _copy[key]?[index] ?? key;
}

bool _unavailable(Object e) =>
    e is AirmiusApiException && const [401, 403, 404].contains(e.statusCode);

class ProfileFeedbackButton extends StatelessWidget {
  const ProfileFeedbackButton({super.key, required this.userId, this.onReturn});
  final int userId;
  final VoidCallback? onReturn;

  @override
  Widget build(BuildContext context) {
    final services = AirmiusServicesScope.of(context);
    final auth = services.authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        final session = auth.session;
        if (!auth.isAuthenticated ||
            session == null ||
            (session.user?.id ?? 0) <= 0 ||
            userId <= 0) {
          return const SizedBox.shrink();
        }
        return AirmiusButton(
          label: _label(context, 'title'),
          icon: Icons.reviews_outlined,
          onPressed: () async {
            if (!identical(auth.session, session) || !auth.isAuthenticated) {
              return;
            }
            await Navigator.push(
              context,
              MaterialPageRoute<void>(
                builder: (_) => ProfileSkillRecommendationScreen(
                  userId: userId,
                  session: session,
                  auth: auth,
                ),
              ),
            );
            if (context.mounted && identical(auth.session, session)) {
              onReturn?.call();
            }
          },
        );
      },
    );
  }
}

class ProfileSkillRecommendationScreen extends StatefulWidget {
  const ProfileSkillRecommendationScreen({
    super.key,
    required this.userId,
    required this.session,
    required this.auth,
  });
  final int userId;
  final AirmiusSession session;
  final AirmiusAuthState auth;
  bool get current =>
      auth.isAuthenticated &&
      identical(auth.session, session) &&
      (session.user?.id ?? 0) > 0;
  @override
  State<ProfileSkillRecommendationScreen> createState() =>
      _ProfileFeedbackState();
}

class _ProfileFeedbackState extends State<ProfileSkillRecommendationScreen> {
  AirmiusApiClient? _client;
  AirmiusJson? _data;
  String? _notice;
  bool _busy = false;

  bool get _current => mounted && widget.current;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_client != null || !widget.current) return;
    _client = AirmiusServicesScope.of(context).clientForSession(widget.session);
    _load();
  }

  Future<void> _load({int page = 1, String? notice}) async {
    if (!_current || _busy) return;
    setState(() {
      _busy = true;
      _notice = null;
      if (page == 1) _data = null;
    });
    try {
      final result = await _client!.profileFeedback(widget.userId, page: page);
      if (!_current) return;
      final data = result['data'];
      if (data is! AirmiusJson ||
          data['user_id'] != widget.userId ||
          data['viewer_id'] != widget.session.user?.id ||
          data['is_self'] != (widget.session.user?.id == widget.userId) ||
          data['page'] != page) {
        throw const FormatException();
      }
      if (page > 1) {
        final combined = <int, AirmiusJson>{
          for (final row in [
            ..._rows(_data!, 'recommendations'),
            ..._rows(data, 'recommendations'),
          ])
            row['id'] as int: row,
        };
        data['recommendations'] = combined.values.toList();
      }
      _data = data;
      _notice = notice;
    } catch (e) {
      if (!_current) return;
      if (_unavailable(e) || e is FormatException) _data = null;
      _notice = _unavailable(e) ? 'denied' : 'failed';
    } finally {
      if (_current) setState(() => _busy = false);
    }
  }

  List<AirmiusJson> _rows(AirmiusJson data, String key) =>
      (data[key] as List? ?? const []).whereType<AirmiusJson>().toList();

  Future<void> _compose(
    List<String> relationships, [
    AirmiusJson? skill,
  ]) async {
    if (!_current || _busy || relationships.isEmpty) return;
    final result = await Navigator.push<bool>(
      context,
      MaterialPageRoute(
        builder: (_) => _Composer(
          screen: widget,
          client: _client!,
          relationships: relationships,
          skill: skill,
          name: _data!['name'] as String,
        ),
      ),
    );
    if (result != null && _current) {
      await _load(notice: result ? null : 'denied');
    }
  }

  Future<void> _decide(int id, bool approve) async {
    if (!_current || _busy || _data?['is_self'] != true) return;
    final choice = approve ? 'approve' : 'reject';
    final answer = await showDialog<bool>(
      context: context,
      builder: (dialog) => AlertDialog(
        scrollable: true,
        title: Text(
          _label(context, approve ? 'publishQuestion' : 'rejectQuestion'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialog, false),
            child: Text(AirmiusScope.of(context).t('cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialog, true),
            child: Text(_label(context, choice)),
          ),
        ],
      ),
    );
    if (answer != true || !_current || _busy) return;
    setState(() => _busy = true);
    String? notice;
    try {
      await _client!.decideProfileRecommendation(id, approve: approve);
    } catch (e) {
      notice = e is AirmiusApiException && e.statusCode == 409
          ? 'changed'
          : _unavailable(e)
          ? 'denied'
          : 'failed';
    }
    if (!_current) return;
    _busy = false;
    await _load(notice: notice);
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: widget.auth,
    builder: (context, _) {
      final data = widget.current ? _data : null;
      final own = data?['is_self'] == true;
      final relationships = own
          ? <String>[]
          : (data?['relationships'] as List? ?? const [])
                .whereType<String>()
                .toList();
      String text(String key) => _label(context, key);
      final t = AirmiusScope.of(context).t;
      return Scaffold(
        appBar: AppBar(
          title: Text(text('title')),
          actions: [
            if (widget.current)
              IconButton(
                tooltip: t('sports.reload'),
                onPressed: _busy ? null : () => _load(),
                icon: const Icon(Icons.refresh),
              ),
          ],
        ),
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (!widget.current) Text(text('denied')),
              if (widget.current && _busy) const LinearProgressIndicator(),
              if (widget.current && _notice != null)
                Semantics(liveRegion: true, child: Text(text(_notice!))),
              if (data != null) ...[
                Text(
                  data['name'] as String,
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 12),
                if (relationships.isNotEmpty)
                  AirmiusButton(
                    label: text('write'),
                    icon: Icons.rate_review_outlined,
                    onPressed: _busy ? null : () => _compose(relationships),
                  ),
                const SizedBox(height: 16),
                Text(
                  t('profile.recommendations'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                if (_rows(data, 'recommendations').isEmpty) Text(text('empty')),
                for (final row in _rows(data, 'recommendations'))
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: AirmiusPanel(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(
                            [
                              row['author'],
                              text(row['relationship']),
                              text(row['status']),
                            ].whereType<String>().join(' · '),
                          ),
                          const SizedBox(height: 8),
                          Text(row['body']),
                          if (own && row['status'] == 'pending')
                            Wrap(
                              spacing: 8,
                              children: [
                                for (final approve in [true, false])
                                  TextButton(
                                    onPressed: _busy
                                        ? null
                                        : () => _decide(row['id'], approve),
                                    child: Text(
                                      text(approve ? 'approve' : 'reject'),
                                    ),
                                  ),
                              ],
                            ),
                        ],
                      ),
                    ),
                  ),
                if (data['has_more'] == true)
                  TextButton(
                    onPressed: _busy
                        ? null
                        : () => _load(page: (data['page'] as int) + 1),
                    child: Text(text('more')),
                  ),
                const SizedBox(height: 16),
                Text(
                  text('skills'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                for (final skill in _rows(data, 'skills'))
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: AirmiusPanel(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Text(
                            [
                              skill['sport'],
                              skill['name'],
                            ].whereType<String>().join(' · '),
                          ),
                          Text(
                            t('sports.endorsements').replaceFirst(
                              '{count}',
                              skill['endorsements_count'].toString(),
                            ),
                          ),
                          if (relationships.isNotEmpty)
                            TextButton(
                              onPressed:
                                  _busy || skill['viewer_has_endorsed'] == true
                                  ? null
                                  : () => _compose(relationships, skill),
                              child: Text(
                                text(
                                  skill['viewer_has_endorsed'] == true
                                      ? 'done'
                                      : 'endorse',
                                ),
                              ),
                            ),
                        ],
                      ),
                    ),
                  ),
              ],
            ],
          ),
        ),
      );
    },
  );
}

class _Composer extends StatefulWidget {
  const _Composer({
    required this.screen,
    required this.client,
    required this.name,
    required this.relationships,
    this.skill,
  });
  final ProfileSkillRecommendationScreen screen;
  final AirmiusApiClient client;
  final String name;
  final List<String> relationships;
  final AirmiusJson? skill;
  @override
  State<_Composer> createState() => _ComposerState();
}

class _ComposerState extends State<_Composer> {
  final _text = TextEditingController();
  late String _relationship = widget.relationships.first;
  String _level = 'confirmed';
  String? _error;
  bool _busy = false;
  bool get _skill => widget.skill != null;
  String _key = _newKey();
  static String _newKey() {
    final random = Random.secure();
    return List.generate(
      16,
      (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0'),
    ).join();
  }

  void _changed() => setState(() {
    _error = null;
    _key = _newKey();
  });
  @override
  void dispose() {
    _text.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!widget.screen.current || _busy) return;
    final value = _text.text.trim();
    if (_skill
        ? value.runes.length > 400
        : value.runes.length < 20 || value.runes.length > 1000) {
      setState(() => _error = _skill ? 'max' : 'limit');
      return;
    }
    setState(() => _busy = true);
    try {
      final result = _skill
          ? await widget.client.endorseProfileSkill(
              widget.screen.userId,
              widget.skill!['id'],
              relationship: _relationship,
              level: _level,
              comment: value,
            )
          : await widget.client.recommendProfile(
              widget.screen.userId,
              relationship: _relationship,
              body: value,
              idempotencyKey: _key,
            );
      if (result['data']?['id'] is! int) throw const FormatException();
      if (mounted && widget.screen.current) Navigator.pop(context, true);
    } catch (e) {
      if (!mounted || !widget.screen.current) return;
      if (_unavailable(e)) {
        Navigator.pop(context, false);
      } else {
        setState(() {
          _error = 'failed';
          _busy = false;
        });
      }
    }
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: widget.screen.auth,
    builder: (context, _) {
      String text(String key) => _label(context, key);
      if (!widget.screen.current) {
        return Scaffold(
          appBar: AppBar(),
          body: SafeArea(child: Text(text('denied'))),
        );
      }
      final limit = _skill ? 400 : 1000;
      final count = _text.text.trim().runes.length;
      Widget select(
        String key,
        List<String> options,
        String value,
        ValueChanged<String> change,
      ) => DropdownButtonFormField<String>(
        initialValue: value,
        isExpanded: true,
        decoration: InputDecoration(labelText: text(key)),
        items: [
          for (final option in options)
            DropdownMenuItem(
              value: option,
              child: Text(text(option), overflow: TextOverflow.ellipsis),
            ),
        ],
        onChanged: _busy
            ? null
            : (value) {
                if (value != null) {
                  change(value);
                  _changed();
                }
              },
      );
      return DraftLeaveGuard(
        busy: _busy,
        fields: [_text],
        options: (_relationship, _level),
        child: Scaffold(
          appBar: AppBar(title: Text(text(_skill ? 'endorse' : 'write'))),
          body: SafeArea(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  Text(
                    [
                      widget.name,
                      widget.skill?['name'],
                    ].whereType<String>().join(' · '),
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 8),
                  Text(text(_skill ? 'endorseHint' : 'hint')),
                  const SizedBox(height: 16),
                  select(
                    'relationship',
                    widget.relationships,
                    _relationship,
                    (value) => _relationship = value,
                  ),
                  if (_skill) ...[
                    const SizedBox(height: 12),
                    select(
                      'level',
                      const ['confirmed', 'good', 'strong', 'exceptional'],
                      _level,
                      (value) => _level = value,
                    ),
                  ],
                  const SizedBox(height: 12),
                  TextField(
                    controller: _text,
                    enabled: !_busy,
                    minLines: 3,
                    maxLines: 6,
                    onChanged: (_) => _changed(),
                    decoration: InputDecoration(
                      labelText: text(_skill ? 'comment' : 'body'),
                      helperText: text(_skill ? 'max' : 'limit'),
                      helperMaxLines: 2,
                      counterText: '$count/$limit',
                      errorText: _error == null || _error == 'failed'
                          ? null
                          : text(_error!),
                      errorMaxLines: 2,
                    ),
                  ),
                  if (_error == 'failed')
                    Semantics(liveRegion: true, child: Text(text('failed'))),
                  const SizedBox(height: 12),
                  if (_busy) const LinearProgressIndicator(),
                  AirmiusButton(
                    label: text(_skill ? 'endorse' : 'send'),
                    icon: Icons.check,
                    onPressed: _busy ? null : _submit,
                  ),
                  TextButton(
                    onPressed: _busy ? null : () => Navigator.maybePop(context),
                    child: Text(AirmiusScope.of(context).t('cancel')),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    },
  );
}
