import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/outfit_operations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _OutfitPages extends AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final sub = int.parse(request.query['subscriptions_page'] ?? '1');
    final delivery = int.parse(request.query['deliveries_page'] ?? '1');
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'pagination': {
            'subscriptions': {'current_page': sub, 'last_page': 2},
            'deliveries': {'current_page': delivery, 'last_page': 3},
          },
          'subscriptions': [
            {
              'id': sub,
              'plan': {'name': 'Subscription $sub'},
              'status': 'active',
              'payment_status': 'paid',
            },
          ],
          'deliveries': [
            {
              'id': delivery,
              'subscription': {
                'plan': {'name': 'Delivery $delivery'},
              },
              'status': 'planned',
            },
          ],
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'outfit tabs keep independent pages and legacy calls omit pagination',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final transport = _OutfitPages();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: transport,
        tokenStore: AirmiusMemoryTokenStore(),
      );
      addTearDown(services.authState.dispose);
      await services
          .clientForSession(services.authState.session)
          .adminOutfitDashboard();
      expect(transport.requests.single.query, isEmpty);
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
      Future<void> tap(Finder finder) async {
        await tester.ensureVisible(finder);
        await tester.pumpAndSettle();
        await tester.tap(finder);
        await tester.pumpAndSettle();
      }

      expect(find.text('Subscription 1'), findsOneWidget);
      await tap(find.byTooltip('Next page'));
      expect(find.text('Subscription 2'), findsOneWidget);
      expect(
        tester
            .widget<IconButton>(
              find.widgetWithIcon(IconButton, Icons.chevron_right),
            )
            .onPressed,
        isNull,
      );
      await tap(find.widgetWithText(ChoiceChip, 'Deliveries'));
      expect(find.text('Delivery 1'), findsOneWidget);
      await tap(find.byTooltip('Next page'));
      expect(find.text('Delivery 2'), findsOneWidget);
      expect(transport.requests.last.query, {
        'per_page': '25',
        'subscriptions_page': '2',
        'deliveries_page': '2',
      });
      await tap(find.widgetWithText(ChoiceChip, 'Subscriptions'));
      expect(find.text('Subscription 2'), findsOneWidget);
      await tap(find.byTooltip('Previous page'));
      expect(transport.requests.last.query, {
        'per_page': '25',
        'subscriptions_page': '1',
        'deliveries_page': '2',
      });
      expect(tester.takeException(), isNull);
    },
  );
}
