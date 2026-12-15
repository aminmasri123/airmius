import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show NumberFormat;

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

class AdminAdReportScreen extends StatelessWidget {
  const AdminAdReportScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final services = AirmiusServicesScope.of(context);
    return ListenableBuilder(
      listenable: services.authState,
      builder: (context, _) {
        final session = services.authState.session;
        return _Report(
          key: ObjectKey(session),
          client: services.clientForSession(session),
        );
      },
    );
  }
}

class _Report extends StatefulWidget {
  const _Report({required super.key, required this.client});
  final AirmiusApiClient client;
  @override
  State<_Report> createState() => _ReportState();
}

typedef _Row = Map<String, dynamic>;

class _ReportState extends State<_Report> {
  final _search = TextEditingController();
  final _scroll = ScrollController();
  bool _diagnostics = false;
  bool _invalid = false;
  String _term = '', _status = '';
  int _page = 1;
  Future<_Row>? _report;

  AirmiusLanguage get _language => AirmiusScope.of(context).language;
  String t(String key) => _copy[key]?[_language.index] ?? key;

  @override
  void dispose() {
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<_Row> _load() async {
    final result = await widget.client.adminCommerceAdReport(
      query: {
        'campaigns_page': _page.toString(),
        if (_term.isNotEmpty) 'campaigns_search': _term,
        if (_status.isNotEmpty) 'campaigns_status': _status,
      },
    );
    final data = result['data'];
    if (data is! _Row ||
        data['report'] is! _Row ||
        data['pagination'] is! _Row ||
        data['diagnostics'] is! List ||
        data['placements'] is! List) {
      throw const FormatException();
    }
    return data;
  }

  void _reload({int? page, String? status, bool reset = false}) {
    if (reset) _search.clear();
    final term = _search.text.trim();
    if (term.runes.length > 200) {
      setState(() => _invalid = true);
      return;
    }
    FocusScope.of(context).unfocus();
    if (_scroll.hasClients) _scroll.jumpTo(0);
    setState(() {
      _invalid = false;
      _page = reset || term != _term || status != null ? 1 : page ?? _page;
      _term = term;
      _status = reset ? '' : status ?? _status;
      _report = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(t('title')),
        actions: [
          IconButton(
            onPressed: _reload,
            icon: const Icon(Icons.refresh),
            tooltip: t('reload'),
          ),
        ],
      ),
      body: SafeArea(
        child: FutureBuilder<_Row>(
          future: _report ??= _load(),
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (!snapshot.hasData) {
              final error = snapshot.error;
              final denied =
                  error is AirmiusApiException &&
                  [401, 403].contains(error.statusCode);
              return Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(t(denied ? 'denied' : 'error')),
                      OutlinedButton(
                        onPressed: _reload,
                        child: Text(t('reload')),
                      ),
                      if (!denied &&
                          (_term.isNotEmpty ||
                              _status.isNotEmpty ||
                              _page != 1))
                        TextButton(
                          onPressed: () => _reload(reset: true),
                          child: Text(t('reset')),
                        ),
                    ],
                  ),
                ),
              );
            }
            final data = snapshot.requireData;
            return ListView(
              controller: _scroll,
              padding: const EdgeInsets.all(12),
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    for (final section in [false, true])
                      ChoiceChip(
                        label: Text(t(section ? 'diagnostics' : 'summary')),
                        selected: _diagnostics == section,
                        onSelected: (_) =>
                            setState(() => _diagnostics = section),
                      ),
                  ],
                ),
                const SizedBox(height: 12),
                if (_diagnostics) ..._campaigns(data) else ..._summary(data),
              ],
            );
          },
        ),
      ),
    );
  }

  Widget _heading(String label) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 8),
    child: Text(label, style: Theme.of(context).textTheme.titleMedium),
  );

  Widget _line(String name, String value) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 3),
    child: Wrap(
      alignment: WrapAlignment.spaceBetween,
      spacing: 10,
      children: [
        Text(t(name)),
        Text(value, style: const TextStyle(fontWeight: FontWeight.w600)),
      ],
    ),
  );

  String get _locale => _language.locale.languageCode;
  String _money(num cents) => NumberFormat.currency(
    locale: _locale,
    name: 'EUR',
    symbol: '€',
  ).format(cents / 100);
  String _number(num value) =>
      NumberFormat.decimalPattern(_locale).format(value);
  Widget _card(List<Widget> children) => Card(
    child: Padding(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: children,
      ),
    ),
  );

  List<Widget> _metrics(_Row item) {
    final views = item['impressions'] as num;
    final clicks = item['clicks'] as num;
    final rate = NumberFormat.decimalPercentPattern(
      locale: _locale,
      decimalDigits: 2,
    );
    return [
      _line('impressions', _number(views)),
      _line('clicks', _number(clicks)),
      _line('ctr', rate.format(views > 0 ? clicks / views : 0)),
      if (item['leads'] != null) _line('leads', _number(item['leads'])),
      if (item['sales'] != null) _line('sales', _number(item['sales'])),
      if (item['cost_cents'] != null) _line('cost', _money(item['cost_cents'])),
      if (item['spent_cents'] != null)
        _line('spent', _money(item['spent_cents'])),
      if (item['budget_cents'] != null)
        _line('budget', _money(item['budget_cents'])),
    ];
  }

  List<Widget> _summary(_Row data) {
    final report = data['report'] as _Row;
    final placements = (data['placements'] as List).whereType<_Row>();
    return [
      _card([
        _heading(t('all')),
        _line('active', _number(report['active'])),
        ..._metrics(report),
      ]),
      _heading(t('placement_window')),
      if (placements.isEmpty) Text(t('empty')),
      for (final item in placements)
        _card([_heading(t(item['placement'])), ..._metrics(item)]),
    ];
  }

  List<Widget> _campaigns(_Row data) {
    final meta = data['pagination'] as _Row;
    final items = (data['diagnostics'] as List).whereType<_Row>();
    final page = meta['current_page'] as int;
    final last = meta['last_page'] as int;
    final statuses = <String>{
      '',
      ...(meta['statuses'] as List).whereType<String>(),
      _status,
    };
    return [
      TextField(
        key: const ValueKey('ad-search'),
        controller: _search,
        textInputAction: TextInputAction.search,
        onSubmitted: (_) => _reload(page: 1),
        onChanged: (_) {
          if (_invalid) setState(() => _invalid = false);
        },
        decoration: InputDecoration(
          labelText: t('search'),
          errorText: _invalid ? t('max') : null,
          suffixIcon: IconButton(
            tooltip: t('search_now'),
            icon: const Icon(Icons.search),
            onPressed: () => _reload(page: 1),
          ),
        ),
      ),
      const SizedBox(height: 8),
      DropdownButtonFormField<String>(
        key: ValueKey('ad-status-$_status'),
        isExpanded: true,
        initialValue: _status,
        items: [
          for (final status in statuses)
            DropdownMenuItem(
              value: status,
              child: Text(t(status.isEmpty ? 'status' : status)),
            ),
        ],
        onChanged: (value) => _reload(status: value),
      ),
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: TextButton(
          onPressed: () => _reload(reset: true),
          child: Text(t('reset')),
        ),
      ),
      Text("${t('total')} · ${_number(meta['total'])}"),
      Wrap(
        crossAxisAlignment: WrapCrossAlignment.center,
        spacing: 6,
        children: [
          IconButton(
            tooltip: t('previous'),
            onPressed: page > 1 ? () => _reload(page: page - 1) : null,
            icon: const Icon(Icons.arrow_back),
          ),
          Text("${t('page')} ${_number(page)} / ${_number(last)}"),
          IconButton(
            tooltip: t('next'),
            onPressed: page < last ? () => _reload(page: page + 1) : null,
            icon: const Icon(Icons.arrow_forward),
          ),
        ],
      ),
      if (items.isEmpty) Text(t('empty')),
      for (final item in items) _campaign(item),
    ];
  }

  Widget _campaign(_Row item) {
    final stats = (item['stats'] as List).whereType<_Row>();
    return _card([
      _heading("${item['name']} · #${item['id']}"),
      Text(
        [
          t(item['placement']),
          t(item['status']),
          if (item['is_internal'] == true) t('internal'),
          if (item['force_priority'] == true) t('prioritized'),
        ].join(' · '),
      ),
      const Divider(),
      for (final reason in (item['reasons'] as List).whereType<String>())
        Text(
          [
            t(reason),
            if (reason == 'scheduled') item['scheduled_for'],
            if (reason == 'conversions') _number(item['conversions_14d']),
          ].join(' · '),
        ),
      const Divider(),
      ..._metrics(item),
      if (item['daily_budget_cents'] > 0) ...[
        _line('today', _money(item['today_spent_cents'])),
        _line('daily', _money(item['daily_budget_cents'])),
        if (item['allowed_spend_cents'] != null)
          _line('allowed', _money(item['allowed_spend_cents'])),
      ],
      if (stats.isNotEmpty)
        ExpansionTile(
          key: ValueKey("ad-stats-${item['id']}"),
          tilePadding: EdgeInsets.zero,
          title: Text(t('stats')),
          expandedCrossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            for (final day in stats) ...[
              _heading(
                MaterialLocalizations.of(
                  context,
                ).formatCompactDate(DateTime.parse(day['date'])),
              ),
              ..._metrics(day),
              const Divider(),
            ],
          ],
        ),
    ]);
  }
}

