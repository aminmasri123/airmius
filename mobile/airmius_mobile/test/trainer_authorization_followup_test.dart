import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/training_plans_logs_screen.dart';
import 'package:airmius/screens/profile_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Trainer implements AirmiusApiTransport {
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: this,
  );
  String result = 'pending';
  bool revoked = false;
  int saves = 0;

  int userId = 0;
  Future<void> signIn(int id) async {
    userId = id;
    await services.authState.signInWithToken(token: 'local-$userId');
    expect(services.authState.user?.id, id);
    expect(services.authState.user?.hasRole('coach'), result != 'rejected');
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'id': userId,
            'name': 'Testperson',
            'role': 'player',
            'roles': ['player', if (result != 'rejected') 'coach'],
          },
        }),
      );
    }
    if (request.path.endsWith('/role-applications')) {
      expect(request.headers['Authorization'], 'Bearer local-$userId');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [
            {
              'type': 'sponsor',
              'status': 'rejected',
              'review_notes': 'Andere Rolle',
            },
            {
              'type': 'trainer',
              'status': result,
              'review_notes': result == 'pending' ? null : 'Prüfhinweis',
            },
          ],
        }),
      );
    }
    if (request.method == 'POST') {
      expect(request.path, '/api/v1/training/plans/7/template');
      saves++;
      return AirmiusApiResponse(
        statusCode: revoked ? 403 : 201,
        body: revoked ? '{"message":"Keine Freigabe"}' : '{"data":{"id":8}}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 7,
          'title': 'Teamplan',
          'team_id': 3,
          'target_type': 'team',
          'can_write': !revoked,
          'status': 'published',
          'cadence': 'weekly',
        },
      }),
    );
  }
}

Future<_Trainer> _open(
  WidgetTester tester,
  Widget screen,
  String result,
) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final api = _Trainer()..result = result;
  addTearDown(api.services.authState.dispose);
  await api.signIn(1);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: MaterialApp(home: Scaffold(body: screen)),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return api;
}

void main() {
  for (final decision in {
    'pending': 'In Prüfung',
    'approved': 'Freigegeben',
    'rejected': 'Abgelehnt',
  }.entries) {
    testWidgets('Trainer decision after login: ${decision.key}', (
      tester,
    ) async {
      final api = await _open(tester, const ProfileScreen(), decision.key);
      await tester.tap(find.byIcon(Icons.more_horiz).first);
      await tester.pumpAndSettle();
      expect(find.textContaining(decision.value), findsOneWidget);
      expect(find.text('Andere Rolle'), findsNothing);
      expect(
        find.text('Prüfhinweis'),
        decision.key == 'pending' ? findsNothing : findsOneWidget,
      );
      expect(
        find.text('Trainerantrag einreichen'),
        decision.key == 'rejected' ? findsOneWidget : findsNothing,
      );
      await api.signIn(2);
      await tester.pumpAndSettle();
      expect(find.text('Prüfhinweis'), findsNothing);
      expect(find.textContaining(decision.value), findsNothing);
    });
  }
  for (final revoked in [true, false]) {
    testWidgets('Saving the open team plan as template, revoked=$revoked', (
      tester,
    ) async {
      final api = await _open(
        tester,
        const TrainingPlanApiDetailScreen(planId: 7),
        'approved',
      );
      await tester.tap(find.text('Aktionen'));
      await tester.pumpAndSettle();
      api.revoked = revoked;
      await tester.tap(find.text('Als Vorlage speichern'));
      await tester.pumpAndSettle();
      expect(api.saves, 1);
      const success = 'Eine unabhängige Vorlage wurde gespeichert.';
      expect(find.text(success), revoked ? findsNothing : findsOneWidget);
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      expect(find.text(success), findsNothing);
      await tester.tap(find.text('Aktionen'));
      await tester.pumpAndSettle();
      expect(
        find.text('Als Vorlage speichern'),
        revoked ? findsNothing : findsOneWidget,
      );
    });
  }
}
