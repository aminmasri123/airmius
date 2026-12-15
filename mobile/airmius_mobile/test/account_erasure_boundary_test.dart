import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store_base.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/account_management_screen.dart';
import 'package:airmius/screens/admin_members_screen.dart';
import 'package:airmius/screens/privacy_data_erasure_sheet.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

class _Store implements AirmiusPreferencesStore {
  final values = <String, String>{};
  @override
  Future<String?> readString(String key) async => values[key];
  @override
  Future<void> writeString(String key, String value) async {
    values[key] = value;
  }
}

class _Api implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  Iterable<AirmiusApiRequest> get deletes =>
      requests.where((r) => r.method == 'DELETE');
  bool removed = false;
  bool child = false;
  bool erased = false;
  Completer<void>? deleting;
  int id = 1;

  AirmiusJson get profile => {
    'id': id,
    'name': 'QA Test',
    'email': 'qa$id@airmius.test',
    'roles': ['admin'],
    'role': 'admin',
    'two_factor_enabled': true,
    'permissions': ['system.manage', 'users.view', 'users.delete'],
    if (child) ...{
      'name': erased ? 'QA 1' : 'QA Child',
      'roles': [erased ? 'minor_pending_consent' : 'minor_player'],
      'role': erased ? 'minor_pending_consent' : 'minor_player',
      'permissions': [],
      if (!erased) ...{
        'first_name': 'QA',
        'last_name': 'Child',
        'birth_date': '${DateTime.now().year - 13}-03-05',
        'gender': 'not_specified',
        'country': 'DE',
        'guardian_email': 'qa-parent@airmius.test',
      },
    },
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.path == '/api/v1/privacy/data-erasure' && child) erased = true;
    if (request.path == '/api/v1/account' && deleting != null) {
      await deleting!.future;
    }
    if (request.path == '/api/v1/account' &&
        request.body?['code'] == '000000') {
      return const AirmiusApiResponse(
        statusCode: 422,
        body: '{"errors":{"code":["Code abgelehnt"]}}',
      );
    }
    if (request.path == '/api/v1/admin/members/3' &&
        request.method == 'DELETE') {
      removed = true;
    }
    final data = switch (request.path) {
      '/api/v1/me' => profile,
      '/api/v1/me/sessions' => [],
      '/api/v1/admin/members' => {
        'users': {
          'last_page': 1,
          'data': [
            profile,
            if (!removed)
              {
                ...profile,
                'id': 3,
                'email': 'target@airmius.test',
                'can_delete': true,
              },
            {
              ...profile,
              'id': 4,
              'email': 'control@airmius.test',
              'can_delete': false,
            },
          ],
        },
      },
      _ => {'deleted': true, 'message': 'OK'},
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

class _Case {
  final api = _Api();
  final store = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: api,
    tokenStore: store,
    pushDeviceStore: _Store(),
  );

  Future<void> switchUser(int id) async {
    api.id = id;
    await store.write(
      AirmiusSession(
        token: 'local$id',
        locale: 'de',
        user: AirmiusUser.fromJson(api.profile),
      ),
    );
    await services.authState.restore();
    expect(services.authState.session?.token, 'local$id');
  }

  Future<void> open(WidgetTester tester, Widget screen) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetDevicePixelRatio);
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(services.authState.dispose);
    await switchUser(1);
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.de,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: services,
          child: MaterialApp(
            locale: const Locale('de'),
            supportedLocales: AirmiusLanguage.values.map((l) => l.locale),
            localizationsDelegates: GlobalMaterialLocalizations.delegates,
            home: screen,
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
  }
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
  if (find.byType(SnackBar).evaluate().isNotEmpty) {
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
  }
}

Future<void> _request(WidgetTester tester, _Case run) async {
  await run.open(
    tester,
    const AccountManagementScreen(initialSection: 'delete'),
  );
  await tester.enterText(find.byType(TextField).last, 'qa-password');
  await _tap(tester, find.text('Löschcode anfordern'));
  expect(
    run.api.requests
        .where((r) => r.path == '/api/v1/account/deletion-code')
        .single
        .body,
    {'password': 'qa-password'},
  );
}

