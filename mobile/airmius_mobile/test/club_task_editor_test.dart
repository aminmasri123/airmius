import 'dart:convert';
import 'dart:typed_data';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/club_tasks_screen.dart';

import 'club_calendar_test.dart' show openCalendar;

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
      PlatformFile(
        name: 'calendar.txt',
        size: 2,
        bytes: Uint8List.fromList([65, 66]),
      ),
    ]);
  }
}

void main() {
  testWidgets(
    'a failed comment is retained, a successful retry clears it and revoked access hides details',
    (tester) async {
      var attempts = 0;
      final keys = <String?>[];
      var revoked = false;
      await openCalendar(
        tester,
        AirmiusLanguage.en,
        onRequest: (request) {
          if (request.path.endsWith('/comments')) {
            keys.add(request.headers['Idempotency-Key']);
            attempts++;
            if (revoked) {
              return const AirmiusApiResponse(statusCode: 403, body: '{}');
            }
            if (attempts == 1) {
              return const AirmiusApiResponse(statusCode: 503, body: '{}');
            }
            return const AirmiusApiResponse(
              statusCode: 201,
              body: '{"data":{"id":3}}',
            );
          }
          if (request.path.endsWith('/tasks')) {
            if (revoked) {
              return const AirmiusApiResponse(statusCode: 403, body: '{}');
            }
            return AirmiusApiResponse(
              statusCode: 200,
              body: jsonEncode({
                'data': [
                  {
                    'id': 42,
                    'title': 'Entry duty',
                    'description': 'Private details',
                    'status': 'open',
                    'due_at': DateTime.now().toIso8601String().substring(0, 10),
                  },
                ],
                'meta': {'members': [], 'teams': []},
              }),
            );
          }
          return null;
        },
      );
      final task = find.text('Entry duty');
      await tester.ensureVisible(task);
      await tester.tap(task);
      await tester.pumpAndSettle();
      final send = find.byIcon(Icons.send_outlined);
      final field = find.ancestor(of: send, matching: find.byType(TextField));
      await tester.ensureVisible(field);
      await tester.enterText(field, 'Open the doors');
      Future<void> submit() async {
        await tester.ensureVisible(send);
        await tester.tap(send);
        await tester.pumpAndSettle();
      }

      await submit();
      expect(
        tester.widget<TextField>(field).controller!.text,
        'Open the doors',
      );
      expect(find.textContaining('Confirmation is missing'), findsOneWidget);
      await submit();
      expect(tester.widget<TextField>(field).controller!.text, isEmpty);
      expect(find.textContaining('Confirmation is missing'), findsNothing);
      expect(attempts, 2);
      expect(keys.first, isNotNull);
      expect(keys.last, keys.first);
      revoked = true;
      await tester.enterText(field, 'Another note');
      await submit();
      expect(keys.last, isNot(keys.first));
      expect(find.text('This task is no longer available.'), findsOneWidget);
      expect(find.text('Private details'), findsNothing);
      expect(find.text('Entry duty'), findsNothing);
      expect(send, findsNothing);
    },
  );
  testWidgets('a concurrent edit keeps the draft but lost access closes it', (
    tester,
  ) async {
    var denied = false;
    final revisions = <String>[];
    await openCalendar(
      tester,
      AirmiusLanguage.en,
      onRequest: (request) {
        if (request.method == 'PUT') {
          revisions.add(request.body!['revision'] as String);
          return AirmiusApiResponse(statusCode: denied ? 403 : 409, body: '{}');
        }
        if (request.path.endsWith('/tasks')) {
          if (denied) {
            return const AirmiusApiResponse(statusCode: 403, body: '{}');
          }
          return AirmiusApiResponse(
            statusCode: 200,
            body: jsonEncode({
              'data': [
                {
                  'id': 42,
                  'title': revisions.isEmpty ? 'Before' : 'New title',
                  'can_update': true,
                  'revision': revisions.isEmpty ? 'old' : 'new',
                  'due_at': DateTime.now().toIso8601String().substring(0, 10),
                  'due_time': '11:30:00',
                },
              ],
              'meta': {'members': [], 'teams': []},
            }),
          );
        }
        return null;
      },
    );
    final scope = AirmiusScope.of(tester.element(find.byType(ClubTasksScreen)));
    final task = find.text('Before');
    await tester.ensureVisible(task);
    await tester.tap(task);
    await tester.pumpAndSettle();
    await tester.tap(find.byTooltip(scope.t('clubTasks.edit')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byType(TextFormField).first, 'My change');
    await tester.tap(find.text(scope.t('common.save')));
    await tester.pumpAndSettle();
    expect(revisions, ['old']);
    expect(find.text('My change'), findsOneWidget);
    expect(find.text(scope.t('clubTasks.conflict')), findsOneWidget);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    denied = true;
    await tester.tap(find.text(scope.t('common.save')));
    await tester.pumpAndSettle();
    expect(revisions, ['old', 'old']);
    expect(find.text('My change'), findsNothing);
    expect(find.text('New title'), findsNothing);
    expect(find.text(scope.t('clubTasks.unavailable')), findsOneWidget);
    expect(find.byType(TextFormField), findsNothing);
  });

  for (final author in [false, true]) {
    testWidgets(
      'task attachment removal is confirmed only for author=$author',
      (tester) async {
        final removed = <String>[];
        await openCalendar(
          tester,
          AirmiusLanguage.en,
          onRequest: (request) {
            if (request.method == 'DELETE') {
              removed.add(request.path);
              return const AirmiusApiResponse(statusCode: 204, body: '');
            }
            if (request.path.endsWith('/tasks')) {
              return AirmiusApiResponse(
                statusCode: 200,
                body: jsonEncode({
                  'data': [
                    {
                      'id': 42,
                      'title': 'Attached task',
                      'status': 'open',
                      'due_at': DateTime.now().toIso8601String().substring(
                        0,
                        10,
                      ),
                      'can_update': author,
                      'checklist': [
                        {'title': 'Bring water', 'done': false},
                      ],
                      'attachments': [
                        if (removed.isEmpty)
                          {
                            'id': 15,
                            'display_name': 'notes.txt',
                            'type': 'text/plain',
                          },
                      ],
                    },
                  ],
                  'meta': {'members': [], 'teams': []},
                }),
              );
            }
            return null;
          },
        );
        final task = find.text('Attached task');
        await tester.ensureVisible(task);
        await tester.tap(task);
        await tester.pumpAndSettle();
        expect(
          find.widgetWithText(ActionChip, 'Done'),
          author ? findsOneWidget : findsNothing,
        );
        final checkbox = tester.widget<CheckboxListTile>(
          find.widgetWithText(CheckboxListTile, 'Bring water'),
        );
        expect(checkbox.onChanged != null, author);
        final file = find.text('notes.txt');
        await tester.ensureVisible(file);
        await tester.pumpAndSettle();
        final action = find.byTooltip('Remove attachment');
        expect(action, author ? findsOneWidget : findsNothing);
        if (author) {
          await tester.tap(action);
          await tester.pumpAndSettle();
          await tester.tap(find.text('Cancel'));
          await tester.pumpAndSettle();
          expect(removed, isEmpty);
          expect(file, findsOneWidget);
          await tester.tap(action);
          await tester.pumpAndSettle();
          await tester.tap(find.text('Remove attachment'));
          await tester.pumpAndSettle();
          expect(removed, ['/api/v1/clubs/7/tasks/42/attachments/15']);
          expect(file, findsNothing);
        }
        expect(tester.takeException(), isNull);
      },
    );
  }

  testWidgets(
    'empty task cannot be submitted from the last tab and cancels without a prompt',
    (tester) async {
      var posts = 0;
      await openCalendar(
        tester,
        AirmiusLanguage.de,
        onRequest: (request) {
          if (request.method == 'POST') posts++;
          return null;
        },
      );
      final scope = AirmiusScope.of(
        tester.element(find.byType(ClubTasksScreen)),
      );
      await tester.tap(find.byKey(const ValueKey('calendar-add-task')));
      await tester.pumpAndSettle();
      await tester.tap(find.text(scope.t('clubTasks.editor.checklist')));
      await tester.pumpAndSettle();
      await tester.tap(find.text(scope.t('common.save')));
      await tester.pumpAndSettle();
      expect(find.text(scope.t('clubTasks.required')), findsWidgets);
      expect(find.byType(TextFormField).first.hitTestable(), findsOneWidget);
      expect(posts, 0);
      await tester.tap(find.text(scope.t('common.cancel')));
      await tester.pumpAndSettle();
      expect(find.byType(AlertDialog), findsNothing);
      expect(find.byKey(const ValueKey('calendar-add-task')), findsOneWidget);
    },
  );

  testWidgets(
    'failed task retains draft, successful retry with rejected attachment creates one task',
    (tester) async {
      FilePicker.platform = _Picker();
      final titles = <String>[];
      final keys = <String?>[];
      var uploads = 0;
      await http.runWithClient(
        () async {
          await openCalendar(
            tester,
            AirmiusLanguage.de,
            onRequest: (request) {
              if (request.method == 'POST' && request.path.endsWith('/tasks')) {
                keys.add(request.headers['Idempotency-Key']);
                titles.add(request.body!['title'] as String);
                if (titles.length == 1) {
                  return const AirmiusApiResponse(statusCode: 503, body: '{}');
                }
              }
              return null;
            },
          );
          final scope = AirmiusScope.of(
            tester.element(find.byType(ClubTasksScreen)),
          );
          await tester.tap(find.byKey(const ValueKey('calendar-add-task')));
          await tester.pumpAndSettle();
          await tester.enterText(
            find.byType(TextFormField).first,
            'A task to retry',
          );
          await tester.tap(find.text(scope.t('clubTasks.editor.checklist')));
          await tester.pumpAndSettle();
          final add = find.text(scope.t('clubTasks.addAttachment'));
          await tester.ensureVisible(add);
          await tester.tap(add);
          await tester.pumpAndSettle();
          expect(find.text('calendar.txt'), findsOneWidget);
          await tester.tap(find.text(scope.t('common.save')));
          await tester.pumpAndSettle();
          expect(find.text('calendar.txt'), findsOneWidget);
          expect(find.textContaining('Bestätigung fehlt'), findsOneWidget);
          expect(titles, ['A task to retry']);
          expect(uploads, 0);
          await tester.tap(find.text(scope.t('clubTasks.editor.basic')));
          await tester.pumpAndSettle();
          expect(find.text('A task to retry'), findsOneWidget);
          await tester.pump(const Duration(seconds: 5));
          await tester.pumpAndSettle();
          await tester.tap(find.text(scope.t('common.save')));
          await tester.pumpAndSettle();
          expect(titles, ['A task to retry', 'A task to retry']);
          expect(keys.first, isNotNull);
          expect(keys.last, keys.first);
          expect(uploads, 1);
          expect(
            find.byKey(const ValueKey('calendar-add-task')),
            findsOneWidget,
          );
          expect(
            find.text(scope.t('clubTasks.editor.attachmentFailed')),
            findsOneWidget,
          );
          expect(tester.takeException(), isNull);
        },
        () => MockClient((request) async {
          if (request.method == 'POST' &&
              request.url.path.endsWith('/tasks/99/attachments')) {
            uploads++;
          }
          return http.Response('{"message":"Rejected file"}', 422);
        }),
      );
    },
  );

  testWidgets(
    'a rejected upload hides stale content even when the refresh is offline',
    (tester) async {
      FilePicker.platform = _Picker();
      var uploads = 0;
      var reloads = 0;
      var saves = 0;
      await http.runWithClient(
        () async {
          await openCalendar(
            tester,
            AirmiusLanguage.de,
            onRequest: (request) {
              if (!request.path.endsWith('/tasks')) return null;
              if (request.method == 'POST') {
                saves++;
              } else if (uploads > 0) {
                reloads++;
                return const AirmiusApiResponse(statusCode: 503, body: '{}');
              }
              return null;
            },
          );
          final scope = AirmiusScope.of(
            tester.element(find.byType(ClubTasksScreen)),
          );
          final create = find.byKey(const ValueKey('calendar-add-task'));
          await tester.tap(create);
          await tester.pumpAndSettle();
          await tester.enterText(
            find.byType(TextFormField).first,
            'Private shift',
          );
          await tester.tap(find.text(scope.t('clubTasks.editor.checklist')));
          await tester.pumpAndSettle();
          final add = find.text(scope.t('clubTasks.addAttachment'));
          await tester.ensureVisible(add);
          await tester.tap(add);
          await tester.pumpAndSettle();
          expect(find.text('calendar.txt'), findsOneWidget);
          await tester.tap(find.text(scope.t('common.save')));
          await tester.pumpAndSettle();
          expect(saves, 1);
          expect(uploads, 1);
          expect(reloads, 1);
          expect(find.text('Private shift'), findsNothing);
          expect(find.text('calendar.txt'), findsNothing);
          expect(
            find.text(scope.t('clubTasks.editor.attachmentFailed')),
            findsNothing,
          );
          expect(tester.widget<FilledButton>(create).onPressed, isNull);
          expect(tester.takeException(), isNull);
        },
        () => MockClient((request) async {
          expect(request.url.path, endsWith('/tasks/99/attachments'));
          uploads++;
          return http.Response('{"message":"Access revoked"}', 403);
        }),
      );
    },
  );

  testWidgets('a member can only choose their allowed task scopes', (
    tester,
  ) async {
    await openCalendar(
      tester,
      AirmiusLanguage.en,
      onRequest: (request) {
        if (!request.path.endsWith('/tasks')) return null;
        return const AirmiusApiResponse(
          statusCode: 200,
          body: '{"data":[],"meta":{"visibilities":["personal","shared"]}}',
        );
      },
    );
    final scope = AirmiusScope.of(tester.element(find.byType(ClubTasksScreen)));
    await tester.tap(find.byKey(const ValueKey('calendar-add-task')));
    await tester.pumpAndSettle();
    await tester.tap(find.text(scope.t('clubTasks.editor.planning')));
    await tester.pumpAndSettle();
    final selected = find.text(scope.t('clubTasks.visibility.personal'));
    await tester.ensureVisible(selected);
    await tester.tap(selected);
    await tester.pumpAndSettle();
    expect(find.text(scope.t('clubTasks.visibility.shared')), findsOneWidget);
    expect(find.text(scope.t('clubTasks.visibility.club')), findsNothing);
    expect(find.text(scope.t('clubTasks.visibility.team')), findsNothing);
  });
  for (final language in AirmiusLanguage.values) {
    for (final scale in [1.0, 2.0]) {
      testWidgets(
        'T37-07 task editor at $scale is a full page in ${language.name}',
        (tester) async {
          await openCalendar(tester, language, textScale: scale);
          final scope = AirmiusScope.of(
            tester.element(find.byType(ClubTasksScreen)),
          );
          await tester.tap(find.byKey(const ValueKey('calendar-add-task')));
          await tester.pumpAndSettle();

          expect(find.byType(AlertDialog), findsNothing);
          expect(find.byType(BackButton), findsOneWidget);
          expect(find.text(scope.t('clubTasks.add')), findsOneWidget);
          expect(
            tester
                .getSize(find.byWidgetPredicate((widget) => widget is Form))
                .width,
            358,
          );

          await tester.enterText(find.byType(TextFormField).first, 'New task');
          tester.view.viewInsets = const FakeViewPadding(bottom: 300);
          await tester.pumpAndSettle();
          for (final tab in ['planning', 'checklist', 'basic']) {
            final finder = find.text(scope.t('clubTasks.editor.$tab'));
            await tester.ensureVisible(finder);
            await tester.tap(finder);
            await tester.pumpAndSettle();
            expect(tester.takeException(), isNull);
          }
          expect(find.text('New task'), findsOneWidget);
          expect(
            tester.getBottomRight(find.text(scope.t('common.save'))).dy,
            lessThan(844 - 300),
          );

          tester.view.resetViewInsets();
          await tester.tap(find.byType(BackButton));
          await tester.pumpAndSettle();
          expect(find.text(scope.t('clubTasks.editor.ask')), findsOneWidget);
          await tester.tap(find.text(scope.t('clubTasks.editor.keep')));
          await tester.pumpAndSettle();
          expect(find.text('New task'), findsOneWidget);
          await tester.binding.handlePopRoute();
          await tester.pumpAndSettle();
          await tester.tap(find.text(scope.t('clubTasks.editor.remove')));
          await tester.pumpAndSettle();
          expect(
            find.byWidgetPredicate((widget) => widget is Form),
            findsNothing,
          );
          expect(
            find.byKey(const ValueKey('calendar-add-task')),
            findsOneWidget,
          );
          expect(tester.takeException(), isNull);
        },
      );
    }
  }

  testWidgets('task editor searches assignees and retains checklist entries', (
    tester,
  ) async {
    await openCalendar(tester, AirmiusLanguage.de);
    final scope = AirmiusScope.of(tester.element(find.byType(ClubTasksScreen)));

    await tester.tap(find.byKey(const ValueKey('calendar-add-task')));
    await tester.pumpAndSettle();
    await tester.tap(find.text(scope.t('clubTasks.editor.planning')));
    await tester.pumpAndSettle();

    await tester.tap(find.text(scope.t('clubTasks.unassigned')).first);
    await tester.pumpAndSettle();
    await tester.enterText(
      find.widgetWithText(TextField, scope.t('membership.search')),
      'mira',
    );
    await tester.pumpAndSettle();
    expect(find.text('Mira Member'), findsOneWidget);
    expect(find.text('Alex Trainer'), findsNothing);
    await tester.tap(find.text('Mira Member'));
    await tester.pumpAndSettle();
    await tester.tap(find.text(scope.t('clubTasks.applySelection')));
    await tester.pumpAndSettle();
    expect(find.text('Mira Member'), findsOneWidget);

    await tester.tap(find.text(scope.t('clubTasks.editor.checklist')));
    await tester.pumpAndSettle();
    final add = find.widgetWithText(
      OutlinedButton,
      scope.t('clubTasks.checklistHint'),
    );
    await tester.tap(add);
    await tester.pumpAndSettle();
    final checklistField = find.widgetWithText(
      TextFormField,
      scope.t('clubTasks.checklistHint'),
    );
    await tester.enterText(checklistField, 'Bälle bestellen');
    await tester.ensureVisible(add);
    await tester.pumpAndSettle();
    await tester.tap(add);
    await tester.pumpAndSettle();
    expect(
      find.widgetWithText(TextFormField, scope.t('clubTasks.checklistHint')),
      findsNWidgets(2),
    );
    expect(find.text('Bälle bestellen'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
