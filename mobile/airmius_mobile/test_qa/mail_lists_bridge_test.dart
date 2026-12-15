import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/admin_mail_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String key) async {
  final env = Platform.environment;
  final state = env['QA_BRIDGE_DIR']!;
  final base = env['QA_BRIDGE_URL']!;
  expect(env['APPDATA'], state);
  expect(base, 'http://127.0.0.1:45183');
  expect(key, matches(r'^[a-f0-9]{10}$'));
  final http = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await http.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    expect(response.headers.value('x-airmius-qa-suite'), 'mail-lists');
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
    email: 'qa-mail-$key@airmius.test',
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
    'T33-21 mail, delivery detail and revoked access against local Laravel',
    (tester) async {
      final key = Platform.environment['QA_MAIL_KEY']!;
      final id = int.parse(Platform.environment['QA_MAIL_OLDEST']!);
      final oldest = '$key-0@airmius.test';
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final manager = (await tester.runAsync(() => _signIn(key)))!;
      try {
        final ui = await pumpLocalScreen(
          tester,
          manager,
          const AdminMailCenterScreen(),
        );
        final writes = <AirmiusApiRequest>[];
        ui.dropReply = (request, response) {
          if (request.method != 'GET') writes.add(request);
          expect(response.body, isNot(contains('internal-only-$key')));
          return false;
        };
        Future<void> tap(Finder target) async {
          await tester.ensureVisible(target);
          await tester.pumpAndSettle();
          await tester.tap(target);
          await ui.settle(tester);
        }

        Future<void> select(String name, String option) async {
          await tap(find.byKey(ValueKey('mail-$name-filter')));
          await tap(find.text(option).last);
        }

        await select('type', 'qa.$key');
        expect(find.text('Anzahl · 106'), findsOneWidget);
        await select('status', 'Fehlgeschlagen');
        expect(find.text('Anzahl · 101'), findsOneWidget);
        expect(find.textContaining(oldest), findsNothing);
        for (var page = 2; page <= 6; page++) {
          await tap(find.byIcon(Icons.chevron_right));
          expect(find.text('$page / 6'), findsOneWidget);
        }
        expect(find.textContaining(oldest), findsOneWidget);
        await tap(find.byIcon(Icons.refresh_outlined).first);
        expect(find.textContaining(oldest), findsOneWidget);
        expect(find.byKey(ValueKey('mail-details-$id')), findsOneWidget);
        await tap(find.text('Details'));
        expect(find.text('Versuche · 3'), findsOneWidget);
        expect(find.textContaining('Letzter Versuch ·'), findsOneWidget);
        expect(
          find.textContaining(RegExp(r'T\d{2}:\d{2}:\d{2}')),
          findsNothing,
        );
        expect(
          find.textContaining('absender-$key@airmius.test'),
          findsOneWidget,
        );
        expect(find.byIcon(Icons.task_alt_outlined), findsOneWidget);
        expect(find.byIcon(Icons.replay_outlined), findsNothing);
        for (final state in [
          'In Warteschlange',
          'Geplant',
          'Abgebrochen',
          'Gesendet',
          'Erledigt',
        ]) {
          await select('status', state);
          expect(find.text('Anzahl · 1'), findsOneWidget);
          expect(find.byIcon(Icons.task_alt_outlined), findsNothing);
          expect(find.byIcon(Icons.replay_outlined), findsNothing);
        }
        await select('status', 'Übersprungen');
        expect(find.text('Keine passenden Ergebnisse.'), findsOneWidget);
        await tap(find.byKey(const ValueKey('mail-reset')));
        final latest = find.textContaining('$key-105@airmius.test');
        expect(latest, findsOneWidget);
        expect(writes, isEmpty);
        final revoked = (await tester.runAsync(
          () => Process.run('node', [
            '../../scripts/browser-qa.mjs',
            '--mail-lists',
            'seed-revoke-mail-lists',
            key,
          ], workingDirectory: Platform.environment['QA_BRIDGE_DIR']!),
        ))!;
        expect(revoked.exitCode, 0);
        expect(revoked.stdout, contains('QA_MAIL_REVOKED'));
        await tester.tap(find.byIcon(Icons.refresh_outlined).first);
        await tester.pump();
        final pending = ui.pending.removeAt(0);
        expect(pending.request.method, 'GET');
        expect(pending.request.path, '/api/v1/admin/mail');
        final response = (await tester.runAsync(
          () => ui.inner.send(pending.request),
        ))!;
        expect(response.statusCode, 403);
        pending.response.complete(response);
        await tester.pumpAndSettle();
        expect(latest, findsNothing);
        expect(find.byKey(const ValueKey('mail-type-filter')), findsNothing);
        expect(
          find.textContaining('Für diesen Bereich fehlen dir'),
          findsOneWidget,
        );
        expect(tester.takeException(), isNull);
      } finally {
        await tester.runAsync(manager.logout);
      }
    },
  );
}
