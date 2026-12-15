import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/screens/admin_backoffice_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

class _LocalAdminTransport implements AirmiusApiTransport {
  _LocalAdminTransport(this.base);
  final Uri base;
  Map<String, String> filters = {};

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path != '/up' && !request.path.startsWith('/api/v1/')) {
      throw StateError('Unexpected admin test path');
    }
    if (request.path == '/api/v1/admin/backoffice') {
      expect(request.method, 'GET');
      filters = request.query;
    }
    final client = HttpClient()..findProxy = (_) => 'DIRECT';
    try {
      final target = base.replace(
        path: request.path,
        queryParameters: request.query,
      );
      final http = await client.openUrl(request.method, target);
      http.followRedirects = false;
      http.headers.set('X-Airmius-QA-Identity', 'local');
      request.headers.forEach(http.headers.set);
      if (request.body != null) http.add(utf8.encode(jsonEncode(request.body)));
      final response = await http.close();
      if (response.headers.value('x-airmius-browser-qa') != 'isolated-sqlite') {
        throw StateError('Expected an isolated admin database');
      }
      if (Platform.environment['QA_INVOICE_WINDOW'] == '1' &&
          response.headers.value('x-airmius-qa-suite') != 'invoices') {
        throw StateError('Expected the invoice QA suite');
      }
      return AirmiusApiResponse(
        statusCode: response.statusCode,
        body: await utf8.decoder.bind(response).join(),
      );
    } finally {
      client.close(force: true);
    }
  }
}

Future<({AirmiusApiClient admin, String suffix})> _signIn() async {
  final env = Platform.environment;
  final base = env['QA_BRIDGE_URL']!;
  final state = env['QA_BRIDGE_DIR']!;
  expect(
    base,
    env['QA_INVOICE_WINDOW'] == '1'
        ? 'http://127.0.0.1:44938'
        : 'http://127.0.0.1:44916',
  );
  expect(env['APPDATA'], state);
  final transport = _LocalAdminTransport(Uri.parse(base));
  final up = await transport.send(
    const AirmiusApiRequest(method: 'GET', path: '/up'),
  );
  expect(up.statusCode, 200);
  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final lists = jsonDecode(
    await File('$state/admin-lists.json').readAsString(),
  );
  final suffix = lists['suffix'] as String;
  expect(suffix, matches(r'^[a-f0-9]{10}$'));
  expect(lists['admin'], 'qa-admin-admin-$suffix@airmius.test');
  final client = AirmiusApiClient(baseUrl: base, transport: transport);
  final challenge = await client.login(
    email: lists['admin'],
    password: credentials['password'],
  );
  expect(challenge['data']['two_factor_required'], true);
  final codeIndex = int.parse(env['QA_LISTS_CODE_INDEX'] ?? '3');
  expect(codeIndex, greaterThanOrEqualTo(3));
  final signed = await client.completeTwoFactorChallenge(
    challengeToken: challenge['data']['challenge_token'],
    recoveryCode: lists['codes'][codeIndex],
  );
  return (
    admin: AirmiusApiClient(
      baseUrl: base,
      transport: transport,
      token: signed['data']['token'] as String,
    ),
    suffix: suffix,
  );
}

