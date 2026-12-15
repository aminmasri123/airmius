bool eventBeforeDay(DateTime start, DateTime? end, DateTime day) {
  final midnight = DateTime(day.year, day.month, day.day);
  return start.isBefore(midnight) && !(end?.isAfter(midnight) ?? false);
}

bool eventOnDay(DateTime start, DateTime? end, DateTime day) {
  final tomorrow = DateTime(day.year, day.month, day.day + 1);
  return start.isBefore(tomorrow) && !eventBeforeDay(start, end, day);
}

List<DateTime> eventCalendarDays(DateTime cursor) {
  final first = DateTime(cursor.year, cursor.month);
  final offset = first.weekday - DateTime.monday;
  return List.generate(
    42,
    (index) => DateTime(cursor.year, cursor.month, 1 + index - offset),
  );
}
