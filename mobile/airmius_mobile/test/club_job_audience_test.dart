import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/club_jobs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('a club can select the audience of an existing members offer', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: const MaterialApp(
          home: ClubJobFormScreen(
            clubId: 7,
            clubName: 'QA Verein',
            job: {
              'id': 42,
              'title': 'QA Ehrenamt',
              'type': 'volunteer',
              'audience': 'members',
              'is_published': true,
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Sichtbarkeit und Bewerbung'), findsOneWidget);
    final members = find.text('Nur Vereinsmitglieder');
    expect(members, findsOneWidget);
    await tester.ensureVisible(members);
    await tester.tap(members);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Öffentlich').last);
    await tester.pumpAndSettle();
    expect(find.text('Öffentlich'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
