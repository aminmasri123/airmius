import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'airmius_api_client.dart';
import 'guest_marketplace_transport.dart';
import 'airmius_firebase_push_token_provider.dart';
import 'airmius_api_repositories.dart';
import 'airmius_auth_state.dart';
import 'airmius_preferences_store.dart';
import 'airmius_push_device_registry.dart';
import 'airmius_secure_token_store.dart';

class AirmiusAppEnvironment {
  const AirmiusAppEnvironment({
    required this.apiBaseUrl,
    this.locale = 'de',
    this.enableOfflineQueue = true,
    this.requestTimeout = const Duration(seconds: 45),
  });

  final String apiBaseUrl;
  final String locale;
  final bool enableOfflineQueue;
  final Duration requestTimeout;
}

class AirmiusServiceContainer {
  AirmiusServiceContainer({
    required this.environment,
    required AirmiusApiTransport transport,
    AirmiusTokenStore? tokenStore,
    AirmiusPreferencesStore? offlineQueueStore,
    AirmiusPreferencesStore? pushDeviceStore,
    AirmiusPushTokenProvider? pushTokenProvider,
  }) : tokenStore = tokenStore ?? AirmiusSecureTokenStore(),
       pushDevices = AirmiusPushDeviceRegistry(
         store: pushDeviceStore ?? createAirmiusPreferencesStore(),
         tokenProvider: pushTokenProvider ?? AirmiusFirebasePushTokenProvider(),
         locale: environment.locale,
       ),
       _transport = environment.enableOfflineQueue
           ? AirmiusQueuedTransport(
               inner: transport,
               timeout: environment.requestTimeout,
               store: offlineQueueStore ?? createAirmiusPreferencesStore(),
             )
           : transport {
    authState = AirmiusAuthState(
      tokenStore: this.tokenStore,
      clientFactory: clientForSession,
      onAuthenticated: (session) =>
          pushDevices.registerIfOptedInWithRetry(clientForSession(session)),
      onBeforeSignOut: (session) async {
        await pushDevices.unregister(clientForSession(session));
        final queuedTransport = _transport;
        if (queuedTransport is AirmiusQueuedTransport) {
          await queuedTransport.clear();
        }
      },
    );
  }

  final AirmiusAppEnvironment environment;
  final AirmiusApiTransport _transport;
  late final AirmiusApiTransport transport = AirmiusSessionTransport(
    inner: _transport,
    onUnauthorized: authState.expireSession,
  );
  final AirmiusTokenStore tokenStore;
  bool get isOffline =>
      _transport is AirmiusQueuedTransport && _transport.offline;
  late final GuestMarketplaceTransport guestMarketplaceTransport =
      GuestMarketplaceTransport(transport);
  final AirmiusPushDeviceRegistry pushDevices;
  late final AirmiusAuthState authState;

  AirmiusApiClient clientForSession(AirmiusSession? session) {
    final queuedTransport = _transport;
    if (queuedTransport is AirmiusQueuedTransport) {
      queuedTransport.bindSession(session);
    }

    return AirmiusApiClient(
      transport: transport,
      baseUrl: environment.apiBaseUrl,
      token: session?.token,
      locale: session?.locale ?? environment.locale,
    );
  }

  AirmiusRepositoryBundle repositoriesFor(AirmiusSession? session) =>
      AirmiusRepositoryBundle.api(clientForSession(session));

  AirmiusRepositoryBundle get repositories =>
      repositoriesFor(authState.session);
}

/// Handles revoked and suspended sessions for JSON requests and direct uploads.
class AirmiusSessionTransport implements AirmiusApiTransport {
  const AirmiusSessionTransport({
    required this.inner,
    required this.onUnauthorized,
  });
  final AirmiusApiTransport inner;
  final Future<void> Function(String token, {String? message}) onUnauthorized;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final response = await inner.send(request);
    final authorization = request.headers['Authorization'];
    if (authorization != null && authorization.startsWith('Bearer ')) {
      final token = authorization.substring(7);
      if (response.statusCode == 401) {
        await onUnauthorized(token);
      } else if (response.statusCode == 423) {
        final error = AirmiusApiException(
          statusCode: response.statusCode,
          body: response.body,
          path: request.path,
        );
        await onUnauthorized(token, message: error.userMessage);
      }
    }
    return response;
  }
}

