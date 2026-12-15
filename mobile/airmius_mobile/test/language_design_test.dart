import 'dart:convert';
import 'dart:math';

import 'package:airmius/airmius_app.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences.dart';
import 'package:airmius/core/airmius_preferences_store_stub.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/core/airmius_theme_mode_scope.dart';
import 'package:airmius/screens/billing_detail_screen.dart';
import 'package:airmius/screens/member_invoices_screen.dart';
import 'package:airmius/screens/settings_preference_screens.dart';
import 'package:airmius/widgets/airmius_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    Object data = const [];
    if (request.path == '/api/v1/me') {
      data = {
        'id': 42,
        'role': 'player',
        'roles': ['player'],
        'first_name': 'Maya',
        'last_name': 'Test',
        'email': 'maya@example.test',
        'email_verified': true,
        'country': 'DE',
        'birth_date': '1990-04-04',
        'gender': 'not_specified',
      };
    } else if (request.path == '/api/v1/billing/invoices') {
      data = [
        {
          'id': 7,
          'number': 'QA-123',
          'kind': 'club_invoice',
          'title': 'QA',
          'status': 'open',
          'status_label': 'Offen',
          'currency': 'EUR',
          'amount_cents': 123456,
        },
      ];
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

Future<void> _launch(
  WidgetTester tester,
  AirmiusMemoryPreferencesStore store,
) async {
  final tokens = AirmiusMemoryTokenStore();
  final prefs = AirmiusPreferences(store: store);
  await prefs.writePermissionOnboardingComplete(true);
  await tokens.write(const AirmiusSession(token: 'local', locale: 'de'));
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: _Transport(),
    tokenStore: tokens,
    pushDeviceStore: store,
  );
  await tester.pumpWidget(AirmiusApp(services: services, preferences: prefs));
  await tester.pumpAndSettle();
}

