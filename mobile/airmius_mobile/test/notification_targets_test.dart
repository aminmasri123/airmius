import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_deep_links.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_preferences_store.dart';
import 'package:airmius/core/airmius_push_device_registry.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/navigation/airmius_deep_link_navigator.dart';
import 'package:airmius/screens/club_tasks_screen.dart';
import 'package:airmius/screens/lesson_detail_screen.dart';
import 'package:airmius/screens/notifications_center_screen.dart';
import 'package:airmius/screens/team_detail_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _Preferences implements AirmiusPreferencesStore {
  @override
  Future<String?> readString(String key) async =>
      key == AirmiusPushDeviceRegistry.optInStorageKey ? 'false' : null;
  @override
  Future<void> writeString(String key, String value) async {}
}

// Optional, synthetic JSON from notification-transitions-live.spec.mjs.
final _dir = Platform.environment['QA_NOTIFICATION_TARGETS_DIR'];
AirmiusJson _sample(String type) =>
    jsonDecode(File('$_dir/notification-$type.json').readAsStringSync())
        as AirmiusJson;

class _Transport implements AirmiusApiTransport {
  _Transport(this.entry, {this.denied = false, this.missing = false});

  final AirmiusJson entry;
  final bool denied;
  final bool missing;
  final paths = <String>[];
  final sample = _dir == null ? null : _sample('task');

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    AirmiusApiResponse ok(Object data) =>
        AirmiusApiResponse(statusCode: 200, body: jsonEncode(data));
    if (request.path == '/api/v1/me') {
      return ok({
        'data': {'id': 42, 'name': 'Ada', 'role': 'player'},
      });
    }
    if (request.path == '/api/v1/notifications') {
      return ok({
        'data': [entry],
        'meta': {'current_page': 1, 'last_page': 1, 'unread_count': 1},
      });
    }
    if (request.path == '/api/v1/notifications/${entry['id']}/read') {
      return ok({
        'data': {...entry, 'read': true, 'unread': false},
      });
    }
    final clubId = entry['data']['club_id'];
    final club = sample?['club']['data'] ?? {'id': clubId, 'name': 'Verein A'};
    if (request.path == '/api/v1/clubs/$clubId') return ok({'data': club});
    if (request.path == '/api/v1/clubs') {
      return ok({
        'data': [
          club,
          {'id': 99, 'name': 'Verein B'},
        ],
        'meta': {'current_page': 1, 'last_page': 1},
      });
    }
    if (request.path == '/api/v1/clubs/$clubId/tasks') {
      if (denied) return const AirmiusApiResponse(statusCode: 403, body: '{}');
      if (missing) return ok({'data': []});
      return ok(
        sample?['tasks'] ??
            {
              'data': [
                {
                  'id': 12,
                  'club_id': 7,
                  'title': 'Geräte prüfen später',
                  'status': 'open',
                },
                {
                  'id': 11,
                  'club_id': 7,
                  'title': 'Geräte prüfen',
                  'status': 'done',
                },
              ],
            },
      );
    }
    return const AirmiusApiResponse(statusCode: 404, body: '{}');
  }
}

Future<void> _open(WidgetTester tester, _Transport transport) async {
  final tokens = AirmiusMemoryTokenStore();
  await tokens.write(const AirmiusSession(token: 'session', locale: 'de'));
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    tokenStore: tokens,
    pushDeviceStore: _Preferences(),
    pushTokenProvider: const AirmiusNoopPushTokenProvider(),
    transport: transport,
  );
  await services.authState.restore();
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: const MaterialApp(home: NotificationsCenterScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
  final item = find.text(transport.entry['title'] as String);
  await tester.ensureVisible(item);
  await tester.tap(item);
  await tester.pumpAndSettle();
  expect(
    transport.paths,
    contains('/api/v1/notifications/${transport.entry['id']}/read'),
  );
}

