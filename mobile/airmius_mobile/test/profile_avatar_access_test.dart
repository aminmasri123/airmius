import 'package:airmius/widgets/airmius_widgets.dart';
import 'package:airmius/widgets/profile_avatar_image.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _origin = 'https://example.test';
const _photo = '/profile-photos/7/0123456789abcdef0123456789abcdef';

void main() {
  test('T02-02 only the expected private photo route receives credentials', () {
    for (final size in ['avatar', 'thumb']) {
      final url = '$_origin$_photo/$size';
      expect(profilePhotoHeaders(url, _origin, 'qa'), {
        'Authorization': 'Bearer qa',
      });
      expect(profilePhotoHeaders(url, _origin, null), isEmpty);
    }
    for (final url in [
      'https://stranger.test$_photo/avatar',
      'https://example.test:7443$_photo/avatar',
      'http://example.test$_photo/avatar',
      'https://user@example.test$_photo/avatar',
      '$_origin/storage/profile-photos/legacy.jpg',
      '$_origin$_photo/download',
      '$_origin$_photo/thumb/invalid',
    ]) {
      expect(profilePhotoHeaders(url, _origin, 'qa'), isEmpty);
    }
  });

  testWidgets('T02-05 no protected photo request after logout', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Column(
          children: [
            AirmiusAvatar('Nora Profile', imageUrl: '$_origin$_photo/avatar'),
            UserBubble(label: 'Max Test', imageUrl: '$_origin$_photo/thumb'),
          ],
        ),
      ),
    );
    expect(find.text('NP'), findsOneWidget);
    expect(find.text('MT'), findsOneWidget);
    expect(find.byType(Image), findsNothing);
    expect(tester.takeException(), isNull);
  });
}
