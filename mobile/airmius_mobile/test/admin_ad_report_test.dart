import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_ad_report_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _Ads implements AirmiusApiTransport {
  int code = 200;
  final queries = <Map<String, String>>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    expect(request.path, '/api/v1/admin/commerce/ad-report');
    expect(request.method, 'GET');
    queries.add(request.query);
    final page = int.parse(request.query['campaigns_page']!);
    final empty = request.query['campaigns_search'] == 'missing';
    const stats = {'impressions': 100, 'clicks': 5, 'spent_cents': 125};
    return AirmiusApiResponse(
      statusCode: code,
      body: jsonEncode({
        'data': {
          'report': {...stats, 'active': 10, 'budget_cents': 2000},
          'placements': [
            {
              'placement': 'feed',
              'impressions': 0,
              'clicks': 0,
              'leads': 9,
              'sales': 12,
              'cost_cents': 300,
            },
          ],
          'pagination': {
            'current_page': page,
            'last_page': empty ? 1 : 6,
            'total': empty ? 0 : 101,
            'statuses': ['paused', 'active'],
          },
          'diagnostics': [
            if (!empty)
              {
                ...stats,
                'name': page == 6 ? 'Älteste Kampagne' : 'Eingang',
                'id': 7 - page,
                'status': 'active',
                'placement': 'sidebar',
                'is_internal': false,
                'force_priority': false,
                'reasons': ['filter_locations', 'conversions'],
                'conversions_14d': 8,
                'today_spent_cents': 120,
                'daily_budget_cents': 400,
                'allowed_spend_cents': 300,
                'budget_cents': 2000,
                'stats': [
                  for (int i = 1; i <= 30; i++)
                    {
                      ...stats,
                      'date': '2026-04-${i.toString().padLeft(2, '0')}',
                    },
                ],
              },
          ],
        },
      }),
    );
  }
}

Future<void> _mount(
  WidgetTester tester,
  _Ads ads,
  AirmiusLanguage language,
) async {
  await tester.binding.setSurfaceSize(const Size(320, 640));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: ads,
    tokenStore: AirmiusMemoryTokenStore(),
  );
  addTearDown(services.authState.dispose);
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          locale: language.locale,
          supportedLocales: [language.locale],
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: const AdminAdReportScreen(),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T33-21 ad statistics and diagnostics reach the last campaign and daily figure',
    (tester) async {
      final ads = _Ads();
      await _mount(tester, ads, AirmiusLanguage.en);
      expect(find.text('5.00%'), findsOneWidget);
      expect(find.text('0.00%'), findsOneWidget);
      expect(find.text('Feed'), findsOneWidget);
      expect(find.text('Sales'), findsOneWidget);
      await _tap(tester, find.text('Diagnostics'));
      for (int page = 2; page <= 6; page++) {
        await _tap(tester, find.byTooltip('Next'));
        expect(ads.queries.last['campaigns_page'], '$page');
      }
      expect(find.textContaining('Älteste Kampagne'), findsOneWidget);
      expect(find.textContaining('Conversions in 14 days · 8'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('ad-stats-1')));
      final date = MaterialLocalizations.of(
        tester.element(find.byType(AdminAdReportScreen)),
      ).formatCompactDate(DateTime(2026, 4, 30));
      expect(find.text(date), findsOneWidget);
      await tester.ensureVisible(find.text(date));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.text('Daily figures, up to 30 entries'));
      await tester.pumpAndSettle();
      await tester.scrollUntilVisible(
        find.byTooltip('Previous'),
        -300,
        scrollable: find.byType(Scrollable).first,
      );
      await _tap(tester, find.byTooltip('Previous'));
      expect(ads.queries.last['campaigns_page'], '5');
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T33-21 status, search, reset and access revocation discard old results',
    (tester) async {
      final ads = _Ads();
      await _mount(tester, ads, AirmiusLanguage.de);
      await _tap(tester, find.text('Diagnose'));
      await _tap(tester, find.byTooltip('Weiter'));
      await _tap(tester, find.text('Alle Status').last);
      await _tap(tester, find.text('Pausiert').last);
      expect(ads.queries.last, {
        'campaigns_page': '1',
        'campaigns_status': 'paused',
      });
      final search = find.byKey(const ValueKey('ad-search'));
      await tester.enterText(search, '😃' * 201);
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(find.text('Höchstens 200 Zeichen'), findsOneWidget);
      expect(ads.queries, hasLength(3));
      await tester.enterText(search, 'missing');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(ads.queries.last['campaigns_search'], 'missing');
      expect(find.text('Keine Treffer'), findsOneWidget);
      await _tap(tester, find.text('Zurücksetzen'));
      expect(ads.queries.last, {'campaigns_page': '1'});
      expect(find.textContaining('Eingang'), findsOneWidget);
      ads.code = 403;
      await _tap(tester, find.byTooltip('Aktualisieren'));
      expect(find.textContaining('Eingang'), findsNothing);
      expect(find.text('Kein Zugriff auf die Statistik.'), findsOneWidget);
      ads.code = 200;
      await _tap(tester, find.text('Aktualisieren'));
      expect(find.textContaining('Eingang'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  for (final (language, label, reason) in [
    (AirmiusLanguage.fr, 'Diagnostic', 'Filtre régional'),
    (AirmiusLanguage.ar, 'التشخيص', 'تصفية حسب المنطقة'),
  ]) {
    testWidgets('T33-21 translated diagnostics in ${language.name}', (
      tester,
    ) async {
      await _mount(tester, _Ads(), language);
      expect(
        Directionality.of(tester.element(find.text(label))),
        language.isRtl ? TextDirection.rtl : TextDirection.ltr,
      );
      await _tap(tester, find.text(label));
      expect(find.text(reason), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
}
