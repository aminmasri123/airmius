import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/volunteer_shift_task_planner_suite_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/screens/family_calendar_screen.dart';

void main() {
  testWidgets('a failed calendar return does not restore an old commitment', (
    tester,
  ) async {
    final transport = _ShiftTransport();
    await _mount(
      tester,
      transport,
      const VolunteerShiftTaskPlannerSuiteScreen(),
    );
    final link = find.text('Familienkalender');
    await tester.ensureVisible(link);
    await tester.pumpAndSettle();
    await tester.tap(link);
    await tester.pumpAndSettle();
    transport.failPlanner = true;
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('Einlass'), findsNothing);
    expect(find.byTooltip('Einsatz freigeben'), findsNothing);
    transport.failPlanner = false;
    await tester.tap(find.byTooltip('Aktualisieren'));
    await tester.pumpAndSettle();
    expect(find.text('Einlass'), findsOneWidget);
  });
  testWidgets(
    'calendar reloads after release and limits the planner to the selected shift',
    (tester) async {
      final transport = _ShiftTransport();
      await _mount(
        tester,
        transport,
        FamilyCalendarScreen(shiftMonth: DateTime(2027, 2)),
      );
      await tester.tap(find.text('Einlass'));
      await tester.pumpAndSettle();
      expect(find.text('Andere Schicht'), findsNothing);
      expect(find.text('Alle Einsätze'), findsOneWidget);
      await tester.ensureVisible(find.byTooltip('Einsatz freigeben'));
      await tester.pumpAndSettle();
      await tester.tap(find.byTooltip('Einsatz freigeben'));
      await tester.pumpAndSettle();
      expect(transport.released, isTrue);
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(transport.months, ['2027-02', '2027-02']);
      expect(find.text('Einlass'), findsNothing);
    },
  );
  testWidgets('shift opens account month and returns to a refreshed planner', (
    tester,
  ) async {
    final transport = _ShiftTransport();
    await _mount(
      tester,
      transport,
      const VolunteerShiftTaskPlannerSuiteScreen(),
    );
    final link = find.text('Familienkalender');
    await tester.ensureVisible(link);
    await tester.pumpAndSettle();
    await tester.tap(link);
    await tester.pumpAndSettle();
    expect(transport.months, ['2027-02']);
    transport.released = true;
    await tester.tap(find.text('Einlass'));
    await tester.pumpAndSettle();
    expect(find.byType(VolunteerShiftTaskPlannerSuiteScreen), findsOneWidget);
    expect(find.byTooltip('Einsatz freigeben'), findsNothing);
  });
}

Future<void> _mount(
  WidgetTester tester,
  _ShiftTransport transport,
  Widget home,
) async {
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(home: home),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

class _ShiftTransport implements AirmiusApiTransport {
  bool released = false;
  bool failPlanner = false;
  final months = <String>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final row = {
      'club_id': 7,
      'id': 42,
      'role': 'Einlass',
      'title': 'Einlass',
      'club_name': 'Club A',
      'person_id': 3,
      'person_name': 'Alex',
      'status': released ? 'open' : 'confirmed',
      'user_id': released ? null : 3,
      'starts_at': '2027-01-31T23:15:00Z',
      'ends_at': '2027-01-31T23:45:00Z',
      'calendar_month': '2027-02',
    };
    Object data;
    if (request.path.endsWith('/family-calendar')) {
      months.add(request.query['month'].toString());
      data = {
        'self': {'id': 3, 'name': 'Alex'},
        'children': [],
        'events': [],
        'entries': [],
        'services': [if (!released) row],
      };
    } else if (request.path.endsWith('/clubs/7/staff-scheduling')) {
      if (failPlanner) {
        return AirmiusApiResponse(
          statusCode: 403,
          body: '{"message":"Gesperrt"}',
        );
      }
      data = {
        'current_user_id': 3,
        'assignments': [
          row,
          {
            ...row,
            'id': 43,
            'role': 'Andere Schicht',
            'user_id': null,
            'status': 'open',
          },
        ],
      };
    } else if (request.path.endsWith('/assignments/42/release')) {
      released = true;
      data = {};
    } else {
      data = [
        {'id': 7, 'name': 'Club A'},
      ];
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}
