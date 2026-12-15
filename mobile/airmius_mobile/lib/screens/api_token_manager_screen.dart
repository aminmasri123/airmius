import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_auth_state.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../widgets/airmius_widgets.dart';
import '../widgets/draft_leave_guard.dart';

const _labels = {
  'title': ['Vereinsschlüssel', 'Club keys', 'Clés de club', 'مفاتيح النادي'],
  'intro': [
    'Für den externen Austausch von Mitgliederdaten. Jeder Schlüssel gilt 90 Tage für genau einen Verein und erlaubt entweder Lesen oder Schreiben.',
    'For external exchange of membership data. Each key lasts 90 days for one club and allows either reading or writing.',
    'Pour les échanges externes de données des membres. Chaque clé est valable 90 jours pour un seul club, en lecture ou en écriture.',
    'لتبادل بيانات الأعضاء مع أنظمة خارجية. كل مفتاح صالح لمدة 90 يومًا لنادٍ واحد ويتيح القراءة أو الكتابة فقط.',
  ],
  'create': [
    'Schlüssel erstellen',
    'Create key',
    'Créer une clé',
    'إنشاء مفتاح',
  ],
  'read': ['Nur lesen', 'Read only', 'Lecture seule', 'قراءة فقط'],
  'write': ['Nur schreiben', 'Write only', 'Écriture seule', 'كتابة فقط'],
  'name': ['Bezeichnung', 'Name', 'Nom', 'الاسم'],
  'club': ['Verein', 'Club', 'Club', 'النادي'],
  'access': ['Zugriff', 'Access', 'Accès', 'الوصول'],
  'until': ['Gültig bis', 'Expires', 'Valable jusqu’au', 'صالح حتى'],
  'used': [
    'Zuletzt verwendet',
    'Last used',
    'Dernière utilisation',
    'آخر استخدام',
  ],
  'never': ['Noch nie', 'Never', 'Jamais', 'لم يستخدم بعد'],
  'none': [
    'Noch keine Schlüssel.',
    'No keys yet.',
    'Aucune clé pour le moment.',
    'لا توجد مفاتيح بعد.',
  ],
  'revoke': ['Widerrufen', 'Revoke', 'Révoquer', 'إلغاء'],
  'confirm': [
    'Schlüssel widerrufen?',
    'Revoke key?',
    'Révoquer cette clé ?',
    'إلغاء المفتاح؟',
  ],
  'consequence': [
    'Die externe Anwendung verliert damit sofort den Zugriff über diesen Schlüssel.',
    'The external app will immediately lose access through this key.',
    'L’application externe perdra immédiatement son accès via cette clé.',
    'سيفقد التطبيق الخارجي الوصول بهذا المفتاح فورًا.',
  ],
  'revoked': [
    'Schlüssel widerrufen.',
    'Key revoked.',
    'Clé révoquée.',
    'تم إلغاء المفتاح.',
  ],
  'refresh': [
    'Liste aktualisieren',
    'Refresh list',
    'Actualiser la liste',
    'تحديث القائمة',
  ],
  'once': [
    'Nur jetzt sichtbar. Bewahre den Schlüssel sicher auf. Beim Verlassen oder Wechseln der App wird er ausgeblendet.',
    'Shown only once. Store the key securely. It disappears when you leave or switch apps.',
    'Affichage unique. Conservez cette clé en lieu sûr. Elle disparaît si vous quittez cet écran ou changez d’application.',
    'يظهر المفتاح مرة واحدة فقط. احفظه بأمان. سيختفي عند مغادرة الشاشة أو تبديل التطبيق.',
  ],
  'copy': ['Schlüssel kopieren', 'Copy key', 'Copier la clé', 'نسخ المفتاح'],
  'copied': [
    'Schlüssel in die Zwischenablage kopiert.',
    'Key copied to clipboard.',
    'Clé copiée dans le presse-papiers.',
    'تم نسخ المفتاح إلى الحافظة.',
  ],
  'copyFailed': [
    'Kopieren fehlgeschlagen.',
    'Copy failed.',
    'Échec de la copie.',
    'تعذّر النسخ.',
  ],
  'close': ['Schließen', 'Close', 'Fermer', 'إغلاق'],
  'check': [
    'Erstellung unklar. Prüfe vor einem neuen Versuch die Liste. Widerrufe einen neuen Schlüssel, falls du ihn nicht sichern konntest.',
    'Creation could not be confirmed. Check the list before trying again. Revoke any new key you could not save.',
    'Création incertaine. Vérifiez la liste avant de réessayer. Révoquez toute nouvelle clé que vous n’avez pas pu enregistrer.',
    'تعذر تأكيد الإنشاء. تحقق من القائمة قبل المحاولة مجددًا وألغِ أي مفتاح جديد لم تحفظه.',
  ],
  'error': [
    'Liste konnte nicht geladen werden.',
    'Unable to load the list.',
    'Impossible de charger la liste.',
    'تعذر تحميل القائمة.',
  ],
  'denied': [
    'Zugriff nicht mehr verfügbar.',
    'Access is no longer available.',
    'Accès indisponible.',
    'لم يعد الوصول متاحًا.',
  ],
  'invalid': [
    'Bezeichnung, Verein, Zugriff und aktuelles Passwort prüfen.',
    'Check the name, club, access and current password.',
    'Vérifiez le nom, le club, l’accès et le mot de passe actuel.',
    'تحقق من الاسم والنادي ونوع الوصول وكلمة المرور الحالية.',
  ],
  'limit': [
    '1 bis 60 Zeichen ohne Steuerzeichen',
    '1 to 60 characters without control characters',
    'De 1 à 60 caractères sans caractères de contrôle',
    'من حرف واحد إلى 60 حرفًا دون رموز تحكم',
  ],
  'later': [
    'Zu viele Versuche. Bitte später erneut versuchen.',
    'Too many attempts. Try again later.',
    'Trop de tentatives. Réessayez plus tard.',
    'محاولات كثيرة. أعد المحاولة لاحقًا.',
  ],
  'failed': [
    'Widerruf nicht bestätigt. Bitte Liste prüfen.',
    'Revocation could not be confirmed. Check the list.',
    'Révocation non confirmée. Vérifiez la liste.',
    'تعذر تأكيد الإلغاء. تحقق من القائمة.',
  ],
  'offline': [
    'Für diese Aktion brauchst du eine Verbindung.',
    'This action requires a connection.',
    'Cette action nécessite une connexion.',
    'يتطلب هذا الإجراء اتصالًا.',
  ],
};

