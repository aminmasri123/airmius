import 'airmius_l10n.dart';

// Keep this in sync with Laravel Str::trim and resources/js/utils/formTextLimits.js.
// Internal joiners, accents and spaces are user content.
final _edge = RegExp(
  r'[\s\u0000\u0085\u00ad\u034f\u061c\u115f\u1160\u17b4\u17b5\u180e\u200b-\u200f\u2060-\u2065\u206a-\u206f\u2800\u3164\uffa0\u{1d159}\u{1d173}-\u{1d17a}\u{e0020}]',
  unicode: true,
);

String trimFormText(String value) {
  final points = value.runes.toList();
  int start = 0, end = points.length;
  while (start < end && _edge.hasMatch(String.fromCharCode(points[start]))) {
    start++;
  }
  while (end > start && _edge.hasMatch(String.fromCharCode(points[end - 1]))) {
    end--;
  }
  return String.fromCharCodes(points, start, end);
}

String textLimitMessage(AirmiusLanguage language, int limit) =>
    switch (language) {
      AirmiusLanguage.de => 'Bitte gib höchstens $limit Zeichen ein.',
      AirmiusLanguage.en => 'Enter no more than $limit characters.',
      AirmiusLanguage.fr => 'Saisis au maximum $limit caractères.',
      AirmiusLanguage.ar => 'الحد الأقصى هو $limit حرفًا.',
    };
