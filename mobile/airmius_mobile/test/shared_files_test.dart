import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:http/http.dart' as net;
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/file_manager_screen.dart';
import 'package:airmius/screens/file_preview_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalHttp extends HttpOverrides {}

class _Files implements AirmiusApiTransport {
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

  bool published = false;
  bool lost = false;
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

    if (path == '/api/v1/files') {
      return response({
        'scope': {'type': 'user'},
        'folders': [],
        'files': [
          if (owner)
            {
              'id': 31,
              'display_name': 'Notiz.txt',
              'type': 'text/plain',
              'size': 20,
              'has_public_shares': published,
            },
        ],
      });
    }
    if (path.endsWith('/public-share')) {
      writes.add(request);
      published = request.method == 'POST';
      if (wait != null) await wait!.future;
      if (lost) throw const SocketException('Interrupted');
      return response({
        'file_id': 31,
        'revoked': !published,
        'url': 'https://example.test/shared-files/qa',
      });
    }
    return response([]);
  }
}

Future<_Files> _open(WidgetTester tester) async {
  final api = _Files();
  addTearDown(api.services.authState.dispose);
  await api.switchUser(1);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: const MaterialApp(home: FileManagerScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return api;
}

Future<void> menu(WidgetTester tester) async {
  final target = find.byTooltip('Dateiaktionen');
  await tester.ensureVisible(target);
  await tester.tap(target);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T35-12 dismiss menu then reconcile interrupted link creation and revoke',
    (tester) async {
      final api = await _open(tester);
      await menu(tester);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(api.writes, isEmpty);
      await menu(tester);
      api.lost = true;
      await tester.tap(find.text('Öffentlichen Link kopieren'));
      await tester.pumpAndSettle();
      expect(api.writes, hasLength(1));
      await menu(tester);
      api.lost = false;
      await tester.tap(find.text('Öffentliche Links widerrufen'));
      await tester.pumpAndSettle();
      expect(api.published, isFalse);
      expect(api.writes, hasLength(2));
    },
  );
  for (final pending in [true, false]) {
    testWidgets(
      'T36-02 Hide the public link on account change pending=$pending',
      (tester) async {
        final api = await _open(tester);
        if (pending) api.wait = Completer<void>();
        int copies = 0;
        final messenger = tester.binding.defaultBinaryMessenger;
        messenger.setMockMethodCallHandler(SystemChannels.platform, (
          call,
        ) async {
          if (call.method == 'Clipboard.setData') {
            copies++;
            throw PlatformException(code: 'denied');
          }
          return null;
        });
        addTearDown(
          () =>
              messenger.setMockMethodCallHandler(SystemChannels.platform, null),
        );
        await menu(tester);
        await tester.tap(find.text('Öffentlichen Link kopieren'));
        await tester.pump();
        await tester.pump(const Duration(milliseconds: 500));
        await tester.pump(const Duration(milliseconds: 500));
        if (!pending) expect(find.byType(SelectableText), findsOneWidget);
        await api.switchUser(2);
        api.wait?.complete();
        await tester.pumpAndSettle();
        expect(find.byType(SelectableText), findsNothing);
        expect(find.text('Notiz.txt'), findsNothing);
        expect(copies, pending ? 0 : 1);
      },
    );
  }
  testWidgets('T36-02 private preview is tied to its opening session', (
    tester,
  ) async {
    final api = await _open(tester);
    await menu(tester);
    await tester.tap(find.text('Datei herunterladen'));
    await tester.pumpAndSettle();
    expect(find.byType(FilePreviewScreen), findsOneWidget);
    await api.switchUser(2);
    await tester.pumpAndSettle();
    expect(find.text('Notiz.txt'), findsNothing);
    expect(find.byType(FilePreviewScreen), findsOneWidget);
  });
  test('Offline share changes are never queued or silently retried', () async {
    final inner = _Files()..lost = true;
    final transport = AirmiusQueuedTransport(
      inner: inner,
      timeout: const Duration(seconds: 1),
    )..offline = true;
    final client = AirmiusApiClient(
      baseUrl: 'https://example.test',
      transport: transport,
      token: 'test-1',
    );
    for (final action in [
      client.createPublicFileShare,
      client.revokePublicFileShares,
    ]) {
      await expectLater(action(31), throwsA(isA<AirmiusApiException>()));
    }
    expect(transport.queue, isEmpty);
    transport.offline = false;
    await expectLater(
      client.createPublicFileShare(31),
      throwsA(isA<AirmiusApiException>()),
    );
    expect(inner.writes, hasLength(1));
  });
  if (Platform.environment['QA_FILES_R44'] == '1') {
    test(
      'File sharing, personal download and revocation against the isolated server',
      () async {
        await HttpOverrides.runWithHttpOverrides(() async {
          const origin = 'http://127.0.0.1:45214';
          const dir = '../../tmp/qa44files';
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
          final seed = (await File('$dir/seed.txt').readAsLines()).singleWhere(
            (s) => s.startsWith('BROWSER_QA_WORKSPACE='),
          );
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
          try {
            final rows = (await owner.fileWorkspace())['data']['files'] as List;
            final id = rows.single['id'] as int;
            final fileClient = net.Client();
            try {
              final bytes = await managedFileBytes(
                fileClient,
                Uri.parse(origin),
                id,
                owner.token!,
              );
              expect(utf8.decode(bytes), rows.single['display_name']);
              await expectLater(
                managedFileBytes(
                  fileClient,
                  Uri.parse(origin),
                  id,
                  other.token!,
                ),
                throwsStateError,
              );
              final public =
                  (await owner.createPublicFileShare(id))['data']['url']
                      as String;
              expect(Uri.parse(public).origin, origin);
              expect((await fileClient.get(Uri.parse(public))).statusCode, 200);
              await expectLater(
                other.revokePublicFileShares(id),
                throwsA(isA<AirmiusApiException>()),
              );
              await owner.revokePublicFileShares(id);
              expect((await fileClient.get(Uri.parse(public))).statusCode, 404);
            } finally {
              fileClient.close();
            }
          } finally {
            await owner.logout();
            await other.logout();
          }
        }, _LocalHttp());
      },
    );
  }
}
