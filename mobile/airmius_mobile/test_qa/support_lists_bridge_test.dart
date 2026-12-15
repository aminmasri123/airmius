import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/admin_support_ticket_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

class _MeasuredSupportTransport extends AirmiusApiTransport {
  _MeasuredSupportTransport(this.inner);
  final AirmiusApiTransport inner;
  final timings = <List<Object>>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final timer = Stopwatch()..start();
    final response = await inner.send(request);
    timer.stop();
    if (response.ok && request.path.contains('/support/tickets')) {
      final op = request.method == 'PATCH'
          ? 'save'
          : request.path.endsWith('/tickets')
          ? 'list'
          : 'detail';
      timings.add([
        op,
        timer.elapsedMilliseconds,
        utf8.encode(response.body).length,
      ]);
    }
    return response;
  }
}

Future<AirmiusApiClient> _signIn(String key, {required bool directory}) async {
  final env = Platform.environment;
  final state = env['QA_BRIDGE_DIR']!;
  final base = env['QA_BRIDGE_URL']!;
  expect(env['APPDATA'], state);
  expect(base, 'http://127.0.0.1:45185');
  expect(key, matches(r'^[a-f0-9]{10}$'));
  final http = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await http.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    expect(response.headers.value('x-airmius-qa-suite'), 'support-lists');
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
    email: directory
        ? 'qa-clubs-$key@airmius.test'
        : 'qa-support-$key@airmius.test',
    password: credentials['password'],
  );
  return AirmiusApiClient(
    baseUrl: base,
    transport: _MeasuredSupportTransport(client.transport),
    token: login['data']['token'] as String,
  );
}

