import 'package:airmius/screens/club_tasks_screen.dart';
import 'package:airmius/screens/training_event_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();
  testWidgets('A member sees changed deadlines and retains the selected day', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    final clubId = session.id!;
    final title = 'Frist ${session.key} 1';
    final event = 'Besprechung ${session.key}';
    try {
      final result = (await tester.runAsync(() => api.clubTasks(clubId)))!;
      final visible = (result['data'] as List).where(
        (task) => task['title'] == title,
      );
      final transport = await pumpLocalScreen(
        tester,
        api,
        ClubTasksScreen(clubId: clubId, initialCalendar: true),
      );
      Future<void> tap(Finder target) async {
        await tester.ensureVisible(target);
        await transport.settle(tester);
        await tester.tap(target);
        await transport.settle(tester);
      }

      final screen = find.byType(ClubTasksScreen);
      final loc = MaterialLocalizations.of(tester.element(screen));
      await tap(find.widgetWithText(ChoiceChip, 'Tag'));
      expect(find.text(title), findsNothing);
      expect(find.text(event), findsOneWidget);
      if (session.phase == 'start') {
        await tap(find.text(event));
        expect(find.byType(TrainingEventDetailScreen), findsOneWidget);
        expect(find.text(event), findsOneWidget);
        await tester.tap(find.byType(BackButton));
        await transport.settle(tester);
        expect(find.text(event), findsOneWidget);
      }
      await tap(find.byTooltip(loc.nextPageTooltip));
      expect(find.text(event), findsNothing);
      if (session.phase == 'verify') {
        expect(visible, isEmpty);
        expect(find.text(title), findsNothing);
        return;
      }
      final task = visible.single;
      expect(task['status'], 'done');
      expect(task['can_update'], isFalse);
      final entry = find.widgetWithText(ListTile, title);
      expect(entry, findsOneWidget);
      expect(
        find.descendant(of: entry, matching: find.textContaining('Erledigt')),
        findsOneWidget,
      );
      await tap(find.text(title));
      expect(find.text('Schlüssel 1'), findsOneWidget);
      expect(find.text('Aufgabe bearbeiten'), findsNothing);
      expect(tester.takeException(), isNull);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
    }
  });
}
