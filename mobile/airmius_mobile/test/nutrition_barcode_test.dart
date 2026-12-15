import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/nutrition_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:mobile_scanner/mobile_scanner.dart';

class _DeniedCamera extends MobileScannerPlatform {
  @override
  Stream<BarcodeCapture?> get barcodesStream => const Stream.empty();
  @override
  Stream<TorchState> get torchStateStream => const Stream.empty();
  @override
  Stream<double> get zoomScaleStateStream => const Stream.empty();
  @override
  Future<MobileScannerViewAttributes> start(StartOptions startOptions) async {
    throw const MobileScannerException(
      errorCode: MobileScannerErrorCode.permissionDenied,
    );
  }

  @override
  Future<void> stop() async {}
  @override
  Future<void> dispose() async {}
}

class _Diary implements AirmiusApiTransport {
  final lookups = <String>[];
  final writes = <Map<String, dynamic>>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.query.containsKey('barcode')) {
      lookups.add(request.query['barcode']!);
      if (lookups.last != '4000000000006') {
        return const AirmiusApiResponse(
          statusCode: 404,
          body: '{"message":"Unbekannter Barcode"}',
        );
      }
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'title': 'Milchreis',
            'quantity_label': '50 g',
            'serving_size': '1 Stück (50 g)',
            'calories': 180,
            'protein_g': 6,
            'micronutrients': [
              {
                'key': 'calcium',
                'label': 'Calcium',
                'unit': 'mg',
                'amount': 50,
              },
            ],
          },
        }),
      );
    }
    if (request.method == 'POST' || request.method == 'PATCH') {
      writes.add(request.body!);
      return const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"id":12}}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'selected_date': request.query['date'],
          'catalog': {
            'meal_types': [
              {'key': 'breakfast', 'label': 'Frühstück'},
            ],
            'source_types': [
              {'key': 'barcode', 'label': 'Barcode'},
            ],
          },
          'goal': {},
          'summary': {},
          'meals': [
            if (writes.isNotEmpty)
              {for (final write in writes) ...write, 'id': 12},
          ],
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'camera denial keeps manual lookup usable and preserves a measured product through edit',
    (tester) async {
      final platform = MobileScannerPlatform.instance;
      MobileScannerPlatform.instance = _DeniedCamera();
      addTearDown(() => MobileScannerPlatform.instance = platform);
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final diary = _Diary();
      await tester.pumpWidget(
        AirmiusServicesScope(
          container: AirmiusServiceContainer(
            environment: const AirmiusAppEnvironment(
              apiBaseUrl: 'https://airmius.test',
              enableOfflineQueue: false,
            ),
            transport: diary,
            tokenStore: AirmiusMemoryTokenStore(),
          ),
          child: AirmiusScope(
            language: AirmiusLanguage.de,
            setLanguage: (_) {},
            child: const MaterialApp(home: NutritionCenterScreen()),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder finder) async {
        await tester.ensureVisible(finder);
        await tester.pumpAndSettle();
        await tester.tap(finder);
        await tester.pumpAndSettle();
      }

      await tap(find.byTooltip('Eintrag hinzufügen'));
      await tap(find.text('Barcode nachschlagen'));
      await tap(find.text('Barcode scannen'));
      expect(find.text('Kamera konnte nicht geöffnet werden.'), findsOneWidget);
      await tap(find.text('Barcode-Nummer'));
      final code = find.widgetWithText(TextField, 'Barcode-Nummer');
      await tester.enterText(code, '1-----');
      await tap(find.text('Nachschlagen'));
      expect(
        find.text('Kein gültiger Produktbarcode erkannt.'),
        findsOneWidget,
      );
      expect(diary.lookups, isEmpty);
      await tester.enterText(code, '4000000000013');
      await tap(find.text('Nachschlagen'));
      expect(code, findsOneWidget);
      expect(diary.writes, isEmpty);
      await tester.enterText(code, '4000-000000006');
      await tap(find.text('Nachschlagen'));
      expect(diary.lookups, ['4000000000013', '4000000000006']);
      final amount = find.widgetWithText(TextField, 'Verzehrte Menge');
      expect(tester.widget<TextField>(amount).controller!.text, '50');
      await tester.enterText(amount, '0');
      await tap(find.text('Speichern'));
      expect(diary.writes, isEmpty);
      await tester.enterText(amount, '100');
      final calories = find.widgetWithText(TextField, 'Kalorien (kcal)');
      await tester.enterText(calories, '359');
      // Cursor movement in the amount field must not undo manual corrections.
      tester.widget<TextField>(amount).controller!.selection =
          const TextSelection.collapsed(offset: 1);
      await tester.pumpAndSettle();
      expect(tester.widget<TextField>(calories).controller!.text, '359');
      await tester.enterText(amount, '1e308');
      await tap(find.text('Speichern'));
      expect(diary.writes, isEmpty);
      expect(tester.widget<TextField>(calories).controller!.text, '359');
      await tester.enterText(amount, '100');
      final longTitle = '🍚' * 160;
      await tester.enterText(
        find.widgetWithText(TextField, 'Bezeichnung'),
        longTitle,
      );
      await tap(find.text('Speichern'));
      final product = diary.writes.single;
      expect(product['title'], longTitle);
      expect(product['items'].single['name'], 'Milchreis');
      expect(product['calories'], 360);
      expect(product['protein_g'], 12);
      expect(product['water_ml'], 0);
      expect(product['items'].single['amount'], '100 g');
      expect(product['items'].single['micronutrients'].single['amount'], 100);
      await tap(find.byTooltip('Aktionen für diesen Eintrag'));
      await tap(find.text('Bearbeiten'));
      expect(tester.widget<TextField>(amount).controller!.text, '100');
      await tester.enterText(amount, '25');
      await tap(find.text('Speichern'));
      expect(diary.writes, hasLength(2));
      final correction = diary.writes.last;
      expect(correction['calories'], 90);
      expect(correction['protein_g'], 3);
      expect(correction['items'].single['amount'], '25 g');
      expect(correction['items'].single['micronutrients'].single['amount'], 25);
      await tap(find.byTooltip('Aktionen für diesen Eintrag'));
      await tap(find.text('Bearbeiten'));
      await tester.enterText(amount, ',5');
      await tap(find.text('Speichern'));
      expect(diary.writes.last['items'].single['amount'], '0.5 g');
      await tap(find.byTooltip('Aktionen für diesen Eintrag'));
      await tap(find.text('Bearbeiten'));
      expect(tester.widget<TextField>(amount).controller!.text, '0.5');
    },
  );
}
