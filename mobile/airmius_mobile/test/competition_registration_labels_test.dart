import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/competition_labels.dart';
import 'package:airmius/screens/competition_registration_tile.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const cases = {
    AirmiusLanguage.de: [
      'Bestätigung ausstehend',
      'Lizenz gültig',
      'Startgeld',
    ],
    AirmiusLanguage.en: [
      'Awaiting confirmation',
      'License valid',
      'before confirmation',
    ],
    AirmiusLanguage.fr: [
      'En attente de confirmation',
      'Licence valide',
      'avant la confirmation',
    ],
    AirmiusLanguage.ar: [
      'بانتظار التأكيد',
      'الترخيص صالح',
      'قبل تأكيد التسجيل',
    ],
  };
  for (final lang in AirmiusLanguage.values) {
    test('Complete competition status labels in ${lang.name}', () {
      for (final key in [
        'draft',
        'nominated',
        'pending_confirmation',
        'confirmed',
        'rejected',
        'withdrawn',
        'license_unchecked',
        'license_valid',
        'license_invalid',
        'planned',
        'open',
        'closed',
        'completed',
        'cancelled',
      ]) {
        final label = competitionLabel(lang, key);
        expect(
          label,
          isNot(
            anyOf(
              key,
              competitionLabel(lang, 'unknown'),
              competitionLabel(lang, 'license_unknown'),
            ),
          ),
        );
        if (lang != AirmiusLanguage.en) {
          expect(label, isNot(competitionLabel(AirmiusLanguage.en, key)));
        }
      }
    });
    testWidgets('Localized registration and hidden fields in ${lang.name}', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(320, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      var replies = 0;
      Future<void> render(
        Map<String, dynamic> fields, {
        bool hint = false,
      }) async {
        await tester.pumpWidget(
          AirmiusScope(
            language: lang,
            setLanguage: (_) {},
            child: MaterialApp(
              home: Scaffold(
                body: Directionality(
                  textDirection: lang.isRtl
                      ? TextDirection.rtl
                      : TextDirection.ltr,
                  child: MediaQuery(
                    data: const MediaQueryData(
                      textScaler: TextScaler.linear(1.6),
                    ),
                    child: ListView(
                      children: [
                        CompetitionRegistrationTile(
                          row: {
                            'id': 5,
                            'status': 'pending_confirmation',
                            ...fields,
                          },
                          showFeeHint: hint,
                          onAccept: () => replies++,
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
      }

      await render({
        'license_status': 'valid',
        'start_fee_cents': 500,
      }, hint: true);
      for (final text in cases[lang]!) {
        expect(find.textContaining(text), findsOneWidget);
      }
      expect(find.textContaining('pending_confirmation'), findsNothing);
      await render({'license_status': '  ', 'start_fee_cents': 0});
      expect(find.textContaining('0 ·'), findsNothing);
      expect(
        find.textContaining(competitionLabel(lang, 'feeDue')),
        findsNothing,
      );
      await render({});
      expect(tester.widget<ListTile>(find.byType(ListTile)).subtitle, isNull);
      expect(find.byType(OutlinedButton), findsNothing);
      await render({'my_nomination_accepted': false});
      await tester.tap(find.byType(OutlinedButton));
      expect(replies, 1);
      await render({'my_nomination_accepted': true});
      expect(find.byType(OutlinedButton), findsNothing);
      expect(
        find.text(
          nominationText(tester.element(find.byType(ListTile)), 'accepted'),
        ),
        findsOneWidget,
      );
      await render({'accepted_count': 1});
      expect(find.textContaining('· 1'), findsOneWidget);
      await render({'status': 'confirmed', 'my_nomination_accepted': false});
      expect(find.byType(OutlinedButton), findsNothing);
      await render({'license_status': 'future_value'});
      expect(
        find.text(competitionLabel(lang, 'license_unknown')),
        findsOneWidget,
      );
    });
  }
}
