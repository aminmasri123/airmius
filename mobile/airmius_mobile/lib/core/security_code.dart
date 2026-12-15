String normalizeSecurityCode(String value) => value.replaceAllMapped(
  RegExp('[٠-٩۰-۹]'),
  (match) => (match[0]!.codeUnitAt(0) % 16).toString(),
);
