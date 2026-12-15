import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_metadata_subject_screen.dart';
import 'package:airmius/screens/conversations_center_screen.dart';
import 'package:airmius/screens/event_management_screen.dart';
import 'package:airmius/screens/file_manager_screen.dart';
import 'package:airmius/screens/planning_workspace_screen.dart';
import 'package:airmius/screens/team_detail_screen.dart';
import 'package:airmius/screens/teams_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('T36-11 scroll to team 50, open team 51 and switch clubs', (
    tester,
  ) async {
    final transport = _PagedTeams();
    await _mount(
      tester,
      transport,
      const TeamsCenterScreen(initialClubId: 7),
      320,
    );
    expect(find.text('1 / 2'), findsWidgets);
    expect(find.text('Kader 51'), findsNothing);
    await tester.scrollUntilVisible(
      find.text('Kader 50'),
      460,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    final next = find.widgetWithIcon(IconButton, Icons.chevron_right).last;
    await tester.ensureVisible(next);
    await tester.pumpAndSettle();
    await tester.tap(next);
    await tester.pumpAndSettle();
    expect(find.text('Kader 1'), findsNothing);
    expect(find.text('2 / 2'), findsOneWidget);
    await tester.tap(find.text('Kader 51'));
    await tester.pumpAndSettle();
    expect(find.byType(TeamDetailScreen), findsOneWidget);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('2 / 2'), findsOneWidget);
    await tester.tap(find.widgetWithIcon(IconButton, Icons.chevron_left).first);
    await tester.pumpAndSettle();
    expect(find.text('Kader 1'), findsOneWidget);
    await tester.tap(
      find.widgetWithIcon(IconButton, Icons.chevron_right).first,
    );
    await tester.pumpAndSettle();
    transport.lastRemoved = true;
    await tester.tap(find.byIcon(Icons.refresh_outlined).first);
    await tester.pumpAndSettle();
    expect(find.text('Kader 1'), findsOneWidget);
    expect(find.text('Kader 51'), findsNothing);
    expect(transport.pages, ['7:1', '7:2', '7:1', '7:2', '7:2', '7:1']);
    await _mount(
      tester,
      transport,
      const TeamsCenterScreen(initialClubId: 9),
      320,
    );
    expect(transport.pages.last, '9:1');
    expect(find.text('Neuer Verein'), findsOneWidget);
    expect(find.text('Kader 1'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  for (final width in [390, 768, 1440]) {
    testWidgets(
      'team navigation keeps the selected club and returns once at $width',
      (tester) async {
        final transport = _NavigationTransport();
        await _mount(
          tester,
          transport,
          const TeamsCenterScreen(initialClubId: 7),
          width,
        );
        Future<void> tap(Finder finder) async {
          await tester.ensureVisible(finder);
          await tester.pumpAndSettle();
          await tester.tap(finder);
          await tester.pumpAndSettle();
        }

        Finder section(String name) =>
            find.byKey(ValueKey('team-detail-section-$name'));
        Future<void> select(String name) async {
          await tap(find.byType(DropdownButtonFormField<String>).first);
          await tap(find.text(name).last);
          expect(section(name), findsOneWidget);
          expect(find.text('Weitere Teamfunktionen'), findsNothing);
        }

        Future<void> backTo(String name) async {
          await tester.pageBack();
          await tester.pumpAndSettle();
          expect(section(name), findsOneWidget);
        }

        await tap(find.text('Auswahl').last);
        await select('Profil');
        expect(find.text('Beitrittsanfragen erlauben'), findsNothing);
        expect(find.text('Teamchat aktiv'), findsNothing);
        expect(
          find.text('Minderjährige brauchen passende Freigaben.'),
          findsOneWidget,
        );
        expect(
          find.widgetWithText(SwitchListTile, 'Jugendschutz prüfen'),
          findsNothing,
        );
        await tap(find.byType(ClubMetadataSubjectButton));
        expect(find.byType(ClubMetadataSubjectScreen), findsOneWidget);
        expect(
          transport.requests.last.path,
          '/api/v1/clubs/7/metadata/subjects/team/12',
        );
        await backTo('Profil');
        for (final (icon, destination) in [
          (Icons.mail_outline, 'Einladen'),
          (Icons.gavel_outlined, 'Strafen'),
          (Icons.chat_outlined, 'Chat'),
        ]) {
          await tap(find.byIcon(icon).last);
          expect(section(destination), findsOneWidget);
          await select('Profil');
        }
        expect(find.text('Einladen (1)'), findsOneWidget);
        await tap(find.byIcon(Icons.groups_2_outlined).first);
        expect(section('Kader'), findsOneWidget);
        expect(find.text('Ada Beispiel'), findsOneWidget);
        await tap(find.text('Einladen (1)'));
        expect(section('Einladen'), findsOneWidget);
        expect(find.text('Anfrage Anna'), findsOneWidget);
        await select('Rollen');
        await select('Kader');
        await select('Einladen');
        await tap(find.byIcon(Icons.event_outlined).first);
        expect(section('Kalender'), findsOneWidget);
        await tap(find.text('Kalender öffnen'));
        expect(
          tester
              .widget<EventManagementScreen>(find.byType(EventManagementScreen))
              .initialTeamId,
          12,
        );
        final events = transport.requests.where(
          (r) => r.path == '/api/v1/events',
        );
        expect(events.length, greaterThanOrEqualTo(2));
        expect(
          events.every(
            (r) => r.query['team_id'] == '12' && r.query['club_id'] == null,
          ),
          isTrue,
        );
        await backTo('Kalender');
        await select('Dateien');
        await tap(find.text('Dateien öffnen'));
        final files = tester.widget<FileManagerScreen>(
          find.byType(FileManagerScreen),
        );
        expect(files.initialScope, 'team');
        expect(files.initialTeamId, 12);
        await backTo('Dateien');
        await select('Chat');
        expect(
          transport.requests.any(
            (r) =>
                r.path == '/api/v1/chat/conversations' &&
                r.query['team_id'] == '12',
          ),
          isTrue,
        );
        expect(find.text('Nachrichten A'), findsOneWidget);
        expect(find.text('Nachrichten B'), findsNothing);
        await tap(find.text('Nachrichten öffnen'));
        expect(find.byType(ConversationsCenterScreen), findsOneWidget);
        await tap(find.byIcon(Icons.arrow_back));
        expect(section('Chat'), findsOneWidget);
        await select('Strafen');
        await select('Wettbewerb');
        for (final choice in ['season', 'competition']) {
          await tap(find.byIcon(Icons.event_note_outlined));
          await tap(
            find.byWidgetPredicate(
              (w) => w is PopupMenuItem<String> && w.value == choice,
            ),
          );
          expect(find.byKey(const ValueKey('club:7')), findsOneWidget);
          expect(find.byKey(const ValueKey('team:7:12')), findsOneWidget);
          await backTo('Wettbewerb');
        }
        await tap(find.byType(PopupMenuButton<String>).last);
        await tap(find.text('Team löschen'));
        await tap(find.text('Abbrechen'));
        expect(section('Wettbewerb'), findsOneWidget);
        await tester.pageBack();
        await tester.pumpAndSettle();
        expect(find.byType(TeamDetailScreen), findsNothing);
        expect(find.byType(TeamsCenterScreen), findsOneWidget);
        expect(
          transport.requests
              .where((r) => r.path == '/api/v1/teams')
              .single
              .query['club_id'],
          '7',
        );
        expect(transport.requests.every((r) => r.method != 'DELETE'), isTrue);
        expect(
          transport.requests.map((r) => r.path),
          containsAll([
            '/api/v1/teams/12/penalties',
            '/api/v1/teams/12/competitiveness/insights',
            '/api/v1/teams/12/season-plans',
            '/api/v1/clubs/7/competitions',
          ]),
        );
        expect(tester.takeException(), isNull);
      },
    );
  }

  for (final seasons in [true, false]) {
    testWidgets(
      'a mismatched club and team require explicit selection (seasons $seasons)',
      (tester) async {
        final transport = _NavigationTransport();
        await _mount(
          tester,
          transport,
          PlanningWorkspaceScreen(
            seasons: seasons,
            initialClubId: 7,
            initialTeamId: 78,
          ),
          390,
        );
        expect(
          find.text('Keine Berechtigung für diese Aktion.'),
          findsOneWidget,
        );
        expect(
          transport.requests.map((r) => r.path),
          everyElement('/api/v1/planning/workspace'),
        );
        await tester.tap(find.byKey(const ValueKey('team:7:null')));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Auswahl').last);
        await tester.pumpAndSettle();
        expect(find.byKey(const ValueKey('team:7:12')), findsOneWidget);
        expect(
          transport.requests.last.path,
          seasons
              ? '/api/v1/teams/12/season-plans'
              : '/api/v1/clubs/7/competitions',
        );
      },
    );

    testWidgets(
      'unavailable planning scope never opens another club (seasons $seasons)',
      (tester) async {
        final transport = _NavigationTransport()..missing = true;
        await _mount(
          tester,
          transport,
          PlanningWorkspaceScreen(
            seasons: seasons,
            initialClubId: 7,
            initialTeamId: 12,
          ),
          390,
        );
        expect(
          find.text('Keine Berechtigung für diese Aktion.'),
          findsOneWidget,
        );
        await tester.tap(find.byIcon(Icons.refresh));
        await tester.pumpAndSettle();
        expect(
          transport.requests.map((r) => r.path),
          everyElement('/api/v1/planning/workspace'),
        );
        transport.missing = false;
        await tester.tap(find.byIcon(Icons.refresh));
        await tester.pumpAndSettle();
        expect(find.byKey(const ValueKey('club:7')), findsOneWidget);
        expect(find.byKey(const ValueKey('team:7:12')), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }

  for (final missing in [true, false]) {
    testWidgets(
      'team calendar starts a private event or declines a stale destination (missing $missing)',
      (tester) async {
        final transport = _NavigationTransport()..missing = missing;
        await _mount(
          tester,
          transport,
          const EventManagementScreen(
            initialTeamId: 12,
            openCreateOnStart: true,
          ),
          390,
        );
        if (missing) {
          expect(
            find.text('Teamdetails konnten nicht geladen werden'),
            findsOneWidget,
          );
          expect(find.byType(AlertDialog), findsNothing);
        } else {
          expect(find.text('Nur Team'), findsWidgets);
          expect(find.text('Auswahl'), findsWidgets);
          expect(
            tester
                .widgetList<DropdownButtonFormField<int>>(
                  find.byType(DropdownButtonFormField<int>),
                )
                .any((field) => field.initialValue == 12),
            isTrue,
          );
        }
        expect(tester.takeException(), isNull);
      },
    );
  }
}

Future<void> _mount(
  WidgetTester tester,
  _NavigationTransport transport,
  Widget home,
  int width,
) async {
  tester.view.physicalSize = Size(width.toDouble(), width == 390 ? 844 : 1024);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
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
        child: MaterialApp(home: home),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

class _PagedTeams extends _NavigationTransport {
  final pages = <String>[];
  bool lastRemoved = false;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final page = int.tryParse(request.query['page'] ?? '') ?? 1;
    final club = int.tryParse(request.query['club_id'] ?? '') ?? 7;
    Map<String, Object> row(int i) => {
      'id': i,
      'club_id': club,
      'name': club == 9 ? 'Neuer Verein' : 'Kader $i',
      'users_count': 6,
      'users': [
        for (int j = 1; j <= 6; j++)
          {'id': i * 10 + j, 'name': 'Sportler $i-$j'},
      ],
    };
    if (request.path == '/api/v1/teams') {
      pages.add('$club:$page');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': club == 9
              ? [row(80)]
              : page == 1
              ? List.generate(50, (i) => row(i + 1))
              : [if (!lastRemoved) row(51)],
          'meta': {
            'current_page': page,
            'last_page': club == 9 || lastRemoved ? 1 : 2,
          },
        }),
      );
    }
    if (request.path == '/api/v1/teams/51') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({'data': row(51)}),
      );
    }
    return super.send(request);
  }
}

