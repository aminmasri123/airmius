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

void main() {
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