String _label(BuildContext context, String key) =>
    _labels[key]![switch (AirmiusScope.of(context).language) {
      AirmiusLanguage.de => 0,
      AirmiusLanguage.en => 1,
      AirmiusLanguage.fr => 2,
      AirmiusLanguage.ar => 3,
    }];

typedef _Club = ({int id, String name, List<String> access});
typedef _Key = ({
  int id,
  int clubId,
  String name,
  String access,
  DateTime? expires,
  DateTime? lastUsed,
});
typedef _Directory = ({List<_Club> clubs, List<_Key> keys});

Future<_Directory> _read(AirmiusApiClient client) async {
  final data = (await client.clubKeys())['data'] as AirmiusJson;
  final clubs = <_Club>[];
  for (final row in (data['clubs'] as List).whereType<AirmiusJson>()) {
    final access = [
      for (final code in ['read', 'write'])
        if (row['access'] is List && (row['access'] as List).contains(code))
          code,
    ];
    if (access.isNotEmpty && row['id'] is int && row['id'] > 0) {
      clubs.add((
        id: row['id'] as int,
        name: row['name'] as String,
        access: access,
      ));
    }
  }
  final keys = <_Key>[];
  for (final row in (data['keys'] as List).whereType<AirmiusJson>()) {
    if (!['read', 'write'].contains(row['access'])) continue;
    keys.add((
      id: row['id'] as int,
      clubId: row['club_id'] as int,
      name: row['name'] as String,
      access: row['access'] as String,
      expires: DateTime.tryParse(row['expires_at'] ?? '')?.toLocal(),
      lastUsed: DateTime.tryParse(row['last_used_at'] ?? '')?.toLocal(),
    ));
  }
  return (clubs: clubs, keys: keys);
}

