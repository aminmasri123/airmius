import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/teams_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

final clubName = 'MünchenÉ${'Verein' * 13}Süd🏅';
final teamName = 'ÖquipeÉ${'Kader' * 15}Nord🏆';

class _Teams extends AirmiusApiTransport {
  final created = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final creating =
        request.method == 'POST' && request.path == '/api/v1/teams';
    if (creating) created.add(request);
    final data = switch (request.path) {
      '/api/v1/teams' when !creating => [],
      '/api/v1/teams' || '/api/v1/teams/15' => {
        'name': created.single.body?['name'],
        'id': 15,
        'club_id': 4,
        'club_name': clubName,
        'sport_type': created.single.body?['sport_type'],
        'can_manage': true,
        'users_count': 1,
      },
      '/api/v1/clubs' => [
        {
          'id': 4,
          'name': clubName,
          'can_manage': true,
          'is_member': true,
          'sport_type': 'running',
        },
        {
          'id': 5,
          'name': 'Nur Mitglied',
          'can_manage': false,
          'is_member': true,
        },
      ],
      '/api/v1/sports' => [
        {'id': 1, 'name': 'Laufen', 'slug': 'running', 'is_active': true},
        {'id': 2, 'name': 'Tennis', 'slug': 'tennis', 'is_active': true},
      ],
      _ => throw StateError(request.path),
    };
    return AirmiusApiResponse(
      statusCode: creating ? 201 : 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  for (final (size, inset) in [
    (const Size(320, 640), 240.0),
    (const Size(640, 320), 130.0),
  ]) {
    testWidgets('team dialog and keyboard at $size with long Unicode names', (
      tester,
    ) async {
      tester.view.devicePixelRatio = 1;
      tester.view.physicalSize = size;
      addTearDown(tester.view.reset);
      final transport = _Teams();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: transport,
      );
      addTearDown(services.authState.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: MaterialApp(
              builder: (context, child) => MediaQuery(
                data: MediaQuery.of(
                  context,
                ).copyWith(textScaler: TextScaler.linear(1.6)),
                child: child!,
              ),
              home: const TeamsCenterScreen(initialClubId: 4),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item.hitTestable());
        await tester.pumpAndSettle();
      }

      Finder key(String value) => find.byKey(ValueKey(value));
      await tap(key('teams-center-create'));
      await tap(find.text('Abbrechen'));
      expect(transport.created, isEmpty);
      await tap(key('teams-center-create'));
      expect(tester.takeException(), isNull);
      expect(find.text(clubName), findsOneWidget);
      expect(tester.getSize(find.text(clubName)).height, greaterThan(48));
      expect(find.text('Nur Mitglied'), findsNothing);
      final name = key('team-create-name');
      await tap(name);
      tester.view.viewInsets = FakeViewPadding(bottom: inset);
      await tester.enterText(name, teamName);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await tap(key('team-create-sport'));
      await tap(find.text('Tennis').last);
      final submit = key('team-create-submit');
      await tester.ensureVisible(submit);
      await tester.pumpAndSettle();
      expect(
        tester.getBottomLeft(submit).dy,
        lessThanOrEqualTo(size.height - inset + 1),
      );
      await tester.tap(submit.hitTestable());
      tester.view.resetViewInsets();
      await tester.pumpAndSettle();
      expect(transport.created.single.body, containsPair('name', teamName));
      expect(transport.created.single.body, containsPair('club_id', 4));
      expect(
        transport.created.single.body,
        containsPair('sport_type', 'tennis'),
      );
      expect(find.text(teamName), findsOneWidget);
      await tester.tap(find.text('Team öffnen').hitTestable());
      await tester.pumpAndSettle();
      expect(key('team-detail-section-Kader'), findsOneWidget);
      expect(find.text(teamName), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }
}
