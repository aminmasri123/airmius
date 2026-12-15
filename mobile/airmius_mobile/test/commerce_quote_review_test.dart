import 'dart:async';
import 'dart:convert';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/marketplace_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _QuoteServer extends AirmiusApiTransport {
  final attempts = <AirmiusApiRequest>[];
  int reads = 0;
  String street = 'Sportweg';
  List<String> providers = ['bank_transfer'];
  Completer<void>? release;

  Map<String, dynamic> cart(String token, int amount) => {
    'quote_token': token,
    'items': [
      {
        'id': 1,
        'quantity': 1,
        'product': {'id': 7, 'title': 'Shirt M'},
        'line_total_cents': amount,
      },
    ],
    'summary': {
      'amount_cents': amount,
      'item_gross_cents': amount,
      'currency': 'EUR',
    },
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    Object data = [];
    if (request.path.endsWith('/cart')) {
      data = {
        'cart': reads++ == 0 ? cart('initial', 2100) : cart('first', 2500),
        'checkout_address': {
          'country': 'DE',
          'street': street,
          'house_number': '1',
          'city': 'Berlin',
          'postal_code': '10115',
        },
        'payment_providers': providers,
      };
    } else if (request.path.endsWith('/checkout')) {
      attempts.add(request);
      await release?.future;
      if (attempts.length == 1) {
        return AirmiusApiResponse(
          statusCode: 422,
          body: jsonEncode({
            'errors': {
              'quote_token': ['Preis neu prüfen'],
            },
            'cart': cart('second', 3200),
          }),
        );
      }
      if (attempts.length == 2) {
        return const AirmiusApiResponse(
          statusCode: 503,
          body: '{"message":"Testfehler"}',
        );
      }
      data = {
        'id': 9,
        'status': 'awaiting_transfer',
        'amount_cents': 3200,
        'currency': 'EUR',
      };
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

Future<Future<void> Function(Finder)> _openCart(
  WidgetTester tester,
  _QuoteServer server,
) async {
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: server,
    tokenStore: AirmiusMemoryTokenStore(),
  );
  addTearDown(services.authState.dispose);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: const MaterialApp(
          locale: Locale('de'),
          supportedLocales: [Locale('de')],
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: MarketplaceScreen(initialSection: 'cart'),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
  Future<void> tap(Finder finder) async {
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
    await tester.tap(finder);
    await tester.pumpAndSettle();
  }

  return tap;
}

void main() {
  final terms = find.widgetWithText(
    CheckboxListTile,
    'AGB und Widerrufsbedingungen akzeptieren',
  );
  final submit = find.text('Zahlungspflichtig bestellen');
  final street = find.byWidgetPredicate(
    (w) => w is TextField && w.decoration?.labelText == 'Straße',
  );
  Future<Future<void> Function(Finder)> openSheet(
    WidgetTester tester,
    _QuoteServer server,
  ) async {
    await tester.binding.setSurfaceSize(const Size(360, 640));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final tap = await _openCart(tester, server..reads = 1);
    await tap(find.text('Sicher zur Kasse'));
    return tap;
  }

  testWidgets(
    'a scrolled out required address remains part of checkout validation',
    (tester) async {
      final server = _QuoteServer()..street = '  ';
      final tap = await openSheet(tester, server);
      await tester.fling(street, const Offset(0, -1600), 3100);
      await tester.pumpAndSettle();
      await tap(terms);
      await tap(submit);
      expect(server.attempts, isEmpty);
      expect(street.hitTestable(), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('checkout edits survive back and require explicit discard', (
    tester,
  ) async {
    final server = _QuoteServer();
    final tap = await openSheet(tester, server);
    await tester.enterText(street, 'École 🏃');
    await tester.pumpAndSettle();
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    await tap(find.text('Weiter bearbeiten'));
    expect(tester.widget<TextField>(street).controller!.text, 'École 🏃');
    await tap(find.byIcon(Icons.close).last);
    await tap(find.text('Verwerfen'));
    expect(street, findsNothing);
    await tap(find.text('Sicher zur Kasse'));
    expect(tester.widget<TextField>(street).controller!.text, 'Sportweg');
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(street, findsNothing);
    expect(server.attempts, isEmpty);
  });

  testWidgets(
    'pending checkout blocks back, duplicate order and dropped result',
    (tester) async {
      final server = _QuoteServer()..release = Completer<void>();
      final tap = await openSheet(tester, server);
      await tester.fling(street, const Offset(0, -1600), 3100);
      await tester.pumpAndSettle();
      await tap(terms);
      await tester.tap(submit);
      await tester.pump();
      await tester.binding.handlePopRoute();
      await tester.pump(const Duration(milliseconds: 450));
      expect(submit, findsOneWidget);
      await tester.tap(submit, warnIfMissed: false);
      await tester.pump();
      expect(server.attempts, hasLength(1));
      server.release!.complete();
      await tester.pumpAndSettle();
      expect(find.text('Preis neu prüfen'), findsOneWidget);
    },
  );

  testWidgets('only configured payment providers can be selected', (
    tester,
  ) async {
    final server = _QuoteServer()..providers = [];
    await openSheet(tester, server);
    await tester.fling(street, const Offset(0, -1600), 3100);
    await tester.pumpAndSettle();
    expect(find.byType(RadioListTile<String>), findsNothing);
    expect(
      tester
          .widget<FilledButton>(
            find.widgetWithText(FilledButton, 'Zahlungspflichtig bestellen'),
          )
          .onPressed,
      isNull,
    );
    expect(
      find.text('Zurzeit ist keine Zahlungsart verfügbar.'),
      findsOneWidget,
    );
    expect(server.attempts, isEmpty);
  });

  testWidgets(
    'changed quote needs fresh consent and an uncertain retry keeps its key',
    (tester) async {
      await tester.binding.setSurfaceSize(const Size(430, 1800));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final server = _QuoteServer();
      final tap = await _openCart(tester, server);
      await tap(find.text('Sicher zur Kasse'));
      expect(
        find.textContaining('Der Warenkorb hat sich geändert'),
        findsOneWidget,
      );
      expect(find.textContaining('25,00'), findsWidgets);
      expect(find.text('Zahlungspflichtig bestellen'), findsNothing);
      expect(server.attempts, isEmpty);
      await tap(find.text('Sicher zur Kasse'));
      final terms = find.widgetWithText(
        CheckboxListTile,
        'AGB und Widerrufsbedingungen akzeptieren',
      );
      final submit = find.text('Zahlungspflichtig bestellen');
      await tap(terms);
      await tap(submit);
      expect(server.attempts.single.body?['quote_token'], 'first');
      expect(find.text('Preis neu prüfen'), findsOneWidget);
      expect(find.textContaining('32,00'), findsWidgets);
      expect(tester.widget<CheckboxListTile>(terms).value, false);
      await tap(submit);
      expect(server.attempts, hasLength(1));
      await tap(terms);
      await tap(submit);
      await tap(submit);
      await tester.pump(const Duration(seconds: 1));
      await tester.pumpAndSettle();
      expect(server.attempts, hasLength(3));
      expect(server.attempts.last.body?['quote_token'], 'second');
      final keys = server.attempts
          .map((r) => r.headers['Idempotency-Key'])
          .toList();
      expect(keys[1], isNotEmpty);
      expect(keys[0], isNot(keys[1]));
      expect(keys[2], keys[1]);
      expect(tester.takeException(), isNull);
    },
  );
}
