import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'member_card_club_test.dart' show openCard;

class _Membership implements AirmiusApiTransport {
  bool left = false;
  final paths = <String>[];
  final pending = Completer<AirmiusApiResponse>();

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    if (request.path.endsWith('/clubs')) {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [
            if (!left) {'id': 7, 'name': 'East', 'is_member': true},
            {'id': 42, 'name': 'West', 'is_member': true},
          ],
        }),
      );
    }
    if (request.path.endsWith('/7/member-card') && paths.length > 2) {
      return pending.future;
    }
    return card(request.path.endsWith('/42/member-card') ? 42 : 7);
  }

  AirmiusApiResponse card(int id) => AirmiusApiResponse(
    statusCode: 200,
    body: jsonEncode({
      'data': {
        'club': {'id': id, 'name': id == 7 ? 'East' : 'West'},
        'member': {'name': 'Mira', 'membership_status': 'active'},
        'token': {
          'value': 'code-$id',
          'expires_at': DateTime.now()
              .toUtc()
              .add(const Duration(minutes: 4))
              .toIso8601String(),
        },
      },
    }),
  );
}

Future<void> resume(WidgetTester tester) async {
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
  await tester.pump();
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.hidden);
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.inactive);
  tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('member card stays hidden until renewed access is confirmed', (
    tester,
  ) async {
    final api = _Membership();
    await openCard(tester, AirmiusLanguage.de, transport: api);
    expect(find.text('code-7'), findsOneWidget);
    await resume(tester);
    expect(api.paths.last, endsWith('/7/member-card'));
    expect(find.text('code-7'), findsNothing);
    api.pending.complete(
      const AirmiusApiResponse(statusCode: 403, body: '{"message":"Denied"}'),
    );
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('memberCardQr')), findsNothing);
    expect(find.byType(DropdownButtonFormField<int>), findsNothing);
  });

  testWidgets(
    'member card ignores late success after exit and permits explicit switch',
    (tester) async {
      final api = _Membership();
      await openCard(tester, AirmiusLanguage.de, transport: api);
      expect(find.text('code-7'), findsOneWidget);
      await resume(tester);
      api.left = true;
      await resume(tester);
      api.pending.complete(api.card(7));
      await tester.pumpAndSettle();
      expect(api.paths.last, endsWith('/clubs'));
      expect(find.text('code-7'), findsNothing);
      final selector = find.byType(DropdownButtonFormField<int>);
      await tester.ensureVisible(selector);
      await tester.tap(selector);
      await tester.pumpAndSettle();
      await tester.tap(find.text('West').last);
      await tester.pumpAndSettle();
      expect(api.paths.last, endsWith('/42/member-card'));
      await resume(tester);
      expect(api.paths.last, endsWith('/42/member-card'));
      await tester.drag(find.byType(ListView), const Offset(0, -600));
      await tester.pumpAndSettle();
      expect(find.text('code-42'), findsOneWidget);
      expect(find.text('code-7'), findsNothing);
    },
  );
}