void main() {
  LocalWidgetBinding();
  if (Platform.environment['QA_INVOICE_WINDOW'] == '1') {
    invoiceWindow();
    return;
  }

  testWidgets(
    'T33-21 filter pending transfers and subscriptions on isolated Laravel',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      final session = (await tester.runAsync(_signIn))!;
      final admin = session.admin;
      final transport = admin.transport as _LocalAdminTransport;
      final reference = 'BANK-${session.suffix}-00';
      final customer = 'abo-${session.suffix}-00@airmius.test';
      try {
        final ui = await pumpLocalScreen(
          tester,
          admin,
          const AdminBackofficeScreen(initialSection: 'subscriptions'),
        );
        Future<void> tap(Finder finder) async {
          await tester.ensureVisible(finder);
          await tester.pumpAndSettle();
          await tester.tap(finder);
          await ui.settle(tester);
        }

        Finder keyed(String key) => find.byKey(ValueKey(key));
        Future<void> search(String list, String query) async {
          final field = keyed('$list-search');
          await tester.ensureVisible(field);
          await tester.enterText(field, query);
          await tester.testTextInput.receiveAction(TextInputAction.search);
          await ui.settle(tester);
        }

        expect(find.textContaining(reference), findsNothing);
        await tap(keyed('pending_transfers-next'));
        await tap(keyed('user_subscriptions-next'));
        await tap(keyed('pending_transfers-next'));
        expect(find.textContaining(reference), findsOneWidget);
        await search('pending_transfers', '  $reference  ');
        expect(transport.filters['pending_transfers_q'], reference);
        expect(transport.filters['pending_transfers_page'], '1');
        expect(transport.filters['user_subscriptions_page'], '2');
        await tap(keyed('user-subscriptions-status'));
        await tap(find.text('Zahlung überfällig').last);
        expect(transport.filters['user_subscriptions_status'], 'past_due');
        expect(transport.filters['user_subscriptions_page'], '1');
        await search('user_subscriptions', customer);
        expect(transport.filters['user_subscriptions_q'], customer);
        expect(find.text('Testgruppe ${session.suffix} 00'), findsNWidgets(2));
        await search('pending_transfers', 'unbekannt-${session.suffix}');
        expect(find.text('Keine Treffer für diese Suche.'), findsOneWidget);
        expect(
          find.text('Keine Überweisung wartet auf Prüfung.'),
          findsNothing,
        );
        await search('user_subscriptions', 'unbekannt-${session.suffix}');
        expect(find.text('Keine Treffer für diese Suche.'), findsNWidgets(2));
        await tap(keyed('pending_transfers-reset'));
        expect(transport.filters, isNot(contains('pending_transfers_q')));
        expect(transport.filters['user_subscriptions_status'], 'past_due');
        expect(find.text('Keine Treffer für diese Suche.'), findsOneWidget);
        await tap(keyed('user_subscriptions-reset'));
        expect(transport.filters, isNot(contains('user_subscriptions_q')));
        expect(transport.filters, isNot(contains('user_subscriptions_status')));
        expect(find.text('Keine Treffer für diese Suche.'), findsNothing);
        expect(tester.takeException(), isNull);
      } finally {
        await tester.runAsync(admin.logout);
      }
    },
  );
}

void invoiceWindow() {
  testWidgets('T36-11 page through 2000 invoices on isolated Laravel', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    final session = (await tester.runAsync(_signIn))!;
    final admin = session.admin;
    final transport = admin.transport as _LocalAdminTransport;
    try {
      final ui = await pumpLocalScreen(
        tester,
        admin,
        const AdminBackofficeScreen(initialSection: 'billing'),
      );
      Future<void> tap(Finder finder) async {
        await tester.ensureVisible(finder);
        await tester.pumpAndSettle();
        await tester.tap(finder);
        await ui.settle(tester);
      }

      Finder keyed(String key) => find.byKey(ValueKey(key));
      expect(transport.filters['include_directory'], '0');
      expect(find.text('INV-499'), findsOneWidget);
      expect(find.text('1 / 80'), findsOneWidget);
      await tap(keyed('invoices-next'));
      expect(transport.filters['page'], '2');
      expect(find.text('INV-499'), findsNothing);
      expect(find.text('SUB-374'), findsOneWidget);
      expect(find.text('COM-499'), findsOneWidget);
      await tap(keyed('invoices-previous'));
      expect(transport.filters['page'], '1');
      expect(find.text('INV-499'), findsOneWidget);
      expect(find.text('COM-499'), findsNothing);
      expect(tester.takeException(), isNull);
      final last = await tester.runAsync(
        () => admin.adminBackofficeDashboard(pages: {'invoices': 80}),
      );
      final data = last!['data'] as Map;
      expect((data['invoices'] as List).last['number'], 'OUT-25');
      expect(data['users'], isEmpty);
      expect(data['clubs'], isEmpty);
      expect(data['billing_summary']['count'], 2000);
    } finally {
      await tester.runAsync(admin.logout);
    }
  });
}
