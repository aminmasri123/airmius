import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_notification_sync.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_device_registry.dart';
import 'package:airmius/core/airmius_push_inbox.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:airmius/screens/notification_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _origin = 'http://127.0.0.1:44936';

// Use the native transport only for the explicit loopback test. Widget tests
// otherwise run with Flutter's network stub.
class _LoopbackHttp extends HttpOverrides {}

class _Store implements AirmiusPreferencesStore {
  final values = <String, String>{
    AirmiusPushDeviceRegistry.optInStorageKey: 'false',
  };
  @override
  Future<String?> readString(String key) async => values[key];
  @override
  Future<void> writeString(String key, String value) async {
    values[key] = value;
  }
}

class _LocalPermission implements AirmiusPushTokenProvider {
  _LocalPermission(this.name);
  final String name;
  bool allow = false;
  @override
  Future<AirmiusPushToken?> currentToken() async => allow
      ? AirmiusPushToken(token: 'synthetic-$name', provider: 'fcm')
      : null;
  @override
  Future<AirmiusPushToken?> requestToken() => currentToken();
}

class _Device implements AirmiusApiTransport {
  _Device(String name) : permission = _LocalPermission(name);
  final _LocalPermission permission;
  final requests = <(String, String, int)>[];
  final _transport = const AirmiusHttpTransport(baseUrl: _origin);
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: _origin,
      enableOfflineQueue: false,
    ),
    transport: this,
    tokenStore: AirmiusMemoryTokenStore(),
    pushTokenProvider: permission,
    pushDeviceStore: _Store(),
  );
  AirmiusApiClient get client =>
      services.clientForSession(services.authState.session);
  AirmiusNotificationRepository get inbox =>
      services.repositories.notifications;
  Future<AirmiusPushRegistrationResult> allow(bool granted) async {
    permission.allow = granted;
    return services.pushDevices.setOptIn(enabled: true, client: client);
  }

  Future<void>? lastRequest;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final sent = Completer<void>();
    lastRequest = sent.future;
    try {
      final result = await HttpOverrides.runWithHttpOverrides(
        () => _transport.send(request),
        _LoopbackHttp(),
      );
      requests.add((request.method, request.path, result.statusCode));
      return result;
    } finally {
      sent.complete();
    }
  }

  Future<void> settle() async {
    await lastRequest;
    await Future<void>.delayed(Duration.zero);
  }
}

