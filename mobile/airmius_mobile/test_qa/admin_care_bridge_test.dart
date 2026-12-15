import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/screens/admin_platform_settings_screen.dart';
import 'package:airmius/screens/platform_admin_screen.dart';
import 'package:airmius/screens/support_helpdesk_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

class _LocalAdminTransport implements AirmiusApiTransport {
  _LocalAdminTransport(this.base);
  final Uri base;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path != '/up' && !request.path.startsWith('/api/v1/')) {
      throw StateError('Unexpected admin test path');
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
      return AirmiusApiResponse(
        statusCode: response.statusCode,
        body: await utf8.decoder.bind(response).join(),
      );
    } finally {
      client.close(force: true);
    }
  }
}

Future<AirmiusApiClient> _signIn(String role, String suffix) async {
  final env = Platform.environment;
  final base = env['QA_BRIDGE_URL']!;
  final state = env['QA_BRIDGE_DIR']!;
  expect(base, anyOf('http://127.0.0.1:44916', 'http://127.0.0.1:43211'));
  expect(role, anyOf('admin', 'player'));
  expect(suffix, matches(r'^[a-f0-9]{10}$'));
  expect(env['APPDATA'], state);
  final transport = _LocalAdminTransport(Uri.parse(base));
  final up = await transport.send(
    const AirmiusApiRequest(method: 'GET', path: '/up'),
  );
  expect(up.statusCode, 200);
  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final client = AirmiusApiClient(baseUrl: base, transport: transport);
  var signed = await client.login(
    email: 'qa-admin-$role-$suffix@airmius.test',
    password: credentials['password'],
  );
  if (role == 'admin') {
    expect(signed['data']['two_factor_required'], true);
    signed = await client.completeTwoFactorChallenge(
      challengeToken: signed['data']['challenge_token'],
      recoveryCode: env['QA_ADMIN_RECOVERY'],
    );
  }
  return AirmiusApiClient(
    baseUrl: base,
    transport: transport,
    token: signed['data']['token'] as String,
  );
}

void main() {
  LocalWidgetBinding();

  testWidgets(
    'T33-09 T33-17 T33-20 verify local moderation, support and system changes',
    (tester) async {
      final suffix = Platform.environment['QA_ADMIN_KEY']!;
      final id = int.parse(Platform.environment['QA_ADMIN_TICKET']!);
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      final player = (await tester.runAsync(() => _signIn('player', suffix)))!;
      try {
        await pumpLocalScreen(
          tester,
          player,
          SupportTicketDetailScreen(ticketId: id),
        );
        expect(find.text('QA Trainingskalender $suffix'), findsOneWidget);
        expect(find.text('QA Antwort zum Kalender $suffix'), findsOneWidget);
        await tester.runAsync(() async {
          await expectLater(
            player.adminSystemDashboard(),
            throwsA(
              isA<AirmiusApiException>().having(
                (error) => error.statusCode,
                'status',
                403,
              ),
            ),
          );
        });
        await tester.pumpWidget(const SizedBox.shrink());
      } finally {
        await tester.runAsync(player.logout);
      }

      final admin = (await tester.runAsync(() => _signIn('admin', suffix)))!;
      try {
        await pumpLocalScreen(
          tester,
          admin,
          const AdminPlatformSettingsScreen(),
        );
        expect(find.text('QA Wartungsplan $suffix'), findsOneWidget);
        expect(find.text('QA Nur Vorschau $suffix'), findsOneWidget);
        await tester.pumpWidget(const SizedBox.shrink());
        final ui = await pumpLocalScreen(
          tester,
          admin,
          const PlatformAdminScreen(initialSection: 'moderation'),
        );

        Future<void> tapVisible(Finder item) async {
          await tester.ensureVisible(item);
          await ui.settle(tester);
          await tester.tap(item);
          await ui.settle(tester);
        }

        await tapVisible(find.byKey(const ValueKey('moderation-appeals')));
        await tapVisible(find.text('QA Trainingsrunde $suffix'));
        expect(
          find.text('QA Entscheidung zur Trainingsrunde $suffix'),
          findsOneWidget,
        );
        final decide = find.text('Beschwerde entscheiden');
        await tester.scrollUntilVisible(
          decide,
          220,
          scrollable: find.byType(Scrollable).first,
        );
        await tapVisible(decide);
        final dialog = find.byType(AlertDialog);
        final save = find.descendant(
          of: dialog,
          matching: find.widgetWithText(FilledButton, 'Speichern'),
        );
        final reason = find.descendant(
          of: dialog,
          matching: find.byType(TextField),
        );
        await tester.enterText(reason, 'Zu kurz');
        await tester.pump();
        expect(tester.widget<FilledButton>(save).onPressed, isNull);
        await tester.enterText(reason, 'QA Beitrag wieder sichtbar $suffix');
        await tester.pump();
        expect(tester.widget<FilledButton>(save).onPressed, isNotNull);
        if (Platform.environment['QA_ADMIN_DECIDE'] == '1') {
          await tapVisible(save);
        } else {
          await tapVisible(find.text('Abbrechen'));
        }
        expect(dialog, findsNothing);
        expect(tester.takeException(), isNull);
      } finally {
        await tester.runAsync(admin.logout);
      }
    },
  );
}
