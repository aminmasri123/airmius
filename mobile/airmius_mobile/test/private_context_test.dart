import 'dart:async';
import 'dart:io';
import 'dart:ui' as ui;
import 'package:http/io_client.dart';
import 'package:http_parser/http_parser.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/widgets/airmius_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalHttp extends HttpOverrides {}

final _png = base64Decode(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
);

class _Files implements AirmiusApiTransport {
  _Files([this.origin = 'https://airmius.com']);
  final String origin;
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: AirmiusAppEnvironment(
      apiBaseUrl: origin,
      enableOfflineQueue: false,
    ),
    transport: this,
    tokenStore: tokens,
  );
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
    if (origin == 'http://127.0.0.1:45215') {
      return AirmiusHttpTransport(baseUrl: origin).send(request);
    }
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

    return response([]);
  }
}

const media = 'https://airmius.com/api/v1/files/1/preview';
Widget _app(_Files api, String url) => AirmiusServicesScope(
  container: api.services,
  child: MaterialApp(
    home: Scaffold(
      body: AirmiusMediaImage(
        url: url,
        height: 88,
        fallback: const Text("blocked"),
      ),
    ),
  ),
);

void main() {
  test(
    'T34-05 private thumbnail paths retain the protected route and query',
    () {
      final uri = Uri.parse(
        resolveAirmiusImageUrl('/api/v1/files/1/preview?thumbnail=1')!,
      );
      expect(uri.path, '/api/v1/files/1/preview');
      expect(uri.queryParameters, {'thumbnail': '1'});
    },
  );
  test('T34-10 errors must not echo diagnostic bodies or request paths', () {
    for (final body in [
      '{"token":"synthetic-private"}',
      jsonEncode({
        'message': jsonEncode({'secret': 'synthetic-private'}),
      }),
      '/api/v1/search?q=synthetic-private',
      '{"message":"Bearer synthetic-private"}',
      '{"errors":{"email":["https://example.test/?token=synthetic-private"]}}',
      'client disconnected, uri=https://example.test/search?q=synthetic-private',
      '{"password":"synthetic-private","message":"Required"}',
      'Authorization: Basic synthetic-private',
      '/shared-files/synthetic-private',
      'session_id=synthetic-private',
    ]) {
      final error = AirmiusApiException(
        statusCode: 422,
        body: body,
        path: '/api/v1/invites/synthetic-private',
      );
      expect(error.userMessage.contains('synthetic-private'), isFalse);
      expect(error.toString().contains('synthetic-private'), isFalse);
    }
    const ordinary = AirmiusApiException(
      statusCode: 422,
      body: '{"errors":{"name":["Bitte einen Namen eingeben."]}}',
      path: '/api/v1/test',
    );
    expect(ordinary.userMessage, 'Bitte einen Namen eingeben.');
  });
  testWidgets(
    'T34-10 protected previews never use a credential-bearing image cache key',
    (tester) async {
      final api = _Files();
      await api.switchUser(1);
      addTearDown(api.services.authState.dispose);
      await http.runWithClient(() async {
        await tester.pumpWidget(_app(api, media));
        for (final image in tester.widgetList<Image>(find.byType(Image))) {
          expect(image.image.toString().contains("test-1"), isFalse);
        }
        await tester.pumpAndSettle();
      }, () => MockClient((_) async => http.Response('', 403)));
    },
  );
  testWidgets(
    'T34-05 a late private image cannot outlive its account or a permission refresh',
    (tester) async {
      final api = _Files();
      await api.switchUser(1);
      addTearDown(api.services.authState.dispose);
      final waiting = Completer<http.Response>();
      final seen = <String?>[];
      await http.runWithClient(
        () async {
          await tester.pumpWidget(_app(api, media));
          await tester.pump();
          expect(seen.length, 1);
          await api.switchUser(2);
          await tester.pump();
          waiting.complete(
            http.Response.bytes(
              [1, 2, 3],
              200,
              headers: {'content-type': 'image/png'},
            ),
          );
          await tester.pumpAndSettle();
          expect(seen, ['Bearer test-1', 'Bearer test-2']);
          expect(find.text('blocked'), findsOneWidget);
          expect(find.byType(Image), findsNothing);
          await api.switchUser(2);
          await tester.pumpAndSettle();
          expect(seen.length, 3);
        },
        () => MockClient((r) async {
          seen.add(r.headers['Authorization']);
          expect(r.followRedirects, isFalse);
          return seen.length == 1 ? waiting.future : http.Response('', 403);
        }),
      );
    },
  );
  testWidgets(
    'T34-10 no other port or protocol receives protected media credentials',
    (tester) async {
      final api = _Files();
      await api.switchUser(1);
      addTearDown(api.services.authState.dispose);
      var calls = 0;
      await http.runWithClient(
        () async {
          for (final url in [
            media.replaceFirst('https:', 'http:'),
            media.replaceFirst('.com/', '.com:8081/'),
            media.replaceFirst('.com/', '.com.example.test/'),
          ]) {
            await tester.pumpWidget(_app(api, url));
            await tester.pump();
            expect(find.byType(Image), findsNothing);
            expect(find.text('blocked'), findsOneWidget);
          }
          expect(calls, 0);
        },
        () => MockClient((r) async {
          calls++;
          return http.Response('', 403);
        }),
      );
    },
  );

  if (Platform.environment['QA_CONTEXT_R45'] == '1') {
    testWidgets(
      'T34-05 real Laravel file preview loses its pixels on a new login',
      (tester) async {
        const origin = 'http://127.0.0.1:45215';
        const dir = '../../tmp/qa45scope';
        final api = _Files(origin);
        addTearDown(api.services.authState.dispose);
        final access = await tester.runAsync(
          () => HttpOverrides.runWithHttpOverrides(() async {
            final probe = HttpClient();
            try {
              final request = await probe.getUrl(Uri.parse('$origin/up'));
              request.followRedirects = false;
              final health = await request.close();
              expect(
                health.headers.value('x-airmius-browser-qa'),
                'isolated-sqlite',
              );
              await health.drain<void>();
            } finally {
              probe.close(force: true);
            }
            final seed = (await File('$dir/seed.txt').readAsLines())
                .singleWhere((s) => s.startsWith('BROWSER_QA_WORKSPACE='));
            final slug =
                jsonDecode(
                      seed.substring('BROWSER_QA_WORKSPACE='.length),
                    )['login']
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
            final upload =
                http.MultipartRequest(
                    'POST',
                    Uri.parse('$origin/api/v1/uploads'),
                  )
                  ..followRedirects = false
                  ..headers.addAll({
                    'Authorization': 'Bearer ${owner.token}',
                    'Accept': 'application/json',
                  })
                  ..fields['scope'] = 'user'
                  ..files.add(
                    http.MultipartFile.fromBytes(
                      'file',
                      _png,
                      filename: 'test-private.png',
                      contentType: MediaType('image', 'png'),
                    ),
                  );
            final response = await http.Response.fromStream(
              await upload.send(),
            );
            expect(response.statusCode, 201);
            final file = jsonDecode(response.body)['data']['id'] as int;
            return (owner, other, '$origin/api/v1/files/$file/preview');
          }, _LocalHttp()),
        );
        if (access == null) fail('Local setup failed');
        final (owner, other, url) = access;
        final awaiting = <(http.Request, Completer<http.Response>)>[];
        Future<void> activate(AirmiusApiClient user) async {
          await tester.runAsync(
            () => HttpOverrides.runWithHttpOverrides(
              () => api.services.authState.signInWithToken(token: user.token!),
              _LocalHttp(),
            ),
          );
        }

        Future<void> reply(int status) async {
          expect(awaiting, hasLength(1));
          final (request, completer) = awaiting.removeAt(0);
          expect(request.url.toString(), url);
          expect(request.followRedirects, isFalse);
          final answer = await tester.runAsync(
            () => HttpOverrides.runWithHttpOverrides(() async {
              final client = IOClient(HttpClient());
              try {
                final sent = http.Request('GET', request.url)
                  ..followRedirects = false
                  ..headers.addAll(request.headers);
                return await http.Response.fromStream(await client.send(sent));
              } finally {
                client.close();
              }
            }, _LocalHttp()),
          );
          expect(answer?.statusCode, status);
          completer.complete(answer!);
          await tester.pumpAndSettle();
        }

        try {
          await activate(owner);
          await http.runWithClient(
            () async {
              await tester.pumpWidget(_app(api, url));
              await tester.pump();
              await reply(200);
              final image =
                  tester.widget<Image>(find.byType(Image)).image as MemoryImage;
              // Laravel converts uploads to WebP where GD is available.
              final size = await tester.runAsync(() async {
                final codec = await ui.instantiateImageCodec(image.bytes);
                final frame = await codec.getNextFrame();
                final size = (frame.image.width, frame.image.height);
                frame.image.dispose();
                codec.dispose();
                return size;
              });
              expect(size, (1, 1));
              await tester.pumpAndSettle();
              expect(imageCache.containsKey(image), isTrue);
              await activate(other);
              await tester.pump();
              expect(find.byType(Image), findsNothing);
              expect(imageCache.containsKey(image), isFalse);
              await reply(403);
              expect(find.text('blocked'), findsOneWidget);
            },
            () => MockClient((request) {
              final c = Completer<http.Response>();
              awaiting.add((request, c));
              return c.future;
            }),
          );
        } finally {
          await tester.runAsync(
            () => HttpOverrides.runWithHttpOverrides(() async {
              await owner.logout();
              await other.logout();
            }, _LocalHttp()),
          );
        }
      },
    );
  }
}
