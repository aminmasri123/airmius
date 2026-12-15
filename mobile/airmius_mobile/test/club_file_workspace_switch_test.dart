import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/file_manager_screen.dart';
import 'package:airmius/screens/teams_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('a late file search cannot replace newer results', (
    tester,
  ) async {
    final transport = _IsolationTransport();
    await showScreen(
      tester,
      container(transport),
      const FileManagerScreen(initialScope: 'team', initialTeamId: 7),
    );
    await tester.tap(find.byIcon(Icons.tune_outlined));
    await tester.pumpAndSettle();
    final search = find.byType(TextField).first;
    await tester.enterText(search, 'Alt');
    await tester.pump();
    await tester.enterText(search, 'Neu');
    await tester.pumpAndSettle();
    expect(find.text('Intern 77.txt'), findsOneWidget);
    transport.late.complete(transport.files('88'));
    await tester.pumpAndSettle();
    expect(find.text('Intern 88.txt'), findsNothing);
    expect(find.text('Intern 77.txt'), findsOneWidget);
  });

  testWidgets(
    'team list requests the new club when the same page changes scope',
    (tester) async {
      final transport = _IsolationTransport();
      final services = container(transport);
      await showScreen(
        tester,
        services,
        const TeamsCenterScreen(initialClubId: 7),
      );
      expect(find.text('Auswahl 7'), findsOneWidget);
      await showScreen(
        tester,
        services,
        const TeamsCenterScreen(initialClubId: 8),
      );
      expect(find.text('Auswahl 7'), findsNothing);
      expect(find.text('Auswahl 8'), findsOneWidget);
      expect(transport.teamFilters, ['7', '8']);
    },
  );

  testWidgets(
    'a late club response cannot repopulate files after a denied switch',
    (tester) async {
      final transport = _IsolationTransport();
      final services = container(transport);
      Widget files(int id) =>
          FileManagerScreen(initialScope: 'club', initialClubId: id);
      await showScreen(tester, services, files(7));
      expect(find.text('Intern 7.txt'), findsOneWidget);
      await tester.pumpWidget(view(services, files(8)));
      await tester.pump();
      expect(find.text('Intern 7.txt'), findsNothing);
      await showScreen(tester, services, files(9));
      transport.late.complete(transport.files('8'));
      await tester.pumpAndSettle();
      expect(find.text('Intern 8.txt'), findsNothing);
      expect(find.text('Intern 7.txt'), findsNothing);
      expect(transport.fileFilters, ['7', '8', '9']);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'duplicate team names are distinguished and switching ignores an old load',
    (tester) async {
      final transport = _IsolationTransport();
      final services = container(transport);
      await showScreen(
        tester,
        services,
        const FileManagerScreen(initialScope: 'team', initialTeamId: 7),
      );
      expect(find.text('Intern 7.txt'), findsOneWidget);
      await tester.tap(find.byType(DropdownButtonFormField<int>));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Auswahl · Süd').last);
      await tester.pumpAndSettle();
      expect(find.text('Intern 7.txt'), findsNothing);
      expect(find.text('Intern 10.txt'), findsOneWidget);
      expect(transport.fileFilters, ['7', '10']);
    },
  );
}

AirmiusServiceContainer container(AirmiusApiTransport transport) =>
    AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
    );

Widget view(AirmiusServiceContainer services, Widget screen) => AirmiusScope(
  language: AirmiusLanguage.de,
  setLanguage: (_) {},
  child: AirmiusServicesScope(
    container: services,
    child: MaterialApp(home: screen),
  ),
);

Future<void> showScreen(
  WidgetTester tester,
  AirmiusServiceContainer services,
  Widget screen,
) async {
  tester.view.physicalSize = const Size(390, 1600);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  await tester.pumpWidget(view(services, screen));
  await tester.pumpAndSettle();
}

class _IsolationTransport implements AirmiusApiTransport {
  final fileFilters = <String>[];
  final teamFilters = <String>[];
  final late = Completer<AirmiusApiResponse>();

  AirmiusApiResponse files(String id) => AirmiusApiResponse(
    statusCode: 200,
    body: jsonEncode({
      'data': {
        'scope': {'type': 'team'},
        'available_teams': [
          {'id': 7, 'name': 'Auswahl', 'description': 'Nord'},
          {'id': 10, 'name': 'Auswahl', 'description': 'Süd'},
        ],
        'files': [
          {
            'id': int.parse(id),
            'display_name': 'Intern $id.txt',
            'size': 128,
            'type': 'text/plain',
          },
        ],
      },
    }),
  );

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/files') {
      final id = request.query['club_id'] ?? request.query['team_id'] ?? '0';
      fileFilters.add(id);
      if (id == '8') return late.future;
      if (id == '9') {
        return const AirmiusApiResponse(statusCode: 403, body: '{}');
      }
      if (request.query['search'] == 'Alt') return late.future;
      if (request.query['search'] == 'Neu') return files('77');
      return files(id);
    }
    if (request.path == '/api/v1/teams') {
      final id = request.query['club_id']!;
      teamFilters.add(id);
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [
            {
              'id': int.parse(id),
              'name': 'Auswahl $id',
              'club_id': int.parse(id),
              'users_count': 1,
            },
          ],
        }),
      );
    }
    return const AirmiusApiResponse(statusCode: 200, body: '{"data":[]}');
  }
}
