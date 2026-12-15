import 'package:airmius/core/airmius_api_repositories.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('Web and app can rename the same personal view', () async {
    await withTestAthlete((api, phase, key, _) async {
      final search = AirmiusApiSearchRepository(api);
      final item = (await search.savedViews()).single;
      expect(item.configuration['query'], key);
      expect(item.isFavorite, isTrue);
      if (phase == 'start') {
        expect(item.name, 'Meine Suche');
        final changed = await search.renameSavedView(item.id, 'Mobil');
        expect(changed.id, item.id);
        expect(changed.name, 'Mobil');
        expect(changed.configuration['query'], key);
      } else {
        expect(item.name, 'Web');
        await search.deleteSavedView(item.id);
        expect(await search.savedViews(), isEmpty);
      }
    });
  });
}
