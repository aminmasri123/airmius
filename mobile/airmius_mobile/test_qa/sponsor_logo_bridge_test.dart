import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/screens/sponsor_discovery_detail_screen.dart';
import 'package:airmius/screens/sponsors_center_screen.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter/rendering.dart';
import 'package:flutter_test/flutter_test.dart';

import 'client_bridge.dart';
import 'widget_bridge.dart';

// Allow only the new local brand's media, even if the mirror has older fixtures.
class _BrandTransport implements AirmiusApiTransport {
  _BrandTransport(this.inner, this.id, this.urls);

  final AirmiusApiTransport inner;
  final int id;
  final Set<String> urls;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final result = await inner.send(request);
    if (request.path.endsWith('/public/sponsors')) {
      final json = result.json;
      final brand = (json['data'] as List).singleWhere((s) => s['id'] == id);
      for (final key in ['logo_url', 'logo_light_url', 'logo_dark_url']) {
        expect(urls, contains(brand[key]));
      }
      return AirmiusApiResponse(
        statusCode: result.statusCode,
        body: jsonEncode({
          ...json,
          'data': [brand],
        }),
      );
    }
    if (request.path.endsWith('/ads/active')) {
      for (final key in ['image_url', 'image_light_url', 'image_dark_url']) {
        expect(urls, contains(result.json[key]));
      }
    }
    return result;
  }
}

void main() {
  LocalWidgetBinding();

  testWidgets(
    'Web uploads appear in Flutter sponsor cards, details and live placements',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final session = (await tester.runAsync(openTestAthlete))!;
      final api = session.api;
      final id = session.id!;
      try {
        final directory = (await tester.runAsync(api.publicSponsors))!;
        final sponsor = (directory['data'] as List).singleWhere(
          (s) => s['id'] == id,
        );
        expect(sponsor['name'], Platform.environment['QA_BRIDGE_SPONSOR']);
        final urls = <String>{
          for (final key in ['logo_url', 'logo_light_url', 'logo_dark_url'])
            sponsor[key] as String,
        };
        expect(urls, hasLength(3));
        // Fetch and decode the original PNGs outside Flutter's fake frame clock.
        for (final url in urls) {
          final uri = Uri.parse(url);
          expect(uri.origin, api.baseUrl);
          final picture = (await tester.runAsync(() async {
            final client = HttpClient();
            try {
              final request = await client.getUrl(uri);
              request.followRedirects = false;
              final response = await request.close();
              expect(response.statusCode, 200);
              final bytes = await consolidateHttpClientResponseBytes(response);
              final codec = await ui.instantiateImageCodec(bytes);
              final frame = await codec.getNextFrame();
              codec.dispose();
              return frame.image;
            } finally {
              client.close(force: true);
            }
          }))!;
          expect([picture.width, picture.height], [360, 120]);
          imageCache.putIfAbsent(
            NetworkImage(url),
            () => OneFrameImageStreamCompleter(
              Future.value(ImageInfo(image: picture)),
            ),
          );
        }
        final local = AirmiusApiClient(
          transport: _BrandTransport(api.transport, id, urls),
          baseUrl: api.baseUrl,
          token: api.token,
        );
        for (final dark in [false, true]) {
          final mode = dark ? 'dark' : 'light';
          final key = GlobalKey();
          final runner = await pumpLocalScreen(
            tester,
            local,
            RepaintBoundary(
              key: key,
              child: Theme(
                data: dark ? AirmiusTheme.dark() : AirmiusTheme.light(),
                child: Navigator(
                  onGenerateRoute: (_) => MaterialPageRoute(
                    builder: (_) => const SponsorsCenterScreen(),
                  ),
                ),
              ),
            ),
          );
          await tester.pumpAndSettle();
          final expected = sponsor['logo_${mode}_url'];
          final images = find.byWidgetPredicate(
            (widget) =>
                widget is Image &&
                widget.image == NetworkImage(expected) &&
                widget.fit == BoxFit.contain,
          );
          Future<void> capture(String label) async {
            await tester.pumpAndSettle();
            final boundary =
                key.currentContext!.findRenderObject()!
                    as RenderRepaintBoundary;
            final file = File(
              '${Platform.environment['QA_BRIDGE_DIR']}/logo-$mode-$label.png',
            );
            await tester.runAsync(() async {
              final image = await boundary.toImage();
              final bytes = (await image.toByteData(
                format: ui.ImageByteFormat.png,
              ))!;
              await file.writeAsBytes(bytes.buffer.asUint8List());
              image.dispose();
            });
          }

          expect(images, findsNWidgets(2));
          await tester.ensureVisible(images.first);
          await capture('ad');
          await tester.ensureVisible(images.last);
          await tester.pumpAndSettle();
          await tester.tap(images.last);
          await runner.settle(tester);
          await tester.pumpAndSettle();
          expect(find.byType(SponsorDiscoveryDetailScreen), findsOneWidget);
          expect(images, findsOneWidget);
          await capture('detail');
          await tester.pumpWidget(const SizedBox.shrink());
        }
      } finally {
        await tester.runAsync(api.logout);
      }
    },
  );
}
