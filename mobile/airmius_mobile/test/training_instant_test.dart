import 'package:airmius/core/airmius_date_input.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('local draft timestamps survive an API round trip', () {
    for (final month in [1, 7]) {
      final local = DateTime(2026, month, 15, 10, 30);
      final payload = airmiusUtcInstant(local);
      expect(payload, endsWith('Z'));
      expect(DateTime.parse(payload).toLocal(), local);
      expect(airmiusUtcInstant(DateTime.parse(payload)), payload);
    }
  });

  test('workouts crossing a UTC day boundary preserve the instant', () {
    expect(
      airmiusUtcInstant(DateTime.parse('2026-07-15T00:15:00+02:00')),
      '2026-07-14T22:15:00.000Z',
    );
    expect(
      airmiusUtcInstant(DateTime.parse('2026-01-15T23:15:00-05:00')),
      '2026-01-16T04:15:00.000Z',
    );
  });
}
