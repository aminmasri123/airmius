import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_module_access.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_backoffice_screen.dart';
import 'package:airmius/screens/editorial_management_screen.dart';
import 'package:airmius/screens/platform_admin_screen.dart';
import 'package:airmius/screens/trainer_cockpit_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
    'trainer periods reload metrics and preserve current empty warning',
    (tester) async {
      final transport = _ParityTransport();
      await _pump(tester, transport, const TrainerCockpitScreen());
      expect(find.text('Noch keine Trainingsdaten'), findsOneWidget);
      expect(find.text('Kein Vergleich verfügbar'), findsOneWidget);
      expect(find.text('Aktuell keine Warnsignale'), findsNothing);
      expect(find.text('Keine Belastungseinschätzung möglich'), findsOneWidget);
      for (final period in ['month', 'year']) {
        final choice = find.widgetWithText(
          ChoiceChip,
          period == 'month' ? 'Monat' : 'Jahr',
        );
        await tester.ensureVisible(choice);
        await tester.pumpAndSettle();
        await tester.tap(choice);
        await tester.pumpAndSettle();
        expect(transport.requests.last.query['period'], period);
        expect(find.text(period == 'month' ? '90' : '600'), findsOneWidget);
        expect(find.text('100%'), findsOneWidget);
        expect(find.text('Noch keine Trainingsdaten'), findsNothing);
        expect(
          find.text('Keine Belastungseinschätzung möglich'),
          findsOneWidget,
        );
        expect(tester.takeException(), isNull);
      }
      final week = find.widgetWithText(ChoiceChip, 'Woche');
      await tester.ensureVisible(week);
      await tester.pumpAndSettle();
      await tester.tap(week);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['period'], 'week');
      expect(find.text('Kein Vergleich verfügbar'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'commerce invoice receipt requires actual method and confirmation',
    (tester) async {
      final transport = _ParityTransport(paymentTest: true);
      await _pump(
        tester,
        transport,
        const AdminBackofficeScreen(initialSection: 'billing'),
      );
      final action = find.text('Zahlungseingang bestätigen');
      await tester.ensureVisible(action);
      await tester.pumpAndSettle();
      await tester.tap(action);
      await tester.pumpAndSettle();
      final button = find
          .widgetWithText(FilledButton, 'Zahlungseingang bestätigen')
          .last;
      expect(tester.widget<FilledButton>(button).onPressed, isNull);
      await tester.tap(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.byType(DropdownButtonFormField<String>),
        ),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('Barzahlung').last);
      await tester.pumpAndSettle();
      expect(tester.widget<FilledButton>(button).onPressed, isNull);
      await tester.tap(find.byType(CheckboxListTile));
      await tester.pumpAndSettle();
      await tester.tap(button);
      await tester.pumpAndSettle();
      final request = transport.requests.singleWhere(
        (r) => r.path.endsWith('/10/mark-paid'),
      );
      expect(request.body, containsPair('payment_method', 'cash'));
      expect(request.body, containsPair('confirmed', true));
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('editorial search and status reset pagination', (tester) async {
    final transport = _ParityTransport();
    await _pump(tester, transport, const EditorialManagementScreen());
    await tester.ensureVisible(find.byIcon(Icons.chevron_right));
    await tester.tap(find.byIcon(Icons.chevron_right));
    await tester.pumpAndSettle();
    expect(transport.requests.last.query['page'], '2');
    await tester.enterText(find.byType(TextField), 'Article');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(transport.requests.last.query, containsPair('q', 'Article'));
    expect(transport.requests.last.query['page'], '1');
    await tester.ensureVisible(find.widgetWithText(ChoiceChip, 'Entwurf'));
    await tester.tap(find.widgetWithText(ChoiceChip, 'Entwurf'));
    await tester.pumpAndSettle();
    expect(transport.requests.last.query['status'], 'draft');
    expect(transport.requests.last.query['page'], '1');
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'contracts paginate and search without write controls for readers',
    (tester) async {
      final transport = _ParityTransport();
      await _pump(
        tester,
        transport,
        const AdminBackofficeScreen(initialSection: 'contracts'),
      );
      await tester.ensureVisible(find.byIcon(Icons.chevron_right));
      await tester.pumpAndSettle();
      await tester.tap(find.byIcon(Icons.chevron_right));
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['contracts_page'], '2');
      await tester.enterText(find.byType(TextField), 'REF-22');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['contracts_q'], 'REF-22');
      expect(transport.requests.last.query['contracts_page'], '1');
      expect(find.byIcon(Icons.add_circle_outline), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'role managers can read all permissions and only grant selectable permissions',
    (tester) async {
      final transport = _ParityTransport(
        permission: 'users.assign_roles',
        roleFixture: true,
      );
      await _pump(
        tester,
        transport,
        const PlatformAdminScreen(initialSection: 'roles'),
        authenticate: true,
      );
      final assignment = find.ancestor(
        of: find.byIcon(Icons.person_add_alt),
        matching: find.byWidgetPredicate((w) => w is OutlinedButton),
      );
      expect(tester.widget<OutlinedButton>(assignment).onPressed, isNull);
      final details = find.byIcon(Icons.list_alt_outlined);
      await tester.ensureVisible(details);
      await tester.pumpAndSettle();
      await tester.tap(details);
      await tester.pumpAndSettle();
      expect(find.text('qa.permission_7'), findsOneWidget);
      expect(find.text('Last assigned permission'), findsOneWidget);
      await tester.tap(find.byType(CloseButton).last);
      await tester.pumpAndSettle();
      final create = find.byIcon(Icons.add_moderator_outlined);
      await tester.ensureVisible(create);
      await tester.pumpAndSettle();
      await tester.tap(create);
      await tester.pumpAndSettle();
      final group = find.text('QA');
      await tester.ensureVisible(group);
      await tester.pumpAndSettle();
      await tester.tap(group);
      await tester.pumpAndSettle();
      final allowed = find.widgetWithText(CheckboxListTile, 'qa.read');
      expect(
        tester
            .widget<CheckboxListTile>(
              find.widgetWithText(CheckboxListTile, 'qa.hidden'),
            )
            .onChanged,
        isNull,
      );
      await tester.ensureVisible(allowed);
      await tester.pumpAndSettle();
      await tester.tap(allowed);
      await tester.pumpAndSettle();
      expect(tester.widget<CheckboxListTile>(allowed).value, isTrue);
      expect(tester.takeException(), isNull);
    },
  );

  for (final section in ['roles', 'moderation']) {
    testWidgets('$section specialist sees only their platform section', (
      tester,
    ) async {
      final transport = _ParityTransport(
        permission: section == 'roles'
            ? 'users.assign_roles'
            : 'moderation.manage',
      );
      await _pump(
        tester,
        transport,
        PlatformAdminScreen(initialSection: section),
        authenticate: true,
      );
      expect(
        transport.requests.any(
          (request) => request.path == '/api/v1/admin/platform',
        ),
        isTrue,
      );
      if (section == 'moderation') {
        expect(
          find.byKey(const ValueKey('moderation-reports')),
          findsOneWidget,
        );
        expect(find.byKey(const ValueKey('moderation-flags')), findsOneWidget);
        expect(find.widgetWithText(AppBar, 'Moderation'), findsOneWidget);
        return;
      }
      expect(find.byType(ChoiceChip), findsOneWidget);
      expect(
        find.widgetWithText(
          ChoiceChip,
          section == 'roles' ? 'Rollen & Rechte' : 'Moderation',
        ),
        findsOneWidget,
      );
      expect(tester.takeException(), isNull);
    });
  }

  test(
    'specialist access does not grant platform or other specialist access',
    () {
      const roleManager = AirmiusUser(
        id: 1,
        name: 'Role manager',
        email: 'roles@example.test',
        role: 'member',
        permissions: ['users.assign_roles'],
      );
      expect(
        AirmiusModuleAccess.canOpenPlatformSection(roleManager, 'roles'),
        isTrue,
      );
      expect(
        AirmiusModuleAccess.canOpenPlatformSection(roleManager, 'users'),
        isFalse,
      );
      expect(
        AirmiusModuleAccess.canOpenPlatformSection(roleManager, 'moderation'),
        isFalse,
      );
      const adminWithoutTwoFactor = AirmiusUser(
        id: 2,
        name: 'Admin',
        email: 'admin@example.test',
        role: 'admin',
        roles: ['admin'],
        permissions: ['system.manage', 'users.assign_roles'],
      );
      expect(
        AirmiusModuleAccess.canOpenPlatformSection(
          adminWithoutTwoFactor,
          'roles',
        ),
        isFalse,
      );
    },
  );
}

Future<void> _pump(
  WidgetTester tester,
  _ParityTransport transport,
  Widget screen, {
  bool authenticate = false,
}) async {
  tester.view.physicalSize = const Size(390, 1200);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final tokens = AirmiusMemoryTokenStore();
  if (authenticate) {
    await tokens.write(
      AirmiusSession(
        token: 'test-token',
        locale: 'de',
        user: AirmiusUser(
          id: 1,
          name: 'Specialist',
          email: 'specialist@example.test',
          role: 'member',
          permissions: [transport.permission],
        ),
      ),
    );
  }
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: tokens,
  );
  if (authenticate) await container.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: const TextScaler.linear(1.3)),
            child: child!,
          ),
          home: screen,
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

