import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/screens/commerce_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'widget_bridge.dart';

Future<AirmiusApiClient> _signIn(String suffix) async {
  final state = Platform.environment['QA_BRIDGE_DIR']!;
  final base = Platform.environment['QA_BRIDGE_URL']!;
  expect(base, anyOf('http://127.0.0.1:45194', 'http://127.0.0.1:43211'));
  expect(suffix, matches(r'^[a-f0-9]{10}$'));
  final local = HttpClient()..findProxy = (_) => 'DIRECT';
  try {
    final request = await local.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    if (base.endsWith(':45194')) {
      expect(response.headers.value('x-airmius-qa-suite'), 'market');
    }
    await response.drain<void>();
  } finally {
    local.close(force: true);
  }
  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final transport = AirmiusHttpTransport(baseUrl: base);
  final client = AirmiusApiClient(baseUrl: base, transport: transport);
  final login = await client.login(
    email: 'market-seller-$suffix@airmius.test',
    password: credentials['password'],
  );
  return AirmiusApiClient(
    baseUrl: base,
    transport: transport,
    token: login['data']['token'] as String,
  );
}

void main() {
  LocalWidgetBinding();
  testWidgets(
    'Web-Import über 100 Angebote auf dem echten Verkäuferkonto durchblättern',
    (tester) async {
      final state = Platform.environment['QA_BRIDGE_DIR']!;
      final data = jsonDecode(
        File('$state/products-handoff.json').readAsStringSync(),
      );
      tester.view.physicalSize = const Size(320, 640);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final owner = (await tester.runAsync(() => _signIn(data['suffix'])))!;
      try {
        final ui = await pumpLocalScreen(
          tester,
          owner,
          const CommerceCenterScreen(initialSection: 'products'),
        );
        final last = ((data['total'] as int) / 20).ceil();
        expect(last, greaterThan(5));
        final pages = <String>[];
        final sizes = <int>[];
        final durations = <int>[];
        ui.dropReply = (request, response) {
          expect(request.method, 'GET');
          expect(request.path, '/api/v1/commerce/seller');
          expect(request.query['products_per_page'], '20');
          pages.add(request.query['products_page']!);
          sizes.add(utf8.encode(response.body).length);
          return false;
        };
        Future<void> reveal(String title) async {
          await tester.scrollUntilVisible(
            find.text(title),
            200,
            scrollable: find.byType(Scrollable).first,
          );
          await tester.pumpAndSettle();
        }

        Future<void> change(IconData direction) async {
          final icon = find.byIcon(direction).first;
          await Scrollable.ensureVisible(tester.element(icon), alignment: 0.5);
          await tester.pumpAndSettle();
          final timer = Stopwatch()..start();
          await tester.tap(icon);
          await ui.settle(tester);
          durations.add(timer.elapsedMilliseconds);
        }

        for (var n = 1; n < last; n++) {
          await reveal('Satz ${100 - (n - 1) * 20} ${data['suffix']}');
          expect(find.text('$n / $last'), findsWidgets);
          await change(Icons.arrow_forward);
        }
        await reveal(data['digital']);
        expect(find.text(data['title']), findsOneWidget);
        expect(find.text(data['oldest']), findsOneWidget);
        expect(find.text('$last / $last'), findsWidgets);
        await change(Icons.arrow_back);
        await reveal('Satz 20 ${data['suffix']}');
        expect(pages, [for (var n = 2; n <= last; n++) '$n', '${last - 1}']);
        expect(tester.takeException(), isNull);
        debugPrint(
          'Seller pages $pages, bytes $sizes, tap to settle in ms $durations',
        );
      } finally {
        await tester.runAsync(owner.logout);
      }
    },
  );
}
