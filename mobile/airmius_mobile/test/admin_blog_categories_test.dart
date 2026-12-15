import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/editorial_management_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _EditorialTransport implements AirmiusApiTransport {
  final changes = <AirmiusJson>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final Object body;
    if (request.path == '/api/v1/me') {
      body = {
        'data': {
          'id': 1,
          'name': 'QA',
          'email': 'qa@airmius.test',
          'permissions': ['blog.manage'],
        },
      };
    } else if (request.method == 'PUT') {
      expect(request.path, '/api/v1/editorial/categories/41');
      changes.add(Map<String, dynamic>.from(request.body as Map));
      body = {
        'data': {'id': 41, ...changes.single},
      };
    } else {
      expect(request.path, '/api/v1/editorial/posts');
      body = {
        'data': [],
        'categories': [
          for (var id = 1; id <= 41; id++)
            {
              'id': id,
              'name': 'QA $id',
              'slug': 'qa-$id',
              'is_active': true,
              'sort_order': id,
              'description': 'Archiv',
            },
        ],
        'can': {'manage_categories': true},
        'meta': {'current_page': 1, 'last_page': 1, 'total': 0},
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
  tester.view.physicalSize = const Size(320, 640);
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
  testWidgets(
    'T33-21 edit a late category within web limits on a narrow phone',
    (tester) async {
      final api = _EditorialTransport();
      await _pump(tester, const EditorialManagementScreen(), api);
      Finder key(String id) => find.byKey(ValueKey(id));
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await tester.pumpAndSettle();
      }

      await tap(find.byIcon(Icons.category_outlined).first);
      await tap(key('category-next'));
      await tap(key('category-next'));
      expect(find.text('3 / 3'), findsOneWidget);
      await tap(key('edit-category-41'));
      await tester.enterText(key('category-slug'), 'BAD SLUG');
      await tester.enterText(key('category-order'), '1000000');
      await tap(find.text('Speichern').last);
      expect(api.changes, isEmpty);
      await tester.enterText(key('category-slug'), 'z' * 140);
      await tester.enterText(key('category-order'), '999999');
      await tap(key('category-active'));
      await tap(find.text('Speichern').last);
      expect(api.changes.single, containsPair('slug', 'z' * 140));
      expect(api.changes.single, containsPair('sort_order', 999999));
      expect(api.changes.single, containsPair('is_active', false));
      expect(api.changes.single, containsPair('description', 'Archiv'));
      expect(find.textContaining('Inaktiv'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
