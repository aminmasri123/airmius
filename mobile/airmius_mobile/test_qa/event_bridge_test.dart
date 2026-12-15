import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/screens/training_event_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();

  testWidgets('A web change and cancellation reach the same member', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    try {
      final result = (await tester.runAsync(() => api.event(session.id!)))!;
      final event = AirmiusEvent.fromJson(
        result['data'] as Map<String, dynamic>,
      );
      expect(event.title, 'Besprechung ${session.key}');
      expect(event.locationName, 'Halle Nord');
      await pumpLocalScreen(
        tester,
        api,
        TrainingEventDetailScreen(
          event: event,
          fallbackBody: '',
          summaryOnly: true,
        ),
      );
      expect(find.text(event.title), findsOneWidget);
      expect(find.textContaining('Halle Nord'), findsWidgets);
      expect(find.text('Wir treffen uns am Hintereingang.'), findsOneWidget);
      final withdraw = find.text('Teilnahme zurückziehen');
      if (session.phase == 'start') {
        expect(event.status, 'scheduled');
        expect(event.myParticipationStatus, 'yes');
        expect(withdraw, findsOneWidget);
        expect(find.text('Hallenboden in Reparatur'), findsNothing);
      } else {
        expect(event.status, 'cancelled');
        expect(event.canJoin, isFalse);
        expect(event.myParticipationStatus, isNull);
        expect(withdraw, findsNothing);
        expect(find.text('Zusagen'), findsNothing);
        expect(find.text('Hallenboden in Reparatur'), findsOneWidget);
      }
      expect(tester.takeException(), isNull);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
    }
  });
}
