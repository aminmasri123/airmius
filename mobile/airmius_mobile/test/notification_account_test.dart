import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/notifications_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Notifications implements AirmiusApiTransport {
  _Notifications(this.account);

  final String account;
  final requests = <String>[];
  Completer<void>? delayedPage;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final page = int.tryParse(request.query['page'] ?? '') ?? 1;
    requests.add('${request.method} ${request.path} $page');
    if (request.method != 'GET') {
      return const AirmiusApiResponse(
        statusCode: 422,
        body: '{"message":"Error"}',
      );
    }
    if (page == 2) await delayedPage?.future;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [
          {
            'id': page,
            'title': 'Meldung $account-$page',
            'type': 'system',
            'read': page == 1,
          },
        ],
        'meta': {'current_page': page, 'last_page': 2, 'unread_count': 1},
      }),
    );
  }
}

Widget _screen(_Notifications transport) => AirmiusScope(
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
    child: const MaterialApp(home: NotificationsCenterScreen()),
  ),
);

void main() {
  testWidgets('T06-01 paging is read-only and failed updates remain unread', (
    tester,
  ) async {
    final first = _Notifications('A');
    await tester.pumpWidget(_screen(first));
    await tester.pumpAndSettle();
    expect(find.text('Alle als gelesen markieren'), findsOneWidget);
    await tester.ensureVisible(find.text('Weiter'));
    await tester.tap(find.text('Weiter'));
    await tester.pumpAndSettle();
    expect(first.requests, [
      'GET /api/v1/notifications 1',
      'GET /api/v1/notifications 2',
    ]);
    expect(find.text('Meldung A-2'), findsOneWidget);
    await tester.tap(find.text('Alle als gelesen markieren'));
    await tester.pumpAndSettle();
    expect(
      first.requests.last,
      startsWith('POST /api/v1/notifications/read-all'),
    );
    expect(find.byType(SnackBar), findsOneWidget);
    expect(find.text('Alle als gelesen markieren'), findsOneWidget);
    await tester.tap(find.byType(PopupMenuButton<String>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Als gelesen markieren'));
    await tester.pumpAndSettle();
    expect(
      first.requests.last,
      startsWith('POST /api/v1/notifications/2/read'),
    );
    expect(find.text('Alle als gelesen markieren'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('T06-07 switching accounts ignores the old second page', (
    tester,
  ) async {
    final first = _Notifications('A')..delayedPage = Completer<void>();
    final second = _Notifications('B');
    await tester.pumpWidget(_screen(first));
    await tester.pumpAndSettle();
    await tester.ensureVisible(find.text('Weiter'));
    await tester.tap(find.text('Weiter'));
    await tester.pump();
    expect(first.requests.last, 'GET /api/v1/notifications 2');
    await tester.pumpWidget(_screen(second));
    await tester.pumpAndSettle();
    first.delayedPage!.complete();
    await tester.pumpAndSettle();
    expect(find.text('Meldung A-2'), findsNothing);
    expect(find.text('Meldung B-1'), findsOneWidget);
    expect(second.requests, ['GET /api/v1/notifications 1']);
    expect(tester.takeException(), isNull);
  });
}
