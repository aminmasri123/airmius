import 'package:flutter/material.dart';
import 'package:flutter/services.dart' show MaxLengthEnforcement;
import 'package:intl/intl.dart' show NumberFormat;

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_service_container.dart';
import '../core/airmius_services_scope.dart';

class AdminClubPayoutsScreen extends StatefulWidget {
  const AdminClubPayoutsScreen({super.key});

  @override
  State<AdminClubPayoutsScreen> createState() => _AdminClubPayoutsScreenState();
}

typedef _Decision = ({String action, AirmiusJson account, AirmiusJson? line});

class _AdminClubPayoutsScreenState extends State<AdminClubPayoutsScreen>
    with WidgetsBindingObserver {
  AirmiusServiceContainer? _services;
  AirmiusApiClient? _client;
  String? _token;
  int? _user;
  int _request = 0;
  bool _busy = false;
  bool _paused = false;
  bool _reviews = true;
  int _reviewPage = 1;
  int _page = 1;
  AirmiusJson? _data;
  String? _error;
  String? _notice;
  _Decision? _decision;
  final _reference = TextEditingController();

  String _t(String key) =>
      _labels[key]![AirmiusScope.of(context).language.index];

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final services = AirmiusServicesScope.of(context);
    if (_services == services) return;
    if (_services == null) {
      WidgetsBinding.instance.addObserver(this);
      _token = services.authState.session?.token;
      _user = services.authState.user?.id;
    }
    _services?.authState.removeListener(_onSession);
    _services = services;
    services.authState.addListener(_onSession);
    if (!_authorized) {
      _forget();
      return;
    }
    _client = services.clientForSession(services.authState.session);
    _load();
  }

  bool get _authorized {
    final auth = _services?.authState;
    return auth != null &&
        auth.isAuthenticated &&
        auth.session?.token == _token &&
        _user != null &&
        auth.user?.id == _user &&
        auth.user!.can('subscriptions.manage');
  }

  void _onSession() {
    if (!_authorized) setState(_forget);
  }

  void _forget() {
    _request++;
    _data = null;
    _decision = null;
    _client = null;
    _reference.clear();
    _error = 'denied';
    _notice = null;
    _busy = false;
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused ||
        state == AppLifecycleState.hidden) {
      setState(() {
        _paused = true;
        _decision = null;
        _reference.clear();
        _data = null;
        if (!_busy) _request++;
      });
    } else if (state == AppLifecycleState.resumed && _paused) {
      setState(() => _paused = false);
      if (!_busy && _authorized) _load();
    }
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _services?.authState.removeListener(_onSession);
    _reference.dispose();
    super.dispose();
  }

  bool _current(int request) => mounted && _authorized && _request == request;

  Future<void> _load({String? notice}) async {
    if (_paused || !_authorized || _client == null) return;
    final id = ++_request;
    setState(() {
      _data = null;
      _error = null;
      _notice = notice;
    });
    try {
      final result = await _client!.adminClubPayouts(
        query: {'review_page': '$_reviewPage', 'page': '$_page'},
      );
      if (!_current(id)) return;
      final data = result['data'] as AirmiusJson;
      final reviewPage = data['reviewPage']['current_page'] as int;
      final page = data['items']['current_page'] as int;
      setState(() {
        _data = data;
        _reviewPage = reviewPage;
        _page = page;
      });
    } catch (error) {
      if (_current(id)) {
        setState(() => _error = _failure(error, writing: false));
      }
    }
  }

  String _failure(Object error, {required bool writing}) {
    final status = error is AirmiusApiException ? error.statusCode : null;
    return switch (status) {
      401 || 403 => 'denied',
      404 || 409 => 'changed',
      422 => 'ineligible',
      429 => 'wait',
      _ => writing ? 'uncertain' : 'loadError',
    };
  }

  Future<void> _submit() async {
    final decision = _decision;
    if (_busy || decision == null || !_authorized || _client == null) return;
    final reference = _reference.text.trim();
    if (decision.action == 'paid' &&
        (reference.isEmpty || reference.runes.length > 160)) {
      return;
    }
    final id = ++_request;
    setState(() {
      _busy = true;
      _decision = null;
      _reference.clear();
      _notice = null;
      _data = null;
    });
    try {
      final accountId = decision.account['id'] as int;
      final result = decision.line == null
          ? await _client!.reviewClubPayoutAccount(accountId, {
              'status': decision.action,
            })
          : await _client!.transferClubPayoutItem(decision.line!['id'] as int, {
              'action': decision.action,
              'account_id': accountId,
              if (decision.action == 'paid') 'reference': reference,
            });
      if (!_current(id)) return;
      if (result['data']?['ok'] != true) throw const FormatException();
      setState(() => _busy = false);
      await _load(notice: 'done');
    } catch (error) {
      if (!_current(id)) return;
      setState(() {
        _busy = false;
        _error = _failure(error, writing: true);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final data = _data;
    final decision = _decision;
    return PopScope(
      canPop: decision == null,
      onPopInvokedWithResult: (popped, _) {
        if (!popped && _decision != null) _cancel();
      },
      child: Scaffold(
        appBar: AppBar(
          title: Text(_t('title')),
          actions: [
            if (decision == null && data != null)
              IconButton(
                onPressed: _load,
                tooltip: _t('reload'),
                icon: const Icon(Icons.refresh),
              ),
          ],
        ),
        body: SafeArea(
          child: _paused
              ? const SizedBox.shrink()
              : _error != null
              ? _message()
              : decision != null
              ? _confirm(decision)
              : data == null
              ? const Center(child: CircularProgressIndicator())
              : _lists(data),
        ),
      ),
    );
  }

  Widget _message() => ListView(
    padding: const EdgeInsets.all(20),
    children: [
      if (_notice != null) Text(_t(_notice!)),
      Semantics(liveRegion: true, child: Text(_t(_error!))),
      if (_authorized && _client != null)
        OutlinedButton(onPressed: _load, child: Text(_t('reload'))),
    ],
  );

  Widget _lists(AirmiusJson data) {
    final accounts = (data['accounts'] as List).cast<AirmiusJson>();
    final rows = _reviews
        ? accounts.where((a) => a['status'] == 'pending').toList()
        : (data['items']['data'] as List).cast<AirmiusJson>();
    final meta = data[_reviews ? 'reviewPage' : 'items'];
    final current = meta['current_page'] as int;
    final last = meta['last_page'] as int;
    void go(int page) {
      if (_reviews) {
        _reviewPage = page;
      } else {
        _page = page;
      }
      _load();
    }

    return ListView(
      key: ValueKey((_reviews, current)),
      padding: const EdgeInsets.all(12),
      children: [
        Wrap(
          spacing: 8,
          children: [
            for (final reviews in [true, false])
              ChoiceChip(
                selected: reviews == _reviews,
                label: Text(_t(reviews ? 'reviews' : 'positions')),
                onSelected: (_) => setState(() => _reviews = reviews),
              ),
          ],
        ),
        if (_notice != null)
          Semantics(liveRegion: true, child: Text(_t(_notice!))),
        if (last > 1)
          Wrap(
            alignment: WrapAlignment.center,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              IconButton(
                tooltip: _t('prev'),
                onPressed: current > 1 ? () => go(current - 1) : null,
                icon: const Icon(Icons.arrow_back),
              ),
              Text('$current / $last', textDirection: TextDirection.ltr),
              IconButton(
                tooltip: _t('next'),
                onPressed: current < last ? () => go(current + 1) : null,
                icon: const Icon(Icons.arrow_forward),
              ),
            ],
          ),
        if (rows.isEmpty)
          Padding(
            padding: const EdgeInsets.only(top: 24),
            child: Text(_t('empty')),
          ),
        for (final row in rows) _reviews ? _review(row) : _item(row, accounts),
      ],
    );
  }

  Widget _panel(List<Widget> children) => Card(
    child: Padding(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          for (final child in children)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 4),
              child: child,
            ),
        ],
      ),
    ),
  );

  Widget _action(String action, AirmiusJson account, [AirmiusJson? line]) =>
      OutlinedButton(
        onPressed: () => setState(() {
          _reference.clear();
          _decision = (action: action, account: account, line: line);
        }),
        child: Text(_t(action), textAlign: TextAlign.center),
      );

  Widget _heading(AirmiusJson? account, [AirmiusJson? line]) => Text(
    [
      account?['club_name'] ?? "${_t('club')} #${line?['shop_club_id']}",
      if (line != null) "${line['title']} (#${line['id']})",
    ].join(' · '),
    style: Theme.of(context).textTheme.titleMedium,
  );

  bool _bankDetails(AirmiusJson? account) =>
      account?['holder'] is String &&
      (account!['holder'] as String).trim().isNotEmpty &&
      account['iban'] is String &&
      (account['iban'] as String).trim().isNotEmpty;

  List<Widget> _destination(AirmiusJson account, [AirmiusJson? line]) => [
    if (line != null) ...[
      Text(
        NumberFormat.currency(
          locale: AirmiusScope.of(context).language.locale.languageCode,
          name: line['currency'] as String,
          decimalDigits: 2,
        ).format((line['club_payout_cents'] as int) / 100),
        style: Theme.of(context).textTheme.titleLarge,
      ),
      Text(_t('purpose')),
      Text("AIR-V-${line['id']}", textDirection: TextDirection.ltr),
    ],
    Text(account['holder'] as String),
    Text(account['iban'] as String, textDirection: TextDirection.ltr),
  ];

  Widget _review(AirmiusJson account) => _panel([
    _heading(account),
    if (account['can_review'] != true)
      Text(_t('own'))
    else if (!_bankDetails(account))
      Text(_t('changed'))
    else ...[
      ..._destination(account),
      Text(_t('proof')),
      _action('verified', account),
      _action('rejected', account),
    ],
  ]);

  Widget _item(AirmiusJson line, List<AirmiusJson> accounts) {
    final prepared = line['club_payout_account_id'];
    final account = accounts
        .where(
          (a) =>
              a['status'] == 'verified' &&
              a['club_id'] == line['shop_club_id'] &&
              (prepared == null || a['id'] == prepared),
        )
        .firstOrNull;
    return _panel([
      _heading(account, line),
      if (prepared == null)
        if (account != null)
          _action('prepare', account, line)
        else
          Text(_t('missing'))
      else if (account != null &&
          _bankDetails(account) &&
          line['club_payout_cents'] is int &&
          line['club_payout_cents'] > 0) ...[
        ..._destination(account, line),
        _action('paid', account, line),
        _action('release', account, line),
      ] else
        Text(_t('mismatch')),
    ]);
  }

  void _cancel() {
    setState(() {
      _decision = null;
      _reference.clear();
    });
  }

  Widget _confirm(_Decision decision) {
    final line = decision.line;
    final action = decision.action;
    final reference = _reference.text.trim();
    final valid = reference.isNotEmpty && reference.runes.length <= 160;
    return SingleChildScrollView(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(_t(action), style: Theme.of(context).textTheme.titleLarge),
          _heading(decision.account, line),
          if (action != 'prepare') ..._destination(decision.account, line),
          const SizedBox(height: 12),
          Text(_t('${action}Hint')),
          if (action == 'paid') ...[
            const SizedBox(height: 16),
            TextField(
              controller: _reference,
              autocorrect: false,
              enableSuggestions: false,
              enableIMEPersonalizedLearning: false,
              maxLength: 160,
              maxLengthEnforcement: MaxLengthEnforcement.none,
              onChanged: (_) => setState(() {}),
              decoration: InputDecoration(
                labelText: _t('reference'),
                errorText: reference.runes.length > 160 ? _t('length') : null,
              ),
            ),
          ],
          const SizedBox(height: 16),
          FilledButton(
            onPressed: action == 'paid' && !valid ? null : _submit,
            child: Text(_t('confirm')),
          ),
          TextButton(onPressed: _cancel, child: Text(_t('cancel'))),
        ],
      ),
    );
  }
}

