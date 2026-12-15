import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/nutrition_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _origin = 'http://127.0.0.1:44936';

class _LoopbackHttp extends HttpOverrides {}

class _Diary implements AirmiusApiTransport {
  _Diary(this.tester, {this.token});
  final WidgetTester tester;
  final String? token;
  final writes = <AirmiusApiRequest>[];
  final days = <AirmiusJson>[];
  final dates = <String?>[];
  String accountToday = '2026-03-30';
  final pending = <(AirmiusApiRequest, Completer<AirmiusApiResponse>)>[];
  AirmiusJson? meal;
  bool rejectNext = false;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') writes.add(request);
    if (request.method == 'GET') dates.add(request.query['date']);
    if (token != null) {
      final result = Completer<AirmiusApiResponse>();
      pending.add((request, result));
      return result.future;
    }
    if (request.method == 'GET') {
      final date = request.query['date'] ?? accountToday;
      days.add({
        'today': accountToday,
        'selected_date': date,
        'catalog': {
          'meal_types': [
            {'key': 'breakfast'},
            {'key': 'lunch'},
          ],
          'source_types': [
            {'key': 'manual'},
          ],
        },
        'meals': [if (meal?['eaten_on'] == date) meal],
      });
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({'data': days.last}),
      );
    }
    if (rejectNext) {
      rejectNext = false;
      return const AirmiusApiResponse(
        statusCode: 422,
        body: '{"errors":{"title":["Bitte Angabe prüfen."]}}',
      );
    }
    meal = {...?meal, ...request.body!, 'id': 44};
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': meal}),
    );
  }

  Future<void> settle() async {
    await tester.pump();
    while (pending.isNotEmpty) {
      final (request, completer) = pending.removeAt(0);
      expect(request.path, startsWith('/api/v1/nutrition'));
      final response = await tester.runAsync(
        () => HttpOverrides.runWithHttpOverrides(
          () => const AirmiusHttpTransport(baseUrl: _origin).send(
            AirmiusApiRequest(
              method: request.method,
              path: request.path,
              body: request.body,
              query: request.query,
              headers: {...request.headers, 'Authorization': 'Bearer $token'},
            ),
          ),
          _LoopbackHttp(),
        ),
      );
      expect(response!.statusCode, inInclusiveRange(200, 299));
      expect(response.headers['x-airmius-browser-qa'], 'isolated-sqlite');
      if (request.method == 'GET') {
        days.add(response.json['data'] as AirmiusJson);
      }
      completer.complete(response);
      await tester.pump();
    }
    await tester.pumpAndSettle();
  }

  Future<void> open({double width = 390}) async {
    tester.view.physicalSize = Size(width, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(
      AirmiusServicesScope(
        container: AirmiusServiceContainer(
          environment: const AirmiusAppEnvironment(
            apiBaseUrl: _origin,
            enableOfflineQueue: false,
          ),
          transport: this,
          tokenStore: AirmiusMemoryTokenStore(),
        ),
        child: AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: const MaterialApp(home: NutritionCenterScreen()),
        ),
      ),
    );
    await settle();
  }

  Future<void> tap(Finder finder) async {
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
    await tester.tap(finder);
    await settle();
  }

  Future<void> create() async {
    await tap(find.byTooltip('Eintrag hinzufügen'));
    await tap(find.text('Mahlzeit erfassen').last);
  }

  Future<void> edit() async {
    await tap(find.byTooltip('Aktionen für diesen Eintrag'));
    await tap(find.text('Bearbeiten'));
  }

  Finder input(String label) => find.widgetWithText(TextField, label);
  String value(String label) =>
      tester.widget<TextField>(input(label)).controller!.text;
  Future<void> enter(String label, String text) async {
    await tester.enterText(input(label), text);
    await tester.pumpAndSettle();
  }

  Future<void> save() => tap(find.text('Speichern'));
}

