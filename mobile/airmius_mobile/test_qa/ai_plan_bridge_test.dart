import 'package:airmius/screens/training_plans_logs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();
  testWidgets('A reviewed Web plan has the same 65 sessions in Flutter', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final session = (await tester.runAsync(openTestAthlete))!;
    try {
      if (session.phase == 'start') {
        final preview = (await tester.runAsync(
          () => session.api.aiTrainingGeneration(),
        ))!;
        final start = DateTime.parse(
          preview['plan']['settings']['starts_on'] as String,
        );
        final transport = await pumpLocalScreen(
          tester,
          session.api,
          const TrainingPlansLogsScreen(),
        );
        Future<void> tap(Finder what) async {
          expect(what, findsOneWidget);
          await tester.ensureVisible(what);
          await transport.settle(tester);
          await tester.tap(what);
          await transport.settle(tester);
          expect(tester.takeException(), isNull);
        }

        await tap(find.text('KI-Trainingsplan erstellen'));
        await tap(find.text('Gespeicherte Vorschau öffnen'));
        final title = find.text('Laufplan ${session.key.substring(0, 8)}');
        expect(title, findsOneWidget);
        final date = MaterialLocalizations.of(
          tester.element(title),
        ).formatMediumDate(start);
        expect(find.text('Beginn: $date'), findsOneWidget);
        final submit = find.widgetWithText(
          FilledButton,
          'Als Entwurf speichern',
        );
        expect(tester.widget<FilledButton>(submit).onPressed, isNull);
        await tap(find.byType(Checkbox));
        expect(tester.widget<FilledButton>(submit).onPressed, isNotNull);
        await tap(find.text('Abbrechen'));
        expect(find.byType(TrainingPlansLogsScreen), findsOneWidget);
        expect(title, findsNothing);
        return;
      }
      final result = (await tester.runAsync(
        () => session.api.trainingPlan(session.id!),
      ))!;
      final plan = result['data'] as Map;
      final title = 'Laufplan ${session.key.substring(0, 8)}';
      expect(plan['title'], title);
      final items = plan['items'] as List;
      expect(items, hasLength(65));
      expect(items.map((item) => item['id']).toSet(), hasLength(65));
      final transport = await pumpLocalScreen(
        tester,
        session.api,
        const TrainingPlansLogsScreen(),
      );
      final card = find.widgetWithText(ListTile, title);
      expect(card, findsOneWidget);
      await tester.ensureVisible(card);
      await transport.settle(tester);
      await tester.tap(card);
      await transport.settle(tester);
      expect(tester.takeException(), isNull);
      expect(find.text(title), findsWidgets);
      expect(find.text(items.first['title'] as String), findsWidgets);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(session.api.logout);
    }
  });
}
