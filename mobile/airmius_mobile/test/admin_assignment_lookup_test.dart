import 'dart:async';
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
  final requests = <AirmiusApiRequest>[];
  int? errorStatus;
  bool subscriptions = false;
  bool offline = false;
  Completer<AirmiusApiResponse>? delayedLookup;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'id': request.headers['Authorization'] == 'Bearer qa-A' ? 1 : 2,
            'name': 'QA',
            'email': 'qa@example.test',
          },
        }),
      );
    }
    if (request.method != 'GET') {
      return const AirmiusApiResponse(
        statusCode: 201,
        body: '{"data":{"saved":true}}',
      );
    }
    final kind = request.query['lookup'];
    if (kind != null && delayedLookup != null) return delayedLookup!.future;
    if (offline) throw TimeoutException('No connection');
    if (errorStatus != null) {
      return AirmiusApiResponse(
        statusCode: errorStatus!,
        body: '{"message":"Unavailable"}',
      );
    }
    final search = request.query['q'];
    final found = search == 'Zed' || search == 'Different';
    final id = kind == 'invoices'
        ? 805
        : kind == 'clubs'
        ? 505
        : search == 'Different'
        ? 304
        : 303;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode(
        kind != null
            ? {
                'data': [
                  if (found)
                    {
                      'id': id,
                      if (kind != 'invoices') 'name': '$search $kind',
                      if (kind == 'invoices') 'number': 'QA-805',
                      if (kind == 'users') 'email': 'user$id@example.test',
                    },
                ],
                'meta': {'last_page': found ? 1 : 11, 'total': found ? 1 : 251},
              }
            : {
                'data': {
                  'pagination': {
                    if (subscriptions)
                      for (final list in [
                        'user_subscriptions',
                        'pending_transfers',
                      ])
                        list: {
                          'current_page': int.parse(
                            request.query['${list}_page'] ?? '1',
                          ),
                          'last_page': 3,
                          'total': 51,
                          if (list == 'user_subscriptions')
                            'statuses': ['active', 'past_due'],
                        },
                    'subscription_invoices': {
                      'current_page': int.parse(
                        request.query['subscription_invoices_page'] ?? '1',
                      ),
                      'last_page': 2,
                      'total': 51,
                    },
                  },
                  'abilities': {
                    'subscriptions_manage': subscriptions,
                    'billing_manage': true,
                    'finance_edit': true,
                    'finance_view': true,
                  },
                  'options': {
                    'contract_categories': ['other'],
                    'contract_statuses': ['active'],
                    'billing_intervals': ['monthly'],
                    'payment_methods': ['invoice'],
                  },
                },
              },
      ),
    );
  }
}

