import 'dart:async';

import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'core/airmius_l10n.dart';
import 'core/airmius_accessibility_scope.dart';
import 'core/airmius_auth_state.dart';
import 'core/airmius_deep_link_inbox.dart';
import 'core/airmius_external_auth_launcher.dart';
import 'core/airmius_http_transport.dart';
import 'core/airmius_preferences.dart';
import 'core/airmius_push_inbox.dart';
import 'core/airmius_push_notifications.dart';
import 'core/airmius_service_container.dart';
import 'core/airmius_services_scope.dart';
import 'core/airmius_social_login.dart';
import 'core/airmius_theme.dart';
import 'core/airmius_theme_mode_scope.dart';
import 'core/airmius_web_location.dart';
import 'navigation/airmius_deep_link_navigator.dart';
import 'screens/login_screen.dart';
import 'screens/email_verification_screen.dart';
import 'screens/permission_onboarding_screen.dart';
import 'screens/profile_completion_gate_screen.dart';
import 'screens/shell_screen.dart';
import 'screens/two_factor_challenge_screen.dart';

bool isAirmiusSocialLoginCallback(Uri uri, {bool web = kIsWeb}) {
  if (uri.scheme == 'airmius' &&
      uri.host == 'auth' &&
      uri.path == '/callback') {
    return true;
  }

  final local = ['127.0.0.1', 'localhost'].contains(uri.host);
  final production =
      uri.scheme == 'https' &&
      (uri.host == 'airmius.com' || uri.host == 'app.airmius.com');
  if (production && uri.path == '/auth/callback') return true;
  if (!web || !(local || (production && uri.host == 'app.airmius.com'))) {
    return false;
  }
  if (!['http', 'https'].contains(uri.scheme)) return false;
  try {
    final params = Uri.splitQueryString(uri.fragment);
    return (uri.queryParameters['token'] ?? '').isNotEmpty ||
        (params['token'] ?? '').isNotEmpty ||
        ((params.containsKey('code') || params.containsKey('error')) &&
            params.containsKey('challenge'));
  } on FormatException {
    return false;
  }
}

class AirmiusApp extends StatefulWidget {
  const AirmiusApp({
    super.key,
    this.services,
    this.preferences,
    this.pushEvents,
  });

  final AirmiusServiceContainer? services;
  final AirmiusPreferences? preferences;
  final AirmiusPushEvents? pushEvents;

  @override
  State<AirmiusApp> createState() => _AirmiusAppState();
}

class _AirmiusAppState extends State<AirmiusApp> with WidgetsBindingObserver {
  static const _configuredApiBaseUrl = String.fromEnvironment(
    'AIRMIUS_API_BASE_URL',
    defaultValue: '',
  );
  static String get _apiBaseUrl {
    final configured = _configuredApiBaseUrl.trim();
    if (configured.isNotEmpty) return _normalizeApiBaseUrl(configured);
    if (kIsWeb && (Uri.base.scheme == 'http' || Uri.base.scheme == 'https')) {
      return _normalizeApiBaseUrl(Uri.base.origin);
    }
    // A debug build running on a physical Android device (or an emulator)
    // cannot reach the developer machine through `http://localhost`; there,
    // localhost points back to the device itself and produces the misleading
    // “server connection interrupted” login error. Local development can
    // still opt into a backend explicitly with
    // `--dart-define=AIRMIUS_API_BASE_URL=http://10.0.2.2:8000` (emulator) or
    // the machine's LAN address. Use the production origin as the safe,
    // working default for every native build.
    return 'https://airmius.com';
  }

  /// The mobile API client uses versioned request paths (for example
  /// `/api/v1/auth/login`) and therefore needs the server origin here. Older
  /// release scripts passed either `app.airmius.com` or an already versioned
  /// `/api/v1` URL; normalize both forms so they cannot create an unreachable
  /// host or a duplicated `/api/v1/api/v1` path.
  static String _normalizeApiBaseUrl(String value) {
    final parsed = Uri.tryParse(value);
    if (parsed == null || !parsed.hasScheme || parsed.host.isEmpty) {
      return value;
    }

    final host = parsed.host.toLowerCase() == 'app.airmius.com'
        ? 'airmius.com'
        : parsed.host;
    var path = parsed.path.replaceFirst(RegExp(r'/+$'), '');
    if (path == '/api' || path == '/api/v1') path = '';

    return parsed
        .replace(host: host, path: path)
        .toString()
        .replaceFirst(RegExp(r'/$'), '');
  }