// Keep these labels local to the read-only commerce report.
const _copy = <String, List<String>>{
  'inactive': ["Inaktiv", "Not active", "Inactive", "غير نشطة"],
  'budget_exhausted': [
    "Gesamtbudget verbraucht",
    "Total budget exhausted",
    "Budget total épuisé",
    "نَفِد إجمالي الميزانية",
  ],
  'throttled': [
    "Ausspielung wegen Tagesverbrauch gedrosselt",
    "Daily spending is slowing delivery",
    "Diffusion ralentie par les dépenses du jour",
    "تقييد العرض بسبب الإنفاق اليومي",
  ],
  'scheduled': [
    "Start geplant",
    "Scheduled start",
    "Début prévu",
    "موعد البدء",
  ],
  'ended': [
    "Laufzeit beendet",
    "Campaign ended",
    "Campagne terminée",
    "انتهت الحملة",
  ],
  'filter_locations': [
    "Regionsfilter",
    "Region filter",
    "Filtre régional",
    "تصفية حسب المنطقة",
  ],
  'filter_excluded_locations': [
    "Ausgeschlossene Regionen",
    "Excluded regions",
    "Régions exclues",
    "مناطق مستبعدة",
  ],
  'filter_interests': [
    "Interessenfilter",
    "Interest filter",
    "Filtre par centres d’intérêt",
    "تصفية حسب الاهتمامات",
  ],
  'filter_excluded_interests': [
    "Ausgeschlossene Interessen",
    "Excluded interests",
    "Centres d’intérêt exclus",
    "اهتمامات مستبعدة",
  ],
  'filter_devices': [
    "Gerätefilter",
    "Device filter",
    "Filtre par appareil",
    "تصفية حسب الجهاز",
  ],
  'filter_languages': [
    "Sprachfilter",
    "Language filter",
    "Filtre par langue",
    "تصفية حسب اللغة",
  ],
  'filter_hours': [
    "Zeitfenster",
    "Time slots",
    "Plages horaires",
    "فترات زمنية",
  ],
  'filter_age': [
    "Altersfilter",
    "Age filter",
    "Filtre par âge",
    "تصفية حسب العمر",
  ],
  'conversions': [
    "Ergebnisse in 14 Tagen",
    "Conversions in 14 days",
    "Conversions en 14 jours",
    "التحويلات في 14 يومًا",
  ],
  'no_conversions': [
    "Keine Ergebnisse in 14 Tagen",
    "No conversions in 14 days",
    "Aucune conversion en 14 jours",
    "لا تحويلات خلال 14 يومًا",
  ],
  'internal_priority': [
    "Interne Priorität mit Häufigkeitsgrenze",
    "Internal priority with frequency cap",
    "Priorité interne avec fréquence limitée",
    "أولوية داخلية مع حدّ للتكرار",
  ],
  'no_restrictions': [
    "Keine erkennbare Einschränkung",
    "No apparent restriction",
    "Aucune restriction détectée",
    "لا توجد قيود ظاهرة",
  ],
  'placement_window': [
    "Platzierungen der letzten 30 Tage",
    "Placements over the last 30 days",
    "Emplacements des 30 derniers jours",
    "مواضع الإعلانات خلال آخر 30 يومًا",
  ],
  'diagnostic_page': [
    "Diagnose der ausgewählten Kampagnen",
    "Diagnostics for the selected campaigns",
    "Diagnostic des campagnes sélectionnées",
    "تشخيص الحملات المحددة",
  ],
  'feed': ["Feed", "Feed", "Fil", "الخلاصة"],
  'sidebar': ["Seitenleiste", "Sidebar", "Barre latérale", "الشريط الجانبي"],
  'marketplace_card': [
    "Marktplatzkarte",
    "Marketplace card",
    "Fiche de la place de marché",
    "بطاقة السوق",
  ],
  'sponsor_section': [
    "Sponsorenbereich",
    "Sponsor section",
    "Espace sponsor",
    "قسم الرعاة",
  ],
  'unknown': ["Sonstige", "Other", "Autre", "أخرى"],
  'active': ["Aktiv", "Active", "Active", "نشطة"],
  'draft': ["Entwurf", "Draft", "Brouillon", "مسودة"],
  'pending_payment': [
    "Zahlung offen",
    "Awaiting payment",
    "En attente de paiement",
    "بانتظار الدفع",
  ],
  'pending_review': [
    "In Prüfung",
    "Pending review",
    "En cours de vérification",
    "قيد المراجعة",
  ],
  'paused': ["Pausiert", "Paused", "En pause", "متوقفة مؤقتًا"],
  'completed': ["Abgeschlossen", "Completed", "Terminée", "مكتملة"],
  'rejected': ["Abgelehnt", "Rejected", "Refusée", "مرفوضة"],
  'title': [
    "Werbestatistik",
    "Ad report",
    "Statistiques publicitaires",
    "إحصائيات الإعلانات",
  ],
  'summary': ["Übersicht", "Overview", "Aperçu", "نظرة عامة"],
  'all': [
    "Alle Kampagnen seit Beginn",
    "All campaigns, all time",
    "Toutes les campagnes depuis le début",
    "جميع الحملات منذ البداية",
  ],
  'diagnostics': ["Diagnose", "Diagnostics", "Diagnostic", "التشخيص"],
  'impressions': ["Impressionen", "Impressions", "Impressions", "مرات الظهور"],
  'clicks': ["Klicks", "Clicks", "Clics", "النقرات"],
  'leads': ["Anfragen", "Leads", "Prospects", "العملاء المحتملون"],
  'sales': ["Verkäufe", "Sales", "Ventes", "المبيعات"],
  'ctr': [
    "Klickrate",
    "Click-through rate",
    "Taux de clics",
    "نسبة النقر إلى الظهور",
  ],
  'cost': ["Kosten", "Cost", "Coût", "التكلفة"],
  'budget': ["Budget", "Budget", "Budget", "الميزانية"],
  'spent': ["Verbraucht", "Spent", "Dépenses", "الإنفاق"],
  'internal': ["Intern", "Internal", "Interne", "داخلية"],
  'prioritized': ["Priorisiert", "Prioritized", "Prioritaire", "ذات أولوية"],
  'today': [
    "Heute verbraucht",
    "Spent today",
    "Dépenses du jour",
    "الإنفاق اليوم",
  ],
  'daily': [
    "Tagesbudget",
    "Daily budget",
    "Budget quotidien",
    "الميزانية اليومية",
  ],
  'allowed': [
    "Richtwert bis jetzt",
    "Pacing allowance so far",
    "Seuil de diffusion actuel",
    "حدّ الإنفاق المرحلي",
  ],
  'stats': [
    "Tageswerte, bis zu 30 Einträge",
    "Daily figures, up to 30 entries",
    "Statistiques par jour, jusqu’à 30 lignes",
    "الإحصائيات اليومية، حتى 30 سجلًا",
  ],
  'status': ["Alle Status", "All statuses", "Tous les statuts", "كل الحالات"],
  'search': [
    "Name oder Überschrift",
    "Name or headline",
    "Nom ou titre",
    "الاسم أو العنوان",
  ],
  'search_now': ["Suchen", "Search", "Rechercher", "بحث"],
  'reset': ["Zurücksetzen", "Reset", "Réinitialiser", "إعادة ضبط"],
  'max': [
    "Höchstens 200 Zeichen",
    "Up to 200 characters",
    "200 caractères maximum",
    "200 حرف كحد أقصى",
  ],
  'empty': ["Keine Treffer", "No results", "Aucun résultat", "لا نتائج"],
  'page': ["Seite", "Page", "Page", "صفحة"],
  'total': ["Kampagnen", "Campaigns", "Campagnes", "حملات"],
  'next': ["Weiter", "Next", "Suivante", "التالية"],
  'previous': ["Zurück", "Previous", "Précédente", "السابقة"],
  'reload': ["Aktualisieren", "Refresh", "Actualiser", "تحديث"],
  'error': [
    "Statistik konnte nicht geladen werden.",
    "Unable to load the report.",
    "Impossible de charger le rapport.",
    "تعذّر تحميل التقرير.",
  ],
  'denied': [
    "Kein Zugriff auf die Statistik.",
    "No access to this report.",
    "Accès à ce rapport refusé.",
    "ليس لديك صلاحية لعرض التقرير.",
  ],
};
