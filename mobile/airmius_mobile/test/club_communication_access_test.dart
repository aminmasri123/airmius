import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/models/club_summary.dart';
import 'package:airmius/screens/club_announcement_screen.dart';
import 'package:airmius/screens/club_survey_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  final club = ClubSummary.fromAirmiusClub(
    AirmiusClub.fromJson(const {
      'id': 7,
      'name': 'Teamtest',
      'can_manage': true,
    }),
  );
  testWidgets(
    'T26-08 AI draft is optional, editable and does not send anything',
    (tester) async {
      final transport = _ClubTransport();
      await _mount(
        tester,
        transport,
        ClubAnnouncementScreen(club: club, openCreateOnStart: true),
      );
      Future<void> tapLabel(String label) async {
        final item = find.text(label).last;
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await tester.pumpAndSettle();
      }

      final fields = find.byType(TextFormField);
      await tester.enterText(fields.at(0), 'Original');
      await tester.enterText(fields.at(1), 'Privater Text');
      await tapLabel('Mit KI formulieren');
      final brief = find.descendant(
        of: find.byType(AlertDialog).last,
        matching: find.byType(TextFormField),
      );
      expect(tester.widget<TextFormField>(brief).initialValue, isEmpty);
      await tester.enterText(brief, 'Treffen am Stadion');
      await tapLabel('Entwurf erstellen');
      expect(find.text('Treffen um 18 Uhr. Teamtest'), findsOneWidget);
      expect(find.text('Termin prüfen.'), findsOneWidget);
      await tapLabel('Verwerfen');
      expect(find.text('Original'), findsOneWidget);
      expect(find.text('Privater Text'), findsOneWidget);
      await tapLabel('Mit KI formulieren');
      await tapLabel('Entwurf erstellen');
      await tapLabel('Vorschlag übernehmen');
      expect(find.text('Laufgruppe'), findsOneWidget);
      expect(find.text('Treffen um 18 Uhr. Teamtest'), findsOneWidget);
      await tester.enterText(fields.at(1), 'Geändert');
      final writes = transport.requests
          .where((r) => r.method == 'POST')
          .toList();
      expect(writes, hasLength(2));
      for (final request in writes) {
        expect(request.path, '/api/v1/ai/communication-drafts');
        expect(request.body?['club_id'], 7);
        expect(request.body?['purpose'], 'Treffen am Stadion');
        expect(jsonEncode(request.body), isNot(contains('Privater Text')));
      }
      await tapLabel('Als Entwurf speichern');
      final write = transport.requests.singleWhere(
        (r) => r.method == 'POST' && r.path.endsWith('/announcements'),
      );
      expect(write.body?['title'], 'Laufgruppe');
      expect(write.body?['body'], 'Geändert');
      expect(write.body?['publication_mode'], 'draft');
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('management alone cannot vote for another team', (tester) async {
    final transport = _ClubTransport();
    await _mount(tester, transport, ClubSurveyScreen(club: club));
    expect(find.text('Wann?'), findsOneWidget);
    final answer = find.text('Samstag');
    await tester.ensureVisible(answer);
    await tester.tap(answer);
    await tester.pumpAndSettle();
    expect(transport.requests.where((r) => r.method != 'GET'), isEmpty);
    expect(find.byIcon(Icons.lock_outline), findsOneWidget);
  });

  testWidgets(
    'withdrawn notices stay withdrawn without read or publish action',
    (tester) async {
      final transport = _ClubTransport();
      await _mount(tester, transport, ClubAnnouncementScreen(club: club));
      expect(find.text('Zurückgezogen'), findsOneWidget);
      expect(find.text('Geplant'), findsNothing);
      expect(find.text('Veröffentlichen'), findsNothing);
      expect(transport.requests.where((r) => r.method != 'GET'), isEmpty);
    },
  );

  test('read receipts respect recipient membership and publication', () {
    for (final status in ['draft', 'withdrawn', 'scheduled', 'published']) {
      final item = AirmiusClubAnnouncement.fromJson({
        'publication_status': status,
        'can_acknowledge': false,
      });
      expect(item.canRead, isFalse);
      expect(item.canRevise, ['draft', 'scheduled'].contains(status));
    }
    expect(
      AirmiusClubAnnouncement.fromJson(const {
        'publication_status': 'published',
      }).canRead,
      isTrue,
    );
    expect(
      AirmiusClubSurvey.fromJson(const {'status': 'open'}).canVote,
      isTrue,
    );
  });
}

Future<void> _mount(
  WidgetTester tester,
  _ClubTransport transport,
  Widget screen,
) async {
  tester.view.physicalSize = const Size(390, 1000);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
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
        child: MaterialApp(home: Scaffold(body: screen)),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

class _ClubTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path.endsWith('/ai/communication-drafts')) {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'subject': 'Laufgruppe',
            'body': 'Treffen um 18 Uhr. [Vereinsname]',
            'warnings': ['Termin prüfen.'],
            'draft_only': true,
            'auto_execute': false,
          },
        }),
      );
    }
    if (request.method == 'POST' && request.path.endsWith('/announcements')) {
      return AirmiusApiResponse(
        statusCode: 201,
        body: jsonEncode({
          'data': {'id': 6, ...?request.body},
        }),
      );
    }
    final item = request.path.endsWith('/surveys')
        ? {
            'id': 4,
            'club_id': 7,
            'question': 'Wann?',
            'status': 'open',
            'can_manage': true,
            'can_close': true,
            'can_vote': false,
            'options': [
              {'id': 1, 'label': 'Samstag', 'votes': 0},
            ],
          }
        : {
            'id': 5,
            'club_id': 7,
            'title': 'Training',
            'body': 'Heute',
            'publication_status': 'withdrawn',
            'can_manage': true,
            'can_publish': true,
            'can_edit': true,
            'can_acknowledge': false,
          };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [item],
      }),
    );
  }
}
