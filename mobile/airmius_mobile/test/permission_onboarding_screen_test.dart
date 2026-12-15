import 'dart:async';

import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/permission_onboarding_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:permission_handler/permission_handler.dart';

void main() {
  const channel = MethodChannel('flutter.baseflow.com/permissions/methods');
  late Map<int, int> statuses;
  late List<int> requested;
  late int settingsOpened;
  late int completed;
  Completer<void>? pending;

  Future<void> start(WidgetTester tester) async {
    statuses = {
      Permission.notification.value: PermissionStatus.granted.index,
      Permission.camera.value: PermissionStatus.permanentlyDenied.index,
      Permission.locationWhenInUse.value: PermissionStatus.denied.index,
    };
    requested = [];
    settingsOpened = 0;
    completed = 0;
    pending = null;
    final messenger = tester.binding.defaultBinaryMessenger;
    messenger.setMockMethodCallHandler(channel, (call) async {
      switch (call.method) {
        case 'checkPermissionStatus':
          return statuses[call.arguments]!;
        case 'openAppSettings':
          settingsOpened++;
          return true;
        case 'requestPermissions':
          final key = (call.arguments as List).single as int;
          requested.add(key);
          await pending?.future;
          return {key: statuses[key]!};
        default:
          throw UnsupportedError(call.method);
      }
    });
    addTearDown(() => messenger.setMockMethodCallHandler(channel, null));
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: MaterialApp(
          home: PermissionOnboardingScreen(
            onComplete: () async {
              completed++;
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  Future<void> press(WidgetTester tester, String label) async {
    final finder = find.text(label);
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  testWidgets('camera grant and later revocation refresh on resume', (
    tester,
  ) async {
    await start(tester);
    expect(find.text('Zugelassen'), findsOneWidget);
    await press(tester, 'Einstellungen öffnen');
    expect(settingsOpened, 1);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    statuses[Permission.camera.value] = PermissionStatus.granted.index;
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(find.text('Zugelassen'), findsNWidgets(2));
    expect(find.text('Einstellungen öffnen'), findsNothing);
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
    statuses[Permission.camera.value] =
        PermissionStatus.permanentlyDenied.index;
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pumpAndSettle();
    expect(find.text('Einstellungen öffnen'), findsOneWidget);
    expect(requested, isEmpty);
    expect(settingsOpened, 1);
  });

  testWidgets(
    'pending location request prevents overlapping actions and allows skipping after denial',
    (tester) async {
      await start(tester);
      pending = Completer<void>();
      await press(tester, 'Zulassen');
      await press(tester, 'Zulassen');
      await press(tester, 'Einstellungen öffnen');
      await press(tester, 'Später / Weiter zur Anmeldung');
      pending!.complete();
      await tester.pumpAndSettle();
      expect(requested, [Permission.locationWhenInUse.value]);
      expect(settingsOpened, 0);
      expect(completed, 0);
      await press(tester, 'Später / Weiter zur Anmeldung');
      expect(completed, 1);
    },
  );

  testWidgets('platform error leaves the user free to retry or continue', (
    tester,
  ) async {
    await start(tester);
    pending = Completer<void>();
    await press(tester, 'Zulassen');
    pending!.completeError(PlatformException(code: 'permission_busy'));
    await tester.pumpAndSettle();
    expect(find.text('Die Aktion ist fehlgeschlagen.'), findsOneWidget);
    pending = null;
    await press(tester, 'Zulassen');
    expect(requested, [
      Permission.locationWhenInUse.value,
      Permission.locationWhenInUse.value,
    ]);
    await press(tester, 'Später / Weiter zur Anmeldung');
    expect(completed, 1);
  });

  testWidgets(
    'request all skips already granted and permanently denied permissions',
    (tester) async {
      await start(tester);
      await press(tester, 'Berechtigungen jetzt anfragen');
      expect(requested, [Permission.locationWhenInUse.value]);
      expect(settingsOpened, 0);
      expect(find.text('Zulassen'), findsOneWidget);
      expect(find.text('Einstellungen öffnen'), findsOneWidget);
    },
  );
}
