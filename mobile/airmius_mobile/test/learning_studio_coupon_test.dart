import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/learning_studio_course_suite_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _Transport implements AirmiusApiTransport {
  final writes = <AirmiusApiRequest>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'POST') {
      writes.add(request);
      return const AirmiusApiResponse(statusCode: 201, body: '{"data":{}}');
    }
    const course = {
      'id': 42,
      'title': 'Training',
      'status': 'published',
      'category': 'training',
      'language': 'de',
      'level': 'beginner',
      'quality_status': 'changes_requested',
      'quality_note': 'QA Review 42',
      'sections': [],
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'courses': [course],
          'selectedCourse': course,
        },
      }),
    );
  }
}

void main() {
  const labels = {
    'de': 'Überarbeitung nötig',
    'en': 'Changes requested',
    'fr': 'Révision nécessaire',
    'ar': 'يحتاج إلى مراجعة',
  };
  for (final language in AirmiusLanguage.values) {
    testWidgets('review and coupon validation in ${language.name}', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final transport = _Transport();
      final container = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: transport,
      );
      await tester.pumpWidget(
        AirmiusScope(
          language: language,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: container,
            child: MaterialApp(
              locale: language.locale,
              supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
              localizationsDelegates: GlobalMaterialLocalizations.delegates,
              home: const LearningStudioCourseSuiteScreen(),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final t = AirmiusScope.of(
        tester.element(find.byType(LearningStudioCourseSuiteScreen)),
      ).t;
      final tab = find.widgetWithText(ChoiceChip, t('studio.settings'));
      await tester.ensureVisible(tab);
      await tester.pumpAndSettle();
      await tester.tap(tab);
      await tester.pumpAndSettle();
      expect(find.text(labels[language.name]!), findsOneWidget);
      expect(find.text('QA Review 42'), findsOneWidget);
      final open = find.text(t('studio.addCoupon'));
      await tester.scrollUntilVisible(
        open,
        250,
        scrollable: find.byType(Scrollable).first,
      );
      await tester.pumpAndSettle();
      await tester.tap(open);
      await tester.pumpAndSettle();
      final save = find.widgetWithText(FilledButton, t('common.save'));
      Future<void> change(String label, String value) async {
        await tester.enterText(find.widgetWithText(TextField, t(label)), value);
        await tester.pumpAndSettle();
      }

      await change('studio.couponCode', 'team');
      for (final invalid in ['', '2.7', '0', '101']) {
        await change('studio.discountValue', invalid);
        expect(tester.widget<FilledButton>(save).onPressed, isNull);
      }
      await change('studio.discountValue', '20');
      await change('studio.maxRedemptions', '1.5');
      expect(tester.widget<FilledButton>(save).onPressed, isNull);
      expect(transport.writes, isEmpty);
      await change('studio.maxRedemptions', '1');
      await tester.ensureVisible(save);
      await tester.pumpAndSettle();
      await tester.tap(save);
      await tester.pumpAndSettle();
      expect(
        transport.writes.single.path,
        '/api/v1/learning-studio/courses/42/coupons',
      );
      expect(transport.writes.single.body, {
        'code': 'TEAM',
        'discount_type': 'percent',
        'discount_value': 20,
        'max_redemptions': 1,
        'is_active': true,
      });
    });
  }
}
