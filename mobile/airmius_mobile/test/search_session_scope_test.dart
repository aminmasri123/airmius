import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_device_registry.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_membership_management_screen.dart';
import 'package:airmius/screens/global_search_screen.dart';
import 'package:airmius/screens/file_preview_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

const _origin = 'http://127.0.0.1:44936';

class _LoopbackHttp extends HttpOverrides {}

class _LocalStore implements AirmiusPreferencesStore, AirmiusPushTokenProvider {
  final values = <String, String>{
    AirmiusPushDeviceRegistry.optInStorageKey: 'false',
  };
  @override
  Future<String?> readString(String key) async => values[key];
  @override
  Future<void> writeString(String key, String value) async {
    values[key] = value;
  }

  @override
  Future<AirmiusPushToken?> currentToken() async => null;
  @override
  Future<AirmiusPushToken?> requestToken() async => null;
}

class _Search implements AirmiusApiTransport {
  _Search(this.tester, {this.live = false});
  final WidgetTester tester;
  final bool live;
  final store = _LocalStore();
  final paths = <String>[];
  final searches = <String>[];
  final pending = <(AirmiusApiRequest, Completer<AirmiusApiResponse>)>[];
  final clubsOnly = ValueNotifier(false);
  bool allowed = true;
  bool disconnected = false;
  Completer<AirmiusApiResponse>? slow;
  late final queue = AirmiusQueuedTransport(
    inner: this,
    timeout: const Duration(seconds: 30),
    maxRetries: 0,
    store: store,
  );
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: _origin,
      enableOfflineQueue: false,
    ),
    transport: queue,
    tokenStore: AirmiusMemoryTokenStore(),
    pushTokenProvider: store,
    pushDeviceStore: store,
  );
  AirmiusAuthState get auth => services.authState;

  Future<AirmiusApiResponse> _http(AirmiusApiRequest request) =>
      HttpOverrides.runWithHttpOverrides(
        () => const AirmiusHttpTransport(baseUrl: _origin).send(request),
        _LoopbackHttp(),
      );
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    if (request.path == '/api/v1/search') searches.add(request.query['q']!);
    if (live) {
      if (request.path == '/api/v1/me' ||
          request.path == '/api/v1/auth/logout') {
        return _http(request);
      }
      final output = Completer<AirmiusApiResponse>();
      pending.add((request, output));
      return output.future;
    }
    final first = request.headers['Authorization'] == 'Bearer first';
    if (request.path == '/api/v1/me') {
      return _ok({
        'data': {
          'id': first ? 1 : 2,
          'name': 'QA',
          'role': allowed ? 'club_admin' : 'player',
          'roles': [allowed ? 'club_admin' : 'player'],
        },
      });
    }
    if (request.path == '/api/v1/saved-views') {
      return _ok({
        'data': [
          {
            'id': first ? 8 : 9,
            'workspace': 'global_search',
            'name': first ? 'Eigene Suche' : 'Andere Suche',
            'configuration': {'query': 'Geheim'},
          },
        ],
      });
    }
    if (request.path == '/api/v1/search') {
      if (disconnected) throw const SocketException('No connection');
      if (slow != null) return slow!.future;
      return _ok({
        'results': [
          if (allowed && first)
            {
              'id': 45,
              'type': 'file',
              'title': 'Privates Protokoll',
              'subtitle': 'Nur für A',
            },
          {'id': 19, 'type': 'club', 'title': 'Verein 19'},
        ],
      });
    }
    return _ok({'data': []});
  }

  AirmiusApiResponse _ok(AirmiusJson body) =>
      AirmiusApiResponse(statusCode: 200, body: jsonEncode(body));
  Future<void> login(String token) async {
    if (live) {
      await tester.runAsync(() => auth.signInWithToken(token: token));
    } else {
      await auth.signInWithToken(token: token);
    }
    expect(auth.session?.token == token, isTrue);
  }

  Future<void> open({String token = 'first', double width = 390}) async {
    await tester.binding.setSurfaceSize(Size(width, 900));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await login(token);
    await tester.pumpWidget(
      AirmiusServicesScope(
        container: services,
        child: AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: MaterialApp(
            home: ValueListenableBuilder<bool>(
              valueListenable: clubsOnly,
              builder: (_, restricted, _) =>
                  GlobalSearchScreen(clubsAndTeamsOnly: restricted),
            ),
          ),
        ),
      ),
    );
    await settle();
  }

  Future<void> settle() async {
    await tester.pump();
    while (pending.isNotEmpty) {
      final (request, completer) = pending.removeAt(0);
      final response = await tester.runAsync(() => _http(request));
      expect(response!.headers['x-airmius-browser-qa'], 'isolated-sqlite');
      expect(
        response.statusCode,
        inInclusiveRange(200, 299),
        reason: request.path,
      );
      completer.complete(response);
      await tester.pump();
    }
    await tester.pumpAndSettle();
  }

  Future<void> query(String text) async {
    await tester.enterText(find.byType(TextField), text);
    await tester.pump(const Duration(milliseconds: 330));
    await settle();
  }

  Future<void> tap(Finder finder) async {
    await tester.ensureVisible(finder);
    await tester.pumpAndSettle();
    await tester.tap(finder);
    await settle();
  }
}

