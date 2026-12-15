import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_club_payouts_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _api = '/api/v1/admin/commerce/club-payouts';

class _Payouts implements AirmiusApiTransport {
  final reads = <Map<String, String>>[];
  final writes = <AirmiusApiRequest>[];
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: this,
  );
  var allowed = true;
  var own = false;
  var prepared = false;
  var mismatch = false;
  var paid = false;
  var reviewed = false;
  int? failure;
  Completer<void>? hold;
  var interrupted = false;

  AirmiusApiResponse _json(AirmiusJson data) =>
      AirmiusApiResponse(statusCode: 200, body: jsonEncode({'data': data}));

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me') {
      return _json({
        'id': 1,
        'name': 'QA',
        'email': 'qa@example.test',
        'permissions': [if (allowed) 'subscriptions.manage'],
      });
    }
    if (request.method == 'GET') {
      expect(request.path, _api);
      final query = request.query;
      reads.add(query);
      await hold?.future;
      final review = int.parse(query['review_page']!);
      final page = int.parse(query['page']!);
      return _json({
        'accounts': [
          if (!reviewed)
            {
              'id': 30 + review,
              'club_id': 3,
              'club_name': 'Prüfverein $review',
              'can_review': !own,
              'status': 'pending',
              'holder': 'QA Inhaber',
              'iban': 'QA-PRÜFUNG-$review',
            },
          {
            'id': 5,
            'club_id': 3,
            'club_name': 'Laufgruppe',
            'status': 'verified',
            'holder': 'QA Gruppe',
            'iban': 'QA-ZIEL',
          },
          {
            'id': 6,
            'club_id': 4,
            'club_name': 'Anderer Verein',
            'status': 'verified',
            'holder': 'QA Fremd',
            'iban': 'QA-FREMD',
          },
        ],
        'reviewPage': {'current_page': review, 'last_page': 2},
        'items': {
          'current_page': page,
          'last_page': 2,
          'data': [
            if (!paid)
              {
                'id': page + 40,
                'shop_club_id': 3,
                'title': 'QA Position $page',
                'currency': 'EUR',
                'club_payout_account_id': prepared ? (mismatch ? 6 : 5) : null,
                'club_payout_cents': prepared ? 1255 : null,
              },
          ],
        },
      });
    }
    writes.add(request);
    if (interrupted) throw StateError('lost');
    if (failure != null) {
      return AirmiusApiResponse(
        statusCode: failure!,
        body: '{"message":"QA-PRIVATE"}',
      );
    }
    if (request.method == 'PUT') reviewed = true;
    final action = request.body?['action'];
    if (action == 'prepare') prepared = true;
    if (action == 'release') prepared = false;
    if (action == 'paid') paid = true;
    return _json({'ok': true});
  }
}

