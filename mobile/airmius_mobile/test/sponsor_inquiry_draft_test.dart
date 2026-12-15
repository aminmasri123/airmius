import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/sponsor_discovery_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('Inquiry drafts follow their club on a narrow RTL display', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(340, 900));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.en,
        setLanguage: (_) {},
        child: MaterialApp(
          home: MediaQuery(
            data: const MediaQueryData(
              size: Size(340, 900),
              textScaler: TextScaler.linear(1.4),
            ),
            child: const Directionality(
              textDirection: TextDirection.rtl,
              child: SponsorDiscoveryDetailScreen(
                sponsor: {'id': 5, 'name': 'Partner', 'scope': 'platform'},
                clubs: [
                  {'id': 1, 'name': 'Alpha'},
                  {'id': 2, 'name': 'Beta'},
                ],
                outgoing: [],
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    final fields = find.byType(TextFormField);
    await tester.enterText(fields.first, 'Alpha draft');
    await tester.enterText(fields.last, 'Private details');
    Future<void> select(String name) async {
      final menu = find.byType(DropdownButton<int>);
      await tester.ensureVisible(menu);
      await tester.tap(menu);
      await tester.pumpAndSettle();
      await tester.tap(find.text(name).last);
      await tester.pumpAndSettle();
    }

    await select('Beta');
    expect(find.text('Alpha draft'), findsNothing);
    expect(find.text('Private details'), findsNothing);
    await select('Alpha');
    expect(find.text('Alpha draft'), findsOneWidget);
    expect(find.text('Private details'), findsOneWidget);
  });
}
