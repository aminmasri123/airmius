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
  expect(base, 'http://127.0.0.1:45247');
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
    'Admin edits a worldwide rate and a contact on one Laravel session',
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

        final updates = <String>[];
        ui.dropReply = (request, response) {
          if (request.method == 'PATCH') updates.add(request.path);
          return false;
        };

        Future<void> waitForConfirmation() async {
          await tester.pump(const Duration(seconds: 3));
          await tester.pumpAndSettle();
          expect(find.byType(SnackBar), findsNothing);
        }

        Future<void> tap(Finder item) async {
          await Scrollable.ensureVisible(tester.element(item), alignment: 0.5);
          await tester.pumpAndSettle();
          await tester.tap(item);
          await ui.settle(tester);
        }

        Future<void> search(String list, String query) async {
          final input = find.byKey(ValueKey('commerce-$list-search'));
          await tester.ensureVisible(input);
          await tester.enterText(input, query);
          await tester.testTextInput.receiveAction(TextInputAction.search);
          await ui.settle(tester);
        }

        const rates = 'shipping_rates';
        await tap(find.byKey(const PageStorageKey('commerce-shipping_rates')));
        await search(rates, key);
        await tap(
          find.byKey(const ValueKey('commerce-shipping_rates-status-')),
        );
        await tap(find.text('Aktiv').last);
        expect(find.text('1 / 6 · 101'), findsOneWidget);
        for (var page = 2; page <= 6; page++) {
          await tap(find.byKey(const ValueKey('commerce-shipping_rates-next')));
          expect(find.text('$page / 6 · 101'), findsOneWidget);
        }
        expect(find.text('Post $key-1'), findsOneWidget);
        await tap(find.text('Bearbeiten').last);
        final fields = find.byType(TextFormField);
        for (final index in [1, 2, 6]) {
          final field = find.descendant(
            of: fields.at(index),
            matching: find.byType(EditableText),
          );
          expect(tester.widget<EditableText>(field).controller.text, isEmpty);
        }
        await tester.enterText(fields.first, 'Paket $key');
        await tap(find.byIcon(Icons.save_outlined).last);
        expect(find.text('Paket $key'), findsOneWidget);
        expect(find.text('6 / 6 · 101'), findsOneWidget);
        await tap(find.widgetWithText(ChoiceChip, 'Anfragen'));
        await search('public_contact_requests', '$key-1@example.test');
        expect(find.text('Kontakt $key-1'), findsOneWidget);
        await waitForConfirmation();
        await tap(find.text('Anfrage bearbeiten'));
        await tester.enterText(find.byType(TextFormField).last, 'Rückruf');
        await tap(find.byIcon(Icons.save_outlined).last);
        expect(updates, [
          "/api/v1/admin/commerce/shipping-rates/${data['shipping']}",
          "/api/v1/admin/commerce/public-contact-requests/${data['lead']}",
        ]);
        await waitForConfirmation();
        await tap(find.text('Anfrage bearbeiten'));
        expect(find.text('Rückruf'), findsOneWidget);
        expect(tester.takeException(), isNull);
      } finally {
        await tester.runAsync(admin.logout);
      }
    },
  );
}
