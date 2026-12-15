import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/auth_flows_screen.dart';
import 'package:airmius/screens/guardian_email_validation.dart';
import 'package:airmius/widgets/airmius_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocalOnly implements AirmiusApiTransport {
  final paths = <String>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    return const AirmiusApiResponse(statusCode: 200, body: '{"data":[]}');
  }
}

void main() {
  test('T01-03 different guardian address required in each language', () {
    for (final language in AirmiusLanguage.values) {
      final scope = AirmiusScope(
        language: language,
        setLanguage: (_) {},
        child: const SizedBox(),
      );
      expect(
        guardianEmailError(scope, 'minor@example.test', ' MINOR@EXAMPLE.TEST '),
        isNotNull,
      );
      expect(
        guardianEmailError(scope, 'minor@example.test', 'parent@example.test'),
        isNull,
      );
      expect(guardianEmailError(scope, 'minor@example.test', ' '), isNotNull);
    }
  });

  testWidgets('T01-03 self registration address rejected before dispatch', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1000, 1800);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final transport = _LocalOnly();
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: AirmiusServiceContainer(
            environment: const AirmiusAppEnvironment(
              apiBaseUrl: 'https://example.test',
              enableOfflineQueue: false,
            ),
            transport: transport,
          ),
          child: const MaterialApp(home: AuthFlowsScreen()),
        ),
      ),
    );
    await tester.pumpAndSettle();
    Future<void> input(String label, String value) async {
      final field = find.byWidgetPredicate(
        (w) => w is AirmiusTextField && w.label == label,
      );
      await tester.enterText(
        find.descendant(of: field, matching: find.byType(EditableText)),
        value,
      );
      await tester.pumpAndSettle();
    }

    await input('E-Mail', 'minor@example.test');
    await input('Geburtsdatum', '01.01.${DateTime.now().year - 12}');
    await input('E-Mail Erziehungsberechtigte/r', 'MINOR@example.test');
    await tester.tap(find.byType(DropdownButtonFormField<String>).last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Keine Angabe').last);
    await tester.pumpAndSettle();
    await tester.tap(find.byType(Checkbox).first);
    await tester.pump();
    await tester.ensureVisible(find.text('Konto erstellen'));
    await tester.tap(find.text('Konto erstellen'));
    await tester.pumpAndSettle();
    expect(
      find.textContaining('von deiner eigenen unterscheiden'),
      findsOneWidget,
    );
    expect(transport.paths, isNot(contains('/api/v1/auth/register')));
  });
}
