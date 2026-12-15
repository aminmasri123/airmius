import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/screens/learning_course_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

class _LocalLearningTransport implements AirmiusApiTransport {
  _LocalLearningTransport(this.base);
  final Uri base;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path != '/up' && !request.path.startsWith('/api/v1/')) {
      throw StateError('Unexpected learning test path');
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
        throw StateError('Expected an isolated learning database');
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
  expect(role, anyOf('early', 'late'));
  expect(suffix, matches(r'^[a-f0-9]{10}$'));
  expect(env['APPDATA'], state);
  final transport = _LocalLearningTransport(Uri.parse(base));
  final up = await transport.send(
    const AirmiusApiRequest(method: 'GET', path: '/up'),
  );
  expect(up.statusCode, 200);
  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final client = AirmiusApiClient(baseUrl: base, transport: transport);
  final signed = await client.login(
    email: 'qa-unlock-$role-$suffix@airmius.test',
    password: credentials['password'],
  );
  return AirmiusApiClient(
    baseUrl: base,
    transport: transport,
    token: signed['data']['token'] as String,
  );
}

void main() {
  LocalWidgetBinding();

  testWidgets(
    'T14-04 enrolled clients observe their own deadline and progress',
    (tester) async {
      final phase = Platform.environment['QA_LEARNING_PHASE']!;
      final suffix = Platform.environment['QA_LEARNING_SUFFIX']!;
      final deadline = DateTime.parse(
        Platform.environment['QA_LEARNING_AVAILABLE']!,
      );
      final id = int.parse(Platform.environment['QA_BRIDGE_ID']!);
      expect(phase, anyOf('locked', 'complete'));
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      for (final role in phase == 'locked' ? ['early'] : ['early', 'late']) {
        final client = (await tester.runAsync(() => _signIn(role, suffix)))!;
        try {
          final data = (await tester.runAsync(
            () => client.learningCourse(id),
          ))!['data'];
          final next = data['sections'][0]['lessons'][1];
          final available = DateTime.parse(next['available_at']).toLocal();
          final blocked = phase == 'locked' || role == 'late';
          expect(available.isAtSameMomentAs(deadline), role == 'early');
          expect(data['enrollment']['progress_percent'], 50);
          expect(next['locked'], blocked);
          expect(next['content'], blocked ? null : 'Inhalt Aufbau $suffix');
          if (blocked) {
            await tester.runAsync(
              () => expectLater(
                client.completeLearningLesson(id, next['id']),
                throwsA(
                  isA<AirmiusApiException>().having(
                    (e) => e.statusCode,
                    'status',
                    403,
                  ),
                ),
              ),
            );
          }

          final bridge = await pumpLocalScreen(
            tester,
            client,
            LearningCourseDetailScreen(courseId: id),
          );
          final section = find.text('Mein Trainingsplan');
          final entry = find.widgetWithText(ListTile, 'QA Aufbau');
          Future<void> check({required bool locked, int progress = 50}) async {
            await tester.scrollUntilVisible(
              section,
              220,
              scrollable: find.byType(Scrollable).first,
            );
            await tester.pumpAndSettle();
            expect(find.text('Fortschritt · $progress%'), findsOneWidget);
            if (entry.evaluate().isEmpty) {
              await tester.tap(section);
              await tester.pumpAndSettle();
            }
            await tester.ensureVisible(entry);
            await tester.pumpAndSettle();
            final tile = tester.widget<ListTile>(entry);
            expect(tile.enabled, !locked);
            if (locked) {
              final context = tester.element(entry);
              final material = MaterialLocalizations.of(context);
              final day = material.formatShortDate(available);
              final time = material.formatTimeOfDay(
                TimeOfDay.fromDateTime(available),
                alwaysUse24HourFormat: MediaQuery.alwaysUse24HourFormatOf(
                  context,
                ),
              );
              expect(
                (tile.subtitle as Text).data,
                contains('Noch gesperrt · $day $time'),
              );
              expect(
                find.textContaining('Inhalt Aufbau $suffix'),
                findsNothing,
              );
            } else {
              expect(
                (tile.subtitle as Text).data,
                isNot(contains('Noch gesperrt')),
              );
            }
          }

          await check(locked: blocked);
          if (phase == 'locked') {
            // Leave this course open across the actual server deadline.
            await tester.runAsync(() async {
              final remaining = deadline.difference(DateTime.now());
              expect(remaining.inMilliseconds, inInclusiveRange(1, 75000));
              await Future<void>.delayed(
                remaining + const Duration(seconds: 1),
              );
            });
            await tester.tap(find.byTooltip('Lernbereich neu laden'));
            await bridge.settle(tester);
            await check(locked: false);
          } else if (role == 'early') {
            await tester.tap(entry);
            await bridge.settle(tester);
            expect(find.textContaining('Inhalt Aufbau $suffix'), findsWidgets);
            final complete = find.text('Als abgeschlossen markieren');
            await tester.ensureVisible(complete);
            await tester.pumpAndSettle();
            await tester.tap(complete);
            await bridge.settle(tester);
            if (find.byType(AlertDialog).evaluate().isNotEmpty) {
              await tester.tap(find.widgetWithText(TextButton, 'Weiter'));
              await tester.pumpAndSettle();
            }
            expect(find.text('100%'), findsWidgets);
            expect(complete, findsNothing);
            await tester.tap(find.byType(BackButton));
            await bridge.settle(tester);
            await check(locked: false, progress: 100);
            expect(
              (tester.widget<ListTile>(entry).subtitle as Text).data,
              contains('Abgeschlossen'),
            );
          }
          expect(tester.takeException(), isNull);
        } finally {
          await tester.pumpWidget(const SizedBox.shrink());
          await tester.runAsync(client.logout);
        }
      }
    },
    timeout: const Timeout(Duration(minutes: 2)),
  );
}
