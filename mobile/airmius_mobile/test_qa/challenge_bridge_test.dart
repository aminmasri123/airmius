import 'package:airmius/core/airmius_api_client.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test(
    'Private challenge, check-in correction, comments and cancellation',
    () async {
      await withTestAthlete((api, phase, id, key) async {
        final result = await api.challenge(key!);
        final challenge = result['data'];
        expect(challenge['title'], 'QA Steps $id');
        expect(challenge['visibility'], 'invite_only');
        final day = challenge['checkin_today'] as String;
        if (phase == 'start') {
          expect(challenge['my_participation']['status'], 'pending');
          expect(challenge['can_checkin'], false);
          final public = await api.challenges(section: 'public');
          expect(
            (public['data'] as List).where((c) => c['id'] == key),
            isEmpty,
          );
          final list = await api.challenges(section: 'invited');
          expect(
            (list['data'] as List).where((c) => c['id'] == key),
            hasLength(1),
          );
          await api.respondToChallenge(key, 'accepted');
          await api.respondToChallenge(key, 'accepted');
          final first = await api.checkInChallenge(key, day, value: 7000);
          expect(first['data']['completed'], false);
          final edit = await api.checkInChallenge(key, day, value: 10000);
          expect(edit['data']['completed'], true);
          expect(edit['data']['id'], first['data']['id']);
          await api.checkInChallenge(key, day, value: 10000);
          final detail = (await api.challenge(key))['data'];
          expect(detail['my_checkins'], hasLength(1));
          expect(detail['progress']['completed'], 1);
          expect(detail['participants_count'], 2);
          await api.addChallengeComment(key, 'App $id');
        } else {
          expect(challenge['status'], 'cancelled');
          expect(challenge['can_checkin'], false);
          expect(challenge['my_checkins'], hasLength(1));
          expect(challenge['my_checkins'][0]['value'], 10000);
          expect((challenge['comments'] as List).map((e) => e['content']), [
            'App $id',
            'Web $id',
          ]);
          await expectLater(
            api.checkInChallenge(key, day, value: 8000),
            throwsA(
              isA<AirmiusApiException>().having(
                (e) => e.statusCode,
                'status',
                422,
              ),
            ),
          );
        }
      });
    },
  );
}
