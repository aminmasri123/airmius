import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_members_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _MembersTransport implements AirmiusApiTransport {
  final reads = <Map<String, String>>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    expect(request.method, 'GET');
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'id': 1,
            'name': 'QA',
            'email': 'qa@airmius.test',
            'permissions': ['users.view'],
          },
        }),
      );
    }
    expect(request.path, '/api/v1/admin/members');
    final q = request.query;
    reads.add(q);
    final number = int.parse(q['warnings_page'] ?? '1');
    final limited = q['warnings_category'] == 'older';
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'users': {'data': [], 'last_page': 1},
          'warningsMeta': {
            'current_page': number,
            'last_page': limited ? 1 : 5,
            'total': limited ? 1 : 101,
          },
          'warningCategories': ['general', 'older'],
          'warnings': [
            {
              'id': 1,
              'reason': number == 5 || limited ? 'Spät 🏀' : 'Aktuell',
              'severity': 'high',
              'points': 3,
              'user': {'id': 2, 'name': 'QA Nutzer'},
            },
          ],
        },
      }),
    );
  }
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen,
  _MembersTransport transport, {
  String origin = 'https://example.test',
}) async {
  tester.view.physicalSize = const Size(320, 640);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(
    AirmiusSession(
      token: 'test-token',
      locale: 'de',
      user: AirmiusUser(
        id: 1,
        name: 'QA',
        email: 'editor@example.test',
        role: 'member',
        permissions: ['users.view'],
      ),
    ),
  );
  final services = AirmiusServiceContainer(
    environment: AirmiusAppEnvironment(
      apiBaseUrl: origin,
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: transport,
  );
  await services.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(home: screen),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T33-21 member warning search and category preserve the late record',
    (tester) async {
      final api = _MembersTransport();
      await _pump(tester, const AdminMembersScreen(), api);
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await tester.pumpAndSettle();
      }

      await tap(find.byType(ChoiceChip).at(1));
      expect(find.text('1 / 5 · 101'), findsOneWidget);
      for (var i = 1; i < 5; i++) {
        await tap(find.byKey(const ValueKey('member-warning-next')));
      }
      expect(find.textContaining('Spät 🏀'), findsOneWidget);
      expect(api.reads.last['warnings_page'], '5');
      await tap(find.byKey(const ValueKey('member-warning-category')));
      await tap(find.text('older').last);
      expect(api.reads.last['warnings_page'], '1');
      expect(api.reads.last['warnings_category'], 'older');
      expect(find.byKey(const ValueKey('member-warning-next')), findsNothing);
      await tester.enterText(
        find.byKey(const ValueKey('member-search')),
        'Spät',
      );
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(api.reads.last['warnings_q'], 'Spät');
      expect(api.reads.last['warnings_category'], 'older');
      expect(find.textContaining('Spät 🏀'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
