import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/admin_backoffice_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String suffix) async {
  final state = Platform.environment['QA_BRIDGE_DIR']!;
  final base = Platform.environment['QA_BRIDGE_URL']!;
  expect(base, anyOf('http://127.0.0.1:45212', 'http://127.0.0.1:43211'));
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
    email: 'qa-assign-$suffix@airmius.test',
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
    'T33-21 assignments beyond 250 in a pending payment and an existing contract',
    (tester) async {
      final data = jsonDecode(Platform.environment['QA_ASSIGNMENT_SAMPLE']!);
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
          const AdminBackofficeScreen(initialSection: 'billing'),
        );
        final writes = <AirmiusApiRequest>[];
        final lookupSizes = <int>[];
        ui.dropReply = (request, response) {
          if (request.method != 'GET') {
            expect(
              request.path,
              anyOf(
                '/api/v1/admin/backoffice/payments',
                '/api/v1/admin/backoffice/contracts/${data['contract']}',
              ),
            );
            writes.add(request);
          } else if (request.query.containsKey('lookup')) {
            lookupSizes.add(utf8.encode(response.body).length);
            final page = jsonDecode(response.body);
            expect(page['data'].length, lessThanOrEqualTo(25));
          }
          return false;
        };
        Finder field(String name) => find.byKey(ValueKey(name));
        Future<void> tap(Finder item) async {
          await Scrollable.ensureVisible(tester.element(item), alignment: .5);
          await tester.pumpAndSettle();
          await tester.tap(item);
          await ui.settle(tester);
        }

        Future<void> enter(
          Finder item,
          String input, {
          bool search = false,
        }) async {
          await tester.ensureVisible(item);
          await tester.pumpAndSettle();
          await tester.enterText(item, input);
          if (search) {
            await tester.testTextInput.receiveAction(TextInputAction.search);
          }
          await ui.settle(tester);
        }

        Future<void> pick(
          String kind,
          String query,
          int id, {
          bool last = false,
        }) async {
          await tap(field('select-$kind'));
          await enter(field('lookup-search'), query, search: true);
          if (last) {
            for (var page = 1; page < 11; page++) {
              expect(find.text('$page / 11'), findsOneWidget);
              await tap(field('lookup-next'));
            }
            expect(find.text('11 / 11'), findsOneWidget);
          }
          await tap(field('lookup-record-$id'));
        }

        await tap(find.text('Zahlung erfassen'));
        await pick('users', 'Zürich $key', data['payer']);
        await pick('clubs', 'Zielverein $key', data['club']);
        await pick('invoices', key, data['invoice'], last: true);
        await enter(field('payment-amount'), '12,00');
        await tap(field('payment-status'));
        await tap(find.text('Ausstehend').last);
        expect(field('choose-paid_at'), findsNothing);
        await tap(field('payment-method'));
        await tap(find.text('Manuell').last);
        await enter(field('payment-notes'), 'Prüfung 🧾 $key');
        await tap(find.text('Speichern').last);
        expect(writes.single.body, containsPair('status', 'pending'));
        expect(writes.single.body, containsPair('invoice_id', data['invoice']));
        expect(writes.single.body, containsPair('paid_at', null));
        expect(find.textContaining('QA-$key-001'), findsOneWidget);
        await tap(find.widgetWithText(ChoiceChip, 'Verträge'));
        await enter(field('contract-search'), key, search: true);
        final edit = field("edit-contract-${data['contract']}");
        await tap(edit);
        expect(find.text('Keine Angabe'), findsOneWidget);
        await pick('users', 'Zürich $key', data['payer']);
        await enter(field('contract-account_reference'), 'QA $key');
        await tap(find.text('Speichern').last);
        expect(writes.length, 2);
        expect(writes.last.body, containsPair('owner_user_id', data['payer']));
        expect(writes.last.body, containsPair('payment_method', null));
        await tap(edit);
        expect(find.textContaining('Zürich $key'), findsWidgets);
        expect(find.text('QA $key'), findsOneWidget);
        await tap(find.text('Abbrechen').last);
        expect(tester.takeException(), isNull);
        debugPrint('Lookup response bytes $lookupSizes');
      } finally {
        await tester.runAsync(admin.logout);
      }
    },
  );
}