void main() {
  final task = _dir == null
      ? <String, dynamic>{
          'id': 9,
          'title': 'Aufgabe zugewiesen',
          'type': 'club.task.assigned',
          'read': false,
          'action_url': 'airmius://clubs/7/tasks/11',
          'data': {'club_id': 7, 'task_id': 11},
        }
      : _sample('task')['entry'] as AirmiusJson;
  test('T06-04 task links require login and the path determines the task', () {
    final target = AirmiusDeepLinkNavigator.resolve(
      'airmius://clubs/7/tasks/11?task=19',
    );
    expect(target.requiresAuth, isTrue);
    final screen =
        AirmiusDeepLinkNavigator.screenFor(target) as ClubTasksScreen;
    expect(screen.clubId, 7);
    expect(screen.initialTaskId, 11);
  });
  testWidgets('T06-04 opens only the assigned task from the notification', (
    tester,
  ) async {
    final transport = _Transport(task);
    await _open(tester, transport);
    final screen = tester.widget<ClubTasksScreen>(
      find.byType(ClubTasksScreen, skipOffstage: false),
    );
    expect(screen.clubId, task['data']['club_id']);
    expect(screen.initialTaskId, task['data']['task_id']);
    final title = _dir == null
        ? 'Geräte prüfen'
        : (transport.sample!['tasks']['data'] as List).singleWhere(
                (row) => row['id'] == screen.initialTaskId,
              )['title']
              as String;
    final sheet = find.byType(BottomSheet);
    expect(
      find.descendant(of: sheet, matching: find.text(title)),
      findsOneWidget,
    );
    expect(
      find.descendant(of: sheet, matching: find.text('$title später')),
      findsNothing,
    );
    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();
    expect(sheet, findsNothing);
    expect(tester.takeException(), isNull);
  });
  for (final denied in [true, false]) {
    testWidgets(
      'T06-07 inaccessible task explains account and club (403=$denied)',
      (tester) async {
        final transport = _Transport(task, denied: denied, missing: !denied);
        await _open(tester, transport);
        expect(find.byType(BottomSheet), findsNothing);
        expect(find.textContaining('passende Konto'), findsOneWidget);
        expect(transport.paths, isNot(contains('/api/v1/clubs/99/tasks')));
        expect(tester.takeException(), isNull);
      },
    );
  }
  if (_dir != null) {
    for (final (name, type, field, screen) in [
      (
        'team.member_added',
        AirmiusDeepLinkTargetType.team,
        'team_id',
        TeamDetailScreen,
      ),
      (
        'club.member.role_updated',
        AirmiusDeepLinkTargetType.club,
        'club_id',
        AirmiusDeepLinkedClubProfileScreen,
      ),
      (
        'event.comment',
        AirmiusDeepLinkTargetType.event,
        'event_id',
        AirmiusDeepLinkedEventScreen,
      ),
      (
        'friend.accepted',
        AirmiusDeepLinkTargetType.profile,
        'actor_id',
        AirmiusDeepLinkedProfileScreen,
      ),
      (
        'chat.group_invite.accepted',
        AirmiusDeepLinkTargetType.chat,
        'conversation_id',
        AirmiusDeepLinkedChatScreen,
      ),
      (
        'learning.assignment.graded',
        AirmiusDeepLinkTargetType.learningCourse,
        'course_id',
        LessonDetailScreen,
      ),
    ]) {
      testWidgets('T06-04 opens $name from the Laravel response', (
        tester,
      ) async {
        final entry = _sample(name);
        final target = AirmiusDeepLinkNavigator.resolve(
          entry['action_url'] as String,
        );
        expect(target.type, type);
        expect(target.id, entry['data'][field]);
        await _open(tester, _Transport(entry));
        final destination = tester.widget(find.byType(screen));
        final objectId = switch (destination) {
          TeamDetailScreen s => s.teamId,
          AirmiusDeepLinkedClubProfileScreen s => s.clubId,
          AirmiusDeepLinkedEventScreen s => s.target.id,
          AirmiusDeepLinkedProfileScreen s => s.target.id,
          AirmiusDeepLinkedChatScreen s => s.target.id,
          LessonDetailScreen s => s.courseId,
          _ => fail('Unexpected destination for $name'),
        };
        expect(objectId, entry['data'][field]);
        if (destination is LessonDetailScreen) {
          expect(
            destination.initialAssignmentId,
            entry['data']['assignment_id'],
          );
        }
        expect(tester.takeException(), isNull);
      });
    }
  }
}
