import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/new_conversation_screen.dart';
import 'package:airmius/widgets/chat_contact_picker.dart';
import 'package:airmius/widgets/session_boundary.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Contacts implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  final late = Completer<AirmiusApiResponse>();
  bool fail = false;

  AirmiusApiResponse result(int page, String name) => AirmiusApiResponse(
    statusCode: 200,
    body: jsonEncode({
      'data': {
        'friends': [
          {'id': page, 'name': name},
        ],
      },
      'meta': {'current_page': page, 'last_page': 2},
    }),
  );

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest r) async {
    requests.add(r);
    final page = int.parse(r.query['page']!);
    if (r.query['q'] == 'alt') return late.future;
    if (fail) return const AirmiusApiResponse(statusCode: 503, body: '{}');
    return result(page, r.query['q'] ?? 'Kontakt $page');
  }
}

Future<_Contacts> _mount(WidgetTester tester, Widget content) async {
  tester.view.physicalSize = const Size(320, 640);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final transport = _Contacts();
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
        child: MaterialApp(home: content),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return transport;
}

void main() {
  testWidgets(
    'a direct target remains available, a group keeps selections across pages at 320px',
    (tester) async {
      final api = await _mount(
        tester,
        const NewConversationScreen(
          initialUserId: 89,
          initialUserName: 'Nutzer 89',
        ),
      );
      expect(find.text('Nutzer 89'), findsOneWidget);
      await tester.tap(find.text('Gruppe').first);
      await tester.pumpAndSettle();
      expect(find.text('Nutzer 89'), findsNothing);
      for (final page in [1, 2]) {
        final row = find.text('Kontakt $page');
        await tester.ensureVisible(row);
        await tester.tap(row);
        await tester.pumpAndSettle();
        expect(
          tester.widget<ListTile>(find.byType(ListTile).first).selected,
          isTrue,
        );
        final arrow = find.byTooltip(
          page == 1 ? 'Weitere Kontakte' : 'Vorherige Kontakte',
        );
        await tester.ensureVisible(arrow);
        await tester.tap(arrow);
        await tester.pumpAndSettle();
      }
      expect(
        tester.widget<ListTile>(find.byType(ListTile).first).selected,
        isTrue,
      );
      expect(api.requests.map((r) => r.query['page']), ['1', '1', '2', '1']);
      expect(
        api.requests.every(
          (r) =>
              r.method == 'GET' &&
              r.path == '/api/v1/friends' &&
              r.query['choices'] == 'chat',
        ),
        isTrue,
      );
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'invitation search rejects stale results, retries the same filter and cancels without writing',
    (tester) async {
      final api = await _mount(
        tester,
        Scaffold(
          body: Builder(
            builder: (context) => TextButton(
              onPressed: () => showDialog<void>(
                context: context,
                builder: (c) => SessionBoundary(
                  child: AlertDialog(
                    scrollable: true,
                    content: SizedBox(
                      width: double.maxFinite,
                      child: ChatContactPicker(
                        conversationId: 7,
                        selected: const {},
                        onToggle: (_) {},
                      ),
                    ),
                    actions: [
                      TextButton(
                        onPressed: () => Navigator.pop(c),
                        child: const Text('Abbrechen'),
                      ),
                    ],
                  ),
                ),
              ),
              child: const Text('Öffnen'),
            ),
          ),
        ),
      );
      await tester.tap(find.text('Öffnen'));
      await tester.pumpAndSettle();
      Future<void> search(String q) async {
        await tester.enterText(find.byType(TextField), q);
        await tester.pump(const Duration(milliseconds: 300));
        await tester.pump();
      }

      await search('alt');
      await search('Zürich 🏃');
      api.late.complete(api.result(1, 'Veraltet'));
      await tester.pumpAndSettle();
      expect(find.text('Veraltet'), findsNothing);
      expect(find.text('Zürich 🏃'), findsNWidgets(2));
      api.fail = true;
      await search('Müller');
      await tester.pumpAndSettle();
      api.fail = false;
      await tester.tap(find.text('Erneut versuchen'));
      await tester.pumpAndSettle();
      expect(find.text('Müller'), findsNWidgets(2));
      await tester.tap(find.text('Abbrechen'));
      await tester.pumpAndSettle();
      expect(find.byType(ChatContactPicker), findsNothing);
      expect(
        api.requests.every(
          (r) => r.method == 'GET' && r.query['conversation_id'] == '7',
        ),
        isTrue,
      );
      expect(tester.takeException(), isNull);
    },
  );
}
