import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/website_project_screen.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

const _path = '/api/v1/commerce/website-requests/37';
const _save = 'Dateien privat speichern';
const _pick = 'Dateien hinzufügen';
const _submit = 'Anfrage absenden';
const _remove = 'Datei entfernen';

class _Picker extends FilePicker {
  @override
  Future<FilePickerResult?> pickFiles({
    String? dialogTitle,
    String? initialDirectory,
    FileType type = FileType.any,
    List<String>? allowedExtensions,
    Function(FilePickerStatus)? onFileLoading,
    bool allowCompression = false,
    int compressionQuality = 0,
    bool allowMultiple = false,
    bool withData = false,
    bool withReadStream = false,
    bool lockParentWindow = false,
    bool readSequential = false,
  }) async {
    return FilePickerResult([
      for (final name in ['logo.png', 'plan.pdf'])
        PlatformFile(name: name, size: 2, bytes: Uint8List.fromList([22, 23])),
    ]);
  }
}

class _Project implements AirmiusApiTransport {
  bool draft = true, canManage = true, failDelete = false;
  String? savedKey;
  String? revision;
  bool failRead = false;
  final files = <int, String>{};
  final writes = <AirmiusApiRequest>[];
  final reads = <String?>[];
  static const ok = AirmiusApiResponse(statusCode: 200, body: '{"ok":true}');
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final auth = request.headers['Authorization'];
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'id': auth == 'Bearer qa-owner' ? 1 : 2,
            'name': 'QA',
            'email': 'qa@example.test',
          },
        }),
      );
    }
    if (request.method != 'GET') writes.add(request);
    if (request.path == _path) reads.add(auth);
    if (auth != 'Bearer qa-owner') {
      return const AirmiusApiResponse(
        statusCode: 403,
        body: '{"message":"Zugriff verweigert"}',
      );
    }
    if (request.path == _path && request.method == 'PATCH') {
      if (revision != null &&
          request.body?['draft_files_revision'] != revision) {
        return const AirmiusApiResponse(
          statusCode: 409,
          body: '{"code":"draft_files_changed"}',
        );
      }
      draft = false;
      return ok;
    }
    if (request.method == 'DELETE' &&
        request.path.startsWith('$_path/draft-attachments/')) {
      if (failDelete) {
        return const AirmiusApiResponse(
          statusCode: 503,
          body: '{"message":"Entfernen fehlgeschlagen"}',
        );
      }
      files.remove(int.parse(request.path.split('/').last));
      return ok;
    }
    if (request.path != _path || request.method != 'GET') {
      throw StateError('Unexpected request');
    }
    if (failRead) {
      return const AirmiusApiResponse(
        statusCode: 503,
        body: '{"message":"Abgleich fehlgeschlagen"}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 37,
          'project_title': 'Verein A',
          'status': draft ? 'draft' : 'new',
          'can_edit': true,
          'can_manage_draft_files': canManage && draft,
          if (draft && revision != null) 'draft_files_revision': revision,
          'can_comment': !draft,
        },
        'messages': {
          'last_page': 1,
          'data': [
            if (!draft)
              {
                'id': 9,
                'kind': 'comment',
                'author': 'Admin',
                'body': 'Beide Dateien erhalten',
              },
            if (files.isNotEmpty)
              {
                'id': 3,
                'kind': 'draft_files',
                if (draft && canManage && savedKey != null)
                  'request_key': savedKey,
                'author': 'Verein A',
                'attachments': [
                  for (final e in files.entries)
                    {
                      'id': e.key,
                      'name': e.value,
                      'download_url':
                          '/website-projects/37/attachments/${e.key}',
                    },
                ],
              },
          ],
        },
      }),
    );
  }
}

Future<AirmiusServiceContainer> _mount(
  WidgetTester tester,
  _Project api, {
  AirmiusLanguage language = AirmiusLanguage.de,
  Size size = const Size(390, 844),
}) async {
  tester.view.physicalSize = size;
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  FilePicker.platform = _Picker();
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test/api/v1',
      enableOfflineQueue: false,
    ),
    tokenStore: AirmiusMemoryTokenStore(),
    transport: api,
  );
  await services.authState.signInWithToken(token: 'qa-owner');
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: const TextScaler.linear(1.3)),
            child: Directionality(
              textDirection: language.isRtl
                  ? TextDirection.rtl
                  : TextDirection.ltr,
              child: child!,
            ),
          ),
          home: const WebsiteProjectScreen(projectId: 37),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return services;
}

