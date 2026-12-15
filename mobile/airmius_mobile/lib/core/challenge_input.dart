/// Challenge goals and progress are stored with two decimal places.
num? parseChallengeValue(String input) {
  final normalized = input
      .trim()
      .replaceAllMapped(
        RegExp('[٠-٩]'),
        (match) => (match[0]!.codeUnitAt(0) - 0x660).toString(),
      )
      .replaceAll(RegExp('[,٫]'), '.');
  if (!RegExp(
    r'^(?:[0-9]+(?:\.[0-9]{0,2})?|\.[0-9]{1,2})$',
  ).hasMatch(normalized)) {
    return null;
  }
  final value = num.tryParse(normalized);
  if (value == null || !value.isFinite || value < 0 || value > 999999999) {
    return null;
  }
  return value;
}