class AirmiusQueuedTransport implements AirmiusApiTransport {
  AirmiusQueuedTransport({
    required this.inner,
    required this.timeout,
    this.store,
    this.storageKey = defaultStorageKey,
    this.maxRetries = 2,
  });

  static const defaultStorageKey = 'airmius.offline.queue.v1';

  final AirmiusApiTransport inner;
  final Duration timeout;
  final AirmiusPreferencesStore? store;
  final String storageKey;
  final int maxRetries;
  final List<AirmiusQueuedRequest> queue = [];

  bool offline = false;
  Future<void>? _restoring;
  Future<void> _writing = Future.value();
  Future<List<AirmiusApiResponse>>? _flushing;
  int _queueVersion = 0;
  int? _activeUserId;
  String? _authorizationHeader;

  void bindSession(AirmiusSession? session) {
    _activeUserId = session?.user?.id;
    _authorizationHeader = session == null || session.token.isEmpty
        ? null
        : 'Bearer ${session.token}';
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (!offline) return _sendOnline(request);
    final owner = _activeUserId;
    final version = _queueVersion;
    await _restoreQueue();

    // Saving a new search would persist its terms and return a synthetic 202
    // without the view id. Do not disturb previously queued workspace edits.
    final createsSearch =
        request.method == 'POST' &&
        request.path == '/api/v1/saved-views' &&
        request.body?['workspace'] == 'global_search';
    if (createsSearch ||
        !_canQueue(request) ||
        owner != _activeUserId ||
        version != _queueVersion) {
      return const AirmiusApiResponse(
        statusCode: 503,
        body:
            '{"error":"offline_sensitive_request","message":"Diese Aktion benötigt eine aktive Verbindung und wird aus Sicherheitsgründen nicht offline gespeichert."}',
      );
    }
    final queued = AirmiusQueuedRequest(
      request: _withRetryKey(request),
      queuedAt: DateTime.now(),
      ownerUserId: owner,
    );
    queue.add(queued);
    await _persistQueue();
    return const AirmiusApiResponse(statusCode: 202, body: '{"queued":true}');
  }

  Future<AirmiusApiResponse> _sendOnline(
    AirmiusApiRequest request, {
    bool replay = false,
  }) async {
    var attempt = 0;
    Object? lastError;
    final retries =
        (replay ||
                request.path == '/api/v1/me/club-keys' ||
                request.path.endsWith('/public-share') ||
                request.path == '/api/v1/ai/communication-drafts' ||
                request.path == '/api/v1/training/ai/plans/preview' ||
                _isPlanningRequest(request) ||
                _isClubFinanceRequest(request) ||
                request.path.contains('/sepa-batches') ||
                request.path.contains('/sepa-approval-settings') ||
                request.path.contains('/organization') ||
                request.path.contains('/governance') ||
                request.path.contains('/year-periods') ||
                request.path.contains('/policy-documents') ||
                request.path.contains('/work-automation') ||
                request.path.contains('/metadata') ||
                request.path.startsWith('/api/v1/support/tickets/') ||
                request.path.startsWith('/api/v1/admin/mail/') ||
                request.path.startsWith('/api/v1/admin/platform/moderation/') ||
                _isRoleManagement(request) ||
                _isSubscriptionManagement(request) ||
                request.path.startsWith('/api/v1/admin/support/tickets')) &&
            request.method != 'GET'
        ? 0
        : maxRetries;
    while (attempt <= retries) {
      try {
        return await inner.send(request).timeout(switch (request.path) {
          '/api/v1/training/ai/plans/preview' => const Duration(seconds: 210),
          '/api/v1/ai/communication-drafts' => const Duration(seconds: 100),
          _ => timeout,
        });
      } catch (error) {
        lastError = error;
        attempt += 1;
      }
    }

    return AirmiusApiResponse(
      statusCode: 599,
      body: jsonEncode({
        'error': 'transport_failed',
        'message': _transportErrorMessage(lastError),
      }),
    );
  }

