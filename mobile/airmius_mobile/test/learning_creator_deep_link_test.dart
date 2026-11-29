import 'package:airmius/core/airmius_deep_links.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('creator notifications preserve application and review context', () {
    for (final prefix in ['https://airmius.com/', 'airmius://']) {
      final target = const AirmiusDeepLinkResolver().resolve(
        '${prefix}learning/creator-applications?application=42&review=1',
      );
      expect(target.type, AirmiusDeepLinkTargetType.learningCreatorApplications);
      expect(target.requiresAuth, isTrue);
      expect(target.query['application'], '42');
      expect(target.query['review'], '1');
    }
  });
}
