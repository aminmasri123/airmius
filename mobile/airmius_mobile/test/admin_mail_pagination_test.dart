import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_mail_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _MailPages extends AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final page = int.parse(request.query['page'] ?? '1');
    final filtered = request.query['status'] != null;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'pagination': {'current_page': page, 'last_page': filtered ? 1 : 2},
          'types': ['invoice.created', 'invoice.status_updated'],
          'deliveries': filtered
              ? []
              : [
                  {
                    'id': page,
                    'recipient': {'email': 'row-$page@example.test'},
                    'mail_type': 'invoice.created',
                    'status': 'sent',
                    'attempts': 2,
                    'from_address': 'sender@example.test',
                    'resendable': true,
                  },
                ],
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'admin mail keeps filters reachable after empty results and resets pages',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final transport = _MailPages();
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
            child: const MaterialApp(home: AdminMailCenterScreen()),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await tester.pumpAndSettle();
      }

      await tap(find.byTooltip('Next page'));
      expect(find.textContaining('row-2@example.test'), findsOneWidget);
      expect(find.text('Mark as resolved'), findsNothing);
      expect(find.byIcon(Icons.replay_outlined), findsNothing);
      await tap(find.text('Details'));
      expect(find.text('Attempts · 2'), findsOneWidget);
      expect(find.textContaining('sender@example.test'), findsOneWidget);
      expect(transport.requests.last.query, {'page': '2', 'per_page': '20'});
      await tap(find.byKey(const ValueKey('mail-status-filter')));
      await tap(find.text('Failed').last);
      expect(transport.requests.last.query, {
        'page': '1',
        'per_page': '20',
        'status': 'failed',
      });
      expect(find.byTooltip('Next page'), findsNothing);
      await tap(find.byKey(const ValueKey('mail-type-filter')));
      await tap(find.text('invoice.status_updated').last);
      expect(transport.requests.last.query, {
        'page': '1',
        'per_page': '20',
        'status': 'failed',
        'type': 'invoice.status_updated',
      });
      expect(find.text('No matching results.'), findsOneWidget);
      await tap(find.byKey(const ValueKey('mail-reset')));
      expect(transport.requests.last.query, {'page': '1', 'per_page': '20'});
      expect(find.textContaining('row-1@example.test'), findsOneWidget);
      for (final option in ['Queued', 'Scheduled', 'Cancelled']) {
        await tap(find.byKey(const ValueKey('mail-status-filter')));
        await tap(find.text(option).last);
        expect(transport.requests.last.query['status'], option.toLowerCase());
        expect(find.byIcon(Icons.task_alt_outlined), findsNothing);
      }
      expect(tester.takeException(), isNull);
    },
  );
}
