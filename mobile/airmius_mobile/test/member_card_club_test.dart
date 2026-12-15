import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/member_card_screen.dart';
import 'package:airmius/widgets/airmius_widgets.dart';

Future<void> openCard(
  WidgetTester tester,
  AirmiusLanguage language, {
  required AirmiusApiTransport transport,
  String? initialVerifyToken,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final container = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          locale: language.locale,
          supportedLocales: AirmiusLanguage.values.map((value) => value.locale),
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(
              context,
            ).copyWith(textScaler: TextScaler.linear(2)),
            child: child!,
          ),
          home: MemberCardScreen(
            initialClubId: 7,
            initialVerifyToken: initialVerifyToken,
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  if (initialVerifyToken == null) {
    await tester.drag(find.byType(ListView), const Offset(0, -600));
    await tester.pumpAndSettle();
  }
}

void main() {
  const qr = ValueKey('memberCardQr');
  for (final expiry in ['2000-01-01T00:00:00Z', 'invalid']) {
    testWidgets('member card hides unusable token $expiry', (tester) async {
      final transport = _CardTransport(expiry: expiry);
      await openCard(tester, AirmiusLanguage.de, transport: transport);
      expect(find.text('Mira'), findsOneWidget);
      expect(find.byKey(qr), findsNothing);
      expect(find.text('secret-code'), findsNothing);
      final copy = tester
          .widgetList<AirmiusButton>(find.byType(AirmiusButton))
          .singleWhere((button) => button.icon == Icons.copy_outlined);
      expect(copy.onPressed, isNull);
    });
  }
  testWidgets('manual replacement invalidates earlier codes', (tester) async {
    final transport = _CardTransport(
      expiry: DateTime.now()
          .toUtc()
          .add(const Duration(minutes: 5))
          .toIso8601String(),
    );
    await openCard(tester, AirmiusLanguage.de, transport: transport);
    final button = tester
        .widgetList<AirmiusButton>(find.byType(AirmiusButton))
        .singleWhere(
          (button) =>
              button.icon == Icons.refresh_outlined &&
              button.label == 'Code erneuern',
        );
    button.onPressed!();
    await tester.pumpAndSettle();
    expect(transport.rotation, {'revoke_previous': true});
  });
  for (final status in [401, 403, 404]) {
    testWidgets('member card disappears after rotation returns $status', (
      tester,
    ) async {
      final transport = _CardTransport(
        expiry: DateTime.now()
            .toUtc()
            .add(const Duration(seconds: 25))
            .toIso8601String(),
        status: status,
      );
      await openCard(tester, AirmiusLanguage.de, transport: transport);
      expect(find.byKey(qr), findsOneWidget);
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(transport.paths.last, endsWith('/7/member-card/rotate'));
      expect(transport.rotation, {'revoke_previous': false});
      expect(find.byKey(qr), findsNothing);
      expect(find.text('Mira'), findsNothing);
      expect(find.text('secret-code'), findsNothing);
    });
  }
  testWidgets('missing club on narrow RTL screen never loads another card', (
    tester,
  ) async {
    final transport = _CardTransport();
    await openCard(
      tester,
      AirmiusLanguage.ar,
      transport: transport,
      initialVerifyToken: 'foreign-code',
    );
    expect(transport.paths, hasLength(1));
    expect(find.byType(DropdownButtonFormField<int>), findsOneWidget);
    expect(tester.takeException(), isNull);
  });
  const clubs = <Map<String, dynamic>>[
    {'id': 12, 'can_verify_member_cards': true},
    {'id': '14', 'is_member': true},
  ];

  test('only an unscoped card entry defaults to the first club', () {
    expect(selectCardClub(clubs, null), same(clubs.first));
    expect(selectCardClub(clubs, 14), same(clubs.last));
    expect(selectCardClub(clubs, 12), same(clubs.first));
  });

  test('a missing club never falls back to another verifier', () {
    expect(selectCardClub(clubs, 13), isNull);
    expect(selectCardClub([], null), isNull);
    expect(selectCardClub([], 12), isNull);
  });
}

class _CardTransport implements AirmiusApiTransport {
  _CardTransport({this.expiry, this.status = 503});
  final String? expiry;
  final int status;
  final paths = <String>[];
  Object? rotation;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    if (request.path.endsWith('/rotate')) {
      rotation = request.body;
      return AirmiusApiResponse(
        statusCode: status,
        body: '{"message":"Denied"}',
      );
    }
    if (request.path.endsWith('/7/member-card')) {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {
            'club': {'id': 7, 'name': 'East'},
            'member': {'name': 'Mira', 'membership_status': 'active'},
            'token': {'value': 'secret-code', 'expires_at': expiry},
          },
        }),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [
          {
            'id': 42,
            'name': 'West',
            'is_member': true,
            'can_verify_member_cards': true,
          },
          if (expiry != null) {'id': 7, 'name': 'East', 'is_member': true},
        ],
      }),
    );
  }
}
