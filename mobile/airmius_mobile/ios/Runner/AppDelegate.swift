import Flutter
import UIKit
import UserNotifications

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterImplicitEngineDelegate {
  private let deepLinkChannelName = "com.airmius.app/deep_links"
  private let browserChannelName = "com.airmius.app/browser"
  private var initialLink: String?
  private var deepLinkChannel: FlutterMethodChannel?
  private var browserChannel: FlutterMethodChannel?

  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    if let url = launchOptions?[.url] as? URL {
      initialLink = url.absoluteString
    }

    let result = super.application(application, didFinishLaunchingWithOptions: launchOptions)
    configureDeepLinkChannel()
    return result
  }

  func didInitializeImplicitFlutterEngine(_ engineBridge: FlutterImplicitEngineBridge) {
    GeneratedPluginRegistrant.register(with: engineBridge.pluginRegistry)
    let notices = FlutterMethodChannel(
      name: "com.airmius.app/push_notifications",
      binaryMessenger: engineBridge.applicationRegistrar.messenger()
    )
    notices.setMethodCallHandler { call, result in
      guard ["clearDelivered", "deliveredIds", "removeDelivered"].contains(call.method) else {
        result(FlutterMethodNotImplemented)
        return
      }
      let center = UNUserNotificationCenter.current()
      let requested = Set((call.arguments as? [NSNumber] ?? []).map { $0.intValue })
      let clearAll = call.method == "clearDelivered"
      let listOnly = call.method == "deliveredIds"
      center.getDeliveredNotifications { notifications in
        var delivered = Set<Int>()
        let identifiers = notifications.compactMap { notification -> String? in
          let request = notification.request
          guard request.trigger is UNPushNotificationTrigger,
                let rawId = request.content.userInfo["notification_id"],
                let id = Int(String(describing: rawId)), id > 0 else {
            return nil
          }
          delivered.insert(id)
          return clearAll || requested.contains(id) ? request.identifier : nil
        }
        if !listOnly && !identifiers.isEmpty {
          center.removeDeliveredNotifications(withIdentifiers: identifiers)
        }
        let ids = Array(delivered)
        DispatchQueue.main.async { result(listOnly ? ids : nil) }
      }
    }
  }

  override func application(
    _ app: UIApplication,
    open url: URL,
    options: [UIApplication.OpenURLOptionsKey : Any] = [:]
  ) -> Bool {
    openDeepLink(url.absoluteString)
    return true
  }

  override func application(
    _ application: UIApplication,
    continue userActivity: NSUserActivity,
    restorationHandler: @escaping ([UIUserActivityRestoring]?) -> Void
  ) -> Bool {
    guard userActivity.activityType == NSUserActivityTypeBrowsingWeb,
          let url = userActivity.webpageURL else {
      return false
    }

    openDeepLink(url.absoluteString)
    return true
  }

  private func configureDeepLinkChannel() {
    guard deepLinkChannel == nil,
          let controller = window?.rootViewController as? FlutterViewController else {
      return
    }

    let channel = FlutterMethodChannel(
      name: deepLinkChannelName,
      binaryMessenger: controller.binaryMessenger
    )
    channel.setMethodCallHandler { [weak self] call, result in
      guard call.method == "getInitialLink" else {
        result(FlutterMethodNotImplemented)
        return
      }
      result(self?.initialLink)
    }
    deepLinkChannel = channel

    let browser = FlutterMethodChannel(
      name: browserChannelName,
      binaryMessenger: controller.binaryMessenger
    )
    browser.setMethodCallHandler { call, result in
      guard call.method == "open" else {
        result(FlutterMethodNotImplemented)
        return
      }
      guard let rawUrl = call.arguments as? String,
            let url = URL(string: rawUrl) else {
        result(FlutterError(code: "invalid_url", message: "No valid URL was provided.", details: nil))
        return
      }
      UIApplication.shared.open(url)
      result(nil)
    }
    browserChannel = browser
  }

  private func openDeepLink(_ link: String) {
    initialLink = link
    configureDeepLinkChannel()
    deepLinkChannel?.invokeMethod("openDeepLink", arguments: link)
  }
}
