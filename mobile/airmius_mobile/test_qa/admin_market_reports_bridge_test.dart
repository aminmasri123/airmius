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
  expect(base, anyOf('http://127.0.0.1:45211', 'http://127.0.0.1:43211'));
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
  testWidgets('Admin reports use separate result pages on the local server', (
    tester,
  ) async {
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
        const AdminCommerceOperationsScreen(initialSection: 'seller_reports'),
      );
      final sizes = <int>[];
      final timers = <int>[];
      ui.dropReply = (request, response) {
        expect(request.method, 'GET');
        if (request.path.endsWith('/catalog')) {
          sizes.add(utf8.encode(response.body).length);
          expect(response.body, isNot(contains('PRIVATE-BEFORE-')));
          expect(response.body, isNot(contains('PRIVATE-AFTER-')));
        }
        return false;
      };
      Future<void> tap(Finder item) async {
        await Scrollable.ensureVisible(tester.element(item), alignment: 0.5);
        await tester.pumpAndSettle();
        final timer = Stopwatch()..start();
        await tester.tap(item);
        await ui.settle(tester);
        timers.add(timer.elapsedMilliseconds);
      }

      Future<void> search(String list, String query) async {
        final field = find.byKey(ValueKey('commerce-$list-search'));
        await tester.ensureVisible(field);
        await tester.pumpAndSettle();
        await tester.enterText(field, query);
        await tester.testTextInput.receiveAction(TextInputAction.search);
        await ui.settle(tester);
      }

      await search('seller_reports', key);
      expect(find.text('1 / 6 · 101'), findsOneWidget);
      for (var n = 2; n <= 6; n++) {
        await tap(find.byKey(const ValueKey('commerce-seller_reports-next')));
        expect(find.text('$n / 6 · 101'), findsOneWidget);
      }
      expect(find.text(data['oldest']), findsOneWidget);
      expect(find.text('Lager Nord $key · DE · Verfügbar 1'), findsOneWidget);
      expect(find.text('Niedriger Bestand'), findsOneWidget);
      await tap(find.widgetWithIcon(ChoiceChip, Icons.history_outlined));
      await search('audit_logs', data['note']);
      expect(find.textContaining('REF-$key'), findsOneWidget);
      await search('audit_logs', 'absent-$key');
      expect(find.text('1 / 1 · 0'), findsOneWidget);
      await tap(find.widgetWithText(ChoiceChip, 'Verkäuferbericht'));
      expect(find.text('6 / 6 · 101'), findsOneWidget);
      expect(find.text(data['oldest']), findsOneWidget);
      expect(tester.takeException(), isNull);
      debugPrint('Catalog bytes $sizes, seller page taps ms ${timers.take(5)}');
    } finally {
      await tester.runAsync(admin.logout);
    }
  });
}
