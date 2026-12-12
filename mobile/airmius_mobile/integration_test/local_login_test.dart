import 'dart:convert';
import 'dart:io';

import 'package:airmius/main.dart' as app;
import 'package:airmius/screens/login_screen.dart';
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
  });
}
