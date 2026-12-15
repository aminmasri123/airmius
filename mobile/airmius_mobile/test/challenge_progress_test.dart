import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/challenges_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport implements AirmiusApiTransport {
  int reads = 0;
  int writes = 0;
  int badges = 0;
  int cancellations = 0;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    const failure = AirmiusApiResponse(statusCode: 503, body: '{}');
    if (request.path == '/api/v1/challenges/7/cancel') {
      expect(request.method, 'POST');
      cancellations++;
      return const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"status":"cancelled"}}',
      );
    }
    if (request.path == '/api/v1/badges') {
      badges++;
      if (badges > 1) {
        expect(request.query['page'], '2');
        if (badges == 2) return failure;
        return const AirmiusApiResponse(
          statusCode: 200,
          body:
              '{"data":[{"id":7},{"id":8,"reason_label":"Training abgeschlossen","meta":{"xp":40},"badge":{"name":"Laufserie"}}],"meta":{"last_page":2,"total":2}}',
        );
      }
      return const AirmiusApiResponse(
        statusCode: 200,
        body:
            '{"data":[{"id":7,"reason":"Erstes Training",'
            '"meta":{"xp":25,"level":2},"awarded_at":"2026-12-01T10:00:00Z",'
            '"badge":{"id":3,"name":"Trainingsstart","actor_type":"sportler"}}],"meta":{"last_page":2,"total":2}}',
      );
    }
    if (request.method == 'PUT') {
      expect(request.path, '/api/v1/challenges/7/check-ins/2026-12-14');
      expect(request.body?['value'], 10);
      writes++;
      if (writes == 1) return failure;
      return const AirmiusApiResponse(statusCode: 200, body: '{"data":{}}');
    }
    expect(request.path, '/api/v1/challenges/7');
    reads++;
    if (reads == 2) return failure;
    final done = reads == 3;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 7,
          'title': 'Lauf',
          'state': cancellations == 0 ? 'active' : 'cancelled',
          'status': cancellations == 0 ? 'published' : 'cancelled',
          'can_cancel': cancellations == 0 && reads >= 4,
          'starts_on': '2026-12-14',
          'ends_on': '2026-12-14',
          'checkin_today': '2026-12-14',
          'frequency': 'daily',
          'target_value': 10,
          'unit': 'km',
          'can_checkin': cancellations == 0,
          'my_participation': {'status': 'accepted'},
          'progress': {
            'completed': done ? 1 : 0,
            'total': 1,
            'percentage': done ? 100 : 0,
          },
          'my_checkins': [
            if (reads >= 3)
              {
                'date': '2026-12-14',
                'slot': 'anytime',
                'value': done ? 10 : 8,
                'completed': done,
              },
          ],
        },
      }),
    );
  }
}

void main() {
  testWidgets('Check-in retries only failed step and refreshes after badges', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final transport = _Transport();
    await tester.pumpWidget(
      AirmiusServicesScope(
        container: AirmiusServiceContainer(
          environment: const AirmiusAppEnvironment(
            apiBaseUrl: 'https://test.invalid',
            enableOfflineQueue: false,
          ),
          transport: transport,
        ),
        child: AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: MaterialApp(
            builder: (context, child) => MediaQuery(
              data: MediaQuery.of(
                context,
              ).copyWith(textScaler: const TextScaler.linear(1.3)),
              child: child!,
            ),
            home: const ChallengeDetailScreen(challengeId: 7),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    final save = find.text('Speichern');
    final field = find.byType(TextField);
    await Scrollable.ensureVisible(tester.element(save), alignment: 0.6);
    await tester.pumpAndSettle();
    await tester.tap(save);
    await tester.pumpAndSettle();
    expect(transport.reads, 1);
    expect(transport.writes, 0);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.enterText(field, '10');
    await Scrollable.ensureVisible(tester.element(save), alignment: 0.6);
    await tester.pumpAndSettle();
    await tester.tap(save);
    await tester.pumpAndSettle();
    expect(transport.writes, 1);
    expect(find.text('10'), findsOneWidget);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await Scrollable.ensureVisible(tester.element(save), alignment: 0.6);
    await tester.pumpAndSettle();
    await tester.tap(save);
    await tester.tap(save);
    await tester.pumpAndSettle();
    expect(transport.writes, 2);
    await tester.tap(find.text('Erneut versuchen'));
    await tester.pumpAndSettle();
    expect(transport.reads, 3);
    expect(find.text('1/1 · 100%'), findsOneWidget);
    await tester.tap(find.text('Meine Badges'));
    await tester.pumpAndSettle();
    expect(transport.badges, 1);
    expect(find.text('Trainingsstart'), findsOneWidget);
    expect(find.text('XP bei Vergabe · 25'), findsOneWidget);
    expect(find.text('+25 XP'), findsNothing);
    Future<void> tapVisible(Finder target) async {
      await Scrollable.ensureVisible(tester.element(target), alignment: 0.5);
      await tester.pumpAndSettle();
      await tester.tap(target);
      await tester.pumpAndSettle();
    }

    await tapVisible(find.text('Weitere Badges laden'));
    expect(find.text('Trainingsstart'), findsOneWidget);
    await tapVisible(find.text('Erneut versuchen'));
    expect(find.text('Laufserie'), findsOneWidget);
    expect(find.text('Trainingsstart'), findsOneWidget);
    expect(find.text('XP bei Vergabe · 40'), findsOneWidget);
    expect(find.text('65'), findsNothing);
    expect(find.text('Weitere Badges laden'), findsNothing);
    await tester.ensureVisible(find.text('Trainingsstart'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Trainingsstart'));
    await tester.pumpAndSettle();
    expect(find.text('Erstes Training'), findsOneWidget);
    Navigator.of(tester.element(find.text('Erstes Training'))).pop();
    await tester.pumpAndSettle();
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('0/1 · 0%'), findsOneWidget);
    expect(tester.widget<TextField>(field).controller!.text, '8');
    expect(transport.writes, 2);
    expect(transport.reads, 4);
    final stop = find.text('Challenge abbrechen');
    await tapVisible(stop);
    await tapVisible(find.text('Zurück'));
    expect(transport.cancellations, 0);
    await tapVisible(stop);
    await tapVisible(find.widgetWithText(FilledButton, 'Challenge abbrechen'));
    expect(transport.cancellations, 1);
    expect(stop, findsNothing);
    expect(find.text('Abgebrochen'), findsOneWidget);
    expect(save, findsNothing);
    expect(find.text('0/1 · 0%'), findsOneWidget);
  });
}
