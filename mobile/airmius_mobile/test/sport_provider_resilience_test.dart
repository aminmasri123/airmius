import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/sport_integrations_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets(
    'a failed sync can retry, then reconnect after revocation without echoing provider text',
    (tester) async {
      tester.view.physicalSize = const Size(390, 1250);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      final transport = _SportTransport();
      final launched = <Uri>[];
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
            child: MaterialApp(
              home: SportIntegrationsScreen(
                openSettings: (uri) async {
                  launched.add(uri);
                  return true;
                },
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      final sync = find.text('Jetzt synchronisieren');
      Future<void> runSync() async {
        await tester.ensureVisible(sync);
        await tester.tap(sync);
        await tester.pumpAndSettle();
        expect(find.textContaining('synthetic-provider-only'), findsNothing);
      }

      await runSync();
      expect(find.textContaining('erneut versuchen'), findsWidgets);
      expect(sync, findsOneWidget);
      await runSync();
      expect(find.textContaining('erneut versuchen'), findsNothing);
      expect(find.text('Lokaler Lauf'), findsOneWidget);
      await runSync();
      expect(sync, findsNothing);
      expect(find.textContaining('erneut verbinden'), findsWidgets);
      final web = find.text('Im Web verbinden');
      await tester.ensureVisible(web);
      await tester.tap(web);
      await tester.pumpAndSettle();
      expect(
        launched.single.toString(),
        'https://example.test/settings?tab=integrations',
      );
      expect(transport.attempts, 3);
      expect(tester.takeException(), isNull);
    },
  );
}

class _SportTransport implements AirmiusApiTransport {
  int attempts = 0;

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final sync = request.path == '/api/v1/sport-integrations/accounts/7/sync';
    if (sync) attempts++;
    final error = switch (attempts) {
      1 => 'temporary',
      3 => 'reconnect',
      _ => null,
    };
    final account = {
      'id': 7,
      'provider': 'strava',
      'status': attempts == 3 ? 'error' : 'connected',
      'display_name': 'Strava',
      'sync_summary': {
        'sync_error': ?error,
        'message_key': 'fitness.accountConnected',
      },
    };
    return AirmiusApiResponse(
      statusCode: sync && error != null ? 422 : 200,
      body: jsonEncode({
        if (error != null) 'message': 'synthetic-provider-only',
        'data': sync
            ? {
                'ok': error == null,
                'account': account,
                'imported': error == null ? 1 : 0,
              }
            : {
                'providers': [
                  {
                    'key': 'strava',
                    'label': 'Strava',
                    'status': 'live_oauth',
                    'supports_direct_sync': true,
                    'account': account,
                  },
                ],
                'activities': [
                  if (attempts >= 2)
                    {
                      'id': 11,
                      'provider': 'strava',
                      'title': 'Lokaler Lauf',
                      'duration_seconds': 600,
                    },
                ],
              },
      }),
    );
  }
}
