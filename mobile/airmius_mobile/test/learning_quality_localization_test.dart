import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/learning_quality_review_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Review implements AirmiusApiTransport {
  _Review(this.verified);
  final bool verified;
  int loads = 0;
  JsonMap get user => {
    'id': 42,
    'name': 'QA',
    'email': 'qa@example.test',
    'email_verified': verified,
    'permissions': ['subscriptions.manage'],
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({'data': user}),
      );
    }
    expect(request.path, '/api/v1/admin/learning/courses');
    loads++;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [
          {
            'id': 17,
            'title': 'QA Lernen',
            'status': 'draft',
            'quality_status': 'approved',
            'quality_note': 'QA Note',
          },
        ],
        'last_page': 1,
      }),
    );
  }
}

Future<void> _pump(
  WidgetTester tester,
  AirmiusLanguage language,
  _Review transport,
) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(
    AirmiusSession(
      token: 'test',
      locale: language.name,
      user: AirmiusUser.fromJson(transport.user),
    ),
  );
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://qa.example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: transport,
  );
  addTearDown(services.authState.dispose);
  await services.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          builder: (_, child) => Directionality(
            textDirection: language.isRtl
                ? TextDirection.rtl
                : TextDirection.ltr,
            child: child!,
          ),
          home: const LearningQualityReviewScreen(),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('T16-08 unverified reviewer cannot load private drafts', (
    tester,
  ) async {
    final transport = _Review(false);
    await _pump(tester, AirmiusLanguage.de, transport);
    expect(transport.loads, 0);
    expect(find.text('Kein Zugriff'), findsOneWidget);
  });

  for (final (language, draft, approved, cancel) in [
    (AirmiusLanguage.de, 'Entwurf', 'Freigegeben', 'Abbrechen'),
    (AirmiusLanguage.en, 'Draft', 'Approved', 'Cancel'),
    (AirmiusLanguage.fr, 'Brouillon', 'Approuvé', 'Annuler'),
    (AirmiusLanguage.ar, 'مسودة', 'تمت الموافقة', 'إلغاء'),
  ]) {
    testWidgets('T16-08 publication and review remain separate in $language', (
      tester,
    ) async {
      final transport = _Review(true);
      await _pump(tester, language, transport);
      expect(find.textContaining(draft), findsOneWidget);
      expect(find.textContaining(approved), findsOneWidget);
      await tester.tap(find.text('QA Lernen'));
      await tester.pumpAndSettle();
      expect(find.text('QA Note'), findsOneWidget);
      expect(find.text(approved), findsWidgets);
      await tester.tap(find.text(cancel));
      await tester.pumpAndSettle();
      expect(transport.loads, 1);
      expect(tester.takeException(), isNull);
    });
  }
}
