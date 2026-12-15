import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_profile_editor_screen.dart';
import 'package:airmius/widgets/airmius_widgets.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Review implements AirmiusApiTransport {
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: AirmiusMemoryTokenStore(),
    transport: this,
  );
  int userId = 1;
  bool revoked = false;
  String status = 'rejected';
  String number = 'VR-OLD';
  Completer<void>? wait;
  final updates = <AirmiusApiRequest>[];

  Future<void> login(int id) async {
    userId = id;
    await services.authState.signInWithToken(token: 'local-$id');
    expect(services.authState.user?.id, id);
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path == '/api/v1/me') {
      return AirmiusApiResponse(
        statusCode: 200,
        body: jsonEncode({
          'data': {'id': userId, 'name': 'Lokales Konto'},
        }),
      );
    }
    final id = int.parse(request.path.split('/').last);
    final legal =
        request.headers['Authorization'] == 'Bearer local-1' &&
        !revoked &&
        id == 7;
    if (request.method == 'PUT') {
      updates.add(request);
      if (!legal) {
        return const AirmiusApiResponse(
          statusCode: 403,
          body: '{"message":"Keine Berechtigung"}',
        );
      }
      if (request.body?.containsKey('official_club_number') == true) {
        number = request.body!['official_club_number'] as String;
        status = 'pending_verification';
      }
      return const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"id":7}}',
      );
    }
    if (legal && wait != null) await wait!.future;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'id': id,
          'name': legal ? 'Verein Nord' : 'Nur Profil',
          'country': 'DE',
          'can_manage': true,
          'can_edit_club_profile': true,
          'can_edit_club_legal': legal,
          'can_edit_club_contact': false,
          'can_edit_club_branding': false,
          'verification_status': status,
          'profile': {
            'id': id,
            'requested_official_club_number': number,
            'verification_notes': status == 'rejected'
                ? 'Bitte Nummer korrigieren'
                : null,
            'official_club_number': status == 'verified' ? 'VR-ACCEPTED' : null,
          },
        },
      }),
    );
  }

  Widget screen(int club) => AirmiusScope(
    language: AirmiusLanguage.de,
    setLanguage: (_) {},
    child: AirmiusServicesScope(
      container: services,
      child: MaterialApp(home: ClubProfileEditorScreen(initialClubId: club)),
    ),
  );
}

final number = find.byKey(const ValueKey('club-verification-number'));
String? currentNumber(WidgetTester tester) =>
    tester.widget<AirmiusTextField>(number).controller?.text;
Future<void> save(WidgetTester tester) async {
  final button = find.text('Speichern');
  FocusManager.instance.primaryFocus?.unfocus();
  await tester.pumpAndSettle();
  await tester.ensureVisible(button);
  await tester.pumpAndSettle();
  await tester.tap(button);
  await tester.pumpAndSettle();
}

Future<_Review> _open(
  WidgetTester tester, {
  String status = 'rejected',
  Completer<void>? wait,
}) async {
  tester.view.physicalSize = const Size(390, 844);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final api = _Review()
    ..status = status
    ..wait = wait;
  addTearDown(api.services.authState.dispose);
  await api.login(1);
  await tester.pumpWidget(api.screen(7));
  if (wait == null) await tester.pumpAndSettle();
  return api;
}

