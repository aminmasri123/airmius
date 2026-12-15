import 'package:airmius/widgets/bank_preview_row.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('bank preview explains duplicates and keeps invoice references', (
    tester,
  ) async {
    for (final direction in TextDirection.values) {
      await tester.pumpWidget(
        Directionality(
          textDirection: direction,
          child: MediaQuery(
            data: MediaQueryData(textScaler: TextScaler.linear(2)),
            child: const Center(
              child: SizedBox(
                width: 240,
                child: Column(
                  children: [
                    BankPreviewRow(
                      template: '{row} · {amount} · {assignment}',
                      row: {
                        'row': 3,
                        'amount': '80.00',
                        'status': 'duplicate',
                        'reason': 'مطابقة للصف 2',
                      },
                    ),
                    BankPreviewRow(
                      template: '{assignment}',
                      row: {
                        'invoice': {'number': 'PART-100'},
                        'reason': 'Restbetrag',
                      },
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      );
      expect(find.text('3 · 80.00 · مطابقة للصف 2'), findsOneWidget);
      expect(find.text('PART-100\nRestbetrag'), findsOneWidget);
      expect(tester.takeException(), isNull);
    }
  });
}
