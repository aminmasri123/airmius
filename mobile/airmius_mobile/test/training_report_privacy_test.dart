import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/training_plans_logs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Reports implements AirmiusApiTransport {
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: this,
  );
  bool revoked = false;
  final writes = <AirmiusApiRequest>[];

  Future<void> switchUser(int id) async {
    await tokens.write(
      AirmiusSession(
        token: 'local-$id',
        locale: 'de',
        user: AirmiusUser.fromJson({'id': id, 'name': 'Lokales Konto'}),
      ),
    );
    await services.authState.restore();
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final athlete = request.headers['Authorization'] == 'Bearer local-1';
    final allowed =
        athlete ||
        (request.headers['Authorization'] == 'Bearer local-2' && !revoked);
    if (request.method == 'POST') {
      writes.add(request);
      return AirmiusApiResponse(
        statusCode: allowed ? 201 : 403,
        body: allowed ? '{"data":{"id":27}}' : '{"message":"No access"}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 42,
          'user_id': 1,
          'created_by': 1,
          'title': 'Staffel',
          'status': 'completed',
          'can_feedback': allowed,
          'team_id': 4,
          'metrics': {'privacy_scope': 'team'},
          'feedbacks': [
            if (allowed)
              {
                'id': 9,
                'body': 'Vertraulicher Hinweis',
                'author': {'name': 'Trainer'},
              },
            if (allowed && writes.isNotEmpty)
              {
                'id': 10,
                'body': writes.last.body?['body'],
                'author': {'name': 'Sportler'},
              },
          ],
        },
      }),
    );
  }
}

Future<_Reports> _open(WidgetTester tester, int user) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final api = _Reports();
  addTearDown(api.services.authState.dispose);
  await api.switchUser(user);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: const MaterialApp(home: TrainingLogApiDetailScreen(logId: 42)),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return api;
}

Future<void> _write(WidgetTester tester) async {
  final button = find.text('Feedback senden');
  await tester.ensureVisible(button);
  await tester.pumpAndSettle();
  await tester.tap(button);
  await tester.pumpAndSettle();
  await tester.enterText(find.byType(TextField), ' Neue Rückmeldung ');
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('team peer sees a shared report without protected actions', (
    tester,
  ) async {
    await _open(tester, 3);
    expect(find.text('Staffel'), findsOneWidget);
    expect(find.text('Feedback senden'), findsNothing);
    expect(find.text('Vertraulicher Hinweis'), findsNothing);
  });
  for (final user in [1, 2]) {
    testWidgets('player or coach $user sends and reloads the right report', (
      tester,
    ) async {
      final api = await _open(tester, user);
      await _write(tester);
      await tester.tap(find.byType(FilledButton).last);
      await tester.pumpAndSettle();
      expect(api.writes.single.path, '/api/v1/training/logs/42/feedback');
      expect(api.writes.single.body, {'body': 'Neue Rückmeldung'});
      expect(find.text('Neue Rückmeldung'), findsOneWidget);
    });
  }
  testWidgets(
    'lost coach access reloads the open report after a refused reply',
    (tester) async {
      final api = await _open(tester, 2);
      await _write(tester);
      api.revoked = true;
      await tester.tap(find.byType(FilledButton).last);
      await tester.pumpAndSettle();
      expect(api.writes, hasLength(1));
      expect(find.text('Feedback senden'), findsNothing);
      expect(find.text('Vertraulicher Hinweis'), findsNothing);
    },
  );
  testWidgets('a private reply cannot cross an account change', (tester) async {
    final api = await _open(tester, 2);
    await _write(tester);
    await api.switchUser(3);
    await tester.pumpAndSettle();
    expect(find.byType(AlertDialog), findsNothing);
    expect(find.text('Vertraulicher Hinweis'), findsNothing);
    expect(api.writes, isEmpty);
  });
}
