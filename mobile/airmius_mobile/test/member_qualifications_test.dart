import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_repositories.dart';
import 'package:airmius/screens/member_qualifications_screen.dart';

void main() {
  for (final external in [false, true]) {
    testWidgets(
      'Qualification stays with the right member, external=$external',
      (tester) async {
        tester.view.physicalSize = const Size(320, 680);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);
        final transport = _QualificationTransport();
        final repository = AirmiusApiClubRepository(
          AirmiusApiClient(
            transport: transport,
            baseUrl: 'https://example.test',
            token: 'token',
          ),
        );
        await tester.pumpWidget(
          MaterialApp(
            home: Directionality(
              textDirection: external ? TextDirection.rtl : TextDirection.ltr,
              child: MemberQualificationsScreen(
                repository: repository,
                clubId: 9,
                memberId: 7,
                external: external,
                name: 'Mitglied',
                translate: (key) => key.split('.').last,
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        final key = external ? 'external_member_id' : 'user_id';
        expect(transport.requests.single.query, {key: '7'});
        expect(find.byTooltip('edit'), findsNothing);
        expect(find.text('Nachweis'), findsOneWidget);
        await tester.tap(find.text('create'));
        await tester.pumpAndSettle();
        expect(
          tester
              .widget<FilledButton>(find.widgetWithText(FilledButton, 'save'))
              .onPressed,
          isNull,
        );
        await tester.enterText(find.byType(TextFormField), ' Erste Hilfe ');
        await tester.pumpAndSettle();
        await tester.tap(find.text('save'));
        await tester.pumpAndSettle();
        expect(transport.requests[1].method, 'POST');
        expect(transport.requests[1].body, {
          key: 7,
          'type': 'qualification',
          'title': 'Erste Hilfe',
          'valid_from': null,
          'valid_until': null,
          'proof_status': 'not_required',
          'visibility': 'membership_admins',
        });
        expect(find.text('Erste Hilfe'), findsOneWidget);
        await tester.tap(find.byTooltip('edit'));
        await tester.pumpAndSettle();
        await tester.enterText(find.byType(TextFormField), 'Erste Hilfe Kurs');
        await tester.pumpAndSettle();
        await tester.tap(find.text('save'));
        await tester.pumpAndSettle();
        expect(transport.requests[3].method, 'PUT');
        expect(
          transport.requests[3].path,
          '/api/v1/clubs/9/member-qualifications/12',
        );
        expect(find.text('Erste Hilfe Kurs'), findsOneWidget);
        expect(find.text('Nachweis'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }
}

class _QualificationTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  Map<String, dynamic>? record;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    if (request.method != 'GET') {
      record = {...request.body as Map<String, dynamic>, 'id': 12};
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.method == 'GET'
            ? {
                'qualifications': [
                  {
                    'id': 4,
                    'title': 'Nachweis',
                    'type': 'qualification',
                    'proof_status': 'verified',
                    'visibility': 'membership_admins',
                  },
                  ?record,
                ],
              }
            : record,
      }),
    );
  }
}