void main() {
  test(
    'verification numbers require a connection, ordinary changes still queue',
    () async {
      final transport = AirmiusQueuedTransport(
        inner: _Review(),
        timeout: const Duration(seconds: 5),
      )..offline = true;
      final client = AirmiusApiClient(
        transport: transport,
        baseUrl: 'https://example.test',
      );
      final denied = throwsA(
        isA<AirmiusApiException>().having((e) => e.statusCode, 'status', 503),
      );
      await expectLater(
        client.createClub({'official_club_number': 'VR-NEW'}),
        denied,
      );
      await expectLater(
        client.updateClub(7, {'official_club_number': 'VR-NEW'}),
        denied,
      );
      expect(transport.queue, isEmpty);
      await client.createClub({'name': 'Lokal', 'official_club_number': null});
      await client.updateClub(7, {
        'city': 'Bonn',
        'official_club_number': '  ',
      });
      await client.updateClub(7, {'city': 'Köln'});
      expect(transport.queue, hasLength(3));
    },
  );
  test('review labels describe a note for the applicant in all languages', () {
    for (final language in AirmiusLanguage.values) {
      final scope = AirmiusScope(
        language: language,
        setLanguage: (_) {},
        child: const SizedBox(),
      );
      expect(
        scope.t('platformAdmin.noteOptional'),
        {
          AirmiusLanguage.de: 'Hinweis an Antragsteller (optional)',
          AirmiusLanguage.en: 'Note to applicant (optional)',
          AirmiusLanguage.fr: 'Message au demandeur (facultatif)',
          AirmiusLanguage.ar: 'ملاحظة لمقدم الطلب (اختيارية)',
        }[language],
      );
    }
  });
  test(
    'private verification requires explicit legal permission and matching detail',
    () {
      final data = <String, dynamic>{
        'id': 7,
        'can_manage': true,
        'profile': {
          'id': 7,
          'requested_official_club_number': 'VR-OLD',
          'verification_notes': 'Review',
        },
      };
      expect(AirmiusClub.fromJson(data).verificationDetails, isNull);
      data['can_edit_club_legal'] = true;
      expect(AirmiusClub.fromJson(data).verificationDetails?.note, 'Review');
      expect(
        AirmiusClub.fromJson({...data, 'id': 8}).verificationDetails,
        isNull,
      );
      expect(
        AirmiusClub.fromJson({
          ...data,
          'viewer': {'can_edit_club_legal': false},
        }).verificationDetails,
        isNull,
      );
    },
  );
  testWidgets(
    'correction reloads the review, unrelated edits omit the number',
    (tester) async {
      final api = await _open(tester);
      expect(currentNumber(tester), 'VR-OLD');
      expect(find.text('Bitte Nummer korrigieren'), findsOneWidget);
      await save(tester);
      expect(api.updates.single.body, isNot(contains('official_club_number')));
      await tester.ensureVisible(number);
      await tester.pumpAndSettle();
      await tester.enterText(
        find.descendant(of: number, matching: find.byType(EditableText)),
        ' VR-NEW ',
      );
      await save(tester);
      expect(api.updates.last.body?['official_club_number'], 'VR-NEW');
      expect(find.text('Bitte Nummer korrigieren'), findsNothing);
      expect(find.text('Registrierung wird geprüft'), findsOneWidget);
      expect(currentNumber(tester), 'VR-NEW');
      await save(tester);
      expect(api.updates.last.body, isNot(contains('official_club_number')));
    },
  );
  testWidgets(
    'approved number wins over older request, switching clubs clears it',
    (tester) async {
      final api = await _open(tester, status: 'verified');
      expect(currentNumber(tester), 'VR-ACCEPTED');
      await tester.pumpWidget(api.screen(8));
      await tester.pumpAndSettle();
      expect(number, findsNothing);
      await save(tester);
      expect(api.updates.single.path, '/api/v1/clubs/8');
      expect(api.updates.single.body, isNot(contains('official_club_number')));
    },
  );
  testWidgets('revoked editor loses private data after refusal', (
    tester,
  ) async {
    final api = await _open(tester);
    api.revoked = true;
    await save(tester);
    expect(number, findsNothing);
    expect(find.text('Bitte Nummer korrigieren'), findsNothing);
    expect(find.text('Vereinsprofil gespeichert.'), findsNothing);
  });
  for (final delayed in [false, true]) {
    testWidgets(
      'switching accounts discards review and late response delayed=$delayed',
      (tester) async {
        final wait = delayed ? Completer<void>() : null;
        final api = await _open(tester, wait: wait);
        await api.login(2);
        await tester.pumpAndSettle();
        wait?.complete();
        await tester.pumpAndSettle();
        expect(find.text('Nur Profil'), findsWidgets);
        expect(find.text('Bitte Nummer korrigieren'), findsNothing);
        expect(number, findsNothing);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
