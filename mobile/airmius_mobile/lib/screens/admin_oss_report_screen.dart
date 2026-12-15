import 'package:flutter/material.dart';
import 'package:intl/intl.dart' show NumberFormat;

import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';
import '../widgets/airmius_widgets.dart';

typedef CommerceReportLabels = ({
  String title,
  String subtitle,
  String gross,
  String tax,
  String net,
  String orders,
  String empty,
  String failed,
  String unknown,
  String admin,
  String warehouse,
  String provider,
  String ads,
  String clubs,
});

CommerceReportLabels commerceReportLabels(BuildContext context) =>
    switch (AirmiusScope.of(context).language) {
      AirmiusLanguage.de => (
        title: 'OSS · Länder und Währungen',
        subtitle:
            'Abgeschlossene Bestellungen mit Steuerland, je Währung getrennt.',
        gross: 'Brutto',
        tax: 'Steuer',
        net: 'Netto',
        orders: 'Bestellungen',
        empty: 'Keine abgeschlossenen Bestellungen mit Steuerland.',
        failed: 'Die Übersicht konnte nicht geladen werden.',
        unknown: 'Währung unbekannt',
        admin: 'Berichte und Verwaltung',
        warehouse: 'Lager',
        provider: 'Anbieterprofil und Standorte',
        ads: 'Werbestatistik',
        clubs: 'Vereinskonten und Auszahlungen',
      ),
      AirmiusLanguage.en => (
        title: 'OSS · Countries and currencies',
        subtitle: 'Completed orders with a tax country, grouped by currency.',
        gross: 'Gross',
        tax: 'Tax',
        net: 'Net',
        orders: 'Orders',
        empty: 'No completed orders with a tax country.',
        failed: 'Unable to load the report.',
        unknown: 'Unknown currency',
        admin: 'Reports and administration',
        warehouse: 'Warehouses',
        provider: 'Provider profile and locations',
        ads: 'Advertising statistics',
        clubs: 'Club accounts and payouts',
      ),
      AirmiusLanguage.fr => (
        title: 'OSS · Pays et devises',
        subtitle:
            'Commandes terminées avec pays de taxation, regroupées par devise.',
        gross: 'TTC',
        tax: 'Taxe',
        net: 'HT',
        orders: 'Commandes',
        empty: 'Aucune commande terminée avec un pays de taxation.',
        failed: 'Impossible de charger le rapport.',
        unknown: 'Devise inconnue',
        admin: 'Rapports et gestion',
        warehouse: 'Entrepôts',
        provider: 'Profil et sites du fournisseur',
        ads: 'Statistiques publicitaires',
        clubs: 'Comptes et versements des clubs',
      ),
      AirmiusLanguage.ar => (
        title: 'OSS · البلدان والعملات',
        subtitle: 'الطلبات المكتملة ذات البلد الضريبي، مجمّعة حسب العملة.',
        gross: 'الإجمالي',
        tax: 'الضريبة',
        net: 'الصافي',
        orders: 'الطلبات',
        empty: 'لا توجد طلبات مكتملة ذات بلد ضريبي.',
        failed: 'تعذّر تحميل التقرير.',
        unknown: 'عملة غير معروفة',
        admin: 'التقارير والإدارة',
        warehouse: 'المستودعات',
        provider: 'ملف المورّد والمواقع',
        ads: 'إحصاءات الإعلانات',
        clubs: 'حسابات الأندية ومدفوعاتها',
      ),
    };

class AdminOssReportScreen extends StatefulWidget {
  const AdminOssReportScreen({super.key});

  @override
  State<AdminOssReportScreen> createState() => _AdminOssReportScreenState();
}

typedef _Total = ({
  String country,
  String currency,
  int count,
  int gross,
  int net,
  int tax,
});

class _AdminOssReportScreenState extends State<AdminOssReportScreen> {
  Future<List<_Total>>? _future;

  Future<List<_Total>> _load() async {
    final services = AirmiusServicesScope.of(context);
    final client = services.clientForSession(services.authState.session);
    final response = await client.adminCommerceOssReport();
    return [
      for (final row in response['data'] as List)
        (
          country: row['country'] as String,
          currency: row['currency'] as String,
          count: row['orders_count'] as int,
          gross: row['gross_cents'] as int,
          net: row['net_cents'] as int,
          tax: row['tax_cents'] as int,
        ),
    ];
  }

  void _reload() {
    setState(() {
      _future = null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final i18n = AirmiusScope.of(context);
    final labels = commerceReportLabels(context);
    return Scaffold(
      appBar: AppBar(
        title: Text(labels.title),
        actions: [
          IconButton(
            onPressed: _reload,
            icon: const Icon(Icons.refresh),
            tooltip: i18n.t('common.refresh'),
          ),
        ],
      ),
      body: SafeArea(
        child: FutureBuilder<List<_Total>>(
          // Subscribe in the same frame so even an immediate failure is handled.
          future: _future ??= _load(),
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const Center(child: CircularProgressIndicator());
            }
            if (snapshot.hasError) {
              return Center(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.all(16),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(labels.failed),
                      TextButton.icon(
                        onPressed: _reload,
                        icon: const Icon(Icons.refresh),
                        label: Text(i18n.t('common.retry')),
                      ),
                    ],
                  ),
                ),
              );
            }
            final rows = snapshot.requireData;
            return ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: rows.length + 1,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (context, index) {
                if (index == 0) {
                  return Text(rows.isEmpty ? labels.empty : labels.subtitle);
                }
                final row = rows[index - 1];
                final valid = RegExp(r'^[A-Z]{3}$').hasMatch(row.currency);
                final money = NumberFormat.currency(
                  locale: i18n.language.name,
                  name: valid ? row.currency : '',
                  decimalDigits: 2,
                );
                return AirmiusPanel(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      Wrap(
                        alignment: WrapAlignment.spaceBetween,
                        spacing: 10,
                        runSpacing: 4,
                        children: [
                          Text(
                            '${row.country} · ${row.currency}',
                            textDirection: TextDirection.ltr,
                            style: Theme.of(context).textTheme.titleMedium,
                          ),
                          Text('${labels.orders} · ${row.count}'),
                        ],
                      ),
                      const Divider(),
                      if (!valid)
                        Text(labels.unknown)
                      else
                        for (final (label, cents) in [
                          (labels.gross, row.gross),
                          (labels.net, row.net),
                          (labels.tax, row.tax),
                        ])
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 3),
                            child: Wrap(
                              alignment: WrapAlignment.spaceBetween,
                              spacing: 8,
                              children: [
                                Text(label),
                                Text(
                                  money.format(cents / 100),
                                  style: TextStyle(
                                    fontWeight: label == labels.gross
                                        ? FontWeight.bold
                                        : FontWeight.normal,
                                  ),
                                ),
                              ],
                            ),
                          ),
                    ],
                  ),
                );
              },
            );
          },
        ),
      ),
    );
  }
}
