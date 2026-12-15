import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/chat_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ScheduledTransport implements AirmiusApiTransport {
  final attempts = <AirmiusApiRequest>[];
  final reply = Completer<AirmiusApiResponse>();
  final plan = {
    'conversation_id': 12,
    'id': 42,
    'status': 'scheduled',
    'mine': true,
    'sender_id': 3,
    'message': 'Privater Plan',
    'scheduled_at': '2027-01-11T10:00:00Z',
    'created_at': '2026-12-15T10:00:00Z',
  };
  bool revoked = false;
  int polls = 0;
  AirmiusApiResponse sent() => AirmiusApiResponse(
    statusCode: 201,
    body: jsonEncode({
      'data': {...plan, 'id': 44, 'status': 'sent'},
    }),
  );
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path.startsWith('/api/v1/chat/messages/42')) {
      attempts.add(request);
      return reply.future;
    }
    if (request.path.endsWith('/messages')) {
      polls++;
      if (revoked) return const AirmiusApiResponse(statusCode: 403, body: '{}');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [],
          'chat': {
            'scheduled_messages': [
              plan,
              {
                ...plan,
                'mine': false,
                'sender_id': 7,
                'id': 41,
                'message': 'Anderes Konto',
              },
              {
                ...plan,
                'conversation_id': 17,
                'id': 40,
                'message': 'Anderer Chat',
              },
            ],
          },
        }),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 12,
          'type': 'direct',
          'can_send_messages': true,
          'users': [
            {'id': 8, 'name': 'Testperson'},
          ],
        },
      }),
    );
  }
}

Future<AirmiusServiceContainer> _open(
  WidgetTester tester,
  _ScheduledTransport transport,
) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: AirmiusMemoryTokenStore(),
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: const MaterialApp(
          home: ChatDetailScreen(
            conversationId: 12,
            title: 'Testperson',
            kind: 'direct',
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  expect(find.text('Privater Plan'), findsOneWidget);
  expect(find.text('Anderes Konto'), findsNothing);
  expect(find.text('Anderer Chat'), findsNothing);
  return services;
}

void main() {
  test(
    'Time-critical chat actions are never queued or replayed offline',
    () async {
      final inner = _ScheduledTransport();
      final transport = AirmiusQueuedTransport(
        inner: inner,
        timeout: const Duration(seconds: 1),
      )..offline = true;
      final client = AirmiusApiClient(
        baseUrl: 'https://example.test',
        token: 'local-session',
        transport: transport,
      );
      await expectLater(
        client.sendScheduledMessageNow(42),
        throwsA(isA<AirmiusApiException>()),
      );
      await expectLater(
        client.deleteMessage(42, scheduledOnly: true),
        throwsA(isA<AirmiusApiException>()),
      );
      expect(transport.queue, isEmpty);
      expect(inner.attempts, isEmpty);
      await client.deleteMessage(43);
      expect(transport.queue.single.request.path, '/api/v1/chat/messages/43');
    },
  );

  testWidgets('Send now locks both actions and accepts a newer delivery ID', (
    tester,
  ) async {
    final transport = _ScheduledTransport();
    await _open(tester, transport);
    await tester.tap(find.text('Jetzt senden'));
    await tester.tap(find.text('Jetzt senden'));
    await tester.tap(find.text('Abbrechen'));
    await tester.pump();
    expect(transport.attempts.single.path, '/api/v1/chat/messages/42/send-now');
    transport.reply.complete(transport.sent());
    await tester.pumpAndSettle();
    expect(find.text('Privater Plan'), findsOneWidget);
    expect(find.text('Geplante Nachrichten'), findsNothing);
    expect(find.text('Geplante Nachricht wurde gesendet.'), findsOneWidget);
    await tester.pumpWidget(const SizedBox.shrink());
  });
  testWidgets('Cancellation targets only an unsent plan', (tester) async {
    final transport = _ScheduledTransport();
    await _open(tester, transport);
    await tester.tap(find.text('Abbrechen'));
    expect(transport.attempts.single.method, 'DELETE');
    expect(transport.attempts.single.query['scheduled_only'], '1');
    transport.reply.complete(
      const AirmiusApiResponse(statusCode: 200, body: '{"success":true}'),
    );
    await tester.pumpAndSettle();
    expect(find.text('Privater Plan'), findsNothing);
    await tester.pumpWidget(const SizedBox.shrink());
  });
  testWidgets(
    'A new session discards the old timeline and pending acknowledgement',
    (tester) async {
      final transport = _ScheduledTransport();
      final services = await _open(tester, transport);
      await tester.tap(find.text('Jetzt senden'));
      await services.authState.tokenStore.write(
        const AirmiusSession(token: 'other-test-session', locale: 'de'),
      );
      await services.authState.restore();
      await tester.pumpAndSettle();
      transport.reply.complete(transport.sent());
      await tester.pumpAndSettle();
      expect(find.text('Privater Plan'), findsNothing);
      expect(find.text('Testperson'), findsNothing);
      expect(find.text('Geplante Nachricht wurde gesendet.'), findsNothing);
      await tester.pumpWidget(const SizedBox.shrink());
    },
  );
  testWidgets('A revoked participant loses scheduled details on refresh', (
    tester,
  ) async {
    final transport = _ScheduledTransport();
    await _open(tester, transport);
    transport.revoked = true;
    tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();
    expect(transport.polls, greaterThan(1));
    expect(find.text('Privater Plan'), findsNothing);
    expect(find.text('Jetzt senden'), findsNothing);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
