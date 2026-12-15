import 'dart:io';

import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/screens/training_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();

  testWidgets(
    'Team reply, withdrawal and cancellation match the web calendar',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final session = (await tester.runAsync(openTestAthlete))!;
      final api = session.api;
      final id = session.id!;
      final title = 'Teamrunde ${session.key.substring(0, 7)}';
      final member = Platform.environment['QA_BRIDGE_ACCOUNT']!.startsWith(
        'qa-team-a-',
      );
      final cancelled = session.phase == 'verify';
      Future<AirmiusEvent> detail() async {
        final result = (await tester.runAsync(() => api.event(id)))!;
        return AirmiusEvent.fromJson(result['data'] as Map<String, dynamic>);
      }

      try {
        final event = await detail();
        expect(event.title, title);
        expect(event.participantResponseRequired, isTrue);
        expect(event.myParticipationStatus, isNull);
        expect(event.status, cancelled ? 'cancelled' : 'scheduled');
        if (!cancelled && !member) expect(event.yesCount, 1);
        final ui = await pumpLocalScreen(
          tester,
          api,
          TrainingCenterScreen(initialSearch: title),
        );
        Future<void> tap(Finder found) async {
          await tester.ensureVisible(found);
          await tester.pumpAndSettle();
          await tester.tap(found);
          await ui.settle(tester);
        }

        final calendarItem = find.descendant(
          of: find.byType(GridView),
          matching: find.textContaining(title),
        );
        await tap(calendarItem);
        expect(find.text(title), findsWidgets);
        if (cancelled) {
          expect(event.canJoin, isFalse);
          expect(find.text('Abgesagt'), findsOneWidget);
          expect(find.textContaining(RegExp(r'^\d+ Zusagen$')), findsNothing);
          await tap(find.text('Liste'));
          expect(find.text('Abgesagt'), findsOneWidget);
          expect(find.text('Absagen'), findsNothing);
          expect(find.textContaining(RegExp(r'^\d+ Zusagen$')), findsNothing);
          await tap(find.text(title).last);
          expect(find.text('Halle geschlossen'), findsOneWidget);
          expect(find.text('Teilnahme zurückziehen'), findsNothing);
          expect(find.text('Zusagen'), findsNothing);
          expect(find.text('Absagen'), findsNothing);
        } else if (member) {
          await tap(find.text('Liste'));
          final decline = find.widgetWithText(OutlinedButton, 'Absagen');
          await tap(decline);
          final reason = find.descendant(
            of: find.byType(AlertDialog),
            matching: find.byType(TextField),
          );
          final save = find.widgetWithText(FilledButton, 'Absagen');
          await tester.enterText(reason, '   ');
          await tester.pump();
          expect(tester.widget<FilledButton>(save).onPressed, isNull);
          await tester.enterText(reason, '  Testtermin mobil  ');
          await tester.pump();
          await tap(save);
          expect((await detail()).myParticipationStatus, 'no');
          await tap(decline);
          expect(find.byType(AlertDialog), findsNothing);
          expect((await detail()).myParticipationStatus, isNull);
          await tap(decline);
          final editable = find.descendant(
            of: reason,
            matching: find.byType(EditableText),
          );
          expect(
            tester.widget<EditableText>(editable).controller.text,
            isEmpty,
          );
          expect(tester.widget<FilledButton>(save).onPressed, isNull);
        }
        expect(tester.takeException(), isNull);
      } finally {
        await tester.pumpWidget(const SizedBox.shrink());
        await tester.runAsync(api.logout);
      }
    },
  );
}
