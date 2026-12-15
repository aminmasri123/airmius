import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/outfit_operations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Outfits implements AirmiusApiTransport {
  final changes = <AirmiusJson>[];
  final plan = <String, dynamic>{
    'id': 102,
    'name': 'Late Box',
    'sports': ['retired'],
    'currency': 'EUR',
    'monthly_price_cents': 1499,
    'items_per_box': 3,
    'branding_type': 'none',
    'is_active': true,
    'is_public': true,
  };
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'PUT') {
      expect(request.path, '/api/v1/admin/outfits/plans/102');
      final patch = Map<String, dynamic>.from(request.body as Map);
      changes.add(patch);
      plan.addAll(patch);
    } else {
      expect(request.path, '/api/v1/admin/outfits');
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'plans': [
            for (int id = 1; id <= 101; id++) {'id': id, 'name': 'Other $id'},
            plan,
          ],
          'sponsors': [
            for (int id = 1; id <= 501; id++)
              {'id': id, 'name': 'Outfit Partner $id'},
          ],
          'sports': [
            for (int id = 1; id <= 501; id++)
              {'id': id, 'name': 'Game $id', 'slug': 'game-$id'},
          ],
        },
      }),
    );
  }
}

Future<void> _mount(WidgetTester tester, AirmiusApiTransport transport) async {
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
        child: const MaterialApp(home: OutfitOperationsScreen()),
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

Finder _key(String key) => find.byKey(ValueKey('outfit-$key'));

class _Actions implements AirmiusApiTransport {
  int reminders = 2;
  String status = 'open';
  String note = 'QA-Web';
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.method == 'POST') {
      expect(
        request.path,
        '/api/v1/admin/outfits/subscriptions/101/payment-reminder',
      );
      reminders++;
    }
    if (request.method == 'PUT') {
      expect(request.path, '/api/v1/admin/outfits/deliveries/151/issue');
      status = request.body!['issue_status'];
      note = request.body!['issue_admin_note'];
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'pagination': {
            'subscriptions': {
              'current_page': int.parse(
                request.query['subscriptions_page'] ?? '1',
              ),
              'last_page': 5,
            },
            'deliveries': {
              'current_page': int.parse(
                request.query['deliveries_page'] ?? '1',
              ),
              'last_page': 7,
            },
          },
          'subscriptions': [
            if (request.query['subscriptions_page'] == '5')
              {
                'id': 101,
                'plan': {'name': 'Last subscription'},
                'payment_status': 'pending',
                'status': 'pending_payment',
                'can_send_payment_reminder': reminders < 3,
              },
          ],
          'deliveries': [
            if (request.query['deliveries_page'] == '7')
              {
                'id': 151,
                'status': 'preparing',
                'subscription': {
                  'plan': {'name': 'Last delivery'},
                },
                'issue': {'status': status, 'admin_note': note},
              },
          ],
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'T33-21 reminder and delivery issue mutations reload the original late pages',
    (tester) async {
      final api = _Actions();
      await _mount(tester, api);
      for (var i = 0; i < 4; i++) {
        await _tap(tester, find.byTooltip('Next page'));
      }
      await _tap(tester, find.text('Send reminder'));
      await _tap(tester, find.text('Confirm'));
      expect(api.reminders, 3);
      expect(find.text('Send reminder'), findsNothing);
      expect(find.text('Last subscription'), findsOneWidget);
      await _tap(tester, find.widgetWithText(ChoiceChip, 'Deliveries'));
      for (var i = 0; i < 6; i++) {
        await _tap(tester, find.byTooltip('Next page'));
      }
      await _tap(tester, find.text('Issue'));
      expect(find.text('Customer-visible reply'), findsOneWidget);
      await tester.enterText(
        find.widgetWithText(TextFormField, 'QA-Web'),
        'QA-App',
      );
      await _tap(tester, find.text('Open').last);
      await _tap(tester, find.text('Resolved').last);
      await _tap(tester, find.text('Save'));
      expect(api.requests.last.query['subscriptions_page'], '5');
      expect(api.requests.last.query['deliveries_page'], '7');
      expect(api.note, 'QA-App');
      expect(api.status, 'resolved');
      expect(find.text('Last delivery'), findsOneWidget);
      expect(find.textContaining('Issue: Resolved'), findsOneWidget);
      await _tap(tester, find.text('Issue'));
      expect(find.text('QA-App'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
    },
  );
  testWidgets(
    'T33-21 a late outfit plan keeps its retired sport, links and removes the last sponsor and sport',
    (tester) async {
      final api = _Outfits();
      await _mount(tester, api);
      await _tap(tester, find.widgetWithText(ChoiceChip, 'Plans'));
      expect(find.textContaining('Late Box'), findsNothing);
      await tester.enterText(_key('plan-search'), 'Late Box');
      await tester.pumpAndSettle();
      expect(find.text('Late Box · #102'), findsOneWidget);
      await _tap(tester, find.text('Edit'));
      expect(
        find.textContaining('retired · Not in the active catalog'),
        findsOneWidget,
      );
      for (final kind in ['sponsor', 'sport']) {
        await _tap(tester, _key(kind));
        await tester.enterText(_key('choice-search'), '501');
        await tester.pumpAndSettle();
        await _tap(tester, _key('choice-501'));
      }
      await _tap(tester, find.text('Save'));
      expect(api.changes.single['sports'], ['retired', 'game-501']);
      expect(api.changes.single['sponsor_id'], 501);
      expect(api.changes.single['monthly_price_cents'], 1499);
      await _tap(tester, find.text('Edit'));
      expect(find.textContaining('Outfit Partner 501'), findsWidgets);
      await _tap(tester, _key('clear-sponsor'));
      await _tap(tester, _key('remove-retired'));
      await _tap(tester, _key('remove-game-501'));
      await _tap(tester, find.text('Save'));
      expect(api.changes, hasLength(2));
      expect(api.changes.last.containsKey('sponsor_id'), isTrue);
      expect(api.changes.last['sponsor_id'], isNull);
      expect(api.changes.last['sports'], isEmpty);
      expect(tester.takeException(), isNull);
    },
  );
}
