import 'package:airmius/screens/challenges_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();
  testWidgets('A lost reply keeps the original comment and draft identities', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    final suffix = session.key.substring(0, 10);
    final message = 'App $suffix';
    final draft = 'QA Entwurf $suffix';
    try {
      final transport = await pumpLocalScreen(
        tester,
        api,
        const ChallengesScreen(),
      );
      final attempts = <String>[];
      final ids = <int>[];
      transport.dropReply = (request, response) {
        if (request.method != 'POST') return false;
        expect(response.statusCode, 201);
        final key = request.headers['Idempotency-Key']!;
        expect(key, matches(RegExp(r'^[a-f0-9]{32}$')));
        attempts.add(key);
        ids.add(response.json['data']['id'] as int);
        if (attempts.length.isOdd) return true;
        expect(response.headers['x-idempotent-replay'], 'true');
        expect(key, attempts[attempts.length - 2]);
        expect(ids.last, ids[ids.length - 2]);
        return false;
      };
      Future<void> tap(Finder target) async {
        if (target.evaluate().isEmpty) {
          await tester.scrollUntilVisible(
            target,
            330,
            scrollable: find.byType(Scrollable).first,
          );
        }
        await Scrollable.ensureVisible(tester.element(target), alignment: 0.5);
        await transport.settle(tester);
        await tester.tap(target);
        await transport.settle(tester);
      }

      await tap(find.text('Meine'));
      await tap(find.text('QA Netz $suffix'));
      final send = find.byTooltip('Kommentar senden');
      if (send.evaluate().isEmpty) {
        await tester.scrollUntilVisible(
          send,
          330,
          scrollable: find.byType(Scrollable).first,
        );
      }
      final input = find.byWidgetPredicate(
        (w) => w is TextField && w.maxLength == 1500,
      );
      await tester.enterText(input, message);
      await tap(send);
      expect(find.textContaining('Bestätigung fehlt'), findsOneWidget);
      expect(tester.widget<TextField>(input).readOnly, isTrue);
      await tap(find.text('Erneut versuchen'));
      expect(find.text(message), findsOneWidget);
      await tap(find.byType(BackButton));
      await tap(find.text('Erstellen'));
      await tester.enterText(find.byType(TextField).first, draft);
      await tap(find.text('Als Entwurf speichern'));
      expect(find.textContaining('Bestätigung fehlt'), findsOneWidget);
      expect(find.text('Entwurf'), findsOneWidget);
      await tap(find.text('Erneut versuchen'));
      expect(find.text(draft), findsOneWidget);
      expect(attempts, hasLength(4));
      expect(attempts.toSet(), hasLength(2));
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
    }
  });
}
