import 'dart:convert';
import 'dart:io';

import 'package:airmius/main.dart' as app;
import 'package:airmius/screens/login_screen.dart';
import 'package:airmius/screens/nutrition_center_screen.dart';
import 'package:airmius/screens/shell_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('synthetic athlete signs into isolated QA server', (
    tester,
  ) async {
    expect(
      const String.fromEnvironment('AIRMIUS_API_BASE_URL'),
      'http://127.0.0.1:43211',
    );
    final client = HttpClient();
    try {
      final response = await (await client.getUrl(
        Uri.parse('http://127.0.0.1:43211/up'),
      )).close();
      expect(response.statusCode, 200);
      expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
      await response.drain<void>();
    } finally {
      client.close(force: true);
    }
    final credentials =
        jsonDecode(
              await File(
                '/data/local/tmp/airmius-qa-login.json',
              ).readAsString(),
            )
            as Map<String, dynamic>;
    expect(credentials['email'], 'sportler@airmius.test');
    final password = credentials['password'] as String;
    expect(password, isNotEmpty);

    await app.main();
    for (var i = 0; i < 80; i++) {
      await tester.pump(const Duration(milliseconds: 250));
      if (find.byType(LoginScreen).evaluate().isNotEmpty ||
          find.text('Später / Weiter zur Anmeldung').evaluate().isNotEmpty) {
        break;
      }
    }
    final later = find.text('Später / Weiter zur Anmeldung');
    if (later.evaluate().isNotEmpty) {
      await tester.ensureVisible(later);
      await tester.tap(later);
      for (var i = 0; i < 40; i++) {
        await tester.pump(const Duration(milliseconds: 250));
        if (find.byType(LoginScreen).evaluate().isNotEmpty) break;
      }
    }
    expect(find.byType(LoginScreen), findsOneWidget);
    final fields = find.descendant(
      of: find.byType(LoginScreen),
      matching: find.byType(TextField),
    );
    expect(fields, findsNWidgets(2));
    await tester.enterText(fields.at(0), credentials['email'] as String);
    await tester.enterText(fields.at(1), password);
    await tester.testTextInput.receiveAction(TextInputAction.done);
    final login = find.text('Einloggen');
    await tester.ensureVisible(login);
    await tester.tap(login);
    for (var i = 0; i < 160; i++) {
      await tester.pump(const Duration(milliseconds: 250));
      if (find.byType(ShellScreen).evaluate().isNotEmpty) break;
    }
    expect(find.byType(ShellScreen), findsOneWidget);
    expect(find.byType(LoginScreen), findsNothing);
    if (const bool.fromEnvironment('AIRMIUS_QA_DIARY')) {
      await _exerciseDiary(tester);
    }
  });
}

// The signed-in shell keeps polling. Wait for the next usable control instead
// of requiring all unrelated animations and requests to finish.
Future<void> _exerciseDiary(WidgetTester tester) async {
  Future<void> waitFor(Finder finder) async {
    for (var i = 0; i < 100; i++) {
      await tester.pump(const Duration(milliseconds: 200));
      if (finder.evaluate().isNotEmpty) return;
    }
    fail('Not found on the isolated device: $finder');
  }

  Future<void> tap(Finder finder) async {
    await waitFor(finder);
    await tester.ensureVisible(finder.first);
    await tester.pump(const Duration(milliseconds: 400));
    await tester.tap(finder.first);
  }

  await tap(find.byIcon(Icons.menu));
  await tap(
    find.descendant(
      of: find.byType(ExpansionTile),
      matching: find.text('Ernährung'),
    ),
  );
  await tap(find.text('Wasser eintragen'));
  await waitFor(find.byType(NutritionCenterScreen));
  final total = find.textContaining(RegExp(r'^\d+ von \d+ ml getrunken$'));
  await waitFor(total);
  final before = tester.widget<Text>(total).data!;
  final amount = int.parse(before.split(' ').first);
  await tap(find.text('250 ml'));
  final undo = find.text('Rückgängig');
  await waitFor(undo);
  expect(
    find.text(before.replaceFirst('$amount ', '${amount + 250} ')),
    findsOneWidget,
  );
  await tap(undo);
  await waitFor(find.text(before));
  // Reload from the server to distinguish a confirmed undo from optimistic UI.
  final reload = find.descendant(
    of: find.byType(NutritionCenterScreen),
    matching: find.byWidgetPredicate(
      (w) =>
          w is IconButton &&
          w.onPressed != null &&
          w.icon is Icon &&
          (w.icon as Icon).icon == Icons.refresh_outlined,
    ),
  );
  await tap(reload);
  await tester.pump();
  await waitFor(find.text(before));
}
