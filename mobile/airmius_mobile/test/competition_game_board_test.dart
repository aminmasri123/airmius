import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/competition_game_board.dart';

class _Client extends Fake implements AirmiusApiClient {
  int? savedGame;
  AirmiusJson? savedBody;

  @override
  Future<AirmiusJson> savePlanningGameLineup(
    int id,
    int gameId,
    AirmiusJson body,
  ) async {
    savedGame = gameId;
    savedBody = body;
    return {'data': body};
  }

  @override
  Future<AirmiusJson> planningCompetition(int id) async => {
    'data': {
      'status': 'open',
      'can_edit': true,
      'sport_type': 'football',
      'roster_entries': [
        {'id': 7, 'display_name': 'Alex'},
      ],
      'games': [
        for (final n in [1, 2])
          {
            'id': n,
            'opponent': 'City $n',
            'lineup': {
              'status': 'draft',
              'entries': [
                {
                  'competition_roster_entry_id': 7,
                  'role': 'substitute',
                  'shirt_number': '$n',
                  'position': 'P$n',
                },
              ],
            },
          },
      ],
    },
  };
}

class _Teams extends Fake implements AirmiusApiClient {
  final saved = <int, AirmiusJson>{};
  final reads = <int>[];
  Completer<void>? pending;
  bool locked = false;
  bool failSave = false;
  bool forbidden = false;

  @override
  Future<AirmiusJson> planningCompetition(int id) async {
    reads.add(id);
    if (forbidden) {
      throw AirmiusApiException(
        statusCode: 403,
        body: '{}',
        path: '/api/v1/competitions/$id',
      );
    }
    final response = {
      'data': {
        'id': id,
        'status': 'open',
        'can_edit': true,
        'sport_type': 'football',
        'roster_entries': id == 1
            ? [
                {'id': 7, 'display_name': 'Alex'},
                {'id': 8, 'display_name': 'Sam'},
              ]
            : [
                {'id': 9, 'display_name': 'Mika'},
              ],
        'eligible_roster_ids': id == 1 ? [7, 8] : [9],
        'games': [
          {
            'id': id * 10,
            'opponent': 'City',
            'lineup': saved[id] == null
                ? null
                : {...saved[id]!, 'status': locked ? 'published' : 'draft'},
          },
        ],
      },
    };
    if (pending != null && id == 1) await pending!.future;
    return response;
  }

  @override
  Future<AirmiusJson> savePlanningGameLineup(
    int id,
    int gameId,
    AirmiusJson body,
  ) async {
    if (failSave) throw const FormatException('offline');
    final copy = jsonDecode(jsonEncode(body)) as AirmiusJson;
    copy['competition_game_id'] = gameId;
    for (final entry in copy['entries']) {
      entry['shirt_number'] = int.parse(entry['shirt_number']).toString();
    }
    saved[id] = copy;
    return {'data': copy};
  }
}

