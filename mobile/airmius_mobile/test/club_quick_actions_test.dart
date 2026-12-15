import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences.dart';
import 'package:airmius/core/airmius_preferences_store_stub.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_cockpit_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Clubs implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    const club = {
      'id': 42,
      'name': 'Nord',
      'owner_id': 9,
      'members_count': 3,
      'teams_count': 1,
      'can_manage': true,
      'can_view_cockpit': true,
      'can_manage_members': true,
      'can_edit_teams': true,
      'can_view_finance': true,
      'management': {
        'can_manage': true,
        'summary': {'pending_membership_requests_count': 2},
      },
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': switch (request.path) {
          '/api/v1/clubs' => [club],
          '/api/v1/clubs/42' => club,
          _ => [],
        },
      }),
    );
  }
}

void main() {
  test(
    'all five actions persist only for the selected user and club',
    () async {
      final store = AirmiusMemoryPreferencesStore();
      final prefs = AirmiusPreferences(store: store);
      const selection = [
        'inventory',
        'procurement',
        'recruiting',
        'calendar',
        'todos',
      ];
      await prefs.writeClubQuickActions(8, 41, selection);
      final reopened = AirmiusPreferences(store: store);
      expect(await reopened.readClubQuickActions(8, 41), selection);
      expect(await reopened.readClubQuickActions(8, 42), isNull);
      expect(await reopened.readClubQuickActions(9, 41), isNull);
      expect(
        () => reopened.writeClubQuickActions(8, 41, [...selection, 'teams']),
        throwsArgumentError,
      );
      await reopened.writeClubQuickActions(8, 41, [
        'todos',
        'calendar',
        'addMember',
      ]);
      expect(await prefs.readClubQuickActions(8, 41), [
        'todos',
        'calendar',
        'addMember',
      ]);
    },
  );

  testWidgets(
    'pending requests do not reinsert a removed shortcut or displace the fifth selection',
    (tester) async {
      tester.view.physicalSize = const Size(390, 1050);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: _Clubs(),
      );
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: const MaterialApp(
              home: ClubCockpitScreen(initialClubId: 42),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder target) async {
        await tester.ensureVisible(target);
        await tester.pumpAndSettle();
        await tester.tap(target);
        await tester.pumpAndSettle();
      }

      Finder item(String title) => find.widgetWithText(CheckboxListTile, title);
      await tap(find.text('Anpassen'));
      await tap(item('Vereinskalender öffnen'));
      await tap(item('To-dos'));
      await tap(item('Mitglied hinzufügen'));
      await tap(item('Beschaffung'));
      expect(
        tester.widget<CheckboxListTile>(item('Mitglied hinzufügen')).onChanged,
        isNull,
      );
      await tap(find.text('Speichern'));
      expect(find.text('Vereinskalender öffnen'), findsOneWidget);
      expect(
        find.ancestor(
          of: find.text('To-dos'),
          matching: find.byWidgetPredicate((w) => w is OutlinedButton),
        ),
        findsOneWidget,
      );
      expect(
        find.ancestor(
          of: find.text('Mitglied hinzufügen'),
          matching: find.byWidgetPredicate((w) => w is FilledButton),
        ),
        findsNothing,
      );
      await tap(find.text('Anpassen'));
      expect(
        tester.widget<CheckboxListTile>(item('Mitglied hinzufügen')).value,
        isFalse,
      );
      expect(
        tester.widget<CheckboxListTile>(item('Beschaffung')).value,
        isTrue,
      );
      expect(tester.takeException(), isNull);
    },
  );
}