Future<void> _reach(
  WidgetTester tester,
  Finder finder, {
  bool up = false,
}) async {
  await tester.scrollUntilVisible(
    finder,
    up ? -290 : 290,
    scrollable: find.byType(Scrollable).first,
    maxScrolls: 17,
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder, {bool up = false}) async {
  await _reach(tester, finder, up: up);
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<void> _dialog(WidgetTester tester, String label) async {
  await tester.tap(
    find
        .descendant(of: find.byType(AlertDialog), matching: find.text(label))
        .last,
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T45-06 private two-file upload, retry, confirmation and published reply',
    (tester) async {
      final api = _Project();
      final requests = <http.Request>[];
      await http.runWithClient(
        () async {
          await _mount(tester, api);
          expect(find.textContaining('Der Entwurf ist privat'), findsOneWidget);
          await _tap(tester, find.text(_pick));
          expect(find.byType(TextField), findsNothing);
          await _reach(tester, find.text(_submit), up: true);
          expect(
            tester
                .widget<FilledButton>(
                  find.widgetWithText(FilledButton, _submit),
                )
                .onPressed,
            isNull,
          );
          await _tap(tester, find.text(_save));
          expect(find.text('Upload fehlgeschlagen'), findsOneWidget);
          expect(find.text('plan.pdf'), findsOneWidget);
          await _tap(tester, find.text(_save));
          expect(requests, hasLength(2));
          final keys = <String>[];
          for (final request in requests) {
            expect(request.url.path, '$_path/messages');
            expect(request.method, 'POST');
            expect(request.headers['Authorization'], 'Bearer qa-owner');
            final data = utf8.decode(request.bodyBytes, allowMalformed: true);
            expect(data, contains('name="draft_files"\r\n\r\n1\r\n'));
            expect(data, isNot(contains('name="body"')));
            expect(data, contains('filename="plan.pdf"'));
            expect(data, contains('filename="logo.png"'));
            keys.add(
              RegExp(
                r'name="request_key"\r\n\r\n([^\r]+)',
              ).firstMatch(data)!.group(1)!,
            );
          }
          expect(keys.first, keys.last);
          expect(api.writes, isEmpty);
          await _reach(tester, find.text('Im Entwurf gespeicherte Dateien'));
          await tester.tap(find.byTooltip('Aktualisieren'));
          await tester.pumpAndSettle();
          expect(find.text(_remove), findsNWidgets(2));
          await _tap(tester, find.text(_submit), up: true);
          expect(
            find.textContaining('alle gespeicherten Dateien'),
            findsWidgets,
          );
          await _dialog(tester, 'Abbrechen');
          expect(api.writes, isEmpty);
          await _tap(tester, find.text(_submit));
          await _dialog(tester, _submit);
          expect(api.writes.single.body, {'status': 'new'});
          await _reach(tester, find.text('plan.pdf'));
          expect(find.text('logo.png'), findsOneWidget);
          expect(find.text('Beide Dateien erhalten'), findsOneWidget);
          expect(find.text(_remove), findsNothing);
          expect(find.text(_save), findsNothing);
          expect(tester.takeException(), isNull);
        },
        () => MockClient((request) async {
          requests.add(request);
          if (requests.length == 1) {
            return http.Response('{"message":"Upload fehlgeschlagen"}', 503);
          }
          api.files.addAll({50: 'logo.png', 51: 'plan.pdf'});
          return http.Response('{"ok":true}', 200);
        }),
      );
    },
  );

  for (final change in ['remove', 'append', 'failure', 'last', 'conflict']) {
    testWidgets(
      'T45-06 recheck uncertain stored files before selection change ($change)',
      (tester) async {
        final api = _Project();
        var attempts = 0;
        await http.runWithClient(
          () async {
            await _mount(tester, api);
            await _tap(tester, find.text(_pick));
            if (change == 'last') {
              await _reach(tester, find.text('plan.pdf'));
              await _tap(tester, find.byTooltip('Auswahl aufheben').last);
            }
            await _tap(tester, find.text(_save));
            expect(api.savedKey, isNotEmpty);
            api.failRead = change == 'failure';
            if (change == 'append') {
              await _tap(tester, find.text(_pick), up: true);
            } else if (change != 'conflict') {
              await _reach(tester, find.text('logo.png'), up: true);
              await _tap(tester, find.byTooltip('Auswahl aufheben').first);
            }
            expect(api.reads, hasLength(2));
            if (api.failRead) {
              expect(find.text('Abgleich fehlgeschlagen'), findsOneWidget);
              expect(find.text(_submit), findsNothing);
              expect(api.writes, isEmpty);
              api.failRead = false;
              await tester.tap(find.byTooltip('Aktualisieren'));
              await tester.pumpAndSettle();
            }
            await _reach(tester, find.text('Im Entwurf gespeicherte Dateien'));
            expect(find.text('logo.png'), findsOneWidget);
            expect(
              find.text('plan.pdf'),
              change == 'last' ? findsNothing : findsOneWidget,
            );
            expect(find.byTooltip('Auswahl aufheben'), findsNothing);
            expect(find.text(_remove), findsNWidgets(api.files.length));
            expect(attempts, 1);
            await _tap(tester, find.text(_submit), up: true);
            expect(
              find.descendant(
                of: find.byType(AlertDialog),
                matching: find.textContaining('logo.png'),
              ),
              findsOneWidget,
            );
            expect(
              find.descendant(
                of: find.byType(AlertDialog),
                matching: find.textContaining('plan.pdf'),
              ),
              change == 'last' ? findsNothing : findsOneWidget,
            );
            await _dialog(tester, 'Abbrechen');
            expect(api.writes, isEmpty);
            expect(tester.takeException(), isNull);
          },
          () => MockClient((request) async {
            attempts++;
            final data = utf8.decode(request.bodyBytes, allowMalformed: true);
            api.savedKey = RegExp(
              r'name="request_key"\r\n\r\n([^\r]+)',
            ).firstMatch(data)!.group(1)!;
            api.files.addAll({
              50: 'logo.png',
              if (change != 'last') 51: 'plan.pdf',
            });
            if (change == 'conflict') return http.Response('{}', 409);
            throw TimeoutException('lost response');
          }),
        );
      },
    );
  }

  testWidgets(
    'T45-06 changed draft revision requires a second explicit confirmation',
    (tester) async {
      final api = _Project()..revision = 'revision-original';
      await _mount(tester, api);
      await _tap(tester, find.text(_submit));
      api.revision = 'revision-changed';
      api.files[52] = 'new-on-other-device.png';
      await _dialog(tester, _submit);
      expect(api.draft, isTrue);
      expect(api.writes.single.body, {
        'status': 'new',
        'draft_files_revision': 'revision-original',
      });
      expect(
        find.textContaining('Die Dateien im Entwurf haben sich geändert.'),
        findsWidgets,
      );
      await _reach(tester, find.text('new-on-other-device.png'));
      await _tap(tester, find.text(_submit), up: true);
      expect(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.textContaining('new-on-other-device.png'),
        ),
        findsOneWidget,
      );
      await _dialog(tester, _submit);
      expect(api.writes, hasLength(2));
      expect(api.writes.last.body, {
        'status': 'new',
        'draft_files_revision': 'revision-changed',
      });
      expect(api.draft, isFalse);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T45-06 cancel, failed removal and retry delete only the chosen file',
    (tester) async {
      final api = _Project()..files.addAll({50: 'logo.png', 51: 'plan.pdf'});
      await _mount(tester, api);
      await _reach(tester, find.text('plan.pdf'));
      await _tap(tester, find.text(_remove).last);
      expect(
        find.textContaining(
          'Diese Datei aus dem Entwurf entfernen?\n\nplan.pdf',
        ),
        findsOneWidget,
      );
      await _dialog(tester, 'Abbrechen');
      expect(api.writes, isEmpty);
      api.failDelete = true;
      await _tap(tester, find.text(_remove).last);
      await _dialog(tester, _remove);
      expect(find.text('Entfernen fehlgeschlagen'), findsOneWidget);
      expect(find.text('plan.pdf'), findsOneWidget);
      api.failDelete = false;
      await _tap(tester, find.text(_remove).last);
      await _dialog(tester, _remove);
      expect(api.writes.map((e) => e.path), [
        '$_path/draft-attachments/51',
        '$_path/draft-attachments/51',
      ]);
      expect(api.writes.every((e) => e.method == 'DELETE'), isTrue);
      expect(find.text('logo.png'), findsOneWidget);
      expect(find.text('plan.pdf'), findsNothing);
      expect(api.draft, isTrue);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T45-06 account switch closes the confirmation and hides the private data',
    (tester) async {
      final api = _Project()..files[50] = 'logo.png';
      final services = await _mount(tester, api);
      await _tap(tester, find.text(_remove));
      await services.authState.signInWithToken(token: 'qa-other');
      await tester.pumpAndSettle();
      expect(api.reads.last, 'Bearer qa-other');
      expect(find.byType(AlertDialog), findsNothing);
      expect(find.text('Zugriff verweigert'), findsOneWidget);
      expect(find.textContaining('logo.png'), findsNothing);
      expect(find.textContaining('Verein A'), findsNothing);
      expect(api.writes, isEmpty);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T45-06 a draft selection cannot become a message after submission in another tab',
    (tester) async {
      final api = _Project();
      await _mount(tester, api);
      await _tap(tester, find.text(_pick));
      await _reach(tester, find.text('plan.pdf'));
      expect(find.text('plan.pdf'), findsOneWidget);
      api.draft = false;
      await tester.tap(find.byTooltip('Aktualisieren'));
      await tester.pumpAndSettle();
      await _reach(tester, find.text('Nachricht senden'));
      expect(find.text('plan.pdf'), findsNothing);
      await _tap(tester, find.text('Nachricht senden'));
      expect(api.writes, isEmpty);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('T45-06 a delayed upload never refreshes another account', (
    tester,
  ) async {
    final api = _Project();
    final waiting = Completer<http.Response>();
    final requests = <http.Request>[];
    await http.runWithClient(
      () async {
        final services = await _mount(tester, api);
        await _tap(tester, find.text(_pick));
        await _reach(tester, find.text(_save));
        await tester.tap(find.text(_save));
        await tester.pump();
        expect(requests.single.headers['Authorization'], 'Bearer qa-owner');
        await services.authState.signInWithToken(token: 'qa-other');
        await tester.pump();
        waiting.complete(http.Response('{"ok":true}', 200));
        await tester.pumpAndSettle();
        expect(api.reads, ['Bearer qa-owner', 'Bearer qa-other']);
        expect(find.textContaining('Verein A'), findsNothing);
        expect(find.text('plan.pdf'), findsNothing);
        expect(find.text('Zugriff verweigert'), findsOneWidget);
        expect(api.writes, isEmpty);
        expect(tester.takeException(), isNull);
      },
      () => MockClient((request) async {
        requests.add(request);
        return waiting.future;
      }),
    );
  });

  for (final (language, size, remove, cancel, save) in [
    (
      AirmiusLanguage.fr,
      const Size(768, 1024),
      'Retirer le fichier',
      'Annuler',
      'Enregistrer les fichiers en privé',
    ),
    (
      AirmiusLanguage.en,
      const Size(1440, 900),
      'Remove file',
      'Cancel',
      'Save files privately',
    ),
  ]) {
    testWidgets(
      'T45-06 draft actions and cancellation on $size in ${language.name}',
      (tester) async {
        final api = _Project()..files[50] = 'logo.png';
        await _mount(tester, api, language: language, size: size);
        await _reach(tester, find.text(save));
        await _tap(tester, find.text(remove));
        await _dialog(tester, cancel);
        expect(find.text('logo.png'), findsOneWidget);
        expect(api.writes, isEmpty);
        expect(tester.takeException(), isNull);
      },
    );
  }

  testWidgets('T45-06 without draft management no file actions in Arabic', (
    tester,
  ) async {
    final api = _Project()
      ..canManage = false
      ..files[50] = 'logo.png';
    await _mount(tester, api, language: AirmiusLanguage.ar);
    await _reach(tester, find.text('logo.png'));
    expect(find.text('إرفاق ملفات'), findsNothing);
    expect(find.text('إزالة الملف'), findsNothing);
    expect(find.text('حفظ الملفات بشكل خاص'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
