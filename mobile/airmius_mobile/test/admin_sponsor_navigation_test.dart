import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/sponsor_management_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

import 'package:airmius/core/sponsor_contract_client.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

class _Partners extends AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  bool revoked = false;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.method == 'PUT') {
      revoked = true;
      return const AirmiusApiResponse(
        statusCode: 403,
        body: '{"message":"Forbidden"}',
      );
    }
    const original = {'id': 1, 'name': 'Verein Süd', 'can_edit_sponsors': true};
    final match = request.query['club_query'] == '#101';
    final page = int.parse(request.query['page'] ?? '1');
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'clubs': [
          if (!match) original,
          {...original, 'id': 101},
        ],
        'pagination': {
          'sponsors': {'current_page': page, 'total': 26, 'last_page': 2},
          'clubs': {'current_page': 1, 'total': match ? 1 : 2, 'last_page': 1},
        },
        'can': {'create_global': false},
        'data': [
          {
            'id': 9,
            'club_id': 1,
            'club': original,
            'scope': 'club',
            'name': 'Partner $page',
            'can_edit': !revoked,
            'contract_file_name': 'alt.pdf',
          },
        ],
      }),
    );
  }
}

void main() {
  testWidgets('Equal club names, late sponsor, cancel and revoked change', (
    tester,
  ) async {
    await tester.binding.setSurfaceSize(const Size(320, 700));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    final transport = _Partners();
    final services = AirmiusServiceContainer(
      environment: const AirmiusAppEnvironment(
        apiBaseUrl: 'https://example.test',
        enableOfflineQueue: false,
      ),
      transport: transport,
      tokenStore: AirmiusMemoryTokenStore(),
    );
    addTearDown(services.authState.dispose);
    await tester.pumpWidget(
      AirmiusScope(
        language: AirmiusLanguage.en,
        setLanguage: (_) {},
        child: AirmiusServicesScope(
          container: services,
          child: const MaterialApp(home: SponsorManagementScreen()),
        ),
      ),
    );
    await tester.pumpAndSettle();
    Future<void> tap(Finder item) async {
      await tester.ensureVisible(item);
      await tester.pumpAndSettle();
      await tester.tap(item);
      await tester.pumpAndSettle();
    }

    Finder inList(String name, Finder item) =>
        find.descendant(of: find.byKey(ValueKey(name)), matching: item);

    await tap(inList('sponsor-search', find.byTooltip('Next page')));
    expect(find.text('Partner 2'), findsOneWidget);
    await tap(find.byIcon(Icons.edit_outlined));
    await tester.pageBack();
    await tester.pumpAndSettle();
    expect(transport.requests.last.query['page'], '2');
    await tap(find.byIcon(Icons.edit_outlined));
    await tap(find.byKey(const ValueKey('sponsor-club-picker')));
    expect(find.text('Verein Süd'), findsNWidgets(2));
    expect(find.text('#1'), findsOneWidget);
    expect(find.text('#101'), findsOneWidget);
    await tester.enterText(
      inList('club-search', find.byType(TextFormField)),
      '#101',
    );
    await tester.testTextInput.receiveAction(TextInputAction.search);
    await tester.pumpAndSettle();
    expect(transport.requests.last.query['club_query'], '#101');
    expect(find.text('#1'), findsNothing);
    await tap(
      find.descendant(of: find.byType(ListTile), matching: find.text('#101')),
    );
    expect(find.text('#101'), findsOneWidget);
    await tap(find.byIcon(Icons.save_outlined));
    expect(
      transport.requests.singleWhere((r) => r.method == 'PUT').body?['club_id'],
      101,
    );
    expect(transport.requests.last.query['page'], '2');
    expect(find.byIcon(Icons.edit_outlined), findsNothing);
    expect(find.text('alt.pdf'), findsNothing);
    expect(tester.takeException(), isNull);
  });
  test(
    'Contract download uses current attachment bytes and name, denies redirects, lost access and HTML',
    () async {
      final api = AirmiusApiClient(
        baseUrl: 'https://example.test/api/v1',
        transport: _Partners(),
        token: 'test-token',
      );
      Future<String> get(int code, String disposition) async {
        final result = await downloadSponsorContract(
          api,
          42,
          transport: MockClient((request) async {
            expect(request.url.path, '/api/v1/sponsor-management/42/contract');
            expect(request.headers['Authorization'], 'Bearer test-token');
            expect(request.followRedirects, isFalse);
            return http.Response(
              'new-pdf',
              code,
              headers: {'content-disposition': disposition},
            );
          }),
        );
        expect(result.bytes, 'new-pdf'.codeUnits);
        return result.name;
      }

      expect(await get(200, 'attachment; filename="new.pdf"'), 'new.pdf');
      expect(
        await get(
          200,
          "attachment; filename=new.pdf; filename*=UTF-8''S%C3%BCd.pdf",
        ),
        'Süd.pdf',
      );
      for (final code in [302, 403]) {
        await expectLater(get(code, ''), throwsA(isA<AirmiusApiException>()));
      }
      await expectLater(get(200, ''), throwsStateError);
      await expectLater(
        get(200, 'attachment; filename="../x.pdf"'),
        throwsStateError,
      );
    },
  );
}
