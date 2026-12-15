import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences.dart';
import 'package:airmius/core/airmius_preferences_store_base.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_cockpit_screen.dart';
import 'package:airmius/screens/feed_center_screen.dart';
import 'package:airmius/screens/nutrition_center_screen.dart';
import 'package:airmius/screens/footer_navigation_settings_screen.dart';
import 'package:airmius/screens/notification_preferences_screen.dart';
import 'package:airmius/screens/privacy_consent_center_screen.dart';
import 'package:airmius/screens/shell_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _Store implements AirmiusPreferencesStore {
  final values = <String, String>{};
  @override
  Future<String?> readString(String key) async => values[key];
  @override
  Future<void> writeString(String key, String value) async {
    values[key] = value;
  }
}

class _Transport extends AirmiusApiTransport {
  bool failNext = false;
  final patches = <AirmiusApiRequest>[];
  final user = <String, dynamic>{
    'id': 42,
    'name': 'QA Athlete',
    'email': 'tester@example.test',
    'roles': ['player'],
    'app_footer_navigation': ['events', 'profile', 'feed'],
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'PATCH') {
      patches.add(request);
      if (failNext) {
        failNext = false;
        return const AirmiusApiResponse(
          statusCode: 422,
          body: '{"message":"Please retry."}',
        );
      }
    }
    final data = request.path == '/api/v1/settings' && request.method == 'GET'
        ? {
            'user': user,
            'profile_address': {'country': 'FR'},
            'privacy_settings': {
              'ads_personalization_consent': true,
              'ads_measurement_consent': false,
              'product_analytics_consent': true,
            },
            'notification_preferences': {
              'channels': {'chat': true, 'marketing': false},
              'quiet_time': 'weekend',
            },
          }
        : user;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

Future<void> _open(
  WidgetTester tester,
  _Transport transport,
  _Store store,
  Widget screen, {
  AirmiusLanguage language = AirmiusLanguage.en,
  double scale = 1,
}) async {
  tester.view.physicalSize = const Size(360, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetDevicePixelRatio);
  addTearDown(tester.view.resetPhysicalSize);
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(
    AirmiusSession(
      token: 'local',
      locale: 'en',
      user: AirmiusUser.fromJson(transport.user),
    ),
  );
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: tokens,
    pushDeviceStore: store,
  );
  addTearDown(services.authState.dispose);
  await services.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          locale: language.locale,
          supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: TextScaler.linear(scale)),
            child: child!,
          ),
          home: Builder(
            builder: (context) => Scaffold(
              body: TextButton(
                onPressed: () => Navigator.of(
                  context,
                ).push(MaterialPageRoute(builder: (_) => screen)),
                child: const Text('Open'),
              ),
            ),
          ),
        ),
      ),
    ),
  );
  await tester.tap(find.text('Open'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('losing a club role removes cockpit history on refresh', (
    tester,
  ) async {
    final api = _Transport();
    api.user['roles'] = ['club_owner'];
    api.user['app_footer_navigation'] = ['drink', 'marketplace', 'profile'];
    final store = _Store();
    await _open(
      tester,
      api,
      store,
      ShellScreen(preferences: AirmiusPreferences(store: store)),
      language: AirmiusLanguage.de,
    );
    final services = tester
        .widget<AirmiusServicesScope>(find.byType(AirmiusServicesScope))
        .container;
    expect(find.byType(ClubCockpitScreen), findsOneWidget);
    await tester.tap(find.text('Trinken').last);
    await tester.pumpAndSettle();
    expect(find.byType(NutritionCenterScreen), findsOneWidget);

    api.user['roles'] = ['player'];
    await services.authState.refreshUser(inBackground: true);
    await tester.pumpAndSettle();
    expect(find.byType(FeedCenterScreen), findsOneWidget);
    expect(find.byType(ClubCockpitScreen), findsNothing);

    await tester.tap(find.text('Trinken').last);
    await tester.pumpAndSettle();
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.byType(FeedCenterScreen), findsOneWidget);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('Open'), findsOneWidget);
    expect(find.byType(ClubCockpitScreen), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'a refreshed account updates an open app menu without a restart',
    (tester) async {
      final api = _Transport();
      final store = _Store();
      await _open(
        tester,
        api,
        store,
        ShellScreen(preferences: AirmiusPreferences(store: store)),
        language: AirmiusLanguage.de,
      );
      final services = tester
          .widget<AirmiusServicesScope>(find.byType(AirmiusServicesScope))
          .container;
      final bottomBar = tester
          .widgetList<Scaffold>(find.byType(Scaffold))
          .firstWhere((s) => s.bottomNavigationBar != null)
          .bottomNavigationBar!;
      expect(
        find.descendant(
          of: find.byWidget(bottomBar),
          matching: find.text('Trinken'),
        ),
        findsNothing,
      );
      api.user['app_footer_navigation'] = [
        'drink',
        'messages',
        'profile',
        'club_cockpit',
      ];
      await services.authState.refreshUser(inBackground: true);
      await tester.pumpAndSettle();
      final updated = tester
          .widgetList<Scaffold>(find.byType(Scaffold))
          .firstWhere((s) => s.bottomNavigationBar != null)
          .bottomNavigationBar!;
      expect(
        find.descendant(
          of: find.byWidget(updated),
          matching: find.text('Trinken'),
        ),
        findsOneWidget,
      );
      expect(
        find.descendant(
          of: find.byWidget(updated),
          matching: find.text('Nachrichten'),
        ),
        findsOneWidget,
      );
      expect(
        find.descendant(
          of: find.byWidget(updated),
          matching: find.text('Vereins-Cockpit'),
        ),
        findsNothing,
      );
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('a privacy edit never resends other consents or country', (
    tester,
  ) async {
    final api = _Transport();
    await _open(tester, api, _Store(), const PrivacyConsentCenterScreen());
    final toggle = find.byType(SwitchListTile).at(1);
    await tester.ensureVisible(toggle);
    await tester.pumpAndSettle();
    await tester.tap(toggle);
    await tester.pumpAndSettle();
    final save = find.text('Save privacy settings');
    await tester.ensureVisible(save);
    await tester.pumpAndSettle();
    await tester.tap(save);
    await tester.pumpAndSettle();
    expect(api.patches.single.body, {'ads_measurement_consent': true});
    expect(tester.takeException(), isNull);
  });
  testWidgets(
    'notification changes persist only after save and stay scoped to the account',
    (tester) async {
      final api = _Transport()..failNext = true;
      final store = _Store();
      await _open(tester, api, store, const NotificationPreferencesScreen());
      final toggle = find.byType(SwitchListTile).at(2);
      await tester.ensureVisible(toggle);
      await tester.pumpAndSettle();
      await tester.tap(toggle);
      await tester.pumpAndSettle();
      await tester.tap(find.byTooltip('Save preferences'));
      await tester.pumpAndSettle();
      expect(
        store.values.keys.where((k) => k.contains('notifications.channels')),
        isEmpty,
      );
      await tester.tap(find.byTooltip('Save preferences'));
      await tester.pumpAndSettle();
      expect(api.patches, hasLength(2));
      expect(api.patches.last.body, {
        'notification_channels': {'chat': false},
      });
      expect(
        store.values['airmius.notifications.channels.v1.42'],
        contains('"chat":false'),
      );
      expect(
        store.values.containsKey('airmius.notifications.channels.v1'),
        isFalse,
      );
      expect(tester.takeException(), isNull);
    },
  );
  for (final language in [AirmiusLanguage.en, AirmiusLanguage.ar]) {
    testWidgets(
      'a failed footer save stays editable and retries in $language',
      (tester) async {
        final api = _Transport()..failNext = true;
        final store = _Store();
        await _open(
          tester,
          api,
          store,
          FooterNavigationSettingsScreen(
            preferences: AirmiusPreferences(store: store),
          ),
          language: language,
          scale: 1.35,
        );
        final save = find.byIcon(Icons.save_outlined);
        await tester.tap(save);
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull);
        expect(save, findsOneWidget);
        expect(
          store.values.keys.where((k) => k.contains('footerNavigation')),
          isEmpty,
        );
        await tester.tap(save);
        await tester.pumpAndSettle();
        expect(api.patches, hasLength(2));
        expect(api.patches.first.body, api.patches.last.body);
        expect(find.text('Open'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
