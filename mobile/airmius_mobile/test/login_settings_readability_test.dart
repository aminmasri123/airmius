import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/core/airmius_theme_mode_scope.dart';
import 'package:airmius/screens/login_screen.dart';
import 'package:airmius/screens/settings_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalOnly implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async =>
      throw StateError('No network needed');
}

void main() {
  for (final language in AirmiusLanguage.values) {
    for (final scale in [1.0, 1.6, 2.0]) {
      testWidgets(
        'Login and settings at 360 × 800 in ${language.code} ×$scale',
        (tester) async {
          tester.view.physicalSize = const Size(720, 1600);
          tester.view.devicePixelRatio = 2;
          addTearDown(tester.view.resetDevicePixelRatio);
          addTearDown(tester.view.resetPhysicalSize);
          final services = AirmiusServiceContainer(
            environment: const AirmiusAppEnvironment(
              apiBaseUrl: 'https://example.test',
              enableOfflineQueue: false,
            ),
            transport: _LocalOnly(),
          );
          addTearDown(services.authState.dispose);
          Widget wrap(Widget child) => AirmiusServicesScope(
            container: services,
            child: AirmiusScope(
              language: language,
              setLanguage: (_) {},
              child: AirmiusThemeModeScope(
                mode: ThemeMode.system,
                setMode: (_) {},
                palette: AirmiusThemePalette.air,
                setPalette: (_) {},
                child: MaterialApp(
                  theme: AirmiusTheme.light(AirmiusThemePalette.air),
                  builder: (context, content) => MediaQuery(
                    data: MediaQuery.of(
                      context,
                    ).copyWith(textScaler: TextScaler.linear(scale)),
                    child: Directionality(
                      textDirection: language == AirmiusLanguage.ar
                          ? TextDirection.rtl
                          : TextDirection.ltr,
                      child: content!,
                    ),
                  ),
                  home: child,
                ),
              ),
            ),
          );
          final selected = <String>[];
          await tester.pumpWidget(
            wrap(
              LoginScreen(
                authState: services.authState,
                onLogin: (_, _) {},
                onSocialLogin: selected.add,
              ),
            ),
          );
          await tester.pumpAndSettle();
          final t = AirmiusScope.of(tester.element(find.byType(LoginScreen))).t;
          expect(find.byTooltip(t('settings.language')), findsOneWidget);
          final google = find.text('Google');
          final outlook = find.text('Outlook');
          final sameRow =
              (tester.getCenter(google).dy - tester.getCenter(outlook).dy)
                  .abs() <
              1;
          expect(sameRow, scale == 1);
          for (final action in [google, outlook]) {
            await tester.ensureVisible(action);
            await tester.pumpAndSettle();
            await tester.tap(action);
            await tester.pumpAndSettle();
          }
          expect(selected, ['google', 'microsoft']);
          await tester.ensureVisible(find.byTooltip(t('accessibility.design')));
          await tester.pumpAndSettle();
          await tester.tap(find.byTooltip(t('accessibility.design')));
          await tester.pumpAndSettle();
          for (final mode in ['dark', 'light', 'system']) {
            expect(find.text(t('accessibility.$mode')), findsOneWidget);
          }
          await tester.binding.handlePopRoute();
          await tester.pumpAndSettle();
          await tester.pumpWidget(wrap(const SettingsCenterScreen()));
          await tester.pumpAndSettle();
          final invoice = find.text(t('memberBill.mine'));
          await tester.scrollUntilVisible(invoice, 160);
          expect(invoice, findsOneWidget);
          final heading = find.text(t('settings.notifications'));
          await tester.scrollUntilVisible(heading, 160);
          if (scale > 1) {
            final title = tester.renderObject<RenderBox>(heading);
            expect(title.constraints.maxWidth, greaterThan(230));
            final inset = language == AirmiusLanguage.ar
                ? 360 - tester.getTopRight(heading).dx
                : tester.getTopLeft(heading).dx;
            expect(inset, lessThan(60));
          }
          expect(tester.takeException(), isNull);
        },
      );
    }
  }
}