Future<void> _open(WidgetTester tester, Widget screen) async {
  final nav = tester.state<NavigatorState>(find.byType(Navigator).first);
  nav.push(MaterialPageRoute<void>(builder: (_) => screen));
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T02-04 language, palette and automatic brightness survive rebuilding the app',
    (tester) async {
      tester.view.physicalSize = const Size(360, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final dispatcher = tester.binding.platformDispatcher;
      dispatcher.platformBrightnessTestValue = Brightness.light;
      addTearDown(dispatcher.clearPlatformBrightnessTestValue);
      final store = AirmiusMemoryPreferencesStore();
      await _launch(tester, store);
      await _open(tester, const SettingsLanguageScreen());
      await _tap(tester, find.widgetWithText(ListTile, 'English'));
      await _open(tester, const SettingsAppearanceScreen());
      BuildContext chooser() =>
          tester.element(find.byType(AirmiusThemeChooser));
      Future<void> choose(String label) =>
          _tap(tester, find.widgetWithText(ChoiceChip, label));
      expect(AirmiusScope.of(chooser()).language, AirmiusLanguage.en);
      await choose('Light');
      dispatcher.platformBrightnessTestValue = Brightness.dark;
      await tester.pumpAndSettle();
      expect(Theme.of(chooser()).brightness, Brightness.light);
      await choose('Dark');
      dispatcher.platformBrightnessTestValue = Brightness.light;
      await tester.pumpAndSettle();
      expect(Theme.of(chooser()).brightness, Brightness.dark);
      await choose('System');
      expect(Theme.of(chooser()).brightness, Brightness.light);
      await choose('High contrast');
      dispatcher.platformBrightnessTestValue = Brightness.dark;
      await tester.pumpAndSettle();
      expect(Theme.of(chooser()).brightness, Brightness.dark);
      await tester.pumpWidget(const SizedBox.shrink());
      await _launch(tester, store);
      await _open(tester, const SettingsAppearanceScreen());
      expect(AirmiusScope.of(chooser()).language, AirmiusLanguage.en);
      expect(AirmiusThemeModeScope.of(chooser()).mode, ThemeMode.system);
      expect(
        AirmiusThemeModeScope.of(chooser()).palette,
        AirmiusThemePalette.contrast,
      );
      expect(Theme.of(chooser()).brightness, Brightness.dark);
      dispatcher.platformBrightnessTestValue = Brightness.light;
      await tester.pumpAndSettle();
      expect(Theme.of(chooser()).brightness, Brightness.light);
    },
  );

  testWidgets(
    'T02-04 mode and palette labels stay readable for every light and dark palette',
    (tester) async {
      await _launch(tester, AirmiusMemoryPreferencesStore());
      await _open(
        tester,
        const Scaffold(
          body: SingleChildScrollView(
            child: Column(children: [AirmiusThemeChooser(), LanguageChooser()]),
          ),
        ),
      );
      final chooser = find.byType(AirmiusThemeChooser);
      var minimum = double.infinity;
      for (final mode in [ThemeMode.light, ThemeMode.dark]) {
        AirmiusThemeModeScope.of(tester.element(chooser)).setMode(mode);
        await tester.pumpAndSettle();
        for (final palette in AirmiusThemePalette.values) {
          AirmiusThemeModeScope.of(tester.element(chooser)).setPalette(palette);
          await tester.pumpAndSettle();
          final surface = mode == ThemeMode.dark
              ? palette.darkSurface
              : palette.lightSurface;
          final chips = tester.widgetList<ChoiceChip>(find.byType(ChoiceChip));
          expect(chips.where((chip) => chip.selected), hasLength(4));
          for (final chip in chips) {
            final text = chip.labelStyle!.color!;
            final background = Color.alphaBlend(
              (chip.selected ? chip.selectedColor : chip.backgroundColor)!,
              surface,
            );
            final fg = text.computeLuminance();
            final bg = background.computeLuminance();
            final ratio = (max(fg, bg) + 0.05) / (min(fg, bg) + 0.05);
            minimum = min(minimum, ratio);
            expect(
              ratio,
              greaterThanOrEqualTo(4.5),
              reason: '$mode, $palette, ${(chip.label as Text).data}',
            );
          }
        }
      }
      debugPrint('Minimum chip contrast: ${minimum.toStringAsFixed(2)}');
    },
  );

  testWidgets(
    'T02-04 member invoice amount follows language in list and detail',
    (tester) async {
      await _launch(tester, AirmiusMemoryPreferencesStore());
      for (final (label, amount, open, partial) in [
        ('English', '1,234.56 EUR', 'Open', 'Partially paid'),
        ('Français', '1\u202f234,56 EUR', 'Ouvert', 'Partiellement payée'),
        ('العربية', '١٬٢٣٤٫٥٦ EUR', 'مفتوح', 'مدفوعة جزئيًا'),
        ('Deutsch', '1.234,56 EUR', 'Offen', 'Teilweise bezahlt'),
      ]) {
        await _open(tester, const SettingsLanguageScreen());
        await _tap(tester, find.widgetWithText(ListTile, label));
        await _open(tester, const MemberInvoicesScreen());
        expect(find.text(amount), findsWidgets);
        await _tap(tester, find.textContaining('QA-123'));
        expect(find.byType(BillingDetailScreen), findsOneWidget);
        expect(find.text(amount), findsWidgets);
        expect(find.text(open), findsOneWidget);
        final context = tester.element(find.byType(BillingDetailScreen));
        expect(invoiceStatusLabel(context, 'open', {}), open);
        expect(
          invoiceStatusLabel(context, 'open', {
            'is_partially_paid': true,
            'status_label': 'Offen',
          }),
          partial,
        );
        expect(
          invoiceStatusLabel(context, 'overdue', {'is_partially_paid': true}),
          isNot(partial),
        );
        expect(
          invoiceStatusLabel(context, 'custom', {'status_label': 'Example'}),
          'Example',
        );
        expect(
          Directionality.of(context),
          label == 'العربية' ? TextDirection.rtl : TextDirection.ltr,
        );
      }
    },
  );
}
