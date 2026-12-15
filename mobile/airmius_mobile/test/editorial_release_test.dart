import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_media_screen.dart';
import 'package:airmius/screens/editorial_management_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _EditorialTransport implements AirmiusApiTransport {
  _EditorialTransport({this.publish = false, this.media = const {}});
  final bool publish;
  final Map<String, dynamic> media;
  final listQueries = <Map<String, String>>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    expect(request.method, 'GET');
    final Object body;
    if (request.path == '/api/v1/me') {
      body = {
        'data': {
          'id': 1,
          'name': 'Redaktion',
          'email': 'editor@example.test',
          'permissions': ['blog.update', 'blog.manage'],
        },
      };
    } else if (request.path == '/api/v1/admin/media-guidelines') {
      body = {'data': media};
    } else {
      expect(request.path, '/api/v1/editorial/posts');
      listQueries.add(request.query);
      if (request.query['content_locale'] == 'fr') {
        return const AirmiusApiResponse(
          statusCode: 200,
          body: '{"data":[],"meta":{"current_page":1,"last_page":1,"total":0}}',
        );
      }
      body = {
        'data': [
          {
            'id': 9,
            'title': 'Beitrag',
            'content_locale': 'de',
            'status': 'published',
            'translations': [
              {'locale': 'de'},
              {'locale': 'en'},
            ],
          },
          {
            'id': 11,
            'title': 'Entwurf EN',
            'content_locale': 'en',
            'status': 'draft',
          },
        ],
        'categories': [],
        'can': {'create': true, 'update': true, 'publish': publish},
        'meta': {'current_page': 1, 'last_page': 1, 'total': 2},
      };
    }
    return AirmiusApiResponse(statusCode: 200, body: jsonEncode(body));
  }
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen,
  _EditorialTransport transport, {
  String origin = 'https://example.test',
}) async {
  tester.view.physicalSize = const Size(390, 1400);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(
    AirmiusSession(
      token: 'test-token',
      locale: 'de',
      user: AirmiusUser(
        id: 1,
        name: 'Redaktion',
        email: 'editor@example.test',
        role: 'member',
        permissions: ['blog.update', 'blog.manage'],
      ),
    ),
  );
  final services = AirmiusServiceContainer(
    environment: AirmiusAppEnvironment(
      apiBaseUrl: origin,
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: transport,
  );
  await services.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(home: screen),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('T33-21 empty French results can reset all editorial filters', (
    tester,
  ) async {
    final transport = _EditorialTransport();
    await _pump(tester, const EditorialManagementScreen(), transport);
    final search = find.byKey(const ValueKey('editorial-search'));
    await tester.enterText(search, ' 0 ');
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(transport.listQueries.last['q'], '0');
    final draft = find.widgetWithText(ChoiceChip, 'Entwurf');
    await tester.ensureVisible(draft);
    await tester.tap(draft);
    await tester.pumpAndSettle();
    final language = find.byKey(const ValueKey('editorial-language'));
    await tester.ensureVisible(language);
    await tester.tap(language);
    await tester.pumpAndSettle();
    await tester.tap(find.text('FR').last);
    await tester.pumpAndSettle();
    expect(transport.listQueries.last, {
      'page': '1',
      'status': 'draft',
      'content_locale': 'fr',
      'q': '0',
    });
    expect(find.text('Keine Treffer für diese Suche.'), findsOneWidget);
    expect(find.text('Gesamt · 0'), findsOneWidget);
    final clear = find.byKey(const ValueKey('editorial-reset'));
    await tester.ensureVisible(clear);
    await tester.tap(clear);
    await tester.pumpAndSettle();
    expect(transport.listQueries.last, {'page': '1', 'status': 'all'});
    expect(tester.widget<TextField>(search).controller!.text, isEmpty);
    expect(find.text('Gesamt · 2'), findsOneWidget);
    expect(clear, findsNothing);
  });

  for (final publish in [false, true]) {
    testWidgets('T33-10 T47-05 released post actions publish=$publish', (
      tester,
    ) async {
      await _pump(
        tester,
        const EditorialManagementScreen(),
        _EditorialTransport(publish: publish),
      );
      expect(find.text('Beitrag'), findsOneWidget);
      expect(find.text('Entwurf EN'), findsOneWidget);
      expect(find.byIcon(Icons.edit_outlined), findsNWidgets(publish ? 2 : 1));
      final translations = find.byIcon(Icons.translate).first;
      await tester.ensureVisible(translations);
      await tester.tap(translations);
      await tester.pumpAndSettle();
      expect(find.widgetWithText(PopupMenuItem<String>, 'EN'), findsNothing);
      expect(find.widgetWithText(PopupMenuItem<String>, 'DE'), findsNothing);
      expect(find.widgetWithText(PopupMenuItem<String>, 'FR'), findsOneWidget);
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets('T33-11 read-only response overrides prior local permission', (
    tester,
  ) async {
    await _pump(
      tester,
      const AdminMediaScreen(),
      _EditorialTransport(
        media: {
          'canManage': false,
          'visuals': [
            {'key': 'hero', 'label': 'Titelbild', 'source': 'hero.png'},
          ],
        },
      ),
    );
    expect(tester.widget<TextField>(find.byType(TextField)).enabled, false);
    expect(
      tester
          .widget<FilledButton>(
            find.widgetWithIcon(FilledButton, Icons.save_outlined),
          )
          .onPressed,
      isNull,
    );
  });

  testWidgets('T33-11 login slide and hero render the stored images', (
    tester,
  ) async {
    final path = Platform.environment['QA_EDITORIAL_MEDIA'];
    final snapshot = path == null
        ? null
        : jsonDecode(File(path).readAsStringSync()) as Map<String, dynamic>;
    final data =
        snapshot?['data'] as Map<String, dynamic>? ??
        {
          'canManage': true,
          'loginSlider': [
            {'source': 'slide.png', 'url': 'https://example.test/slide.png'},
          ],
          'visuals': [
            {
              'key': 'hero',
              'label': 'Titelbild',
              'source': 'hero.png',
              'url': 'https://example.test/hero.png',
            },
          ],
        };
    final items = [...data['loginSlider'] as List, ...data['visuals'] as List];
    for (final item in items) {
      final url = item['url'] as String;
      final image = await tester.runAsync(() async {
        if (snapshot == null) return createTestImage(width: 64, height: 36);
        expect(Uri.parse(url).host, '127.0.0.1');
        final codec = await ui.instantiateImageCodec(
          base64Decode(snapshot['images'][url] as String),
        );
        final frame = await codec.getNextFrame();
        codec.dispose();
        return frame.image;
      });
      expect(image?.width, 64);
      imageCache.putIfAbsent(
        NetworkImage(url),
        () => OneFrameImageStreamCompleter(
          Future.value(ImageInfo(image: image!)),
        ),
      );
      addTearDown(() => imageCache.evict(NetworkImage(url)));
    }
    await _pump(
      tester,
      const AdminMediaScreen(),
      _EditorialTransport(media: data),
      origin: Uri.parse(items.first['url'] as String).origin,
    );
    expect(find.byType(Image), findsNWidgets(2));
    expect(
      tester
          .widgetList<Image>(find.byType(Image))
          .map((item) => (item.image as NetworkImage).url),
      items.map((item) => item['url']),
    );
    final rendered = tester.widgetList<RawImage>(find.byType(RawImage));
    expect(rendered.map((image) => image.image?.width), [64, 64]);
    expect(rendered.map((image) => image.image?.height), [36, 36]);
    for (final item in items) {
      expect(find.text(item['source'] as String), findsOneWidget);
    }
    expect(tester.takeException(), isNull);
  });
}
