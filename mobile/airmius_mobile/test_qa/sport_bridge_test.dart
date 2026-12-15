import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('Sport privacy and experience survive switching clients', () async {
    await withTestAthlete((api, phase, digest, ownerId) async {
      final profiles = (await api.sportProfiles())['data'] as List;
      final football = profiles.singleWhere(
        (p) => p['sport']['name'] == 'Fußball',
      );
      if (phase == 'start') {
        expect(football['has_profile'], false);
        final saved = await api.updateSportProfile(football['sport']['id'], {
          'status': 'coach',
          'experience_level': 'elite',
          'visibility': 'private',
        });
        expect(saved['data']['visibility'], 'private');
        final me = (await api.sportCv())['data'];
        stdout.writeln('AIRMIUS_QA_LOG_ID=${me['user_id']}');
        return;
      }
      expect((await api.sportCv())['data']['user_id'], ownerId);
      expect(football['status'], 'coach');
      expect(football['experience_level'], 'advanced');
      expect(football['visibility'], 'private');
      final tennis = profiles.singleWhere(
        (p) => p['sport']['name'] == 'Tennis',
      );
      expect(tennis['has_profile'], true);
      expect(tennis['visibility'], 'public');
    });
  });
}
