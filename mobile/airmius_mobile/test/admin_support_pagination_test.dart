import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_support_ticket_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _InboxPages extends AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  bool lostClubAccess = false;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (lostClubAccess && request.query.containsKey('club_id')) {
      return AirmiusApiResponse(
        statusCode: 403,
        body: jsonEncode({'message': 'Forbidden'}),
      );
    }
    final page = int.parse(request.query['page'] ?? '1');
    final filtered = request.query['status'] != null;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'pagination': {'current_page': page, 'last_page': filtered ? 1 : 2},
          'inbox_copy': {
            'general': 'General support inbox for my selected clubs',
          },
          'tenants': [
            {'club_id': 42, 'club_name': 'Second club'},
          ],
          'tickets': filtered
              ? []
              : [
                  {
                    'id': page,
                    'subject': 'Case $page',
                    'message': 'Example',
                    'priority': 'normal',
                    'status': 'open',
                    'category': 'technical',
                    'can_edit': true,
                  },
                ],
        },
      }),
    );
  }
}

void main() {
  testWidgets(
    'admin support reaches the next page and filters open tickets from page one',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final transport = _InboxPages();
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
            child: const MaterialApp(home: AdminSupportTicketScreen()),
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

      await tap(find.byTooltip('Next page'));
      expect(find.text('Case 2'), findsOneWidget);
      expect(transport.requests.last.query, {
        'inbox': 'general',
        'page': '2',
        'per_page': '25',
        'tenant_page': '1',
        'tenant_per_page': '25',
      });
      await tap(find.widgetWithText(ChoiceChip, 'Open'));
      expect(transport.requests.last.query, {
        'inbox': 'general',
        'page': '1',
        'per_page': '25',
        'tenant_page': '1',
        'tenant_per_page': '25',
        'status': 'open',
      });
      expect(find.byTooltip('Next page'), findsNothing);
      await tap(find.widgetWithText(ChoiceChip, 'All'));
      expect(find.text('Case 1'), findsOneWidget);
      await tap(find.widgetWithText(ChoiceChip, 'Open'));
      const search = ValueKey('support-search');
      await tester.enterText(find.byKey(search), '  Rückfrage #8  ');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      for (final (name, value) in [
        ('priority', 'Normal'),
        ('category', 'Technical'),
        ('club', 'Second club'),
      ]) {
        await tap(find.byKey(ValueKey('support-$name')));
        await tap(find.text(value).last);
      }
      await tap(find.widgetWithText(FilterChip, 'Overdue'));
      expect(transport.requests.last.query, {
        'inbox': 'general',
        'page': '1',
        'per_page': '25',
        'tenant_page': '1',
        'tenant_per_page': '25',
        'query': 'Rückfrage #8',
        'status': 'open',
        'priority': 'normal',
        'category': 'technical',
        'club_id': '42',
        'overdue': '1',
      });
      await tap(find.byKey(const ValueKey('support-reset')));
      expect(transport.requests.last.query, {
        'inbox': 'general',
        'page': '1',
        'per_page': '25',
        'tenant_page': '1',
        'tenant_per_page': '25',
      });
      expect(
        tester.widget<TextField>(find.byKey(search)).controller!.text,
        isEmpty,
      );
      expect(find.text('Case 1'), findsOneWidget);
      await tap(find.byIcon(Icons.edit_outlined));
      final dialog = find.byType(AlertDialog);
      final note = find.descendant(
        of: dialog,
        matching: find.byType(TextField),
      );
      tester.view.viewInsets = const FakeViewPadding(bottom: 230);
      addTearDown(tester.view.resetViewInsets);
      await tester.enterText(note, 'Do not save');
      await tester.pumpAndSettle();
      tester.view.resetViewInsets();
      await tester.binding.setSurfaceSize(const Size(640, 320));
      await tester.pumpAndSettle();
      await tap(find.descendant(of: dialog, matching: find.text('Cancel')));
      await tester.binding.setSurfaceSize(const Size(320, 640));
      await tester.pumpAndSettle();
      await tap(find.byIcon(Icons.edit_outlined));
      expect(tester.widget<TextField>(note).controller!.text, isEmpty);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(
        transport.requests.every((request) => request.method == 'GET'),
        isTrue,
      );
      await tap(find.byIcon(Icons.edit_outlined));
      await tester.enterText(note, '  Rücksprache ⚽  ');
      await tap(find.descendant(of: dialog, matching: find.text('Save')));
      expect(
        transport.requests
            .singleWhere((request) => request.method == 'PATCH')
            .body,
        {'admin_note': 'Rücksprache ⚽'},
      );
      await tap(find.byKey(const ValueKey('support-club')));
      await tap(find.text('Second club').last);
      transport.lostClubAccess = true;
      await tap(find.byIcon(Icons.refresh_outlined));
      expect(find.text('Case 1'), findsNothing);
      expect(find.byKey(search), findsNothing);
      await tap(find.byKey(const ValueKey('support-reset')));
      expect(transport.requests.last.query.containsKey('club_id'), isFalse);
      expect(find.text('Case 1'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