// Columns follow AirmiusLanguage (de, en, fr, ar).
const _labels = {
  'title': [
    'Vereinsauszahlungen',
    'Club payouts',
    'Versements aux clubs',
    'مدفوعات الأندية',
  ],
  'reviews': [
    'Kontoprüfungen',
    'Account reviews',
    'Comptes à vérifier',
    'مراجعة الحسابات',
  ],
  'positions': [
    'Verkaufspositionen',
    'Sales items',
    'Articles vendus',
    'عناصر المبيعات',
  ],
  'prev': ['Zurück', 'Previous', 'Précédent', 'السابق'],
  'next': ['Weiter', 'Next', 'Suivant', 'التالي'],
  'reload': ['Neu laden', 'Reload', 'Actualiser', 'إعادة التحميل'],
  'club': ['Verein', 'Club', 'Club', 'النادي'],
  'empty': [
    'Keine offenen Einträge.',
    'No pending entries.',
    'Aucun élément en attente.',
    'لا توجد عناصر معلّقة.',
  ],
  'denied': [
    'Kein Zugriff auf die Vereinsauszahlungen.',
    'Access to club payouts denied.',
    'Accès aux versements refusé.',
    'لا تملك صلاحية الاطلاع على مدفوعات الأندية.',
  ],
  'changed': [
    'Der Eintrag hat sich geändert. Bitte neu laden.',
    'This entry has changed. Please reload.',
    'Cet élément a changé. Actualisez la liste.',
    'تغيّر هذا العنصر. أعد تحميل القائمة.',
  ],
  'wait': [
    'Zu viele Versuche. Bitte später neu laden.',
    'Too many attempts. Reload later.',
    'Trop de tentatives. Réessayez plus tard.',
    'محاولات كثيرة. أعد التحميل لاحقًا.',
  ],
  'ineligible': [
    'Aktion nicht möglich. Prüfe Kontofreigabe, Frist und Bestellstatus.',
    'Action unavailable. Check the account approval, waiting period and order status.',
    'Action impossible. Vérifiez le compte, le délai et la commande.',
    'الإجراء غير متاح. تحقّق من اعتماد الحساب والمهلة وحالة الطلب.',
  ],
  'loadError': [
    'Daten konnten nicht geladen werden.',
    'Could not load data.',
    'Chargement impossible.',
    'تعذّر تحميل البيانات.',
  ],
  'uncertain': [
    'Keine Bestätigung erhalten. Lade die Liste neu und prüfe den Stand vor einer weiteren Aktion.',
    'No confirmation received. Reload and verify the status before taking further action.',
    'Confirmation non reçue. Actualisez et vérifiez le statut avant toute autre action.',
    'لم يصل تأكيد. أعد تحميل القائمة وتحقّق من الحالة قبل أي إجراء آخر.',
  ],
  'done': [
    'Änderung gespeichert.',
    'Change saved.',
    'Modification enregistrée.',
    'تم حفظ التغيير.',
  ],
  'own': [
    'Eine andere Person muss dieses Konto prüfen.',
    'Another person must review this account.',
    'Une autre personne doit vérifier ce compte.',
    'يجب أن يراجع شخص آخر هذا الحساب.',
  ],
  'missing': [
    'Kein bestätigtes Vereinskonto.',
    'No verified club account.',
    'Aucun compte de club vérifié.',
    'لا يوجد حساب معتمد للنادي.',
  ],
  'mismatch': [
    'Bitte die Kontozuordnung prüfen. Für diesen Verein fehlen gültige Überweisungsdaten.',
    'Check the assigned account. Valid transfer details are missing for this club.',
    'Vérifiez le compte associé. Les coordonnées du virement sont manquantes ou incorrectes.',
    'تحقّق من الحساب المرتبط. لا توجد بيانات تحويل صالحة لهذا النادي.',
  ],
  'purpose': [
    'Verwendungszweck',
    'Transfer memo',
    'Motif du virement',
    'الغرض من التحويل',
  ],
  'proof': [
    'Prüfe am Banknachweis, ob diese IBAN dem Verein gehört.',
    'Check the bank document to verify that this IBAN belongs to the club.',
    'Vérifiez sur le justificatif bancaire que cet IBAN appartient au club.',
    'تحقّق من وثيقة البنك أن رقم الحساب الدولي يخص النادي.',
  ],
  'verified': [
    'Kontoinhaberschaft bestätigen',
    'Verify account ownership',
    'Valider le titulaire du compte',
    'اعتماد ملكية الحساب',
  ],
  'rejected': [
    'Konto ablehnen',
    'Reject account',
    'Refuser le compte',
    'رفض الحساب',
  ],
  'prepare': [
    'Überweisung vorbereiten',
    'Prepare transfer',
    'Préparer le virement',
    'تحضير التحويل',
  ],
  'paid': [
    'Als ausgeführt buchen',
    'Record completed transfer',
    'Enregistrer le virement effectué',
    'تسجيل التحويل المنفذ',
  ],
  'release': [
    'Vorbereitung verwerfen',
    'Discard preparation',
    'Annuler la préparation',
    'إلغاء التحضير',
  ],
  'verifiedHint': [
    'Ich habe anhand des Banknachweises geprüft, dass die IBAN dem Verein gehört.',
    'I checked the bank document and confirmed that this IBAN belongs to the club.',
    'Le justificatif bancaire confirme que cet IBAN appartient au club.',
    'تحقّقت من وثيقة البنك أن رقم الحساب الدولي يخص النادي.',
  ],
  'rejectedHint': [
    'Diesen Antrag auf Freigabe des Vereinskontos ablehnen?',
    'Reject this club account request?',
    'Refuser cette demande de validation du compte du club ?',
    'هل تريد رفض طلب اعتماد حساب النادي؟',
  ],
  'prepareHint': [
    'Das bestätigte Konto wird dieser Position zugeordnet. Die Überweisung erfolgt separat bei der Bank.',
    'The verified account will be assigned to this item. Make the transfer separately through the bank.',
    'Le compte vérifié sera associé à cet article. Effectuez le virement séparément auprès de la banque.',
    'سيُربط الحساب المعتمد بهذا العنصر. نفّذ التحويل بشكل منفصل لدى البنك.',
  ],
  'paidHint': [
    'Nur bestätigen, wenn die Bank die Überweisung bereits ausgeführt hat. Die App erfasst den Vorgang.',
    'Confirm only if the bank has already made the transfer. The app records the transaction.',
    'Confirmez uniquement si la banque a déjà effectué le virement. L’application enregistre l’opération.',
    'أكّد فقط إذا كان البنك قد نفّذ التحويل بالفعل. يسجّل التطبيق العملية.',
  ],
  'releaseHint': [
    'Nur verwerfen, wenn die Überweisung nicht ausgeführt wurde. Dies storniert keinen Bankauftrag.',
    'Discard only if the transfer has not been made. This does not cancel a bank order.',
    'Annulez la préparation uniquement si le virement n’a pas été effectué. Cela n’annule aucun ordre bancaire.',
    'ألغِ التحضير فقط إذا لم يُنفَّذ التحويل. لن يُلغى أي أمر مصرفي.',
  ],
  'reference': [
    'Bankreferenz',
    'Bank reference',
    'Référence bancaire',
    'المرجع المصرفي',
  ],
  'length': [
    'Höchstens 160 Zeichen.',
    'Up to 160 characters.',
    '160 caractères maximum.',
    '١٦٠ حرفًا كحد أقصى.',
  ],
  'confirm': ['Bestätigen', 'Confirm', 'Confirmer', 'تأكيد'],
  'cancel': ['Abbrechen', 'Cancel', 'Annuler', 'إلغاء'],
};
