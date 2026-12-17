import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/trainer_cockpit_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  final queries = <Map<String, String>>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    queries.add(request.query);
    if (request.query.containsKey('team_id')) {
      return const AirmiusApiResponse(
        statusCode: 403,
        body: '{"message":"Access lost"}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'teams': [],
          'filterTeams': queries.length == 1
              ? [
                  {'id': 8, 'name': 'Team Eight', 'athletes': []},
                ]
              : [],
        },
      }),
    );
  }
}

class _DateTransport extends AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async =>
      AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'teams': [
              {
                'id': 8,
                'name': 'Team Eight',
                'sport_type': 'running',
                'club': {'name': 'Club Eight'},
                'athletes': [],
                'stats': {'athletes': 0, 'events': 0, 'plans': 0},
              },
            ],
            'filterTeams': [
              {
                'id': 8,
                'name': 'Team Eight',
                'sport': 'running',
                'athletes': [],
              },
            ],
            'summary': {},
            'upcomingEvents': [
              {
                'id': 2,
                'title': 'Upcoming event',
                'start_time': '2026-02-05T14:30:00',
                'team': {'name': 'Team Eight'},
              },
            ],
            'plannedItems': [
              {
                'id': 2,
                'title': 'Planned session',
                'scheduled_at': '2026-02-05T14:30:00',
                'plan': {
                  'title': 'Plan',
                  'team': {'name': 'Team Eight'},
                },
              },
            ],
            'feedbackOpen': [],
            'overdueItems': [],
            'recentLogs': [],
            'plans': [],
            'coachPeriod': {
              'from': '2026-02-01',
              'to': '2026-02-07',
              'previous_from': '2026-01-25',
              'previous_to': '2026-01-31',
              'period': 'week',
              'current': {'session_count': 1, 'duration_minutes': 35},
              'previous': {'session_count': 0, 'duration_minutes': 0},
              'sessions': [
                {
                  'id': 1,
                  'title': 'Recent session',
                  'date': '2026-02-03',
                  'minutes': 35,
                },
              ],
              'history': [
                {'date': '2026-02-02', 'minutes': 35},
              ],
            },
            'coachWeekly': {
              'risk_level': 'empty',
              'risk_athletes': [],
              'actions': [],
              'current_week': {'session_count': 0},
              'team_cards': [],
            },
          },
        }),
      );
}

void main() {
  testWidgets(
    'Trainer cockpit dates use dd.MM.yyyy in all visible date summaries',
    (tester) async {
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: _DateTransport(),
        tokenStore: AirmiusMemoryTokenStore(),
      );
      addTearDown(services.authState.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.en,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: const MaterialApp(home: TrainerCockpitScreen()),
          ),
        ),
      );
      await tester.pumpAndSettle();

      expect(find.text('01.02.2026 – 07.02.2026'), findsOneWidget);
      await tester.tap(find.text('All athletes · 1'));
      await tester.pumpAndSettle();
      expect(find.text('03.02.2026 · 35 min'), findsOneWidget);
      expect(find.textContaining('02.02.2026'), findsOneWidget);

      await tester.drag(
        find.byType(CustomScrollView).first,
        const Offset(0, -600),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('Planning').first);
      await tester.pumpAndSettle();
      expect(find.text('05.02.2026 14:30'), findsOneWidget);
    },
  );

  testWidgets('Lost team access allows an unfiltered reload', (tester) async {
    final transport = _Transport();
    final services = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
      tokenStore: AirmiusMemoryTokenStore(),
    );
    addTearDown(services.authState.dispose);
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.en,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: services,
          child: const MaterialApp(
            home: Directionality(
              textDirection: TextDirection.rtl,
              child: TrainerCockpitScreen(),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('All teams'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Team Eight').last);
    await tester.pumpAndSettle();
    expect(transport.queries.last['team_id'], '8');
    await tester.binding.setSurfaceSize(const Size(320, 420));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    tester.platformDispatcher.textScaleFactorTestValue = 1.6;
    addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Reset filters'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Reset filters'));
    tester.platformDispatcher.clearTextScaleFactorTestValue();
    await tester.binding.setSurfaceSize(null);
    await tester.pumpAndSettle();
    expect(transport.queries.last, {'period': 'week'});
    expect(find.text('All teams'), findsOneWidget);
    expect(find.text('Team Eight'), findsNothing);
  });
}
