import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_clubs_screen.dart';
import 'package:airmius/screens/admin_insights_screen.dart';
import 'package:airmius/screens/admin_support_ticket_screen.dart';
import 'package:airmius/screens/admin_trainer_applications_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _RetryTransport implements AirmiusApiTransport {
  final paths = <String>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    if (paths.length == 1) {
      return AirmiusApiResponse(
        statusCode: 422,
        body: jsonEncode({'message': 'Testfehler'}),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.path.endsWith('/trainer-applications') ? [] : {},
      }),
    );
  }
}

void main() {
  for (final (screen, path, emptyText) in const [
    (AdminClubsScreen(), 'clubs', 'Keine Vereine gefunden.'),
    (AdminInsightsScreen(), 'operations', 'Keine Einträge vorhanden.'),
    (
      AdminTrainerApplicationsScreen(),
      'trainer-applications',
      'Keine Einträge vorhanden.',
    ),
    (
      AdminSupportTicketScreen(),
      'support/tickets',
      'Für diesen Filter gibt es keine Tickets.',
    ),
  ]) {
    testWidgets('admin $path reloads after a failed request', (tester) async {
      final transport = _RetryTransport();
      final services = AirmiusServiceContainer(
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
            container: services,
            child: MaterialApp(home: screen),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final endpoint = '/api/v1/admin/$path';
      expect(transport.paths, [endpoint]);
      expect(find.text(emptyText), findsNothing);
      await tester.tap(
        screen is AdminSupportTicketScreen
            ? find.text('Erneut versuchen')
            : find.byIcon(Icons.refresh),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(transport.paths, [endpoint, endpoint]);
      expect(find.text(emptyText), findsOneWidget);
    });
  }
}
