import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_membership_prospects_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _ProspectsTransport implements AirmiusApiTransport {
  final calls = <String>[];
  final firstClub = Completer<void>();

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final club = int.parse(request.path.split('/')[4]);
    final page = int.parse(request.query['page']!);
    calls.add('$club/$page');
    if (club == 7) await firstClub.future;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': [
          {
            'id': club * 100 + page,
            'club_id': club,
            'name': 'Kontakt $club.$page',
            'status': 'trial_scheduled',
            'trial_at': '2027-07-14T16:30:00Z',
          },
        ],
        'meta': {'current_page': page, 'last_page': 2},
      }),
    );
  }
}

void main() {
  testWidgets(
    'T18-13 club switch isolates delayed pages and visible contacts',
    (tester) async {
      final transport = _ProspectsTransport();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: transport,
      );
      final selectedClub = ValueNotifier(7);
      addTearDown(selectedClub.dispose);
      await tester.pumpWidget(
        AirmiusScope(
          language: AirmiusLanguage.de,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: services,
            child: MaterialApp(
              home: ValueListenableBuilder<int>(
                valueListenable: selectedClub,
                builder: (_, id, _) => ClubMembershipProspectsScreen(
                  clubId: id,
                  clubName: 'Verein $id',
                ),
              ),
            ),
          ),
        ),
      );
      await tester.pump();
      expect(transport.calls, ['7/1']);
      selectedClub.value = 8;
      await tester.pumpAndSettle();
      expect(find.text('Kontakt 8.1'), findsOneWidget);
      expect(find.text('Kontakt 8.2'), findsOneWidget);
      transport.firstClub.complete();
      await tester.pumpAndSettle();
      expect(transport.calls, ['7/1', '8/1', '8/2']);
      expect(find.text('Kontakt 7.1'), findsNothing);
      expect(find.text('Kontakt 8.2'), findsOneWidget);
      selectedClub.value = 7;
      await tester.pumpAndSettle();
      expect(find.text('Kontakt 8.2'), findsNothing);
      expect(find.text('Kontakt 7.2'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
