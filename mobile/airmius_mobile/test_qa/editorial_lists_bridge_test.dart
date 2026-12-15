import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/editorial_management_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String key) async {
  final env = Platform.environment;
  final state = env['QA_BRIDGE_DIR']!;
  final base = env['QA_BRIDGE_URL']!;
  expect(env['APPDATA'], state);
  expect(base, 'http://127.0.0.1:44916');
  expect(key, matches(r'^[a-f0-9]{10}$'));
  final http = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await http.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    await response.drain<void>();
  } finally {
    http.close(force: true);
  }
  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final client = AirmiusApiClient(
    baseUrl: base,
    transport: AirmiusHttpTransport(baseUrl: base),
  );
  final login = await client.login(
    email: 'qa-editor-$key@airmius.test',
    password: credentials['password'],
  );
  return AirmiusApiClient(
    baseUrl: base,
    transport: client.transport,
    token: login['data']['token'] as String,
  );
}

void main() {
  LocalWidgetBinding();
  testWidgets(
    'T33-21 T33-10 editorial filters and revision against local Laravel',
    (tester) async {
      final key = Platform.environment['QA_EDITOR_KEY']!;
      final id = int.parse(Platform.environment['QA_EDITOR_POST']!);
      final original = 'Chronique $key · 0';
      final revised = '$original · Mobile';
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final editor = (await tester.runAsync(() => _signIn(key)))!;
      try {
        final ui = await pumpLocalScreen(
          tester,
          editor,
          const EditorialManagementScreen(),
        );
        final writes = <AirmiusApiRequest>[];
        ui.dropReply = (request, response) {
          if (request.method != 'GET') writes.add(request);
          return false;
        };
        Future<void> tap(Finder target) async {
          await tester.ensureVisible(target);
          await tester.pumpAndSettle();
          await tester.tap(target);
          await ui.settle(tester);
        }

        Future<void> search(String text) async {
          final field = find.byKey(const ValueKey('editorial-search'));
          await tester.ensureVisible(field);
          await tester.enterText(field, text);
          await tester.testTextInput.receiveAction(TextInputAction.search);
          await ui.settle(tester);
        }

        Finder chip(String text) => find.widgetWithText(ChoiceChip, text);
        await search('Chronique $key');
        expect(find.text('Gesamt · 63'), findsOneWidget);
        await tap(chip('Entwurf'));
        expect(find.text('Gesamt · 62'), findsOneWidget);
        await tap(find.byKey(const ValueKey('editorial-language')));
        await tap(find.text('FR').last);
        expect(find.text('Gesamt · 61'), findsOneWidget);
        expect(find.text(original), findsNothing);
        await tap(find.byIcon(Icons.chevron_right));
        expect(find.text('2 / 3'), findsOneWidget);
        await tap(find.byIcon(Icons.chevron_right));
        expect(find.text('3 / 3'), findsOneWidget);
        expect(find.text(original), findsOneWidget);
        await tap(find.byIcon(Icons.edit_outlined));
        final title = find.byType(TextFormField).first;
        expect(tester.widget<TextFormField>(title).controller!.text, original);
        await tester.enterText(title, revised);
        FocusManager.instance.primaryFocus?.unfocus();
        await tester.pumpAndSettle();
        final status = find.byType(DropdownButtonFormField<String>).last;
        await tester.dragUntilVisible(
          status,
          find.byType(DraggableScrollableSheet),
          const Offset(0, -320),
        );
        await tester.pumpAndSettle();
        await tap(status);
        expect(
          tester.widget<DropdownButtonFormField<String>>(status).initialValue,
          'draft',
        );
        expect(
          find.widgetWithText(DropdownMenuItem<String>, 'Veröffentlicht'),
          findsNothing,
        );
        await tap(find.text('Review').last);
        await tap(find.byIcon(Icons.save_outlined).last);
        expect(writes.single.path, '/api/v1/editorial/posts/$id');
        expect(writes.single.method, 'PUT');
        expect(writes.single.body, containsPair('status', 'review'));
        expect(writes.single.body, containsPair('content_locale', 'fr'));
        expect(find.text('Gesamt · 60'), findsOneWidget);
        expect(find.text('2 / 2'), findsOneWidget);
        await tap(find.byIcon(Icons.chevron_left));
        expect(find.text('1 / 2'), findsOneWidget);
        await tap(chip('Review'));
        expect(find.text('Gesamt · 2'), findsOneWidget);
        expect(find.text(revised), findsOneWidget);
        await search('inconnu-$key');
        expect(find.text('Keine Treffer für diese Suche.'), findsOneWidget);
        await tap(find.byKey(const ValueKey('editorial-reset')));
        expect(find.byKey(const ValueKey('editorial-reset')), findsNothing);
        expect(find.text(revised), findsOneWidget);
        expect(tester.takeException(), isNull);
      } finally {
        await tester.runAsync(editor.logout);
      }
    },
  );
}
