import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/sport_map_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  for (final section in ['routes', 'places']) {
    testWidgets(
      'renaming team $section keeps its visibility and route geometry',
      (tester) async {
        tester.view.physicalSize = const Size(390, 1800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        final transport = _MapTransport();
        final container = AirmiusServiceContainer(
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
              container: container,
              child: const MaterialApp(home: SportMapCenterScreen()),
            ),
          ),
        );
        await tester.pumpAndSettle();
        if (section == 'places') {
          await tester.tap(find.text('Orte').last);
          await tester.pumpAndSettle();
        }
        expect(tester.takeException(), isNull, reason: 'Sportkarte');
        await tester.tap(find.byTooltip('Aktionen').last);
        await tester.pumpAndSettle();
        await tester.tap(find.byIcon(Icons.edit_outlined).last);
        await tester.pumpAndSettle();
        expect(tester.takeException(), isNull, reason: 'Bearbeitungsformular');
        await tester.enterText(find.byType(TextField).first, 'Neuer Name');
        await tester.tap(find.text('Speichern').last);
        await tester.pumpAndSettle();
        final change = transport.requests.singleWhere(
          (request) => request.method == 'PATCH',
        );
        expect(change.path, '/api/v1/sport-$section/17');
        expect(change.body?['visibility'], 'team');
        expect(
          change.body?[section == 'places' ? 'name' : 'title'],
          'Neuer Name',
        );
        expect(change.body?.containsKey('waypoints'), isFalse);
        expect(tester.takeException(), isNull);
      },
    );
  }
}

class _MapTransport implements AirmiusApiTransport {
  final requests = <AirmiusApiRequest>[];
  static const start = {'name': 'Start', 'latitude': 50.3, 'longitude': 9.2};
  static const end = {'name': 'Ziel', 'latitude': 50.32, 'longitude': 9.25};

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    requests.add(request);
    const item = {
      'id': 17,
      'title': 'Runde',
      'name': 'Platz',
      'can_edit': true,
      'visibility': 'team',
      'sport_type': 'running',
      'type': 'running_track',
      'team_id': 3,
      'start': start,
      'end': end,
      'waypoints': [start, end],
      'location': {
        'latitude': 50.3,
        'longitude': 9.2,
        'address': 'Testweg 3',
        'postal_code': '12345',
        'city': 'Teststadt',
        'country_code': 'DE',
      },
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': request.method == 'PATCH'
            ? item
            : [if (!request.path.endsWith('tracks')) item],
      }),
    );
  }
}
