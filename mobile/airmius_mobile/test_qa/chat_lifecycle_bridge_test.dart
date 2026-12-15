import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/screens/chat_detail_screen.dart';
import 'package:airmius/screens/conversations_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();
  testWidgets(
    'Real Flutter inbox and Web share the same membership and history',
    (tester) async {
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final session = (await tester.runAsync(openTestAthlete))!;
      final api = session.api;
      final code = session.key.substring(0, 8);
      final last = session.phase == 'verify';
      final id = session.id!;
      try {
        final current = (await tester.runAsync(api.me))!;
        final self = (current['data'] as JsonMap)['id'] as int;
        final rows = (await tester.runAsync(
          () => api.conversations(requests: false),
        ))!;
        final chat = AirmiusConversation.fromJson(
          (rows['data'] as List).singleWhere((r) => r['id'] == id) as JsonMap,
        );
        final isGroup = chat.kind == 'group';
        final transport = await pumpLocalScreen(
          tester,
          api,
          const ConversationsCenterScreen(),
        );
        Future<void> tap(Finder what) async {
          expect(what, findsOneWidget);
          await tester.ensureVisible(what);
          await transport.settle(tester);
          await tester.tap(what);
          await transport.settle(tester);
          expect(tester.takeException(), isNull);
        }

        final entry = find.text(chat.titleForViewer(self));
        await tap(entry);
        expect(find.byType(ChatDetailScreen), findsOneWidget);
        final details = find.byTooltip('Chat-Einstellungen');
        Future<void> leave() async {
          final button = find.text('Gruppe verlassen');
          for (var i = 0; i < 4 && button.evaluate().isEmpty; i++) {
            await tester.drag(find.byType(BottomSheet), const Offset(0, -350));
            await transport.settle(tester);
          }
          await tap(button);
        }

        if (isGroup) {
          expect(find.text('Gruppe $code'), findsWidgets);
          await tap(details);
          await leave();
          final action = last ? 'Verlassen und löschen' : 'Verlassen';
          expect(find.text(action), findsOneWidget);
          if (last) {
            expect(find.textContaining('letzte Mitglied'), findsOneWidget);
            await tap(find.text('Abbrechen'));
            expect(find.byType(ChatDetailScreen), findsOneWidget);
            expect(find.byType(BottomSheet), findsOneWidget);
            await leave();
          }
          await tap(find.text(action));
        } else if (!last) {
          expect(find.text('Vorher $code'), findsWidgets);
          await tester.enterText(find.byType(TextField).last, 'Antwort $code');
          await transport.settle(tester);
          await tap(find.byIcon(Icons.send_outlined));
          expect(find.text('Antwort $code'), findsWidgets);
          await tap(details);
          await tap(find.text('Chat für mich löschen'));
          await tap(find.widgetWithText(FilledButton, 'Chat für mich löschen'));
        } else {
          expect(find.text('Danach $code'), findsWidgets);
          expect(find.text('Vorher $code'), findsNothing);
          expect(find.text('Antwort $code'), findsNothing);
          await tap(details);
          await tap(find.text('Person blockieren'));
          await tap(find.widgetWithText(FilledButton, 'Person blockieren'));
          expect(find.byIcon(Icons.send_outlined), findsNothing);
          await tap(details);
          await tap(find.text('Blockierung aufheben'));
          await tap(find.widgetWithText(FilledButton, 'Blockierung aufheben'));
          expect(find.byIcon(Icons.send_outlined), findsOneWidget);
          return;
        }
        expect(find.byType(ChatDetailScreen), findsNothing);
        expect(find.byType(ConversationsCenterScreen), findsOneWidget);
        expect(entry, findsNothing);
        final after = (await tester.runAsync(
          () => api.conversations(requests: false),
        ))!;
        expect((after['data'] as List).where((r) => r['id'] == id), isEmpty);
      } finally {
        await tester.pumpWidget(const SizedBox.shrink());
        await tester.runAsync(api.logout);
      }
    },
  );
}
