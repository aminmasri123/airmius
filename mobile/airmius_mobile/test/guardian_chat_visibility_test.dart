import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/user_profile_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _GuardianChatTransport implements AirmiusApiTransport {
  _GuardianChatTransport(this.allowed);

  final bool allowed;
  final paths = <String>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    final data = request.path.endsWith('/sport-cv')
        ? {
            'profile': {'id': 22, 'name': 'QA Kind'},
            'social': {'can_send_message': allowed},
          }
        : {
            'friends': [
              {'id': 22},
            ],
          };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

void main() {
  for (final allowed in [true, false]) {
    testWidgets('T32-07 child profile with friendship, chat allowed=$allowed', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(390, 1400);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      final transport = _GuardianChatTransport(allowed);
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
            child: const MaterialApp(
              home: UserProfileDetailScreen(
                userId: 22,
                name: 'QA Kind',
                body: '',
                status: '',
                context: '',
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(transport.paths, contains('/api/v1/users/22/sport-cv'));
      expect(transport.paths, contains('/api/v1/friends'));
      expect(find.text('QA Kind'), findsWidgets);
      expect(find.text('Nachricht'), allowed ? findsOneWidget : findsNothing);
    });
  }
}
