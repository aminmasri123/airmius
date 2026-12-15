import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/screens/billing_detail_screen.dart';
import 'package:airmius/screens/member_invoices_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

final _invoice = <String, dynamic>{
  'id': 7,
  'kind': 'club_invoice',
  'number': 'V-2026-7',
  'title': 'Jahresbeitrag',
  'status': 'open',
  'status_label': 'Teilweise bezahlt',
  'amount_cents': 3600,
  'currency': 'EUR',
  'received_amount': '10.00',
  'is_partially_paid': true,
  'outstanding_amount': '26.00',
  'issued_at': '2026-10-09',
  'due_at': '2026-10-31',
  'billing_period_start': '2026-01-01',
  'billing_period_end': '2026-12-31',
  'club': {'name': 'Mein Verein'},
};

class _Transport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  bool failNextList = false;
  Map<String, dynamic>? refreshed;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path == '/api/v1/billing/invoices/7') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({'data': refreshed}),
      );
    }
    if (failNextList) {
      failNextList = false;
      return const AirmiusApiResponse(statusCode: 403, body: '{}');
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode(
        request.method == 'POST'
            ? {'message': 'Sent'}
            : {
                'data': [
                  {
                    ..._invoice,
                    if (request.query['page'] == '2') ...{
                      'is_partially_paid': false,
                      'status_label': 'Offen',
                      'received_amount': '0.00',
                      'outstanding_amount': '36.00',
                    },
                    'number': request.query['page'] == '2'
                        ? 'V-2026-8'
                        : 'V-2026-7',
                  },
                ],
                'meta': {
                  'current_page': int.tryParse(request.query['page'] ?? '1'),
                  'last_page': 2,
                },
              },
      ),
    );
  }
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen,
  _Transport transport, {
  AirmiusLanguage language = AirmiusLanguage.de,
  double scale = 1,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          theme: AirmiusTheme.dark(),
          home: screen,
          builder: (context, child) => Directionality(
            textDirection: language.isRtl
                ? TextDirection.rtl
                : TextDirection.ltr,
            child: MediaQuery(
              data: MediaQuery.of(
                context,
              ).copyWith(textScaler: TextScaler.linear(scale)),
              child: child!,
            ),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

BillingDetailScreen _detail(Map<String, dynamic> json) => BillingDetailScreen(
  title: 'V-2026-7',
  body: '',
  status: 'open',
  amount: '36,00 EUR',
  icon: Icons.receipt_long_outlined,
  invoice: AirmiusInvoice.fromJson(json),
);

void main() {
  testWidgets(
    'a mismatched refresh keeps the right invoice and its draft, a confirmed change updates both views',
    (tester) async {
      final transport = _Transport()
        ..refreshed = {
          ..._invoice,
          'kind': 'subscription_invoice',
          'number': 'Not this one',
        };
      await _pump(tester, const MemberInvoicesScreen(), transport);
      await tester.tap(find.text('V-2026-7'));
      await tester.pumpAndSettle();
      await tester.enterText(find.byType(TextField), 'Eine Frage zur Rechnung');
      await tester.tap(find.byTooltip('Rechnung aktualisieren'));
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['kind'], 'club_invoice');
      expect(find.text('Not this one'), findsNothing);
      expect(
        find.textContaining('Aktualisieren fehlgeschlagen'),
        findsOneWidget,
      );
      expect(find.text('26,00 EUR'), findsOneWidget);
      transport.refreshed = {
        ..._invoice,
        'status': 'paid',
        'status_label': 'Bezahlt',
        'outstanding_amount': '0.00',
        'received_amount': '36.00',
        'is_partially_paid': false,
      };
      await tester.tap(find.byTooltip('Rechnung aktualisieren'));
      await tester.pumpAndSettle();
      expect(find.textContaining('Aktualisieren fehlgeschlagen'), findsNothing);
      expect(find.text('Eine Frage zur Rechnung'), findsOneWidget);
      expect(find.text('0,00 EUR'), findsOneWidget);
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(find.textContaining('Bezahlt'), findsOneWidget);
      expect(find.textContaining('26,00 EUR'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'retrying a failed refresh replaces the list instead of loading the next page',
    (tester) async {
      final transport = _Transport();
      await _pump(tester, const MemberInvoicesScreen(), transport);
      transport.failNextList = true;
      tester.state<RefreshIndicatorState>(find.byType(RefreshIndicator)).show();
      await tester.pumpAndSettle();
      await tester.tap(find.text('Erneut versuchen'));
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['page'], '1');
      expect(find.text('V-2026-7'), findsOneWidget);
      expect(find.text('V-2026-8'), findsNothing);
    },
  );
  for (final (language, label, download) in [
    (AirmiusLanguage.de, 'Meine Rechnungen', 'Rechnung herunterladen'),
    (AirmiusLanguage.en, 'My invoices', 'Download invoice'),
    (AirmiusLanguage.fr, 'Mes factures', 'Télécharger la facture'),
    (AirmiusLanguage.ar, 'فواتيري', 'تنزيل الفاتورة'),
  ]) {
    testWidgets(
      'T37-07 large text permits invoice selection and reading in ${language.name}',
      (tester) async {
        await _pump(
          tester,
          const MemberInvoicesScreen(),
          _Transport(),
          language: language,
          scale: 2,
        );
        expect(find.text(label), findsOneWidget);
        await tester.tap(find.text('V-2026-7'));
        await tester.pumpAndSettle();
        final action = find.text(download);
        await tester.ensureVisible(action);
        await tester.pumpAndSettle();
        expect(action.hitTestable(), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }
  testWidgets(
    'real invoice details replace subscription placeholder controls',
    (tester) async {
      await _pump(tester, _detail(_invoice), _Transport());
      expect(find.text('01.01.2026 - 31.12.2026'), findsOneWidget);
      expect(find.text('31.10.2026'), findsOneWidget);
      expect(find.text('Restbetrag'), findsOneWidget);
      expect(find.text('26,00 EUR'), findsOneWidget);
      expect(find.text('Rechnung herunterladen'), findsOneWidget);
      expect(find.byType(Switch), findsNothing);
      expect(find.textContaining('Kündigen'), findsNothing);
      expect(find.textContaining('UI-AKTION'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'member question uses the actual invoice endpoint and reports success',
    (tester) async {
      final transport = _Transport();
      await _pump(tester, _detail(_invoice), transport);
      await tester.enterText(
        find.byType(TextField),
        'Bitte den Rechnungsbetrag pruefen.',
      );
      await tester.ensureVisible(find.text('Nachricht senden'));
      await tester.tap(find.text('Nachricht senden'));
      await tester.pumpAndSettle();
      expect(
        transport.requests.single.path,
        '/api/v1/billing/invoices/club_invoice/7/question',
      );
      expect(
        transport.requests.single.body?['message'],
        'Bitte den Rechnungsbetrag pruefen.',
      );
      expect(find.text('Nachricht an den Verein gesendet.'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('invoices list paginates and opens the selected actual invoice', (
    tester,
  ) async {
    final transport = _Transport();
    await _pump(tester, const MemberInvoicesScreen(), transport);
    expect(find.text('V-2026-7'), findsOneWidget);
    expect(find.text('Restbetrag: 26,00 EUR'), findsOneWidget);
    await tester.tap(find.text('Weitere laden'));
    await tester.pumpAndSettle();
    expect(transport.requests.last.query['page'], '2');
    expect(find.text('V-2026-8'), findsOneWidget);
    expect(find.textContaining('Restbetrag:'), findsOneWidget);
    expect(find.text('Restbetrag: 36,00 EUR'), findsNothing);
    await tester.tap(find.text('V-2026-8'));
    await tester.pumpAndSettle();
    expect(find.text('Rechnung herunterladen'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'subscription invoice retains its kind without a club question form',
    (tester) async {
      await _pump(
        tester,
        _detail({..._invoice, 'kind': 'subscription_invoice'}),
        _Transport(),
      );
      expect(find.byType(TextField), findsNothing);
      expect(find.text('Rechnung herunterladen'), findsOneWidget);
    },
  );
}