  AirmiusLanguage _language = AirmiusLanguage.de;
  ThemeMode _themeMode = ThemeMode.dark;
  AirmiusThemePalette _themePalette = AirmiusThemePalette.dark;
  AirmiusTextSize _textSize = AirmiusTextSize.normal;
  GlobalKey<NavigatorState> _navigatorKey = GlobalKey<NavigatorState>();
  GlobalKey<ScaffoldMessengerState> _messengerKey =
      GlobalKey<ScaffoldMessengerState>();
  (int, String)? _activeSession;
  int? _notificationOwnerId;
  bool _clearTrayOnSignIn = false;
  late final _pushInbox = AirmiusPushInbox(
    services: _services,
    navigate: _navigateAfterFrame,
    showAlert: _showPushAlert,
  );
  late final AirmiusPreferences _preferences =
      widget.preferences ?? AirmiusPreferences();
  final AirmiusDeepLinkInbox _deepLinkInbox = AirmiusDeepLinkInbox();
  final AirmiusExternalAuthLauncher _externalAuthLauncher =
      const AirmiusExternalAuthLauncher();
  Timer? _sessionTimer;
  bool _authRestoreComplete = false;
  bool _preferencesRestoreComplete = false;
  bool _permissionOnboardingComplete = false;
  String? _pendingNativeDeepLink;
  final _socialLogin = AirmiusSocialLogin();
  StreamSubscription<String>? _pushTokenRefreshSubscription;
  late final AirmiusServiceContainer _services =
      widget.services ??
      AirmiusServiceContainer(
        environment: AirmiusAppEnvironment(
          apiBaseUrl: _apiBaseUrl,
          locale: 'de',
        ),
        transport: AirmiusHttpTransport(baseUrl: _apiBaseUrl),
      );

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _services.authState.addListener(_handleSessionChange);
    _startSessionChecks();
    unawaited(_restorePreferences());
    _deepLinkInbox.start(_receiveNativeDeepLink);
    if (widget.pushEvents != null) {
      _pushInbox.listen(widget.pushEvents!);
    } else if (AirmiusPushNotifications.supported) {
      _pushInbox.listen(AirmiusPushEvents.firebase());
      _listenForPushTokenRefresh();
    }
    unawaited(_restoreAuth());
  }

  void _handleSessionChange() {
    final auth = _services.authState;
    final user = auth.user;
    // A profile refresh also passes through loading. Keep the last confirmed
    // owner until the session ends or the next identity has been verified.
    if (auth.isAuthenticated && user != null) {
      if (_clearTrayOnSignIn ||
          (_notificationOwnerId != null && _notificationOwnerId != user.id)) {
        unawaited(AirmiusPushNotifications.clearDelivered());
      }
      _clearTrayOnSignIn = false;
      _notificationOwnerId = user.id;
    }
    final next =
        auth.isAuthenticated &&
            user != null &&
            user.emailVerified &&
            !user.isProfileIncomplete &&
            !user.requiresGuardianConsent
        ? (user.id, auth.session!.token)
        : null;
    if (_activeSession != null && _activeSession != next) {
      // Replacing home alone leaves old routes, dialogs and alerts on top.
      _navigatorKey = GlobalKey<NavigatorState>();
      _messengerKey = GlobalKey<ScaffoldMessengerState>();
      _pushInbox.clear();
    }
    _activeSession = next;
    if (auth.phase == AirmiusAuthPhase.expired ||
        auth.phase == AirmiusAuthPhase.guest) {
      _notificationOwnerId = null;
      // Include delayed deliveries that arrive between sign-out and sign-in.
      _clearTrayOnSignIn = true;
      unawaited(AirmiusPushNotifications.clearDelivered());
      _pendingNativeDeepLink = null;
      _pushInbox.clear();
    }
  }

  void _startSessionChecks() {
    _sessionTimer?.cancel();
    _sessionTimer = Timer.periodic(const Duration(seconds: 30), (_) {
      unawaited(_services.authState.validateSession());
    });
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      final phase = _services.authState.phase;
      if (phase == AirmiusAuthPhase.guest ||
          phase == AirmiusAuthPhase.expired) {
        // A notification already in transit can arrive after sign-out.
        unawaited(AirmiusPushNotifications.clearDelivered());
      }
      unawaited(_services.authState.validateSession());
      _startSessionChecks();
    } else {
      _sessionTimer?.cancel();
    }
  }

  void _listenForPushTokenRefresh() {
    try {
      _pushTokenRefreshSubscription = FirebaseMessaging.instance.onTokenRefresh
          .listen((_) {
            final session = _services.authState.session;
            if (session?.isAuthenticated != true) return;
            unawaited(
              _services.pushDevices.registerIfOptedInWithRetry(
                _services.clientForSession(session),
              ),
            );
          });
    } catch (_) {
      // Firebase setup errors must not prevent the app from opening.
    }
  }

  void _resumePushWhenReady() {
    if (_authRestoreComplete &&
        _preferencesRestoreComplete &&
        !_needsPermissionOnboarding) {
      _pushInbox.resume();
    }
  }

  void _showPushAlert({required bool failed, required VoidCallback action}) {
    final context = _navigatorKey.currentContext;
    final messenger = _messengerKey.currentState;
    if (!mounted || context == null || messenger == null) return;
    final scope = AirmiusScope.of(context);
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          scope.t(failed ? 'notifications.error' : 'notifications.newPush'),
        ),
        action: SnackBarAction(
          label: scope.t(failed ? 'common.retry' : 'settings.open'),
          onPressed: action,
        ),
      ),
    );
  }

  Future<void> _restoreAuth() async {
    await _services.authState.restore();
    if (!mounted) return;
    _authRestoreComplete = true;
    _resumePushWhenReady();

    final pendingLink = _pendingNativeDeepLink;
    _pendingNativeDeepLink = null;
    if (pendingLink != null) {
      _openNativeDeepLink(pendingLink);
    }

    await _deepLinkInbox.restoreInitialLink(_receiveNativeDeepLink);
    await _completeInitialWebSocialLogin();
  }

  void _receiveNativeDeepLink(String link) {
    if (!mounted) return;
    if (!_authRestoreComplete) {
      _pendingNativeDeepLink = link;
      return;
    }

    _openNativeDeepLink(link);
  }

  Future<void> _restorePreferences() async {
    final language = await _preferences.readLanguage();
    final themeMode = await _preferences.readThemeMode();
    final themePalette = await _preferences.readThemePalette();
    final textSize = await _preferences.readTextSize();
    final permissionOnboardingComplete = await _preferences
        .readPermissionOnboardingComplete();
    if (!mounted) return;
    setState(() {
      _preferencesRestoreComplete = true;
      _permissionOnboardingComplete = permissionOnboardingComplete;
      if (language != null) {
        _language = language;
      }
      if (themeMode != null) {
        _themeMode = themeMode;
      }
      if (themePalette != null) {
        _themePalette = themePalette;
      }
      _textSize = textSize;
    });
    _resumePushWhenReady();
  }

  @override
  Widget build(BuildContext context) {
    return AirmiusServicesScope(
      container: _services,
      child: AirmiusScope(
        language: _language,
        setLanguage: (language) {
          setState(() => _language = language);
          unawaited(_preferences.writeLanguage(language));
          _services.authState.updateLocale(language.code.toLowerCase());
        },
        child: AnimatedBuilder(
          animation: _services.authState,
          builder: (context, _) => AirmiusThemeModeScope(
            mode: _themeMode,
            setMode: (mode) {
              setState(() => _themeMode = mode);
              unawaited(_preferences.writeThemeMode(mode));
            },
            palette: _themePalette,
            setPalette: (palette) {
              setState(() => _themePalette = palette);
              unawaited(_preferences.writeThemePalette(palette));
            },
            child: AirmiusAccessibilityScope(
              textSize: _textSize,
              setTextSize: (textSize) {
                setState(() => _textSize = textSize);
                unawaited(_preferences.writeTextSize(textSize));
              },
              child: MaterialApp(
                navigatorKey: _navigatorKey,
                scaffoldMessengerKey: _messengerKey,
                title: 'Airmius',
                debugShowCheckedModeBanner: false,
                theme: AirmiusTheme.light(_themePalette),
                darkTheme: AirmiusTheme.dark(_themePalette),
                themeMode: _themeMode,
                locale: _language.locale,
                supportedLocales: AirmiusLanguage.values
                    .map((language) => language.locale)
                    .toList(),
                localizationsDelegates: const [
                  GlobalMaterialLocalizations.delegate,
                  GlobalCupertinoLocalizations.delegate,
                  GlobalWidgetsLocalizations.delegate,
                ],
                builder: (context, child) {
                  final mediaQuery = MediaQuery.of(context);
                  final systemScale = mediaQuery.textScaler.scale(1);
                  final effectiveScale = (systemScale * _textSize.scale).clamp(
                    0.9,
                    1.6,
                  );
                  return Directionality(
                    textDirection: _language.isRtl
                        ? TextDirection.rtl
                        : TextDirection.ltr,
                    child: MediaQuery(
                      data: mediaQuery.copyWith(
                        textScaler: TextScaler.linear(effectiveScale),
                      ),
                      child: DefaultTextStyle.merge(
                        style: const TextStyle(decoration: TextDecoration.none),
                        child: child ?? const SizedBox.shrink(),
                      ),
                    ),
                  );
                },
                home: _homeForAuthState(),
              ),
            ),
          ),
        ),
      ),
    );
  }

  bool get _needsPermissionOnboarding =>
      AirmiusPushNotifications.supported && !_permissionOnboardingComplete;

  Widget _homeForAuthState() {
    if (!_preferencesRestoreComplete) {
      return const Scaffold(body: Center(child: CircularProgressIndicator()));
    }
    if (_needsPermissionOnboarding) {
      return PermissionOnboardingScreen(
        onComplete: () async {
          await _preferences.writePermissionOnboardingComplete(true);
          try {
            await _services.pushDevices.enableIfPermissionGranted();
            final session = _services.authState.session;
            if (session?.isAuthenticated == true) {
              await _services.pushDevices.registerIfOptedInWithRetry(
                _services.clientForSession(session),
              );
            }
          } catch (_) {
            // Push setup must not block the rest of the app from opening.
          }
          if (!mounted) return;
          setState(() => _permissionOnboardingComplete = true);
          _resumePushWhenReady();
        },
      );
    }
    final authState = _services.authState;
    final user = authState.user;
    if (authState.phase == AirmiusAuthPhase.twoFactorRequired) {
      return TwoFactorChallengeScreen(authState: authState);
    }
    if (authState.phase == AirmiusAuthPhase.authenticated) {
      if (user?.emailVerified == false) {
        return const EmailVerificationScreen();
      }
      if (user?.isProfileIncomplete == true) {
        return ProfileCompletionGateScreen(authState: authState);
      }
      if (user?.requiresGuardianConsent == true) {
        return GuardianConsentPendingScreen(authState: authState);
      }
      return ShellScreen(preferences: _preferences);
    }

    return LoginScreen(
      authState: _services.authState,
      onLogin: (email, password) => _services.authState.signIn(
        email: email,
        password: password,
        locale: _language.code.toLowerCase(),
      ),
      onSocialLogin: _openSocialLogin,
      onSocialRegister: (provider, accountType) =>
          _openSocialLogin(provider, accountType: accountType),
    );
  }

  @override
  void dispose() {
    _sessionTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    _services.authState.removeListener(_handleSessionChange);
    _pushTokenRefreshSubscription?.cancel();
    _pushInbox.dispose();
    _deepLinkInbox.stop();
    super.dispose();
  }

  void _openNativeDeepLink(String link) {
    if (_completeSocialLogin(link)) {
      return;
    }
    _navigateAfterFrame(link);
  }

  void _navigateAfterFrame(String link) {
    final navigator = _navigatorKey;
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted || navigator != _navigatorKey) return;
      final context = navigator.currentContext;
      if (context == null) {
        return;
      }
      AirmiusDeepLinkNavigator.open(context, link);
    });
    WidgetsBinding.instance.ensureVisualUpdate();
  }

  Future<void> _openSocialLogin(String provider, {String? accountType}) async {
    try {
      final challenge = await _socialLogin.begin(provider);
      if (!mounted) return;
      final base = Uri.parse(_apiBaseUrl);
      final path = '/auth/$provider/redirect';
      final url = base.replace(
        path:
            '${base.path.endsWith('/') ? base.path.substring(0, base.path.length - 1) : base.path}$path',
        queryParameters: {
          'mobile': '1',
          'code_challenge': challenge,
          'locale': _language.code.toLowerCase(),
          'return_url': kIsWeb ? _webReturnUrl() : 'airmius://auth/callback',
          'account_type': ?accountType,
        },
      );

      await _externalAuthLauncher.open(url.toString());
    } catch (_) {
      if (mounted) _services.authState.socialLoginError(null, _language.code);
    }
  }

  bool _completeSocialLogin(String link) {
    final uri = Uri.tryParse(link);
    if (uri == null || !isAirmiusSocialLoginCallback(uri)) return false;
    unawaited(_socialLogin.complete(uri, _services.authState, _language.code));
    return true;
  }

  Future<void> _completeInitialWebSocialLogin() async {
    if (!kIsWeb) {
      return;
    }

    await Future<void>.delayed(Duration.zero);
    if (_completeSocialLogin(Uri.base.toString())) {
      _clearWebAuthQuery();
    }
  }

  String _webReturnUrl() {
    final base = Uri.base;
    return base.resolve('/').toString();
  }

  void _clearWebAuthQuery() {
    if (!kIsWeb) return;

    replaceBrowserUrl(_webReturnUrl());
  }
}