class _ParityTransport implements AirmiusApiTransport {
  _ParityTransport({
    this.permission = 'finance.view',
    this.paymentTest = false,
    this.roleFixture = false,
  });
  final String permission;
  final bool paymentTest;
  final bool roleFixture;
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final Object body;
    if (request.path == '/api/v1/trainer-cockpit') {
      final period = request.query['period'] ?? 'week';
      body = {
        'data': {
          'teams': [
            {'id': 1, 'name': 'Testteam'},
          ],
          'coachWeekly': {
            'current_week': {'session_count': 0},
            'risk_level': 'empty',
          },
          'coachPeriod': {
            'period': period,
            'from': '2026-01-01',
            'to': '2026-11-27',
            'previous_from': '2025-01-01',
            'previous_to': '2025-12-31',
            'current': {
              'session_count': period == 'week' ? 0 : 2,
              'duration_minutes': period == 'week'
                  ? 0
                  : (period == 'month' ? 90 : 600),
              'average_rpe': period == 'week' ? null : 6,
            },
            'sessions_percent': period == 'week' ? null : 100,
          },
        },
      };
    } else if (request.path == '/api/v1/me') {
      body = {
        'data': {
          'id': 1,
          'name': 'Specialist',
          'email': 'specialist@example.test',
          'permissions': [permission],
        },
      };
    } else if (request.path == '/api/v1/editorial/posts') {
      body = {
        'data': [],
        'categories': [],
        'can': {},
        'meta': {
          'current_page': int.parse(request.query['page'] ?? '1'),
          'last_page': 2,
          'total': 31,
        },
      };
    } else if (request.path == '/api/v1/admin/backoffice') {
      body = {
        'data': {
          'abilities': {
            'finance_view': true,
            'finance_edit': false,
            'billing_manage': paymentTest,
          },
          'invoices': paymentTest
              ? [
                  {
                    'raw_id': 10,
                    'type': 'commerce',
                    'number': 'Bestellung #10',
                    'amount_display': '20,00 EUR',
                    'status': 'awaiting_transfer',
                    'can_confirm_payment': true,
                  },
                ]
              : [],
          'contracts': [],
          'contracts_meta': {
            'current_page': int.parse(request.query['contracts_page'] ?? '1'),
            'last_page': 2,
            'total': 21,
          },
          'options': {
            'contract_statuses': ['active', 'cancelled'],
            'contract_categories': ['other'],
          },
        },
      };
    } else {
      body = {
        'data': {
          'abilities': {
            'roles_assign': permission == 'users.assign_roles',
            'moderation_manage': permission == 'moderation.manage',
            'system_manage': false,
          },
          'roles': [
            if (roleFixture)
              {
                'id': 42,
                'name': 'qa_protected',
                'is_system': true,
                'can_edit': false,
                'can_assign': false,
                'can_delete': false,
                'permissions': [
                  for (var i = 1; i <= 7; i++)
                    {
                      'name': 'qa.permission_$i',
                      if (i == 7) 'description': 'Last assigned permission',
                    },
                ],
              },
          ],
          'permission_groups': [
            if (roleFixture)
              {
                'group': 'QA',
                'items': [
                  {'name': 'qa.read', 'selectable': true},
                  {'name': 'qa.hidden', 'selectable': false},
                ],
              },
          ],
          'moderation': {},
        },
      };
    }
    return AirmiusApiResponse(statusCode: 200, body: jsonEncode(body));
  }
}
