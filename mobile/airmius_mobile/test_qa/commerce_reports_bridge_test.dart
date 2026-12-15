import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/admin_commerce_operations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String suffix) async {
  final state = Platform.environment['QA_BRIDGE_DIR']!;
  final base = Platform.environment['QA_BRIDGE_URL']!;
  expect(base, 'http://127.0.0.1:45246');
  expect(suffix, matches(r'^[a-f0-9]{10}$'));
  final local = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await local.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    await response.drain<void>();
  } finally {
    local.close(force: true);
  }
  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final transport = AirmiusHttpTransport(baseUrl: base);
  final client = AirmiusApiClient(baseUrl: base, transport: transport);
  final login = await client.login(
    email: 'qa-reports-$suffix@airmius.test',
    password: credentials['password'],
  );
  return AirmiusApiClient(
    baseUrl: base,
    transport: transport,
    token: login['data']['token'] as String,
  );
}

void main() {
  LocalWidgetBinding();
  testWidgets(
    'Admin opens all six sections via the catalog on one Laravel session',
    (tester) async {
      final data = jsonDecode(Platform.environment['QA_REPORT_SAMPLE']!);
      final key = data['key'] as String;
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final admin = (await tester.runAsync(() => _signIn(key)))!;
      try {
        final ui = await pumpLocalScreen(
          tester,
          admin,
          const AdminCommerceOperationsScreen(),
        );

        final paths = <String>[];
        ui.dropReply = (request, response) {
          expect(request.method, 'GET');
          paths.add(request.path);
          return false;
        };
        Future<void> tap(Finder item) async {
          await Scrollable.ensureVisible(tester.element(item), alignment: 0.5);
          await tester.pumpAndSettle();
          await tester.tap(item);
          await ui.settle(tester);
        }

        await tap(find.text('Berichte und Verwaltung'));
        expect(paths, isEmpty);
        for (final (label, path) in [
          ('OSS · Länder und Währungen', 'oss-report'),
          ('Vereinskonten und Auszahlungen', 'club-payouts'),
          ('Werbestatistik', 'ad-report'),
          ('Lager', 'locations'),
          ('Anbieterprofil und Standorte', 'locations'),
        ]) {
          paths.clear();
          await tap(find.widgetWithText(ListTile, label));
          expect(
            paths,
            contains('/api/v1/admin/commerce/$path'),
            reason: label,
          );
          if (path == 'oss-report') {
            expect(find.text('DE · EUR'), findsOneWidget);
            expect(find.text('DE · USD'), findsOneWidget);
            expect(find.textContaining('23,92'), findsOneWidget);
            expect(find.textContaining('11,96'), findsOneWidget);
          }
          if (path == 'club-payouts') {
            expect(find.text('Kontoprüfungen'), findsOneWidget);
            await tap(find.text('Verkaufspositionen'));
            expect(find.text('Keine offenen Einträge.'), findsOneWidget);
          }
          expect(tester.takeException(), isNull);
          await tester.tap(find.byType(BackButton));
          await ui.settle(tester);
        }
      } finally {
        await tester.runAsync(admin.logout);
      }
    },
  );
}
