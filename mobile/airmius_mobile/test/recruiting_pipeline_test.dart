import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/recruiting_pipeline_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _PipelineTransport extends AirmiusApiTransport {
  final reads = <String?>[];
  final writes = <AirmiusApiRequest>[];
  bool failLoad = false;
  bool failDelete = false;
  bool deleted = false;
  bool canChat = true;
  String status = 'reviewing';

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') {
      writes.add(request);
      if (request.method == 'POST') {
        canChat = false;
        return const AirmiusApiResponse(statusCode: 403, body: '{}');
      }
      if (request.method == 'DELETE') {
        if (failDelete) {
          return const AirmiusApiResponse(statusCode: 503, body: '{}');
        }
        deleted = true;
      } else {
        status = request.body!['status'] as String;
      }
      return const AirmiusApiResponse(statusCode: 200, body: '{}');
    }

    reads.add(request.query['page']);
    if (failLoad) {
      failLoad = false;
      return const AirmiusApiResponse(statusCode: 503, body: '{}');
    }
    final second = request.query['page'] == '2' && !deleted;
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({
        'data': {
          'applications': {
            'current_page': second ? 2 : 1,
            'last_page': deleted ? 1 : 2,
            'data': [
              {
                'id': second ? 7 : 8,
                'name': second ? 'QA Two' : 'QA One',
                'email': 'qa@example.test',
                'job': {'title': 'QA Job'},
                'status': second ? status : 'new',
                'allowed_statuses': ['reviewing', 'rejected'],
                'can_edit': second,
                'can_delete': second,
                'can_open_chat': second && canChat && status != 'rejected',
              },
            ],
          },
        },
      }),
    );
  }
}

Future<void> _open(WidgetTester tester, _PipelineTransport transport) async {
  await tester.binding.setSurfaceSize(const Size(390, 844));
  addTearDown(() => tester.binding.setSurfaceSize(null));
  final services = AirmiusServiceContainer(
    environment: const AirmiusAppEnvironment(
      apiBaseUrl: 'https://example.test',
      enableOfflineQueue: false,
    ),
    transport: transport,
    tokenStore: AirmiusMemoryTokenStore(),
  );
  addTearDown(services.authState.dispose);
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.en,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: services,
        child: const MaterialApp(home: RecruitingPipelineScreen()),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder finder) async {
  await tester.ensureVisible(finder);
  await tester.pumpAndSettle();
  await tester.tap(finder);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('retry and edit on page two respect the allowed statuses', (
    tester,
  ) async {
    final transport = _PipelineTransport()..failLoad = true;
    await _open(tester, transport);
    await _tap(tester, find.text('Try again'));
    expect(find.text('Process'), findsNothing);
    expect(find.text('Delete data'), findsNothing);
    await _tap(tester, find.byIcon(Icons.chevron_right));
    expect(find.text('QA Two'), findsOneWidget);
    await _tap(tester, find.text('Process'));
    await _tap(
      tester,
      find.descendant(
        of: find.byType(AlertDialog),
        matching: find.text('Under review'),
      ),
    );
    await _tap(tester, find.text('Rejected').last);
    await tester.enterText(find.byType(TextFormField), '  QA note  ');
    await _tap(tester, find.text('Save'));
    expect(transport.writes.single.method, 'PUT');
    expect(
      transport.writes.single.path,
      '/api/v1/recruiting-pipeline/applications/7',
    );
    expect(transport.writes.single.body, {
      'status': 'rejected',
      'internal_note': 'QA note',
    });
    expect(transport.reads, ['1', '1', '2', '2']);
    expect(find.text('Rejected'), findsOneWidget);
    expect(find.text('Start application chat'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('chat denial refreshes permissions and deletion recovers', (
    tester,
  ) async {
    final transport = _PipelineTransport()..failDelete = true;
    await _open(tester, transport);
    await _tap(tester, find.byIcon(Icons.chevron_right));
    await _tap(tester, find.text('Start application chat'));
    expect(
      transport.writes.single.path,
      '/api/v1/recruiting-pipeline/applications/7/chat',
    );
    expect(find.text('Start application chat'), findsNothing);
    expect(
      find.text('The application chat could not be opened.'),
      findsOneWidget,
    );
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();

    await _tap(tester, find.text('Delete data'));
    expect(find.textContaining('QA Two · QA Job'), findsOneWidget);
    await _tap(tester, find.text('Cancel'));
    expect(transport.writes, hasLength(1));
    final confirm = find.descendant(
      of: find.byType(AlertDialog),
      matching: find.byType(FilledButton),
    );
    await _tap(tester, find.text('Delete data'));
    await _tap(tester, confirm);
    expect(find.text('The application could not be deleted.'), findsOneWidget);
    expect(find.text('QA Two'), findsOneWidget);
    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    transport.failDelete = false;
    await _tap(tester, find.text('Delete data'));
    await _tap(tester, confirm);
    expect(transport.writes.last.method, 'DELETE');
    expect(
      transport.writes.last.path,
      '/api/v1/recruiting-pipeline/applications/7',
    );
    expect(find.text('QA One'), findsOneWidget);
    expect(find.byIcon(Icons.chevron_right), findsNothing);
    await _tap(tester, find.byIcon(Icons.refresh_outlined));
    expect(transport.reads, ['1', '2', '2', '2', '2', '1']);
    expect(tester.takeException(), isNull);
  });
}