void main() {
  final seed = Platform.environment['QA_SEARCH_R38'];
  if (seed != null) {
    testWidgets(
      'T34-05 local Laravel two club invoices, offline switch and re-login',
      (tester) async {
        final fixture = jsonDecode(seed) as AirmiusJson;
        final suffix = fixture['suffix'];
        expect(fixture['manager'], 'plans-manager-$suffix@airmius.test');
        final search = _Search(tester, live: true);
        await search.open(token: fixture['viewOne'], width: 1440);
        final owner = search.auth.user!.id;
        final name = 'Eigene Rechnungen $suffix';
        await search.query(suffix);
        await search.tap(find.text('Ansicht speichern'));
        await tester.enterText(
          find.descendant(
            of: find.byType(AlertDialog),
            matching: find.byType(TextField),
          ),
          name,
        );
        await search.tap(find.text('Speichern'));
        expect(find.text(name), findsOneWidget);
        for (final (club, invoice) in [('club', 'fee'), ('second', 'feeB')]) {
          final clubId = fixture[club]['id'];
          final invoiceId = fixture[invoice]['id'];
          final label = fixture[invoice]['number'] as String;
          await search.tap(find.text(label));
          final target = tester.widget<ClubMembershipManagementScreen>(
            find.byType(ClubMembershipManagementScreen, skipOffstage: false),
          );
          expect(target.initialClubId, clubId);
          expect(target.initialInvoiceId, invoiceId);
          expect(find.textContaining(label), findsWidgets);
          expect(
            search.paths,
            contains('/api/v1/clubs/$clubId/billing/invoices/$invoiceId'),
          );
          if (invoice == 'feeB') search.queue.offline = true;
          for (
            var i = 0;
            i < 3 && find.byType(GlobalSearchScreen).evaluate().isEmpty;
            i++
          ) {
            await tester.binding.handlePopRoute();
            await search.settle();
          }
          expect(find.byType(GlobalSearchScreen), findsOneWidget);
        }
        for (final key in ['fee', 'feeB']) {
          expect(find.text(fixture[key]['number']), findsNothing);
        }
        expect(find.textContaining('aktive Verbindung'), findsOneWidget);
        search.queue.offline = false;
        await tester.runAsync(() => search.auth.signOut());
        await search.settle();
        expect(find.text(name), findsNothing);
        await search.login(fixture['otherToken']);
        await search.settle();
        expect(search.auth.user!.id, isNot(owner));
        expect(find.text(name), findsNothing);
        expect(find.text(suffix), findsNothing);
        await search.query(suffix);
        for (final key in ['fee', 'feeB']) {
          expect(find.text(fixture[key]['number']), findsNothing);
        }
        await search.login(fixture['viewTwo']);
        await search.settle();
        expect(search.auth.user!.id, owner);
        expect(find.text(name), findsOneWidget);
        expect(find.text(suffix), findsNothing);
        await search.tap(find.text(name));
        await tester.pump(const Duration(milliseconds: 330));
        await search.settle();
        for (final key in ['fee', 'feeB']) {
          expect(find.text(fixture[key]['number']), findsOneWidget);
        }
        final label = fixture['fee']['number'] as String;
        await search.tap(find.text(label));
        expect(find.textContaining(label), findsWidgets);
        await tester.runAsync(
          () => search.auth.refreshUser(inBackground: true),
        );
        await search.settle();
        expect(find.textContaining(label), findsNothing);
        expect(find.byType(GlobalSearchScreen), findsOneWidget);
      },
    );
  }
  testWidgets(
    'T34-05 a late private response and pending query cannot enter a different account',
    (tester) async {
      final search = _Search(tester);
      await search.open();
      search.slow = Completer<AirmiusApiResponse>();
      await search.query('Geheim');
      expect(search.searches, ['Geheim']);
      await search.login('second');
      await search.settle();
      search.slow!.complete(
        search._ok({
          'results': [
            {'type': 'file', 'title': 'Vertraulich A', 'id': 5},
          ],
        }),
      );
      await search.settle();
      expect(find.text('Vertraulich A'), findsNothing);
      expect(find.text('Eigene Suche'), findsNothing);
      expect(find.text('Geheim'), findsNothing);
      expect(find.text('Andere Suche'), findsOneWidget);
      await tester.enterText(find.byType(TextField), 'Nur B');
      await search.login('first');
      await tester.pump(const Duration(milliseconds: 350));
      await search.settle();
      expect(search.searches, ['Geheim']);
    },
  );
  testWidgets('T34-05 old results are rechecked on back and after role loss', (
    tester,
  ) async {
    final search = _Search(tester);
    await search.open(width: 768);
    await search.query('Geheim');
    await search.tap(find.text('Privates Protokoll'));
    expect(find.byType(FilePreviewScreen), findsOneWidget);
    search.allowed = false;
    await tester.binding.handlePopRoute();
    await search.settle();
    expect(find.text('Privates Protokoll'), findsNothing);
    expect(search.searches, ['Geheim', 'Geheim']);
    search.allowed = true;
    await search.query('Geheim2');
    await search.tap(find.text('Privates Protokoll'));
    search.allowed = false;
    await search.auth.validateSession();
    await search.settle();
    expect(search.auth.user!.role, 'player');
    expect(find.byType(FilePreviewScreen), findsNothing);
    expect(find.text('Privates Protokoll'), findsNothing);
    expect(find.text('Geheim2'), findsNothing);
  });
  testWidgets(
    'T34-05 reset query and results when switching directory and global modes',
    (tester) async {
      final search = _Search(tester);
      await search.open();
      await search.query('Geheim');
      search.clubsOnly.value = true;
      await search.settle();
      expect(find.text('Geheim'), findsNothing);
      expect(find.text('Privates Protokoll'), findsNothing);
      await search.query('Sport');
      expect(find.text('Verein 19'), findsOneWidget);
      expect(find.text('Privates Protokoll'), findsNothing);
      search.clubsOnly.value = false;
      await search.settle();
      expect(find.text('Sport'), findsNothing);
      expect(find.text('Privates Protokoll'), findsNothing);
    },
  );
  testWidgets(
    'T34-05 session expiry closes save and rename dialogs before the next account',
    (tester) async {
      final search = _Search(tester);
      await search.open();
      for (final rename in [false, true]) {
        await search.tap(
          rename
              ? find.byTooltip('Ansicht umbenennen · Eigene Suche')
              : find.text('Ansicht speichern'),
        );
        expect(find.byType(AlertDialog), findsOneWidget);
        await tester.enterText(
          find.descendant(
            of: find.byType(AlertDialog),
            matching: find.byType(TextField),
          ),
          'Privat',
        );
        await search.auth.expireSession('first');
        await search.settle();
        expect(find.byType(AlertDialog), findsNothing);
        expect(find.text('Privat'), findsNothing);
        await search.login('first');
        await search.settle();
      }
    },
  );
  testWidgets(
    'T34-05 failed connection clears stale details on back until explicit retry',
    (tester) async {
      final search = _Search(tester);
      await search.open();
      await search.query('Geheim');
      await search.tap(find.text('Privates Protokoll'));
      search.disconnected = true;
      await tester.binding.handlePopRoute();
      await search.settle();
      expect(find.text('Privates Protokoll'), findsNothing);
      expect(search.queue.queue, isEmpty);
      search.disconnected = false;
      await search.tap(find.text('Erneut suchen'));
      expect(find.text('Privates Protokoll'), findsOneWidget);
    },
  );
  testWidgets(
    'T34-05 offline rename and delete never persist private search changes',
    (tester) async {
      final search = _Search(tester);
      await search.open();
      await search.tap(find.byTooltip('Ansicht umbenennen · Eigene Suche'));
      await tester.enterText(find.byType(TextFormField), 'Privater Name');
      search.queue.offline = true;
      await search.tap(find.text('Speichern'));
      expect(search.queue.queue, isEmpty);
      expect(find.byType(AlertDialog), findsOneWidget);
      expect(
        find.textContaining('Bitte prüfe deine Verbindung'),
        findsOneWidget,
      );
      await search.tap(find.text('Abbrechen'));
      final chip = find.widgetWithText(InputChip, 'Eigene Suche');
      tester.widget<InputChip>(chip).onDeleted!();
      await search.settle();
      expect(chip, findsOneWidget);
      expect(search.queue.queue, isEmpty);
      expect(
        search.store.values.values.join(),
        isNot(contains('Privater Name')),
      );
    },
  );
  testWidgets(
    'T34-05 offline create never persists private search and queue leaves other work intact',
    (tester) async {
      final search = _Search(tester);
      await search.open();
      await search.query('Geheim');
      search.queue.offline = true;
      await search.services.repositories.search.createSavedView(
        workspace: 'files',
        name: 'Files',
        configuration: {'query': 'PDF'},
      );
      expect(search.queue.queue, hasLength(1));
      await search.tap(find.text('Ansicht speichern'));
      await tester.enterText(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.byType(TextField),
        ),
        'Privat',
      );
      await search.tap(find.text('Speichern'));
      expect(search.queue.queue, hasLength(1));
      expect(search.store.values.values.join(), isNot(contains('Geheim')));
      expect(find.textContaining('aktive Verbindung'), findsOneWidget);
    },
  );
}
