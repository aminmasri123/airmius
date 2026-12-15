import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/privacy_withdraw_dialog.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
    'Arabic withdrawal can be cancelled and confirmed at large scale',
    (tester) async {
      tester.view.physicalSize = const Size(360, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      bool? result;
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.ar,
          setLanguage: (_) {},
          child: MaterialApp(
            builder: (context, child) => Directionality(
              textDirection: TextDirection.rtl,
              child: MediaQuery(
                data: MediaQuery.of(
                  context,
                ).copyWith(textScaler: TextScaler.linear(1.6)),
                child: child!,
              ),
            ),
            home: Scaffold(
              body: Builder(
                builder: (context) => TextButton(
                  onPressed: () async {
                    result = await showPrivacyWithdrawDialog(context);
                  },
                  child: const Text('open'),
                ),
              ),
            ),
          ),
        ),
      );
      for (final confirm in [false, true]) {
        await tester.tap(find.text('open'));
        await tester.pumpAndSettle();
        expect(find.textContaining('للتوظيف'), findsOneWidget);
        await tester.tap(find.byType(confirm ? FilledButton : TextButton).last);
        await tester.pumpAndSettle();
        expect(result, confirm);
        expect(tester.takeException(), isNull);
      }
    },
  );
}
