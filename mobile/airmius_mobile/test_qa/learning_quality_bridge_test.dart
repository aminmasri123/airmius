import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/screens/learning_course_detail_screen.dart';
import 'package:airmius/screens/learning_screen.dart';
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
  expect(role, anyOf('reviewer', 'participant'));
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
  var signed = await client.login(
    email: 'qa-quality-$role-$suffix@airmius.test',
    password: credentials['password'],
  );
  if (role == 'reviewer') {
    expect(signed['data']['two_factor_required'], true);
    signed = await client.completeTwoFactorChallenge(
      challengeToken: signed['data']['challenge_token'],
      recoveryCode: env['QA_LEARNING_RECOVERY'],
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
  testWidgets('T16-08 T14-04 live course decision and learner handoff', (
    tester,
  ) async {
    final role = Platform.environment['QA_LEARNING_ROLE']!;
    final suffix = Platform.environment['QA_LEARNING_SUFFIX']!;
    final id = int.parse(Platform.environment['QA_BRIDGE_ID']!);
    final client = (await tester.runAsync(() => _signIn(role, suffix)))!;
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    try {
      if (role == 'reviewer') {
        final bridge = await pumpLocalScreen(
          tester,
          client,
          const LearningScreen(),
        );
        await tester.tap(find.byTooltip('Kursqualität prüfen'));
        await bridge.settle(tester);
        await tester.enterText(find.byType(TextField), suffix);
        await tester.testTextInput.receiveAction(TextInputAction.search);
        await bridge.settle(tester);
        expect(
          find.textContaining('Veröffentlichung · Zur Prüfung'),
          findsOneWidget,
        );
        expect(find.textContaining('Überarbeitung nötig'), findsOneWidget);
        await tester.tap(find.text('QA Lernen $suffix'));
        await tester.pumpAndSettle();
        expect(find.text('QA Überarbeitung $suffix'), findsOneWidget);
        final featured = find.byType(SwitchListTile);
        expect(tester.widget<SwitchListTile>(featured).value, true);
        final status = find.byType(DropdownButtonFormField<String>);
        await tester.ensureVisible(status);
        await tester.tap(status);
        await tester.pumpAndSettle();
        await tester.tap(find.text('Freigegeben').last);
        await tester.pumpAndSettle();
        await tester.enterText(
          find.widgetWithText(TextField, 'Prüfnotiz'),
          'QA Freigabe $suffix',
        );
        await tester.ensureVisible(featured);
        await tester.pumpAndSettle();
        await tester.tap(featured);
        await tester.pumpAndSettle();
        await tester.tap(find.text('Speichern'));
        await bridge.settle(tester);
        expect(find.byType(AlertDialog), findsNothing);
        expect(find.textContaining('Freigegeben'), findsOneWidget);
        expect(
          find.textContaining('Veröffentlichung · Zur Prüfung'),
          findsOneWidget,
        );
      } else {
        await tester.runAsync(() async {
          final data = (await client.learningCourse(id))['data'];
          final lessons = data['sections'][0]['lessons'];
          expect(lessons[0]['completed'], true);
          expect(lessons[1]['locked'], true);
          expect(lessons[1]['content'], isNull);
          expect(data['enrollment']['progress_percent'], 50);
          expect(data['course'].containsKey('quality_note'), false);
          final forbidden = throwsA(
            isA<AirmiusApiException>().having(
              (error) => error.statusCode,
              'status',
              403,
            ),
          );
          await expectLater(
            client.completeLearningLesson(id, lessons[1]['id']),
            forbidden,
          );
          await expectLater(
            client.learningQualityCourses(query: suffix),
            forbidden,
          );
        });
        final bridge = await pumpLocalScreen(
          tester,
          client,
          LearningCourseDetailScreen(courseId: id),
        );
        final section = find.text('Mein Trainingsplan');
        await tester.scrollUntilVisible(
          section,
          220,
          scrollable: find.byType(Scrollable).first,
        );
        await tester.pumpAndSettle();
        expect(find.text('Fortschritt · 50%'), findsOneWidget);
        await tester.tap(section);
        await tester.pumpAndSettle();
        final locked = find.widgetWithText(ListTile, 'QA Aufbau');
        await tester.ensureVisible(locked);
        await tester.pumpAndSettle();
        expect(tester.widget<ListTile>(locked).enabled, false);
        expect(find.textContaining('Noch gesperrt'), findsOneWidget);
        expect(find.textContaining('Abgeschlossen'), findsWidgets);
        expect(find.textContaining('Inhalt Aufbau $suffix'), findsNothing);
        await tester.tap(find.text('QA Grundlagen'));
        await bridge.settle(tester);
        expect(find.textContaining('Inhalt Grundlagen $suffix'), findsWidgets);
        expect(find.textContaining('Inhalt Aufbau $suffix'), findsNothing);
      }
      expect(tester.takeException(), isNull);
    } finally {
      await tester.runAsync(client.logout);
    }
  });
}
