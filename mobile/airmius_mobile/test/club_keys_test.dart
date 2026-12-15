import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/account_management_screen.dart';
import 'package:airmius/screens/api_token_manager_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalHttp extends HttpOverrides {}

class _Keys implements AirmiusApiTransport {
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: this,
    tokenStore: tokens,
  );
  final writes = <AirmiusApiRequest>[];
  List<AirmiusJson> clubs = [
    {
      'id': 12,
      'name': 'Verein A',
      'access': ['read'],
    },
  ];
  final keys = <AirmiusJson>[];
  bool fail = false;
  bool validation = false;
  Completer<void>? wait;
  Future<void> switchUser(int id) async {
    await tokens.write(
      AirmiusSession(
        token: 'test-$id',
        locale: 'de',
        user: AirmiusUser.fromJson({'id': id, 'name': 'QA Nutzer'}),
      ),
    );
    await services.authState.restore();
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final path = request.path;
    final owner = request.headers['Authorization'] == 'Bearer test-1';
    AirmiusApiResponse response(Object data, [int status = 200]) =>
        AirmiusApiResponse(
          statusCode: status,
          body: jsonEncode({'data': data}),
        );
    if (path == '/api/v1/me') {
      return response({
        'id': owner ? 1 : 2,
        'name': 'QA Nutzer',
        'email_verified_at': '2026-01-01',
      });
    }
    if (!path.startsWith('/api/v1/me/club-keys')) return response([]);
    if (request.method == 'GET') {
      return response({'clubs': owner ? clubs : [], 'keys': owner ? keys : []});
    }
    writes.add(request);
    if (request.method == 'DELETE') {
      keys.clear();
      return response({'revoked': true});
    }
    if (validation) {
      return response({'message': 'Never echo synthetic-password'}, 422);
    }
    final input = request.body!;
    final row = {
      'id': 88,
      'club_id': input['club_id'],
      'name': input['name'],
      'access': input['access'],
      'expires_at': '2027-03-15T12:00:00Z',
      'last_used_at': null,
    };
    keys.add(row);
    if (fail) throw const SocketException('Interrupted');
    if (wait != null) await wait!.future;
    return response({'secret': 'synthetic-once', 'key': row}, 201);
  }
}

Future<void> _tap(WidgetTester tester, String text) async {
  final target = find
      .descendant(
        of: find.byWidgetPredicate((w) => w is ButtonStyleButton),
        matching: find.text(text),
      )
      .last;
  await tester.ensureVisible(target);
  await tester.pumpAndSettle();
  await tester.tap(target);
  await tester.pumpAndSettle();
}

Future<_Keys> _open(
  WidgetTester tester, {
  bool account = false,
  bool empty = false,
  bool multiple = false,
  Size size = const Size(360, 760),
  AirmiusLanguage language = AirmiusLanguage.de,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final api = _Keys();
  if (empty) api.clubs.clear();
  if (multiple) {
    api.clubs.add({
      'id': 45,
      'name': 'Verein B',
      'access': ['write'],
    });
  }
  addTearDown(api.services.authState.dispose);
  await api.switchUser(1);
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: const TextScaler.linear(1.25)),
            child: Directionality(
              textDirection: language.isRtl
                  ? TextDirection.rtl
                  : TextDirection.ltr,
              child: child!,
            ),
          ),
          home: account
              ? const AccountManagementScreen()
              : const Scaffold(body: ClubKeysEntry()),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  if (empty || language != AirmiusLanguage.de) return api;
  await _tap(tester, 'Vereinsschlüssel');
  await _tap(tester, 'Schlüssel erstellen');
  return api;
}

