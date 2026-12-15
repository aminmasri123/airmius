import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/screens/legal_status_center_screen.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('T36-08 guest links preserve the app language and only the origin', () {
    for (final language in AirmiusLanguage.values) {
      for (final path in ['/jobs', '/abos', '/agb', '/kontakt-und-melden']) {
        final uri = legalPublicUri(
          'https://qa.example.test:8443/api/v1?qa=internal#data',
          path,
          language: language,
        );
        expect(
          uri.toString(),
          'https://qa.example.test:8443$path?locale=${language.code}',
        );
      }
    }
    expect(
      legalPublicUri(
        'https://qa.example.test/api?qa=internal#data',
        '/agb',
      ).toString(),
      'https://qa.example.test/agb',
    );
    expect(legalPublicUri('https://qa.example.test', '//other.test'), isNull);
    expect(legalPublicUri('https://qa:fake@example.test', '/abos'), isNull);
  });
}
