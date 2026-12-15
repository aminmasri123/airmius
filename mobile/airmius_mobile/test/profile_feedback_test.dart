import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/profile_screen.dart';
import 'package:airmius/screens/user_profile_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalHttp extends HttpOverrides {}

class _Profiles implements AirmiusApiTransport {
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: this,
  );
  final writes = <AirmiusApiRequest>[];
  final list = <AirmiusJson>[];
  bool confirmed = false;
  bool fail = false;
  bool deny = false;
  Future<void> switchUser(int id) async {
    await tokens.write(
      AirmiusSession(
        token: 'test-$id',
        locale: 'de',
        user: AirmiusUser.fromJson({
          'id': id,
          'name': 'QA Nutzer',
          'email': 'p$id@airmius.test',
        }),
      ),
    );
    await services.authState.restore();
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final self = request.headers['Authorization'] == 'Bearer test-1';
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {'id': self ? 1 : 2, 'name': 'QA Nutzer'},
        }),
      );
    }
    if (request.method != 'GET') {
      writes.add(request);
      if (fail) return const AirmiusApiResponse(statusCode: 503, body: '{}');
      if (request.path.endsWith('/endorse')) {
        confirmed = true;
      } else if (request.path.endsWith('/recommendations')) {
        list.add({
          'body': request.body!['body'],
          'relationship': 'visitor',
          'author': 'QA',
          'id': 42,
          'status': 'pending',
        });
      } else if (request.path.endsWith('/approve')) {
        list.first['status'] = 'approved';
      } else if (request.path.endsWith('/reject')) {
        list.removeWhere((e) => e['status'] == 'pending');
      }
    }
    if (deny && request.path.endsWith('/profile-feedback')) {
      return const AirmiusApiResponse(statusCode: 403, body: '{}');
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.path.endsWith('/profile-feedback')
            ? {
                'user_id': 1,
                'viewer_id': self ? 1 : 2,
                'is_self': self,
                'name': 'QA Profil',
                'relationships': self ? [] : ['visitor', 'club_admin'],
                'page': 1,
                'recommendations': list,
                'skills': [
                  {
                    'id': 7,
                    'name': 'Start',
                    'sport': 'Lauf',
                    'viewer_has_endorsed': confirmed,
                    'endorsements_count': confirmed ? 1 : 0,
                  },
                ],
              }
            : {'id': 42},
      }),
    );
  }
}

Future<void> tap(WidgetTester tester, String text) async {
  final candidates = find.descendant(
    of: find.byWidgetPredicate((w) => w is ButtonStyleButton),
    matching: find.text(text),
  );
  final target = candidates.evaluate().isNotEmpty
      ? candidates.last
      : find.text(text).last;
  await tester.ensureVisible(target);
  await tester.pumpAndSettle();
  await tester.tap(target);
  await tester.pumpAndSettle();
}

Future<_Profiles> _open(
  WidgetTester tester,
  Size size, {
  bool self = false,
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final api = _Profiles();
  addTearDown(api.services.authState.dispose);
  await api.switchUser(self ? 1 : 2);
  if (self) {
    for (final id in [42, 43]) {
      api.list.add({
        'id': id,
        'author': 'Gast',
        'body': 'Empfehlung Nummer $id',
        'relationship': 'visitor',
        'status': 'pending',
      });
    }
  }
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: const TextScaler.linear(1.25)),
            child: child!,
          ),
          home: self
              ? const Scaffold(body: ProfileScreen())
              : const UserProfileDetailScreen(
                  name: 'QA Profil',
                  body: 'Läufer',
                  status: 'Sport',
                  context: 'QA',
                  userId: 1,
                  initialSportCv: {'visibility': 'public'},
                ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  if (self) await tap(tester, 'Empfehlungen');
  await tap(tester, 'Empfehlungen und Skills');
  return api;
}

