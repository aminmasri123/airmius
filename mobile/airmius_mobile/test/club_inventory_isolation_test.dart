import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_asset_inventory_checkout_suite_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('scoped item rights and failed switch clear previous inventory', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(360, 800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    final transport = _InventoryTransport();
    await _mount(tester, transport);
    expect(find.text('Ball A'), findsOneWidget);
    expect(find.byIcon(Icons.add_circle_outline), findsNothing);
    expect(find.byIcon(Icons.swap_vert_outlined), findsNothing);
    expect(find.byIcon(Icons.qr_code_2_outlined), findsNothing);
    await tester.tap(find.byType(DropdownButtonFormField<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Club B').last);
    await tester.pumpAndSettle();
    expect(transport.requests.any((r) => r.path.contains('/clubs/8/')), isTrue);
    expect(find.text('Ball A'), findsNothing);
    expect(find.byIcon(Icons.add_circle_outline), findsNothing);
  });
}

Future<void> _mount(WidgetTester tester, _InventoryTransport transport) async {
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: const MaterialApp(home: ClubAssetInventoryCheckoutSuiteScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

class _InventoryTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path.contains('/clubs/8/')) {
      return _response({'message': 'Kein Zugriff'}, statusCode: 403);
    }
    if (!request.path.contains('inventory')) {
      return _response({
        'data': [
          {'id': 7, 'name': 'Club A'},
          {'id': 8, 'name': 'Club B'},
        ],
      });
    }
    return _response({
      'data': {
        'can_manage': true,
        'can_create': false,
        'items': [
          {
            'id': 42,
            'name': 'Ball A',
            'can_edit': false,
            'can_checkout': false,
            'is_loanable': false,
            'quantity_total': 2,
            'quantity_available': 2,
            'status': 'active',
            'condition': 'good',
          },
        ],
        'loans': [],
        'maintenance': [],
      },
    });
  }

  AirmiusApiResponse _response(
    Map<String, dynamic> body, {
    int statusCode = 200,
  }) => AirmiusApiResponse(statusCode: statusCode, body: jsonEncode(body));
}
