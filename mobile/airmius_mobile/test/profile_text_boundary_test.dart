import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store_base.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/edit_form_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _MemoryStore implements AirmiusPreferencesStore {
  final _items = <String, String>{};
  @override
  Future<String?> readString(String key) async => _items[key];
  @override
  Future<void> writeString(String key, String value) async {
    _items[key] = value;
  }
}

class _EditorApi implements AirmiusApiTransport {
  final updates = <AirmiusJson>[];
  bool expired = false;
  final profile = <String, dynamic>{
    'id': 87,
    'email': 'personal@airmius.test',
    'name': 'Nora Test',
    'first_name': 'Nora',
    'last_name': 'Test',
    'role': 'player',
    'gender': 'not_specified',
    'country': 'DE',
    'birth_date': '1991-04-04',
    'profile_visibility': 'private',
    'bio': 'Kurz',
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me/profile') {
      expect(request.method, 'PUT');
      updates.add(request.body!);
      if (expired) {
        return const AirmiusApiResponse(statusCode: 401, body: '{}');
      }
      profile.addAll(request.body!);
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': profile}),
    );
  }
}

Future<void> _tap(WidgetTester tester, String label) async {
  final item = find.text(label);
  await tester.pumpAndSettle();
  await tester.ensureVisible(item);
  await tester.pumpAndSettle();
  await tester.tap(item);
  await tester.pumpAndSettle();
}

Future<AirmiusAuthState> _open(WidgetTester tester, _EditorApi api) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.view.resetPhysicalSize);
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: api,
    tokenStore: AirmiusMemoryTokenStore(),
    pushDeviceStore: _MemoryStore(),
  );
  addTearDown(container.authState.dispose);
  await container.authState.signInWithToken(token: 'local');
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          locale: const Locale('de'),
          supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: () => Navigator.push(
                  context,
                  MaterialPageRoute<void>(
                    builder: (_) => const EditFormScreen(
                      title: 'Profil',
                      subtitle: 'Kontodaten',
                      mode: EditFormMode.profile,
                    ),
                  ),
                ),
                child: const Text('Öffnen'),
              ),
            ),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  await _tap(tester, 'Öffnen');
  return container.authState;
}

Finder _field(String label) => find.byWidgetPredicate(
  (widget) => widget is TextField && widget.decoration?.labelText == label,
);

void main() {
  testWidgets(
    'T35-12 personal profile protects Back and explicit cancellation',
    (tester) async {
      final api = _EditorApi();
      await _open(tester, api);
      final first = _field('Vorname');
      await tester.enterText(first, 'Änderung 🏃');
      await tester.pumpAndSettle();
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      await _tap(tester, 'Weiter bearbeiten');
      expect(tester.widget<TextField>(first).controller!.text, 'Änderung 🏃');
      await _tap(tester, 'Abbrechen');
      await _tap(tester, 'Verwerfen');
      expect(api.updates, isEmpty);
      await _tap(tester, 'Öffnen');
      expect(tester.widget<TextField>(first).controller!.text, 'Nora');
      await _tap(tester, 'Abbrechen');
      expect(find.text('Öffnen'), findsOneWidget);
      expect(api.updates, isEmpty);
    },
  );

  testWidgets(
    'T34-08 T35-01 T35-02 profile boundaries and Unicode survive reopening',
    (tester) async {
      final api = _EditorApi();
      final auth = await _open(tester, api);
      final first = _field('Vorname');
      final last = _field('Nachname');
      final bio = _field('Biografie');
      await tester.enterText(first, ' \u00a0\u200b\u200d');
      await _tap(tester, 'Speichern');
      expect(api.updates, isEmpty);
      expect(find.textContaining('Bitte Vorname'), findsOneWidget);
      final name = 'Zoë${'ö' * 117}';
      const prefix = 'A & B <U18> 🏅';
      final text = prefix + 'é' * (1000 - prefix.runes.length);
      await tester.enterText(first, '${name}X');
      await tester.enterText(last, 'É');
      await tester.enterText(bio, '${text}X');
      await _tap(tester, 'Speichern');
      expect(api.updates, isEmpty);
      expect(find.textContaining('120'), findsOneWidget);
      await tester.enterText(first, '\u200b$name\u00a0');
      await tester.enterText(last, '${name}X');
      await _tap(tester, 'Speichern');
      expect(api.updates, isEmpty);
      expect(find.textContaining('Nachname“'), findsOneWidget);
      await tester.enterText(last, 'É');
      await _tap(tester, 'Speichern');
      expect(api.updates, isEmpty);
      expect(find.textContaining('1000'), findsOneWidget);
      await tester.enterText(bio, text);
      await _tap(tester, 'Speichern');
      final update = api.updates.single;
      expect(update['first_name'], name);
      expect(update['last_name'], 'É');
      expect(update['bio'], text);
      expect(
        update.keys,
        isNot(
          contains(anyOf('role', 'roles', 'owner_id', 'membership_status')),
        ),
      );
      expect(auth.user?.hasRole('player'), isTrue);
      await _tap(tester, 'Öffnen');
      expect(tester.widget<TextField>(first).controller!.text, name);
      expect(tester.widget<TextField>(bio).controller!.text, text);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('T34-09 expired session refuses the second draft', (
    tester,
  ) async {
    final api = _EditorApi();
    final auth = await _open(tester, api);
    await tester.enterText(_field('Biografie'), 'A & B <U18>');
    await _tap(tester, 'Speichern');
    await _tap(tester, 'Öffnen');
    api.expired = true;
    await tester.enterText(_field('Biografie'), 'Zweiter Entwurf');
    await _tap(tester, 'Speichern');
    expect(auth.phase, AirmiusAuthPhase.expired);
    expect(api.profile['bio'], 'A & B <U18>');
    expect(find.textContaining('erneut an'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