class ClubKeysEntry extends StatelessWidget {
  const ClubKeysEntry({super.key});
  @override
  Widget build(BuildContext context) {
    final services = AirmiusServicesScope.of(context);
    final auth = services.authState;
    return ListenableBuilder(
      listenable: auth,
      builder: (context, _) {
        final session = auth.session;
        if (session == null ||
            !auth.isAuthenticated ||
            (session.user?.id ?? 0) <= 0) {
          return const SizedBox.shrink();
        }
        return _Entry(key: ObjectKey(session), session: session, auth: auth);
      },
    );
  }
}

class _Entry extends StatefulWidget {
  const _Entry({super.key, required this.auth, required this.session});
  final AirmiusAuthState auth;
  final AirmiusSession session;
  bool get current => auth.isAuthenticated && identical(auth.session, session);
  @override
  State<_Entry> createState() => _EntryState();
}

class _EntryState extends State<_Entry> {
  AirmiusApiClient? _client;
  Future<_Directory>? _future;
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_client != null || !widget.current) return;
    _client = AirmiusServicesScope.of(context).clientForSession(widget.session);
    _future = _read(_client!);
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<_Directory>(
    future: _future,
    builder: (context, snapshot) {
      final data = snapshot.data;
      if (data == null ||
          !widget.current ||
          (data.clubs.isEmpty && data.keys.isEmpty)) {
        return const SizedBox.shrink();
      }
      return Padding(
        padding: const EdgeInsets.only(top: 14),
        child: AirmiusButton(
          label: _label(context, 'title'),
          icon: Icons.key_outlined,
          secondary: true,
          onPressed: () async {
            if (!widget.current) return;
            await Navigator.push(
              context,
              MaterialPageRoute<void>(
                builder: (_) => ApiTokenManagerScreen._(widget, _client!),
              ),
            );
            if (mounted && widget.current) {
              setState(() {
                _future = _read(_client!);
              });
            }
          },
        ),
      );
    },
  );
}

class ApiTokenManagerScreen extends StatefulWidget {
  const ApiTokenManagerScreen._(this._entry, this.client);
  final _Entry _entry;
  final AirmiusApiClient client;
  @override
  State<ApiTokenManagerScreen> createState() => _ManagerState();
}

class _ManagerState extends State<ApiTokenManagerScreen> {
  _Directory? _data;
  String? _notice;
  bool _busy = false;
  bool get _current => mounted && widget._entry.current;
  @override
  void initState() {
    super.initState();
    _reload();
  }

  Future<void> _reload([String? notice]) async {
    if (!_current) return;
    setState(() {
      _busy = true;
      _notice = notice;
      _data = null;
    });
    try {
      final result = await _read(widget.client);
      if (_current) _data = result;
    } catch (_) {
      // Do not keep a stale list after a failed permission check.
    } finally {
      if (_current) setState(() => _busy = false);
    }
  }

  Future<void> _create(List<_Club> clubs) async {
    if (!_current || _busy) return;
    final result = await Navigator.push<String>(
      context,
      MaterialPageRoute(
        builder: (_) =>
            _Create(entry: widget._entry, client: widget.client, clubs: clubs),
      ),
    );
    if (_current) await _reload(result);
  }

