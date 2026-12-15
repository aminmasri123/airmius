import 'package:airmius/screens/file_manager_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();

  testWidgets('Flutter shows the shared team file from the browser', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    try {
      await pumpLocalScreen(
        tester,
        api,
        FileManagerScreen(initialScope: 'team', initialTeamId: session.id),
      );
      expect(find.text('Team-${session.key}.png'), findsOneWidget);
      expect(find.textContaining('Vorstand-'), findsNothing);
      expect(tester.takeException(), isNull);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
    }
  });
}