void main() {
  test('T06-11 only current badge snapshots update active subscribers', () {
    final first = _Device('first'), other = _Device('other');
    final sync = AirmiusNotificationSync.of(first.services);
    final counts = <int?>[];
    void collect(AirmiusPage<AirmiusNotification> page) =>
        counts.add(page.unreadCount);
    sync.add(collect);
    const page = AirmiusPage<AirmiusNotification>(
      items: [],
      currentPage: 1,
      lastPage: 1,
      unreadCount: 0,
    );
    final before = sync.revision;
    sync.invalidate();
    sync.publish(page, before);
    AirmiusNotificationSync.of(other.services).publish(page, 0);
    expect(counts, isEmpty);
    sync.publish(page, sync.revision);
    sync.publish(page, sync.revision);
    sync.remove(collect);
    sync.publish(page, sync.revision);
    expect(counts, [0, 0]);
  });
  final seed = Platform.environment['QA_NOTIFICATION_SESSIONS'];
  if (seed == null || seed.isEmpty) return;
  testWidgets('T06-11 live detail follows another login while remaining open', (
    tester,
  ) async {
    final fixture = jsonDecode(seed) as AirmiusJson;
    expect(
      fixture['manager'],
      'plans-manager-${fixture['suffix']}@airmius.test',
    );
    final first = _Device('view-A'), second = _Device('view-B');
    final id = fixture['notifications'][1] as int;
    final item = await tester.runAsync(() async {
      await first.services.authState.signInWithToken(
        token: fixture['viewOne'] as String,
      );
      await second.services.authState.signInWithToken(
        token: fixture['viewTwo'] as String,
      );
      expect(
        first.services.authState.user!.id,
        second.services.authState.user!.id,
      );
      expect(first.client.token != second.client.token, isTrue);
      return first.inbox.notification(id);
    });
    expect(item!.unread, isFalse);
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: first.services,
          child: MaterialApp(
            home: NotificationDetailScreen(
              notification: item,
              typeLabel: 'System',
              icon: Icons.notifications,
              onChanged: () {},
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Gelesen'), findsOneWidget);
    final sync = AirmiusNotificationSync.of(first.services);
    for (final unread in [true, false]) {
      final revision = sync.revision;
      final page = await tester.runAsync(() async {
        if (unread) {
          await second.inbox.markAsUnread(id);
        } else {
          await second.inbox.markAsRead(id);
        }
        return first.inbox.notifications();
      });
      sync.publish(page!, revision);
      await tester.pumpAndSettle();
      expect(find.text(unread ? 'Ungelesen' : 'Gelesen'), findsOneWidget);
      expect(find.text(item.title), findsOneWidget);
    }
    expect(first.requests.where((r) => r.$1 != 'GET'), isEmpty);
    await tester.pumpWidget(const SizedBox());
    await tester.runAsync(() async {
      await first.services.authState.signOut();
      await second.services.authState.signOut();
    });
    expect(tester.takeException(), isNull);
  });

  test(
    'T06-05/10/11 two live local clients, repeated tap and late delivery after logout',
    () async {
      final fixture = jsonDecode(seed) as AirmiusJson;
      final suffix = fixture['suffix'] as String;
      for (final role in ['manager', 'other']) {
        expect(fixture[role], 'plans-$role-$suffix@airmius.test');
      }
      final first = _Device('A-$suffix'), second = _Device('B-$suffix');
      final ids = (fixture['notifications'] as List).cast<int>();
      final id = ids.first, other = ids.last;
      final path = '/api/v1/notifications/$id';
      await first.services.authState.signInWithToken(
        token: fixture['teamToken'] as String,
      );
      await second.services.authState.signInWithToken(
        token: fixture['secondDeviceToken'] as String,
      );
      expect(first.services.authState.isAuthenticated, isTrue);
      expect(second.services.authState.isAuthenticated, isTrue);
      expect(
        first.services.authState.user!.id,
        second.services.authState.user!.id,
      );
      expect(first.client.token != second.client.token, isTrue);
      expect((await first.allow(false)).isRegistered, isFalse);
      expect(
        first.requests.any((r) => r.$2.endsWith('/push-devices')),
        isFalse,
      );
      final a = await first.allow(true);
      final b = await second.allow(true);
      expect(a.isRegistered && b.isRegistered, isTrue);
      expect(a.registration!.deviceId, isNot(b.registration!.deviceId));

      final original = await first.inbox.notifications();
      expect(original.items.singleWhere((n) => n.id == id).unread, isTrue);
      expect(original.items.singleWhere((n) => n.id == other).unread, isFalse);
      await second.inbox.markAsRead(id);
      await second.inbox.markAsUnread(other);
      final swapped = await first.inbox.notifications();
      expect(swapped.unreadCount, original.unreadCount);
      expect(swapped.items.singleWhere((n) => n.id == id).unread, isFalse);
      expect(swapped.items.singleWhere((n) => n.id == other).unread, isTrue);
      await second.inbox.markAsUnread(id);

      final opened = StreamController<RemoteMessage>.broadcast(sync: true);
      final foreground = StreamController<RemoteMessage>.broadcast(sync: true);
      final destinations = <String>[], alerts = <bool>[];
      final handler = AirmiusPushInbox(
        services: first.services,
        navigate: destinations.add,
        showAlert: ({required failed, required action}) => alerts.add(failed),
      );
      handler.listen(
        AirmiusPushEvents(
          opened: opened.stream,
          foreground: foreground.stream,
          initial: () async => null,
        ),
      );
      handler.resume();
      addTearDown(opened.close);
      addTearDown(foreground.close);
      addTearDown(handler.dispose);
      final push = RemoteMessage(data: {'notification_id': '$id'});
      foreground
        ..add(push)
        ..add(push);
      await first.settle();
      expect(alerts, [false]);
      expect(destinations, isEmpty);
      opened
        ..add(push)
        ..add(push);
      await first.settle();
      expect(destinations, ['airmius://notifications/$id']);
      expect(first.requests.where((r) => r.$2 == '$path/read'), hasLength(1));
      expect((await second.inbox.notification(id)).unread, isFalse);

      final old = first.client;
      await first.services.authState.signOut();
      handler.clear();
      expect(first.services.authState.isAuthenticated, isFalse);
      expect(
        first.requests.any(
          (r) =>
              r.$1 == 'DELETE' &&
              r.$2.endsWith('/push-devices/${a.registration!.deviceId}') &&
              r.$3 == 200,
        ),
        isTrue,
      );
      expect(first.requests.last, ('POST', '/api/v1/auth/logout', 200));
      expect(await first.services.pushDevices.lastRegistration(), isNull);
      await first.services.authState.signInWithToken(
        token: fixture['otherToken'] as String,
      );
      expect(
        first.services.authState.user!.id,
        isNot(second.services.authState.user!.id),
      );
      expect(
        (await first.allow(true)).registration!.deviceId,
        a.registration!.deviceId,
      );
      await expectLater(
        old.notifications(),
        throwsA(
          isA<AirmiusApiException>().having(
            (e) => e.statusCode,
            'revoked',
            401,
          ),
        ),
      );
      expect(first.services.authState.isAuthenticated, isTrue);
      await second.inbox.markAsUnread(id);
      foreground.add(push);
      await first.settle();
      expect(first.requests.last, ('GET', path, 404));
      opened
        ..add(push)
        ..add(push);
      await first.settle();
      expect(first.requests.last, ('POST', '$path/read', 404));
      expect(alerts, [false]);
      expect(destinations, hasLength(1));
      expect((await second.inbox.notification(id)).unread, isTrue);
      expect(
        (await first.inbox.notifications()).items.any(
          (n) => ids.contains(n.id),
        ),
        isFalse,
      );
      await first.services.authState.signOut();
      await second.services.authState.signOut();
    },
  );
}
