import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_commerce_operations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  bool allowed = true;
  bool expose = true;
  bool empty = false;
  final paths = <String>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    if (!allowed) {
      return const AirmiusApiResponse(
        statusCode: 403,
        body: '{"message":"Denied"}',
      );
    }
    final report = request.path.endsWith('/oss-report');
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': report
            ? [
                if (!empty)
                  for (final c in ['EUR', 'USD'])
                    {
                      'country': 'DE',
                      'currency': c,
                      'orders_count': 2,
                      'gross_cents': 2392,
                      'net_cents': 2010,
                      'tax_cents': 382,
                    },
              ]
            : {
                if (request.path.endsWith('/catalog') && expose)
                  'can_view_commerce_reports': true,
              },
      }),
    );
  }
}

Future<void> _mount(
  WidgetTester tester,
  _Transport transport, {
  AirmiusLanguage language = AirmiusLanguage.de,
}) async {
  await tester.binding.setSurfaceSize(const Size(320, 640));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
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
          builder: (context, child) => Directionality(
            textDirection: language == AirmiusLanguage.ar
                ? TextDirection.rtl
                : TextDirection.ltr,
            child: child!,
          ),
          home: const AdminCommerceOperationsScreen(),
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
  testWidgets('Only a permitted administrator sees the extra menu', (
    tester,
  ) async {
    final api = _Transport()..expose = false;
    await _mount(tester, api);
    expect(find.text('Berichte und Verwaltung'), findsNothing);
    expect(api.paths.where((s) => s.endsWith('/oss-report')), isEmpty);
    expect(tester.takeException(), isNull);
  });
  testWidgets(
    'Open the report on demand, separate currencies and remove data on access loss',
    (tester) async {
      final api = _Transport();
      await _mount(tester, api);
      final loaded = api.paths.length;
      expect(loaded, greaterThanOrEqualTo(2));
      await _tap(tester, find.text('Berichte und Verwaltung'));
      for (final item in [
        'Lager',
        'Anbieterprofil und Standorte',
        'Werbestatistik',
        'Vereinskonten und Auszahlungen',
      ]) {
        expect(find.text(item), findsWidgets);
      }
      expect(api.paths, hasLength(loaded));
      await _tap(tester, find.text('OSS · Länder und Währungen'));
      expect(api.paths, hasLength(loaded + 1));
      expect(api.paths.last, endsWith('/oss-report'));
      expect(find.text('DE · EUR'), findsOneWidget);
      expect(find.text('DE · USD'), findsOneWidget);
      expect(find.textContaining('23,92'), findsNWidgets(2));
      api.allowed = false;
      await _tap(tester, find.byIcon(Icons.refresh));
      expect(find.text('DE · EUR'), findsNothing);
      expect(
        find.text('Die Übersicht konnte nicht geladen werden.'),
        findsOneWidget,
      );
      api.allowed = true;
      api.empty = true;
      await _tap(tester, find.byIcon(Icons.refresh).last);
      expect(
        find.text('Keine abgeschlossenen Bestellungen mit Steuerland.'),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets('Arabic report in a right to left narrow window', (tester) async {
    await _mount(tester, _Transport(), language: AirmiusLanguage.ar);
    await _tap(tester, find.text('التقارير والإدارة'));
    await _tap(tester, find.text('OSS · البلدان والعملات'));
    expect(find.text('DE · EUR'), findsOneWidget);
    expect(find.text('الضريبة'), findsNWidgets(2));
    expect(tester.takeException(), isNull);
  });
}
