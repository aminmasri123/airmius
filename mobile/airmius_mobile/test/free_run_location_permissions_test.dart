import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_free_run_draft_store.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_device_registry.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/free_run_screen.dart';
import 'package:airmius/widgets/assisted_sport_location.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

class _Local implements AirmiusApiTransport, AirmiusPreferencesStore {
  final values = <String, String>{
    AirmiusPushDeviceRegistry.optInStorageKey: 'false',
  };
  final writes = <AirmiusApiRequest>[];
  @override
  Future<String?> readString(String key) async => values[key];
  @override
  Future<void> writeString(String key, String value) async {
    values[key] = value;
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET' &&
        request.path.startsWith('/api/v1/sport-tracks')) {
      writes.add(request);
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {'id': 41, 'email_verified': true, 'role': 'player'},
      }),
    );
  }
}

class _Location implements FreeRunLocationSource, FreeRunLocationProbe {
  Completer<void>? hold;
  @override
  Future<FreeRunLocationState> inspect() async => state;
  final stream = StreamController<FreeRunLocationSample>.broadcast(sync: true);
  var state = FreeRunLocationState.ready;
  double accuracy = 8;
  int requests = 0;
  int locations = 0;
  int background = 0;
  @override
  bool get supportsBackgroundTracking => true;
  @override
  Future<FreeRunLocationState> prepare() async {
    requests++;
    return state;
  }

  @override
  Future<void> prepareBackgroundTracking() async {
    background++;
  }

  @override
  Future<FreeRunLocationSample> current() async {
    locations++;
    await hold?.future;
    return FreeRunLocationSample(
      latitude: 45.678,
      longitude: 12.345,
      recordedAt: DateTime.utc(2026, 12, 15),
      accuracyMeters: accuracy,
    );
  }

  @override
  Stream<FreeRunLocationSample> watch({
    required String notificationTitle,
    required String notificationText,
    required String notificationChannelName,
  }) => stream.stream;
  @override
  Future<bool> openAppSettings() async => true;
  @override
  Future<bool> openLocationSettings() async => true;
}

Future<_Local> _mount(
  WidgetTester tester,
  _Location source, {
  double width = 360,
}) async {
  tester.view.physicalSize = Size(width, 800);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  addTearDown(source.stream.close);
  final transport = _Local();
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'http://127.0.0.1:44941',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: AirmiusMemoryTokenStore(),
    pushDeviceStore: transport,
  );
  await services.authState.signInWithToken(token: 'synthetic-41');
  await tester.pumpWidget(
    AirmiusServicesScope(
      container: services,
      child: AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: MaterialApp(
          home: FreeRunScreen(
            showMapTiles: false,
            locationSource: source,
            draftStore: AirmiusFreeRunDraftStore(store: transport),
          ),
        ),
      ),
    ),
  );
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 450));
  await _tap(tester, 'GPS aktivieren');
  return transport;
}

Future<void> _tap(WidgetTester tester, String text) async {
  final target = find.text(text).first;
  await tester.ensureVisible(target);
  await tester.tap(target);
  await tester.pumpAndSettle();
}

