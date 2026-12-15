import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/privacy_consent_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Accounts implements AirmiusApiTransport {
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: this,
  );
  final writes = <AirmiusApiRequest>[];
  final reads = <String>[];
  Completer<void>? blocked;
  bool failSave = false;
  bool firstMeasurement = true;

  Future<void> switchUser(int id) async {
    await tokens.write(
      AirmiusSession(
        token: id == 1 ? 'local-one' : 'local-two',
        locale: 'en',
        user: AirmiusUser.fromJson({'id': id, 'name': 'Synthetic'}),
      ),
    );
    await services.authState.restore();
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final first = request.headers['Authorization'] == 'Bearer local-one';
    if (request.path == '/api/v1/privacy') {
      reads.add(first ? 'A' : 'B');
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'privacy_settings': {
              'ads_measurement_consent': first && firstMeasurement,
              'product_analytics_consent': !first,
            },
          },
        }),
      );
    }
    if (request.method == 'PATCH' || request.method == 'POST') {
      writes.add(request);
      if (request.path == '/api/v1/settings') {
        await blocked?.future;
        if (failSave) {
          return const AirmiusApiResponse(
            statusCode: 422,
            body: '{"message":"Save interrupted"}',
          );
        }
        if (first) firstMeasurement = false;
      } else {
        return const AirmiusApiResponse(
          statusCode: 503,
          body: '{"message":"Second request interrupted"}',
        );
      }
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {'id': first ? 1 : 2, 'name': 'Synthetic'},
      }),
    );
  }
}

Future<_Accounts> _open(WidgetTester tester) async {
  tester.view.physicalSize = const Size(390, 1480);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final api = _Accounts();
  addTearDown(api.services.authState.dispose);
  await api.switchUser(1);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.en,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: const MaterialApp(home: PrivacyConsentCenterScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
  return api;
}

Future<void> _tap(WidgetTester tester, Finder item) async {
  await tester.ensureVisible(item);
  await tester.pumpAndSettle();
  await tester.tap(item);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'a selective withdrawal uses one write even when a follow-up POST would fail',
    (tester) async {
      final api = await _open(tester);
      final measurement = find.byType(SwitchListTile).at(1);
      expect(tester.widget<SwitchListTile>(measurement).value, isTrue);
      await _tap(tester, measurement);
      await _tap(tester, find.text('Save privacy settings'));
      expect(api.writes.map((e) => e.method), ['PATCH']);
      expect(api.writes.single.body, {'ads_measurement_consent': false});
      expect(api.reads, ['A', 'A']);
      expect(tester.widget<SwitchListTile>(measurement).value, isFalse);
    },
  );

  testWidgets(
    'a failed save can be retried and is never applied to a replacement account',
    (tester) async {
      final api = await _open(tester);
      api.failSave = true;
      await _tap(tester, find.byType(SwitchListTile).at(1));
      await _tap(tester, find.text('Save privacy settings'));
      expect(api.firstMeasurement, isTrue);
      expect(api.writes, hasLength(1));
      api.failSave = false;
      api.blocked = Completer<void>();
      await _tap(tester, find.text('Save privacy settings'));
      await api.switchUser(2);
      await tester.pumpAndSettle();
      api.blocked!.complete();
      await tester.pumpAndSettle();
      expect(api.writes.map((r) => r.headers['Authorization']), [
        'Bearer local-one',
        'Bearer local-one',
      ]);
      expect(api.reads, ['A', 'B']);
      expect(
        tester.widget<SwitchListTile>(find.byType(SwitchListTile).at(2)).value,
        isTrue,
      );
      expect(find.textContaining('Second request interrupted'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'changing the session invalidates an open all-consents confirmation',
    (tester) async {
      final api = await _open(tester);
      await _tap(tester, find.text('Withdraw all'));
      expect(find.textContaining('recruiting'), findsOneWidget);
      await api.switchUser(2);
      await tester.pumpAndSettle();
      expect(find.text('Withdraw now'), findsNothing);
      expect(
        api.writes.map((request) => request.headers['Authorization']),
        isEmpty,
      );
      expect(api.reads, ['A', 'B']);
      expect(
        tester.widget<SwitchListTile>(find.byType(SwitchListTile).at(2)).value,
        isTrue,
      );
    },
  );
}