  Future<void> _revoke(_Key key, String club) async {
    if (!_current || _busy) return;
    final approved = await showDialog<bool>(
      context: context,
      builder: (dialog) => ListenableBuilder(
        listenable: widget._entry.auth,
        builder: (context, _) {
          if (!widget._entry.current) {
            return AlertDialog(
              title: Text(_label(context, 'denied')),
              actions: [
                TextButton(
                  onPressed: () => Navigator.pop(dialog, false),
                  child: Text(_label(context, 'close')),
                ),
              ],
            );
          }
          return AlertDialog(
            scrollable: true,
            title: Text(_label(context, 'confirm')),
            content: Text(
              [
                key.name,
                club,
                _label(context, key.access),
                _label(context, 'consequence'),
              ].join('\n'),
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(dialog, false),
                child: Text(AirmiusScope.of(context).t('cancel')),
              ),
              FilledButton(
                onPressed: () => Navigator.pop(dialog, true),
                child: Text(_label(context, 'revoke')),
              ),
            ],
          );
        },
      ),
    );
    if (approved != true || !mounted || !widget._entry.current || _busy) return;
    if (AirmiusServicesScope.of(context).isOffline) {
      setState(() => _notice = 'offline');
      return;
    }
    setState(() => _busy = true);
    var notice = 'failed';
    try {
      final result = await widget.client.revokeClubKey(key.id);
      if (result['data']?['revoked'] == true) notice = 'revoked';
    } catch (_) {
      // An interrupted response cannot establish whether revocation succeeded.
    }
    if (_current) await _reload(notice);
  }

  String _date(DateTime? date) {
    if (date == null) return '–';
    final format = MaterialLocalizations.of(context);
    return '${format.formatShortDate(date)} ${format.formatTimeOfDay(TimeOfDay.fromDateTime(date), alwaysUse24HourFormat: MediaQuery.alwaysUse24HourFormatOf(context))}';
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: widget._entry.auth,
    builder: (context, _) {
      String text(String key) => _label(context, key);
      final data = widget._entry.current ? _data : null;
      String clubName(_Key key) =>
          data!.clubs.where((c) => c.id == key.clubId).firstOrNull?.name ??
          '${text("club")} #${key.clubId}';
      return Scaffold(
        appBar: AppBar(
          title: Text(text('title')),
          actions: [
            if (widget._entry.current)
              IconButton(
                icon: const Icon(Icons.refresh),
                tooltip: text('refresh'),
                onPressed: _busy ? null : () => _reload(),
              ),
          ],
        ),
        body: SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (!widget._entry.current)
                Text(text('denied'))
              else ...[
                Text(text('intro')),
                if (_notice != null)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 12),
                    child: Semantics(
                      liveRegion: true,
                      child: Text(text(_notice!)),
                    ),
                  ),
                if (_busy) const LinearProgressIndicator(),
                if (!_busy && data == null) Text(text('error')),
                if (data != null) ...[
                  if (data.clubs.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 14),
                      child: AirmiusButton(
                        label: text('create'),
                        icon: Icons.add,
                        onPressed: _busy ? null : () => _create(data.clubs),
                      ),
                    ),
                  if (data.keys.isEmpty) Text(text('none')),
                  for (final key in data.keys)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 6),
                      child: AirmiusPanel(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Text(
                              key.name,
                              style: Theme.of(context).textTheme.titleMedium,
                            ),
                            Text(clubName(key)),
                            Text(text(key.access)),
                            Text('${text("until")} ${_date(key.expires)}'),
                            Text(
                              '${text("used")} · ${key.lastUsed == null ? text("never") : _date(key.lastUsed)}',
                            ),
                            TextButton.icon(
                              onPressed: _busy
                                  ? null
                                  : () => _revoke(key, clubName(key)),
                              icon: const Icon(Icons.key_off),
                              label: Text(text('revoke')),
                            ),
                          ],
                        ),
                      ),
                    ),
                ],
              ],
            ],
          ),
        ),
      );
    },
  );
}

class _Create extends StatefulWidget {
  const _Create({
    required this.entry,
    required this.client,
    required this.clubs,
  });
  final _Entry entry;
  final AirmiusApiClient client;
  final List<_Club> clubs;
  @override
  State<_Create> createState() => _CreateState();
}

