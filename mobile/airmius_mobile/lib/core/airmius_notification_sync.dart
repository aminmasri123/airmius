import 'airmius_api_models.dart';
import 'airmius_push_notifications.dart';
import 'airmius_service_container.dart';

typedef NotificationPageListener =
    void Function(AirmiusPage<AirmiusNotification> page);

/// Forward each successful badge read to this account's open screens.
/// No notification payloads are retained here.
class AirmiusNotificationSync {
  AirmiusNotificationSync._();
  static final _instances = Expando<AirmiusNotificationSync>();

  static AirmiusNotificationSync of(AirmiusServiceContainer services) {
    final existing = _instances[services];
    if (existing != null) return existing;
    final auth = services.authState;
    final token = auth.session?.token;
    final id = auth.user?.id;
    final sync = AirmiusNotificationSync._();
    void resetOnAccountChange() {
      if (token == auth.session?.token && id == auth.user?.id) return;
      auth.removeListener(resetOnAccountChange);
      sync.invalidate();
      sync._listeners.clear();
      _instances[services] = null;
    }

    auth.addListener(resetOnAccountChange);
    return _instances[services] = sync;
  }

  final _listeners = <NotificationPageListener>{};
  int _revision = 0;
  bool _checkingTray = false;
  int get revision => _revision;
  void invalidate() => _revision++;
  void add(NotificationPageListener listener) => _listeners.add(listener);
  void remove(NotificationPageListener listener) => _listeners.remove(listener);

  /// Never infer reads from a badge or from absence on the first page.
  Future<void> reconcileDelivered(AirmiusServiceContainer services) async {
    final auth = services.authState;
    final actor = auth.user?.id;
    final startedAt = _revision;
    bool current() =>
        auth.isAuthenticated &&
        auth.user?.id == actor &&
        startedAt == _revision &&
        _instances[services] == this;
    if (_checkingTray || actor == null || actor < 1 || !current()) return;
    _checkingTray = true;
    try {
      final delivered = await AirmiusPushNotifications.deliveredIds();
      for (var start = 0; start < delivered.length; start += 100) {
        if (!current()) return;
        final ids = delivered.skip(start).take(100).toList();
        final response = await services
            .clientForSession(auth.session)
            .deliveredNotificationStatus(actor, ids);
        final data = response['data'];
        if (!current() ||
            data is! Map ||
            data['actor_id'] != actor ||
            data['checked_count'] != ids.length) {
          return;
        }
        final remove = data['remove_ids'];
        if (remove is! List ||
            !remove.every((id) => id is int && ids.contains(id))) {
          return;
        }
        await AirmiusPushNotifications.removeDelivered(remove.cast<int>());
      }
    } catch (_) {
      // Offline, old server or unavailable native API. Keep the current tray.
    } finally {
      _checkingTray = false;
    }
  }

  void publish(AirmiusPage<AirmiusNotification> page, int startedAt) {
    if (startedAt != _revision || page.currentPage != 1) return;
    for (final listener in _listeners.toList()) {
      listener(page);
    }
  }
}