void main() {
  LocalWidgetBinding();
  testWidgets('Support inbox filters, detail, workflow and loss of access', (
    tester,
  ) async {
    final env = Platform.environment;
    final data = jsonDecode(env['QA_SUPPORT_DATA']!) as Map<String, dynamic>;
    final key = data['key'] as String;
    final group = 'Rückfrage $key';
    final directory = data['directory'] == true;
    tester.view.physicalSize = Size(
      (data['width'] as num).toDouble(),
      data['width'] == 320 ? 640 : 900,
    );
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final manager = (await tester.runAsync(
      () => _signIn(key, directory: directory),
    ))!;
    try {
      final ui = await pumpLocalScreen(
        tester,
        manager,
        const AdminSupportTicketScreen(),
      );
      final writes = <AirmiusApiRequest>[];
      final lists = <AirmiusApiRequest>[];
      ui.dropReply = (request, response) {
        if (request.method != 'GET') writes.add(request);
        if (request.path == '/api/v1/admin/support/tickets') lists.add(request);
        return false;
      };
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await ui.settle(tester);
      }

      Finder field(String name) => find.byKey(ValueKey('support-$name'));
      Future<void> search(String query) async {
        await tester.enterText(field('search'), query);
        await tester.testTextInput.receiveAction(TextInputAction.search);
        await ui.settle(tester);
      }

      Future<void> select(String name, String value) async {
        await tap(field(name));
        // Dropdown entries below the visible window are built lazily.
        if (find.text(value).evaluate().isEmpty) {
          await tester.scrollUntilVisible(
            find.text(value),
            220,
            scrollable: find
                .descendant(
                  of: find.byType(ListView).last,
                  matching: find.byType(Scrollable),
                )
                .last,
          );
          await tester.pumpAndSettle();
        }
        await tap(find.text(value).last);
      }

      if (directory) {
        final last = data['last'] as int;
        final total = data['total'] as int;
        const target = 'QA Büro 103';
        expect(find.text('Verein · Gesamt $total'), findsOneWidget);
        expect(find.text('QA Schutzfall'), findsNothing);
        for (var n = 2; n <= last; n++) {
          await tap(field('club-next'));
          expect(lists.last.query['tenant_page'], '$n');
          expect(lists.last.query['page'], '1');
        }
        await select('club', target);
        expect(lists.last.query['club_id'], "${data['club']}");
        expect(find.text('Gesamt · 26'), findsOneWidget);
        await tap(find.byIcon(Icons.chevron_right).last);
        expect(lists.last.query['page'], '2');
        await tap(field('club-prev'));
        expect(lists.last.query['tenant_page'], '${last - 1}');
        expect(lists.last.query['page'], '2');
        expect(find.text('$target Ticket 1'), findsOneWidget);
        expect(
          find.descendant(of: field('club'), matching: find.text(target)),
          findsOneWidget,
        );
        Future<void> systemBack() async {
          await tester.binding.defaultBinaryMessenger.handlePlatformMessage(
            'flutter/navigation',
            const JSONMethodCodec().encodeMethodCall(
              const MethodCall('popRoute'),
            ),
            null,
          );
          await ui.settle(tester);
        }

        final before = lists.last;
        await tap(find.byIcon(Icons.forum_outlined));
        expect(find.textContaining('$target Testverlauf 1'), findsWidgets);
        await systemBack();
        expect(lists.last.query, before.query);
        expect(find.text('2 / 2'), findsOneWidget);
        final dialog = find.byType(AlertDialog);
        final note = find.descendant(
          of: dialog,
          matching: find.byType(TextField),
        );
        await tap(find.byIcon(Icons.edit_outlined));
        expect(tester.widget<TextField>(note).controller!.text, isEmpty);
        final narrow = data['width'] == 320;
        if (narrow) {
          tester.view.viewInsets = const FakeViewPadding(bottom: 230);
          addTearDown(tester.view.resetViewInsets);
        }
        await tester.ensureVisible(note);
        await tester.enterText(note, 'Nur Entwurf');
        await tester.pumpAndSettle();
        if (narrow) {
          tester.view.resetViewInsets();
          tester.view.physicalSize = const Size(640, 320);
          await tester.pumpAndSettle();
        }
        await tap(
          find.descendant(of: dialog, matching: find.text('Abbrechen')),
        );
        expect(dialog, findsNothing);
        if (narrow) {
          tester.view.physicalSize = const Size(320, 640);
          await tester.pumpAndSettle();
        }
        await tap(find.byIcon(Icons.edit_outlined));
        expect(tester.widget<TextField>(note).controller!.text, isEmpty);
        await systemBack();
        expect(writes, isEmpty);
        expect(find.text('$target Ticket 1'), findsOneWidget);

        final scoped = (await tester.runAsync(
          () => Process.run('node', [
            '../../scripts/browser-qa.mjs',
            '--support-lists',
            'seed-revoke-support-clubs',
            key,
          ], workingDirectory: env['QA_BRIDGE_DIR']!),
        ))!;
        expect(
          scoped.exitCode,
          0,
          reason: scoped.stderr.toString().split('\n').first,
        );
        expect(scoped.stdout, contains('QA_CLUB_SCOPE_CHANGED'));
        await tester.tap(find.byIcon(Icons.refresh_outlined));
        await tester.pump();
        final pending = ui.pending.removeAt(0);
        expect(pending.request.query['club_id'], "${data['club']}");
        final response = (await tester.runAsync(
          () => ui.inner.send(pending.request),
        ))!;
        expect(response.statusCode, 403);
        pending.response.complete(response);
        await tester.pumpAndSettle();
        expect(find.textContaining(target), findsNothing);
        await tap(field('reset'));
        expect(find.text('QA Büro 001 Ticket 1'), findsOneWidget);
        expect(find.textContaining(target), findsNothing);
        expect(field('club-pager'), findsNothing);
        expect(writes, isEmpty);
        final timings =
            (manager.transport as _MeasuredSupportTransport).timings;
        final state = env['QA_BRIDGE_DIR']!;
        File('$state/timings-$key.json').writeAsStringSync(jsonEncode(timings));
        return;
      }

      expect(find.text('Gesamt · 108'), findsOneWidget);
      await search(group);
      expect(find.text('Gesamt · 106'), findsOneWidget);
      await tap(find.widgetWithText(ChoiceChip, 'Offen'));
      await select('priority', 'Normal');
      await select('category', 'Technik');
      await select('club', 'QA edit $key');
      await tap(find.widgetWithText(FilterChip, 'Überfällig'));
      expect(find.text('Gesamt · 101'), findsOneWidget);
      for (var page = 2; page <= 5; page++) {
        await tap(find.byIcon(Icons.chevron_right));
        expect(find.text('$page / 5'), findsOneWidget);
        expect(lists.last.query, {
          'inbox': 'general',
          'page': '$page',
          'per_page': '25',
          'tenant_page': '1',
          'tenant_per_page': '25',
          'status': 'open',
          'priority': 'normal',
          'category': 'technical',
          'overdue': '1',
          'club_id': "${data['club']}",
          'query': group,
        });
      }
      expect(find.text('$group 1'), findsOneWidget);
      expect(find.text('$group 0'), findsNothing);
      final previous = lists.last;
      await tap(find.byIcon(Icons.forum_outlined));
      expect(find.byType(AdminSupportTicketScreen), findsNothing);
      expect(find.textContaining('$group 1'), findsWidgets);
      await tap(find.byType(BackButton));
      expect(lists.last, isNot(same(previous)));
      expect(lists.last.query, previous.query);
      expect(find.text('5 / 5'), findsOneWidget);
      await tap(find.byIcon(Icons.edit_outlined));
      final dialog = find.byType(AlertDialog);
      await tap(
        find
            .descendant(
              of: dialog,
              matching: find.byType(DropdownButtonFormField<String>),
            )
            .first,
      );
      await tap(find.text('In Bearbeitung').last);
      await tap(find.descendant(of: dialog, matching: find.text('Speichern')));
      expect(writes.single.method, 'PATCH');
      expect(
        writes.single.path,
        "/api/v1/admin/support/tickets/${data['second']}",
      );
      expect(find.text('Gesamt · 100'), findsOneWidget);
      expect(find.text('4 / 4'), findsOneWidget);
      expect(find.text('$group 1'), findsNothing);
      await tap(field('reset'));
      expect(find.text('Gesamt · 108'), findsOneWidget);
      await search("#${data['oldest']}");
      expect(find.text('$group 0'), findsOneWidget);
      expect(find.widgetWithText(Chip, 'In Bearbeitung'), findsOneWidget);
      for (final name in ['hidden', 'confidential']) {
        await search("#${data[name]}");
        expect(find.text('Gesamt · 0'), findsOneWidget);
        expect(
          find.text('Für diesen Filter gibt es keine Tickets.'),
          findsOneWidget,
        );
      }
      await search("#${data['readOnly']}");
      expect(find.text('Lesefall $key'), findsOneWidget);
      expect(find.byIcon(Icons.edit_outlined), findsNothing);
      expect(writes, hasLength(1));
      final denial = await tester.runAsync(() async {
        try {
          await manager.adminUpdateSupportTicket(data['readOnly'], {
            'priority': 'urgent',
          });
        } on AirmiusApiException catch (error) {
          return error.statusCode;
        }
        return 200;
      });
      expect(denial, 403);
      final revoked = (await tester.runAsync(
        () => Process.run('node', [
          '../../scripts/browser-qa.mjs',
          '--support-lists',
          'seed-revoke-support-lists',
          key,
        ], workingDirectory: env['QA_BRIDGE_DIR']!),
      ))!;
      expect(
        revoked.exitCode,
        0,
        reason: revoked.stderr.toString().split('\n').first,
      );
      expect(revoked.stdout, contains('QA_SUPPORT_REVOKED'));
      await tester.tap(find.byIcon(Icons.refresh_outlined));
      await tester.pump();
      final pending = ui.pending.removeAt(0);
      expect(pending.request.method, 'GET');
      final response = (await tester.runAsync(
        () => ui.inner.send(pending.request),
      ))!;
      expect(response.statusCode, 403);
      pending.response.complete(response);
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('support-search')), findsNothing);
      expect(find.text('Lesefall $key'), findsNothing);
      expect(tester.takeException(), isNull);
      final timings = (manager.transport as _MeasuredSupportTransport).timings;
      expect(timings.where((entry) => entry.first == 'save'), hasLength(1));
      expect(timings.where((entry) => entry.first == 'detail'), hasLength(1));
      final state = env['QA_BRIDGE_DIR']!;
      File('$state/timings-$key.json').writeAsStringSync(jsonEncode(timings));
    } finally {
      await tester.runAsync(manager.logout);
    }
  });
}
