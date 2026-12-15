import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_team_choices.dart';
import 'package:airmius/screens/new_conversation_screen.dart';
import 'package:airmius/screens/team_bulk_orders_screen.dart';
import 'package:airmius/widgets/feed_team_field.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test(
    'all team choice modes load through page two and keep the allowed IDs once',
    () async {
      for (final mode in TeamChoiceMode.values) {
        final transport = _Choices();
        final rows = await transport.client.teamChoices(mode: mode, clubId: 7);
        expect(transport.requests.map((r) => r.query['page']), ['1', '2']);
        expect(
          transport.requests.map((r) => r.query['choices']),
          everyElement(mode.name),
        );
        expect(
          transport.requests.map((r) => r.query['club_id']),
          everyElement('7'),
        );
        expect(rows.last['id'], 51);
        expect(rows.map((row) => row['id']).toSet(), hasLength(rows.length));
        expect(rows, hasLength(mode == TeamChoiceMode.labels ? 51 : 50));
        expect(rows.any((row) => row['club_id'] != 7), isFalse);
      }
    },
  );

  test(
    'a repeated first page and a failed second page never become a valid partial selection',
    () async {
      for (final broken in [true, false]) {
        final transport = _Choices()
          ..repeatFirst = broken
          ..failSecond = !broken;
        await expectLater(
          transport.client.teamChoices(),
          throwsA(isA<AirmiusApiException>()),
        );
        expect(transport.requests, hasLength(2));
      }
    },
  );

  testWidgets(
    'a failed friends list does not block team chat, late teams searchable at 320 px',
    (tester) async {
      final transport = _Choices()..failFriends = true;
      await _mount(tester, transport, const NewConversationScreen());
      expect(transport.pages, isEmpty);
      expect(find.text('Erneut versuchen'), findsOneWidget);
      await tester.tap(find.text('Team').first);
      await tester.pumpAndSettle();
      expect(transport.pages, ['chat:7:1', 'chat:7:2']);
      await tester.enterText(find.byType(TextField).first, 'Kader 51');
      await tester.pumpAndSettle();
      expect(find.text('Kader 2 · Sportclub'), findsNothing);
      await tester.tap(find.text('Kader 51 · Sportclub'));
      await tester.pumpAndSettle();
      expect(find.byIcon(Icons.check_circle), findsWidgets);
      expect(transport.pages, hasLength(2));
      await tester.tap(find.text('Direkt').first);
      await tester.pumpAndSettle();
      transport.failFriends = false;
      await tester.tap(find.text('Erneut versuchen'));
      await tester.pumpAndSettle();
      expect(find.text('Erneut versuchen'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'feed team retries page two and clears stale audience visually without selecting a substitute',
    (tester) async {
      final transport = _Choices()..failSecond = true;
      int? selected = 1;
      await _mount(
        tester,
        transport,
        Scaffold(
          body: FeedTeamField(teamId: 1, onChanged: (id) => selected = id),
        ),
      );
      expect(find.text('Erneut versuchen'), findsOneWidget);
      expect(selected, 1);
      transport.failSecond = false;
      await tester.tap(find.text('Erneut versuchen'));
      await tester.pumpAndSettle();
      expect(transport.pages, ['feed:7:1', 'feed:7:2', 'feed:7:1', 'feed:7:2']);
      expect(selected, isNull);
      final field = tester.widget<DropdownButton<int?>>(
        find.byType(DropdownButton<int?>),
      );
      expect(field.items!.any((item) => item.value == 1), isFalse);
      expect(field.value, isNull);
      expect(field.items!.last.value, 51);
      field.onChanged!(51);
      await tester.pumpAndSettle();
      expect(selected, 51);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'members can browse pages, with no export, creation or early ordering',
    (tester) async {
      final transport = _Choices()..member = true;
      await _mount(tester, transport, const TeamBulkOrdersScreen());
      expect(find.text('Order 1'), findsOneWidget);
      expect(find.text('Scheduled'), findsOneWidget);
      Finder line() => find.ancestor(
        of: find.text('Add line'),
        matching: find.byWidgetPredicate((w) => w is FilledButton),
      );
      expect(tester.widget<FilledButton>(line()).onPressed, isNull);
      expect(find.byIcon(Icons.add_shopping_cart), findsNothing);
      expect(find.text('Supplier export'), findsNothing);
      await tester.tap(find.byTooltip('Next'));
      await tester.pumpAndSettle();
      expect(find.text('2 / 2'), findsOneWidget);
      expect(find.text('Order 2'), findsOneWidget);
      expect(tester.widget<FilledButton>(line()).onPressed, isNotNull);
      expect(find.text('Supplier export'), findsNothing);
      await tester.tap(find.byTooltip('Previous'));
      await tester.pumpAndSettle();
      expect(find.text('1 / 2'), findsOneWidget);
      expect(find.text('Order 2'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('cancelling an export sends no supplier request', (tester) async {
    final transport = _Choices();
    await _mount(tester, transport, const TeamBulkOrdersScreen());
    await tester.ensureVisible(find.text('Supplier export'));
    await tester.tap(find.text('Supplier export'));
    await tester.pumpAndSettle();
    expect(find.text('Copy'), findsOneWidget);
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(
      transport.requests.where((r) => r.path.endsWith('/supplier-export')),
      isEmpty,
    );
    expect(tester.takeException(), isNull);
  });
  for (final error in [false, true]) {
    testWidgets(
      'late club A cannot replace club B team 51 when A returns error=$error',
      (tester) async {
        final transport = _Choices()..slow = Completer<AirmiusApiResponse>();
        await _mount(tester, transport, const TeamBulkOrdersScreen());
        await tester.tap(find.byIcon(Icons.add_shopping_cart));
        await tester.pumpAndSettle();
        final fields = find.byType(DropdownButton<int>);
        await tester.tap(fields.first);
        await tester.pumpAndSettle();
        await tester.tap(find.text('Club A').last);
        await tester.pump();
        await tester.pump(const Duration(seconds: 1));
        await tester.pump();
        expect(transport.pages, ['labels:8:1']);
        await tester.tap(fields.first);
        await tester.pump();
        await tester.pump(const Duration(seconds: 1));
        await tester.tap(find.text('Club B').last);
        await tester.pumpAndSettle();
        expect(transport.pages, ['labels:8:1', 'labels:7:1', 'labels:7:2']);
        transport.slow!.complete(
          AirmiusApiResponse(
            statusCode: error ? 503 : 200,
            body: jsonEncode({
              'data': [
                {'id': 400, 'name': 'Veraltet', 'club_id': 8},
              ],
              'meta': {'current_page': 1, 'last_page': 2},
            }),
          ),
        );
        await tester.pumpAndSettle();
        expect(transport.pages, hasLength(3));
        expect(find.text('Try again'), findsNothing);
        final teams = tester.widget<DropdownButton<int>>(fields.at(1));
        expect(
          teams.items!.map((i) => i.value),
          List.generate(51, (i) => i + 1),
        );
        teams.onChanged!(51);
        await tester.pumpAndSettle();
        await tester.tap(fields.at(2));
        await tester.pumpAndSettle();
        await tester.tap(find.text('Trikot').last);
        await tester.pumpAndSettle();
        final save = find.text('Save bulk order');
        await tester.ensureVisible(save);
        await tester.tap(save);
        await tester.pumpAndSettle();
        final payload = transport.requests
            .singleWhere((r) => r.method == 'POST')
            .body!;
        expect(payload['club_id'], 7);
        expect(payload['team_id'], 51);
        expect(payload['marketplace_product_id'], 9);
        expect(tester.takeException(), isNull);
      },
    );
  }
}

class _Choices implements AirmiusApiTransport {
  bool failSecond = false;
  bool member = false;
  bool repeatFirst = false;
  bool failFriends = false;
  Completer<AirmiusApiResponse>? slow;
  final requests = <AirmiusApiRequest>[];
  final pages = <String>[];
  AirmiusApiClient get client =>
      AirmiusApiClient(transport: this, baseUrl: 'https://example.test');

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    AirmiusApiResponse ok(Object rows) =>
        AirmiusApiResponse(statusCode: 200, body: jsonEncode({'data': rows}));
    const failure = AirmiusApiResponse(statusCode: 503, body: '{}');
    if (request.path == '/api/v1/commerce/team-bulk-orders' &&
        request.method == 'GET') {
      final page = int.parse(request.query['page']!);
      AirmiusApiResponse rows(List list) => AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': list,
          'meta': {'current_page': page, 'last_page': 2},
        }),
      );
      switch (request.query['choices']) {
        case 'clubs':
          return rows(
            page == 1
                ? [
                    {
                      'id': 8,
                      'name': 'Club A',
                      'can_manage_shop_products': !member,
                    },
                  ]
                : [
                    {
                      'id': 7,
                      'name': 'Club B',
                      'can_manage_shop_products': !member,
                    },
                  ],
          );
        case 'products':
          return rows(
            page == 1
                ? [
                    {'id': 17, 'club_id': 8, 'title': 'Falsch'},
                  ]
                : [
                    {'id': 9, 'club_id': 7, 'title': 'Trikot'},
                  ],
          );
        default:
          expect(request.query['per_page'], '25');
          return rows([
            {
              'id': page,
              'title': 'Order $page',
              'status': 'open',
              'order_deadline_at': '2099-12-01T10:00:00Z',
              if (page == 1) 'order_window_starts_at': '2099-11-01T10:00:00Z',
              'viewer': {'is_team_member': true, 'can_manage': !member},
            },
          ]);
      }
    }
    if (request.path == '/api/v1/teams') {
      final page = int.parse(request.query['page']!);
      final club = request.query['club_id'] ?? '7';
      pages.add("${request.query['choices']}:$club:$page");
      if (club == '8' && slow != null) return slow!.future;
      if (failSecond && page == 2) return failure;
      Map<String, dynamic> row(int id) => {
        'id': id,
        'club_id': 7,
        'name': 'Kader $id',
        'club_name': 'Sportclub',
        'viewer_is_member': id != 1,
        'can_post': id != 1,
        'can_create_training_exercises': id != 1,
      };
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': page == 1
              ? List.generate(50, (i) => row(i + 1))
              : [
                  row(50),
                  row(51),
                  if (request.query.containsKey('club_id'))
                    {...row(100), 'club_id': 8},
                ],
          'meta': {'current_page': repeatFirst ? 1 : page, 'last_page': 2},
        }),
      );
    }
    if (failFriends) return failure;
    if (request.path == '/api/v1/friends') {
      expect(request.query['choices'], 'chat');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {'friends': []},
          'meta': {'current_page': 1, 'last_page': 1},
        }),
      );
    }
    return ok([]);
  }
}

Future<void> _mount(
  WidgetTester tester,
  _Choices transport,
  Widget home,
) async {
  tester.view.physicalSize = const Size(320, 844);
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
