import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/club_inventory_qr_scanner_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
    'camera denial explains access, hardware errors allow retry only',
    (tester) async {
      var retries = 0;
      for (final denied in [true, false]) {
        await tester.pumpWidget(
          AirmiusScope(
            language: AirmiusLanguage.de,
            setLanguage: (_) {},
            child: MaterialApp(
              home: Scaffold(
                body: InventoryCameraError(
                  denied: denied,
                  retry: () => retries++,
                ),
              ),
            ),
          ),
        );
        expect(
          find.text('Einstellungen öffnen'),
          denied ? findsOneWidget : findsNothing,
        );
        expect(
          find.textContaining('Zugriff auf die Kamera'),
          denied ? findsOneWidget : findsNothing,
        );
        expect(
          find.text('Kamera konnte nicht geöffnet werden.'),
          denied ? findsNothing : findsOneWidget,
        );
        await tester.tap(find.text('Erneut versuchen'));
        await tester.pump();
        expect(retries, denied ? 1 : 2);
      }
    },
  );

  test('inventory scanner accepts the signed Airmius payload format', () {
    expect(
      isAirmiusInventoryQrPayload(
        'airmius-inventory:eyJ2IjoxLCJjIjoxLCJpIjoyLCJuIjoidGVzdCJ9',
      ),
      isTrue,
    );
  });

  test('inventory scanner distinguishes unrelated and malformed codes', () {
    expect(
      isAirmiusInventoryQrPayload('550e8400-e29b-41d4-a716-446655440000'),
      isFalse,
    );
    expect(isAirmiusInventoryQrPayload('4006381333931'), isFalse);
    expect(isAirmiusInventoryQrPayload('https://example.org/item/1'), isFalse);
    expect(isAirmiusInventoryQrPayload('airmius-inventory:short'), isFalse);
    expect(isAirmiusInventoryQrPayload(''), isFalse);
  });
}
