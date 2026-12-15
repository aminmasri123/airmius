import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:flutter_test/flutter_test.dart';

class _Storage implements AirmiusPreferencesStore {
  String? value;
  @override
  Future<String?> readString(String key) async => value;
  @override
  Future<void> writeString(String key, String data) async => value = data;
}

class _Network implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  final sending = Completer<void>();
  Completer<AirmiusApiResponse>? waiting;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (!sending.isCompleted) sending.complete();
    if (waiting != null) return waiting!.future;
    return const AirmiusApiResponse(statusCode: 200, body: '{}');
  }
}

const _session = AirmiusSession(
  locale: 'de',
  token: 'new-token',
  user: AirmiusUser(id: 1, name: 'A', email: 'a@example.test', role: 'player'),
);
const _read = AirmiusApiRequest(
  method: 'POST',
  path: '/api/v1/notifications/7/read',
);
const _unread = AirmiusApiRequest(
  method: 'POST',
  path: '/api/v1/notifications/7/unread',
  headers: {'Idempotency-Key': 'from-client-1234'},
);

void main() {
  late _Storage storage;
  late _Network network;
  AirmiusQueuedTransport restart() => AirmiusQueuedTransport(
    inner: network,
    store: storage,
    timeout: const Duration(seconds: 1),
  )..bindSession(_session);

  setUp(() {
    storage = _Storage();
    network = _Network();
  });

  test(
    'offline queue migrates valid items without replaying obsolete or sensitive entries',
    () async {
      storage.value = jsonEncode([
        {'request': null},
        for (final path in [
          '/api/v1/mobile/sync',
          '/api/v1/ai/communication-drafts',
          _read.path,
        ])
          {
            'owner_user_id': 1,
            'request': {'path': path, 'method': 'POST'},
          },
      ]);
      final client = restart();
      expect(await client.flush(), hasLength(1));
      expect(network.requests.single.path, _read.path);
      expect(network.requests.single.headers['Idempotency-Key'], isNotEmpty);
      expect(storage.value, '[]');
    },
  );

  for (final code in [429, 503, 599]) {
    test(
      'offline queue keeps pending writes in order through $code and restart',
      () async {
        final client = restart()..offline = true;
        await Future.wait([client.send(_read), client.send(_unread)]);
        expect((jsonDecode(storage.value!) as List), hasLength(2));
        expect(await client.flush(), isEmpty);
        client.offline = false;
        final gate = network.waiting = Completer<AirmiusApiResponse>();
        final first = client.flush();
        final concurrent = client.flush();
        await network.sending.future;
        final persistedWhileSending = storage.value;
        gate.complete(AirmiusApiResponse(statusCode: code, body: '{}'));
        expect((await first).single.statusCode, code);
        expect((await concurrent).single.statusCode, code);
        expect(network.requests, hasLength(1));
        expect(jsonDecode(persistedWhileSending!), hasLength(2));
        expect(storage.value, persistedWhileSending);
        final key = network.requests.single.headers['Idempotency-Key'];
        expect(key, isNotEmpty);
        expect(storage.value, isNot(contains('new-token')));
        network.waiting = null;
        final next = restart();
        expect(await next.flush(), hasLength(2));
        expect(network.requests.map((r) => r.path), [
          _read.path,
          _read.path,
          _unread.path,
        ]);
        expect(network.requests[1].headers['Idempotency-Key'], key);
        expect(
          network.requests[2].headers['Idempotency-Key'],
          'from-client-1234',
        );
        expect(storage.value, '[]');
      },
    );
  }

  test(
    'offline queue cannot resurrect requests cleared while sending',
    () async {
      final client = restart()..offline = true;
      await client.send(_read);
      await client.send(_unread);
      client.offline = false;
      final gate = network.waiting = Completer<AirmiusApiResponse>();
      final sent = client.flush();
      await network.sending.future;
      await client.clear();
      gate.complete(const AirmiusApiResponse(statusCode: 599, body: '{}'));
      await sent;
      expect(client.queue, isEmpty);
      expect(network.requests, hasLength(1));
      expect(storage.value, '[]');
    },
  );

  test(
    'an account change during replay stops the remaining requests',
    () async {
      final client = restart()..offline = true;
      await client.send(_read);
      await client.send(_unread);
      client.offline = false;
      final gate = network.waiting = Completer<AirmiusApiResponse>();
      final sent = client.flush();
      await network.sending.future;
      client.bindSession(
        const AirmiusSession(
          locale: 'de',
          token: 'second-token',
          user: AirmiusUser(
            id: 2,
            name: 'B',
            email: 'b@example.test',
            role: 'player',
          ),
        ),
      );
      gate.complete(const AirmiusApiResponse(statusCode: 200, body: '{}'));
      await sent;
      expect(network.requests, hasLength(1));
      expect(
        network.requests.single.headers['Authorization'],
        'Bearer new-token',
      );
      expect(client.queue.single.ownerUserId, 1);
      await client.flush();
      expect(network.requests, hasLength(1));
      expect(client.queue, isEmpty);
    },
  );

  test(
    'offline queue refuses AI notes, unsupported batches and reads',
    () async {
      final client = restart()..offline = true;
      const prompt = AirmiusApiRequest(
        method: 'POST',
        path: '/api/v1/ai/communication-drafts',
        body: {'notes': 'private'},
      );
      for (final request in [
        prompt,
        const AirmiusApiRequest(
          method: 'POST',
          path: '/api/v1/mobile/sync',
          body: {'action': 'noop'},
        ),
        const AirmiusApiRequest(method: 'GET', path: '/api/v1/notifications'),
      ]) {
        expect((await client.send(request)).statusCode, 503);
      }
      expect(storage.value, isNull);
      client.offline = false;
      network.waiting = Completer<AirmiusApiResponse>();
      final reply = client.send(prompt);
      await network.sending.future;
      network.waiting!.completeError(TimeoutException('timeout'));
      expect((await reply).statusCode, 599);
      expect(network.requests, hasLength(1));
    },
  );
}
