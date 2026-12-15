import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_commerce_locations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _LocationTransport implements AirmiusApiTransport {
  final reads = <Map<String, String>>[];
  final writes = <AirmiusApiRequest>[];
  bool denied = false;
  bool invalid = false;
  bool conflict = false;

  AirmiusApiResponse _ok(Object data) =>
      AirmiusApiResponse(statusCode: 200, body: jsonEncode({'data': data}));

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me') {
      return _ok({
        'id': 1,
        'name': 'QA',
        'email': 'qa@airmius.test',
        'permissions': ['subscriptions.manage'],
      });
    }
    if (denied) return const AirmiusApiResponse(statusCode: 403, body: '{}');
    if (request.method != 'GET') {
      writes.add(request);
      if (conflict) {
        return AirmiusApiResponse(
          statusCode: 403,
          body: jsonEncode({'message': 'Kontozuordnung prüfen'}),
        );
      }
      if (invalid) {
        return AirmiusApiResponse(
          statusCode: 422,
          body: jsonEncode({
            'errors': {
              'name': ['Name ungültig'],
            },
          }),
        );
      }
      return _ok({});
    }
    expect(request.path, '/api/v1/admin/commerce/locations');
    final q = request.query;
    reads.add(q);
    final page = int.parse(q['page']!);
    final search = q['q'];
    final empty = search == 'nichts';
    final last = search == null ? 6 : 1;
    final warehouse = q['section'] == 'warehouses';
    final name = (search ?? (page == 6 ? 'München 🏀' : 'Depot $page'));
    return _ok({
      'pagination': {
        'current_page': page,
        'total': empty
            ? 0
            : last == 1
            ? 1
            : 101,
        'last_page': last,
      },
      if (!warehouse)
        'profile': {
          'display_name': 'Shop QA',
          'provider_type': 'business',
          'legal_country': 'DE',
          'show_public_address': false,
          'status': 'active',
        },
      'items': [
        if (!empty)
          {
            'id': page,
            'name': name,
            'city': 'Köln',
            if (warehouse) ...{
              'country_code': 'DE',
              'active_inventories_count': 2,
              'inventories_count': 3,
            } else ...{
              'country': 'DE',
              'type': 'pickup',
              'opening_hours': 'Mo 10–16',
              'pickup_enabled': true,
              'is_public': false,
              'returns_enabled': false,
            },
          },
      ],
    });
  }
}