class _NavigationTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  bool missing = false;
  static const team = {
    'id': 12,
    'club_id': 7,
    'name': 'Auswahl',
    'can_manage': true,
    'can_manage_metadata': true,
    'can_delete': true,
    'users_count': 1,
    'users': [
      {'id': 44, 'name': 'Ada Beispiel', 'team_role': 'Player'},
    ],
    'pending_join_requests': [
      {
        'id': 56,
        'user': {'id': 59, 'name': 'Anfrage Anna'},
      },
    ],
  };
  static const other = {'id': 78, 'club_id': 9, 'name': 'Auswahl'};

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final result = switch (request.path) {
      '/api/v1/teams' => {
        'data': [team],
      },
      '/api/v1/teams/12' => {'data': team},
      '/api/v1/events' => {
        'data': [],
        'teams': [other, if (!missing) team],
        'event_types': ['training', 'public'],
        'visibilities': ['public', 'private'],
      },
      '/api/v1/chat/conversations' => {
        'data': [
          {'id': 101, 'team_id': 78, 'type': 'team', 'title': 'Nachrichten B'},
          {'id': 100, 'team_id': 12, 'type': 'team', 'title': 'Nachrichten A'},
        ],
      },
      '/api/v1/planning/workspace' => {
        'data': {
          'clubs': [
            {
              'id': 9,
              'name': 'Verein B',
              'teams': [other],
            },
            if (!missing)
              {
                'id': 7,
                'name': 'Verein A',
                'teams': [team],
              },
          ],
        },
      },
      '/api/v1/teams/12/season-plans' ||
      '/api/v1/teams/12/competitiveness/insights' => {'data': {}},
      '/api/v1/clubs/7/metadata/subjects/team/12' => {
        'data': {'can_edit': false},
      },
      _ => {'data': []},
    };
    return AirmiusApiResponse(statusCode: 200, body: jsonEncode(result));
  }
}
