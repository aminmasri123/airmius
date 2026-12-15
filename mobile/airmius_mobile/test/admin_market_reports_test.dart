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
  bool allowed = true;
  bool reports = true;
  final queries = <Map<String, String>>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (!allowed) {
      return const AirmiusApiResponse(
        statusCode: 403,
        body: '{"message":"No access"}',
      );
    }
    final catalog = request.path.endsWith('/catalog');
    if (catalog) queries.add(request.query);
    final second = request.query['seller_reports_page'] == '2';
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          if (catalog && reports) ...{
            'seller_reports': [
              {
                'product_id': 123,
                'title': second ? 'Oldest 🏓' : 'Latest',
                'seller': 'Store',
                'status': 'archived',
                'manages_stock': true,
                'stock_quantity': 11,
                'low_stock': true,
                'inventories': [
                  {
                    'warehouse_name': 'West',
                    'country_code': 'FR',
                    'available_quantity': 1,
                  },
                ],
              },
            ],
            'pagination': {
              'seller_reports': {
                'current_page': second ? 2 : 1,
                'last_page': 2,
                'total': 21,
                'statuses': ['published', 'archived'],
              },
            },
          },
        },
      }),
    );
  }
}

Future<void> _mount(WidgetTester tester, _Transport transport) async {
  await tester.binding.setSurfaceSize(const Size(320, 640));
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
    'Seller report paginates, filters and clears the last visible records on permission loss',
    (tester) async {
      final transport = _Transport();
      await _mount(tester, transport);
      await _tap(tester, find.widgetWithText(ChoiceChip, 'Seller report'));
      expect(find.text('Latest'), findsOneWidget);
      expect(find.text('Low stock'), findsOneWidget);
      expect(find.text('West · FR · Available 1'), findsOneWidget);
      await _tap(
        tester,
        find.byKey(const ValueKey('commerce-seller_reports-next')),
      );
      expect(find.text('Oldest 🏓'), findsOneWidget);
      await _tap(
        tester,
        find.byKey(const ValueKey('commerce-seller_reports-status-')),
      );
      await _tap(tester, find.text('archived').last);
      expect(transport.queries.last['seller_reports_status'], 'archived');
      expect(transport.queries.last['seller_reports_page'], '1');
      expect(find.text('Oldest 🏓'), findsNothing);
      transport.allowed = false;
      await _tap(tester, find.byIcon(Icons.refresh_outlined).first);
      expect(find.text('Latest'), findsNothing);
      expect(find.text('West · FR · Available 1'), findsNothing);
      expect(
        find.byKey(const ValueKey('commerce-seller_reports-search')),
        findsNothing,
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('A catalog without seller access never offers a seller report', (
    tester,
  ) async {
    await _mount(tester, _Transport()..reports = false);
    expect(find.text('Seller report'), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
