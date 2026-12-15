import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_clubs_screen.dart';
import 'package:airmius/screens/admin_club_verification_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ClubsTransport implements AirmiusApiTransport {
  final lists = <Map<String, String>>[];
  final details = <Map<String, String>>[];
  final reviews = <Map<String, String>>[];
  bool billing = true;
  bool allowed = true;
  bool changed = false;
  int? document;

  AirmiusApiResponse ok(Object data) =>
      AirmiusApiResponse(statusCode: 200, body: jsonEncode({'data': data}));
  static const denied = AirmiusApiResponse(
    statusCode: 403,
    body: '{"message":"Kein Zugriff"}',
  );
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final q = Map<String, String>.of(request.query);
    expect(request.method, 'GET');
    if (request.path == '/api/v1/me') {
      return ok({
        'id': 1,
        'name': 'QA',
        'email': 'qa@airmius.test',
        'permissions': ['system.manage', 'subscriptions.manage'],
      });
    }
    if (!allowed) return denied;
    final club = {
      'id': 7,
      'name': 'Verein 26',
      'verification_status': 'pending_verification',
      'registry_number': 'REG-26',
      'verification_notes': 'Nachweis 26',
      'users_count': 26,
      'teams_count': 26,
    };
    if (request.path == '/api/v1/admin/clubs') {
      lists.add(q);
      final page = changed ? 1 : int.parse(q['page']!);
      return ok({
        'clubs': {
          'data': [
            page == 2 ? club : {...club, 'id': 5, 'name': 'Verein 01'},
          ],
          'current_page': page,
          'last_page': changed ? 1 : 2,
        },
      });
    }
    if (request.path == '/api/v1/admin/platform') {
      reviews.add(q);
      return ok({
        'clubs': [club],
        'clubs_meta': {'current_page': 1, 'last_page': 1, 'total': 1},
        'summary': {},
        'users': [],
        'moderation': {},
        'sports': [],
      });
    }
    if (request.path == '/api/v1/admin/backoffice') {
      document = int.parse(q['document_id']!);
      expect(q['document_type'], 'subscription');
      billing = false;
      return denied;
    }
    expect(request.path, '/api/v1/admin/clubs/7');
    details.add(q);
    Map page(String key, Map row) => {
      'current_page': int.parse(q[key] ?? '1'),
      'last_page': 2,
      'data': [row],
    };
    return ok({
      'club': club,
      'fields': {'name': 'Vereinsname'},
      'history': [],
      'canManageSubscription': billing,
      'canManageRoles': false,
      'plans': [],
      'subscription': null,
      'members': page('page', {
        'name': q['page'] == '2' ? 'Member 26' : 'Member 01',
        'role': 'member',
        'email': 'qa@airmius.test',
      }),
      'teams': page('teams_page', {
        'name': q['teams_page'] == '2' ? 'Team 26' : 'Team 01',
        'sport_type': 'tennis',
      }),
      'invoices': billing
          ? page('invoices_page', {
              'id': q['invoices_page'] == '2' ? 26 : 1,
              'number': q['invoices_page'] == '2' ? 'SUB-26' : 'SUB-01',
              'amount_cents': 500,
              'currency': 'EUR',
              'status': 'open',
            })
          : null,
    });
  }
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen,
  _ClubsTransport transport, {
  String origin = 'https://example.test',
}) async {
  tester.view.physicalSize = const Size(320, 900);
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
        name: 'QA',
        email: 'editor@example.test',
        role: 'member',
        permissions: ['system.manage', 'subscriptions.manage'],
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

Future<void> _tap(WidgetTester tester, Finder target) async {
  await tester.pumpAndSettle();
  await tester.ensureVisible(target);
  await tester.pumpAndSettle();
  await tester.tap(target);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T33-21 move each club list independently, deny PDF and clear all data on revocation',
    (tester) async {
      final api = _ClubsTransport();
      await _pump(
        tester,
        const AdminClubsScreen(verification: 'pending_verification'),
        api,
      );
      await tester.enterText(find.byType(TextField), ' München ');
      await tester.testTextInput.receiveAction(TextInputAction.done);
      await tester.pumpAndSettle();
      await _tap(tester, find.byIcon(Icons.chevron_right).last);
      await _tap(tester, find.text('Verein 26 →'));
      for (final (label, page) in [
        ('Mitglieder & Rollen', 'page'),
        ('Teams', 'teams_page'),
        ('Abo & Abrechnung', 'invoices_page'),
      ]) {
        await _tap(tester, find.text(label));
        await _tap(tester, find.byKey(ValueKey('club-$page-next')));
      }
      expect(api.details.last, {
        'page': '2',
        'teams_page': '2',
        'invoices_page': '2',
      });
      expect(find.text('SUB-26'), findsOneWidget);
      await _tap(tester, find.byKey(const ValueKey('club-invoice-26')));
      expect(api.document, 26);
      expect(find.text('SUB-26'), findsNothing);
      await _tap(tester, find.text('Teams'));
      expect(find.text('Team 26'), findsOneWidget);
      await _tap(tester, find.text('Mitglieder & Rollen'));
      expect(find.text('Member 26'), findsOneWidget);
      api.allowed = false;
      await _tap(tester, find.byIcon(Icons.refresh));
      expect(find.text('Kein Zugriff'), findsOneWidget);
      expect(find.text('Member 26'), findsNothing);
      expect(find.text('Verein 26'), findsNothing);
      api.allowed = true;
      api.changed = true;
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(api.lists.last, {
        'page': '2',
        'query': 'München',
        'verification': 'pending_verification',
      });
      expect(find.text('1 / 1'), findsOneWidget);
      expect(find.text('Verein 01 →'), findsOneWidget);
    },
  );
  testWidgets(
    'T33-21 verification displays registry number and note, then refreshes on return',
    (tester) async {
      final api = _ClubsTransport();
      await _pump(tester, const AdminClubVerificationScreen(), api);
      final field = find.byKey(const ValueKey('clubs-search'));
      await tester.ensureVisible(field);
      await tester.enterText(field, 'REG-26');
      await tester.testTextInput.receiveAction(TextInputAction.search);
      await tester.pumpAndSettle();
      expect(find.textContaining('Registernummer: REG-26'), findsOneWidget);
      expect(find.text('Nachweis 26'), findsOneWidget);
      await _tap(tester, find.text('Verein verwalten'));
      final count = api.reviews.length;
      await tester.pageBack();
      await tester.pumpAndSettle();
      expect(api.reviews.length, count + 1);
      expect(api.reviews.last['clubs_q'], 'REG-26');
    },
  );
}