void main() {
  for (final width in [390.0, 768.0]) {
    testWidgets('T44-03 team lineups stay separate at width $width', (
      tester,
    ) async {
      tester.view.physicalSize = Size(width, width < 500 ? 844 : 1024);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final client = _Teams();
      Future<void> open(int id) async {
        await tester.pumpWidget(
          AirmiusScope(
            language: AirmiusLanguage.de,
            setLanguage: (_) {},
            child: MaterialApp(
              home: Directionality(
                textDirection: width < 500
                    ? TextDirection.rtl
                    : TextDirection.ltr,
                child: MediaQuery(
                  data: MediaQueryData(
                    textScaler: TextScaler.linear(width < 500 ? 1.5 : 1),
                  ),
                  child: CompetitionGameBoardScreen(
                    client: client,
                    competitionId: id,
                  ),
                ),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
      }

      final scroll = find.byType(Scrollable).first;
      final save = find.byIcon(Icons.save_outlined);
      Future<void> reveal(Finder target) async {
        await tester.scrollUntilVisible(target, 240, scrollable: scroll);
        await tester.pumpAndSettle();
      }

      Future<void> add(String name) async {
        await tester.tap(find.byType(DropdownButtonFormField<int>).last);
        await tester.pumpAndSettle();
        await tester.tap(find.text(name).last);
        await tester.pumpAndSettle();
      }

      Future<void> fill(int id, String number, String position) async {
        final shirt = find.byKey(ValueKey('number:$id'));
        await reveal(shirt);
        await tester.enterText(shirt, number);
        final field = find.byKey(ValueKey('position:$id'));
        await reveal(field);
        await tester.enterText(field, position);
        await tester.pumpAndSettle();
      }

      Future<void> submit() async {
        await reveal(save);
        await tester.tap(save);
        await tester.pumpAndSettle();
      }

      await open(1);
      await add('Alex');
      await tester.tapAt(tester.getCenter(find.byType(AspectRatio).last));
      await tester.pumpAndSettle();
      await add('Sam');
      await fill(7, '09', 'Tor');
      await fill(8, '9', 'Abwehr');
      await submit();
      expect(client.saved, isEmpty);
      expect(find.textContaining('nur einmal'), findsOneWidget);
      await fill(8, '0', 'Abwehr');
      client.failSave = true;
      await submit();
      expect(client.saved, isEmpty);
      expect(find.text('Abwehr'), findsOneWidget);
      client.failSave = false;
      await submit();
      expect(client.reads, [1, 1]);
      expect(client.saved[1]!['competition_game_id'], 10);
      expect(client.saved[1]!['entries'].first['board_x'], 50);
      expect(client.saved[1]!['entries'].first['board_y'], 50);
      expect(find.text('9'), findsNWidgets(2));
      await open(2);
      expect(client.reads.last, 2);
      expect(find.text('Alex'), findsNothing);
      expect(find.byType(TextFormField), findsNothing);
      await add('Mika');
      await fill(9, '9', 'Sturm');
      await submit();
      expect(client.saved[2]!['competition_game_id'], 20);
      expect(client.saved[2]!['entries'].single['position'], 'Sturm');
      await open(1);
      await reveal(find.text('Abwehr'));
      expect(find.text('Tor'), findsOneWidget);
      expect(find.text('0'), findsOneWidget);
      expect(find.text('Sturm'), findsNothing);
      client.pending = Completer<void>();
      await tester.tap(find.byIcon(Icons.refresh));
      await tester.pump();
      client.locked = true;
      await open(2);
      client.pending!.complete();
      await tester.pumpAndSettle();
      await reveal(find.text('Sturm'));
      expect(find.text('Abwehr'), findsNothing);
      expect(
        tester
            .widget<TextFormField>(find.byKey(const ValueKey('number:9')))
            .enabled,
        isFalse,
      );
      expect(save, findsNothing);
      client.forbidden = true;
      await tester.tap(find.byIcon(Icons.refresh));
      await tester.pumpAndSettle();
      expect(find.text('Sturm'), findsNothing);
      expect(find.byType(TextFormField), findsNothing);
      expect(find.byType(DropdownButtonFormField<int>), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('Switching games resets fields for the same player', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 1280);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final client = _Client();
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: MaterialApp(
          home: Directionality(
            textDirection: TextDirection.rtl,
            child: MediaQuery(
              data: const MediaQueryData(textScaler: TextScaler.linear(1.5)),
              child: CompetitionGameBoardScreen(
                client: client,
                competitionId: 4,
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('P2'), findsOneWidget);
    await tester.tap(find.byType(DropdownButtonFormField<int>).first);
    await tester.pumpAndSettle();
    await tester.tap(find.textContaining('City 1').last);
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('P1'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('1'), findsOneWidget);
    expect(find.text('P2'), findsNothing);
    final number = find.byType(TextFormField).first;
    await tester.enterText(number, 'xyz');
    await tester.ensureVisible(find.byIcon(Icons.save_outlined));
    await tester.tap(find.byIcon(Icons.save_outlined));
    await tester.pumpAndSettle();
    expect(client.savedGame, isNull);
    await tester.enterText(number, '0');
    await tester.enterText(find.byType(TextFormField).last, 'Tor');
    await tester.ensureVisible(find.byIcon(Icons.save_outlined));
    await tester.tap(find.byIcon(Icons.save_outlined));
    await tester.pumpAndSettle();
    expect(client.savedGame, 1);
    expect(client.savedBody!['entries'].single['position'], 'Tor');
    expect(client.savedBody!['entries'].single['shirt_number'], '0');
  });
}
