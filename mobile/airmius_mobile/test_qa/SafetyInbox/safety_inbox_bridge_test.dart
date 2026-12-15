import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/admin_support_ticket_screen.dart';
import 'package:airmius/screens/support_helpdesk_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import '../widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String role, String key) async {
  final env = Platform.environment;
  final state = env['QA_BRIDGE_DIR']!;
  final base = env['QA_BRIDGE_URL']!;
  expect(env['AIRMIUS_QA_SAFETY_INBOX'], '1');
  expect(env['APPDATA'], state);
  expect(base, 'http://127.0.0.1:44941');
  expect(key, matches(r'^[a-f0-9]{10}$'));
  final http = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await http.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    expect(response.headers.value('x-airmius-qa-suite'), 'safety-inbox');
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
    email: 'qa-safety-$role-$key@airmius.test',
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
  final data =
      jsonDecode(Platform.environment['QA_SAFETY_DATA']!)
          as Map<String, dynamic>;
  final key = data['key'] as String;
  final subject = "$key${'Ü' * 149}🙂";
  final body = 'ö' * 9999 + '🙂';
  void size(WidgetTester tester) {
    tester.view.physicalSize = Size((data['width'] as num).toDouble(), 900);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
  }

  testWidgets('Protection inbox pages, filters and sends a valid reply', (
    tester,
  ) async {
    size(tester);
    final staff = (await tester.runAsync(() => _signIn('staff', key)))!;
    try {
      final ui = await pumpLocalScreen(
        tester,
        staff,
        const AdminSupportTicketScreen(),
      );
      final writes = <String>[];
      ui.dropReply = (request, response) {
        if (request.method == 'POST') writes.add(request.path);
        return false;
      };
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await ui.settle(tester);
      }

      expect(find.text(subject), findsNothing);
      await tap(find.byType(DropdownButtonFormField<String>).first);
      await tap(find.text('Sicherheit & Schutz').last);
      expect(find.text('Gesamt · 27'), findsOneWidget);
      await tap(find.byIcon(Icons.chevron_right).last);
      expect(find.text('2 / 2'), findsOneWidget);
      expect(find.text('Schutz $key 1'), findsOneWidget);
      final search = find.byKey(const ValueKey('support-search'));
      await tester.enterText(search, '$keyÜ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await ui.settle(tester);
      expect(find.text('Gesamt · 1'), findsOneWidget);
      expect(find.text(subject), findsOneWidget);
      await tap(find.byIcon(Icons.forum_outlined));
      expect(find.text(body), findsOneWidget);
      final input = find.byType(TextField);
      final send = find.text('Antwort senden');
      await tester.scrollUntilVisible(
        send,
        700,
        scrollable: find.byType(Scrollable).first,
        maxScrolls: 100,
      );
      await ui.settle(tester);
      Future<void> reply(String value) async {
        await tester.enterText(input, value);
        await tester.pumpAndSettle();
        await tester.scrollUntilVisible(
          send,
          400,
          scrollable: find.byType(Scrollable).first,
          maxScrolls: 100,
        );
        await tap(send);
      }

      for (final text in ['   ', ' 🙂 ', '${body}a']) {
        await reply(text);
        expect(find.text('Bitte gib 2 bis 10000 Zeichen ein.'), findsOneWidget);
        expect(writes, isEmpty);
        expect(tester.widget<TextField>(input).controller!.text, text);
      }
      await reply(' Ö🙂 ');
      expect(writes, ['/api/v1/support/tickets/${data['id']}/messages']);
      expect(find.text('Ö🙂'), findsOneWidget);
      expect(tester.takeException(), isNull);
    } finally {
      await tester.runAsync(staff.logout);
    }
  });

  testWidgets('Reporter can correct lengths and submit to the intended club', (
    tester,
  ) async {
    size(tester);
    final member = (await tester.runAsync(() => _signIn('member', key)))!;
    try {
      final ui = await pumpLocalScreen(
        tester,
        member,
        const SupportHelpdeskScreen(),
      );
      final written = <Map<String, dynamic>>[];
      ui.dropReply = (request, response) {
        if (request.method == 'POST') {
          written.add(response.json['data'] as Map<String, dynamic>);
        }
        return false;
      };
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await ui.settle(tester);
      }

      await tap(find.text('Airmius-Support').first);
      await tap(find.text('Verein kontaktieren: QA Nord $key').last);
      await tap(find.text('Technik').first);
      await tap(find.text('Sicherheit & Schutz').last);
      Future<void> submit(String title, String text) async {
        await tester.enterText(find.byType(TextFormField).first, title);
        await tester.enterText(find.byType(TextFormField).last, text);
        await tap(find.text('Anfrage senden'));
      }

      await submit('   ', '  ');
      expect(find.text('Dieses Feld ist erforderlich.'), findsOneWidget);
      await submit('🙂', 'Ü' * 8 + '🙂');
      expect(
        find.text('Bitte beschreibe dein Anliegen etwas genauer.'),
        findsOneWidget,
      );
      await submit('${subject}a', '${body}a');
      expect(find.text('Bitte gib 1 bis 160 Zeichen ein.'), findsOneWidget);
      expect(find.text('Bitte gib 10 bis 10000 Zeichen ein.'), findsOneWidget);
      expect(written, isEmpty);
      final title = "$key${'Ä' * 149}🙂";
      await submit(title, body);
      expect(
        find.text(
          'Deine Anfrage ist eingegangen. Öffne sie hier, um Antworten zu lesen.',
        ),
        findsOneWidget,
      );
      expect(written.single['subject'], title);
      expect(written.single['message'], body);
      expect(written.single['is_confidential'], true);
      expect(written.single['club']['id'], data['club']);
      await submit('🙂', 'Ü' * 9 + '🙂');
      expect(written.last['subject'], '🙂');
      expect(written.last['message'], 'Ü' * 9 + '🙂');
      expect(written, hasLength(2));
      expect(tester.takeException(), isNull);
    } finally {
      await tester.runAsync(member.logout);
    }
  });
}
