import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_backoffice_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  final writes = <AirmiusApiRequest>[];
  static const user = {
    'id': 72,
    'name': 'QA Owner',
    'email': 'owner@example.test',
  };
  static const first = {
    'id': 11,
    'name': 'Personal',
    'target_actor': 'sportler',
    'monthly_price_cents': 1050,
    'yearly_price_cents': 10000,
  };
  static const second = {
    'id': 12,
    'name': 'Teams',
    'target_actor': 'verein',
    'monthly_price_cents': 900,
    'yearly_price_cents': 9000,
  };
  static const subscription = {
    'id': 92,
    'user': user,
    'plan': first,
    'status': 'active',
    'payment_provider': 'manual',
    'current_period_ends_at': '2029-01-12',
    'trial_ends_at': '2028-02-08',
  };
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') writes.add(request);
    if (request.query['lookup'] == 'subscription_clubs') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [
            {'id': 13, 'name': 'QA Club', 'subscriptions': []},
          ],
          'meta': {'total': 1, 'current_page': 1, 'last_page': 1},
        }),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'abilities': {'subscriptions_manage': true},
          'plans': [first, second],
          'user_subscriptions': [subscription],
        },
      }),
    );
  }
}

Future<void> _mount(WidgetTester tester, _Transport transport) async {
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
        child: MaterialApp(
          home: const AdminBackofficeScreen(initialSection: 'subscriptions'),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  Finder key(String s) => find.byKey(ValueKey(s));
  testWidgets(
    'T33-21 an existing subscription keeps its id, dates and provider',
    (tester) async {
      final api = _Transport();
      await _mount(tester, api);
      await _tap(tester, key('edit-subscription-false-92'));
      final select = tester.widget<DropdownButtonFormField<int>>(
        find.byType(DropdownButtonFormField<int>),
      );
      expect(select.initialValue, 11);
      await _tap(tester, key('confirm-assignment'));
      expect(
        api.writes.single.path,
        '/api/v1/admin/backoffice/users/72/subscription',
      );
      expect(api.writes.single.body, {
        'subscription_plan_id': 11,
        'status': 'active',
        'user_subscription_id': 92,
        'payment_provider': 'manual',
        'current_period_ends_at': '2029-01-12',
        'trial_ends_at': '2028-02-08',
      });
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'T33-21 changing to a club resets owner and only offers club plans',
    (tester) async {
      final api = _Transport();
      await _mount(tester, api);
      await _tap(tester, find.byIcon(Icons.add_circle_outline).first);
      final dropdown = find.byType(DropdownButtonFormField<int>);
      expect(
        tester.widget<DropdownButtonFormField<int>>(dropdown).initialValue,
        11,
      );
      await _tap(tester, find.text('Club').last);
      expect(
        tester.widget<DropdownButtonFormField<int>>(dropdown).initialValue,
        12,
      );
      expect(
        tester.widget<FilledButton>(key('confirm-assignment')).onPressed,
        isNull,
      );
      await _tap(tester, key('select-subscription_clubs'));
      await _tap(tester, key('lookup-record-13'));
      await _tap(tester, key('confirm-assignment'));
      expect(
        api.writes.single.path,
        '/api/v1/admin/backoffice/clubs/13/subscription',
      );
      expect(api.writes.single.body?['subscription_plan_id'], 12);
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'T35-02 plan filter and invalid amounts never turn a plan into a free one',
    (tester) async {
      final api = _Transport();
      await _mount(tester, api);
      await _tap(tester, key('plans-filter-'));
      await _tap(tester, find.text('Clubs').last);
      expect(find.text('Teams'), findsOneWidget);
      await _tap(tester, find.byIcon(Icons.edit_outlined).first);
      final fields = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(TextFormField),
      );
      await tester.enterText(fields.first, 'abc');
      await _tap(tester, find.text('Save'));
      expect(api.writes, isEmpty);
      expect(find.byType(AlertDialog), findsOneWidget);
      await tester.enterText(fields.first, '12,34');
      await _tap(tester, key('edit-plan-target'));
      await _tap(tester, find.text('Parents').last);
      await _tap(tester, find.text('Save'));
      expect(api.writes.single.body?['monthly_price_cents'], 1234);
      expect(api.writes.single.body?['target_actor'], 'eltern');
    },
  );
  test('T33-21 administrative changes are not persisted offline', () async {
    final api = _Transport();
    final queue = AirmiusQueuedTransport(
      inner: api,
      timeout: const Duration(seconds: 1),
    )..offline = true;
    for (final path in [
      'users/7/subscription',
      'clubs/7/subscription',
      'transfers/2/mark-paid',
      'subscription-invoices/4/mark-paid',
      'plans/9',
      'user-subscriptions/8/renew',
      'club-subscriptions/7/cancel',
    ]) {
      final response = await queue.send(
        AirmiusApiRequest(
          method: 'POST',
          path: '/api/v1/admin/backoffice/$path',
        ),
      );
      expect(response.statusCode, 503);
    }
    expect(queue.queue, isEmpty);
    expect(api.writes, isEmpty);
  });
}
