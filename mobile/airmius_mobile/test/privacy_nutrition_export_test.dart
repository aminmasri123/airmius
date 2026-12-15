import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_device_registry.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/privacy_consent_center_screen.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Picker extends FilePicker {
  final files = <AirmiusJson>[];
  Completer<String?>? pending;
  bool unsupported = false;

  @override
  Future<String?> saveFile({
    String? dialogTitle,
    String? fileName,
    String? initialDirectory,
    FileType type = FileType.any,
    List<String>? allowedExtensions,
    Uint8List? bytes,
    bool lockParentWindow = false,
  }) async {
    files.add(jsonDecode(utf8.decode(bytes!)) as AirmiusJson);
    if (unsupported) throw UnsupportedError('No picker');
    return pending?.future;
  }
}

class _NoPush implements AirmiusPreferencesStore, AirmiusPushTokenProvider {
  @override
  Future<String?> readString(String key) async =>
      key == AirmiusPushDeviceRegistry.optInStorageKey ? 'false' : null;
  @override
  Future<void> writeString(String key, String value) async {}
  @override
  Future<AirmiusPushToken?> currentToken() async => null;
  @override
  Future<AirmiusPushToken?> requestToken() async => null;
}

class _Center implements AirmiusApiTransport {
  _Center(this.tester);
  final WidgetTester tester;
  final queries = <Map<String, String>>[];
  final picker = _Picker();
  bool reject = false;
  final choice = find.text('Ernährungstagebuch einbeziehen');
  final action = find.text('Datenauskunft exportieren');
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://airmius.test',
      enableOfflineQueue: false,
    ),
    transport: this,
    tokenStore: AirmiusMemoryTokenStore(),
    pushDeviceStore: _NoPush(),
    pushTokenProvider: _NoPush(),
  );
  AirmiusAuthState get auth => services.authState;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/privacy/export') {
      queries.add(request.query);
      if (reject) {
        return const AirmiusApiResponse(
          statusCode: 422,
          body: '{"message":"Testfehler"}',
        );
      }
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'account': {'id': 1},
            if (request.query['include_nutrition'] == '1')
              'nutrition': {
                'entries': [
                  {'title': 'Püree 🍋'},
                ],
              },
          },
        }),
      );
    }
    return const AirmiusApiResponse(
      statusCode: 200,
      body: '{"data":{"id":1,"name":"QA","user":{"id":1,"name":"QA"}}}',
    );
  }

  Future<void> start() async {
    FilePicker.platform = picker;
    await tester.binding.setSurfaceSize(const Size(390, 844));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await auth.signInWithToken(token: 'synthetic-first');
    expect(auth.session?.token, 'synthetic-first');
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: services,
          child: const MaterialApp(home: PrivacyConsentCenterScreen()),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  bool get checked => tester
      .widget<CheckboxListTile>(
        find.widgetWithText(CheckboxListTile, 'Ernährungstagebuch einbeziehen'),
      )
      .value!;
  Future<void> tap(Finder finder) async {
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }
}

class _LoopbackHttp extends HttpOverrides {}

