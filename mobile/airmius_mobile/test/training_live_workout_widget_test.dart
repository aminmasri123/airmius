import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/core/airmius_preferences_store_stub.dart';
import 'package:airmius/core/airmius_training_draft_store.dart';
import 'package:airmius/screens/training_plans_logs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('Arabic training with large text fits a narrow screen', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(320, 680));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.ar,
        setLanguage: (_) {},
        child: MaterialApp(
          home: Directionality(
            textDirection: TextDirection.rtl,
            child: MediaQuery(
              data: const MediaQueryData(
                size: Size(320, 680),
                textScaler: TextScaler.linear(1.25),
              ),
              child: buildTrainingLiveWorkoutPreview(),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    await tester.tap(find.byIcon(Icons.check).last);
    await tester.pumpAndSettle();
    expect(find.byIcon(Icons.hourglass_bottom_outlined), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('weight, pause, recovery, swap and retry preserve actual sets', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(360, 760));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    var now = DateTime.now();
    final store = AirmiusTrainingDraftStore(
      store: AirmiusMemoryPreferencesStore(),
    );
    final requests = <String>[];
    final bodies = <Map<String, dynamic>>[];
    Future<void> start() async {
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: MaterialApp(
            home: buildTrainingLiveWorkoutPreview(
              store: store,
              now: () => now,
              submit: (payload, key) async {
                requests.add(key);
                bodies.add(payload);
                throw StateError('offline');
              },
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
    }

    Future<void> tap(Finder finder) async {
      await tester.ensureVisible(finder);
      await tester.tap(finder);
      await tester.pumpAndSettle();
    }

    await start();
    await tap(find.byTooltip('kg +'));
    await tap(find.byTooltip('Wdh. −'));
    await tap(find.text('Satz abschließen'));
    expect(find.text('382.50 kg'), findsOneWidget);
    await tap(find.byTooltip('30 Sekunden hinzufügen'));
    await tester.pump(const Duration(seconds: 1));
    await tester.pumpWidget(const SizedBox());
    now = now.add(const Duration(seconds: 95));
    await start();
    expect(find.text('00:25'), findsOneWidget);
    now = now.add(const Duration(seconds: 26));
    await tester.pump(const Duration(seconds: 1));
    expect(find.text('Pause beenden'), findsNothing);
    await tap(find.byTooltip('Offene Sätze ersetzen'));
    await tap(find.text('Bankdrücken'));
    expect(find.text('382.50 kg'), findsOneWidget);
    await tap(find.text('Satz abschließen'));
    await tap(find.byTooltip('Training abschließen'));
    await tap(find.text('Abschluss speichern'));
    expect(requests, hasLength(1));
    await tap(find.text('Erneut senden'));
    expect(requests.last, requests.first);
    expect(bodies.last, bodies.first);
    final entries = bodies.first['entries'] as List;
    expect(entries, hasLength(2));
    expect(entries.first['title'], 'Kniebeuge');
    expect(entries.first['weight_kg'], 42.5);
    expect(entries.last['substituted_for'], 'squat');
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
    await start();
    expect(requests, hasLength(3));
    expect(requests.last, requests.first);
    expect(bodies.last, bodies.first);
    now = now.add(const Duration(hours: 24));
    await tap(find.text('Erneut senden'));
    expect(requests, hasLength(3));
    await tester.pumpWidget(const SizedBox());
    now = now.subtract(const Duration(hours: 24));
    final draft = await store.read(userId: -731, planItemId: -731);
    for (final field in ['first_attempt', 'request_key']) {
      await store.write(
        userId: -731,
        planItemId: -731,
        payload: {...draft!, field: null},
      );
      await start();
      expect(requests, hasLength(3));
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    }
  });

  testWidgets('live workout fits a phone viewport without layout errors', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));

    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: MaterialApp(
          theme: AirmiusTheme.dark(AirmiusThemePalette.dark),
          home: RepaintBoundary(
            key: const Key('live-workout-preview'),
            child: buildTrainingLiveWorkoutPreview(),
          ),
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Ganzkörper Kraft'), findsOneWidget);
    expect(find.text('Kniebeuge'), findsOneWidget);
    expect(find.text('Satz 1'), findsOneWidget);
    expect(find.text('Satz abschließen'), findsOneWidget);
    expect(tester.takeException(), isNull);

    await expectLater(
      find.byKey(const Key('live-workout-preview')),
      matchesGoldenFile('goldens/live_workout_phone.png'),
    );
  });
}
