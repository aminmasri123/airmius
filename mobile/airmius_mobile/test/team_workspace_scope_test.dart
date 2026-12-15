import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/teams_center_screen.dart';
import 'package:airmius/screens/team_detail_screen.dart';
import 'package:airmius/core/airmius_api_models.dart';

void main() {
  testWidgets('team profile and roster return to the same scoped list once', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 1800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final transport = _RosterTransport();
    final container = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
    );
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: container,
          child: const MaterialApp(home: TeamsCenterScreen(initialClubId: 7)),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Weitere Teamfunktionen'), findsNothing);
    await tester.tap(find.text('QA Tennis').last);
    await tester.pumpAndSettle();
    expect(find.byType(TeamDetailScreen), findsOneWidget);
    await tester.tap(find.byType(DropdownButtonFormField<String>).first);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Profil').last);
    await tester.pumpAndSettle();
    expect(find.text('Verwaltung'), findsNothing);
    expect(find.text('Einstellungen'), findsNothing);
    expect(find.text('Weitere Teamfunktionen'), findsNothing);
    await tester.tap(find.byIcon(Icons.groups_2_outlined).first);
    await tester.pumpAndSettle();
    expect(find.text('Ada Beispiel'), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.byType(TeamDetailScreen), findsNothing);
    expect(find.text('QA Tennis'), findsOneWidget);
    expect(transport.requests.first.query['club_id'], '7');
    expect(
      transport.requests.where((r) => r.path == '/api/v1/teams'),
      hasLength(1),
    );
    expect(tester.takeException(), isNull);
  });

  testWidgets('team switch drops cached rights and retries the new team', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(320, 640);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final transport = _DeniedTransport();
    final container = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
    );
    Widget detail(int id) => AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: TextScaler.linear(2)),
            child: Directionality(
              textDirection: TextDirection.rtl,
              child: child!,
            ),
          ),
          home: TeamDetailScreen(
            title: 'Team',
            mode: 'Kader',
            teamId: id,
            team: AirmiusTeam.fromJson({'id': 7, 'name': 'Old roster'}),
          ),
        ),
      ),
    );
    await tester.pumpWidget(detail(7));
    await tester.pumpAndSettle();
    expect(find.text('Old roster'), findsNothing);
    await tester.pumpWidget(detail(8));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(FilledButton));
    await tester.pumpAndSettle();
    expect(find.text('Old roster'), findsNothing);
    expect(transport.ids, ['7', '8', '8']);
  });

  testWidgets('team list and reload retain the club scope', (tester) async {
    final transport = _TeamTransport();
    final container = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
    );
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: container,
          child: const MaterialApp(home: TeamsCenterScreen(initialClubId: 7)),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.refresh_outlined).last);
    await tester.pumpAndSettle();
    expect(transport.requests.length, 2);
    for (final request in transport.requests) {
      expect(request.path, '/api/v1/teams');
      expect(request.query['club_id'], '7');
    }
  });
}

class _RosterTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    const team =
        '{"id":12,"club_id":7,"name":"QA Tennis","can_manage":true,"users_count":1,"users":[{"id":44,"name":"Ada Beispiel","team_role":"Player"}]}';
    return AirmiusApiResponse(
      statusCode: 200,
      body: request.path == '/api/v1/teams/12'
          ? '{"data":$team}'
          : '{"data":[$team]}',
    );
  }
}

class _TeamTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    return const AirmiusApiResponse(statusCode: 200, body: '{"data":[]}');
  }
}

class _DeniedTransport implements AirmiusApiTransport {
  final ids = <String>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    ids.add(request.path.split('/').last);
    return const AirmiusApiResponse(statusCode: 403, body: '{}');
  }
}