void main() {
  final seed = Platform.environment['QA_NUTRITION_R37'];
  if (seed != null) {
    test(
      'T02-07 T35-02 local Laravel exports only the selected account diary',
      () async {
        final fixture = jsonDecode(seed) as AirmiusJson;
        expect(
          fixture['manager'],
          'plans-manager-${fixture['suffix']}@airmius.test',
        );
        const origin = 'http://127.0.0.1:44936';
        AirmiusApiClient client(String key) => AirmiusApiClient(
          transport: const AirmiusHttpTransport(baseUrl: origin),
          baseUrl: origin,
          token: fixture[key] as String,
        );
        await HttpOverrides.runWithHttpOverrides(() async {
          final athlete = client('otherToken');
          final other = client('teamToken');
          final title = "Öl, Crème 🍉 & شاي ${'ü' * 140}";
          const note = 'Heiße Brühe – été 🍋';
          final request = <String, dynamic>{
            'submission_id': 'a' * 32,
            'title': title,
            'notes': note,
            'eaten_on': '2026-03-29',
            'meal_type': 'drink',
            'water_ml': 250,
            'calories': 48,
            'items': [
              {'name': 'Gemüse', 'amount': '15 g'},
            ],
          };
          expect(
            (await athlete.privacyExport())['data'],
            isNot(contains('nutrition')),
          );
          await athlete.createNutritionMeal(request);
          final opted = (await athlete.privacyExport(
            includeNutrition: true,
          ))['data']['nutrition'];
          final row = (opted['entries'] as List).single;
          for (final key in [
            'title',
            'notes',
            'eaten_on',
            'meal_type',
            'water_ml',
            'calories',
            'items',
          ]) {
            expect(row[key], request[key]);
          }
          for (final key in ['submission_id', 'submission_hash', 'user_id']) {
            expect(jsonEncode(opted), isNot(contains(key)));
          }
          expect(
            (await other.privacyExport(
              includeNutrition: true,
            ))['data']['nutrition']['entries'],
            isEmpty,
          );
          expect(
            (await athlete.privacyExport())['data'],
            isNot(contains('nutrition')),
          );
        }, _LoopbackHttp());
      },
    );
  }
  testWidgets(
    'T02-07 cancel in file dialog consumes one opt-in and does not open a preview',
    (tester) async {
      final center = _Center(tester);
      await center.start();
      expect(center.checked, isFalse);
      expect(
        find.textContaining('Mahlzeiten, Getränke und Notizen'),
        findsOneWidget,
      );
      await center.tap(center.action);
      expect(center.queries.single, isEmpty);
      expect(center.picker.files.single.containsKey('nutrition'), isFalse);
      await center.tap(center.choice);
      expect(center.checked, isTrue);
      await center.tap(center.action);
      expect(center.queries.last, {'include_nutrition': '1'});
      expect(
        center.picker.files.last['nutrition']['entries'].single['title'],
        'Püree 🍋',
      );
      expect(find.byType(SelectableText), findsNothing);
      expect(find.text('Der Datenexport wurde gespeichert.'), findsNothing);
      expect(center.checked, isFalse);
      await center.tap(center.action);
      expect(center.queries.last, isEmpty);
      await center.tap(center.choice);
      center.reject = true;
      await center.tap(center.action);
      expect(find.text('Testfehler'), findsOneWidget);
      expect(center.checked, isFalse);
      expect(center.picker.files, hasLength(3));
    },
  );
  testWidgets(
    'T02-07 a new session never inherits a pending nutrition choice',
    (tester) async {
      final center = _Center(tester);
      await center.start();
      await center.tap(center.choice);
      await center.auth.signInWithToken(token: 'synthetic-other');
      await tester.pumpAndSettle();
      expect(center.auth.session?.token, 'synthetic-other');
      expect(center.checked, isFalse);
      await center.tap(center.action);
      expect(center.queries.single, isEmpty);
    },
  );
  testWidgets('T02-07 logout before file picker failure never opens fallback', (
    tester,
  ) async {
    final center = _Center(tester);
    await center.start();
    center.picker.pending = Completer<String?>();
    await center.tap(center.choice);
    await center.tap(center.action);
    expect(center.picker.files, hasLength(1));
    await center.auth.signOut();
    center.picker.pending!.completeError(UnsupportedError('No picker'));
    await tester.pumpAndSettle();
    expect(find.byType(SelectableText), findsNothing);
    expect(find.text('Export kopieren'), findsNothing);
  });
  testWidgets(
    'T02-07 session change closes an open preview including clipboard action',
    (tester) async {
      final center = _Center(tester);
      await center.start();
      center.picker.unsupported = true;
      await center.tap(center.choice);
      await center.tap(center.action);
      expect(find.byType(SelectableText), findsOneWidget);
      await center.auth.signOut();
      await tester.pumpAndSettle();
      expect(find.byType(SelectableText), findsNothing);
      expect(find.text('Export kopieren'), findsNothing);
    },
  );
}
