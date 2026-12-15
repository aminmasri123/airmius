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
  bool paid = false;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'POST') {
      expect(
        request.path,
        '/api/v1/admin/backoffice/subscription-invoices/42/mark-paid',
      );
      expect(paid, isFalse);
      paid = true;
      return const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"saved":true}}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'abilities': {'subscriptions_manage': true},
          'subscription_invoices': [
            {
              'id': 41,
              'number': 'QA-41',
              'amount_cents': 955,
              'currency': 'EUR',
              'status': 'cancelled',
            },
            {
              'id': 42,
              'number': 'QA-42',
              'amount_cents': 950,
              'currency': 'EUR',
              'status': paid ? 'paid' : 'open',
              'club': {'name': 'QA Club'},
            },
            {
              'id': 43,
              'number': 'QA-43',
              'amount_cents': 955,
              'currency': 'EUR',
              'status': 'paid',
            },
          ],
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
          home: const AdminBackofficeScreen(initialSection: 'billing'),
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
  testWidgets(
    'T33-13 only payable subscription invoices offer a confirmation for the selected club',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport);
      final confirm = find.widgetWithText(FilledButton, 'Confirm payment');
      expect(confirm, findsOneWidget);
      await _tap(tester, confirm);
      final dialog = find.byType(AlertDialog);
      expect(
        find.descendant(of: dialog, matching: find.textContaining('QA-42')),
        findsOneWidget,
      );
      expect(
        find.descendant(of: dialog, matching: find.textContaining('QA Club')),
        findsOneWidget,
      );
      expect(
        find.descendant(of: dialog, matching: find.textContaining('9.50')),
        findsOneWidget,
      );
      await _tap(
        tester,
        find.descendant(of: dialog, matching: find.text('Cancel')),
      );
      expect(transport.paid, isFalse);
      await _tap(tester, confirm);
      await _tap(tester, find.descendant(of: dialog, matching: confirm));
      expect(transport.paid, isTrue);
      expect(confirm, findsNothing);
      expect(tester.takeException(), isNull);
    },
  );
}
