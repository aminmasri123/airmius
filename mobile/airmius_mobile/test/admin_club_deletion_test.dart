import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/admin_clubs_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _AdminTransport implements AirmiusApiTransport {
  bool canDelete = true;
  bool blocked = true;
  final sent = <AirmiusApiRequest>[];
  bool deleted = false;
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'DELETE') {
      sent.add(request);
      if (blocked) {
        return const AirmiusApiResponse(
          statusCode: 422,
          body:
              '{"message":"Finanzsperre", "errors":{"club":["Finanzunterlagen erfordern einen Antrag."]}}',
        );
      }
      deleted = true;
      return const AirmiusApiResponse(
        statusCode: 200,
        body: '{"data":{"deleted":true}}',
      );
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'canDeleteClubs': canDelete,
          'clubs': {
            'data': [
              if (!deleted)
                {
                  'id': 17,
                  'name': 'Nord',
                  'city': 'Stuttgart',
                  'teams_count': 1,
                  'members_count': 2,
                },
              {'id': 18, 'name': 'Süd', 'city': 'Bonn'},
            ],
          },
        },
      }),
    );
  }
}

void main() {
  for (final allowed in [true, false]) {
    testWidgets(
      'administrative club deletion checks name and permission $allowed',
      (tester) async {
        tester.view.physicalSize = const Size(390, 844);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetDevicePixelRatio);
        addTearDown(tester.view.resetPhysicalSize);
        final transport = _AdminTransport()..canDelete = allowed;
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
              child: const MaterialApp(home: AdminClubsScreen()),
            ),
          ),
        );
        await tester.pumpAndSettle();
        await tester.tap(find.text('Stuttgart'));
        await tester.pumpAndSettle();
        final open = find.text('Verein endgültig löschen');
        if (!allowed) {
          expect(open, findsNothing);
          expect(transport.sent, isEmpty);
          return;
        }
        Future<void> tap(Finder finder) async {
          await tester.ensureVisible(finder);
          await tester.pumpAndSettle();
          await tester.tap(finder);
          await tester.pumpAndSettle();
        }

        final confirm = find.text('Löschen');
        await tap(open);
        expect(find.textContaining('sofort'), findsOneWidget);
        await tap(find.text('Abbrechen'));
        expect(transport.sent, isEmpty);
        await tap(open);
        await tester.enterText(find.byType(TextFormField), 'Süd');
        await tap(confirm);
        expect(
          find.text('Der Vereinsname stimmt nicht überein.'),
          findsOneWidget,
        );
        expect(transport.sent, isEmpty);
        await tester.enterText(find.byType(TextFormField), 'Nord');
        await tap(confirm);
        expect(transport.sent.single.path, '/api/v1/admin/clubs/17');
        expect(transport.sent.single.body, {'confirmation_name': 'Nord'});
        expect(
          find.text('Finanzunterlagen erfordern einen Antrag.'),
          findsOneWidget,
          reason: tester
              .widgetList<Text>(find.byType(Text))
              .map((item) => item.data)
              .join(' | '),
        );
        expect(find.text('Nord →'), findsOneWidget);
        await tester.pump(const Duration(seconds: 6));
        await tester.pumpAndSettle();
        transport.blocked = false;
        await tap(open);
        await tester.enterText(find.byType(TextFormField), 'Nord');
        await tap(confirm);
        expect(transport.sent.length, 2);
        expect(find.text('Nord →'), findsNothing);
        expect(find.text('Süd →'), findsOneWidget);
        expect(tester.takeException(), isNull);
      },
    );
  }
}
