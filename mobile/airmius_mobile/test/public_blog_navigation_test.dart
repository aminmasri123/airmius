import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/guest_blog_content_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Blog implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final page = int.parse(request.query['page']!);
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [
          {'slug': 'training-$page', 'title': 'Training $page'},
        ],
        'categories': [
          {'name': 'Laufen', 'slug': 'lauf'},
        ],
        'meta': {'current_page': page, 'last_page': 2, 'total': 2},
      }),
    );
  }
}

void main() {
  testWidgets(
    'T40-01 public blog pages preserve submitted filters and new searches start on page one',
    (tester) async {
      final transport = _Blog();
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: AirmiusServiceContainer(
              environment: const AirmiusAppEnvironment(
                apiBaseUrl: 'https://example.test',
                enableOfflineQueue: false,
              ),
              transport: transport,
            ),
            child: const MaterialApp(home: GuestBlogContentScreen()),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(String label) async {
        await tester.ensureVisible(find.text(label));
        await tester.tap(find.text(label));
        await tester.pumpAndSettle();
      }

      await tester.enterText(find.byType(TextField), 'Training');
      await tap('Laufen');
      await tap('Weiter');
      expect(transport.requests.last.query, {
        'q': 'Training',
        'page': '2',
        'category': 'lauf',
      });
      expect(find.text('Training 2'), findsOneWidget);
      expect(find.text('Training 1'), findsNothing);
      await tap('Zurück');
      expect(find.text('Training 1'), findsOneWidget);
      await tap('Weiter');
      await tester.enterText(find.byType(TextField), 'Dauerlauf');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query, {
        'q': 'Dauerlauf',
        'page': '1',
        'category': 'lauf',
      });
      expect(find.text('Training 1'), findsOneWidget);
    },
  );
}
