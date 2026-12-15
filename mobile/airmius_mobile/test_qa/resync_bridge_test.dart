import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

class _LocalStore implements AirmiusPreferencesStore {
  String? value;
  @override
  Future<String?> readString(String key) async => value;
  @override
  Future<void> writeString(String key, String data) async => value = data;
}

void main() {
  test(
    'T36-13 Flutter reads and removes only its local test notification',
    () async {
      await withTestAthlete((api, phase, _, id) async {
        final current = AirmiusUser.fromJson(
          (await api.me())['data'] as JsonMap,
        );
        final session = AirmiusSession(
          token: api.token!,
          locale: 'de',
          user: current,
        );
        final store = _LocalStore();
        AirmiusQueuedTransport restart() => AirmiusQueuedTransport(
          inner: api.transport,
          timeout: const Duration(seconds: 8),
          store: store,
        )..bindSession(session);
        Future<int> pending() async {
          final data = (await api.mobileSync())['data'];
          expect(data['api_version'], 'v1');
          final entry = (data['domains'] as List).singleWhere(
            (v) => v['key'] == 'notifications',
          );
          expect(entry['supports_delta'], isFalse);
          return data['pending']['unread_notifications'] as int;
        }

        Future<Iterable> selected() async =>
            ((await api.notifications())['data'] as List).where(
              (v) => v['id'] == id,
            );
        final count = await pending();
        expect(count, greaterThan(0));
        expect((await selected()).single['read'], isFalse);
        final offline = restart()..offline = true;
        final client = AirmiusApiClient(
          transport: offline,
          baseUrl: api.baseUrl,
          token: api.token,
        );
        final remove = phase == 'verify';
        final queued = remove
            ? await client.deleteNotification(id!)
            : await client.markNotificationAsRead(id!);
        expect(queued['queued'], isTrue);
        expect(store.value, isNot(contains(api.token!)));
        expect(await pending(), count);
        final restored = restart();
        expect((await restored.flush()).single.statusCode, 200);
        expect(await restored.flush(), isEmpty);
        expect(store.value, '[]');
        for (var pass = 0; pass < 2; pass++) {
          expect(await pending(), count - 1);
          final entries = await selected();
          if (remove) {
            expect(entries, isEmpty);
          } else {
            expect(entries.single['read'], isTrue);
          }
        }
      });
    },
  );
}
