import 'dart:io';

import 'package:airmius/main.dart' as app;
import 'package:airmius/screens/login_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('local QA server and optional permission onboarding', (
    tester,
  ) async {
    final client = HttpClient();
    try {
      final request = await client.getUrl(
        Uri.parse('http://127.0.0.1:43211/up'),
      );
      final response = await request.close();
      expect(response.statusCode, 200);
      expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
      await response.drain<void>();
    } finally {
      client.close(force: true);
    }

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
    expect(find.text('E-Mail-Adresse'), findsOneWidget);
    expect(find.text('Passwort'), findsOneWidget);
  });
}
