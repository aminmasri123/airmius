import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('Flutter client and Inertia see the same synthetic meal', () async {
    await withTestAthlete((auth, phase, digest, _) async {
      const day = '2026-03-29';
      final title = 'QA Bowl ${digest.substring(0, 8)}';
      final drinkTitle = 'QA Water ${digest.substring(0, 8)}';
      final drinkId =
          (digest.startsWith('a') ? 'b' : 'a') + digest.substring(1);
      Future<dynamic> logWater() => auth.logNutritionWater(
        date: day,
        amountMl: 250,
        title: drinkTitle,
        submissionId: drinkId,
      );
      final body = <String, dynamic>{
        'eaten_on': day,
        'submission_id': digest,
        'meal_type': 'lunch',
        'title': title,
        'calories': 240,
        'protein_g': 6.5,
      };
      if (phase == 'start') {
        final first = await auth.createNutritionMeal(body);
        // Replay the original payload as if the first response had been lost.
        final retry = await auth.createNutritionMeal(body);
        expect(retry['data']['id'], first['data']['id']);
        final water = await logWater();
        final retryWater = await logWater();
        expect(retryWater['data']['id'], water['data']['id']);
        expect(
          retryWater['data']['water_total_ml'],
          water['data']['water_total_ml'],
        );
      }
      final data = (await auth.nutrition(date: day))['data'];
      final row = (data['meals'] as List).singleWhere(
        (r) => r['title'] == title,
      );
      expect(row['calories'], phase == 'start' ? 240 : 300);
      expect(row.containsKey('submission_hash'), false);
      expect(row.containsKey('submission_id'), false);
      final drink = (data['meals'] as List).singleWhere(
        (r) => r['title'] == drinkTitle,
      );
      expect(drink['water_ml'], 250);
      expect(drink.containsKey('submission_id'), false);
      if (phase == 'verify') {
        final replay = await auth.createNutritionMeal(body);
        expect(replay['data']['id'], row['id']);
        expect(replay['data']['calories'], 300);
        await auth.deleteNutritionMeal(row['id']);
        await auth.deleteNutritionMeal(drink['id']);
      }
    });
  });
}
