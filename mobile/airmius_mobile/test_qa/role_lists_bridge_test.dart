import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/platform_admin_screen.dart';
import 'package:airmius/screens/admin_trainer_applications_screen.dart';
import 'package:airmius/navigation/airmius_deep_link_navigator.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String key) async {
  final env = Platform.environment;
  final state = env['QA_BRIDGE_DIR']!;
  final base = env['QA_BRIDGE_URL']!;
  expect(env['APPDATA'], state);
  expect(base, 'http://127.0.0.1:45184');
  expect(key, matches(r'^[a-f0-9]{10}$'));
  final http = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await http.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    expect(response.headers.value('x-airmius-qa-suite'), 'role-lists');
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
    email: env['QA_ROLE_KIND'] == 'catalog'
        ? 'qa-manager-$key@airmius.test'
        : 'qa-review-$key@airmius.test',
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
  if (Platform.environment['QA_ROLE_KIND'] == 'catalog') {
    testWidgets('T33-07 display the full role catalog after a web edit', (
      tester,
    ) async {
      final key = Platform.environment['QA_ROLE_KEY']!;
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final manager = (await tester.runAsync(() => _signIn(key)))!;
      try {
        final ui = await pumpLocalScreen(
          tester,
          manager,
          const PlatformAdminScreen(initialSection: 'roles'),
        );
        expect(find.text('Rolle $key'), findsOneWidget);
        for (final name in ['enabled', 'locked']) {
          final card = find.byKey(ValueKey('role-card-qa_${name}_$key'));
          final show = find.descendant(
            of: card,
            matching: find.byIcon(Icons.list_alt_outlined),
          );
          await tester.ensureVisible(show);
          await tester.pumpAndSettle();
          await tester.tap(show);
          await ui.settle(tester);
          if (name == 'locked') {
            expect(find.text('qa$key.right_7'), findsOneWidget);
          } else {
            expect(find.text('qa$key.read'), findsOneWidget);
          }
          await tester.tap(find.byType(CloseButton).last);
          await ui.settle(tester);
          expect(tester.takeException(), isNull);
        }
      } finally {
        await tester.runAsync(manager.logout);
      }
    });
    return;
  }
  testWidgets('T33-21 trainer and sponsor reviews against local Laravel', (
    tester,
  ) async {
    final env = Platform.environment;
    final key = env['QA_ROLE_KEY']!;
    final trainer = int.parse(env['QA_TRAINER_ID']!);
    final sponsor = int.parse(env['QA_SPONSOR_ID']!);
    final withdrawn = int.parse(env['QA_WITHDRAWN_ID']!);
    final group = 'Müller $key';
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final manager = (await tester.runAsync(() => _signIn(key)))!;
    try {
      late QaUiTransport ui;
      final writes = <AirmiusApiRequest>[];
      Future<void> open(String path) async {
        await tester.pumpWidget(const SizedBox.shrink());
        final target = AirmiusDeepLinkNavigator.resolve(path);
        final screen = AirmiusDeepLinkNavigator.screenFor(target);
        expect(screen, isA<AdminTrainerApplicationsScreen>());
        ui = await pumpLocalScreen(tester, manager, screen);
        ui.dropReply = (request, response) {
          if (request.method != 'GET') writes.add(request);
          return false;
        };
      }

      Future<void> tap(Finder target) async {
        await tester.ensureVisible(target);
        await tester.pumpAndSettle();
        await tester.tap(target);
        await ui.settle(tester);
      }

      Future<void> search(String query) async {
        final input = find.byKey(const ValueKey('application-search'));
        await tester.enterText(input, query);
        await tester.testTextInput.receiveAction(TextInputAction.search);
        await ui.settle(tester);
      }

      Future<void> select(String label) async {
        await tap(find.byType(DropdownButtonFormField<String>));
        await tap(find.text(label).last);
      }

      Future<void> lastPage(int total, int last) async {
        await search(group);
        await select('In Prüfung');
        expect(find.text('Gesamt · $total'), findsOneWidget);
        expect(find.text('$group 0'), findsNothing);
        for (var page = 2; page <= last; page++) {
          await tap(find.byIcon(Icons.chevron_right));
          expect(find.text('$page / $last'), findsOneWidget);
        }
      }

      await open('/admin/trainer-applications');
      await lastPage(150, 5);
      await tester.dragUntilVisible(
        find.text('$group 1'),
        find.byType(ListView),
        const Offset(0, -400),
      );
      await tester.pumpAndSettle();
      expect(find.text('$group 1'), findsOneWidget);
      await select('Bearbeitet');
      expect(find.text('Gesamt · 1'), findsOneWidget);
      await tap(find.text('$group 0'));
      expect(find.text('Lizenz prüfen · $key'), findsOneWidget);
      expect(find.byIcon(Icons.check), findsNothing);
      await open('/admin/trainer-applications?application_id=$trainer');
      expect(find.text('Lizenz prüfen · $key'), findsOneWidget);

      await open('/admin/sponsor-applications');
      await lastPage(151, 6);
      final oldest = tester.widget<ExpansionTile>(find.byType(ExpansionTile));
      expect((oldest.key as ValueKey).value, sponsor);
      await tap(find.text('$group 0'));
      expect(find.text('Förderung $key 0'), findsOneWidget);
      await tap(find.byIcon(Icons.check));
      await tester.enterText(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.byType(TextFormField),
        ),
        'Profil bestätigt · $key',
      );
      await tap(find.widgetWithText(FilledButton, 'Speichern'));
      expect(
        writes.single.path,
        '/api/v1/admin/sponsor-applications/$sponsor/approve',
      );
      expect(find.text('Gesamt · 150'), findsOneWidget);
      expect(find.text('5 / 5'), findsOneWidget);
      expect(find.text('$group 0'), findsNothing);
      await select('Freigegeben');
      await tap(find.text('$group 0'));
      expect(find.text('Profil bestätigt · $key'), findsOneWidget);
      await search('fehlend-$key');
      expect(find.text('Gesamt · 0'), findsOneWidget);
      await tap(find.byKey(const ValueKey('application-reset')));
      await search('qa-$key-0@airmius.test');
      expect(find.text('Gesamt · 1'), findsOneWidget);
      await open(
        'airmius://admin/sponsor-applications?application_id=$withdrawn',
      );
      expect(find.text('$group Archiv'), findsOneWidget);
      expect(find.byIcon(Icons.check), findsNothing);
      await open(
        'airmius://admin/sponsor-applications?application_id=$sponsor',
      );
      expect(find.text('Profil bestätigt · $key'), findsOneWidget);
      expect(find.byIcon(Icons.check), findsNothing);
      final revoked = (await tester.runAsync(
        () => Process.run('node', [
          '../../scripts/browser-qa.mjs',
          '--role-lists',
          'seed-revoke-role-lists',
          key,
        ], workingDirectory: env['QA_BRIDGE_DIR']!),
      ))!;
      expect(
        revoked.exitCode,
        0,
        reason: revoked.stderr.toString().split('\n').first,
      );
      expect(revoked.stdout, contains('QA_REVIEW_REVOKED'));
      await tester.tap(find.byIcon(Icons.refresh));
      await tester.pump();
      final pending = ui.pending.removeAt(0);
      expect(pending.request.method, 'GET');
      final response = (await tester.runAsync(
        () => ui.inner.send(pending.request),
      ))!;
      expect(response.statusCode, 403);
      pending.response.complete(response);
      await tester.pumpAndSettle();
      expect(find.textContaining(group), findsNothing);
      expect(tester.takeException(), isNull);
    } finally {
      await tester.runAsync(manager.logout);
    }
  });
}
