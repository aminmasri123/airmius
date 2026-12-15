import 'package:airmius/screens/support_helpdesk_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();

  testWidgets('A support reply interrupted after saving reaches web once', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    try {
      final transport = await pumpLocalScreen(
        tester,
        api,
        SupportTicketDetailScreen(ticketId: session.id!),
      );
      expect(find.text('Frage an den Verein ${session.key}'), findsOneWidget);
      expect(find.text('Die Halle öffnet um acht Uhr.'), findsOneWidget);
      expect(find.text('Danke für den Hinweis!'), findsOneWidget);
      expect(find.text('In Bearbeitung'), findsOneWidget);

      final attempts = <String>[];
      final ids = <int>[];
      transport.dropReply = (request, response) {
        if (request.method != 'POST' || !request.path.endsWith('/messages')) {
          return false;
        }
        expect(response.statusCode, 201);
        attempts.add(request.body!['submission_id'] as String);
        ids.add(response.json['data']['message']['id'] as int);
        return attempts.length == 1;
      };
      const message = 'Nachtrag aus der App';
      await tester.enterText(find.byType(TextField), message);
      final send = find.text('Antwort senden');
      for (var n = 0; n < 2; n++) {
        await tester.ensureVisible(send);
        await transport.settle(tester);
        await tester.tap(send);
        await transport.settle(tester);
        expect(attempts, hasLength(n + 1));
        if (n == 0) {
          expect(
            tester.widget<TextField>(find.byType(TextField)).controller!.text,
            message,
          );
          await tester.pump(const Duration(seconds: 5));
          await transport.settle(tester);
        }
      }
      expect(attempts.toSet(), hasLength(1));
      expect(ids.toSet(), hasLength(1));
      expect(find.text(message), findsOneWidget);
      expect(tester.takeException(), isNull);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
    }
  });
}
