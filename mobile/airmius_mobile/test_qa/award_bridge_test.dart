import 'package:airmius/screens/challenges_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();
  testWidgets(
    'Training award is visible through the challenge and badge screens',
    (tester) async {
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
          ChallengeDetailScreen(challengeId: session.id!),
        );
        Future<void> tap(Finder target) async {
          await tester.ensureVisible(target);
          await transport.settle(tester);
          await tester.tap(target);
          await transport.settle(tester);
        }

        await tap(find.text('Meine Badges'));
        final badge = find.text('QA Trainingsstart');
        expect(badge, findsOneWidget);
        await tap(badge);
        expect(find.text('Training abgeschlossen'), findsOneWidget);
        expect(find.text('XP bei Vergabe'), findsOneWidget);
        expect(find.textContaining('Privater Lauf'), findsNothing);
      } finally {
        await tester.pumpWidget(const SizedBox.shrink());
        await tester.runAsync(api.logout);
      }
    },
  );
}
