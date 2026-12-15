import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/challenges_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalOnly implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async =>
      fail('Unexpected HTTP call');
}

class _StaleDraft implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    return const AirmiusApiResponse(
      statusCode: 409,
      body: '{"message":"SQLSTATE"}',
    );
  }
}

void main() {
  for (final editing in [false, true]) {
    testWidgets(
      'Challenge Unicode limits preserve invalid input on ${editing ? "edit" : "create"}',
      (tester) async {
        tester.view.physicalSize = const Size(390, 2600);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetDevicePixelRatio);
        addTearDown(tester.view.resetPhysicalSize);
        final server = _StaleDraft();
        await tester.pumpWidget(
          AirmiusScope(
            language: AirmiusLanguage.en,
            setLanguage: (_) {},
            child: MaterialApp(
              home: ChallengeCreateScreen(
                client: AirmiusApiClient(
                  transport: server,
                  baseUrl: 'https://test.invalid',
                  token: 'test',
                ),
                meta: const {},
                initialChallenge: editing
                    ? const {
                        'id': 42,
                        'edit_version': 'old',
                        'title': 'Long jump',
                        'status': 'draft',
                        'target_value': 1,
                        'unit': 'Steps',
                        'metric': 'steps',
                      }
                    : null,
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        Finder input(String label) => find.byWidgetPredicate(
          (w) => w is TextField && w.decoration?.labelText == label,
        );
        final save = find.text('Save as draft');
        Future<void> submit() async {
          await tester.tap(save);
          await tester.pumpAndSettle();
        }

        await tester.enterText(input('Title'), ' \u00a0\u200b\u200d');
        await submit();
        expect(server.requests, isEmpty);
        final title = '${'é' * 136}Ü🏃e\u0301';
        final description = '🎽' * 3000;
        final unit = '${'Ä' * 23}🏃';
        for (final (label, text) in [
          ('Title', title),
          ('Description', description),
          ('Unit', unit),
        ]) {
          final field = input(label);
          await tester.enterText(field, '${text}Z');
          await submit();
          expect(server.requests, isEmpty);
          final widget = tester.widget<TextField>(field);
          expect(widget.controller!.text, '${text}Z');
          expect(
            widget.decoration!.errorText,
            contains(text.runes.length.toString()),
          );
          await tester.enterText(field, ' $text ');
          await tester.pump();
          expect(tester.widget<TextField>(field).decoration!.errorText, isNull);
        }
        await submit();
        final request = server.requests.single;
        expect(request.method, editing ? 'PUT' : 'POST');
        expect(request.body!['title'], title);
        expect(request.body!['description'], description);
        expect(request.body!['unit'], unit);
      },
    );
  }

  testWidgets('A conflicting challenge update keeps the draft open', (
    tester,
  ) async {
    final server = _StaleDraft();
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.en,
        setLanguage: (_) {},
        child: MaterialApp(
          home: ChallengeCreateScreen(
            client: AirmiusApiClient(
              transport: server,
              baseUrl: 'https://test.invalid',
              token: 'test',
            ),
            meta: const {},
            initialChallenge: const {
              'id': 42,
              'edit_version': 'previous',
              'title': 'Long jump',
              'status': 'draft',
              'target_value': 1,
              'unit': 'Steps',
              'metric': 'steps',
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    final field = find.byWidgetPredicate(
      (w) => w is TextField && w.controller?.text == 'Long jump',
    );
    await tester.enterText(field, 'My new title');
    final save = find.text('Save as draft');
    await tester.scrollUntilVisible(
      save,
      220,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(save);
    await tester.pumpAndSettle();
    await tester.tap(save);
    await tester.pumpAndSettle();
    expect(server.requests.single.method, 'PUT');
    expect(
      server.requests.single.body,
      containsPair('edit_version', 'previous'),
    );
    expect(server.requests.single.body, containsPair('title', 'My new title'));
    expect(find.textContaining('challenge has changed'), findsOneWidget);
    expect(find.textContaining('SQLSTATE'), findsNothing);
    expect(find.byType(ChallengeCreateScreen), findsOneWidget);
  });

  for (final (language, unit, draft, publish) in [
    (
      AirmiusLanguage.de,
      'Schritte',
      'Als Entwurf speichern',
      'Veröffentlichen',
    ),
    (AirmiusLanguage.en, 'Steps', 'Save as draft', 'Publish'),
    (AirmiusLanguage.fr, 'Pas', 'Enregistrer comme brouillon', 'Publier'),
    (AirmiusLanguage.ar, 'خطوات', 'حفظ كمسودة', 'نشر'),
  ]) {
    testWidgets(
      'Small challenge editor with a long sports catalog in ${language.name}',
      (tester) async {
        tester.view.physicalSize = const Size(320, 740);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);
        await tester.pumpWidget(
          AirmiusScope(
            language: language,
            setLanguage: (_) {},
            child: MaterialApp(
              locale: language.locale,
              supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
              localizationsDelegates: GlobalMaterialLocalizations.delegates,
              builder: (context, child) => MediaQuery(
                data: MediaQuery.of(
                  context,
                ).copyWith(textScaler: TextScaler.linear(1.3)),
                child: child!,
              ),
              home: ChallengeCreateScreen(
                client: AirmiusApiClient(
                  transport: _LocalOnly(),
                  baseUrl: 'https://test.invalid',
                ),
                meta: const {
                  'sports': [
                    {
                      'id': 42,
                      'name':
                          'Lange Sportart für den gemeinsamen Mannschaftswettkampf in der Halle',
                    },
                  ],
                  'can_create_official': true,
                },
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        final scroll = find.byType(Scrollable).first;
        final unitField = find.byWidgetPredicate(
          (w) => w is TextField && w.controller?.text == unit,
        );
        await tester.scrollUntilVisible(unitField, 200, scrollable: scroll);
        expect(unitField, findsOneWidget);
        await tester.scrollUntilVisible(
          find.text(draft),
          220,
          scrollable: scroll,
        );
        expect(find.text(publish), findsOneWidget);
        expect(find.byType(SwitchListTile), findsNothing);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
