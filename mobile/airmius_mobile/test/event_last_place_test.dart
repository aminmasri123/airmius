import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/training_event_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _EventTransport implements AirmiusApiTransport {
  final writes = <AirmiusApiRequest>[];
  String? status;

  Map<String, dynamic> get event => {
    'id': 42,
    'title': 'Teamabend',
    'type': 'meeting',
    'start_time': '2031-07-14T18:00:00Z',
    'status': 'scheduled',
    'visibility': 'private',
    'max_participants': 1,
    'yes_count': 1,
    'can_join': true,
    'participants_count': status == 'waitlist' ? 2 : 1,
    'waitlist_count': status == 'waitlist' ? 1 : 0,
    'my_participation_status': status,
  };

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.path.endsWith('/participation')) {
      writes.add(request);
      status = request.method == 'DELETE'
          ? null
          : request.body!['status'] as String;
    }
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data':
            request.path.endsWith('/42') ||
                request.path.endsWith('/participation')
            ? event
            : [],
      }),
    );
  }
}

void main() {
  for (final scale in [1.0, 1.6]) {
    testWidgets(
      'a full event offers a waitlist and allows withdrawal at text scale $scale',
      (tester) async {
        tester.view.physicalSize = const Size(390, 844);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.resetPhysicalSize);
        addTearDown(tester.view.resetDevicePixelRatio);
        final transport = _EventTransport();
        await tester.pumpWidget(
          AirmiusServicesScope(
            container: AirmiusServiceContainer(
              environment: const AirmiusAppEnvironment(
                apiBaseUrl: 'https://airmius.test',
                enableOfflineQueue: false,
              ),
              transport: transport,
              tokenStore: AirmiusMemoryTokenStore(),
            ),
            child: AirmiusScope(
              language: AirmiusLanguage.de,
              setLanguage: (_) {},
              child: MaterialApp(
                builder: (context, child) => MediaQuery(
                  data: MediaQuery.of(
                    context,
                  ).copyWith(textScaler: TextScaler.linear(scale)),
                  child: child!,
                ),
                home: TrainingEventDetailScreen(
                  event: AirmiusEvent.fromJson(transport.event),
                  fallbackBody: '',
                ),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        expect(find.text('Treffen'), findsOneWidget);
        expect(find.text('Geplant'), findsOneWidget);
        expect(find.text('Nur Team'), findsOneWidget);
        for (final raw in ['scheduled', 'meeting', 'private']) {
          expect(find.text(raw), findsNothing);
        }
        final waitlist = find.byKey(const ValueKey('event-rsvp-waitlist'));
        expect(find.byKey(const ValueKey('event-rsvp-yes')), findsNothing);
        expect(find.text('Warteliste'), findsOneWidget);
        final late = find.byKey(const ValueKey('event-rsvp-late'));
        final first = tester.getRect(waitlist);
        final second = tester.getRect(late);
        if (scale > 1) {
          expect(second.top, greaterThanOrEqualTo(first.bottom));
          expect(
            tester.getRect(find.text('Start')).center.dy,
            lessThan(tester.getRect(find.text('Zusagen')).center.dy),
          );
        } else {
          expect(first.top, second.top);
        }
        await tester.ensureVisible(waitlist);
        await tester.pumpAndSettle();
        await tester.tap(waitlist);
        await tester.pumpAndSettle();
        expect(transport.writes.single.body, {'status': 'waitlist'});
        expect(tester.widget<ChoiceChip>(waitlist).selected, isTrue);
        expect(
          tester.getSemantics(waitlist),
          isSemantics(
            label: 'Warteliste',
            isButton: true,
            isSelected: true,
            hasTapAction: true,
          ),
        );
        expect(find.text('Warteliste. Teilnahme gespeichert.'), findsOneWidget);
        expect(find.text('events.status.waitlist'), findsNothing);
        final withdraw = find.text('Teilnahme zurückziehen');
        await tester.ensureVisible(withdraw);
        await tester.pumpAndSettle();
        await tester.tap(withdraw);
        await tester.pumpAndSettle();
        expect(transport.writes.last.method, 'DELETE');
        expect(tester.widget<ChoiceChip>(waitlist).selected, isFalse);
        expect(withdraw, findsNothing);
      },
    );
  }
}
