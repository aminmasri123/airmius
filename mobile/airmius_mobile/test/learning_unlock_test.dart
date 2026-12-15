import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/lesson_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final language in AirmiusLanguage.values) {
    testWidgets(
      'locked lesson shows optional local release time in ${language.name}',
      (tester) async {
        const stamp = '2026-03-30T00:15:00+05:00';
        final local = DateTime.parse(stamp).toLocal();
        final locked = switch (language) {
          AirmiusLanguage.de => 'Noch gesperrt',
          AirmiusLanguage.en => 'Still locked',
          AirmiusLanguage.fr => 'Encore verrouillée',
          AirmiusLanguage.ar => 'ما زال مقفلاً',
        };
        await tester.pumpWidget(
          AirmiusScope(
            language: language,
            setLanguage: (_) {},
            child: MaterialApp(
              locale: language.locale,
              supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
              localizationsDelegates: GlobalMaterialLocalizations.delegates,
              home: Scaffold(
                body: Builder(
                  builder: (context) => Column(
                    children: [
                      for (final value in [stamp, null, '', 'invalid'])
                        Text(
                          learningLessonLockLabel(context, {
                            'locked': true,
                            'available_at': value,
                          }),
                        ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        final context = tester.element(find.byType(Column).last);
        final material = MaterialLocalizations.of(context);
        final day = material.formatShortDate(local);
        final clock = material.formatTimeOfDay(
          TimeOfDay.fromDateTime(local),
          alwaysUse24HourFormat: MediaQuery.alwaysUse24HourFormatOf(context),
        );
        expect(find.text('$locked · $day $clock'), findsOneWidget);
        expect(find.text(locked), findsNWidgets(3));
        expect(
          Directionality.of(context),
          language.isRtl ? TextDirection.rtl : TextDirection.ltr,
        );
        expect(tester.takeException(), isNull);
      },
    );
  }
}
