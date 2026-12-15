package com.airmius.app

import android.app.NotificationChannel
import android.app.NotificationManager
import android.os.Build
import android.content.Intent
import android.net.Uri
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {
    private val channelName = "com.airmius.app/deep_links"
    private val browserChannelName = "com.airmius.app/browser"
    private var initialLink: String? = null
    private var methodChannel: MethodChannel? = null

    override fun onCreate(savedInstanceState: android.os.Bundle?) {
        super.onCreate(savedInstanceState)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.O) {
            val channel = NotificationChannel(
                getString(R.string.airmius_push_channel_id),
                getString(R.string.airmius_push_channel_name),
                NotificationManager.IMPORTANCE_HIGH,
            ).apply {
                description = getString(R.string.airmius_push_channel_description)
                enableVibration(true)
                lockscreenVisibility = android.app.Notification.VISIBILITY_PRIVATE
            }
            getSystemService(NotificationManager::class.java)
                ?.createNotificationChannel(channel)
        }
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, "com.airmius.app/push_notifications")
            .setMethodCallHandler { call, result ->
                when (call.method) {
                    "deliveredIds" -> result.success(deliveredPushes(emptySet()))
                    "clearDelivered", "removeDelivered" -> {
                        val ids = if (call.method == "clearDelivered") null else {
                            (call.arguments as? List<*>)?.mapNotNull { (it as? Number)?.toLong() }
                                ?.toSet().orEmpty()
                        }
                        deliveredPushes(ids)
                        result.success(null)
                    }
                    else -> result.notImplemented()
                }
            }
        initialLink = intent?.dataString
        methodChannel = MethodChannel(flutterEngine.dartExecutor.binaryMessenger, channelName).also { channel ->
            channel.setMethodCallHandler { call, result ->
                when (call.method) {
                    "getInitialLink" -> {
                        val link = initialLink
                        initialLink = null
                        result.success(link)
                    }
                    else -> result.notImplemented()
                }
            }
        }
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, browserChannelName).setMethodCallHandler { call, result ->
            when (call.method) {
                "open" -> {
                    val url = call.arguments?.toString()
                    if (url.isNullOrBlank()) {
                        result.error("invalid_url", "No URL was provided.", null)
                        return@setMethodCallHandler
                    }
                    startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url)))
                    result.success(null)
                }
                else -> result.notImplemented()
            }
        }
    }

    // null clears all tagged pushes on sign-out, an empty set is read-only.
    private fun deliveredPushes(remove: Set<Long>?): List<Long> {
        val manager = getSystemService(NotificationManager::class.java) ?: return emptyList()
        val ids = mutableSetOf<Long>()
        // MobilePushDeliveryService uses airmius-{notification_id} as the FCM
        // tag. Leave local reminders and foreground service notices alone.
        val tagPattern = Regex("airmius-[1-9][0-9]*")
        for (notice in manager.activeNotifications) {
            val tag = notice.tag ?: continue
            if (!tagPattern.matches(tag)) continue
            val id = tag.removePrefix("airmius-").toLongOrNull() ?: continue
            ids.add(id)
            if (remove == null || id in remove) {
                manager.cancel(tag, notice.id)
            }
        }
        return ids.toList()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        val link = intent.dataString ?: return
        initialLink = link
        methodChannel?.invokeMethod("openDeepLink", link)
    }
}