Future<AirmiusServiceContainer> _mount(
  WidgetTester tester,
  _Transport transport,
  String section,
) async {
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
          home: AdminBackofficeScreen(initialSection: section),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return services;
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Finder _field(String key) => find.byKey(ValueKey(key));

Future<void> _pick(
  WidgetTester tester,
  _Transport transport,
  String kind,
  int id, {
  String name = 'Zed',
}) async {
  await _tap(tester, _field('select-$kind'));
  await _tap(tester, _field('lookup-next'));
  expect(transport.requests.last.query['page'], '2');
  await tester.enterText(_field('lookup-search'), name);
  await tester.testTextInput.receiveAction(TextInputAction.search);
  await tester.pumpAndSettle();
  expect(transport.requests.last.query, containsPair('page', '1'));
  expect(transport.requests.last.query, containsPair('q', name));
  await _tap(tester, _field('lookup-record-$id'));
}

void main() {
  testWidgets(
    'T33-21 subscription status and transfer search can be reset independently',
    (tester) async {
      final transport = _Transport()..subscriptions = true;
      await _mount(tester, transport, 'subscriptions');
      await _tap(tester, _field('user_subscriptions-next'));
      await _tap(tester, _field('pending_transfers-next'));
      await tester.enterText(_field('pending_transfers-search'), '  Ü-77  ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['pending_transfers_q'], 'Ü-77');
      expect(transport.requests.last.query['pending_transfers_page'], '1');
      expect(transport.requests.last.query['user_subscriptions_page'], '2');
      await _tap(tester, _field('user-subscriptions-status'));
      await _tap(tester, find.text('Payment overdue').last);
      expect(transport.requests.last.query['user_subscriptions_page'], '1');
      expect(
        transport.requests.last.query['user_subscriptions_status'],
        'past_due',
      );
      expect(transport.requests.last.query['pending_transfers_q'], 'Ü-77');
      await _tap(tester, _field('user_subscriptions-reset'));
      expect(
        transport.requests.last.query,
        isNot(contains('user_subscriptions_status')),
      );
      expect(transport.requests.last.query['pending_transfers_q'], 'Ü-77');
      expect(find.text('Payment overdue'), findsNothing);
      await _tap(tester, _field('pending_transfers-reset'));
      expect(
        transport.requests.last.query,
        isNot(contains('pending_transfers_q')),
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T33-21 subscription invoice search and status return to the first page',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport, 'billing');
      await _tap(tester, _field('subscription_invoices-next'));
      expect(transport.requests.last.query['subscription_invoices_page'], '2');
      await tester.enterText(_field('subscription_invoices-search'), 'A%7');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query['include_directory'], '0');
      expect(transport.requests.last.query['subscription_invoices_q'], 'A%7');
      expect(transport.requests.last.query['subscription_invoices_page'], '1');
      await _tap(tester, _field('subscription_invoices-next'));
      await _tap(tester, _field('subscription-invoices-status'));
      await _tap(tester, find.text('Open').last);
      expect(
        transport.requests.last.query['subscription_invoices_status'],
        'open',
      );
      expect(transport.requests.last.query['subscription_invoices_q'], 'A%7');
      expect(transport.requests.last.query['subscription_invoices_page'], '1');
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets('T33-21 invoice recipient switch submits the new club only', (
    tester,
  ) async {
    final transport = _Transport();
    await _mount(tester, transport, 'billing');
    await _tap(tester, find.text('New invoice'));
    await _pick(tester, transport, 'users', 303);
    await _tap(
      tester,
      find.descendant(
        of: find.byType(SegmentedButton<String>),
        matching: find.text('Club'),
      ),
    );
    expect(find.textContaining('Zed users'), findsNothing);
    await _pick(tester, transport, 'clubs', 505);
    final fields = find.descendant(
      of: find.byType(AlertDialog),
      matching: find.byType(TextField),
    );
    await tester.enterText(fields.at(0), 'QA');
    await tester.enterText(fields.at(1), '12');
    await _tap(tester, find.text('Save'));
    final post = transport.requests.singleWhere((r) => r.method == 'POST');
    expect(post.path, '/api/v1/admin/backoffice/invoices');
    expect(post.body, containsPair('user_id', null));
    expect(post.body, containsPair('club_id', 505));
    expect(tester.takeException(), isNull);
  });

  testWidgets('T34-05 a rejected refresh clears billing actions', (
    tester,
  ) async {
    final transport = _Transport();
    await _mount(tester, transport, 'billing');
    expect(find.text('Record payment'), findsOneWidget);
    transport.errorStatus = 403;
    await _tap(tester, find.byIcon(Icons.refresh_outlined).first);
    expect(find.text('Record payment'), findsNothing);
    expect(find.text('New invoice'), findsNothing);
  });

  testWidgets(
    'T34-05 a late private lookup cannot survive the next offline account',
    (tester) async {
      final transport = _Transport();
      final services = await _mount(tester, transport, 'billing');
      await services.authState.signInWithToken(token: 'qa-A');
      await tester.pumpAndSettle();
      await _tap(tester, find.text('New invoice'));
      await _pick(tester, transport, 'users', 303);
      final waiting = transport.delayedLookup = Completer<AirmiusApiResponse>();
      await tester.tap(_field('select-users'));
      await tester.pump();
      await tester.pump(const Duration(milliseconds: 500));
      transport.offline = true;
      await services.authState.signInWithToken(token: 'qa-B');
      expect(services.authState.session?.token, 'qa-B');
      await tester.pump();
      waiting.complete(
        const AirmiusApiResponse(
          statusCode: 200,
          body:
              '{"data":[{"id":7,"name":"Private A"}],"meta":{"total":1,"last_page":1}}',
        ),
      );
      await tester.pumpAndSettle();
      expect(find.textContaining('Private A'), findsNothing);
      expect(find.byType(AlertDialog), findsNothing);
      expect(find.text('New invoice'), findsNothing);
      expect(transport.requests.where((r) => r.method == 'POST'), isEmpty);
      expect(transport.requests.last.headers['Authorization'], 'Bearer qa-B');
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'T33-21 changing the payer clears the linked invoice and scopes a new search',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport, 'billing');
      await _tap(tester, find.text('Record payment'));
      expect(
        tester.widget<OutlinedButton>(_field('select-invoices')).onPressed,
        isNull,
      );
      await _pick(tester, transport, 'users', 303);
      await _pick(tester, transport, 'clubs', 505);
      await _pick(tester, transport, 'invoices', 805);
      expect(transport.requests.last.query, containsPair('club_id', '505'));
      expect(transport.requests.last.query, containsPair('user_id', '303'));
      expect(find.textContaining('QA-805'), findsOneWidget);
      await _pick(tester, transport, 'users', 304, name: 'Different');
      expect(find.textContaining('QA-805'), findsNothing);
      await _pick(tester, transport, 'invoices', 805);
      expect(transport.requests.last.query, containsPair('user_id', '304'));
      await tester.enterText(
        find
            .descendant(
              of: find.byType(AlertDialog),
              matching: find.byType(TextField),
            )
            .first,
        '12',
      );
      await _tap(tester, find.text('Save'));
      final post = transport.requests.singleWhere((r) => r.method == 'POST');
      expect(post.path, '/api/v1/admin/backoffice/payments');
      expect(post.body, containsPair('invoice_id', 805));
      expect(post.body, containsPair('user_id', 304));
      expect(post.body, containsPair('club_id', 505));
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets('T33-21 contract assignee search, removal and submission', (
    tester,
  ) async {
    final transport = _Transport();
    await _mount(tester, transport, 'contracts');
    await _tap(tester, find.text('New contract'));
    await tester.enterText(
      find
          .descendant(
            of: find.byType(AlertDialog),
            matching: find.byType(TextField),
          )
          .first,
      'QA operating',
    );
    await _pick(tester, transport, 'users', 303);
    expect(find.textContaining('Zed users'), findsOneWidget);
    await _tap(tester, find.text('Unassigned'));
    expect(find.textContaining('Zed users'), findsNothing);
    await _pick(tester, transport, 'users', 304, name: 'Different');
    await _tap(tester, find.text('Save'));
    expect(transport.requests.where((r) => r.method == 'POST'), isEmpty);
    await tester.enterText(_field('contract-amount'), '0');
    await _tap(tester, find.text('Save'));
    final post = transport.requests.singleWhere((r) => r.method == 'POST');
    expect(post.path, '/api/v1/admin/backoffice/contracts');
    expect(post.body, containsPair('owner_user_id', 304));
    expect(tester.takeException(), isNull);
  });
}
