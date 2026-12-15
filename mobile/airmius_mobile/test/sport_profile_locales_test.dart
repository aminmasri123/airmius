import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/sports_center_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Sports implements AirmiusApiTransport {
  final tokens = AirmiusMemoryTokenStore();
  late final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    transport: this,
  );
  final writes = <AirmiusApiRequest>[];

  Future<void> switchUser(int id) async {
    await tokens.write(
      AirmiusSession(
        token: 'test-$id',
        locale: 'de',
        user: AirmiusUser.fromJson({'id': id, 'name': 'Synthetic'}),
      ),
    );
    await services.authState.restore();
  }

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method == 'PUT') writes.add(request);
    final first = request.headers['Authorization'] == 'Bearer test-1';
    final result = {
      'sport': {'id': 5, 'name': 'Fußball', 'slug': 'fussball'},
      'fields': [
        {'key': 'experience', 'type': 'date', 'label': 'Erfahrung'},
        {'key': 'position', 'type': 'text', 'label': 'Position / Rolle'},
      ],
      'has_profile': first && writes.isNotEmpty,
      'status': 'active',
      'experience_level': 'beginner',
      'visibility': 'private',
      if (first && writes.isNotEmpty) ...?writes.last.body,
    };
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': switch (request.path) {
          '/api/v1/sport-profiles' => [result],
          '/api/v1/sport-profiles/5' => result,
          '/api/v1/users/me/sport-cv' => {
            'headline': 'Stale sport title',
            'primary_sports': [if (first && writes.isNotEmpty) result],
          },
          _ => <String, dynamic>{},
        },
      }),
    );
  }
}

Future<void> _tap(WidgetTester tester, Finder item) async {
  await tester.ensureVisible(item);
  await tester.pumpAndSettle();
  await tester.tap(item);
  await tester.pumpAndSettle();
}

void main() {
  for (final language in AirmiusLanguage.values) {
    testWidgets(
      'private sport, level change and account switch in ${language.name}',
      (tester) async {
        tester.view.physicalSize = const Size(350, 800);
        tester.view.devicePixelRatio = 1;
        addTearDown(tester.view.reset);
        final api = _Sports();
        addTearDown(api.services.authState.dispose);
        await api.switchUser(1);
        final scope = AirmiusScope(
          language: language,
          setLanguage: (_) {},
          child: AirmiusServicesScope(
            container: api.services,
            child: MaterialApp(
              builder: (context, child) => MediaQuery(
                data: MediaQuery.of(
                  context,
                ).copyWith(textScaler: const TextScaler.linear(1.25)),
                child: Directionality(
                  textDirection: language.isRtl
                      ? TextDirection.rtl
                      : TextDirection.ltr,
                  child: child!,
                ),
              ),
              home: const SportsCenterScreen(),
            ),
          ),
        );
        final t = scope.t;
        await tester.pumpWidget(scope);
        await tester.pumpAndSettle();
        expect(find.text('Stale sport title'), findsNothing);
        await _tap(tester, find.text(t('sports.addFirst')));
        final sport = t('sportMap.sport.football');
        await tester.enterText(find.byType(TextField), sport);
        await tester.pumpAndSettle();
        expect(find.text(sport), findsNWidgets(2));
        await _tap(tester, find.byIcon(Icons.add));
        expect(tester.takeException(), isNull);
        expect(
          find.text(t('sports.profileFor').replaceFirst('{sport}', sport)),
          findsOneWidget,
        );
        expect(find.text(t('profile.metric.experience')), findsOneWidget);
        expect(
          find.text(switch (language) {
            AirmiusLanguage.de => 'Position / Rolle',
            AirmiusLanguage.en => 'Position / role',
            AirmiusLanguage.fr => 'Poste / rôle',
            AirmiusLanguage.ar => 'المركز / الدور',
          }),
          findsOneWidget,
        );
        expect(find.text(t('sports.visibility.private')), findsWidgets);
        await _tap(tester, find.byIcon(Icons.save_outlined));
        expect(api.writes.single.body, containsPair('visibility', 'private'));
        expect(api.writes.single.path, '/api/v1/sport-profiles/5');
        expect(find.text(sport), findsNWidgets(2));
        await _tap(tester, find.byTooltip(t('sports.actions')));
        await _tap(tester, find.text(t('sports.edit')));
        await _tap(tester, find.byType(DropdownButtonFormField<String>).at(1));
        await _tap(tester, find.text(t('sports.level.advanced')).last);
        await _tap(tester, find.byIcon(Icons.save_outlined));
        expect(
          api.writes.last.body,
          containsPair('experience_level', 'advanced'),
        );
        expect(api.writes.last.body, containsPair('visibility', 'private'));
        expect(api.writes.last.body, containsPair('change_visibility', false));
        expect(find.text(t('sports.level.advanced')), findsOneWidget);
        await _tap(tester, find.byTooltip(t('sports.actions')));
        await _tap(tester, find.text(t('sports.edit')));
        await _tap(tester, find.byType(DropdownButtonFormField<String>).at(2));
        await _tap(tester, find.text(t('sports.visibility.trainer')).last);
        await _tap(tester, find.byIcon(Icons.save_outlined));
        expect(api.writes.last.body, containsPair('visibility', 'trainer'));
        expect(api.writes.last.body, containsPair('change_visibility', true));
        await _tap(tester, find.byTooltip(t('sports.actions')));
        await _tap(tester, find.text(t('sports.edit')));
        await api.switchUser(2);
        await tester.pumpAndSettle();
        expect(find.byType(AlertDialog), findsNothing);
        expect(find.text(t('sports.level.advanced')), findsNothing);
        expect(find.text(t('sports.addFirst')), findsOneWidget);
        expect(api.writes, hasLength(3));
        expect(tester.takeException(), isNull);
      },
    );
  }
}