Future<void> _fill(WidgetTester tester, String name) async {
  final fields = find.byType(TextField);
  await tester.enterText(fields.first, name);
  await tester.enterText(fields.last, 'synthetic-password');
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('No clubs or keys means no entry under sessions', (tester) async {
    await _open(tester, account: true, empty: true);
    expect(find.text('Aktive Sitzungen'), findsOneWidget);
    expect(find.text('Vereinsschlüssel'), findsNothing);
  });
  testWidgets(
    'Account access, limits, one-time copy, close and confirmed revocation',
    (tester) async {
      final api = await _open(tester, account: true);
      final copies = <String>[];
      final messenger = tester.binding.defaultBinaryMessenger;
      messenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
        if (call.method == 'Clipboard.setData') {
          copies.add(call.arguments['text']);
        }
        return null;
      });
      addTearDown(
        () => messenger.setMockMethodCallHandler(SystemChannels.platform, null),
      );
      expect(find.text('Nur schreiben'), findsNothing);
      for (final invalid in ['   ', 'x' * 61, 'a\u200Bb']) {
        await _fill(tester, invalid);
        await _tap(tester, 'Schlüssel erstellen');
        expect(api.writes, isEmpty);
      }
      await _fill(tester, '${"É" * 59}🏅');
      api.validation = true;
      await _tap(tester, 'Schlüssel erstellen');
      expect(
        tester.widget<TextField>(find.byType(TextField).last).controller!.text,
        isEmpty,
      );
      expect(find.textContaining('synthetic-password'), findsNothing);
      api.validation = false;
      await _fill(tester, '${"É" * 59}🏅');
      await _tap(tester, 'Schlüssel erstellen');
      expect(api.writes.last.body!['access'], 'read');
      expect(api.writes.last.body!['club_id'], 12);
      expect(api.writes.last.headers.containsKey('Idempotency-Key'), isFalse);
      expect(find.text('synthetic-once'), findsOneWidget);
      expect(copies, isEmpty);
      await _tap(tester, 'Schlüssel kopieren');
      expect(copies, ['synthetic-once']);
      api.clubs.clear();
      await _tap(tester, 'Schließen');
      expect(find.text('Schlüssel erstellen'), findsNothing);
      expect(find.text('synthetic-once'), findsNothing);
      expect(find.textContaining('Noch nie'), findsOneWidget);
      await _tap(tester, 'Widerrufen');
      await _tap(tester, 'Abbrechen');
      expect(api.keys, hasLength(1));
      await _tap(tester, 'Widerrufen');
      await _tap(tester, 'Widerrufen');
      expect(api.writes.last.path, '/api/v1/me/club-keys/88');
      expect(api.keys, isEmpty);
    },
  );
  testWidgets('Choose a club and only the permitted scope in landscape', (
    tester,
  ) async {
    final api = await _open(tester, multiple: true, size: const Size(640, 320));
    final control = find.byType(DropdownButtonFormField<int>);
    await tester.ensureVisible(control);
    await tester.tap(control);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Verein B (#45)').last);
    await tester.pumpAndSettle();
    expect(find.text('Nur lesen'), findsNothing);
    tester.view.viewInsets = const FakeViewPadding(bottom: 95);
    await _fill(tester, 'Export');
    await _tap(tester, 'Schlüssel erstellen');
    expect(api.writes.single.body!['club_id'], 45);
    expect(api.writes.single.body!['access'], 'write');
    expect(find.text('synthetic-once'), findsOneWidget);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
    await tester.pump();
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(find.text('synthetic-once'), findsNothing);
    expect(find.text('Schlüssel kopieren'), findsNothing);
  });
  testWidgets('Lost response returns to the list without retry', (
    tester,
  ) async {
    final api = await _open(tester, size: const Size(320, 640));
    await _fill(tester, 'Einmal');
    api.fail = true;
    await _tap(tester, 'Schlüssel erstellen');
    expect(find.textContaining('Erstellung unklar'), findsOneWidget);
    expect(api.keys, hasLength(1));
    await tester.dragUntilVisible(
      find.text('Einmal'),
      find.byType(ListView),
      const Offset(0, -200),
      maxIteration: 5,
    );
    await tester.pumpAndSettle();
    expect(find.text('Einmal'), findsOneWidget);
    expect(api.writes, hasLength(1));
    expect(find.text('synthetic-once'), findsNothing);
  });
  for (final pending in [false, true]) {
    testWidgets(
      'Session switch hides newly received or delayed secret pending=$pending',
      (tester) async {
        final api = await _open(tester);
        await _fill(tester, 'Probe');
        if (pending) api.wait = Completer<void>();
        final action = find.descendant(
          of: find.byWidgetPredicate((w) => w is ButtonStyleButton),
          matching: find.text('Schlüssel erstellen'),
        );
        await tester.ensureVisible(action);
        await tester.tap(action);
        await tester.pump();
        await api.switchUser(2);
        api.wait?.complete();
        await tester.pumpAndSettle();
        expect(api.writes, hasLength(1));
        expect(find.text('synthetic-once'), findsNothing);
        expect(find.text('Schlüssel kopieren'), findsNothing);
        expect(find.byType(TextField), findsNothing);
      },
    );
  }
  test(
    'No offline key queue and no implicit second creation on error',
    () async {
      final inner = _Keys()..fail = true;
      final transport = AirmiusQueuedTransport(
        inner: inner,
        timeout: const Duration(seconds: 1),
      )..offline = true;
      final client = AirmiusApiClient(
        baseUrl: 'https://example.test',
        token: 'test-1',
        transport: transport,
      );
      Future<AirmiusJson> create() => client.createClubKey(
        clubId: 12,
        name: 'Test',
        access: 'read',
        currentPassword: 'synthetic-password',
      );
      await expectLater(create(), throwsA(isA<AirmiusApiException>()));
      await expectLater(
        client.revokeClubKey(88),
        throwsA(isA<AirmiusApiException>()),
      );
      expect(transport.queue, isEmpty);
      expect(inner.writes, isEmpty);
      transport.offline = false;
      await expectLater(create(), throwsA(isA<AirmiusApiException>()));
      expect(inner.writes, hasLength(1));
    },
  );
  for (final translation in [
    (AirmiusLanguage.en, 'Club keys', 'Create key'),
    (AirmiusLanguage.fr, 'Clés de club', 'Créer une clé'),
    (AirmiusLanguage.ar, 'مفاتيح النادي', 'إنشاء مفتاح'),
  ]) {
    testWidgets('Localized club keys ${translation.$1.name}', (tester) async {
      await _open(tester, language: translation.$1);
      await _tap(tester, translation.$2);
      await _tap(tester, translation.$3);
      expect(find.byType(TextField), findsNWidgets(2));
      expect(
        tester.widget<TextField>(find.byType(TextField).last).obscureText,
        isTrue,
      );
    });
  }
  if (Platform.environment['QA_KEYS_R43'] == '1') {
    test(
      'Club key creation and personal revocation against the isolated server',
      () async {
        await HttpOverrides.runWithHttpOverrides(() async {
          const origin = 'http://127.0.0.1:45213';
          const dir = '../../tmp/qa43profile';
          final http = HttpClient();
          try {
            final request = await http.getUrl(Uri.parse('$origin/up'));
            request.followRedirects = false;
            final health = await request.close();
            expect(
              health.headers.value('x-airmius-browser-qa'),
              'isolated-sqlite',
            );
            await health.drain<void>();
          } finally {
            http.close(force: true);
          }
          final slug =
              jsonDecode(await File('$dir/profile.json').readAsString())['slug']
                  as String;
          expect(slug, matches(RegExp(r'^qa-workspace-[a-f0-9]{10}$')));
          final pass = jsonDecode(
            await File('$dir/credentials.json').readAsString(),
          )['password'];
          AirmiusApiClient client([String? token]) => AirmiusApiClient(
            baseUrl: origin,
            transport: const AirmiusHttpTransport(baseUrl: origin),
            token: token,
          );
          Future<AirmiusApiClient> login(String account) async {
            final session = await client().login(
              email: '$account@airmius.test',
              password: pass,
            );
            return client(session['data']['token']);
          }

          final owner = await login(slug);
          final other = await login('qa-team-a-${slug.split('-').last}');
          try {
            final clubs = (await owner.clubKeys())['data']['clubs'] as List;
            final club = clubs.first;
            expect(club['access'], contains('read'));
            final created = (await owner.createClubKey(
              clubId: club['id'],
              name: 'Lokale Prüfung',
              access: 'read',
              currentPassword: pass,
            ))['data'];
            final id = created['key']['id'] as int;
            try {
              expect(created['secret'] is String, true);
              final rows = (await owner.clubKeys())['data']['keys'] as List;
              expect(
                rows.firstWhere((e) => e['id'] == id).containsKey('secret'),
                isFalse,
              );
              expect((await other.clubKeys())['data']['keys'], isEmpty);
              await expectLater(
                other.revokeClubKey(id),
                throwsA(
                  isA<AirmiusApiException>().having(
                    (e) => e.statusCode,
                    'foreign',
                    404,
                  ),
                ),
              );
              await expectLater(
                client(created['secret']).clubKeys(),
                throwsA(
                  isA<AirmiusApiException>().having(
                    (e) => e.statusCode,
                    'auth',
                    401,
                  ),
                ),
              );
            } finally {
              final result = await owner.revokeClubKey(id);
              expect(result['data']['revoked'], true);
            }
            final rows = (await owner.clubKeys())['data']['keys'] as List;
            expect(rows.any((e) => e['id'] == id), isFalse);
          } finally {
            await owner.logout();
            await other.logout();
          }
        }, _LocalHttp());
      },
    );
  }
}