class _CreateState extends State<_Create> with WidgetsBindingObserver {
  final _name = TextEditingController();
  final _password = TextEditingController();
  late _Club? _club = widget.clubs.length == 1 ? widget.clubs.single : null;
  late String? _access = _club?.access.first;
  String? _secret;
  String? _message;
  bool _busy = false;
  bool _issued = false;
  bool _left = false;
  bool get _current => mounted && widget.entry.current;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    widget.entry.auth.addListener(_sessionChanged);
  }

  void _sessionChanged() {
    if (!mounted || widget.entry.current) return;
    _secret = null;
    _password.clear();
    _name.clear();
    setState(() {});
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (!mounted || state == AppLifecycleState.resumed) return;
    if (_busy || _issued) _left = true;
    if (_secret != null) {
      setState(() {
        _secret = null;
        _message = 'check';
      });
    }
  }

  @override
  void dispose() {
    widget.entry.auth.removeListener(_sessionChanged);
    WidgetsBinding.instance.removeObserver(this);
    _secret = null;
    _password.dispose();
    _name.dispose();
    super.dispose();
  }

  bool get _validName {
    final name = _name.text.trim();
    return name.isNotEmpty &&
        name.runes.length <= 60 &&
        !RegExp(r'\p{C}', unicode: true).hasMatch(name);
  }

  Future<void> _submit() async {
    if (!_current || _busy || _issued) return;
    final club = _club;
    final access = _access;
    if (club == null ||
        access == null ||
        !club.access.contains(access) ||
        !_validName ||
        _password.text.isEmpty ||
        _password.text.runes.length > 1024) {
      setState(() => _message = 'invalid');
      return;
    }
    if (AirmiusServicesScope.of(context).isOffline) {
      setState(() => _message = 'offline');
      return;
    }
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _message = null;
      _left = false;
    });
    try {
      final result = await widget.client.createClubKey(
        clubId: club.id,
        name: _name.text,
        access: access,
        currentPassword: _password.text,
      );
      if (!mounted || !widget.entry.current) return;
      final data = result['data'];
      final key = data?['key'];
      final secret = data?['secret'];
      if (_left ||
          ModalRoute.of(context)?.isCurrent != true ||
          key?['club_id'] != club.id ||
          key?['access'] != access ||
          key?['name'] != _name.text.trim() ||
          key?['id'] is! int ||
          secret is! String ||
          secret.isEmpty) {
        Navigator.pop(context, 'check');
        return;
      }
      setState(() {
        _secret = secret;
        _issued = true;
      });
    } catch (error) {
      if (!mounted || !widget.entry.current) return;
      final code = error is AirmiusApiException ? error.statusCode : 0;
      if (code == 422 || code == 429) {
        setState(() => _message = code == 429 ? 'later' : 'invalid');
      } else {
        Navigator.pop(context, code == 403 ? 'denied' : 'check');
      }
    } finally {
      if (mounted) {
        _password.clear();
        setState(() => _busy = false);
      }
    }
  }

  Future<void> _copy() async {
    final value = _secret;
    if (!_current || value == null) return;
    try {
      await Clipboard.setData(ClipboardData(text: value));
      if (_current && _secret != null) setState(() => _message = 'copied');
    } catch (_) {
      if (_current && _secret != null) setState(() => _message = 'copyFailed');
    }
  }

  @override
  Widget build(BuildContext context) {
    String text(String key) => _label(context, key);
    final t = AirmiusScope.of(context).t;
    if (!widget.entry.current) {
      return Scaffold(
        appBar: AppBar(),
        body: SafeArea(child: Text(text('denied'))),
      );
    }
    if (_issued) {
      return PopScope<String>(
        onPopInvokedWithResult: (didPop, _) {
          if (didPop) {
            _secret = null;
          }
        },
        child: Scaffold(
          appBar: AppBar(title: Text(text('title'))),
          body: SafeArea(
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  if (_secret != null) ...[
                    Text(
                      _name.text.trim(),
                      style: Theme.of(context).textTheme.titleLarge,
                    ),
                    Text('${_club!.name} · ${text(_access!)}'),
                    const SizedBox(height: 16),
                    Text(text('once')),
                    const SizedBox(height: 12),
                    AirmiusPanel(
                      child: Text(
                        _secret!,
                        textDirection: TextDirection.ltr,
                        style: const TextStyle(fontFamily: 'monospace'),
                      ),
                    ),
                    const SizedBox(height: 12),
                    AirmiusButton(
                      label: text('copy'),
                      icon: Icons.copy,
                      onPressed: _copy,
                    ),
                  ],
                  if (_message != null)
                    Semantics(liveRegion: true, child: Text(text(_message!))),
                  TextButton(
                    onPressed: () {
                      _secret = null;
                      Navigator.pop(context);
                    },
                    child: Text(text('close')),
                  ),
                ],
              ),
            ),
          ),
        ),
      );
    }
    return DraftLeaveGuard(
      busy: _busy,
      fields: [_name],
      options: (_club?.id, _access),
      child: Scaffold(
        appBar: AppBar(title: Text(text('create'))),
        body: SafeArea(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(text('intro')),
                const SizedBox(height: 16),
                DropdownButtonFormField<int>(
                  isExpanded: true,
                  initialValue: _club?.id,
                  decoration: InputDecoration(labelText: text('club')),
                  items: [
                    for (final club in widget.clubs)
                      DropdownMenuItem(
                        value: club.id,
                        child: Text(
                          '${club.name} (#${club.id})',
                          overflow: TextOverflow.ellipsis,
                        ),
                      ),
                  ],
                  onChanged: _busy
                      ? null
                      : (id) => setState(() {
                          _club = widget.clubs.firstWhere(
                            (club) => club.id == id,
                          );
                          _access = _club!.access.first;
                          _password.clear();
                          _message = null;
                        }),
                ),
                if (_club != null) ...[
                  const SizedBox(height: 8),
                  Text(_club!.name),
                  const SizedBox(height: 16),
                  DropdownButtonFormField<String>(
                    key: ValueKey(_club!.id),
                    initialValue: _access,
                    isExpanded: true,
                    decoration: InputDecoration(labelText: text('access')),
                    items: [
                      for (final code in _club!.access)
                        DropdownMenuItem(
                          value: code,
                          child: Text(
                            text(code),
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                    ],
                    onChanged: _busy
                        ? null
                        : (value) => setState(() {
                            _access = value;
                            _password.clear();
                            _message = null;
                          }),
                  ),
                ],
                const SizedBox(height: 16),
                TextField(
                  controller: _name,
                  enabled: !_busy,
                  onChanged: (_) => setState(() => _message = null),
                  decoration: InputDecoration(
                    labelText: text('name'),
                    counterText: '${_name.text.trim().runes.length}/60',
                    errorText:
                        (_message == 'invalid' || _name.text.isNotEmpty) &&
                            !_validName
                        ? text('limit')
                        : null,
                    errorMaxLines: 2,
                  ),
                ),
                const SizedBox(height: 16),
                TextField(
                  controller: _password,
                  enabled: !_busy,
                  obscureText: true,
                  autocorrect: false,
                  enableSuggestions: false,
                  enableIMEPersonalizedLearning: false,
                  autofillHints: null,
                  decoration: InputDecoration(
                    labelText: t('account.currentPassword'),
                  ),
                ),
                if (_message != null)
                  Padding(
                    padding: const EdgeInsets.only(top: 10),
                    child: Semantics(
                      liveRegion: true,
                      child: Text(text(_message!)),
                    ),
                  ),
                const SizedBox(height: 16),
                if (_busy) const LinearProgressIndicator(),
                AirmiusButton(
                  label: text('create'),
                  icon: Icons.key,
                  onPressed: _busy ? null : _submit,
                ),
                TextButton(
                  onPressed: _busy ? null : () => Navigator.maybePop(context),
                  child: Text(t('cancel')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
