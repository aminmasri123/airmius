import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/platform_admin_screen.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/screens/role_assignment_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Roles implements AirmiusApiTransport {
  _Roles(this.name);
  final String name;
  final reads = <AirmiusApiRequest>[];
  final writes = <AirmiusApiRequest>[];
  Completer<void>? delay;
  int status = 200;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') {
      writes.add(request);
      return AirmiusApiResponse(
        statusCode: status,
        body: jsonEncode({
          'message': 'QA denied',
          'data': {'roles': request.body?['roles']},
        }),
      );
    }
    reads.add(request);
    if (delay != null) await delay!.future;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'users': {
            'data': [
              {
                'id': 9,
                'name': name,
                'email': 'qa@example.test',
                'roles': ['qa_locked', 'qa_reader'],
              },
            ],
            'current_page': writes.isEmpty ? 3 : 2,
            'last_page': writes.isEmpty ? 3 : 2,
          },
          'roles': [
            {'name': 'qa_locked', 'can_assign': false},
            {'name': 'qa_reader', 'can_assign': true},
          ],
        },
      }),
    );
  }

  Widget app() => MaterialApp(
    home: RoleAssignmentScreen(
      client: AirmiusApiClient(
        baseUrl: 'https://airmius.test',
        token: name,
        transport: this,
      ),
      roleName: 'qa_reader',
    ),
  );
}

Future<void> _tap(WidgetTester tester, String text) async {
  final target = find.text(text);
  await tester.ensureVisible(target);
  await tester.tap(target);
  await tester.pumpAndSettle();
}

class _Interrupted implements AirmiusApiTransport {
  int calls = 0;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    calls++;
    throw StateError('QA lost response');
  }
}

class _Admin implements AirmiusApiTransport {
  final writes = <AirmiusApiRequest>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') writes.add(request);
    final data = request.path == '/api/v1/me'
        ? {
            'id': 1,
            'name': 'QA',
            'email': 'admin@example.test',
            'role': 'super_admin',
            'two_factor_enabled': true,
            'permissions': ['users.assign_roles'],
          }
        : {
            'abilities': {'roles_assign': true, 'permissions_create': true},
            'roles': [],
            'permission_groups': [],
          };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  testWidgets(
    'T35-01 T35-02 T35-12 permission creation validates and discards only on explicit approval',
    (tester) async {
      final api = _Admin();
      tester.view.physicalSize = const Size(760, 1500);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final tokens = AirmiusMemoryTokenStore();
      await tokens.write(
        AirmiusSession(
          token: 'test-token',
          locale: 'de',
          user: AirmiusUser(
            id: 1,
            name: 'QA',
            email: 'admin@example.test',
            role: 'super_admin',
            twoFactorEnabled: true,
            permissions: ['users.assign_roles'],
          ),
        ),
      );
      final container = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: api,
        tokenStore: tokens,
      );
      await container.authState.restore();
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: container,
            child: const MaterialApp(
              home: PlatformAdminScreen(initialSection: 'roles'),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final create = find.byIcon(Icons.key_outlined);
      expect(create, findsOneWidget);
      await tester.ensureVisible(create);
      await tester.pumpAndSettle();
      await tester.tap(create);
      await tester.pumpAndSettle();
      final fields = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(TextField),
      );
      final save = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(FilledButton),
      );
      await tester.enterText(fields.first, 'QA INVALID');
      await tester.pumpAndSettle();
      expect(tester.widget<FilledButton>(save).onPressed, isNull);
      await tester.enterText(fields.first, 'qa.valid');
      await tester.enterText(fields.last, 'x' * 256);
      await tester.pumpAndSettle();
      expect(tester.widget<FilledButton>(save).onPressed, isNull);
      await tester.enterText(fields.last, 'x' * 255);
      await tester.pumpAndSettle();
      expect(tester.widget<FilledButton>(save).onPressed, isNotNull);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      await _tap(tester, 'Verwerfen');
      expect(find.byType(AlertDialog), findsNothing);
      expect(api.writes, isEmpty);
    },
  );
  testWidgets(
    'T33-21 T35-04 T35-12 locked role remains checked and late page reloads after save',
    (tester) async {
      tester.view.physicalSize = const Size(360, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final api = _Roles('Aria');
      await tester.pumpWidget(api.app());
      await tester.pumpAndSettle();
      await _tap(tester, 'Nur dieser Rolle zugewiesene Personen');
      expect(api.reads.last.query['assigned_only'], '1');
      await _tap(tester, 'Aria');
      final locked = tester.widget<CheckboxListTile>(
        find.widgetWithText(CheckboxListTile, 'qa_locked'),
      );
      expect(locked.value, isTrue);
      expect(locked.onChanged, isNull);
      await _tap(tester, 'qa_reader');
      await _tap(tester, 'Andere Person wählen');
      await _tap(tester, 'Weiter bearbeiten');
      expect(api.writes, isEmpty);
      await _tap(tester, 'Rollen speichern');
      expect(api.writes.single.body, {
        'roles': ['qa_locked'],
        'expected_roles': ['qa_locked', 'qa_reader'],
      });
      await _tap(tester, 'Andere Person wählen');
      expect(api.reads.last.query['page'], '3');
      expect(find.text('2 / 2'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'T34-05 delayed old session and rejected update cannot expose an earlier selection',
    (tester) async {
      final old = _Roles('First')..delay = Completer<void>();
      final fresh = _Roles('Second')..status = 403;
      await tester.pumpWidget(old.app());
      await tester.pumpWidget(fresh.app());
      await tester.pumpAndSettle();
      old.delay!.complete();
      await tester.pumpAndSettle();
      expect(find.text('First'), findsNothing);
      await _tap(tester, 'Second');
      await _tap(tester, 'qa_reader');
      await _tap(tester, 'Rollen speichern');
      expect(fresh.writes, hasLength(1));
      expect(old.writes, isEmpty);
      expect(find.textContaining('Second'), findsNothing);
      expect(find.text('qa_locked'), findsNothing);
      expect(find.text('Rollen speichern'), findsNothing);
    },
  );
  test(
    'T33-21 access changes cannot be queued or replayed after lost responses',
    () async {
      final inner = _Interrupted();
      final queue = AirmiusQueuedTransport(
        inner: inner,
        timeout: const Duration(seconds: 1),
      )..offline = true;
      final requests = [
        for (final entry in {
          'roles': 'POST',
          'roles/7': 'DELETE',
          'role-assignments/9': 'PATCH',
          'permissions': 'POST',
        }.entries)
          AirmiusApiRequest(
            method: entry.value,
            path: '/api/v1/admin/platform/${entry.key}',
            body: const {'name': 'qa_role'},
          ),
      ];
      for (final req in requests) {
        expect((await queue.send(req)).statusCode, 503);
      }
      expect(queue.queue, isEmpty);
      expect(inner.calls, 0);
      queue.offline = false;
      for (final req in requests) {
        expect((await queue.send(req)).statusCode, 599);
      }
      expect(inner.calls, requests.length);
    },
  );
}
