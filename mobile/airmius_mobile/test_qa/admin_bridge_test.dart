import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_clubs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

// The Flutter binding otherwise intercepts all HTTP in widget tests. Only
// create a real client for the explicit loopback destinations below.
class _LocalHttp extends HttpOverrides {}

class _AdminTransport implements AirmiusApiTransport {
  _AdminTransport(this.base);
  final String base;
  final pending = <(AirmiusApiRequest, Completer<AirmiusApiResponse>)>[];
  bool queued = false;

  Future<AirmiusApiResponse> fetch(AirmiusApiRequest request) async {
    final client = _LocalHttp().createHttpClient(null)
      ..findProxy = (_) => 'DIRECT';
    try {
      if (!request.path.startsWith('/api/v1/') && request.path != '/up') {
        throw StateError('Unexpected QA path');
      }
      final target = Uri.parse(
        base,
      ).replace(path: request.path, queryParameters: request.query);
      final http = await client.openUrl(request.method, target);
      http.followRedirects = false;
      request.headers.forEach(http.headers.set);
      http.headers.set('X-Airmius-QA-Identity', 'local');
      if (request.body != null) http.add(utf8.encode(jsonEncode(request.body)));
      final response = await http.close();
      if (response.headers.value('x-airmius-browser-qa') != 'isolated-sqlite') {
        throw StateError('Missing isolated QA header');
      }
      return AirmiusApiResponse(
        statusCode: response.statusCode,
        body: await utf8.decoder.bind(response).join(),
      );
    } finally {
      client.close(force: true);
    }
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) {
    if (!queued) return fetch(request);
    final completer = Completer<AirmiusApiResponse>();
    pending.add((request, completer));
    return completer.future;
  }

  Future<void> deliver(WidgetTester tester, String method, String path) async {
    await tester.pump();
    expect(pending.length, 1);
    final (request, completer) = pending.removeAt(0);
    expect(request.method, method);
    expect(request.path, path);
    final response = await tester.runAsync(() => fetch(request));
    expect(response?.statusCode, 200);
    completer.complete(response!);
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 400));
  }
}

void main() {
  testWidgets('T37-14 super admin confirms the live club change', (
    tester,
  ) async {
    final base = Platform.environment['QA_BRIDGE_URL']!;
    final state = Platform.environment['QA_BRIDGE_DIR']!;
    expect(base, anyOf('http://127.0.0.1:44917', 'http://127.0.0.1:43211'));
    final transport = _AdminTransport(base);
    late AirmiusServiceContainer services;
    late String name;
    late int club;
    late AirmiusApiClient admin;
    await tester.runAsync(() async {
      final up = await transport.fetch(
        const AirmiusApiRequest(method: 'GET', path: '/up'),
      );
      expect(up.statusCode, 200);
      final fixture = jsonDecode(
        await File('$state/admin-bridge.json').readAsString(),
      );
      final id = fixture['id'] as String;
      expect(id, matches(r'^[a-f0-9]{10}$'));
      name = 'QA Verein $id app';
      club = fixture['club'] as int;
      final credentials = jsonDecode(
        await File('$state/credentials.json').readAsString(),
      );
      final api = AirmiusApiClient(transport: transport, baseUrl: base);
      final result = await api.login(
        email: 'qa-admin-review-$id@airmius.test',
        password: credentials['password'],
      );
      expect(result['data']['two_factor_required'], true);
      final signed = await api.completeTwoFactorChallenge(
        challengeToken: result['data']['challenge_token'],
        recoveryCode: fixture['code'],
      );
      final token = signed['data']['token'] as String;
      final user = AirmiusUser.fromJson(signed['data']['user']);
      expect(user.roles, contains('super_admin'));
      admin = AirmiusApiClient(
        transport: transport,
        baseUrl: base,
        token: token,
      );
      final tokens = AirmiusMemoryTokenStore();
      await tokens.write(
        AirmiusSession(token: token, locale: 'de', user: user),
      );
      services = AirmiusServiceContainer(
        transport: transport,
        tokenStore: tokens,
        environment: AirmiusAppEnvironment(
          apiBaseUrl: base,
          enableOfflineQueue: false,
        ),
      );
      await services.authState.restore();
    });
    expect(tester.takeException(), isNull);
    transport.queued = true;
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: services,
          child: const MaterialApp(home: AdminClubsScreen()),
        ),
      ),
    );
    await transport.deliver(tester, 'GET', '/api/v1/admin/clubs');
    await tester.enterText(find.byType(TextField).first, name);
    await tester.tap(find.byIcon(Icons.search));
    await transport.deliver(tester, 'GET', '/api/v1/admin/clubs');
    await tester.pumpAndSettle();
    expect(find.text('$name →'), findsOneWidget);
    for (final confirm in [false, true]) {
      await tester.tap(find.byType(PopupMenuButton<String>));
      await tester.pumpAndSettle();
      await tester.tap(
        find.widgetWithText(PopupMenuItem<String>, 'Verifiziert'),
      );
      await tester.pumpAndSettle();
      expect(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.textContaining(name),
        ),
        findsOneWidget,
      );
      expect(transport.pending, isEmpty);
      await tester.tap(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: confirm
              ? find.byType(FilledButton)
              : find.byType(TextButton),
        ),
      );
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      if (!confirm) expect(transport.pending, isEmpty);
    }
    await transport.deliver(
      tester,
      'PATCH',
      '/api/v1/admin/platform/clubs/$club/verification-status',
    );
    await transport.deliver(tester, 'GET', '/api/v1/admin/clubs');
    await tester.pumpAndSettle();
    expect(find.text('Verifiziert'), findsOneWidget);
    transport.queued = false;
    await tester.runAsync(() async {
      await admin.logout();
    });
    expect(tester.takeException(), isNull);
  });
}
