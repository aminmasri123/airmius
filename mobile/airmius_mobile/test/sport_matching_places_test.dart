import 'package:airmius/screens/sport_matching_screen.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Eight places, last place and stale excess confirmations', () {
    for (final accepted in [0, 7, 8, 9]) {
      expect(remainingMatchingPlaces({
        'participants_needed': 8,
        'accepted_count': accepted,
      }), accepted < 8 ? 8 - accepted : 0);
    }
  });
}
