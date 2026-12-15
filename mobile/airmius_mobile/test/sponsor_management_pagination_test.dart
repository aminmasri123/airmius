import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/sponsor_management_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Partners extends AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    final params = request.query;
    final page = int.parse(params['page'] ?? '1');
    final partnerships = int.parse(params['partnerships_page'] ?? '1');
    final clubs = int.parse(params['clubs_page'] ?? '1');
    final isFiltered = params['q'] != null;
    final clubPicker = params['club_picker'] == '1';
    const assigned = {'id': 101, 'name': 'Assigned club'};
    Map<String, int> meta(int page, int count) => {
      'current_page': page,
      'last_page': (count / 25).ceil(),
      'total': count,
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'pagination': {
          'sponsors': meta(page, isFiltered ? 1 : 501),
          'partnership_requests': meta(partnerships, 101),
          'clubs': meta(clubs, 101),
        },
        'data': [
          {
            'id': 9,
            'name': isFiltered ? 'Older sponsor' : 'Partner $page',
            'scope': 'club',
            'club': assigned,
            'club_id': 101,
            'can_edit': true,
            'can_delete': false,
          },
        ],
        'clubs': [
          {'id': clubs, 'name': 'Option $clubs', 'can_edit_sponsors': true},
          {'id': 77, 'name': 'Delete only', 'can_edit_sponsors': false},
        ],
        if (!clubPicker)
          'partnership_requests': [
            {
              'id': 12,
              'sponsor': {'name': 'Offer $partnerships'},
              'club': assigned,
              'package_code': 'Silver',
              'can_respond': false,
            },
          ],
        'stats': {'total': 501, 'club': 1, 'platform': 500},
        'can': {'create': true, 'create_global': false},
      }),
    );
  }
}

void main() {
  testWidgets(
    'sponsor management pages keep independent filters and selected club',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final transport = _Partners();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: transport,
        tokenStore: AirmiusMemoryTokenStore(),
      );
      addTearDown(services.authState.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.en,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: const MaterialApp(home: SponsorManagementScreen()),
          ),
        ),
      );
      await tester.pumpAndSettle();
      Future<void> tap(Finder item) async {
        await tester.ensureVisible(item);
        await tester.pumpAndSettle();
        await tester.tap(item);
        await tester.pumpAndSettle();
      }

      Finder inList(String name, Finder item) =>
          find.descendant(of: find.byKey(ValueKey(name)), matching: item);
      for (int page = 2; page <= 5; page++) {
        await tap(inList('partnership-search', find.byTooltip('Next page')));
      }
      expect(transport.requests.last.query['partnerships_page'], '5');
      await tap(find.textContaining('Offer 5'));
      expect(find.text('Silver'), findsOneWidget);
      expect(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.byType(FilledButton),
        ),
        findsNothing,
      );
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      for (int page = 2; page <= 21; page++) {
        await tap(inList('sponsor-search', find.byTooltip('Next page')));
      }
      expect(transport.requests.last.query, {
        'page': '21',
        'partnerships_page': '5',
      });
      final search = inList('sponsor-search', find.byType(TextFormField));
      await tester.ensureVisible(search);
      await tester.enterText(search, ' Older ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(transport.requests.last.query, {
        'page': '1',
        'partnerships_page': '5',
        'q': 'Older',
      });
      expect(find.text('Older sponsor'), findsOneWidget);
      await tap(find.byIcon(Icons.edit_outlined));
      expect(find.text('Assigned club'), findsOneWidget);
      await tap(find.byKey(const ValueKey('sponsor-club-picker')));
      for (int page = 2; page <= 5; page++) {
        await tap(inList('club-search', find.byTooltip('Next page')));
      }
      expect(transport.requests.last.query, {
        'clubs_page': '5',
        'club_picker': '1',
      });
      expect(find.text('Delete only'), findsNothing);
      await tap(find.text('Option 5'));
      expect(find.text('Option 5'), findsOneWidget);
      await tap(find.byIcon(Icons.save_outlined));
      final saved = transport.requests.singleWhere(
        (request) => request.method == 'PUT',
      );
      expect(saved.path, '/api/v1/sponsor-management/9');
      expect(saved.body?['club_id'], 5);
      expect(saved.body?['name'], 'Older sponsor');
      expect(transport.requests.last.query['q'], 'Older');
      expect(tester.takeException(), isNull);
    },
  );
}
