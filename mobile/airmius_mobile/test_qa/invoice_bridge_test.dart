import 'dart:async';
import 'dart:io';
import 'dart:typed_data';

import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_push_notifications.dart';
import 'package:airmius/navigation/airmius_deep_link_navigator.dart';
import 'package:airmius/screens/billing_detail_screen.dart';
import 'package:airmius/screens/club_membership_management_screen.dart';
import 'package:file_picker/file_picker.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

class _LocalSave extends FilePicker {
  final saved = Completer<Uint8List>();

  @override
  Future<String?> saveFile({
    String? dialogTitle,
    String? fileName,
    String? initialDirectory,
    FileType type = FileType.any,
    List<String>? allowedExtensions,
    Uint8List? bytes,
    bool lockParentWindow = false,
  }) async {
    saved.complete(bytes!);
    return '/local-qa/$fileName';
  }
}

void main() {
  LocalWidgetBinding();
  testWidgets('T37 invoice through a real local Web and Flutter session', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final session = (await tester.runAsync(openTestAthlete))!;
    final api = session.api;
    final id = session.id!;
    final title = 'Winterlauf ${session.key.substring(0, 8)}';
    final verify = session.phase == 'verify';
    late QaUiTransport transport;
    Future<void> tap(Finder what) async {
      expect(what, findsOneWidget);
      await tester.ensureVisible(what);
      await transport.settle(tester);
      await tester.tap(what);
      await transport.settle(tester);
      expect(tester.takeException(), isNull);
    }

    try {
      if (Platform.environment['QA_BRIDGE_ACCOUNT']!.startsWith(
        'qa-workspace-',
      )) {
        transport = await pumpLocalScreen(
          tester,
          api,
          ClubMembershipManagementScreen(
            initialClubId: id,
            initialSection: 'payments',
          ),
        );
        await tap(find.byKey(const ValueKey('finance-view-invoices')));
        if (!verify) {
          await tap(find.text('Rechnung erstellen').last);
          final sheet = find.byType(BottomSheet);
          await tap(
            find
                .descendant(of: sheet, matching: find.byIcon(Icons.expand_more))
                .first,
          );
          await tap(
            find
                .descendant(
                  of: find.byType(ListTile),
                  matching: find.textContaining('Mitglied A '),
                )
                .last,
          );
          final fields = find.descendant(
            of: sheet,
            matching: find.byType(TextField),
          );
          await tester.enterText(fields.at(0), title);
          await tester.enterText(fields.at(1), '80,35');
          await tap(find.widgetWithText(FilledButton, 'Erstellen'));
          expect(sheet, findsNothing);
        } else {
          expect(find.textContaining(title), findsWidgets);
          await tap(find.byTooltip('Rechnung verwalten'));
          await tap(find.text('Zahlung erfassen').last);
          await tap(find.widgetWithText(FilledButton, 'Speichern'));
        }
        expect(find.textContaining(title), findsWidgets);
        return;
      }

      final response = (await tester.runAsync(() => api.notifications()))!;
      final notification = (response['data'] as List)
          .map((item) => AirmiusNotification.fromJson(item as JsonMap))
          .singleWhere(
            (item) =>
                item.type ==
                    (verify ? 'invoice.payment_received' : 'invoice.created') &&
                item.data['invoice_id'] == id,
          );
      expect(
        notification.actionUrl,
        'airmius://billing/invoices/$id?kind=club_invoice',
      );
      final link = AirmiusPushNotifications.deepLinkFor(
        RemoteMessage(data: {'deep_link': notification.actionUrl}),
      );
      transport = await pumpLocalScreen(
        tester,
        api,
        Scaffold(
          body: Builder(
            builder: (context) => TextButton(
              onPressed: () => AirmiusDeepLinkNavigator.open(context, link!),
              child: Text(notification.title),
            ),
          ),
        ),
      );
      await tap(find.byType(TextButton));
      final detail = tester.widget<BillingDetailScreen>(
        find.byType(BillingDetailScreen),
      );
      expect(detail.invoice!.id, id);
      expect(detail.invoice!.kind, 'club_invoice');
      expect(find.text(title), findsOneWidget);
      expect(
        detail.invoice!.details['outstanding_amount'],
        verify ? '68.20' : '80.35',
      );
      expect(
        detail.invoice!.details['received_amount'],
        verify ? '12.15' : '0.00',
      );
      await tap(find.byTooltip('Rechnung aktualisieren'));
      expect(find.textContaining(verify ? '68,20' : '80,35'), findsWidgets);
      final save = _LocalSave();
      FilePicker.platform = save;
      final download = find.text('Rechnung herunterladen');
      await tester.ensureVisible(download);
      await transport.settle(tester);
      await tester.tap(download);
      // The HTTP client runs on the real event loop outside the widget clock.
      for (var i = 0; i < 200 && !save.saved.isCompleted; i++) {
        await tester.runAsync(
          () => Future<void>.delayed(const Duration(milliseconds: 50)),
        );
        await tester.pump(const Duration(milliseconds: 50));
        if (find.textContaining('nicht geladen').evaluate().isNotEmpty) {
          fail('The PDF could not be downloaded');
        }
      }
      expect(save.saved.isCompleted, isTrue);
      final pdf = await save.saved.future;
      expect(String.fromCharCodes(pdf.take(5)), '%PDF-');
      await transport.settle(tester);
      expect(find.text('Rechnung gespeichert.'), findsOneWidget);
      expect(tester.takeException(), isNull);
    } finally {
      await tester.runAsync(api.logout);
    }
  });
}
