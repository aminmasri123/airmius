import 'dart:async';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import 'airmius_api_client.dart';
import 'airmius_deep_links.dart';
import 'airmius_notification_sync.dart';
import 'airmius_push_notifications.dart';
import 'airmius_service_container.dart';

class AirmiusPushEvents {
  const AirmiusPushEvents({
    required this.opened,
    required this.foreground,
    required this.initial,
  });

  factory AirmiusPushEvents.firebase() => AirmiusPushEvents(
    opened: FirebaseMessaging.onMessageOpenedApp,
    foreground: FirebaseMessaging.onMessage,
    initial: () => FirebaseMessaging.instance.getInitialMessage(),
  );

  final Stream<RemoteMessage> opened;
  final Stream<RemoteMessage> foreground;
  final Future<RemoteMessage?> Function() initial;
}

/// Keep notification taps separate from login callbacks and from ordinary
/// links. The API checks the notification's owner before revealing a target.
class AirmiusPushInbox {
  AirmiusPushInbox({
    required this.services,
    required this.navigate,
    required this.showAlert,
  });

  final AirmiusServiceContainer services;
  final void Function(String) navigate;
  final void Function({required bool failed, required VoidCallback action})
  showAlert;
  final _subscriptions = <StreamSubscription<RemoteMessage>>[];
  final _seen = <(int, bool)>{};
  final _completedTaps = <int>{};
  final _resolver = AirmiusDeepLinkResolver();
  int _epoch = 0;
  int _lastTap = 0;
  bool _ready = false;
  RemoteMessage? _pendingTap;

  void listen(AirmiusPushEvents events) {
    _subscriptions.add(events.opened.listen(_tap));
    _subscriptions.add(
      events.foreground.listen((message) {
        if (_ready) unawaited(_handle(message, tapped: false));
      }),
    );
    unawaited(_initial(events));
  }

  Future<void> _initial(AirmiusPushEvents events) async {
    final epoch = _epoch;
    try {
      final message = await events.initial();
      if (message != null &&
          epoch == _epoch &&
          _lastTap == 0 &&
          _pendingTap == null) {
        _tap(message);
      }
    } catch (_) {
      // Missing Firebase configuration must not block startup.
    }
  }

  void resume() {
    _ready = true;
    final tap = _pendingTap;
    _pendingTap = null;
    if (tap != null) _tap(tap);
  }

  void clear() {
    _epoch++;
    _pendingTap = null;
    _seen.clear();
    _completedTaps.clear();
  }

  void dispose() {
    clear();
    for (final subscription in _subscriptions) {
      unawaited(subscription.cancel());
    }
    _subscriptions.clear();
  }

  void _tap(RemoteMessage message) {
    if (!_ready) {
      _pendingTap = message;
      return;
    }
    unawaited(_handle(message, tapped: true));
  }

  Future<void> _handle(RemoteMessage message, {required bool tapped}) async {
    final auth = services.authState;
    final user = auth.user;
    final id = int.tryParse('${message.data['notification_id']}');
    if (!auth.isAuthenticated ||
        user == null ||
        !user.emailVerified ||
        user.isProfileIncomplete ||
        user.requiresGuardianConsent ||
        id == null ||
        id < 1) {
      return;
    }
    // Reserve a completed tap while rechecking it. Concurrent callbacks for
    // the same delivery must not start a second request or navigation.
    final repeat = tapped && _completedTaps.remove(id);
    if (!repeat && (_seen.contains((id, true)) || !_seen.add((id, tapped)))) {
      return;
    }
    if (_seen.length > 128) {
      final oldest = _seen.first;
      _seen.remove(oldest);
      if (oldest.$2) _completedTaps.remove(oldest.$1);
    }
    final epoch = _epoch;
    final tap = tapped ? ++_lastTap : _lastTap;
    final sync = AirmiusNotificationSync.of(services);
    bool sameSession() =>
        epoch == _epoch &&
        auth.isAuthenticated &&
        auth.user?.id == user.id &&
        sync == AirmiusNotificationSync.of(services);
    bool current() => sameSession() && _lastTap == tap;
    void retry() {
      if (sameSession()) _tap(message);
    }

    var confirmed = repeat;
    try {
      final inbox = services.repositories.notifications;
      if (repeat) {
        // A second device can mark this notification unread again, even if
        // it no longer appears on the first page of the local inbox.
        final latest = await inbox.notification(id);
        if (!current() || latest.id != id || !latest.unread) return;
      }
      final item = tapped
          ? await inbox.markAsRead(id)
          : await inbox.notification(id);
      confirmed = tapped && item.id == id;
      if (!current() || item.id != id) return;
      if (!tapped) {
        if (item.unread) showAlert(failed: false, action: retry);
        return;
      }
      sync.invalidate();
      for (final link in [
        item.actionUrl,
        AirmiusPushNotifications.deepLinkFor(message),
      ]) {
        if (link == null || link.trim().isEmpty) continue;
        final type = _resolver.resolve(link).type;
        // A generic inbox link has no separate destination. Keep the specific
        // item that the server just verified for this account.
        if (type == AirmiusDeepLinkTargetType.notifications ||
            type == AirmiusDeepLinkTargetType.notification) {
          navigate('airmius://notifications/$id');
          return;
        }
        if (type != AirmiusDeepLinkTargetType.unknown &&
            type != AirmiusDeepLinkTargetType.passwordReset &&
            type != AirmiusDeepLinkTargetType.emailVerification) {
          navigate(link);
          return;
        }
      }
      navigate('airmius://notifications/$id');
    } catch (error) {
      if (!current()) return;
      // A stale or foreign notification has no destination in this account.
      if (error is AirmiusApiException &&
          const {401, 403, 404, 410}.contains(error.statusCode)) {
        return;
      }
      if (!repeat) _seen.remove((id, tapped));
      if (tapped) showAlert(failed: true, action: retry);
    } finally {
      if (confirmed && sameSession() && _seen.contains((id, true))) {
        _completedTaps.add(id);
      }
    }
  }
}