Future<void> _confirm(WidgetTester tester) => _tap(
  tester,
  find.descendant(
    of: find.byType(AlertDialog),
    matching: find.byType(FilledButton),
  ),
);

void main() {
  test(
    'T02-08 T02-09 T33-06 codes, identity and deletion requests never enter offline storage',
    () async {
      final store = _Store();
      final api = _Api();
      final queue =
          AirmiusQueuedTransport(
              inner: api,
              store: store,
              timeout: const Duration(seconds: 1),
            )
            ..bindSession(
              AirmiusSession(
                token: 'local1',
                locale: 'de',
                user: AirmiusUser.fromJson(api.profile),
              ),
            )
            ..offline = true;
      final client = AirmiusApiClient(
        transport: queue,
        baseUrl: 'https://example.test',
        token: 'local1',
      );
      final attempts = <Future<dynamic> Function()>[
        () => client.requestDataErasureCode(
          identity: 'qa-password',
          categories: ['content'],
        ),
        () => client.erasePersonalData(code: '123456', categories: ['content']),
        () => client.requestAccountDeletionCode(password: 'qa-password'),
        () => client.deleteAccount(code: '123456'),
        () => client.adminDeleteMember(3),
        () => client.adminSendInactivityNotice(3, 'first'),
      ];
      final rejected = <int>[];
      for (final request in attempts) {
        try {
          await request();
        } on AirmiusApiException catch (error) {
          rejected.add(error.statusCode);
        }
      }
      expect(queue.queue.map((q) => q.request.path), isEmpty);
      expect(rejected, List.filled(attempts.length, 503));
      expect(store.values.values.join(), isNot(contains('qa-password')));
      expect(api.requests, isEmpty);
    },
  );

  test('T02-08 T33-06 old deletion jobs are discarded on restore', () async {
    final store = _Store();
    final api = _Api();
    store.values[AirmiusQueuedTransport.defaultStorageKey] = jsonEncode([
      for (final path in [
        '/api/v1/privacy/data-erasure-code',
        '/api/v1/privacy/data-erasure',
        '/api/v1/admin/members/3',
      ])
        {
          'owner_user_id': 1,
          'request': {
            'path': path,
            'method': path.endsWith('/3') ? 'DELETE' : 'POST',
            'body': {'identity': 'qa-password'},
          },
        },
    ]);
    final queue =
        AirmiusQueuedTransport(
          inner: api,
          store: store,
          timeout: const Duration(seconds: 1),
        )..bindSession(
          AirmiusSession(
            token: 'local1',
            locale: 'de',
            user: AirmiusUser.fromJson(api.profile),
          ),
        );
    expect(await queue.flush(), isEmpty);
    expect(api.requests, isEmpty);
    expect(store.values[AirmiusQueuedTransport.defaultStorageKey], '[]');
  });

  testWidgets('T02-09 delayed success cannot sign out a later login', (
    tester,
  ) async {
    final run = _Case();
    run.api.deleting = Completer<void>();
    await _request(tester, run);
    await tester.enterText(find.byType(TextField).last, '123456');
    await _tap(tester, find.text('Konto endgültig löschen'));
    await tester.tap(
      find.descendant(
        of: find.byType(AlertDialog),
        matching: find.byType(FilledButton),
      ),
    );
    await tester.pump(const Duration(milliseconds: 400));
    expect(run.api.deletes.single.path, '/api/v1/account');
    await run.switchUser(2);
    run.api.deleting!.complete();
    await tester.pumpAndSettle();
    expect(run.services.authState.user?.id, 2);
    expect((await run.store.read())?.token, 'local2');
  });

  testWidgets(
    'T02-09 incorrect code keeps the login, confirmed deletion ends it',
    (tester) async {
      final run = _Case();
      await _request(tester, run);
      for (final code in ['000000', '123456']) {
        await tester.enterText(find.byType(TextField).last, code);
        await _tap(tester, find.text('Konto endgültig löschen'));
        await _confirm(tester);
        expect(run.api.deletes.last.path, '/api/v1/account');
        expect(run.api.deletes.last.body, {'code': code});
        if (code == '000000') expect(run.services.authState.user?.id, 1);
      }
      expect(run.services.authState.session, isNull);
      expect(await run.store.read(), isNull);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets('T02-09 switching accounts invalidates the open confirmation', (
    tester,
  ) async {
    final run = _Case();
    await _request(tester, run);
    await tester.enterText(find.byType(TextField).last, '123456');
    await _tap(tester, find.text('Konto endgültig löschen'));
    await run.switchUser(2);
    await _confirm(tester);
    expect(run.api.deletes, isEmpty);
    expect(run.services.authState.user?.id, 2);
  });

  for (final switched in [true, false]) {
    testWidgets(
      'T33-06 exact admin target and permission, account changed $switched',
      (tester) async {
        final run = _Case();
        await run.open(tester, const AdminMembersScreen());
        final trash = find.byIcon(Icons.delete_outline);
        await _tap(tester, trash.first);
        expect(find.textContaining('target@airmius.test'), findsWidgets);
        if (switched) await run.switchUser(2);
        await _confirm(tester);
        if (switched) {
          expect(run.api.deletes, isEmpty);
        } else {
          expect(run.api.deletes.single.path, '/api/v1/admin/members/3');
          expect(find.textContaining('target@airmius.test'), findsNothing);
          expect(find.textContaining('control@airmius.test'), findsWidgets);
          expect(trash, findsNothing);
        }
      },
    );
  }

  for (final (switched, category) in [
    (true, 'content'),
    (false, 'content'),
    (false, 'profile'),
  ]) {
    testWidgets('T02-08 only selected $category, account changed $switched', (
      tester,
    ) async {
      final run = _Case();
      run.api.child = category == 'profile';
      await run.open(
        tester,
        Scaffold(
          body: Builder(
            builder: (context) => TextButton(
              onPressed: () => showModalBottomSheet<void>(
                context: context,
                isScrollControlled: true,
                builder: (_) => DataErasureSheet(
                  client: run.services.clientForSession(
                    run.services.authState.session,
                  ),
                  usesSocialLogin: false,
                  accountEmail: 'qa1@airmius.test',
                  categoryKeys: const ['content', 'profile'],
                ),
              ),
              child: const Text('Öffnen'),
            ),
          ),
        ),
      );
      await _tap(tester, find.text('Öffnen'));
      if (run.api.child) {
        expect(run.services.authState.user!.isProfileIncomplete, isFalse);
      }
      await _tap(
        tester,
        find.byType(CheckboxListTile).at(run.api.child ? 1 : 0),
      );
      await tester.enterText(find.byType(TextField).first, 'qa-password');
      await _tap(tester, find.byIcon(Icons.mark_email_read_outlined));
      expect(
        run.api.requests
            .where((r) => r.path == '/api/v1/privacy/data-erasure-code')
            .single
            .body,
        {
          'categories': [category],
          'identity': 'qa-password',
        },
      );
      await tester.enterText(find.byType(TextField).last, '123456');
      await _tap(tester, find.byIcon(Icons.delete_forever_outlined));
      if (switched) await run.switchUser(2);
      await _confirm(tester);
      final requests = run.api.requests.where(
        (r) => r.path == '/api/v1/privacy/data-erasure',
      );
      if (switched) {
        expect(requests, isEmpty);
      } else {
        expect(requests.single.body, {
          'categories': [category],
          'code': '123456',
        });
        expect(find.byType(DataErasureSheet), findsNothing);
      }
      expect(run.services.authState.user?.id, switched ? 2 : 1);
      if (run.api.child) {
        final after = run.services.authState.user!;
        expect(after.requiresGuardianConsent, isTrue);
        expect(after.isProfileIncomplete, isTrue);
        expect(after.guardianEmail, isNull);
        expect(after.birthDate, isNull);
        expect((await run.store.read())?.user?.requiresGuardianConsent, isTrue);
      }
    });
  }
}
