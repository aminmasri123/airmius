import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_request_inbox_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ExitTransport implements AirmiusApiTransport {
  final paths = <String>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    final data = request.path == '/api/v1/clubs'
        ? [
            {'id': 4, 'owner_id': 1, 'name': 'Nord', 'can_manage': true},
          ]
        : [
            {
              'id': 5,
              'club_id': 4,
              'user_id': 7,
              'type': 'termination',
              'status': 'pending',
              'user': {'name': 'Sven Test'},
              'requested_termination_on': '2027-01-21',
              'termination_reason': 'Umzug im Januar',
              'created_at': '2026-09-10T12:00:00Z',
            },
          ];
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  testWidgets(
    'exit inbox shows effective date before deciding and excludes application-only actions',
    (tester) async {
      tester.view.physicalSize = const Size(390, 1040);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final transport = _ExitTransport();
      final services = AirmiusServiceContainer(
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
            container: services,
            child: const MaterialApp(
              home: ClubRequestInboxScreen(initialClubId: 4),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('Mitgliedschaft beenden'), findsOneWidget);
      final date = MaterialLocalizations.of(
        tester.element(find.byType(ClubRequestInboxScreen)),
      ).formatMediumDate(DateTime(2027, 1, 21));
      expect(find.text('Austrittsdatum · $date'), findsOneWidget);
      expect(find.text('Angaben nachfordern'), findsNothing);
      expect(find.text('Warteliste'), findsNothing);
      expect(find.text('Annehmen'), findsOneWidget);
      final review = find.text('Prüfen').last;
      await tester.ensureVisible(review);
      await tester.pumpAndSettle();
      await tester.tap(review);
      await tester.pumpAndSettle();
      expect(find.text('Umzug im Januar'), findsOneWidget);
      expect(find.text('Austrittsdatum'), findsOneWidget);
      expect(transport.paths, [
        '/api/v1/clubs',
        '/api/v1/clubs/4/membership-requests',
      ]);
      expect(tester.takeException(), isNull);
    },
  );
}