Future<void> _pump(
  WidgetTester tester,
  _Payouts api, {
  AirmiusLanguage language = AirmiusLanguage.de,
  double width = 320,
}) async {
  tester.view.physicalSize = Size(width, 640);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await api.tokens.write(
    AirmiusSession(
      token: 'qa-test',
      locale: language.locale.languageCode,
      user: AirmiusUser(
        id: 1,
        name: 'QA',
        email: 'qa@example.test',
        role: 'member',
        permissions: [if (api.allowed) 'subscriptions.manage'],
      ),
    ),
  );
  await api.services.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: language,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: api.services,
        child: MaterialApp(
          home: Builder(
            builder: (context) => MediaQuery(
              data: MediaQuery.of(
                context,
              ).copyWith(textScaler: const TextScaler.linear(1.3)),
              child: Directionality(
                textDirection: language.isRtl
                    ? TextDirection.rtl
                    : TextDirection.ltr,
                child: const AdminClubPayoutsScreen(),
              ),
            ),
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, String label) async {
  final finder = find.text(label);
  if (finder.evaluate().isEmpty) {
    await tester.scrollUntilVisible(finder, 180);
  }
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets(
    'T33-21 reviews on page two need a second person and explicit confirmation',
    (tester) async {
      final api = _Payouts()..own = true;
      await _pump(tester, api);
      expect(find.textContaining('andere Person'), findsOneWidget);
      expect(find.textContaining('QA-PRÜFUNG'), findsNothing);
      expect(find.text('Kontoinhaberschaft bestätigen'), findsNothing);
      api.own = false;
      await tester.tap(find.byTooltip('Weiter'));
      await tester.pumpAndSettle();
      expect(find.text('QA-PRÜFUNG-2'), findsOneWidget);
      await _tap(tester, 'Kontoinhaberschaft bestätigen');
      await _tap(tester, 'Abbrechen');
      expect(api.writes, isEmpty);
      await _tap(tester, 'Kontoinhaberschaft bestätigen');
      await _tap(tester, 'Bestätigen');
      expect(api.writes.single.method, 'PUT');
      expect(api.writes.single.path, '$_api/accounts/32');
      expect(api.writes.single.body, {'status': 'verified'});
      expect(find.text('QA-PRÜFUNG-2'), findsNothing);
      expect(api.reads.last, {'page': '1', 'review_page': '2'});
    },
  );

  testWidgets('T33-21 prepare, release and record the selected transfer once', (
    tester,
  ) async {
    final api = _Payouts();
    await _pump(tester, api, width: 390);
    await tester.tap(find.byTooltip('Weiter'));
    await tester.pumpAndSettle();
    await _tap(tester, 'Verkaufspositionen');
    await tester.tap(find.byTooltip('Weiter'));
    await tester.pumpAndSettle();
    expect(api.reads.last, {'page': '2', 'review_page': '2'});
    expect(find.text('QA-ZIEL'), findsNothing);
    await _tap(tester, 'Überweisung vorbereiten');
    expect(api.writes, isEmpty);
    await _tap(tester, 'Bestätigen');
    expect(api.writes.single.path, '$_api/items/42');
    expect(api.writes.single.body, {'action': 'prepare', 'account_id': 5});
    expect(find.text('QA-FREMD'), findsNothing);
    expect(find.text('QA-ZIEL'), findsOneWidget);
    expect(find.text('AIR-V-42'), findsOneWidget);
    expect(find.textContaining('12,55'), findsOneWidget);
    await _tap(tester, 'Vorbereitung verwerfen');
    await _tap(tester, 'Bestätigen');
    expect(api.writes.last.body, {'action': 'release', 'account_id': 5});
    expect(find.text('QA-ZIEL'), findsNothing);
    await _tap(tester, 'Überweisung vorbereiten');
    await _tap(tester, 'Bestätigen');
    await _tap(tester, 'Als ausgeführt buchen');
    await tester.enterText(find.byType(TextField), '   ');
    await tester.pumpAndSettle();
    expect(
      tester.widget<FilledButton>(find.byType(FilledButton)).onPressed,
      isNull,
    );
    await tester.enterText(find.byType(TextField), 'x' * 159 + '🏀🏀');
    await tester.pumpAndSettle();
    expect(
      tester.widget<FilledButton>(find.byType(FilledButton)).onPressed,
      isNull,
    );
    await tester.enterText(find.byType(TextField), ' QA-REF ');
    await tester.pumpAndSettle();
    await _tap(tester, 'Bestätigen');
    expect(api.writes.length, 4);
    expect(api.writes.last.method, 'POST');
    expect(api.writes.last.body, {
      'action': 'paid',
      'account_id': 5,
      'reference': 'QA-REF',
    });
    expect(find.text('Keine offenen Einträge.'), findsOneWidget);
    expect(find.text('QA-ZIEL'), findsNothing);
  });

  testWidgets(
    'T34-10 reject, stale account and denied write never leak details',
    (tester) async {
      final api = _Payouts()
        ..prepared = true
        ..mismatch = true;
      await _pump(tester, api, width: 768);
      await _tap(tester, 'Verkaufspositionen');
      expect(find.textContaining('Kontozuordnung'), findsOneWidget);
      expect(find.text('QA-ZIEL'), findsNothing);
      expect(find.text('QA-FREMD'), findsNothing);
      expect(find.text('Als ausgeführt buchen'), findsNothing);
      await _tap(tester, 'Kontoprüfungen');
      await _tap(tester, 'Konto ablehnen');
      api.failure = 409;
      await _tap(tester, 'Bestätigen');
      expect(api.writes.last.body, {'status': 'rejected'});
      expect(find.textContaining('geändert'), findsOneWidget);
      expect(find.textContaining('QA-'), findsNothing);
      await _tap(tester, 'Neu laden');
      await _tap(tester, 'Konto ablehnen');
      api.failure = 403;
      await _tap(tester, 'Bestätigen');
      expect(find.textContaining('Kein Zugriff'), findsOneWidget);
      expect(find.textContaining('QA-'), findsNothing);
    },
  );

  testWidgets(
    'T34-10 session expiry closes the confirmation and hides the IBAN',
    (tester) async {
      final api = _Payouts();
      await _pump(tester, api);
      await _tap(tester, 'Konto ablehnen');
      expect(find.text('QA-PRÜFUNG-1'), findsOneWidget);
      await api.services.authState.expireSession('qa-test');
      await tester.pumpAndSettle();
      expect(find.textContaining('QA-'), findsNothing);
      expect(find.text('Bestätigen'), findsNothing);
      expect(api.writes, isEmpty);
    },
  );

  testWidgets(
    'T34-10 late response after sign out cannot restore a previous review',
    (tester) async {
      final api = _Payouts();
      await _pump(tester, api);
      api.hold = Completer<void>();
      await tester.tap(find.byTooltip('Neu laden'));
      await tester.pump();
      await api.services.authState.expireSession('qa-test');
      api.hold!.complete();
      await tester.pumpAndSettle();
      expect(find.textContaining('Kein Zugriff'), findsOneWidget);
      expect(find.textContaining('QA-'), findsNothing);
    },
  );

  testWidgets('T33-21 a missing permission blocks reads and writes', (
    tester,
  ) async {
    final api = _Payouts()..allowed = false;
    await _pump(tester, api);
    expect(find.textContaining('Kein Zugriff'), findsOneWidget);
    expect(api.reads, isEmpty);
    expect(api.writes, isEmpty);
  });

  for (final (language, reject, confirm) in [
    (AirmiusLanguage.ar, 'رفض الحساب', 'تأكيد'),
    (AirmiusLanguage.en, 'Reject account', 'Confirm'),
    (AirmiusLanguage.fr, 'Refuser le compte', 'Confirmer'),
  ]) {
    testWidgets('T33-21 $language localized rejection on a narrow display', (
      tester,
    ) async {
      final api = _Payouts();
      await _pump(tester, api, language: language);
      await _tap(tester, reject);
      await _tap(tester, confirm);
      expect(api.writes.single.body, {'status': 'rejected'});
      expect(tester.takeException(), isNull);
    });
  }

  testWidgets(
    'T33-21 backgrounding discards confirmation and refreshes the account',
    (tester) async {
      final api = _Payouts();
      await _pump(tester, api);
      await _tap(tester, 'Konto ablehnen');
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.text('Bestätigen'), findsNothing);
      await _tap(tester, 'Konto ablehnen');
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      // Paused apps cannot draw. Inspect the first drawable frame before resume.
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
      await tester.pump();
      expect(find.text('Bestätigen'), findsNothing);
      expect(find.text('QA-PRÜFUNG-1'), findsNothing);
      api.own = true;
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(api.reads, hasLength(2));
      expect(find.textContaining('andere Person'), findsOneWidget);
      expect(api.writes, isEmpty);
    },
  );

  testWidgets(
    'T33-21 repeated confirmation during uncertain write only reloads on request',
    (tester) async {
      final api = _Payouts()..interrupted = true;
      await _pump(tester, api, width: 768);
      await _tap(tester, 'Konto ablehnen');
      final confirm = tester
          .widget<FilledButton>(find.byType(FilledButton))
          .onPressed!;
      confirm();
      confirm();
      await tester.pumpAndSettle();
      expect(api.writes, hasLength(1));
      expect(find.textContaining('Keine Bestätigung'), findsOneWidget);
      expect(api.reads, hasLength(1));
      api.reviewed = true;
      await _tap(tester, 'Neu laden');
      expect(api.reads, hasLength(2));
      expect(api.writes, hasLength(1));
      expect(find.text('QA-PRÜFUNG-1'), findsNothing);
    },
  );

  test('T34-10 reviews and transfers are never queued or retried', () async {
    final api = _Payouts()..interrupted = true;
    final queue = AirmiusQueuedTransport(
      inner: api,
      timeout: const Duration(seconds: 1),
    )..offline = true;
    final writes = [
      const AirmiusApiRequest(
        method: 'PUT',
        path: '$_api/accounts/1',
        body: {'status': 'verified'},
      ),
      const AirmiusApiRequest(
        method: 'POST',
        path: '$_api/items/2',
        body: {'action': 'paid', 'account_id': 5, 'reference': 'QA-REF'},
      ),
    ];
    for (final request in writes) {
      expect((await queue.send(request)).statusCode, 503);
    }
    expect(queue.queue, isEmpty);
    expect(api.writes, isEmpty);
    queue.offline = false;
    for (final request in writes) {
      expect((await queue.send(request)).statusCode, 599);
    }
    expect(api.writes, hasLength(2));
  });
}
