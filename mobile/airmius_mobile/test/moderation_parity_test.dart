import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/platform_admin_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<AirmiusServiceContainer> _pump(
  WidgetTester tester,
  _ListTransport transport,
  String section,
) async {
  tester.view.physicalSize = const Size(360, 800);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(
    AirmiusSession(
      token: 'test-token',
      locale: 'en',
      user: AirmiusUser(
        id: 1,
        name: 'Specialist',
        email: 'specialist@example.test',
        role: 'member',
        permissions: [transport.permission],
      ),
    ),
  );
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: tokens,
  );
  await container.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.en,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: const TextScaler.linear(1.3)),
            child: child!,
          ),
          home: PlatformAdminScreen(initialSection: section),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return container;
}

class _ListTransport implements AirmiusApiTransport {
  final permission = 'moderation.manage';
  final writes = <AirmiusApiRequest>[];
  Map<String, String> query = {};
  AirmiusApiResponse _ok(AirmiusJson data) =>
      AirmiusApiResponse(statusCode: 200, body: jsonEncode({'data': data}));

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me') {
      return _ok({
        'id': 1,
        'name': 'Specialist',
        'email': 'specialist@example.test',
        'permissions': [permission],
      });
    }
    if (request.method == 'PATCH') {
      writes.add(request);
      return _ok({'ok': true});
    }
    expect(request.path, '/api/v1/admin/platform');
    query = request.query;
    int page(String list) => int.parse(query['${list}_page'] ?? '1');
    return _ok({
      'summary': {'flags_open': 26, 'reports_open': 1, 'appeals_pending': 26},
      'abilities': {'moderation_manage': true},
      'moderation': {
        'flag_categories': ['older', 'other'],
        'warning_categories': ['older', 'other'],
        for (final key in ['flags', 'warnings', 'reports'])
          '${key}_meta': {
            'current_page': page(key),
            'last_page': 2,
            'total': 26,
            'per_page': 25,
          },
        'flags': [
          {
            'id': page('flags') == 2 ? 1 : 26,
            'status': 'open',
            'severity': 'high',
            'categories': ['older'],
            'content': {'text': 'QA Flag', 'type': 'Post'},
          },
        ],
        'reports': [
          {
            'id': page('reports') == 2 ? 2 : 28,
            'status': 'dismissed',
            'reason': 'spam',
            'appeal_status': 'pending',
            'appeal_reason': 'QA Appeal',
            'content': {'text': 'QA Report', 'type': 'Post'},
          },
        ],
        'warnings': [
          for (final id in (page('warnings') == 2 ? [1] : [26, 25, 24]))
            {
              'id': id,
              'reason': 'Warning $id',
              'severity': 'high',
              'points': 3,
              'user': {'name': 'QA $id'},
              'flag': {
                'id': id,
                'status': 'dismissed',
                'matched_terms': ['QA-keyword'],
                'categories': ['older'],
              },
            },
        ],
      },
    });
  }
}

