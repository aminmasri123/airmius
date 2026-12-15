import 'dart:async';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';

// Only this opt-in suite uses HTTP. openTestAthlete verifies the loopback
// address and the isolated SQLite response before authenticating.
class LocalWidgetBinding extends AutomatedTestWidgetsFlutterBinding {
  @override
  bool get overrideHttpClient => false;
}

// Forward requests to the actual fixture outside Flutter's fake frame clock.
class QaUiTransport implements AirmiusApiTransport {
  QaUiTransport(this.inner);
  final AirmiusApiTransport inner;
  bool rendering = false;
  bool Function(AirmiusApiRequest, AirmiusApiResponse)? dropReply;
  final pending =
      <({AirmiusApiRequest request, Completer<AirmiusApiResponse> response})>[];

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) {
    if (!rendering) return inner.send(request);
    final response = Completer<AirmiusApiResponse>();
    pending.add((request: request, response: response));
    return response.future;
  }

  Future<void> settle(WidgetTester tester) async {
    for (var i = 0; i < 80; i++) {
      await tester.pump(const Duration(milliseconds: 80));
      if (pending.isNotEmpty) {
        final work = pending.removeAt(0);
        final result = (await tester.runAsync(() => inner.send(work.request)))!;
        expect(
          result.statusCode,
          lessThan(400),
          reason: '${work.request.method} ${work.request.path}',
        );
        if (dropReply?.call(work.request, result) ?? false) {
          work.response.completeError(
            TimeoutException('QA response interrupted'),
          );
        } else {
          work.response.complete(result);
        }
        continue;
      }
      if (!tester.binding.hasScheduledFrame) return;
    }
    fail('The screen did not settle');
  }
}

Future<QaUiTransport> pumpLocalScreen(
  WidgetTester tester,
  AirmiusApiClient api,
  Widget home,
) async {
  final transport = QaUiTransport(api.transport);
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(AirmiusSession(token: api.token!, locale: 'de'));
  final container = AirmiusServiceContainer(
    environment: AirmiusAppEnvironment(
      apiBaseUrl: api.baseUrl,
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: tokens,
  );
  await tester.runAsync(container.authState.restore);
  transport.rendering = true;
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: container,
        child: MaterialApp(
          locale: const Locale('de'),
          supportedLocales: AirmiusLanguage.values.map((value) => value.locale),
          localizationsDelegates: GlobalMaterialLocalizations.delegates,
          home: home,
        ),
      ),
    ),
  );
  await transport.settle(tester);

  return transport;
}
