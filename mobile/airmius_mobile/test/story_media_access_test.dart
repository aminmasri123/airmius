import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/story_media_preview.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _NoRequests implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    throw StateError('Unexpected API request: ${request.path}');
  }
}

const _origin = 'https://example.test';
const _path = '/api/v1/stories/13/media';
AirmiusStory _story(String url, {DateTime? expires, String kind = 'image'}) =>
    AirmiusStory.fromJson({
      'id': 13,
      'media_url': url,
      'media_kind': kind,
      'expires_at': expires?.toIso8601String(),
    });

void main() {
  test(
    'T04-06 only the protected story at the API origin receives the token',
    () {
      for (final kind in ['image', 'video']) {
        final story = _story('$_origin$_path', kind: kind);
        expect(storyMediaHeaders(story, _origin, 'qa'), {
          'Authorization': 'Bearer qa',
        });
        expect(storyMediaHeaders(story, _origin, null), isEmpty);
      }
      for (final url in [
        'https://other.test$_path',
        'https://example.test:9443$_path',
        'http://example.test$_path',
        '$_origin/api/v1/stories/15/media',
        '$_origin/storage/older.png',
      ]) {
        expect(storyMediaHeaders(_story(url), _origin, 'qa'), isEmpty);
      }
      final expired = _story('$_origin$_path', expires: DateTime.utc(2020));
      expect(expired.expired, isTrue);
      expect(storyMediaHeaders(expired, _origin, 'qa'), isEmpty);
    },
  );

  testWidgets(
    'T04-06 active preview expires and does not request protected media anonymously',
    (tester) async {
      final story = _story(
        '$_origin$_path',
        expires: DateTime.now().toUtc().add(const Duration(seconds: 10)),
      );
      final services = AirmiusServiceContainer(
        transport: _NoRequests(),
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: _origin,
          enableOfflineQueue: false,
        ),
      );
      var closed = 0;
      await tester.pumpWidget(
        AirmiusServicesScope(
          container: services,
          child: MaterialApp(
            home: StoryMediaPreview(
              story: story,
              height: 280,
              muted: true,
              onMutedChanged: (_) {},
              onExpired: () => closed++,
            ),
          ),
        ),
      );
      expect(find.byType(Image), findsNothing);
      expect(find.byIcon(Icons.image_not_supported_outlined), findsOneWidget);
      await tester.pump(const Duration(seconds: 11));
      expect(closed, 1);
      expect(find.byIcon(Icons.image_not_supported_outlined), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );
}
