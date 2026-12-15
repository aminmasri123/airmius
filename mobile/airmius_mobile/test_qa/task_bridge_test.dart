import 'package:airmius/screens/club_tasks_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();
  testWidgets('Member works on a dated task shared from the Web', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    final clubId = session.id!;
    final title = 'Turnier ${session.key}';
    try {
      final result = (await tester.runAsync(() => api.clubTasks(clubId)))!;
      final visible = (result['data'] as List).where(
        (task) => task['title'] == title,
      );
      final transport = await pumpLocalScreen(
        tester,
        api,
        ClubTasksScreen(clubId: clubId),
      );
      if (session.phase == 'verify') {
        expect(visible, isEmpty);
        expect(find.text(title), findsNothing);
        return;
      }
      final task = visible.single;
      expect(task['due_at'], matches(r'^\d{4}-\d{2}-\d{2}$'));
      expect(task['requires_response'], isTrue);
      expect(task['visibility'], 'shared');
      expect(task['attachments'].single['display_name'], 'Liste.txt');
      expect(task['can_update'], isFalse);

      final done = find.widgetWithText(ActionChip, 'Erledigt');
      Future<void> reveal(Finder target) async {
        if (target.evaluate().isEmpty) {
          await tester.scrollUntilVisible(
            target,
            target == done ? -240 : 240,
            scrollable: find
                .descendant(
                  of: find.byType(DraggableScrollableSheet),
                  matching: find.byType(Scrollable),
                )
                .first,
            maxScrolls: 12,
          );
        }
        await tester.ensureVisible(target);
        await transport.settle(tester);
      }

      Future<void> tap(Finder target) async {
        await reveal(target);
        await tester.tap(target);
        await transport.settle(tester);
      }

      expect(find.text(title), findsOneWidget);
      await tap(find.text(title));
      await tap(find.text('Annehmen'));
      await reveal(find.text('Liste.txt'));
      final send = find.byIcon(Icons.send_outlined);
      await reveal(send);
      await tester.enterText(
        find.ancestor(of: send, matching: find.byType(TextField)),
        'Am Eingang erledigt',
      );
      await tap(send);
      await reveal(find.text('Am Eingang erledigt'));
      await tap(done);
      final after = (await tester.runAsync(() => api.clubTasks(clubId)))!;
      final completed = (after['data'] as List).singleWhere(
        (item) => item['id'] == task['id'],
      );
      expect(completed['can_update_progress'], isTrue);
      expect(completed['status'], 'done');
      expect(completed['my_progress'], 'done');
      expect(completed['due_at'], task['due_at']);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
    }
  });
}
