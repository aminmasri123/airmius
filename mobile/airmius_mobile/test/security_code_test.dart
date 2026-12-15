import 'package:airmius/core/security_code.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('normalizes numeric codes without deleting invalid characters', () {
    expect(normalizeSecurityCode('٠۱۲٣٤٥'), '012345');
    expect(normalizeSecurityCode('۶۷۸۹٠١'), '678901');
    expect(normalizeSecurityCode('00a-2'), '00a-2');
  });
}
