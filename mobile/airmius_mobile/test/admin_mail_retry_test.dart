import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_mail_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _MailPages extends AirmiusApiTransport {
  bool processed = false;
  bool disconnect = false;
  int actions = 0;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') {
      actions++;
      if (disconnect) throw StateError('offline');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {'processed': processed},
        }),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'pagination': {'current_page': 1, 'last_page': 1},
          'types': ['invoice.created'],
          'categories': ['billing'],
          'deliveries': [
            {
              'id': 42,
              'recipient': {'email': 'owner@airmius.test'},
              'mail_type': 'invoice.created',
              'status': 'failed',
              'resendable': true,
              'resolvable': true,
            },
          ],
        },
      }),
    );
  }
}

void main() {
  testWidgets('Retry only acknowledges a positive server result', (
    tester,
  ) async {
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

    await tap(find.byIcon(Icons.replay_outlined));
    await tap(find.text('billing').last);
    expect(transport.actions, 1);
    expect(find.text('The resend was processed.'), findsNothing);
    expect(
      find.descendant(of: find.byType(SnackBar), matching: find.text('Failed')),
      findsOneWidget,
    );
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    transport.processed = true;
    await tap(find.byIcon(Icons.replay_outlined));
    await tap(find.text('billing').last);
    expect(transport.actions, 2);
    expect(find.text('The resend was processed.'), findsOneWidget);
  });
  test(
    'Mail credentials, test and resend cannot be persisted offline or retried after a lost response',
    () async {
      final inner = _MailPages();
      final transport =
          AirmiusQueuedTransport(
              inner: inner,
              timeout: const Duration(seconds: 1),
            )
            ..bindSession(
              AirmiusSession(
                token: 'local',
                locale: 'de',
                user: AirmiusUser.fromJson({'id': 1, 'name': 'QA'}),
              ),
            )
            ..offline = true;
      final api = AirmiusApiClient(
        transport: transport,
        baseUrl: 'https://example.test',
        token: 'local',
      );
      final actions = <Future<dynamic> Function()>[
        () => api.adminTestMailSender('billing'),
        () => api.adminResendMailDelivery(42, 'billing'),
        () => api.adminUpdateMailSender('billing', {'new_password': 'private'}),
      ];
      for (final action in actions) {
        await expectLater(
          action,
          throwsA(
            isA<AirmiusApiException>().having(
              (e) => e.statusCode,
              'status',
              503,
            ),
          ),
        );
      }
      expect(transport.queue, isEmpty);
      expect(inner.actions, 0);
      transport.offline = false;
      inner.disconnect = true;
      for (final action in actions) {
        await expectLater(action, throwsA(isA<AirmiusApiException>()));
      }
      expect(inner.actions, 3);
    },
  );
}