  bool _canQueue(AirmiusApiRequest request) =>
      const {'POST', 'PUT', 'PATCH', 'DELETE'}.contains(request.method) &&
      request.path != '/api/v1/mobile/sync' &&
      !_isSensitiveRequest(request);

  AirmiusApiRequest _withRetryKey(AirmiusApiRequest request) {
    if (request.headers.keys.any(
      (name) => name.toLowerCase() == 'idempotency-key',
    )) {
      return request;
    }
    final random = Random.secure();
    final key = List.generate(
      16,
      (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0'),
    ).join();
    return AirmiusApiRequest(
      method: request.method,
      path: request.path,
      query: request.query,
      body: request.body,
      headers: {...request.headers, 'Idempotency-Key': key},
    );
  }

  /// Passwords, authentication challenges, account deletion and session
  /// revocation must never be persisted in the offline queue. Besides being
  /// non-idempotent, these requests can contain credentials or one-time codes.
  bool _isSensitiveRequest(AirmiusApiRequest request) {
    final path = request.path.toLowerCase();
    // A scheduled chat may have been published or cancelled before a replay.
    if (path.startsWith('/api/v1/chat/messages/')) {
      if (request.method == 'POST' && path.endsWith('/send-now')) return true;
      if (request.method == 'DELETE' && request.query['scheduled_only'] == '1') {
        return true;
      }
    }
    return _isPlanningRequest(request) ||
        _isClubFinanceRequest(request) ||
        path.startsWith('/api/v1/profile/recommendations/') ||
        path.startsWith('/api/v1/me/club-keys') ||
        RegExp(
          r'^/api/v1/users/\d+/(recommendations|skills/\d+/endorse)$',
        ).hasMatch(path) ||
        path.startsWith('/api/v1/auth/') ||
        path.startsWith('/api/v1/ai/') ||
        path.startsWith('/api/v1/training/ai/') ||
        path.startsWith('/api/v1/support/tickets') ||
        path.startsWith('/api/v1/admin/support/tickets') ||
        path.startsWith('/api/v1/admin/mail/') ||
        path.startsWith('/api/v1/admin/platform/moderation/') ||
        _isRoleManagement(request) ||
        _isSubscriptionManagement(request) ||
        path.startsWith('/api/v1/admin/commerce/coupons') ||
        path == '/api/v1/country-catalog' ||
        ((request.body?['official_club_number']?.toString().trim().isNotEmpty ??
                false) &&
            (path == '/api/v1/clubs' ||
                RegExp(r'^/api/v1/clubs/\d+$').hasMatch(path))) ||
        path.endsWith('/newsletter/status') ||
        path.endsWith('/newsletter/subscription') ||
        RegExp(r'^/api/v1/clubs/\d+(/deletion)?$').hasMatch(path) &&
            request.method == 'DELETE' ||
        RegExp(
          r'^/api/v1/clubs/\d+/(deletion-code|deletion-review|deletion-archive-confirmation)$',
        ).hasMatch(path) ||
        path.endsWith('/deletion') ||
        path.startsWith('/api/v1/account') ||
        path.startsWith('/api/v1/privacy/data-erasure') ||
        path.startsWith('/api/v1/admin/members/') &&
            (request.method == 'DELETE' ||
                path.endsWith('/inactivity-notice')) ||
        path.contains('/password') ||
        path.contains('/two-factor') ||
        path.contains('/two-factor-recovery') ||
        path.contains('/sessions') ||
        path.contains('/email/verification') ||
        path.contains('/organization') ||
        path.contains('/governance') ||
        path.contains('/year-periods') ||
        path.contains('/policy-documents') ||
        path.contains('/work-automation') ||
        path.contains('/metadata') ||
        path.endsWith('/share') ||
        path.endsWith('/public-share') ||
        path.contains('/sepa-batches') ||
        path.contains('/sepa-approval-settings');
  }

  bool _isSubscriptionManagement(AirmiusApiRequest request) => RegExp(
    r'^/api/v1/admin/backoffice/(?:(?:plans|transfers|subscription-invoices|user-subscriptions|club-subscriptions)/|(?:users|clubs)/\d+/subscription$)',
  ).hasMatch(request.path);

  bool _isRoleManagement(AirmiusApiRequest request) => RegExp(
    r'^/api/v1/admin/platform/(roles|permissions|role-assignments)(/|$)',
  ).hasMatch(request.path);

  bool _isClubFinanceRequest(AirmiusApiRequest request) =>
      request.path.startsWith('/api/v1/admin/commerce/club-payouts/') ||
      request.path.startsWith('/api/v1/admin/commerce/public-contact-requests/') ||
      RegExp(
        r'^/api/v1/clubs/\d+/(budgets|procurements|money-accounts|money-transfers|finance-scopes|finance-references)(/|$)',
      ).hasMatch(request.path) ||
      RegExp(
        r'^/api/v1/teams/\d+/penalty-fees/\d+/(paid|refund)$',
      ).hasMatch(request.path);

  bool _isPlanningRequest(AirmiusApiRequest request) => RegExp(
    r'^/api/v1/(planning/workspace|family-calendar|competitions|clubs/\d+/competitions|teams/\d+/season-plans)(/|$)',
  ).hasMatch(request.path);

  String _transportErrorMessage(Object? error) {
    if (error is AirmiusApiException) return error.userMessage;

    final text = error?.toString() ?? '';
    if (text.contains('ProgressEvent') || text.contains('[object')) {
      return 'Die API ist nicht erreichbar. Bitte prüfe AIRMIUS_API_BASE_URL, CORS und ob Laravel/XAMPP läuft.';
    }

    if (text.isEmpty) {
      return 'Die API ist nicht erreichbar. Bitte prüfe die Verbindung zum Server.';
    }

    return text;
  }

  Future<List<AirmiusApiResponse>> flush() =>
      _flushing ??= _flushPending().whenComplete(() {
        _flushing = null;
      });

  Future<List<AirmiusApiResponse>> _flushPending() async {
    await _restoreQueue();
    await _writing;
    final responses = <AirmiusApiResponse>[];
    if (offline) return responses;
    final owner = _activeUserId;
    final version = _queueVersion;
    // Keep the durable entry until the server has responded. A failed
    // "read" must not be replayed after a later "unread" on the same item.
    for (final item in List.of(queue)) {
      if (offline || version != _queueVersion || owner != _activeUserId) break;
      if (item.ownerUserId == owner) {
        final response = await _sendOnline(
          _requestForActiveSession(item.request),
          replay: true,
        );
        responses.add(response);
        final status = response.statusCode;
        if (status >= 500 ||
            const {408, 425, 429}.contains(status) ||
            (status == 409 &&
                response.body.contains('idempotency_request_processing'))) {
          break;
        }
      }
      if (queue.remove(item)) await _persistQueue();
    }
    return responses;
  }

  Future<void> clear() async {
    _queueVersion++;
    queue.clear();
    _restoring = Future.value();
    await _persistQueue();
  }

  AirmiusApiRequest _requestForActiveSession(AirmiusApiRequest request) {
    final headers = Map<String, String>.from(request.headers)
      ..removeWhere(
        (key, _) => ['authorization', 'cookie'].contains(key.toLowerCase()),
      );
    final authorization = _authorizationHeader;
    if (authorization != null) {
      headers['Authorization'] = authorization;
    }

    return AirmiusApiRequest(
      method: request.method,
      path: request.path,
      body: request.body,
      query: request.query,
      headers: headers,
    );
  }

  Future<void> _restoreQueue() async {
    final attempt = _restoring ??= _readQueue(_queueVersion);
    try {
      await attempt;
    } catch (_) {
      if (identical(attempt, _restoring)) {
        queue.clear();
        _restoring = null;
      }
      rethrow;
    }
  }

  Future<void> _readQueue(int version) async {
    final queueStore = store;
    if (queueStore == null) return;
    final raw = await queueStore.readString(storageKey);
    if (version != _queueVersion || raw == null || raw.trim().isEmpty) return;
    final Object? decoded;
    try {
      decoded = jsonDecode(raw);
    } on FormatException {
      return;
    }
    if (decoded is! List) return;
    bool changed = false;
    for (final entry in decoded.whereType<Map>()) {
      AirmiusQueuedRequest item;
      try {
        item = AirmiusQueuedRequest.fromJson(entry);
      } on TypeError {
        // A corrupt legacy entry must not discard other pending changes.
        changed = true;
        continue;
      }
      if (!_canQueue(item.request)) {
        changed = true;
        continue;
      }
      final request = _withRetryKey(item.request);
      if (!identical(request, item.request)) changed = true;
      queue.add(
        AirmiusQueuedRequest(
          request: request,
          queuedAt: item.queuedAt,
          ownerUserId: item.ownerUserId,
        ),
      );
    }
    if (changed) await _persistQueue();
  }

  Future<void> _persistQueue() {
    final queueStore = store;
    if (queueStore == null) return Future.value();
    final data = jsonEncode(queue.map((item) => item.toJson()).toList());
    // Serialize writes so that a slower, older snapshot cannot undo a clear.
    final write = _writing.then(
      (_) => queueStore.writeString(storageKey, data),
    );
    _writing = write.catchError((Object _) {});
    return write;
  }
}

class AirmiusQueuedRequest {
  const AirmiusQueuedRequest({
    required this.request,
    required this.queuedAt,
    this.ownerUserId,
  });

