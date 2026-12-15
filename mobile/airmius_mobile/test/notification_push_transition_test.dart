import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_device_registry.dart';
import 'package:airmius/core/airmius_push_notifications.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/navigation/airmius_deep_link_navigator.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Preferences implements AirmiusPreferencesStore {
  final values = <String, String>{};
  @override
  Future<String?> readString(String key) async => values[key];

  @override
  Future<void> writeString(String key, String value) async {
    values[key] = value;
  }
}

class _LateToken implements AirmiusPushTokenProvider {
  final pending = Completer<AirmiusPushToken?>();
  final asked = Completer<void>();
  @override
  Future<AirmiusPushToken?> requestToken() {
    asked.complete();
    return pending.future;
  }

  @override
  Future<AirmiusPushToken?> currentToken() => pending.future;
}

class _Transport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path == '/api/v1/me') {
      return const AirmiusApiResponse(
        statusCode: 200,
        body:
            '{"data":{"id":17,"name":"Ada","email":"ada@example.test","role":"athlete"}}',
      );
    }
    if (request.path != '/api/v1/billing/invoices/41') {
      return const AirmiusApiResponse(statusCode: 404, body: '{}');
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 41,
          'kind': 'club_invoice',
          'number': 'V-41',
          'title': 'Jahresbeitrag',
          'amount_cents': 8000,
          'currency': 'EUR',
          'status': 'paid',
          'status_label': 'Bezahlt',
        },
      }),
    );
  }
}

void main() {
  test('T06-10 a denied permission cannot leave the device opted in', () async {
    final registry = AirmiusPushDeviceRegistry(store: _Preferences());
    final transport = _Transport();
    final result = await registry.setOptIn(
      enabled: true,
      client: AirmiusApiClient(
        transport: transport,
        baseUrl: 'https://example.test',
        token: 'session',
      ),
    );
    expect(result.isRegistered, isFalse);
    expect(await registry.optInEnabled(), isFalse);
    expect(transport.requests, isEmpty);
  });

  test(
    'T06-10 a late permission result cannot register after logout',
    () async {
      final provider = _LateToken();
      final registry = AirmiusPushDeviceRegistry(
        store: _Preferences(),
        tokenProvider: provider,
      );
      final transport = _Transport();
      final client = AirmiusApiClient(
        transport: transport,
        baseUrl: 'https://example.test',
        token: 'first-session',
      );
      final enabling = registry.setOptIn(enabled: true, client: client);
      await provider.asked.future;
      await registry.unregister(client);
      provider.pending.complete(const AirmiusPushToken(token: 'old-token'));
      expect((await enabling).status, 'disabled');
      expect(await registry.optInEnabled(), isFalse);
      expect(await registry.lastRegistration(), isNull);
      expect(transport.requests, isEmpty);
    },
  );

  testWidgets('T06-02 T06-05 push opens the matching invoice and returns', (
    tester,
  ) async {
    final preferences = _Preferences();
    await preferences.writeString(
      AirmiusPushDeviceRegistry.optInStorageKey,
      'false',
    );
    final tokens = AirmiusMemoryTokenStore();
    await tokens.write(const AirmiusSession(token: 'session', locale: 'de'));
    final transport = _Transport();
    final services = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      tokenStore: tokens,
      pushDeviceStore: preferences,
      pushTokenProvider: const AirmiusNoopPushTokenProvider(),
      transport: transport,
    );
    await services.authState.restore();
    final link = AirmiusPushNotifications.deepLinkFor(
      const RemoteMessage(
        data: {'deep_link': 'airmius://billing/invoices/41?kind=club_invoice'},
      ),
    );
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: services,
          child: MaterialApp(
            home: Scaffold(
              body: Builder(
                builder: (context) => TextButton(
                  onPressed: () =>
                      AirmiusDeepLinkNavigator.open(context, link!),
                  child: const Text('Zahlung'),
                ),
              ),
            ),
          ),
        ),
      ),
    );
    await tester.tap(find.text('Zahlung'));
    await tester.pumpAndSettle();
    final invoice = transport.requests.singleWhere(
      (request) => request.path == '/api/v1/billing/invoices/41',
    );
    expect(invoice.query['kind'], 'club_invoice');
    expect(find.textContaining('V-41'), findsWidgets);
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(find.text('Zahlung'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
}
