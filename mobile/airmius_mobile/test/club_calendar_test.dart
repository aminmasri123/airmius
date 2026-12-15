import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_tasks_screen.dart';
import 'package:airmius/screens/training_event_detail_screen.dart';

Future<void> openCalendar(
  WidgetTester tester,
  AirmiusLanguage language, {
  double textScale = 1,
  AirmiusApiResponse? Function(AirmiusApiRequest)? onRequest,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: _CalendarTransport(onRequest),
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          locale: language.locale,
          supportedLocales: AirmiusLanguage.values.map((value) => value.locale),
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: TextScaler.linear(textScale)),
            child: child!,
          ),
          home: const ClubTasksScreen(clubId: 7, initialCalendar: true),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'month grid selects days, preserves all entries and keeps add button outside content',
    (tester) async {
      var requests = 0;
      await openCalendar(
        tester,
        AirmiusLanguage.en,
        onRequest: (request) {
          if (request.path != '/api/v1/events/20') return null;
          requests++;
          return AirmiusApiResponse(
            statusCode: 200,
            body: jsonEncode({
              'data': {
                'id': 20,
                'title': 'Updated event details',
                'type': 'training',
                'start_time': DateTime.now().toIso8601String(),
              },
            }),
          );
        },
      );
      final now = DateTime.now();
      final loc = MaterialLocalizations.of(
        tester.element(find.byType(ClubTasksScreen)),
      );
      await tester.tap(find.text('Month'));
      await tester.pumpAndSettle();
      final grid = tester.widget<GridView>(
        find.byKey(const ValueKey('calendar-month-grid')),
      );
      expect(
        (grid.gridDelegate as SliverGridDelegateWithFixedCrossAxisCount)
            .crossAxisCount,
        7,
      );
      final length = DateUtils.getDaysInMonth(now.year, now.month);
      for (var day = 1; day <= length; day++) {
        expect(
          find.byKey(ValueKey('calendar-day-${now.year}-${now.month}-$day')),
          findsOneWidget,
        );
      }
      final other = DateTime(now.year, now.month, now.day == 1 ? 2 : 1);
      final day = find.byKey(
        ValueKey('calendar-day-${other.year}-${other.month}-${other.day}'),
      );
      await tester.ensureVisible(day);
      await tester.tap(day);
      await tester.pumpAndSettle();
      expect(find.text(loc.formatFullDate(other)), findsOneWidget);
      expect(find.text('Deadline 8'), findsNothing);
      final today = find.byKey(const ValueKey('calendar-today'));
      await tester.ensureVisible(today);
      await tester.tap(today);
      await tester.pumpAndSettle();
      expect(find.text('Deadline 8'), findsOneWidget);
      expect(find.text('Calendar event'), findsOneWidget);
      await tester.scrollUntilVisible(
        find.text('Calendar event'),
        300,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.pumpAndSettle();
      final lastEntry = tester.getRect(find.text('Calendar event'));
      final footer = tester.getRect(
        find.byKey(const ValueKey('calendar-add-task')),
      );
      expect(lastEntry.bottom, lessThan(footer.top));
      await tester.tap(find.text('Calendar event'));
      await tester.pumpAndSettle();
      expect(requests, 1);
      expect(find.byType(TrainingEventDetailScreen), findsOneWidget);
      expect(find.text('Updated event details'), findsOneWidget);
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('calendar-month-grid')), findsOneWidget);
      expect(find.text(loc.formatFullDate(now)), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'week strip shows seven days and year tiles open the selected month',
    (tester) async {
      await openCalendar(tester, AirmiusLanguage.en);
      final now = DateTime.now();
      final strip = find.byKey(const ValueKey('calendar-week-strip'));
      expect(
        find.descendant(
          of: strip,
          matching: find.byWidgetPredicate(
            (w) =>
                w.key is ValueKey<String> &&
                (w.key as ValueKey<String>).value.startsWith('calendar-day-'),
          ),
        ),
        findsNWidgets(7),
      );
      expect(find.text('Deadline 8'), findsOneWidget);
      expect(find.text('No events or deadlines.'), findsNothing);
      await tester.tap(find.text('Year'));
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('calendar-year-grid')), findsOneWidget);
      for (var month = 1; month <= 12; month++) {
        expect(find.byKey(ValueKey('calendar-month-$month')), findsOneWidget);
      }
      final tile = find.byKey(ValueKey('calendar-month-${now.month}'));
      expect(
        find.descendant(of: tile, matching: find.text('10')),
        findsOneWidget,
      );
      await tester.ensureVisible(tile);
      await tester.pumpAndSettle();
      await tester.tap(tile);
      await tester.pumpAndSettle();
      expect(find.byKey(const ValueKey('calendar-month-grid')), findsOneWidget);
      expect(
        find.text(
          MaterialLocalizations.of(
            tester.element(find.byType(ClubTasksScreen)),
          ).formatMonthYear(now),
        ),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('a revoked calendar event never falls back to public details', (
    tester,
  ) async {
    var denied = true;
    await openCalendar(
      tester,
      AirmiusLanguage.en,
      onRequest: (request) {
        if (request.path != '/api/v1/events/20') return null;
        if (denied) {
          return const AirmiusApiResponse(
            statusCode: 403,
            body: '{"message":"Access denied."}',
          );
        }
        return AirmiusApiResponse(
          statusCode: 200,
          body: jsonEncode({
            'data': {
              'id': 20,
              'title': 'Restored event',
              'visibility': 'organization',
              'start_time': DateTime.now().toIso8601String(),
            },
          }),
        );
      },
    );
    final event = find.text('Calendar event');
    await tester.ensureVisible(event);
    await tester.pumpAndSettle();
    await tester.tap(event);
    await tester.pumpAndSettle();
    expect(find.byType(TrainingEventDetailScreen), findsOneWidget);
    expect(event, findsNothing);
    expect(find.text('public'), findsNothing);
    expect(find.text('Public'), findsNothing);
    expect(find.text('Add to calendar'), findsNothing);
    denied = false;
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(find.text('Restored event'), findsOneWidget);
    expect(find.text('Club'), findsOneWidget);
    expect(find.text('organization'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'a calendar event crossing midnight appears only on occupied days',
    (tester) async {
      final day = DateUtils.dateOnly(DateTime.now());
      final start = DateTime(day.year, day.month, day.day - 1, 23, 30);
      final end = DateTime(day.year, day.month, day.day + 1);
      await openCalendar(
        tester,
        AirmiusLanguage.en,
        onRequest: (request) {
          if (!request.path.endsWith('/tasks')) return null;
          return AirmiusApiResponse(
            statusCode: 200,
            body: jsonEncode({
              'data': [],
              'meta': {
                'calendar_events': [
                  {
                    'id': 12,
                    'title': 'Overnight',
                    'start_time': start.toUtc().toIso8601String(),
                    'end_time': end.toUtc().toIso8601String(),
                  },
                ],
              },
            }),
          );
        },
      );
      await tester.tap(find.widgetWithText(ChoiceChip, 'Day'));
      await tester.pumpAndSettle();
      expect(find.text('Overnight'), findsOneWidget);
      final loc = MaterialLocalizations.of(
        tester.element(find.byType(ClubTasksScreen)),
      );
      await tester.tap(find.byTooltip(loc.nextPageTooltip));
      await tester.pumpAndSettle();
      expect(find.text('Overnight'), findsNothing);
    },
  );

  testWidgets('calendar grids support large text on a narrow phone', (
    tester,
  ) async {
    await openCalendar(tester, AirmiusLanguage.de, textScale: 2);
    for (final label in ['Tag', 'Woche', 'Monat', 'Jahr']) {
      final chip = find.widgetWithText(ChoiceChip, label);
      await tester.ensureVisible(chip);
      await tester.tap(chip);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull, reason: label);
    }
  });

  for (final language in AirmiusLanguage.values) {
    testWidgets('all calendar modes fit a phone in ${language.name}', (
      tester,
    ) async {
      await openCalendar(tester, language);
      expect(tester.takeException(), isNull, reason: 'after opening calendar');
      final context = tester.element(find.byType(ClubTasksScreen));
      final scope = AirmiusScope.of(context);
      final localizations = MaterialLocalizations.of(context);
      final now = DateTime.now();
      for (final mode in ['day', 'week', 'month', 'year']) {
        final label = scope.t('clubTasks.calendar.$mode');
        expect(label, isNot('clubTasks.calendar.$mode'));
        await tester.tap(find.text(label));
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull, reason: 'after selecting $mode');
      }
      for (var month = 1; month <= 12; month++) {
        expect(
          find.text(localizations.formatMonthYear(DateTime(now.year, month))),
          findsOneWidget,
        );
      }
      await tester.tap(find.byTooltip(localizations.nextPageTooltip));
      await tester.pumpAndSettle();
      expect(
        find.text(localizations.formatYear(DateTime(now.year + 1))),
        findsOneWidget,
      );
      await tester.tap(find.byTooltip(localizations.previousPageTooltip));
      await tester.pumpAndSettle();
      expect(find.text(localizations.formatYear(now)), findsOneWidget);
      await tester.tap(
        find.widgetWithText(ChoiceChip, scope.t('clubTasks.tab.tasks')),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull, reason: 'after selecting tasks');
      await tester.tap(find.text(scope.t('clubTasks.tab.calendar')));
      await tester.pumpAndSettle();
      expect(find.text(localizations.formatYear(now)), findsOneWidget);
      final layoutError = tester.takeException();
      if (layoutError is FlutterError) {
        fail(layoutError.toStringDeep());
      }
      expect(layoutError, isNull);
    });
  }

  testWidgets(
    'month navigation clamps day 31 and retains it when changing views',
    (tester) async {
      await openCalendar(tester, AirmiusLanguage.en);
      final context = tester.element(find.byType(ClubTasksScreen));
      final localizations = MaterialLocalizations.of(context);
      var date = DateUtils.dateOnly(DateTime.now());
      await tester.tap(find.text('Day'));
      await tester.pumpAndSettle();
      while (date.day != 31) {
        await tester.tap(find.byTooltip(localizations.nextPageTooltip));
        await tester.pumpAndSettle();
        date = DateTime(date.year, date.month, date.day + 1);
      }
      await tester.tap(find.text('Month'));
      await tester.pumpAndSettle();
      await tester.tap(find.byTooltip(localizations.nextPageTooltip));
      await tester.pumpAndSettle();
      final target = DateTime(date.year, date.month + 1);
      final expected = DateTime(
        target.year,
        target.month,
        DateUtils.getDaysInMonth(target.year, target.month),
      );
      expect(
        find.text(localizations.formatMonthYear(expected)),
        findsOneWidget,
      );
      await tester.tap(find.text('Day'));
      await tester.pumpAndSettle();
      expect(
        find.text(localizations.formatFullDate(expected)),
        findsNWidgets(2),
      );
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets('year navigation clamps leap day in both directions', (
    tester,
  ) async {
    await openCalendar(tester, AirmiusLanguage.en);
    final context = tester.element(find.byType(ClubTasksScreen));
    final localizations = MaterialLocalizations.of(context);
    final now = DateTime.now();
    var leapYear = now.year;
    while (DateUtils.getDaysInMonth(leapYear, 2) != 29) {
      leapYear++;
    }
    Future<void> move(int delta) async {
      await tester.tap(
        find.byTooltip(
          delta > 0
              ? localizations.nextPageTooltip
              : localizations.previousPageTooltip,
        ),
      );
      await tester.pumpAndSettle();
    }

    await tester.tap(find.text('Year'));
    await tester.pumpAndSettle();
    for (var year = now.year; year < leapYear; year++) {
      await move(1);
    }
    await tester.tap(find.text('Month'));
    await tester.pumpAndSettle();
    for (var month = now.month; month != 2; month += month < 2 ? 1 : -1) {
      await move(month < 2 ? 1 : -1);
    }
    await tester.tap(find.text('Day'));
    await tester.pumpAndSettle();
    // Passing February in earlier years may clamp the cursor to the 28th.
    final leapDay = DateTime(leapYear, 2, 29);
    for (
      var attempt = 0;
      find.text(localizations.formatFullDate(leapDay)).evaluate().isEmpty &&
          attempt < 29;
      attempt++
    ) {
      await move(1);
    }
    expect(find.text(localizations.formatFullDate(leapDay)), findsNWidgets(2));
    for (final delta in [1, -1]) {
      await tester.tap(find.text('Year'));
      await tester.pumpAndSettle();
      await move(delta);
      await tester.tap(find.text('Day'));
      await tester.pumpAndSettle();
      final expectedYear = leapYear + delta;
      expect(
        find.text(localizations.formatFullDate(DateTime(expectedYear, 2, 28))),
        findsNWidgets(2),
      );
      if (delta == 1) {
        await tester.tap(find.text('Year'));
        await tester.pumpAndSettle();
        await move(-1);
        await tester.tap(find.text('Day'));
        await tester.pumpAndSettle();
        await move(1);
      }
    }
    expect(tester.takeException(), isNull);
  });
}

class _CalendarTransport implements AirmiusApiTransport {
  _CalendarTransport(this.onRequest);
  final AirmiusApiResponse? Function(AirmiusApiRequest)? onRequest;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final response = onRequest?.call(request);
    if (response != null) return response;
    final now = DateTime.now();
    final date =
        '${now.year}-${now.month.toString().padLeft(2, '0')}-${now.day.toString().padLeft(2, '0')}';
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode(
        request.path.endsWith('/tasks')
            ? request.method == 'POST'
                  ? {
                      'data': {
                        'id': 99,
                        'title': request.body?['title'] ?? 'New task',
                        'status': request.body?['status'] ?? 'open',
                        'priority': request.body?['priority'] ?? 'normal',
                        'visibility': request.body?['visibility'] ?? 'club',
                        'assigned_to': request.body?['assigned_to'],
                        'team_id': request.body?['team_id'],
                        'due_at': request.body?['due_at'],
                        'checklist': request.body?['checklist'] ?? const [],
                        'attachment_links':
                            request.body?['attachment_links'] ?? const [],
                      },
                    }
                  : {
                      'data': List.generate(
                        9,
                        (index) => {
                          'id': index + 1,
                          'title': 'Deadline $index',
                          'status': 'open',
                          'due_at': date,
                        },
                      ),
                      'meta': {
                        'members': [
                          {
                            'id': 11,
                            'name': 'Mira Member',
                            'email': 'mira@example.test',
                          },
                          {
                            'id': 12,
                            'name': 'Alex Trainer',
                            'email': 'alex@example.test',
                          },
                        ],
                        'calendar_events': [
                          {
                            'id': 20,
                            'title': 'Calendar event',
                            'start_time': '${date}T12:00:00',
                          },
                        ],
                      },
                    }
            : request.path == '/api/v1/clubs'
            ? {
                'data': [
                  {
                    'id': 7,
                    'name': 'Calendar Club',
                    'city': 'Teststadt',
                    'members_count': 1,
                    'teams_count': 0,
                    'accepts_membership_applications': true,
                    'has_pending_membership_request': false,
                    'is_member': true,
                  },
                  {
                    'id': 8,
                    'name': 'Second Club',
                    'city': 'Teststadt',
                    'members_count': 1,
                    'teams_count': 0,
                    'accepts_membership_applications': true,
                    'has_pending_membership_request': false,
                    'is_member': true,
                  },
                ],
              }
            : {
                'data': {'id': 7, 'name': 'Calendar Club', 'can_manage': true},
              },
      ),
    );
  }
}
