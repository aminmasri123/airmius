import 'dart:io';
import 'dart:ui' as ui;
import 'dart:typed_data';

import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/core/airmius_theme_mode_scope.dart';
import 'package:airmius/screens/login_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('empty login screen can be rendered for the handbook', (tester) async {
    if (const bool.fromEnvironment('AIRMIUS_QA_CAPTURE')) {
      final fontPath = Platform.environment['AIRMIUS_QA_FONT'];
      if (fontPath == null) throw StateError('AIRMIUS_QA_FONT must point to a local font');
      await tester.runAsync(() async {
        final fontBytes = await File(fontPath).readAsBytes();
        final font = FontLoader('Roboto')..addFont(Future.value(ByteData.sublistView(fontBytes)));
        await font.load();
        final icons = FontLoader('MaterialIcons')
          ..addFont(rootBundle.load('fonts/MaterialIcons-Regular.otf'));
        await icons.load();
      });
    }
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final auth = AirmiusAuthState(
      tokenStore: AirmiusMemoryTokenStore(),
      clientFactory: (_) => throw StateError('Network not used by this test'),
    );
    addTearDown(auth.dispose);
    final screenKey = GlobalKey();
    final theme = AirmiusTheme.dark(AirmiusThemePalette.dark);
    await tester.pumpWidget(AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusThemeModeScope(
        mode: ThemeMode.dark,
        setMode: (_) {},
        palette: AirmiusThemePalette.dark,
        setPalette: (_) {},
        child: MaterialApp(
          theme: theme.copyWith(
            textTheme: theme.textTheme.apply(fontFamily: 'Roboto'),
            primaryTextTheme: theme.primaryTextTheme.apply(fontFamily: 'Roboto'),
            filledButtonTheme: const FilledButtonThemeData(
              style: ButtonStyle(textStyle: WidgetStatePropertyAll(TextStyle(fontFamily: 'Roboto'))),
            ),
            outlinedButtonTheme: const OutlinedButtonThemeData(
              style: ButtonStyle(textStyle: WidgetStatePropertyAll(TextStyle(fontFamily: 'Roboto'))),
            ),
          ),
          home: RepaintBoundary(
            key: screenKey,
            child: LoginScreen(authState: auth, onLogin: (_, _) {}, onSocialLogin: (_) {}),
          ),
        ),
      ),
    ));
    await tester.pumpAndSettle();
    expect(find.text('E-Mail-Adresse'), findsOneWidget);
    expect(find.text('Passwort'), findsOneWidget);
    expect(find.text('Einloggen'), findsOneWidget);
    expect(tester.takeException(), isNull);
    if (const bool.fromEnvironment('AIRMIUS_QA_CAPTURE')) {
      await tester.runAsync(() async {
        final boundary = screenKey.currentContext!.findRenderObject()! as RenderRepaintBoundary;
        final image = await boundary.toImage(pixelRatio: 1.5);
        final bytes = await image.toByteData(format: ui.ImageByteFormat.png);
        await File('../../tmp/browser-qa/flutter-login-simulation.png')
            .writeAsBytes(bytes!.buffer.asUint8List());
        image.dispose();
      });
    }
  });
}
