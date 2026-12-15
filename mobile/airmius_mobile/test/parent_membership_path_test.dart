import 'dart:convert';
import 'dart:io';

import 'package:airmius/airmius_app.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_preferences.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/navigation/airmius_deep_link_navigator.dart';
import 'package:airmius/screens/member_card_screen.dart';
import 'package:airmius/screens/profile_completion_gate_screen.dart';
import 'package:airmius/screens/shell_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Preferences implements AirmiusPreferencesStore {
  @override
  Future<String?> readString(String key) async => null;

  @override
  Future<void> writeString(String key, String value) async {}
}

class _ParentPath implements AirmiusApiTransport {
  _ParentPath() {
    final path = Platform.environment['QA_PARENT_PATH'];
    if (path != null) {
      samples = jsonDecode(File(path).readAsStringSync()) as AirmiusJson;
    }
  }

  AirmiusJson? samples;
  String state = 'pending';
  int cardReads = 0;

  AirmiusJson get user {
    final role = state == 'approved' ? 'minor_player' : 'minor_pending_consent';
    return samples?[state]['user'] as AirmiusJson? ??
        {
          'id': 42,
          'role': role,
          'roles': [role],
          'first_name': 'Jona',
          'last_name': 'Reise',
          'name': 'Jona Reise',
          'email': 'child@example.test',
          'email_verified': true,
          'guardian_email': 'parent@example.test',
          'country': 'DE',
          'birth_date': '2013-05-10',
          'gender': 'not_specified',
        };
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    Object data = const [];
    if (request.path == '/api/v1/me') {
      data = user;
    } else if (request.path == '/api/v1/guardian/consent') {
      data =
          samples?[state]['consent'] ??
          {
            'required': true,
            'status': state,
            'guardian_email': user['guardian_email'],
          };
    } else if (request.path == '/api/v1/clubs') {
      data = [
        {'id': 7, 'name': 'Laufgruppe', 'is_member': true},
      ];
    } else if (request.path.endsWith('/7/member-card')) {
      cardReads++;
      data = {
        'club': {'id': 7, 'name': 'Laufgruppe'},
        'member': {'name': 'Jona Reise', 'membership_status': 'active'},
        'token': {
          'value': 'synthetic-card',
          'expires_at': DateTime.now()
              .toUtc()
              .add(const Duration(minutes: 5))
              .toIso8601String(),
        },
      };
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

Future<void> _openCard(WidgetTester tester, Finder current) async {
  AirmiusDeepLinkNavigator.open(
    tester.element(current),
    'airmius://member-card?club_id=7',
  );
  await tester.pump();
  await tester.pumpAndSettle();
}

void main() {
  test('T37-12 pending consent still gates a mixed role account', () {
    final blocked = AirmiusUser.fromJson({
      'role': 'player',
      'roles': ['player', 'minor_pending_consent'],
    });
    expect(blocked.requiresGuardianConsent, isTrue);
  });

  testWidgets('T37-12 parent withdrawal closes the card and blocks reopening', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final transport = _ParentPath();
    final prefs = _Preferences();
    final store = AirmiusMemoryTokenStore();
    await store.write(const AirmiusSession(token: 'local-child', locale: 'de'));
    final services = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
      tokenStore: store,
      pushDeviceStore: prefs,
    );
    await tester.pumpWidget(
      AirmiusApp(
        services: services,
        preferences: AirmiusPreferences(store: prefs),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.byType(GuardianConsentPendingScreen), findsOneWidget);
    transport.state = 'approved';
    await services.authState.validateSession();
    await tester.pumpAndSettle();
    expect(find.byType(ShellScreen), findsOneWidget);
    await _openCard(tester, find.byType(ShellScreen));
    expect(find.byType(MemberCardScreen), findsOneWidget);
    expect(transport.cardReads, 1);

    transport.state = 'revoked';
    await tester.pump(const Duration(seconds: 31));
    await tester.pumpAndSettle();
    expect(find.byType(MemberCardScreen, skipOffstage: false), findsNothing);
    expect(find.byType(GuardianConsentPendingScreen), findsOneWidget);
    expect(find.byIcon(Icons.gpp_bad_outlined), findsOneWidget);
    await _openCard(tester, find.byType(GuardianConsentPendingScreen));
    expect(find.byType(GuardianConsentPendingScreen), findsOneWidget);
    expect(transport.cardReads, 1);
    transport.state = 'approved';
    await services.authState.validateSession();
    await tester.pumpAndSettle();
    expect(find.byType(ShellScreen), findsOneWidget);
    await _openCard(tester, find.byType(ShellScreen));
    expect(find.byType(MemberCardScreen), findsOneWidget);
    expect(transport.cardReads, 2);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
    services.authState.dispose();
  }, variant: TargetPlatformVariant.only(TargetPlatform.linux));
}
