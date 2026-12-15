import 'package:airmius/core/airmius_accessibility_scope.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/core/airmius_theme_mode_scope.dart';
import 'package:airmius/models/footer_navigation_destination.dart';
import 'package:airmius/screens/feed_center_screen.dart';
import 'package:airmius/screens/shell_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _EmptyFeed implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async =>
      const AirmiusApiResponse(statusCode: 200, body: '{"data":[]}');
}

void main() {
  for (final scale in [1.0, 1.6, 2.0]) {
    testWidgets('Feed footer fits 360 × 800 at text scale $scale', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(720, 1600);
      tester.view.devicePixelRatio = 2;
      addTearDown(tester.view.resetDevicePixelRatio);
      addTearDown(tester.view.resetPhysicalSize);
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: _EmptyFeed(),
      );
      await tester.pumpWidget(
        AirmiusServicesScope(
          container: services,
          child: AirmiusScope(
            language: AirmiusLanguage.de,
            setLanguage: (_) {},
            child: AirmiusAccessibilityScope(
              textSize: AirmiusTextSize.normal,
              setTextSize: (_) {},
              child: AirmiusThemeModeScope(
                mode: ThemeMode.light,
                setMode: (_) {},
                palette: AirmiusThemePalette.air,
                setPalette: (_) {},
                child: MaterialApp(
                  theme: AirmiusTheme.light(AirmiusThemePalette.air),
                  builder: (context, child) => MediaQuery(
                    data: MediaQuery.of(
                      context,
                    ).copyWith(textScaler: TextScaler.linear(scale)),
                    child: child!,
                  ),
                  home: const ShellScreen(),
                ),
              ),
            ),
          ),
        ),
      );
      await tester.pump();
      expect(tester.takeException(), isNull);
      expect(find.byType(FeedCenterScreen), findsOneWidget);
      final label = find.text('Ernährung');
      expect(label, findsOneWidget);
      expect(
        MediaQuery.textScalerOf(tester.element(label)).scale(10),
        10 * scale,
      );
      final targets = <Rect>[];
      for (final item in FooterNavigationDestination.defaultDestinations) {
        final icon = item == FooterNavigationDestination.feed
            ? item.selectedIcon
            : item.icon;
        final target = find
            .ancestor(of: find.byIcon(icon), matching: find.byType(InkWell))
            .first;
        final rect = tester.getRect(target);
        expect(rect.width, greaterThanOrEqualTo(48));
        expect(rect.height, greaterThanOrEqualTo(48));
        targets.add(rect);
      }
      expect(targets.map((rect) => rect.height).toSet(), hasLength(1));
      expect(
        tester.getRect(label).bottom,
        lessThanOrEqualTo(targets[3].bottom),
      );
      expect(targets.last.bottom, lessThanOrEqualTo(800));
      await tester.pumpWidget(const SizedBox.shrink());
    });
  }
}
