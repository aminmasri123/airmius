import 'package:airmius/widgets/member_import_rows.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final size in [8, 5]) {
    testWidgets('T18-05 all rows beyond page of $size remain reachable', (
      tester,
    ) async {
      final rows = List.generate(size * 2 + 1, (i) => {'row': i + 2});
      await tester.binding.setSurfaceSize(const Size(320, 640));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      Widget build(List<Map> items) => MaterialApp(
        home: Scaffold(
          body: MediaQuery(
            data: const MediaQueryData(textScaler: TextScaler.linear(1.6)),
            child: SingleChildScrollView(
              child: MemberImportRows(
                items: items,
                pageSize: size,
                itemBuilder: (row) => Text('Line ${row['row']}'),
              ),
            ),
          ),
        ),
      );
      await tester.pumpWidget(build(rows));
      expect(find.text('Line 2'), findsOneWidget);
      for (var i = 1; i <= 2; i++) {
        await tester.tap(find.byTooltip('Next page'));
        await tester.pumpAndSettle();
        expect(find.text('Line ${size * i + 2}'), findsOneWidget);
        expect(find.text('Line 2'), findsNothing);
      }
      expect(
        tester
            .widget<IconButton>(
              find.widgetWithIcon(IconButton, Icons.chevron_right),
            )
            .onPressed,
        isNull,
      );
      await tester.tap(find.byTooltip('Previous page'));
      await tester.pumpAndSettle();
      expect(find.text('Line ${size + 2}'), findsOneWidget);
      await tester.pumpWidget(
        build([
          {'row': 99},
        ]),
      );
      expect(find.text('Line 99'), findsOneWidget);
      expect(find.byTooltip('Next page'), findsNothing);
      expect(tester.takeException(), isNull);
    });
  }
}