  final AirmiusApiRequest request;
  final DateTime queuedAt;
  final int? ownerUserId;

  factory AirmiusQueuedRequest.fromJson(Map<dynamic, dynamic> json) {
    final request = json['request'];
    return AirmiusQueuedRequest(
      request: AirmiusApiRequest(
        method: '${(request as Map)['method']}',
        path: '${request['path']}',
        body: request['body'] is Map
            ? Map<String, dynamic>.from(request['body'] as Map)
            : null,
        query: request['query'] is Map
            ? Map<String, String>.from(
                (request['query'] as Map).map(
                  (key, value) => MapEntry('$key', '$value'),
                ),
              )
            : const {},
        headers: request['headers'] is Map
            ? Map<String, String>.from(
                (request['headers'] as Map).map(
                  (key, value) => MapEntry('$key', '$value'),
                ),
              )
            : const {},
      ),
      queuedAt: DateTime.tryParse('${json['queued_at']}') ?? DateTime.now(),
      ownerUserId: int.tryParse('${json['owner_user_id'] ?? ''}'),
    );
  }

  Map<String, dynamic> toJson() {
    final safeHeaders = Map<String, String>.from(request.headers)
      ..removeWhere(
        (key, _) => ['authorization', 'cookie'].contains(key.toLowerCase()),
      );

    return {
      'queued_at': queuedAt.toIso8601String(),
      if (ownerUserId != null) 'owner_user_id': ownerUserId,
      'request': {
        'method': request.method,
        'path': request.path,
        if (request.body != null) 'body': request.body,
        if (request.query.isNotEmpty) 'query': request.query,
        if (safeHeaders.isNotEmpty) 'headers': safeHeaders,
      },
    };
  }
}

class AirmiusStaticTransport implements AirmiusApiTransport {
  const AirmiusStaticTransport(this.responses);

  final Map<String, AirmiusApiResponse> responses;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final key = '${request.method} ${request.path}';
    return responses[key] ??
        const AirmiusApiResponse(
          statusCode: 404,
          body: '{"error":"not_found"}',
        );
  }
}
