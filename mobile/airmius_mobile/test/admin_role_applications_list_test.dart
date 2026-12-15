import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_trainer_applications_screen.dart';
import 'package:airmius/navigation/airmius_deep_link_navigator.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Applications extends AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  bool reviewed = false;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.method == 'PUT') {
      reviewed = true;
      return const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"application":{"id":21,"status":"approved"}}}',
      );
    }
    final last = request.query['page'] == '2' && !reviewed;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'current_page': last ? 2 : 1,
        'last_page': reviewed ? 1 : 2,
        'total': reviewed ? 30 : 31,
        'data': [
          {
            'id': last ? 21 : 44,
            'user': {'name': last ? 'Müller Alt' : 'Müller Neu'},
            'status': 'pending',
            'application_data': [],
          },
        ],
      }),
    );
  }
}

void main() {
  test('specific and legacy sponsor links keep the right review queue', () {
    for (final id in [21, null]) {
      final path =
          'airmius://admin/sponsor-applications${id == null ? '' : '?application_id=$id'}';
      final target = AirmiusDeepLinkNavigator.resolve(path);
      final screen =
          AirmiusDeepLinkNavigator.screenFor(target)
              as AdminTrainerApplicationsScreen;
      expect(target.requiresAuth, isTrue);
      expect(screen.sponsor, isTrue);
      expect(screen.applicationId, id);
    }
  });

  testWidgets(
    'application review refetches a filtered final page and handles empty detail arrays',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final api = _Applications();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: api,
        tokenStore: AirmiusMemoryTokenStore(),
      );
      addTearDown(services.authState.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.en,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: const MaterialApp(
              home: AdminTrainerApplicationsScreen(sponsor: true),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder f) async {
        await tester.ensureVisible(f);
        await tester.pumpAndSettle();
        await tester.tap(f);
        await tester.pumpAndSettle();
      }

      await tester.enterText(
        find.byKey(const ValueKey('application-search')),
        ' Müller ',
      );
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      await tap(find.byType(DropdownButtonFormField<String>));
      await tap(find.text('Under review').last);
      await tap(find.byIcon(Icons.chevron_right));
      expect(api.requests.last.query, {
        'query': 'Müller',
        'page': '2',
        'status': 'pending',
      });
      await tap(find.text('Müller Alt'));
      await tap(find.byIcon(Icons.check));
      await tap(find.widgetWithText(FilledButton, 'Save'));
      expect(
        api.requests.where((r) => r.method == 'PUT').single.path,
        '/api/v1/admin/sponsor-applications/21/approve',
      );
      expect(api.requests.last.method, 'GET');
      expect(find.text('Müller Alt'), findsNothing);
      expect(find.text('Müller Neu'), findsOneWidget);
      expect(find.byIcon(Icons.chevron_right), findsNothing);
      await tap(find.byKey(const ValueKey('application-reset')));
      expect(api.requests.last.query, {'page': '1'});
      expect(tester.takeException(), isNull);
    },
  );
}
