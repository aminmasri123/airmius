import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/volunteer_shift_task_planner_suite_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('expired shift and failed club switch isolate assignments', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final transport = _ShiftTransport();
    await _mount(tester, transport);
    expect(find.text('Vertretungsanfrage'), findsOneWidget);
    await tester.drag(find.byType(ListView).first, const Offset(0, -600));
    await tester.pumpAndSettle();
    expect(find.text('Die Anmeldefrist ist abgelaufen.'), findsOneWidget);
    expect(find.text('Anmelden'), findsNothing);
    expect(find.text('Einsatz anlegen'), findsOneWidget);
    await tester.drag(find.byType(ListView).first, const Offset(0, 700));
    await tester.pumpAndSettle();
    transport.delay = Completer<void>();
    await tester.tap(find.byTooltip('Aktualisieren'));
    await tester.pump();
    await tester.tap(find.byType(DropdownButtonFormField<int>));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 500));
    await tester.tap(find.text('Club B').last);
    await tester.pumpAndSettle();
    expect(transport.requests.last.path, contains('/clubs/8/'));
    transport.delay!.complete();
    await tester.pumpAndSettle();
    expect(find.text('Einsatz anlegen'), findsNothing);
    expect(find.text('Vertretungsanfrage'), findsNothing);
    expect(find.text('Noch keine kommenden Einsätze angelegt.'), findsNothing);
    expect(find.text('Die Anmeldefrist ist abgelaufen.'), findsNothing);
    expect(find.text('Einlass A'), findsNothing);
  });
}

Future<void> _mount(WidgetTester tester, _ShiftTransport transport) async {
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
        child: const MaterialApp(home: VolunteerShiftTaskPlannerSuiteScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

class _ShiftTransport implements AirmiusApiTransport {
  Completer<void>? delay;
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path.contains('/clubs/8/')) {
      return _response({'message': 'Kein Zugriff'}, statusCode: 403);
    }
    if (!request.path.contains('staff-scheduling')) {
      return _response({
        'data': [
          {'id': 7, 'name': 'Club A'},
          {'id': 8, 'name': 'Club B'},
        ],
      });
    }
    await delay?.future;
    return _response({
      'data': {
        'can_manage': true,
        'change_requests': [
          {
            'id': 42,
            'status': 'pending',
            'target_user_id': 3,
            'type': 'substitute',
          },
        ],
        'current_user_id': 3,
        'assignments': [
          {
            'id': 11,
            'role': 'Einlass A',
            'status': 'open',
            'starts_at': DateTime.now()
                .add(const Duration(days: 1))
                .toIso8601String(),
            'ends_at': DateTime.now()
                .add(const Duration(days: 2))
                .toIso8601String(),
            'signup_deadline': '2020-01-01T00:00:00Z',
          },
        ],
      },
    });
  }

  AirmiusApiResponse _response(
    Map<String, dynamic> body, {
    int statusCode = 200,
  }) => AirmiusApiResponse(statusCode: statusCode, body: jsonEncode(body));
}
