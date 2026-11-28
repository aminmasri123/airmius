import 'dart:async';
import 'package:airmius/widgets/commerce_product_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
    'upload updates URL and preview; cancel or failure keeps previous image',
    (tester) async {
      var value = 'https://example.test/old.png';
      var pending = Completer<String?>();
      final busy = <bool>[];
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: CommerceProductImageField(
              value: value,
              onChanged: (v) => value = v,
              onPickImage: () => pending.future,
              onUploading: busy.add,
            ),
          ),
        ),
      );
      await tester.tap(find.text('Bild auswählen'));
      await tester.pump();
      expect(find.text('Bild wird hochgeladen …'), findsOneWidget);
      pending.complete('https://example.test/new.png');
      await tester.pumpAndSettle();
      expect(value, 'https://example.test/new.png');
      expect(
        tester
            .widget<CommerceProductImage>(find.byType(CommerceProductImage))
            .url,
        value,
      );
      expect(busy, [true, false]);

      pending = Completer<String?>();
      await tester.tap(find.text('Bild auswählen'));
      pending.complete(null);
      await tester.pumpAndSettle();
      expect(value, 'https://example.test/new.png');

      pending = Completer<String?>();
      await tester.tap(find.text('Bild auswählen'));
      pending.completeError(StateError('offline'));
      await tester.pumpAndSettle();
      expect(value, 'https://example.test/new.png');
      expect(
        find.textContaining('Bild konnte nicht hochgeladen werden.'),
        findsOneWidget,
      );
      expect(busy, [true, false, true, false, true, false]);
      expect(tester.takeException(), isNull);
    },
  );
}
