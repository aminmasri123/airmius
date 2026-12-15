import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/sports_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Sports implements AirmiusApiTransport {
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

  Future<void> switchUser(int id) async {
    await tokens.write(
      AirmiusSession(
        token: 'test-$id',
        locale: 'de',
        user: AirmiusUser.fromJson({'id': id, 'name': 'Synthetic'}),
      ),
    );
    await services.authState.restore();
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'PATCH') writes.add(request);
    final own = request.headers['Authorization'] == 'Bearer test-1';
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': switch (request.path) {
          '/api/v1/sport-profiles' => [],
          '/api/v1/users/me/sport-cv' => {
            'top_skills': [],
            'editable_skills': [
              if (own)
                {
                  'id': 42,
                  'name': 'Sprintstart',
                  'notes': 'Private Notiz',
                  'self_level': 'solid',
                  'is_visible': false,
                  if (writes.isNotEmpty) ...?writes.last.body,
                },
            ],
          },
          _ => <String, dynamic>{},
        },
      }),
    );
  }
}

Future<void> _tap(WidgetTester tester, Finder item) async {
  await tester.ensureVisible(item);
  await tester.pumpAndSettle();
  await tester.tap(item);
  await tester.pumpAndSettle();
}

class _LoopbackHttp extends HttpOverrides {}

void main() {
  if (Platform.environment['QA_PROFILE_FEEDBACK'] == '1') {
    test(
      'R30-38 browser recommendations and private skills via Laravel',
      () async {
        await HttpOverrides.runWithHttpOverrides(() async {
          const origin = 'http://127.0.0.1:44917';
          final http = HttpClient();
          try {
            final request = await http.getUrl(Uri.parse('$origin/up'));
            request.followRedirects = false;
            final response = await request.close();
            expect(response.statusCode, 200);
            expect(
              response.headers.value('x-airmius-browser-qa'),
              'isolated-sqlite',
            );
            await response.drain<void>();
          } finally {
            http.close(force: true);
          }
          const dir = '../../tmp/qa15-family';
          final rows =
              jsonDecode(await File('$dir/qa42profile.json').readAsString())
                  as List;
          final password =
              jsonDecode(
                    await File('$dir/credentials.json').readAsString(),
                  )['password']
                  as String;
          AirmiusApiClient client([String? token]) => AirmiusApiClient(
            baseUrl: origin,
            transport: const AirmiusHttpTransport(baseUrl: origin),
            token: token,
          );
          Future<AirmiusApiClient> login(String account) async {
            final login = await client().login(
              email: '$account@airmius.test',
              password: password,
            );
            return client(login['data']['token'] as String);
          }

          expect(rows, hasLength(3));
          for (final row in rows) {
            final slug = row['slug'] as String;
            expect(slug, matches(RegExp(r'^qa-workspace-[a-f0-9]{10}$')));
            final suffix = slug.split('-').last;
            final owner = await login('qa-team-a-$suffix');
            final other = await login('qa-team-b-$suffix');
            try {
              Future<Map> profile() async =>
                  (await other.sportCvForUser(row['id']))['data'] as Map;
              final before = await profile();
              expect(before['summary']['approved_recommendations'], 1);
              expect(before.containsKey('editable_skills'), isFalse);
              expect(before['top_skills'], isEmpty);
              final skill =
                  (await owner.sportCv())['data']['editable_skills'].single
                      as Map;
              expect(skill['notes'], '${"Ä" * 499}🏅');
              expect(skill['is_visible'], false);
              expect(skill['endorsements_count'], 1);
              final id = skill['id'] as int;
              Future<void> setVisible(bool visible) async {
                await owner.updateSportSkill(id, {
                  'self_level': 'strong',
                  'is_visible': visible,
                });
              }

              try {
                await setVisible(true);
                final shown = (await profile())['top_skills'].single as Map;
                expect(shown['endorsements_count'], 1);
                expect(shown.containsKey('notes'), isFalse);
              } finally {
                await setVisible(false);
              }
              expect((await profile())['top_skills'], isEmpty);
              expect(
                (await owner.sportCv())['data']['editable_skills']
                    .single['notes'],
                skill['notes'],
              );
            } finally {
              await owner.logout();
              await other.logout();
            }
          }
        }, _LoopbackHttp());
      },
    );
  }
  for (final size in [
    const Size(320, 640),
    const Size(640, 320),
    const Size(768, 1024),
    const Size(1440, 900),
  ]) {
    testWidgets(
      'T35-01/02/04/12 private skill, cancel, save and session change $size',
      (tester) async {
        const language = AirmiusLanguage.de;
        tester.view.physicalSize = size;
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        final api = _Sports();
        addTearDown(api.services.authState.dispose);
        await api.switchUser(1);
        final scope = AirmiusScope(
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
              home: const SportsCenterScreen(),
            ),
          ),
        );
        final t = scope.t;
        await tester.pumpWidget(scope);
        await tester.pumpAndSettle();

        await _tap(tester, find.text(t('sports.skills')).last);
        final edit = find.byTooltip(t('sports.editSkill'));
        await _tap(tester, edit);
        final fields = find.byType(TextField);
        expect(
          tester.widget<TextField>(fields).controller!.text,
          'Private Notiz',
        );
        expect(
          tester.widget<SwitchListTile>(find.byType(SwitchListTile)).value,
          isFalse,
        );
        await tester.enterText(fields, 'Abbruch');
        await tester.binding.handlePopRoute();
        await tester.pumpAndSettle();
        expect(api.writes, isEmpty);
        await _tap(tester, edit);
        expect(
          tester.widget<TextField>(fields).controller!.text,
          'Private Notiz',
        );
        tester.view.viewInsets = FakeViewPadding(
          bottom: size.height < 500 ? 95 : 200,
        );
        const medal = '🏅';
        final value = '${"ü" * 498}é$medal';
        await tester.enterText(fields, '${value}x');
        await tester.pumpAndSettle();
        expect(find.text('Maximal 500 Zeichen.'), findsOneWidget);
        final save = find.widgetWithText(FilledButton, t('save'));
        expect(tester.widget<FilledButton>(save).onPressed, isNull);
        await tester.enterText(fields, '  $value  ');
        await tester.pumpAndSettle();
        await _tap(tester, save);
        tester.view.resetViewInsets();
        await tester.pumpAndSettle();
        expect(api.writes.single.path, '/api/v1/sport-skills/42');
        expect(api.writes.single.body, {
          'notes': value,
          'self_level': 'solid',
          'is_visible': false,
        });
        await _tap(tester, edit);
        expect(tester.widget<TextField>(fields).controller!.text, value);
        await api.switchUser(2);
        await tester.pumpAndSettle();
        expect(find.byType(AlertDialog), findsNothing);
        expect(find.textContaining('Sprintstart'), findsNothing);
        expect(api.writes, hasLength(1));
      },
    );
  }
}
