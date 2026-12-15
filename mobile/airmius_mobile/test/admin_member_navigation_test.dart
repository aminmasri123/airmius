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
  final writes = <AirmiusApiRequest>[];
  bool revoked = false;
  bool signedOut = false;
  AirmiusApiResponse ok(Object data) =>
      AirmiusApiResponse(statusCode: 200, body: jsonEncode({'data': data}));
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest r) async {
    if (r.path == '/api/v1/me') {
      return ok({
        'id': 1,
        'name': 'QA',
        'email': 'qa@airmius.test',
        'permissions': ['users.view', 'users.edit', 'system.manage'],
      });
    }
    if (signedOut) {
      return const AirmiusApiResponse(statusCode: 401, body: '{}');
    }
    final target = {
      'id': 9,
      'name': 'Süd 🏀',
      'email': 'qa9@airmius.test',
      'profile_visibility': 'private',
      'can_edit': !revoked,
      'bio': 'vorher',
    };
    if (r.path == '/api/v1/admin/members/9') {
      if (r.method == 'PUT') {
        writes.add(r);
        if (revoked) {
          return const AirmiusApiResponse(
            statusCode: 403,
            body: '{"message":"Verweigert"}',
          );
        }
      }
      return ok({'user': target, 'canChangeStatus': false});
    }
    expect(r.path, '/api/v1/admin/members');
    final q = Map<String, String>.of(r.query);
    reads.add(q);
    final n = int.parse(q['warnings_page'] ?? q['page'] ?? '1');
    final page = {
      'current_page': n,
      'last_page': 2,
      'data': [target],
    };
    return ok({
      'users': page,
      'inactiveUsers': page,
      'warningsMeta': {'current_page': n, 'last_page': 2, 'total': 26},
      'warnings': [
        {
          'id': 1,
          'user': target,
          'reason': 'Spät',
          'severity': 'high',
          'points': 3,
        },
      ],
      'warningCategories': ['older'],
    });
  }
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen,
  _MembersTransport transport, {
  String origin = 'https://example.test',
}) async {
  tester.view.physicalSize = const Size(320, 940);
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
        permissions: ['users.view', 'users.edit', 'system.manage'],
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
  testWidgets('An expired session hides an open user record and its draft', (
    tester,
  ) async {
    final api = _MembersTransport();
    await _pump(tester, const AdminMembersScreen(), api);
    final auth = AirmiusServicesScope.of(
      tester.element(find.byType(AdminMembersScreen)),
    ).authState;
    await tester.tap(find.text('Süd 🏀'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const ValueKey('member-field-bio')),
      'Privat 🏀',
    );
    api.signedOut = true;
    await auth.expireSession('test-token');
    await tester.pumpAndSettle();
    expect(find.text('Privat 🏀'), findsNothing);
    expect(find.byIcon(Icons.save_outlined), findsNothing);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('Süd 🏀'), findsNothing);
    expect(api.writes, isEmpty);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Warning editor keeps input and returns to a filtered page', (
    tester,
  ) async {
    final api = _MembersTransport();
    await _pump(tester, const AdminMembersScreen(), api);
    Future<void> tap(Finder x) async {
      await tester.ensureVisible(x);
      await tester.pumpAndSettle();
      await tester.tap(x);
      await tester.pumpAndSettle();
    }

    await tap(find.byType(ChoiceChip).at(1));
    await tester.enterText(
      find.byKey(const ValueKey('member-search')),
      'München',
    );
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    await tap(find.byKey(const ValueKey('member-warning-next')));
    await tap(find.text('Süd 🏀'));
    final bio = find.byKey(const ValueKey('member-field-bio'));
    await tester.enterText(bio, '🏀' * 1001);
    await tap(find.byIcon(Icons.save_outlined));
    expect(api.writes, isEmpty);
    expect(find.text('🏀' * 1001), findsOneWidget);
    await tester.enterText(bio, '🏀' * 1000);
    await tap(find.byIcon(Icons.save_outlined));
    expect(api.writes, hasLength(1));
    expect(api.writes.single.body?['bio'], '🏀' * 1000);
    expect(api.reads.last['warnings_page'], '2');
    expect(api.reads.last['warnings_q'], 'München');
    expect(find.text('Süd 🏀'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  testWidgets('Inactive users keep their page after cancel or denied write', (
    tester,
  ) async {
    final api = _MembersTransport();
    await _pump(tester, const AdminMembersScreen(), api);
    Future<void> tap(Finder x) async {
      await tester.ensureVisible(x);
      await tester.pumpAndSettle();
      await tester.tap(x);
      await tester.pumpAndSettle();
    }

    await tap(find.byType(ChoiceChip).at(2));
    expect(find.byKey(const ValueKey('member-status')), findsNothing);
    await tap(find.byKey(const ValueKey('member-next')));
    await tap(find.text('Süd 🏀'));
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(api.reads.last['inactive_page'], '2');
    expect(api.writes, isEmpty);
    await tap(find.text('Süd 🏀'));
    api.revoked = true;
    await tap(find.byIcon(Icons.save_outlined));
    expect(api.reads.last['inactive_page'], '2');
    expect(api.writes, hasLength(1));
    expect(find.byIcon(Icons.save_outlined), findsNothing);
    expect(
      tester.widget<ListTile>(find.widgetWithText(ListTile, 'Süd 🏀')).onTap,
      isNull,
    );
    expect(tester.takeException(), isNull);
  });
}
