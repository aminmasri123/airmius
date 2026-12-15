import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';

void main() {
  test('Privacy changes on the phone survive another active web tab', () async {
    await withTestAthlete((api, phase, digest, _) async {
      final current = (await api.settings())['data'];
      if (phase == 'start') {
        expect(
          current['privacy_settings']['ads_personalization_consent'],
          true,
        );
        expect(current['privacy_settings']['ads_measurement_consent'], true);
        expect(current['privacy_settings']['product_analytics_consent'], true);
        await api.withdrawPrivacyConsents(['all']);
        await api.updateSettings({
          'country': 'fr',
          'city': 'Nancy',
          'event_radius_km': 37,
          'profile_visibility': 'private',
          'notification_quiet_time': 'weekend',
          'app_footer_navigation': ['events', 'profile', 'feed'],
        });
      }
      final data = (await api.settings())['data'];
      expect(data['profile_address']['country'], 'FR');
      expect(data['profile_address']['city'], 'Nancy');
      expect(data['privacy_settings']['ads_personalization_consent'], false);
      expect(data['privacy_settings']['ads_measurement_consent'], false);
      expect(data['privacy_settings']['product_analytics_consent'], false);
      expect(data['privacy_settings']['profile_visibility'], 'private');
      expect(data['notification_preferences']['quiet_time'], 'weekend');
      expect(data['event_defaults']['radius_km'], 37);
      final order = phase == 'start'
          ? ['events', 'profile', 'feed']
          : ['profile', 'events', 'feed', 'training'];
      expect(data['app_footer_navigation']['selected'], order);
      if (phase == 'verify') {
        final user = (await api.me())['data'];
        expect(user['theme'], 'arena');
        expect(user['app_footer_navigation'], order);
      }
    });
  });
}
