import 'package:airmius/screens/event_calendar_window.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('calendar covers each local day once across clock changes', () {
    for (final month in [3, 10]) {
      final days = eventCalendarDays(DateTime(2026, month, 31));
      final firstDay = month == 3
          ? DateTime(2026, 2, 23)
          : DateTime(2026, 9, 28);
      expect(days.first, firstDay);
      expect(
        days.last,
        month == 3 ? DateTime(2026, 4, 5) : DateTime(2026, 11, 8),
      );
      expect(days.toSet(), hasLength(42));
      expect(days.first.weekday, DateTime.monday);
      expect(days.last.weekday, DateTime.sunday);
      for (final day in days) {
        expect(day.hour, 0);
      }
    }
  });

  test('overnight events stop at midnight and missing ends stay local', () {
    final start = DateTime(2026, 10, 24, 23);
    final end = DateTime(2026, 11, 1);
    expect(eventOnDay(start, end, DateTime(2026, 10, 25)), isTrue);
    expect(eventOnDay(start, end, end), isFalse);
    expect(eventOnDay(start, end.add(const Duration(minutes: 1)), end), isTrue);
    expect(eventOnDay(start, null, start), isTrue);
    expect(eventOnDay(start, null, end), isFalse);
  });

  test('past filter agrees with the calendar after a month boundary', () {
    final today = DateTime(2026, 4, 1, 10);
    final start = DateTime(2026, 3, 31, 23);
    expect(eventBeforeDay(start, DateTime(2026, 4), today), isTrue);
    expect(eventBeforeDay(start, null, today), isTrue);
    expect(eventBeforeDay(start, DateTime(2026, 4, 1, 0, 1), today), isFalse);
    expect(eventBeforeDay(DateTime(2026, 4), null, today), isFalse);
  });
}
