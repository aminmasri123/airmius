import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_commerce_operations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport extends AirmiusApiTransport {
  int payments = 0;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    const payout = {
      'id': 42,
      'reference': 'QA-PAY-42',
      'currency': 'EUR',
      'amount_cents': 2880,
    };
    final Map<String, dynamic> data;
    if (request.path.endsWith('/payouts/42/paid')) {
      expect(request.method, 'PATCH');
      expect(++payments, 1);
      data = {...payout, 'status': 'paid'};
    } else if (request.path.endsWith('/catalog')) {
      data = {
        'audit_logs': [
          if (payments == 1)
            {
              'id': 1,
              'auditable_id': 42,
              'action': 'payout.paid',
              'after': payout,
            },
          {
            'id': 2,
            'auditable_id': 36,
            'action': 'payout.paid',
            'after': {'status': 'paid'},
          },
        ],
      };
    } else {
      data = {
        'payouts': [
          {...payout, 'status': payments == 0 ? 'requested' : 'paid'},
        ],
      };
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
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
        child: MaterialApp(home: const AdminCommerceOperationsScreen()),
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
  testWidgets(
    'T33-15 payout confirmation can be cancelled and the audit identifies one paid order',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport);
      await _tap(tester, find.widgetWithText(ChoiceChip, 'Payouts'));
      await _tap(tester, find.text('Mark paid'));
      await _tap(tester, find.text('Cancel'));
      expect(transport.payments, 0);
      await _tap(tester, find.text('Mark paid'));
      await _tap(tester, find.text('Save'));
      expect(transport.payments, 1);
      expect(find.text('Mark paid'), findsNothing);
      await _tap(tester, find.widgetWithText(ChoiceChip, 'Audit Timeline'));
      expect(find.textContaining('QA-PAY-42 · '), findsOneWidget);
      expect(find.textContaining('28.80'), findsOneWidget);
      expect(find.textContaining('#36'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
