import 'dart:convert';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/clubs_screen.dart';
import 'package:airmius/screens/guest_jobs_careers_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  final reads = <String?>[];
  int deletes = 0;
  bool conflict = true;
  bool failLoad = true;
  bool applied = true;
  bool duplicate = false;
  int submissions = 0;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'POST') {
      expect(request.path, '/api/v1/public/recruiting/jobs/42/interest');
      submissions++;
      applied = true;
      return duplicate
          ? const AirmiusApiResponse(
              statusCode: 422,
              body: '{"errors":{"application":["duplicate"]}}',
            )
          : const AirmiusApiResponse(
              statusCode: 201,
              body: '{"data":{"job_id":42}}',
            );
    }
    if (request.method == 'DELETE') {
      expect(request.path, '/api/v1/public/recruiting/jobs/applications/9');
      deletes++;
      if (!conflict) {
        applied = false;
        return const AirmiusApiResponse(
          statusCode: 200,
          body: '{"withdrawn":true}',
        );
      }
      return const AirmiusApiResponse(statusCode: 409, body: '{}');
    }
    reads.add(request.query['club_id']);
    if (failLoad) {
      failLoad = false;
      return const AirmiusApiResponse(statusCode: 503, body: '{}');
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [
          {
            'id': 42,
            'title': 'QA',
            if (applied) 'application_id': 9,
            if (applied) 'application_status': deletes == 0 ? 'new' : 'hired',
          },
        ],
      }),
    );
  }
}

Future<void> _openClub(WidgetTester tester, _Transport transport) async {
  await tester.binding.setSurfaceSize(const Size(390, 844));
  addTearDown(() => tester.binding.setSurfaceSize(null));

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
        child: const MaterialApp(
          home: Scaffold(
            body: ClubOpenJobsTile(clubId: 7, clubName: 'QA Club'),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();

  await tester.tap(find.byType(ClubOpenJobsTile));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T36-08 guest application validates email and keeps the entered details',
    (tester) async {
      final transport = _Transport()
        ..failLoad = false
        ..applied = false;
      await _openClub(tester, transport);
      final apply = find.text('I am interested');
      await tester.ensureVisible(apply);
      await tester.tap(apply);
      await tester.pumpAndSettle();
      final fields = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(TextField),
      );
      expect(
        tester.widgetList<TextField>(fields).map((field) => field.maxLength),
        [255, 255, 80, 2000],
      );
      await tester.enterText(fields.at(0), 'QA Guest');
      await tester.enterText(fields.at(1), 'qa@@example.test');
      await tester.enterText(fields.at(3), 'QA message');
      await tester.ensureVisible(find.byType(Checkbox));
      await tester.pumpAndSettle();
      await tester.tap(find.byType(Checkbox));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Send enquiry'));
      await tester.pumpAndSettle();
      expect(transport.submissions, 0);
      expect(find.text('Please enter a valid email address.'), findsOneWidget);
      expect(
        tester.widget<TextField>(fields.at(1)).focusNode!.hasFocus,
        isTrue,
      );
      expect(
        tester.widget<TextField>(fields.at(3)).controller!.text,
        'QA message',
      );
      await tester.enterText(fields.at(1), 'qa@example.test');
      await tester.pumpAndSettle();
      await tester.tap(find.text('Send enquiry'));
      await tester.pumpAndSettle();
      expect(transport.submissions, 1);
      expect(find.byType(AlertDialog), findsNothing);
    },
  );

  testWidgets('a successful withdrawal refreshes both open directories', (
    tester,
  ) async {
    final transport = _Transport()
      ..failLoad = false
      ..conflict = false;
    await _openClub(tester, transport);
    final navigator = tester.state<NavigatorState>(find.byType(Navigator));
    navigator.push(
      MaterialPageRoute(builder: (_) => const GuestJobsCareersScreen()),
    );
    await tester.pumpAndSettle();
    expect(find.text('New'), findsOneWidget);
    final action = find.text('Withdraw application');
    await tester.ensureVisible(action);
    await tester.tap(action);
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(FilledButton),
      ),
    );
    await tester.pumpAndSettle();
    expect(transport.deletes, 1);
    expect(transport.reads, ['7', null, '7', null]);
    expect(find.text('I am interested'), findsOneWidget);
    navigator.pop();
    await tester.pumpAndSettle();
    expect(find.text('I am interested'), findsOneWidget);
    expect(action, findsNothing);
  });

  for (final duplicate in [false, true]) {
    testWidgets('club application refreshes after POST duplicate=$duplicate', (
      tester,
    ) async {
      final transport = _Transport()
        ..failLoad = false
        ..applied = false
        ..duplicate = duplicate;
      await _openClub(tester, transport);
      final apply = find.text('I am interested');
      await tester.ensureVisible(apply);
      await tester.tap(apply);
      await tester.pumpAndSettle();
      final fields = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(TextField),
      );
      await tester.enterText(fields.at(0), 'QA');
      await tester.enterText(fields.at(1), 'qa@example.test');
      await tester.ensureVisible(find.byType(Checkbox));
      await tester.pumpAndSettle();
      await tester.tap(find.byType(Checkbox));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Send enquiry'));
      await tester.pumpAndSettle();
      expect(transport.submissions, 1);
      expect(transport.reads, ['7', '7']);
      expect(find.text('New'), findsOneWidget);
      expect(apply, findsNothing);
      if (duplicate) {
        expect(find.text('You already applied for this job.'), findsOneWidget);
      }
    });
  }

  testWidgets('club entry retries, cancels and refreshes after conflict', (
    tester,
  ) async {
    final transport = _Transport();
    await _openClub(tester, transport);
    expect(transport.reads, ['7']);
    await tester.tap(find.byIcon(Icons.refresh_outlined).first);
    await tester.pumpAndSettle();
    expect(find.text('New'), findsOneWidget);
    final action = find.text('Withdraw application');
    await tester.ensureVisible(action);
    await tester.tap(action);
    await tester.pumpAndSettle();
    expect(
      find.textContaining('Existing chats and notifications remain'),
      findsOneWidget,
    );
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(transport.deletes, 0);
    await tester.tap(action);
    await tester.pumpAndSettle();
    await tester.tap(
      find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(FilledButton),
      ),
    );
    await tester.pumpAndSettle();
    expect(transport.deletes, 1);
    expect(transport.reads, ['7', '7', '7']);
    expect(
      find.textContaining('Withdrawal could not be confirmed'),
      findsOneWidget,
    );
    expect(find.text('Hired'), findsOneWidget);
    expect(action, findsNothing);
    expect(find.text('I am interested'), findsNothing);
  });
}
