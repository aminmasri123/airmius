import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/screens/notifications_center_screen.dart';
import 'package:airmius/screens/sponsor_cockpit_screen.dart';
import 'package:airmius/screens/sponsor_management_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();

  testWidgets('Club decision and sponsor reply open from the notification', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final suffix = session.key.substring(0, 10);
    final approve = session.phase == 'start';
    final sponsor = Platform.environment['QA_BRIDGE_SPONSOR']!;
    final checkReply = sponsor == 'check-reply';
    final decision = approve ? 'Annehmen' : 'Ablehnen';
    final note = 'Mobil ${approve ? 'Angenommen' : 'Abgelehnt'} $suffix';
    var api = session.api;
    try {
      if (checkReply) {
        // Reuse only the verified local transport and the corresponding synthetic brand.
        api = (await tester.runAsync(() async {
          final state = Platform.environment['QA_BRIDGE_DIR']!;
          final credentials = jsonDecode(
            await File('$state/credentials.json').readAsString(),
          );
          final client = AirmiusApiClient(
            transport: api.transport,
            baseUrl: api.baseUrl,
          );
          final signed = await client.login(
            email: 'qa-brand-$suffix@airmius.test',
            password: credentials['password'],
          );
          final token = signed['data']?['token'] as String;
          return AirmiusApiClient(
            transport: api.transport,
            baseUrl: api.baseUrl,
            token: token,
          );
        }))!;
      }
      final ui = await pumpLocalScreen(
        tester,
        api,
        const NotificationsCenterScreen(),
      );
      Future<void> tap(Finder found) async {
        await tester.ensureVisible(found);
        await tester.pumpAndSettle();
        await tester.tap(found);
        await ui.settle(tester);
      }

      if (checkReply) {
        await tap(find.text('Partnerschaftsanfrage abgelehnt').last);
        expect(find.byType(SponsorCockpitScreen), findsOneWidget);
        expect(
          tester
              .widget<SponsorCockpitScreen>(find.byType(SponsorCockpitScreen))
              .initialPartnershipId,
          session.id,
        );
        final response = find.textContaining(
          RegExp('Antwort|Rückmeldung'),
          findRichText: true,
        );
        expect(response, findsWidgets);
        expect(
          find.textContaining('Web Abgelehnt $suffix', findRichText: true),
          findsWidgets,
        );
      } else {
        await tap(find.text('Neue Partnerschaftsanfrage').first);
        expect(find.byType(SponsorManagementScreen), findsOneWidget);
        expect(
          tester
              .widget<SponsorManagementScreen>(
                find.byType(SponsorManagementScreen),
              )
              .initialPartnershipId,
          session.id,
        );
        final dialog = find.byType(AlertDialog).last;
        final action = find.descendant(
          of: dialog,
          matching: find.text(decision),
        );
        expect(find.textContaining(sponsor), findsWidgets);
        expect(find.text('Trainingswoche $note'), findsOneWidget);
        await tap(action);
        final field = find.descendant(
          of: dialog,
          matching: find.byType(TextField),
        );
        expect(tester.widget<TextField>(field).maxLength, 2000);
        await tester.enterText(field, note);
        await tester.pump();
        await tap(action);
        expect(find.text('Partnerschaftsanfrage bearbeitet.'), findsOneWidget);
        expect(find.byType(AlertDialog), findsNothing);
      }
      expect(tester.takeException(), isNull);
    } finally {
      await tester.pumpWidget(const SizedBox.shrink());
      await tester.runAsync(api.logout);
      if (checkReply) await tester.runAsync(session.api.logout);
    }
  });
}
