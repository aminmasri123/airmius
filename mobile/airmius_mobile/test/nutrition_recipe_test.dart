import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/nutrition_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Diary implements AirmiusApiTransport {
  final dates = <String>[];
  final posts = <Map<String, dynamic>>[];
  final saving = Completer<void>();

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'POST') {
      posts.add(request.body!);
      await saving.future;
      if (posts.length == 1) {
        return const AirmiusApiResponse(
          statusCode: 503,
          body: '{"message":"Test"}',
        );
      }
      return const AirmiusApiResponse(
        statusCode: 201,
        body: '{"data":{"id":1}}',
      );
    }
    dates.add(request.query['date'] ?? '2026-03-30');
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'selected_date': dates.last,
          'catalog': {
            'meal_types': [
              {'key': 'breakfast', 'label': 'Frühstück'},
            ],
            'source_types': [
              {'key': 'recipe', 'label': 'Rezept'},
            ],
          },
          'recipes': [
            {
              'key': 'oats',
              'title': 'Haferbrei',
              'calories': 321,
              'protein_g': 12.5,
              'category': 'Vor dem Lauf',
              'ingredients': ['Hafer', 'Milch'],
              'steps': ['Kochen.'],
            },
          ],
          'meals': [],
          'summary': {},
          'goal': {},
        },
      }),
    );
  }
}

void main() {
  testWidgets('nutrition recipe keeps the selected day during delayed save', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final diary = _Diary();
    await tester.pumpWidget(
      AirmiusServicesScope(
        container: AirmiusServiceContainer(
          environment: const AirmiusAppEnvironment(
            apiBaseUrl: 'https://airmius.test',
            enableOfflineQueue: false,
          ),
          transport: diary,
          tokenStore: AirmiusMemoryTokenStore(),
        ),
        child: AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: const MaterialApp(home: NutritionCenterScreen()),
        ),
      ),
    );
    await tester.pumpAndSettle();
    final previous = find.byTooltip('Vorheriger Tag');
    await tester.tap(previous);
    await tester.pumpAndSettle();
    final yesterday = diary.dates.last;
    expect(yesterday, isNot(diary.dates.first));
    final recipe = find.byKey(const ValueKey('recipe-oats'));
    await tester.ensureVisible(recipe);
    await tester.pumpAndSettle();
    await tester.tap(recipe);
    await tester.pumpAndSettle();
    expect(find.text('Hafer, Milch'), findsOneWidget);
    expect(diary.posts, isEmpty);
    await tester.tap(find.text('Speichern'));
    await tester.pumpAndSettle();
    expect(diary.posts.single, containsPair('eaten_on', yesterday));
    expect(
      diary.posts.single['submission_id'],
      matches(RegExp(r'^[0-9a-f]{32}$')),
    );
    expect(diary.posts.single['source'], 'recipe');
    expect(diary.posts.single['meal_type'], 'breakfast');
    expect(diary.posts.single['protein_g'], 12.5);
    expect(diary.posts.single['items'], [
      {'name': 'Hafer'},
      {'name': 'Milch'},
    ]);
    final today = find.widgetWithText(TextButton, 'Heute');
    expect(today.hitTestable(), findsNothing);
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(find.text('Hafer, Milch'), findsOneWidget);
    expect(
      tester
          .widget<FilledButton>(find.widgetWithText(FilledButton, 'Speichern'))
          .onPressed,
      isNull,
    );
    expect(diary.dates, hasLength(2));
    diary.saving.complete();
    await tester.pumpAndSettle();
    expect(diary.dates, hasLength(2));
    expect(find.textContaining('Die Bestätigung fehlt.'), findsOneWidget);
    expect(find.text('Hafer, Milch'), findsOneWidget);
    await tester.tap(find.text('Speichern'));
    await tester.pumpAndSettle();
    expect(diary.posts, hasLength(2));
    expect(diary.posts.last, diary.posts.first);
    expect(diary.dates, hasLength(3));
    expect(diary.dates.last, yesterday);
    await tester.ensureVisible(today);
    await tester.pumpAndSettle();
    await tester.tap(today);
    await tester.pumpAndSettle();
    expect(diary.dates.last, diary.dates.first);
    expect(diary.posts, hasLength(2));
  });
}
