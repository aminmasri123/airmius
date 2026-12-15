import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/challenges_screen.dart';
import 'package:airmius/screens/training_plans_logs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _Local implements AirmiusApiTransport {
  final writes = <AirmiusApiRequest>[];
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: this,
    tokenStore: AirmiusMemoryTokenStore(),
  );

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') writes.add(request);
    return AirmiusApiResponse(
      statusCode: 200,
      body: request.path.contains('route-options')
          ? '{"data":{"teams":[],"routes":[],"tracks":[]}}'
          : '{"data":[]}',
    );
  }
}

Future<void> _launch(WidgetTester tester, _Local api, Widget screen) async {
  tester.view.physicalSize = const Size(360, 740);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(api.services.authState.dispose);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: MaterialApp(
          locale: const Locale('de'),
          supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: Scaffold(
            body: Builder(
              builder: (context) => TextButton(
                onPressed: () => Navigator.push(
                  context,
                  MaterialPageRoute<void>(builder: (_) => screen),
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
  await _tap(tester, find.text('Öffnen'));
}

Future<void> _tap(WidgetTester tester, Finder target) async {
  await tester.ensureVisible(target);
  await tester.pumpAndSettle();
  await tester.tap(target);
  await tester.pumpAndSettle();
}

Future<void> _systemBack(WidgetTester tester) async {
  await tester.binding.handlePopRoute();
  await tester.pumpAndSettle();
}

Finder _field(String label) => find.byWidgetPredicate(
  (widget) => widget is TextField && widget.decoration?.labelText == label,
);

void main() {
  testWidgets('Challenge draft survives system Back until explicit discard', (
    tester,
  ) async {
    final api = _Local();
    await _launch(
      tester,
      api,
      ChallengeCreateScreen(
        client: api.services.clientForSession(null),
        meta: const {},
        initialChallenge: const {
          'id': 42,
          'title': 'Ursprung',
          'unit': 'km',
          'status': 'draft',
        },
      ),
    );
    final title = _field('Titel');
    await tester.enterText(title, 'Été München 🏃');
    await tester.pumpAndSettle();
    await _systemBack(tester);
    await _tap(tester, find.text('Weiter bearbeiten'));
    expect(tester.widget<TextField>(title).controller!.text, 'Été München 🏃');
    await _tap(tester, find.byType(BackButton));
    await _tap(tester, find.text('Verwerfen'));
    expect(api.writes, isEmpty);
    await _tap(tester, find.text('Öffnen'));
    expect(tester.widget<TextField>(title).controller!.text, 'Ursprung');
    await tester.enterText(title, 'Anderer Text');
    await tester.enterText(title, 'Ursprung');
    await tester.pumpAndSettle();
    await _systemBack(tester);
    expect(find.text('Öffnen'), findsOneWidget);
    expect(api.writes, isEmpty);
  });

  testWidgets(
    'Training log can cancel discard, then close and reopen without a write',
    (tester) async {
      final api = _Local();
      await _launch(
        tester,
        api,
        const TrainingPlansLogsScreen(
          initialTab: 1,
          createLogOnOpen: true,
          initialLogTitle: 'Vorgabe',
        ),
      );
      final title = _field('Titel der Einheit');
      await tester.enterText(title, 'Änderung 🏃');
      await tester.pumpAndSettle();
      await _tap(tester, find.byTooltip('Abbrechen'));
      await _tap(tester, find.text('Weiter bearbeiten'));
      expect(tester.widget<TextField>(title).controller!.text, 'Änderung 🏃');
      await _systemBack(tester);
      await _tap(tester, find.text('Verwerfen'));
      expect(title, findsNothing);
      expect(api.writes, isEmpty);
      await _tap(tester, find.byType(FloatingActionButton));
      expect(tester.widget<TextField>(title).controller!.text, 'Vorgabe');
      await _tap(tester, find.text('Abbrechen'));
      expect(title, findsNothing);
      expect(api.writes, isEmpty);
    },
  );
}