Future<void> _pump(
  WidgetTester tester,
  Widget screen,
  _LocationTransport transport, {
  String origin = 'https://example.test',
  AirmiusLanguage language = AirmiusLanguage.de,
  double width = 320,
}) async {
  tester.view.physicalSize = Size(width, 640);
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
        permissions: ['subscriptions.manage'],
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
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: MaterialApp(
          home: Directionality(
            textDirection: language.isRtl
                ? TextDirection.rtl
                : TextDirection.ltr,
            child: screen,
          ),
        ),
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
    'T33-21 warehouse counts, last page, Unicode search and loss of permission at 320 px',
    (tester) async {
      final api = _LocationTransport();
      await _pump(
        tester,
        const AdminCommerceLocationsScreen(warehouses: true),
        api,
      );
      expect(api.reads.last['section'], 'warehouses');
      expect(find.text('Aktive Bestände · 2 / 3'), findsOneWidget);
      expect(find.text('Bearbeiten'), findsNothing);
      for (var i = 1; i < 6; i++) {
        await _tap(tester, find.byTooltip('Nächste Seite'));
      }
      expect(find.text('München 🏀'), findsOneWidget);
      expect(find.text('6 / 6 · 101'), findsOneWidget);
      await tester.enterText(find.byType(TextField), ' München 🏀 ');
      await _tap(tester, find.byTooltip('Suchen'));
      expect(api.reads.last, {
        'section': 'warehouses',
        'q': 'München 🏀',
        'page': '1',
      });
      await tester.enterText(find.byType(TextField), 'nichts');
      await _tap(tester, find.byTooltip('Suchen'));
      expect(find.text('Keine Treffer'), findsOneWidget);
      await _tap(tester, find.text('Zurücksetzen'));
      expect(find.text('Depot 1'), findsOneWidget);
      api.denied = true;
      await _tap(tester, find.byTooltip('Neu laden'));
      expect(find.text('Kein Zugriff'), findsOneWidget);
      expect(find.text('Depot 1'), findsNothing);
      expect(api.writes, isEmpty);
    },
  );

  testWidgets(
    'T33-21 own seller profile, late location, invalid response, correction, cancel and delete',
    (tester) async {
      final api = _LocationTransport();
      await _pump(
        tester,
        const AdminCommerceLocationsScreen(warehouses: false),
        api,
      );
      expect(api.reads.last['section'], 'provider');
      await _tap(tester, find.text('Anbieterprofil'));
      await tester.enterText(
        find.byKey(const ValueKey('commerce-display_name')),
        'Köln 🏀',
      );
      await _tap(tester, find.text('Telefon veröffentlichen'));
      await _tap(tester, find.text('Speichern'));
      expect(
        api.writes.single.path,
        '/api/v1/commerce/seller/provider-profile',
      );
      expect(api.writes.single.body!['display_name'], 'Köln 🏀');
      expect(api.writes.single.body!['show_phone'], true);
      expect(api.writes.single.body!.containsKey('status'), false);
      await _tap(tester, find.text('Standort hinzufügen'));
      await tester.enterText(
        find.byKey(const ValueKey('commerce-name')),
        'Süd 🏀',
      );
      await _tap(tester, find.text('Öffentlich'));
      api.invalid = true;
      await _tap(tester, find.text('Speichern'));
      expect(find.text('Name ungültig'), findsOneWidget);
      expect(find.text('Süd 🏀'), findsOneWidget);
      api.invalid = false;
      await _tap(tester, find.text('Speichern'));
      expect(
        api.writes.last.path,
        '/api/v1/commerce/seller/provider-locations',
      );
      expect(api.writes.last.method, 'POST');
      expect(api.writes.last.body!['is_public'], false);
      expect(api.reads.last['q'], 'Süd 🏀');
      await _tap(tester, find.text('Zurücksetzen'));
      for (var i = 1; i < 6; i++) {
        await _tap(tester, find.byTooltip('Nächste Seite'));
      }
      await _tap(tester, find.text('Bearbeiten'));
      await tester.enterText(
        find.byKey(const ValueKey('commerce-name')),
        'West',
      );
      await _tap(tester, find.text('Rückgabe'));
      await _tap(tester, find.text('Speichern'));
      expect(
        api.writes.last.path,
        '/api/v1/commerce/seller/provider-locations/6',
      );
      expect(api.writes.last.method, 'PUT');
      expect(api.writes.last.body!['returns_enabled'], true);
      expect(api.writes.last.body!['opening_hours'], 'Mo 10–16');
      expect(api.reads.last['page'], '6');
      await _tap(tester, find.text('Bearbeiten'));
      await _tap(tester, find.text('Abbrechen'));
      await _tap(tester, find.text('Löschen'));
      await _tap(tester, find.text('Abbrechen'));
      expect(api.writes.length, 4);
      await _tap(tester, find.text('Löschen'));
      await _tap(tester, find.text('Löschen').last);
      expect(api.writes.last.method, 'DELETE');
      expect(
        api.writes.last.path,
        '/api/v1/commerce/seller/provider-locations/6',
      );
      expect(api.writes.length, 5);
    },
  );

  testWidgets(
    'T33-21 blocked personal profile displays the account hint and clears seller details',
    (tester) async {
      final api = _LocationTransport()..conflict = true;
      await _pump(
        tester,
        const AdminCommerceLocationsScreen(warehouses: false),
        api,
      );
      await _tap(tester, find.text('Anbieterprofil'));
      await _tap(tester, find.text('Speichern'));
      expect(find.text('Kontozuordnung prüfen'), findsOneWidget);
      expect(find.text('Shop QA'), findsNothing);
      expect(find.text('Speichern'), findsNothing);
      expect(api.writes.length, 1);
    },
  );

  for (final (language, width, add, save) in [
    (AirmiusLanguage.en, 1024.0, 'Add location', 'Save'),
    (AirmiusLanguage.fr, 768.0, 'Ajouter un site', 'Enregistrer'),
    (AirmiusLanguage.ar, 320.0, 'إضافة موقع', 'حفظ'),
  ]) {
    testWidgets(
      'T33-21 location form and system back at $width px in ${language.name}',
      (tester) async {
        final api = _LocationTransport();
        await _pump(
          tester,
          const AdminCommerceLocationsScreen(warehouses: false),
          api,
          language: language,
          width: width,
        );
        await _tap(tester, find.text(add));
        expect(find.text(save), findsOneWidget);
        await tester.enterText(
          find.byKey(const ValueKey('commerce-name')),
          'متجر',
        );
        await tester.binding.handlePopRoute();
        await tester.pumpAndSettle();
        expect(find.text('Shop QA'), findsOneWidget);
        expect(find.text('متجر'), findsNothing);
        expect(api.writes, isEmpty);
      },
    );
  }
}