void main() {
  testWidgets(
    'T35-12 account day, DST and rollover while editing preserve the selected meal day',
    (tester) async {
      final diary = _Diary(tester);
      await diary.open();
      expect(diary.dates.single, isNull);
      await diary.tap(find.byTooltip('Vorheriger Tag'));
      expect(diary.dates.last, '2026-03-29');
      await diary.tap(find.widgetWithText(TextButton, 'Heute'));
      expect(diary.dates.last, isNull);
      await diary.create();
      expect(find.text('30.03.2026'), findsOneWidget);
      await diary.enter('Bezeichnung', 'Spätmahlzeit');
      await diary.enter('Kalorien (kcal)', '100');
      diary.accountToday = '2026-03-31';
      await diary.save();
      expect(diary.writes.single.body!['eaten_on'], '2026-03-30');
      expect(diary.dates.last, '2026-03-30');
      await diary.tap(find.widgetWithText(TextButton, 'Heute'));
      expect(diary.dates.last, isNull);
      expect(find.text('Spätmahlzeit'), findsNothing);
    },
  );
  final seed = Platform.environment['QA_NUTRITION_R37'];
  for (final live in [false, if (seed != null) true]) {
    testWidgets(
      'T35-01/02/12 ${live ? 'Laravel' : 'local'} selected day, tabs, Unicode, edit and reopen',
      (tester) async {
        final fixture = live ? jsonDecode(seed!) as AirmiusJson : null;
        if (fixture != null) {
          expect(
            fixture['manager'],
            'plans-manager-${fixture['suffix']}@airmius.test',
          );
        }
        final diary = _Diary(tester, token: fixture?['otherToken'] as String?);
        if (live) expect(diary.token?.isNotEmpty, isTrue);
        await diary.open(width: live ? 390 : 1440);
        final today = diary.days.single['selected_date'];
        expect(diary.dates.single, isNull);
        expect(diary.days.single['today'], today);
        if (live) {
          // The synthetic athlete's profile is Pacific/Kiritimati (UTC+14).
          final localDay = DateTime.now().toUtc().add(
            const Duration(hours: 14),
          );
          expect(today, localDay.toIso8601String().substring(0, 10));
        }
        final previous = find.byTooltip('Vorheriger Tag');
        await diary.tap(previous);
        final date = diary.days.last['selected_date'];
        expect(date, isNot(today));
        await diary.create();
        const special = 'Öl, Crème 🍉 & شاي – ';
        final title = special + 'a' * (160 - special.runes.length);
        final notes = special + 'ü' * (1200 - special.runes.length);
        await diary.enter('Bezeichnung', '${title}a');
        await diary.enter('Kalorien (kcal)', '460');
        await diary.save();
        expect(diary.writes, isEmpty);
        await diary.enter('Bezeichnung', title);
        await diary.enter('Notizen (optional)', '${notes}x');
        await diary.save();
        expect(diary.writes, isEmpty);
        await diary.enter('Notizen (optional)', notes);
        await diary.enter('Protein (g)', '8,5');
        await diary.enter('Wasser (ml)', '220');
        await diary.save();
        expect(diary.writes.single.body!['eaten_on'], date);
        expect(find.text(title), findsOneWidget);
        expect(find.text(notes), findsOneWidget);
        final tabs = find.byType(SegmentedButton<NutritionSection>);
        await diary.tap(
          find.descendant(of: tabs, matching: find.text('Trinken')),
        );
        expect(find.text(title), findsNothing);
        await diary.tap(
          find.descendant(of: tabs, matching: find.text('Ernährung')),
        );
        await diary.edit();
        expect(diary.value('Bezeichnung'), title);
        expect(diary.value('Notizen (optional)'), notes);
        await diary.enter('Kalorien (kcal)', '475');
        await diary.enter('Notizen (optional)', '');
        await diary.save();
        expect(diary.writes.last.method, 'PATCH');
        expect(diary.writes.last.body, {'calories': 475, 'notes': null});
        await diary.tap(find.byTooltip('Nächster Tag'));
        expect(diary.days.last['selected_date'], today);
        expect(find.text(title), findsNothing);
        await diary.tap(previous);
        expect(diary.days.last['selected_date'], date);
        await diary.edit();
        expect(diary.value('Bezeichnung'), title);
        expect(diary.value('Kalorien (kcal)'), '475');
        expect(diary.value('Protein (g)'), '8.5');
        expect(diary.value('Notizen (optional)'), isEmpty);
        await diary.tap(find.text('Abbrechen'));
        expect(diary.writes, hasLength(2));
        if (live) {
          final day = diary.days.last;
          final meal = (day['meals'] as List).single;
          expect(meal['eaten_on'], date);
          expect(DateTime.tryParse(meal['created_at']), isNotNull);
          expect(DateTime.tryParse(meal['updated_at']), isNotNull);
          final week = (day['weekly_summaries'] as List).last;
          for (final row in [day['summary'], week]) {
            expect(row['date'], date);
            expect(row['calories'], 475);
            expect(row['water_ml'], 220);
            expect(row['protein_g'], 8.5);
          }
          await diary.tap(find.widgetWithText(TextButton, 'Heute'));
          await diary.create();
          await diary.enter('Bezeichnung', '🍐');
          await diary.enter('Kalorien (kcal)', '20000');
          await diary.enter('Protein (g)', '1000');
          await diary.enter('Kohlenhydrate (g)', '1500');
          await diary.enter('Fett (g)', '1000');
          await diary.enter('Ballaststoffe (g)', '300');
          await diary.enter('Zucker (g)', '1000');
          await diary.enter('Wasser (ml)', '10000');
          await diary.save();
          final maximum = (diary.days.last['meals'] as List).single;
          expect(maximum['title'], '🍐');
          expect(maximum['eaten_on'], today);
          for (final key in [
            'calories',
            'protein_g',
            'carbs_g',
            'fat_g',
            'fiber_g',
            'sugar_g',
            'water_ml',
          ]) {
            expect(maximum[key], diary.writes.last.body![key]);
          }
        }
      },
    );
  }
  testWidgets(
    'T35-12 cancel, outside and back keep edits until explicit discard',
    (tester) async {
      final diary = _Diary(tester);
      await diary.open();
      await diary.create();
      await diary.tap(find.text('Abbrechen'));
      expect(find.byType(AlertDialog), findsNothing);
      await diary.create();
      await diary.enter('Bezeichnung', 'Hirse');
      await diary.tap(find.text('Abbrechen'));
      expect(find.text('Weiter bearbeiten'), findsOneWidget);
      await diary.tap(find.text('Weiter bearbeiten'));
      await tester.tapAt(const Offset(2, 2));
      await tester.pumpAndSettle();
      await diary.tap(find.text('Weiter bearbeiten'));
      expect(diary.value('Bezeichnung'), 'Hirse');
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      await diary.tap(find.text('Verwerfen'));
      expect(find.byType(AlertDialog), findsNothing);
      await diary.create();
      await diary.tap(find.text('Frühstück').last);
      await diary.tap(find.text('Mittagessen').last);
      await diary.tap(find.text('Abbrechen'));
      await diary.tap(find.text('Verwerfen'));
      expect(diary.writes, isEmpty);
    },
  );

  testWidgets(
    'T35-01 reject blank, nonnumeric, fractional and out-of-range values before writing',
    (tester) async {
      final diary = _Diary(tester);
      await diary.open(width: 768);
      await diary.create();
      await diary.enter('Bezeichnung', '   ');
      await diary.save();
      expect(find.text('Bitte gib eine Bezeichnung ein.'), findsOneWidget);
      await diary.enter('Bezeichnung', 'Müsli');
      for (final (label, invalid, valid) in [
        (
          'Kalorien (kcal)',
          [' ', '1,7', '-2', 'NaN', 'Banane', '20001'],
          '20000',
        ),
        ('Protein (g)', ['-1', '1,2.3', 'Infinity', '1000,1'], '1000'),
        ('Kohlenhydrate (g)', ['1501'], '1500'),
        ('Ballaststoffe (g)', ['301'], '300'),
        ('Zucker (g)', ['1001'], '1000'),
        ('Fett (g)', ['1001'], '1000'),
        ('Wasser (ml)', ['0.1', '10001'], '10000'),
      ]) {
        for (final value in invalid) {
          await diary.enter(label, value);
          await diary.save();
          expect(diary.writes, isEmpty, reason: '$label = $value');
          expect(diary.value(label), value);
        }
        await diary.enter(label, valid);
      }
      await diary.save();
      expect(diary.writes.single.body!, containsPair('calories', 20000));
    },
  );

  testWidgets(
    'T35-12 keep a rejected edit and omit unchanged and hidden data',
    (tester) async {
      final diary = _Diary(tester);
      await diary.open();
      await diary.create();
      await diary.enter('Bezeichnung', 'Kiwi');
      await diary.enter('Kalorien (kcal)', '0');
      await diary.enter('Protein (g)', '3,5');
      await diary.save();
      diary.rejectNext = true;
      await diary.edit();
      await diary.enter('Bezeichnung', 'Gelbe Kiwi');
      await diary.save();
      expect(find.textContaining('Bitte Angabe prüfen.'), findsOneWidget);
      expect(diary.value('Bezeichnung'), 'Gelbe Kiwi');
      await diary.enter('Bezeichnung', 'Reife Kiwi');
      await diary.save();
      expect(diary.writes.last.body, {'title': 'Reife Kiwi'});
      expect(find.text('Reife Kiwi'), findsOneWidget);
      await diary.edit();
      await diary.enter('Notizen (optional)', 'Entwurf');
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      await diary.tap(find.text('Verwerfen'));
      expect(diary.writes, hasLength(3));
      await diary.edit();
      expect(diary.value('Notizen (optional)'), isEmpty);
      expect(diary.value('Protein (g)'), '3.5');
    },
  );
}