Future<void> _restore(WidgetTester tester) async {
  for (final state in [
    AppLifecycleState.inactive,
    AppLifecycleState.hidden,
    AppLifecycleState.paused,
    AppLifecycleState.hidden,
    AppLifecycleState.inactive,
    AppLifecycleState.resumed,
  ]) {
    tester.binding.handleAppLifecycleStateChanged(state);
  }
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('T35-15 manual coordinates supersede failed and late GPS', (
    tester,
  ) async {
    const channel = MethodChannel('flutter.baseflow.com/geolocator');
    final messenger = tester.binding.defaultBinaryMessenger;
    final latitude = TextEditingController(),
        longitude = TextEditingController();
    addTearDown(latitude.dispose);
    addTearDown(longitude.dispose);
    addTearDown(() => messenger.setMockMethodCallHandler(channel, null));
    var enabled = false;
    final position = Completer<Map<String, dynamic>>();
    var requested = false;
    messenger.setMockMethodCallHandler(channel, (call) async {
      if (call.method == 'isLocationServiceEnabled') return enabled;
      if (call.method == 'checkPermission') return 2;
      if (call.method == 'getCurrentPosition') {
        requested = true;
        return position.future;
      }
      return null;
    });
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: MaterialApp(
          home: Scaffold(
            body: SingleChildScrollView(
              child: AssistedSportLocation(
                title: 'Treffpunkt',
                latitude: latitude,
                longitude: longitude,
              ),
            ),
          ),
        ),
      ),
    );
    const locate = 'Meinen aktuellen Standort verwenden';
    await _tap(tester, locate);
    expect(find.text('Standort einschalten'), findsOneWidget);
    await _tap(tester, 'Koordinaten manuell (optional)');
    await tester.enterText(find.byType(TextField).first, '45.678');
    await tester.enterText(find.byType(TextField).last, '12.345');
    await tester.pumpAndSettle();
    expect(find.textContaining('Ort ausgewählt'), findsOneWidget);
    expect(find.text('Standort einschalten'), findsNothing);
    enabled = true;
    await _tap(tester, locate);
    expect(requested, isTrue);
    await tester.enterText(find.byType(TextField).last, '12.346');
    position.complete({
      'latitude': 40.0,
      'longitude': 10.0,
      'timestamp': DateTime.utc(2026, 12, 15).millisecondsSinceEpoch,
    });
    await tester.pumpAndSettle();
    expect(latitude.text, '45.678');
    expect(longitude.text, '12.346');
    expect(find.text('Standort einschalten'), findsNothing);
  });
  testWidgets('T35-15 an answer after revocation cannot start a track', (
    tester,
  ) async {
    final source = _Location();
    final api = await _mount(tester, source);
    source.hold = Completer<void>();
    await tester.tap(find.text('Lauf starten'));
    await tester.pump();
    expect(source.locations, 2);
    source.state = FreeRunLocationState.permissionDenied;
    source.hold!.complete();
    await tester.pumpAndSettle();
    expect(api.writes, isEmpty);
    expect(find.text('GPS erneut prüfen'), findsOneWidget);
  });
  testWidgets(
    'T35-15 disabled service on return removes ready state and marker',
    (tester) async {
      final source = _Location();
      final api = await _mount(tester, source);
      expect(find.text('GPS bereit'), findsOneWidget);
      source.state = FreeRunLocationState.serviceDisabled;
      await _restore(tester);
      expect(find.text('GPS bereit'), findsNothing);
      expect(find.text('Lauf starten'), findsNothing);
      expect(find.text('Standort einschalten'), findsOneWidget);
      expect(
        tester
            .widget<FloatingActionButton>(find.byType(FloatingActionButton))
            .onPressed,
        isNull,
      );
      expect(api.writes, isEmpty);
    },
  );
  testWidgets('T35-15 inaccurate first fix cannot create a route', (
    tester,
  ) async {
    final source = _Location();
    final api = await _mount(tester, source);
    source.accuracy = 1200;
    await _tap(tester, 'Lauf starten');
    expect(api.writes, isEmpty);
    expect(find.text('Schwaches GPS-Signal'), findsWidgets);
    expect(find.text('GPS erneut prüfen'), findsOneWidget);
  });
  testWidgets('T35-15 paused run cannot resume after revocation', (
    tester,
  ) async {
    final source = _Location();
    final api = await _mount(tester, source, width: 768);
    await _tap(tester, 'Lauf starten');
    await _tap(tester, 'Pause');
    await tester.runAsync(() => Future<void>.delayed(Duration.zero));
    await tester.pumpAndSettle();
    source.state = FreeRunLocationState.permissionDenied;
    await _tap(tester, 'Fortsetzen');
    expect(api.writes.map((request) => request.body?['status']), [
      'recording',
      'paused',
    ]);
    expect(find.text('GPS erneut prüfen'), findsOneWidget);
    expect(source.stream.hasListener, isFalse);
  });

  testWidgets(
    'T35-15 reduced permission has an alternative and recovers without prompting',
    (tester) async {
      final source = _Location()..state = FreeRunLocationState.reducedAccuracy;
      final api = await _mount(tester, source, width: 1440);
      expect(find.text('Nur ungefährer Standort'), findsOneWidget);
      expect(find.textContaining('manuell eintragen'), findsOneWidget);
      expect(find.text('Lauf starten'), findsNothing);
      expect(source.locations, 0);
      expect(source.background, 0);
      await _tap(tester, 'App-Einstellungen öffnen');
      source.state = FreeRunLocationState.ready;
      await _restore(tester);
      expect(find.text('GPS bereit'), findsOneWidget);
      expect(source.requests, 1);
      expect(api.writes, isEmpty);
    },
  );

  testWidgets('T35-15 losing access during a run pauses and stops listening', (
    tester,
  ) async {
    final source = _Location();
    final api = await _mount(tester, source);
    await _tap(tester, 'Lauf starten');
    expect(source.stream.hasListener, isTrue);
    source.state = FreeRunLocationState.serviceDisabled;
    await _restore(tester);
    await tester.runAsync(() => Future<void>.delayed(Duration.zero));
    await tester.pumpAndSettle();
    expect(source.stream.hasListener, isFalse);
    expect(find.text('Lauf pausiert'), findsOneWidget);
    expect(find.text('Standort einschalten'), findsOneWidget);
    expect(api.writes.map((request) => request.body?['status']), [
      'recording',
      'paused',
    ]);
    source.state = FreeRunLocationState.ready;
    await _restore(tester);
    expect(find.text('Lauf pausiert'), findsOneWidget);
    expect(source.stream.hasListener, isFalse);
    expect(source.requests, 1);
    await _tap(tester, 'Fortsetzen');
    expect(source.stream.hasListener, isTrue);
    expect(api.writes.map((request) => request.body?['status']), [
      'recording',
      'paused',
      'recording',
    ]);
  });
}