void main() {
  for (final size in [
    const Size(320, 640),
    const Size(640, 320),
    const Size(768, 1024),
    const Size(1440, 900),
  ]) {
    testWidgets(
      'T35-01/02/04/12 write via profile, cancel, retry and endorse $size',
      (tester) async {
        final api = await _open(tester, size);
        await tap(tester, 'Empfehlung schreiben');
        final field = find.byType(TextField);
        await tester.enterText(field, 'Ungespeicherte Empfehlung');
        await tester.pumpAndSettle();
        await tester.binding.handlePopRoute();
        await tester.pumpAndSettle();
        await tap(tester, 'Verwerfen');
        expect(api.writes, isEmpty);
        await tap(tester, 'Empfehlung schreiben');
        tester.view.viewInsets = FakeViewPadding(
          bottom: size.height < 500 ? 95 : 180,
        );
        for (final body in ['  ', 'x' * 19, 'x' * 1001]) {
          await tester.enterText(field, body);
          await tester.pumpAndSettle();
          await tap(tester, 'Senden');
          expect(
            tester.widget<TextField>(field).decoration!.errorText,
            '20 bis 1000 Zeichen',
          );
        }
        expect(api.writes, isEmpty);
        final value = '${"ü" * 998}é🏅';
        await tester.enterText(field, ' $value ');
        api.fail = true;
        await tap(tester, 'Senden');
        api.fail = false;
        await tap(tester, 'Senden');
        tester.view.resetViewInsets();
        await tester.pumpAndSettle();
        expect(api.writes, hasLength(2));
        expect(api.writes.first.headers['Idempotency-Key'], isNotEmpty);
        expect(
          api.writes.first.headers['Idempotency-Key'],
          api.writes.last.headers['Idempotency-Key'],
        );
        expect(api.writes.last.body!['body'], value);
        expect(find.text(value), findsOneWidget);
        await tester.dragUntilVisible(
          find.text('Bestätigen'),
          find.byType(ListView),
          const Offset(0, -350),
          maxIteration: 100,
        );
        await tap(tester, 'Bestätigen');
        await tester.enterText(field, 'x' * 401);
        await tap(tester, 'Bestätigen');
        expect(
          tester.widget<TextField>(field).decoration!.errorText,
          'Maximal 400 Zeichen',
        );
        await tester.enterText(field, '${"É" * 399}🏅');
        await tap(tester, 'Bestätigen');
        expect(api.writes.last.path, '/api/v1/users/1/skills/7/endorse');
        expect(api.confirmed, isTrue);
      },
    );
  }
  testWidgets('T36-02 own profile confirms decisions and cancels', (
    tester,
  ) async {
    final api = await _open(tester, const Size(360, 800), self: true);
    expect(find.text('Empfehlung schreiben'), findsNothing);
    await tap(tester, 'Ablehnen');
    await tap(tester, 'Abbrechen');
    expect(api.writes, isEmpty);
    await tap(tester, 'Ablehnen');
    await tap(tester, 'Ablehnen');
    api.list.add({
      'id': 44,
      'author': 'Gast',
      'body': 'Eine weitere Empfehlung',
      'relationship': 'visitor',
      'status': 'pending',
    });
    await tester.tap(find.byIcon(Icons.refresh));
    await tester.pumpAndSettle();
    await tap(tester, 'Freigeben');
    await tap(tester, 'Freigeben');
    expect(api.writes.map((e) => e.path), [
      '/api/v1/profile/recommendations/43/reject',
      '/api/v1/profile/recommendations/44/approve',
    ]);
    expect(find.textContaining('Veröffentlicht'), findsOneWidget);
  });
  testWidgets('T36-02 account switch clears an open private draft', (
    tester,
  ) async {
    final api = await _open(tester, const Size(390, 844));
    await tap(tester, 'Empfehlung schreiben');
    await tester.enterText(
      find.byType(TextField),
      'Nur für Konto zwei bestimmt',
    );
    await api.switchUser(1);
    await tester.pumpAndSettle();
    expect(find.byType(TextField), findsNothing);
    expect(find.text('Senden'), findsNothing);
    expect(api.writes, isEmpty);
  });
  testWidgets('T36-02 denial hides old actions and pending content', (
    tester,
  ) async {
    final api = await _open(tester, const Size(390, 844));
    api.deny = true;
    await tester.tap(find.byIcon(Icons.refresh));
    await tester.pumpAndSettle();
    expect(find.text('Empfehlung schreiben'), findsNothing);
    expect(
      find.text('Dieses Profil ist nicht mehr verfügbar.'),
      findsOneWidget,
    );
  });
  test('T36-02 offline never queues private content or decisions', () async {
    final inner = _Profiles();
    final queue = AirmiusQueuedTransport(
      inner: inner,
      timeout: const Duration(seconds: 1),
    )..offline = true;
    final api = AirmiusApiClient(
      baseUrl: 'https://example.test',
      transport: queue,
      token: 'qa',
    );
    for (final call in <Future<AirmiusJson> Function()>[
      () => api.recommendProfile(
        1,
        relationship: 'visitor',
        body: 'Privat',
        idempotencyKey: 'qa',
      ),
      () => api.endorseProfileSkill(
        1,
        42,
        relationship: 'visitor',
        level: 'good',
        comment: 'Privat',
      ),
      () => api.decideProfileRecommendation(1, approve: true),
      () => api.decideProfileRecommendation(1, approve: false),
    ]) {
      await expectLater(
        call(),
        throwsA(
          isA<AirmiusApiException>().having(
            (e) => e.statusCode,
            'offline',
            503,
          ),
        ),
      );
    }
    expect(queue.queue, isEmpty);
  });
  if (Platform.environment['QA_PROFILE_R43'] == '1') {
    test('T36-02 native actions against isolated Laravel', () async {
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
        final row = jsonDecode(await File('$dir/profile.json').readAsString());
        final slug = row['slug'] as String;
        expect(slug, matches(RegExp(r'^qa-workspace-[a-f0-9]{10}$')));
        final suffix = slug.split('-').last;
        final id = row['id'] as int;
        final pass = jsonDecode(
          await File('$dir/credentials.json').readAsString(),
        )['password'];
        AirmiusApiClient client([String? token]) => AirmiusApiClient(
          baseUrl: origin,
          transport: const AirmiusHttpTransport(baseUrl: origin),
          token: token,
        );
        Future<AirmiusApiClient> login(String account) async {
          final response = await client().login(
            email: '$account@airmius.test',
            password: pass,
          );
          return client(response['data']['token']);
        }

        final owner = await login('qa-team-a-$suffix'),
            author = await login(slug),
            visitor = await login('qa-team-b-$suffix');
        try {
          Future<Map> list(AirmiusApiClient api) async =>
              (await api.profileFeedback(id))['data'];
          expect((await list(author))['relationships'], [
            'visitor',
            'club_admin',
          ]);
          expect((await list(visitor))['relationships'], ['visitor']);
          Future<int> recommend(String body, String key) async =>
              (await author.recommendProfile(
                id,
                relationship: 'club_admin',
                body: body,
                idempotencyKey: 'qa-profile-$suffix-$key',
              ))['data']['id'];
          final first = await recommend('Ä' * 20, 'first');
          final second = await recommend('${"è" * 999}🏅', 'second');
          expect((await list(owner))['recommendations'], hasLength(2));
          expect((await list(visitor))['recommendations'], isEmpty);
          await expectLater(
            visitor.decideProfileRecommendation(first, approve: true),
            throwsA(
              isA<AirmiusApiException>().having(
                (e) => e.statusCode,
                'denied',
                403,
              ),
            ),
          );
          await owner.decideProfileRecommendation(first, approve: true);
          await owner.decideProfileRecommendation(second, approve: false);
          expect(await recommend('Ä' * 20, 'first'), first);
          expect((await list(owner))['recommendations'], hasLength(1));
          expect((await list(visitor))['recommendations'].single['id'], first);
          for (var i = 0; i < 2; i++) {
            await author.endorseProfileSkill(
              id,
              row['skillId'],
              relationship: 'club_admin',
              level: 'strong',
              comment: 'Gute Leistung!',
            );
          }
          expect(
            (await list(author))['skills'].single['viewer_has_endorsed'],
            true,
          );
          expect(
            (await list(visitor))['skills'].single['endorsements_count'],
            1,
          );
          expect(
            (await list(visitor))['skills'].single['viewer_has_endorsed'],
            false,
          );
        } finally {
          await owner.logout();
          await author.logout();
          await visitor.logout();
        }
      }, _LocalHttp());
    });
  }
}
