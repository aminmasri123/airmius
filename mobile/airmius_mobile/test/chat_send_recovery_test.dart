import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/chat_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ChatTransport implements AirmiusApiTransport {
  _ChatTransport(this.allowed);

  bool allowed;
  String? delivery;
  final blockActions = <String>[];
  final attempts = <AirmiusApiRequest>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/users/8/block') {
      blockActions.add(request.method);
      allowed = request.method == 'DELETE';
      return const AirmiusApiResponse(statusCode: 200, body: '{}');
    }
    final message = {
      'id': 42,
      'sender_id': 3,
      'conversation_id': 12,
      'message': 'Trainingsort',
      'status': 'sent',
      if (delivery != null) 'mine': true,
      if (delivery != null) 'delivery_status': delivery,
      'created_at': '2026-12-14T16:30:00Z',
    };
    if (request.path.endsWith('/messages')) {
      if (request.method == 'POST') {
        attempts.add(request);
        if (attempts.length == 1) {
          return const AirmiusApiResponse(statusCode: 503, body: '{}');
        }
        return AirmiusApiResponse(
          statusCode: 201,
          body: jsonEncode({'data': message}),
        );
      }
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [if (delivery != null || attempts.length == 2) message],
        }),
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': 12,
          'type': 'direct',
          'can_send_messages': allowed,
          'direct_peer_has_blocked': !allowed,
          'users': [
            {'id': 8, 'name': 'Trainingspartner'},
          ],
        },
      }),
    );
  }
}

Future<void> _open(WidgetTester tester, _ChatTransport transport) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: const MaterialApp(
          home: ChatDetailScreen(
            conversationId: 12,
            title: 'Trainingspartner',
            kind: 'direct',
          ),
        ),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  for (final (delivery, label, icon) in [
    ('sent', 'Gesendet', Icons.done),
    ('delivered', 'Zugestellt', Icons.done_all),
    ('read', 'Gelesen', Icons.done_all),
  ]) {
    testWidgets('T05-01 outgoing receipt $delivery', (tester) async {
      await _open(tester, _ChatTransport(true)..delivery = delivery);
      expect(find.byTooltip(label), findsOneWidget);
      expect(find.byIcon(icon), findsOneWidget);
      expect(
        find.text('Gelesen'),
        delivery == 'read' ? findsOneWidget : findsNothing,
      );
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox.shrink());
    });
  }

  testWidgets(
    'T35-04 landscape keyboard leaves the draft and send action accessible',
    (tester) async {
      final transport = _ChatTransport(true);
      tester.platformDispatcher.textScaleFactorTestValue = 1.6;
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
      addTearDown(tester.view.resetViewInsets);
      await _open(tester, transport);
      final field = find.byType(TextField).last;
      final send = find.byIcon(Icons.send_outlined);
      await tester.enterText(field, 'Treffpunkt\nSporthalle');
      final editor = tester.state<EditableTextState>(
        find.byType(EditableText).last,
      );
      tester.view.physicalSize = const Size(800, 360);
      tester.view.viewInsets = const FakeViewPadding(bottom: 240);
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(editor.widget.focusNode.hasFocus, isTrue);
      expect(tester.getBottomRight(field).dy, lessThanOrEqualTo(120));
      expect(tester.getBottomRight(send).dy, lessThanOrEqualTo(120));
      expect(send.hitTestable(), findsOneWidget);
      expect(field.hitTestable(), findsOneWidget);
      tester.view.resetViewInsets();
      await tester.pumpAndSettle();
      expect(find.text('Trainingspartner'), findsOneWidget);
      expect(
        tester.widget<TextField>(field).controller!.text,
        'Treffpunkt\nSporthalle',
      );
      expect(transport.attempts, isEmpty);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox.shrink());
    },
  );

  testWidgets('T05-09 retains text on failed send and retries explicitly', (
    tester,
  ) async {
    final transport = _ChatTransport(true);
    await _open(tester, transport);
    await tester.enterText(find.byType(TextField).last, 'Trainingsort');
    await tester.tap(find.byIcon(Icons.send_outlined));
    await tester.pumpAndSettle();
    expect(transport.attempts, hasLength(1));
    expect(find.textContaining('Versand nicht bestätigt'), findsOneWidget);
    expect(find.text('Trainingsort'), findsOneWidget);
    expect(
      transport.attempts.first.body!['client_id'],
      matches(RegExp(r'^[a-f0-9]{32}$')),
    );
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.send_outlined));
    await tester.pumpAndSettle();
    expect(transport.attempts, hasLength(2));
    expect(transport.attempts.last.body, transport.attempts.first.body);
    expect(
      tester.widget<TextField>(find.byType(TextField).last).controller!.text,
      isEmpty,
    );
    await tester.enterText(find.byType(TextField).last, 'Trainingsort');
    await tester.tap(find.byIcon(Icons.send_outlined));
    await tester.pumpAndSettle();
    expect(transport.attempts, hasLength(3));
    expect(
      transport.attempts.last.body!['client_id'],
      isNot(transport.attempts.first.body!['client_id']),
    );
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('T05-09 editing the failed draft starts a separate send', (
    tester,
  ) async {
    final transport = _ChatTransport(true);
    await _open(tester, transport);
    for (final text in ['Montag', 'Mittwoch']) {
      await tester.enterText(find.byType(TextField).last, text);
      await tester.tap(find.byIcon(Icons.send_outlined));
      await tester.pumpAndSettle();
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
    }
    expect(transport.attempts, hasLength(2));
    expect(
      transport.attempts.last.body!['client_id'],
      isNot(transport.attempts.first.body!['client_id']),
    );
    expect(transport.attempts.last.body!['message'], 'Mittwoch');
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('T05-10 blocking and unblocking refresh the open composer', (
    tester,
  ) async {
    final transport = _ChatTransport(true);
    await _open(tester, transport);
    expect(find.byIcon(Icons.send_outlined), findsOneWidget);
    for (final label in ['Person blockieren', 'Blockierung aufheben']) {
      await tester.tap(find.byIcon(Icons.more_horiz).last);
      await tester.pumpAndSettle();
      await tester.tap(find.text(label));
      await tester.pumpAndSettle();
      await tester.tap(find.widgetWithText(FilledButton, label));
      await tester.pumpAndSettle();
      expect(
        find.byIcon(Icons.send_outlined),
        label == 'Person blockieren' ? findsNothing : findsOneWidget,
      );
    }
    expect(transport.blockActions, ['POST', 'DELETE']);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });

  testWidgets('T05-10 restricted direct chat has no composer or group notice', (
    tester,
  ) async {
    final transport = _ChatTransport(false);
    await _open(tester, transport);
    expect(find.byIcon(Icons.send_outlined), findsNothing);
    expect(
      find.textContaining('dieser Person derzeit keine Nachrichten'),
      findsOneWidget,
    );
    expect(transport.attempts, isEmpty);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox.shrink());
  });
}
