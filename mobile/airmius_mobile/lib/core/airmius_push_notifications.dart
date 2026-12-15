import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

import '../firebase_options.dart';

/// FCM calls this function from a separate Dart isolate for background data.
/// Server messages also contain a notification payload, so Android/iOS render
/// them natively while the Flutter process is stopped or the screen is locked.
@pragma('vm:entry-point')
Future<void> airmiusFirebaseMessagingBackgroundHandler(
  RemoteMessage message,
) async {
  if (Firebase.apps.isEmpty) {
    await Firebase.initializeApp(
      options: DefaultFirebaseOptions.currentPlatform,
    );
  }
}

class AirmiusPushNotifications {
  const AirmiusPushNotifications._();

  static bool get supported =>
      !kIsWeb &&
      (defaultTargetPlatform == TargetPlatform.android ||
          defaultTargetPlatform == TargetPlatform.iOS);

  static const _channel = MethodChannel('com.airmius.app/push_notifications');

  /// Removing delivered notifications never needs to request permission and
  /// must not block local sign-out when the platform integration is missing.
  static Future<void> clearDelivered() async {
    if (!supported) return;
    try {
      await _channel.invokeMethod<void>('clearDelivered');
    } on MissingPluginException {
      // Older native shells do not implement this channel.
    } on PlatformException {
      // The OS notification service can be unavailable during shutdown.
    }
  }

  static Future<List<int>> deliveredIds() async {
    if (!supported) return const [];
    try {
      final ids = await _channel.invokeListMethod<int>('deliveredIds');
      return ids?.where((id) => id > 0).toSet().toList() ?? const [];
    } on MissingPluginException {
      return const [];
    } on PlatformException {
      return const [];
    }
  }

  static Future<void> removeDelivered(List<int> ids) async {
    if (!supported || ids.isEmpty) return;
    try {
      await _channel.invokeMethod<void>('removeDelivered', ids);
    } on MissingPluginException {
      // Older shells only support a full clear at sign-out.
    } on PlatformException {
      // Retry from a fresh tray snapshot on the next badge refresh.
    }
  }

  static Future<void> initialize() async {
    if (!supported) return;

    if (Firebase.apps.isEmpty) {
      await Firebase.initializeApp(
        options: DefaultFirebaseOptions.currentPlatform,
      );
    }

    FirebaseMessaging.onBackgroundMessage(
      airmiusFirebaseMessagingBackgroundHandler,
    );

    await FirebaseMessaging.instance.setForegroundNotificationPresentationOptions(
      // Let the inbox verify ownership before foreground presentation.
      alert: false,
      badge: false,
      sound: false,
    );
  }

  static String? deepLinkFor(RemoteMessage message) {
    final value = message.data['deep_link']?.toString().trim();
    return value == null || value.isEmpty ? null : value;
  }
}
