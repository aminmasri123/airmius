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

void main() {
  for (final list in ['gamification', 'badges', 'sports']) {
    testWidgets('T33-21 $list opens late entry, validates and reloads', (
      tester,
    ) async {
      final transport = _ListTransport();
      await _pump(tester, transport, list);
      final search = find.byKey(ValueKey('$list-search'));
      await _tap(tester, find.byKey(ValueKey('$list-next')));
      expect(find.text('Änderung 🏆 26'), findsOneWidget);
      await tester.ensureVisible(search);
      await tester.enterText(search, '151');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(find.text('Änderung 🏆 151'), findsOneWidget);
      if (list == 'sports') {
        final button = find.widgetWithText(OutlinedButton, 'Delete');
        expect(tester.widget<OutlinedButton>(button).onPressed, isNull);
      }
      await _tap(tester, find.text('Edit'));
      final fields = find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(TextField),
      );
      final field = fields.at(
        list == 'gamification'
            ? 2
            : list == 'badges'
            ? 4
            : 3,
      );
      await tester.enterText(field, 'abc');
      await tester.pumpAndSettle();
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      await _tap(tester, find.text('Keep editing'));
      expect(tester.widget<TextField>(field).controller!.text, 'abc');
      await _tap(tester, find.text('Save'));
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(transport.writes, isEmpty);
      await tester.enterText(field, '42');
      if (list == 'badges') {
        await tester.enterText(fields.at(3), 'las la-star');
        await tester.enterText(fields.at(1), 'ä' * 120 + '🏆');
        await _tap(tester, find.text('Save'));
        expect(transport.writes, isEmpty);
        await tester.enterText(fields.at(1), 'ä' * 119 + '🏆');
      }
      await _tap(tester, find.text('Save'));
      final write = transport.writes.single;
      expect(write.path, endsWith('/151'));
      expect(
        write.body![{
          'badges': 'threshold',
          'sports': 'sort_order',
          'gamification': 'xp_amount',
        }[list]],
        42,
      );
      if (list == 'badges') expect(write.body!['icon'], 'las la-star');
      expect(transport.reloaded, isTrue);
      if (list == 'gamification') {
        expect(find.text('XP: 42'), findsOneWidget);
      }
      expect(tester.takeException(), isNull);
    });
  }
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

Future<void> _pump(
  WidgetTester tester,
  _ListTransport transport,
  String section,
) async {
  tester.view.physicalSize = const Size(390, 1000);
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
}

class _ListTransport implements AirmiusApiTransport {
  final permission = 'system.manage';
  final writes = <AirmiusApiRequest>[];
  bool reloaded = false;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') writes.add(request);
    if (request.path == '/api/v1/admin/platform' && writes.isNotEmpty) {
      reloaded = true;
    }
    final rows = [
      for (int i = 1; i <= 151; i++)
        {
          'id': i,
          'key': 'rule_$i',
          'name': 'Änderung 🏆 $i',
          'label': 'Änderung 🏆 $i',
          'threshold': 2,
          'icon': 'las la-medal',
          'actor_type': 'sportler',
          'trigger': 'xp',
          'is_active': true,
          'usage_count': 1,
          'xp_amount': 5,
          'trust_delta': 0,
          if (i == 151 && writes.isNotEmpty) ...?writes.last.body,
        },
    ];
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.path == '/api/v1/me'
            ? {
                'id': 1,
                'name': 'Specialist',
                'permissions': [permission],
              }
            : {
                'abilities': {'system_manage': true},
                'sports': rows,
                'gamification_rules': rows,
                'badges': rows,
              },
      }),
    );
  }
}
