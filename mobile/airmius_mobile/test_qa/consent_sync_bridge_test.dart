import 'dart:io';

import 'package:airmius/screens/privacy_consent_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

void main() {
  LocalWidgetBinding();

  testWidgets('T02-06 consent sync between two open clients', (tester) async {
    final env = Platform.environment;
    expect(env['QA_BRIDGE_URL'], 'http://127.0.0.1:44916');
    expect(env['QA_BRIDGE_ACCOUNT'], 'sportler@airmius.test');
    expect(env['QA_BRIDGE_ID'], matches(r'^[a-f0-9]{32}$'));
    final dir = "${env['QA_BRIDGE_DIR']}/consent-${env['QA_BRIDGE_ID']}";
    var step = 0;
    // Only checkpoint numbers cross this boundary. All data travels over Laravel.
    Future<void> sync(Future<void> Function() act) async {
      await tester.runAsync(() async {
        final ready = File('$dir/web-$step');
        final clock = Stopwatch()..start();
        while (!await ready.exists()) {
          if (await File('$dir/done').exists() ||
              clock.elapsed.inSeconds >= 25) {
            fail('Missing Web checkpoint $step');
          }
          await Future<void>.delayed(const Duration(milliseconds: 100));
        }
      });
      await act();
      await tester.runAsync(() => File('$dir/app-$step').create());
      step++;
    }

    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    final user = (await tester.runAsync(openTestAthlete))!;
    try {
      final ui = await pumpLocalScreen(
        tester,
        user.api,
        const PrivacyConsentCenterScreen(),
      );
      final writes = <Object?>[];
      ui.dropReply = (request, response) {
        if (request.method != 'GET') {
          writes.add([request.method, request.path, request.body]);
        }
        return false;
      };
      final labels = [
        'Personalisierte Empfehlungen',
        'Anonyme Erfolgsmessung',
        'Anonyme Produktverbesserung',
      ];
      final fields = [
        'ads_personalization_consent',
        'ads_measurement_consent',
        'product_analytics_consent',
      ];
      final tiles = labels
          .map((label) => find.widgetWithText(SwitchListTile, label))
          .toList();
      Future<void> tap(Finder target) async {
        await tester.ensureVisible(target);
        await tester.pumpAndSettle();
        await tester.tap(target);
        await ui.settle(tester);
      }

      Future<void> reload(String expected) async {
        await tap(find.byTooltip('Datenschutz neu laden'));
        for (var i = 0; i < tiles.length; i++) {
          expect(
            tester.widget<SwitchListTile>(tiles[i]).value,
            expected[i] == '1',
            reason: 'step $step, ${fields[i]}',
          );
        }
        expect(
          find.text('${'1'.allMatches(expected).length}/3'),
          findsOneWidget,
        );
        expect(tester.takeException(), isNull);
      }

      for (final mask in [
        '000',
        '100',
        '110',
        '111',
        '011',
        '001',
        '000',
        '111',
      ]) {
        await sync(() => reload(mask));
      }
      await sync(() async {
        await tap(find.text('Alle widerrufen'));
        await tap(find.text('Jetzt widerrufen'));
        expect(writes.single, [
          'POST',
          '/api/v1/privacy/withdraw-consents',
          {
            'consents': ['all'],
          },
        ]);
        await reload('000');
      });
      var previous = '000';
      for (final mask in ['001', '101', '111', '110', '010', '000', '111']) {
        await sync(() async {
          final changes = <String, bool>{};
          for (var i = 0; i < tiles.length; i++) {
            if (mask[i] == previous[i]) continue;
            await tap(tiles[i]);
            changes[fields[i]] = mask[i] == '1';
          }
          writes.clear();
          await tap(find.text('Datenschutz speichern'));
          expect(writes.single, ['PATCH', '/api/v1/settings', changes]);
          await reload(mask);
          previous = mask;
        });
      }
      await sync(() => reload('000'));
    } finally {
      await tester.runAsync(user.api.logout);
    }
  }, timeout: const Timeout(Duration(minutes: 2)));
}
