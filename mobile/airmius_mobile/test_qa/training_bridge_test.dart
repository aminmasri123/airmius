import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test(
    'A shared plan produces one log and receives the trainer reply',
    () async {
      await withTestAthlete((auth, phase, digest, logId) async {
        final id = digest.substring(0, 8);
        if (phase == 'start') {
          final plans = (await auth.trainingPlans())['data'] as List;
          final plan = plans.singleWhere(
            (p) => p['title'] == 'T37-10 Trainingsplan $id',
          );
          final body = <String, dynamic>{
            'training_plan_item_id': plan['items'].first['id'],
            'title': 'T37-10 Training dokumentiert $id',
            'duration_minutes': 54,
            'status': 'completed',
            'privacy_scope': 'trainer',
            'notify_trainer': true,
            'performed_at': DateTime.now()
                .toUtc()
                .subtract(const Duration(minutes: 1))
                .toIso8601String(),
          };
          final first = await auth.createTrainingLog(
            body,
            idempotencyKey: digest,
          );
          final retry = await auth.createTrainingLog(
            body,
            idempotencyKey: digest,
          );
          expect(retry['data']['id'], first['data']['id']);
          // Only the synthetic record ID is handed to the paired browser test.
          final resultId = first['data']['id'];
          stdout.writeln('AIRMIUS_QA_LOG_ID=$resultId');
        } else {
          final log = (await auth.trainingLog(logId!))['data'];
          expect(log['duration_minutes'], 54);
          final replies = log['feedbacks'] as List;
          expect(
            replies.any(
              (f) => f['body'].toString().contains('T37-10 Rückmeldung $id'),
            ),
            true,
          );
        }
      });
    },
  );
}
