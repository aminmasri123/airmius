import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/volunteer_shift_task_planner_suite_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path.contains('/2/staff-scheduling')) {
      await Future<void>.delayed(const Duration(seconds: 1));
      return const AirmiusApiResponse(
        statusCode: 403,
        body: '{"message":"Denied"}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.path.contains('staff-scheduling')
            ? {'can_manage': true, 'assignments': []}
            : [
                {'id': 1, 'name': 'Alpha'},
                {'id': 2, 'name': 'Beta'},
              ],
      }),
    );
  }
}

void main() {
  for (final rtl in [false, true]) {
    testWidgets('club switch drops manager controls even on denial, rtl=$rtl', (
      tester,
    ) async {
      await tester.binding.setSurfaceSize(Size(rtl ? 768 : 375, 860));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final transport = _Transport();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: transport,
        tokenStore: AirmiusMemoryTokenStore(),
      );
      addTearDown(services.authState.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.en,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: MaterialApp(
              builder: (context, child) => Directionality(
                textDirection: rtl ? TextDirection.rtl : TextDirection.ltr,
                child: MediaQuery(
                  data: MediaQuery.of(
                    context,
                  ).copyWith(textScaler: TextScaler.linear(rtl ? 1.5 : 1)),
                  child: child!,
                ),
              ),
              home: const VolunteerShiftTaskPlannerSuiteScreen(),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(find.text('Einsatz anlegen'), findsOneWidget);
      await tester.tap(find.text('Alpha').first);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Beta').last);
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 450));
      expect(find.text('Einsatz anlegen'), findsNothing);
      expect(
        tester
            .widget<DropdownButtonFormField<int>>(
              find.byType(DropdownButtonFormField<int>),
            )
            .onChanged,
        isNotNull,
      );
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(find.text('Einsatz anlegen'), findsNothing);
      expect(find.text('Beta'), findsOneWidget);
      expect(find.text('Denied'), findsOneWidget);
    });
  }
}
