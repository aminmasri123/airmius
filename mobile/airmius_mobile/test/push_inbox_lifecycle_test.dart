import 'dart:async';
import 'dart:convert';

import 'package:airmius/airmius_app.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_notification_sync.dart';
import 'package:airmius/core/airmius_preferences.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_inbox.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/screens/shell_screen.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';

class _Store implements AirmiusPreferencesStore {
  @override
  Future<String?> readString(String key) async =>
      key == 'airmius.permissionOnboardingComplete' ? 'true' : null;
  @override
  Future<void> writeString(String key, String value) async {}
}

const _push = RemoteMessage(
  data: {
    'notification_id': '15',
    'deep_link': 'airmius://billing/invoices/41?kind=club_invoice',
    'body': 'Private receipt',
  },
);

class _Run implements AirmiusApiTransport {
  final opened = StreamController<RemoteMessage>.broadcast();
  final foreground = StreamController<RemoteMessage>.broadcast();
  final store = _Store();
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: this,
    tokenStore: tokens,
    pushDeviceStore: store,
  );
  int userId = 1;
  int lookups = 0;
  int reads = 0;
  int invoices = 0;
  int status = 200;
  bool unread = true;
  bool showInbox = false, secondUnread = false;
  int pageGets = 0;
  final checks = <AirmiusApiRequest>[];
  int trayStatus = 200;
  Object? trayReply;
  Completer<void>? trayGate;
  bool older = false;
  Completer<void>? readGate;
  Completer<void>? lookupGate;
  Future<void> start(
    WidgetTester tester, {
    Future<RemoteMessage?>? initial,
  }) async {
    addTearDown(opened.close);
    addTearDown(foreground.close);
    if (showInbox) {
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
    }
    await tokens.write(const AirmiusSession(token: 'local-1', locale: 'de'));
    await tester.pumpWidget(
      AirmiusApp(
        services: services,
        preferences: AirmiusPreferences(store: store),
        pushEvents: AirmiusPushEvents(
          opened: opened.stream,
          foreground: foreground.stream,
          initial: () => initial ?? Future.value(),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }

  Future<void> switchUser(WidgetTester tester) async {
    userId = 2;
    await services.authState.signInWithToken(token: 'local-2');
    await tester.pumpAndSettle();
    expect(services.authState.user?.id, 2);
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    Object data = const [];
    if (request.path == '/api/v1/me') {
      data = {
        'id': userId,
        'email': 'runner$userId@example.test',
        'email_verified': true,
        'first_name': 'Test',
        'last_name': 'Runner',
        'birth_date': '1998-05-01',
        'gender': 'not_specified',
        'country': 'DE',
        'role': 'player',
      };
    } else if (request.path == '/api/v1/notifications' &&
        request.query.containsKey('actor_id')) {
      checks.add(request);
      final actor = userId;
      await trayGate?.future;
      return AirmiusApiResponse(
        statusCode: trayStatus,
        body: jsonEncode({
          'data':
              trayReply ??
              {
                'actor_id': actor,
                'checked_count': request.query.length - 1,
                'remove_ids': [
                  if (!unread && request.query.containsValue('15')) 15,
                ],
              },
        }),
      );
    } else if (showInbox && request.path == '/api/v1/notifications') {
      pageGets++;
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': [
            if (!older)
              {
                'id': 15,
                'title': 'Status A',
                'type': 'system',
                'unread': unread,
              },
            {
              'id': 16,
              'title': 'Status B',
              'type': 'system',
              'unread': secondUnread,
            },
          ],
          'meta': {
            'current_page': 1,
            'last_page': older ? 2 : 1,
            'unread_count': (unread ? 1 : 0) + (secondUnread ? 1 : 0),
          },
        }),
      );
    } else if (request.path.startsWith('/api/v1/notifications/15')) {
      if (request.method == 'POST') {
        reads++;
        await readGate?.future;
      } else {
        lookups++;
        await lookupGate?.future;
      }
      if (status != 200) {
        return AirmiusApiResponse(statusCode: status, body: '{}');
      }
      // The detail GET reflects a successful read, including for links to a
      // business target outside the notification inbox.
      if (request.method == 'POST') unread = false;
      data = {
        'id': 15,
        'type': showInbox ? 'system' : 'billing.invoice',
        if (showInbox) 'action_url': 'airmius://notifications',
        if (showInbox) 'title': 'Status A',
        if (showInbox) 'body': 'Konkreter Inhalt',
        'unread': request.method == 'GET' && unread,
      };
    } else if (request.path == '/api/v1/billing/invoices/41') {
      invoices++;
      data = {
        'id': 41,
        'kind': 'club_invoice',
        'number': 'V-41',
        'title': 'Jahresbeitrag',
        'amount_cents': 8000,
        'currency': 'EUR',
        'status': 'paid',
        'status_label': 'Bezahlt',
      };
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  List<MethodCall> watchNotificationTray(
    WidgetTester tester, {
    List<int> delivered = const [],
  }) {
    const channel = MethodChannel('com.airmius.app/push_notifications');
    final calls = <MethodCall>[];
    final messenger = tester.binding.defaultBinaryMessenger;
    messenger.setMockMethodCallHandler(channel, (call) async {
      if (call.method == 'deliveredIds') return delivered;
      calls.add(call);
      return null;
    });
    addTearDown(() => messenger.setMockMethodCallHandler(channel, null));
    return calls;
  }

  testWidgets(
    'T06-11 recheck tray on resume, keep other unread IDs and retry failed status',
    (tester) async {
      final delivered = <int>[];
      final calls = watchNotificationTray(tester, delivered: delivered);
      final run = _Run()..showInbox = true;
      await run.start(tester);
      expect(run.checks, isEmpty);
      delivered.addAll([15, 16, 16, -1, 0]);
      run.unread = false;
      run.secondUnread = true;
      run.older = true;
      run.trayStatus = 503;
      Future<void> resume() async {
        tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
        tester.binding.handleAppLifecycleStateChanged(
          AppLifecycleState.resumed,
        );
        await tester.pumpAndSettle();
      }

      await resume();
      expect(run.checks.single.query, {
        'actor_id': '1',
        'delivered_ids[0]': '15',
        'delivered_ids[1]': '16',
      });
      expect(run.checks.single.headers['Authorization'], 'Bearer local-1');
      expect(calls, isEmpty);
      run.trayStatus = 200;
      await resume();
      expect(calls.single.method, 'removeDelivered');
      expect(calls.single.arguments, [15]);
      expect(run.checks, hasLength(2));
      expect(run.reads, 0);
      expect(run.lookups, 0);
    },
  );

  testWidgets(
    'T34-05 no removal on unexpected or stale replies across accounts',
    (tester) async {
      final delivered = <int>[];
      final calls = watchNotificationTray(tester, delivered: delivered);
      final run = _Run()..showInbox = true;
      await run.start(tester);
      final sync = AirmiusNotificationSync.of(run.services);
      delivered.add(15);
      for (final reply in [
        [],
        {
          'actor_id': 2,
          'checked_count': 1,
          'remove_ids': [15],
        },
        {
          'actor_id': 1,
          'checked_count': 2,
          'remove_ids': [15],
        },
        {
          'actor_id': 1,
          'checked_count': 1,
          'remove_ids': [15, 16],
        },
        {
          'actor_id': 1,
          'checked_count': 1,
          'remove_ids': ['15'],
        },
      ]) {
        run.trayReply = reply;
        await sync.reconcileDelivered(run.services);
      }
      expect(calls, isEmpty);
      run.trayReply = null;
      run.unread = false;
      run.trayGate = Completer<void>();
      final pending = sync.reconcileDelivered(run.services);
      await tester.pump();
      await sync.reconcileDelivered(run.services);
      expect(run.checks, hasLength(6));
      delivered.clear();
      await run.switchUser(tester);
      run.trayGate!.complete();
      await pending;
      expect(calls.single.method, 'clearDelivered');
      expect(run.checks, hasLength(6));
    },
  );

  testWidgets('T06-11 tray limits batches and ignores invalidated read state', (
    tester,
  ) async {
    final delivered = <int>[];
    final calls = watchNotificationTray(tester, delivered: delivered);
    final run = _Run()..showInbox = true;
    await run.start(tester);
    delivered.addAll(List.generate(101, (i) => i + 1));
    final sync = AirmiusNotificationSync.of(run.services);
    await sync.reconcileDelivered(run.services);
    expect(run.checks.map((request) => request.query.length), [101, 2]);
    expect(run.checks.last.query['delivered_ids[0]'], '101');
    run.trayGate = Completer<void>();
    run.unread = false;
    final pending = sync.reconcileDelivered(run.services);
    await tester.pump();
    sync.invalidate();
    run.trayGate!.complete();
    await pending;
    expect(run.checks, hasLength(3));
    expect(calls, isEmpty);
  });

  testWidgets('T06-10 clear delivered notices on account change, not refresh', (
    tester,
  ) async {
    final calls = watchNotificationTray(tester);
    final run = _Run();
    await run.start(tester);
    await run.services.authState.refreshUser();
    await tester.pumpAndSettle();
    expect(calls, isEmpty);
    await run.switchUser(tester);
    expect(calls.map((call) => call.method), ['clearDelivered']);
    expect(calls.single.arguments, isNull);
    run.status = 404;
    run.opened
      ..add(_push)
      ..add(_push);
    await tester.pumpAndSettle();
    expect(run.reads, 1);
    expect(run.invoices, 0);
    expect(find.byType(ShellScreen), findsOneWidget);
    expect(find.byType(SnackBar), findsNothing);
  });

  testWidgets('T06-10 logout clears the tray and ignores guest taps', (
    tester,
  ) async {
    final calls = watchNotificationTray(tester);
    final run = _Run();
    await run.start(tester);
    run.foreground.add(_push);
    await tester.pumpAndSettle();
    expect(find.byType(SnackBarAction), findsOneWidget);
    await run.services.authState.signOut();
    await tester.pumpAndSettle();
    expect(calls.map((call) => call.method), ['clearDelivered']);
    expect(find.byType(SnackBarAction), findsNothing);
    run.opened.add(_push);
    await tester.pumpAndSettle();
    expect(run.reads, 0);
    expect(run.invoices, 0);
    expect(run.services.authState.phase, AirmiusAuthPhase.guest);
    for (final state in [
      AppLifecycleState.inactive,
      AppLifecycleState.hidden,
      AppLifecycleState.paused,
      AppLifecycleState.hidden,
      AppLifecycleState.inactive,
      AppLifecycleState.resumed,
    ]) {
      tester.binding.handleAppLifecycleStateChanged(state);
    }
    await tester.pumpAndSettle();
    expect(calls.map((call) => call.method), [
      'clearDelivered',
      'clearDelivered',
    ]);
    // A delivery may arrive while the guest page is already in front.
    calls.clear();
    await run.switchUser(tester);
    expect(calls.map((call) => call.method), ['clearDelivered']);
    expect(run.reads, 0);
    expect(run.invoices, 0);
  });

  testWidgets('T06-05 T06-10 expired push tap drops session and tray', (
    tester,
  ) async {
    final calls = watchNotificationTray(tester);
    final run = _Run()..status = 401;
    await run.start(tester);
    run.opened
      ..add(_push)
      ..add(_push);
    await tester.pumpAndSettle();
    expect(run.services.authState.phase, AirmiusAuthPhase.expired);
    expect(run.reads, 1);
    expect(run.invoices, 0);
    expect(find.textContaining('Private receipt'), findsNothing);
    expect(calls.map((call) => call.method), ['clearDelivered']);
    await run.switchUser(tester);
    expect(run.reads, 1);
    expect(run.invoices, 0);
  });

  testWidgets(
    'T06-05 T06-11 resume checks an older open detail without reading it again',
    (tester) async {
      final run = _Run()..showInbox = true;
      await run.start(tester);
      await tester.tap(find.byIcon(Icons.notifications_none).first);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Status A'));
      await tester.pumpAndSettle();
      expect(run.reads, 1);
      final before = run.pageGets;
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.paused);
      run.unread = true;
      run.older = true;
      await tester.pump(const Duration(seconds: 6));
      expect(run.pageGets, before);
      tester.binding.handleAppLifecycleStateChanged(AppLifecycleState.resumed);
      await tester.pumpAndSettle();
      expect(run.lookups, 1);
      expect(run.reads, 1);
      expect(find.text('Ungelesen'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('T06-11 an open read menu cannot reverse a concurrent read', (
    tester,
  ) async {
    final run = _Run()..showInbox = true;
    await run.start(tester);
    await tester.tap(find.byIcon(Icons.notifications_none).first);
    await tester.pumpAndSettle();
    await tester.tap(find.byType(PopupMenuButton<String>).first);
    await tester.pumpAndSettle();
    expect(find.text('Als gelesen markieren'), findsOneWidget);
    run.unread = false;
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Als gelesen markieren'));
    await tester.pumpAndSettle();
    expect(run.reads, 0);
    expect(find.text('Alle als gelesen markieren'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets(
    'T06-05 generic inbox links open the verified message and return',
    (tester) async {
      final run = _Run()..showInbox = true;
      await run.start(tester);
      run.opened
        ..add(_push)
        ..add(_push);
      await tester.pumpAndSettle();
      expect(run.reads, 1);
      expect(run.invoices, 0);
      expect(find.text('Konkreter Inhalt'), findsOneWidget);
      expect(find.text('Gelesen'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.byType(ShellScreen), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T06-05 T06-11 another tap opens only after a confirmed unread change',
    (tester) async {
      final run = _Run()..showInbox = true;
      await run.start(tester, initial: Future.value(_push));
      expect(run.reads, 1);
      expect(find.text('Konkreter Inhalt'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      run.opened.add(_push);
      await tester.pumpAndSettle();
      expect(run.reads, 1);
      expect(find.byType(ShellScreen), findsOneWidget);
      run.unread = true;
      run.opened
        ..add(_push)
        ..add(_push);
      await tester.pumpAndSettle();
      expect(run.reads, 2);
      expect(find.text('Konkreter Inhalt'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.byType(ShellScreen), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T06-10 a repeat tap recheck cannot mark or navigate after account switch',
    (tester) async {
      final run = _Run()..showInbox = true;
      await run.start(tester, initial: Future.value(_push));
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      run.unread = true;
      run.lookupGate = Completer<void>();
      final before = run.lookups;
      run.opened
        ..add(_push)
        ..add(_push);
      await tester.pump();
      expect(run.lookups, before + 1);
      await run.switchUser(tester);
      run.lookupGate!.complete();
      await tester.pumpAndSettle();
      expect(run.reads, 1);
      expect(run.unread, isTrue);
      expect(find.text('Konkreter Inhalt', skipOffstage: false), findsNothing);
      expect(find.byType(ShellScreen), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T06-11 open details track the other device without reading twice',
    (tester) async {
      final run = _Run()..showInbox = true;
      await run.start(tester);
      await tester.tap(find.byIcon(Icons.notifications_none).first);
      await tester.pumpAndSettle();
      await tester.tap(find.text('Status A'));
      await tester.pumpAndSettle();
      expect(run.reads, 1);
      expect(find.text('Gelesen'), findsOneWidget);
      final before = run.pageGets;
      run.unread = true;
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      expect(find.text('Ungelesen'), findsOneWidget);
      expect(run.pageGets, before + 1);
      await tester.tap(find.text('Als gelesen markieren'));
      await tester.pumpAndSettle();
      expect(run.reads, 2);
      expect(find.text('Gelesen'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      expect(find.text('Alle als gelesen markieren'), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T06-11 an unchanged badge count still updates the two rows in place',
    (tester) async {
      final run = _Run()..showInbox = true;
      await run.start(tester);
      await tester.tap(find.byIcon(Icons.notifications_none).first);
      await tester.pumpAndSettle();
      run.unread = false;
      run.secondUnread = true;
      final before = run.pageGets;
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      expect(run.pageGets, before + 1);
      await tester.tap(find.byType(PopupMenuButton<String>).first);
      await tester.pumpAndSettle();
      expect(find.text('Als ungelesen markieren'), findsOneWidget);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      run.secondUnread = false;
      await tester.pump(const Duration(seconds: 5));
      await tester.pumpAndSettle();
      expect(find.text('Alle als gelesen markieren'), findsNothing);
      expect(run.reads, 0);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T06-10 a late foreground and tap after switching accounts expose no previous target',
    (tester) async {
      final run = _Run();
      await run.start(tester);
      await run.switchUser(tester);
      run.status = 404;
      run.foreground
        ..add(_push)
        ..add(_push);
      await tester.pumpAndSettle();
      run.opened
        ..add(_push)
        ..add(_push);
      await tester.pumpAndSettle();
      expect(run.lookups, 1);
      expect(run.reads, 1);
      expect(run.invoices, 0);
      expect(find.textContaining('Private receipt'), findsNothing);
      expect(find.byType(SnackBar), findsNothing);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('T06-05 launch, duplicate tap, back and disposal', (
    tester,
  ) async {
    final run = _Run();
    await run.start(tester, initial: Future.value(_push));
    run.opened.add(_push);
    await tester.pumpAndSettle();
    expect(run.reads, 1);
    expect(run.invoices, 1);
    expect(find.textContaining('V-41'), findsWidgets);
    await tester.tap(find.byType(BackButton));
    await tester.pumpAndSettle();
    expect(find.byType(ShellScreen), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    expect(run.opened.hasListener, isFalse);
    expect(run.foreground.hasListener, isFalse);
  });

  testWidgets('T06-11 foreground opens only on tap and only once', (
    tester,
  ) async {
    final run = _Run();
    await run.start(tester);
    run.foreground
      ..add(_push)
      ..add(_push);
    await tester.pumpAndSettle();
    expect(run.lookups, 1);
    expect(run.reads, 0);
    expect(run.invoices, 0);
    expect(find.textContaining('Private receipt'), findsNothing);
    expect(find.text('Neue Benachrichtigung'), findsOneWidget);
    await tester.tap(find.byType(SnackBarAction));
    await tester.pumpAndSettle();
    expect(run.reads, 1);
    expect(run.invoices, 1);
    expect(find.textContaining('V-41'), findsWidgets);
    await run.switchUser(tester);
    expect(find.textContaining('V-41', skipOffstage: false), findsNothing);
    expect(find.byType(ShellScreen), findsOneWidget);
  });

  testWidgets('T06-10 changed account cancels an outstanding tap', (
    tester,
  ) async {
    final run = _Run()..readGate = Completer<void>();
    await run.start(tester);
    run.opened
      ..add(_push)
      ..add(_push);
    await tester.pump();
    expect(run.reads, 1);
    await run.switchUser(tester);
    run.readGate!.complete();
    await tester.pumpAndSettle();
    expect(run.invoices, 0);
    run.status = 404;
    run.opened.add(_push);
    await tester.pumpAndSettle();
    expect(run.reads, 2);
    expect(run.invoices, 0);
    expect(find.byType(SnackBar), findsNothing);
  });

  testWidgets('T06-10 delayed initial push stays with the previous session', (
    tester,
  ) async {
    final run = _Run();
    final initial = Completer<RemoteMessage?>();
    await run.start(tester, initial: initial.future);
    await run.switchUser(tester);
    initial.complete(_push);
    run.opened.add(
      const RemoteMessage(
        data: {'deep_link': 'airmius://auth/callback?token=wrong-user'},
      ),
    );
    await tester.pumpAndSettle();
    expect(run.services.authState.session?.token, 'local-2');
    expect(run.reads, 0);
    expect(run.invoices, 0);
  });

  testWidgets(
    'T06-10 iOS foreground uses localized hints only after ownership check',
    (tester) async {
      final run = _Run();
      await run.start(tester);
      run.foreground
        ..add(_push)
        ..add(_push);
      await tester.pumpAndSettle();
      expect(run.lookups, 1);
      expect(find.text('Neue Benachrichtigung'), findsOneWidget);
      expect(find.textContaining('Private receipt'), findsNothing);
      await run.switchUser(tester);
      run.status = 404;
      run.foreground.add(_push);
      await tester.pumpAndSettle();
      expect(run.lookups, 2);
      expect(run.reads, 0);
      expect(find.byType(SnackBar), findsNothing);
      expect(find.textContaining('Private receipt'), findsNothing);
    },
    variant: TargetPlatformVariant.only(TargetPlatform.iOS),
  );

  testWidgets('T06-11 already read and invalid deliveries stay silent', (
    tester,
  ) async {
    final run = _Run()..unread = false;
    await run.start(tester);
    run.foreground.add(_push);
    run.opened.add(const RemoteMessage(data: {'notification_id': '0'}));
    await tester.pumpAndSettle();
    expect(run.lookups, 1);
    expect(run.reads, 0);
    expect(find.byType(SnackBar), findsNothing);
  });

  testWidgets(
    'T06-05 retry a transient failure without opening an unchecked link',
    (tester) async {
      final run = _Run()..status = 503;
      await run.start(tester);
      run.opened.add(_push);
      await tester.pumpAndSettle();
      expect(run.invoices, 0);
      expect(find.text('Erneut versuchen'), findsWidgets);
      run.status = 200;
      await tester.tap(find.byType(SnackBarAction));
      await tester.pumpAndSettle();
      expect(run.invoices, 1);
    },
  );
}