void main() {
  testWidgets(
    'T33-21 a filtered warning on page two identifies the matching flag and terms',
    (tester) async {
      final api = _ListTransport();
      await _pump(tester, api, 'moderation');
      Future<void> tapKey(String key) =>
          _tap(tester, find.byKey(ValueKey(key)));
      await tapKey('moderation-warnings');
      await tapKey('moderation-filters');
      await tapKey('warnings-category-all');
      await _tap(tester, find.text('older').last);
      await tapKey('warnings-severity-all');
      await _tap(tester, find.text('High').last);
      final search = find.byKey(const ValueKey('warnings-search'));
      await tester.enterText(search, 'Warning');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(api.query['warnings_q'], 'Warning');
      expect(api.query['warnings_severity'], 'high');
      expect(api.query['warnings_category'], 'older');
      await tapKey('warnings-next');
      expect(api.query['warnings_page'], '2');
      expect(find.textContaining('#1'), findsOneWidget);
      expect(find.textContaining('QA-keyword'), findsOneWidget);
      await tapKey('moderation-flags');
      await tapKey('flags-category-all');
      await _tap(tester, find.text('older').last);
      await tapKey('flags-severity-all');
      await _tap(tester, find.text('High').last);
      await tapKey('flags-next');
      expect(api.query['warnings_page'], '2');
      expect(api.query['flags_page'], '2');
      expect(api.query['flags_category'], 'older');
      expect(api.query['flags_severity'], 'high');
      await _tap(tester, find.text('QA Flag'));
      expect(find.widgetWithText(AppBar, 'Case #1'), findsOneWidget);
      await _tap(tester, find.text('Review moderation case'));
      await tester.enterText(find.byType(TextField).last, 'x' * 2001);
      await tester.pumpAndSettle();
      expect(
        tester
            .widget<FilledButton>(
              find.descendant(
                of: find.byType(AlertDialog),
                matching: find.byType(FilledButton),
              ),
            )
            .onPressed,
        isNull,
      );
      await tester.enterText(find.byType(TextField).last, 'QA checked');
      await _tap(tester, find.byType(DropdownButtonFormField<String>).last);
      await _tap(tester, find.text('Dismiss').last);
      await _tap(tester, find.widgetWithText(FilledButton, 'Save'));
      expect(
        api.writes.single.path,
        '/api/v1/admin/platform/moderation/flags/1',
      );
      expect(api.writes.single.body, {
        'status': 'dismissed',
        'decision_reason': 'QA checked',
        'remove_content': false,
      });
    },
  );

  testWidgets('T33-21 an expired session hides an open appeal and its draft', (
    tester,
  ) async {
    final api = _ListTransport();
    final services = await _pump(tester, api, 'moderation');
    await _tap(tester, find.byKey(const ValueKey('moderation-appeals')));
    await _tap(tester, find.text('QA Report'));
    await _tap(tester, find.byType(FilledButton).last);
    await tester.enterText(find.byType(TextField).last, 'QA decision accepted');
    await services.authState.expireSession('test-token');
    await tester.pumpAndSettle();
    expect(find.text('QA decision accepted'), findsNothing);
    expect(find.text('QA Report'), findsNothing);
    expect(api.writes, isEmpty);
  });

  test(
    'T33-21 offline decisions cannot be queued or replayed after lost responses',
    () async {
      final inner = _Interrupted();
      final queue = AirmiusQueuedTransport(
        inner: inner,
        timeout: const Duration(seconds: 1),
      )..offline = true;
      final requests = [
        for (final path in ['flags/3', 'reports/1', 'reports/2/appeal'])
          AirmiusApiRequest(
            method: 'PATCH',
            path: '/api/v1/admin/platform/moderation/$path',
            body: const {'decision_reason': 'QA'},
          ),
      ];
      for (final req in requests) {
        expect((await queue.send(req)).statusCode, 503);
      }
      expect(queue.queue, isEmpty);
      expect(inner.calls, 0);
      queue.offline = false;
      for (final req in requests) {
        expect((await queue.send(req)).statusCode, 599);
      }
      expect(inner.calls, 3);
    },
  );

  testWidgets(
    'T33-21 appeal on page two validates a reason before submitting the selected id',
    (tester) async {
      final api = _ListTransport();
      await _pump(tester, api, 'moderation');
      await _tap(tester, find.byKey(const ValueKey('moderation-appeals')));
      await _tap(tester, find.byKey(const ValueKey('reports-next')));
      expect(api.query['reports_status'], 'all');
      expect(api.query['reports_appeal'], 'pending');
      expect(api.query['reports_page'], '2');
      await _tap(tester, find.text('QA Report'));
      expect(find.widgetWithText(AppBar, 'Case #2'), findsOneWidget);
      await _tap(tester, find.byType(FilledButton).last);
      final save = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(FilledButton),
      );
      await tester.enterText(find.byType(TextField).last, '🏀' * 5);
      await tester.pumpAndSettle();
      expect(tester.widget<FilledButton>(save).onPressed, isNull);
      await tester.enterText(
        find.byType(TextField).last,
        'QA decision accepted',
      );
      await tester.pumpAndSettle();
      await _tap(tester, save);
      expect(
        api.writes.single.path,
        '/api/v1/admin/platform/moderation/reports/2/appeal',
      );
      expect(api.writes.single.body, {
        'appeal_status': 'accepted',
        'appeal_decision': 'QA decision accepted',
      });
    },
  );
}

class _Interrupted implements AirmiusApiTransport {
  int calls = 0;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    calls++;
    throw StateError('QA lost response');
  }
}
