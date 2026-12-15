import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_mail_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _History extends AirmiusApiTransport {
  bool admin = true;
  bool groups = true;
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    int page(String list) => int.parse(request.query['${list}_page'] ?? '1');
    Map<String, dynamic> meta(String list) => {
      'current_page': page(list),
      'last_page': 2,
      'total': 51,
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'abilities': {'manage_secrets': admin},
          'pagination': {'current_page': 1, 'last_page': 1},
          'audits': [
            {
              'category': 'billing',
              'action': 'sender.updated',
              'actor_id': 52,
              'after': {
                'password_changed': true,
                'from_address': 'from-${page('audit')}@example.test',
              },
            },
          ],
          'audit_categories': ['billing', 'system'],
          'audit_pagination': meta('audit'),
          'queue': {
            'groups_pagination': meta('groups'),
            'jobs_pagination': meta('jobs'),
            'failures_pagination': meta('failures'),
            'job_types': [
              if (groups)
                {
                  'type': 'Aggregate ${page('groups')}',
                  'queue': 'qa_mail',
                  'total': 51,
                },
            ],
            'recent_jobs': [
              {
                'id': 41,
                'type': 'LateJob ${page('jobs')}',
                'queue': 'qa_mail',
                'attempts': 3,
                'created_at': '2026-04-04T10:00:00Z',
              },
            ],
            'recent_failed_jobs': [
              {
                'id': page('failures'),
                'queue': 'qa_mail',
                'error': 'Safe error ${page('failures')}',
                'failed_at': '2026-04-04T11:00:00Z',
              },
            ],
          },
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'T33-21 audit is role bound, all queues stay reachable and keep independent pages',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final transport = _History();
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

      Finder key(String key) => find.byKey(ValueKey('mail-$key'));
      await tap(find.text('Sender audit'));
      await tap(key('audit-next'));
      expect(find.textContaining('from-2@example.test'), findsOneWidget);
      expect(find.textContaining('Password changed.'), findsOneWidget);
      await tap(key('audit-category'));
      await tap(find.text('billing').last);
      expect(transport.requests.last.query['audit_category'], 'billing');
      expect(transport.requests.last.query.containsKey('audit_page'), isFalse);
      await tap(key('audit-next'));
      await tap(find.text('Queue'));
      await tester.enterText(key('queue-search'), 'a' * 121);
      final before = transport.requests.length;
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(transport.requests.length, before);
      expect(find.text('121 / 120'), findsOneWidget);
      await tester.enterText(key('queue-search'), ' qa_mail ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      await tap(key('groups-next'));
      expect(find.text('Aggregate 2'), findsOneWidget);
      await tap(find.text('Latest individual tasks'));
      await tap(key('jobs-next'));
      expect(find.textContaining('LateJob 2'), findsOneWidget);
      await tap(key('failures-next'));
      expect(find.textContaining('Safe error 2'), findsOneWidget);
      expect(
        transport.requests.last.query,
        containsPair('queue_name', 'qa_mail'),
      );
      for (final name in ['audit', 'groups', 'jobs', 'failures']) {
        expect(transport.requests.last.query['${name}_page'], '2');
      }
      transport.groups = false;
      await tap(find.byIcon(Icons.refresh_outlined));
      expect(find.textContaining('LateJob 2'), findsOneWidget);
      await tap(find.text('Sender audit'));
      transport.admin = false;
      await tap(find.byIcon(Icons.refresh_outlined));
      expect(find.text('Sender audit'), findsNothing);
      expect(find.textContaining('from-2@example.test'), findsNothing);
      expect(transport.requests.every((r) => r.method == 'GET'), isTrue);
      expect(tester.takeException(), isNull);
    },
  );
}
