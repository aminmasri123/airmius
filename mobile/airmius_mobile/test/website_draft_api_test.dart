import 'dart:convert';
import 'dart:io';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/website_project_upload.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter_test/flutter_test.dart';

const _origin = 'http://127.0.0.1:44936';
AirmiusApiClient _api([String? token]) => AirmiusApiClient(
  baseUrl: _origin,
  transport: const AirmiusHttpTransport(baseUrl: _origin),
  token: token,
);

PlatformFile _png(String name, String source) {
  final bytes = base64Decode(source);
  return PlatformFile(name: name, bytes: bytes, size: bytes.length);
}

void main() {
  final files = [
    _png(
      'first.png',
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
    ),
    _png(
      'second.png',
      'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=',
    ),
  ];

  test(
    'T45-06 draft uploads require a session, files, no text and a request key',
    () async {
      Future<void> invalid({
        String? token = 'test',
        String body = '',
        String key = 'key',
        bool empty = false,
      }) => sendWebsiteProjectFiles(
        _api(token),
        7,
        body,
        key,
        empty ? [] : files,
        draftFiles: true,
      );
      await expectLater(invalid(body: 'Comment'), throwsArgumentError);
      await expectLater(invalid(key: ' '), throwsArgumentError);
      await expectLater(invalid(empty: true), throwsArgumentError);
      await expectLater(invalid(token: null), throwsStateError);
    },
  );

  // Opt in only with the temporary synthetic accounts from the isolated fixture.
  final seed = Platform.environment['QA_WEBSITE_DRAFT'];
  if (seed == null || seed.isEmpty) return;
  test(
    'T45-06 Flutter client talks to the isolated Laravel website workflow',
    () async {
      final fixture = jsonDecode(seed) as AirmiusJson;
      final suffix = fixture['suffix'] as String;
      for (final role in ['reviewer', 'manager', 'other']) {
        expect(fixture[role], 'plans-$role-$suffix@airmius.test');
      }
      final owner = _api(fixture['teamToken'] as String);
      final admin = _api(fixture['adminToken'] as String);
      final other = _api(fixture['otherToken'] as String);
      final created = await owner.createCommerceWebsiteRequest({
        'club_id': fixture['club']['id'],
        'project_title': 'Vereinswebsite $suffix',
        'goals': 'Unsere Laufgruppen vorstellen',
        'status': 'draft',
        'accepted_privacy': true,
        'contact_preference': 'app',
        'request_type': 'website',
      });
      final id = created['data']['id'] as int;
      final draft = await owner.websiteProject(id);
      expect(draft['data']['can_manage_draft_files'], true);
      final originalRevision = draft['data']['draft_files_revision'] as String;
      expect(originalRevision, hasLength(64));
      Future<bool> inInbox() async {
        final result = await admin.adminCommerceCatalog();
        return (result['data']['website_requests'] as List).any(
          (item) => item['id'] == id,
        );
      }

      Matcher failure(int status) => throwsA(
        isA<AirmiusApiException>().having((e) => e.statusCode, 'HTTP', status),
      );
      Future<void> upload(String key, List<PlatformFile> selection) =>
          sendWebsiteProjectFiles(
            owner,
            id,
            '',
            key,
            selection,
            draftFiles: true,
          );
      List<dynamic> attachments(AirmiusJson result) => [
        for (final message in result['messages']['data'] as List)
          if (message['kind'] == 'draft_files')
            ...message['attachments'] as List,
      ];
      Future<List<int>> read(AirmiusApiClient actor, dynamic file) =>
          downloadWebsiteProjectFile(
            actor,
            id,
            file['id'] as int,
            file['download_url'] as String,
          );

      await upload('remove-before-submission', [files.first]);
      final temp = attachments(await owner.websiteProject(id)).single;
      await expectLater(
        other.removeWebsiteDraftAttachment(id, temp['id'] as int),
        failure(403),
      );
      await owner.removeWebsiteDraftAttachment(id, temp['id'] as int);
      expect(attachments(await owner.websiteProject(id)), isEmpty);
      await expectLater(
        upload('remove-before-submission', [files.first]),
        failure(409),
      );

      await upload('two-files', files);
      await upload('two-files', files);
      final latest = await owner.websiteProject(id);
      expect(
        (latest['messages']['data'] as List).single['request_key'],
        'two-files',
      );
      final private = attachments(latest);
      expect(private, hasLength(2));
      expect(await inInbox(), isFalse);
      await expectLater(admin.websiteProject(id), failure(403));
      await expectLater(other.websiteProject(id), failure(403));
      await expectLater(read(other, private.first), failure(403));
      await expectLater(read(admin, private.first), failure(403));
      for (final file in private) {
        expect(
          await read(owner, file),
          files.singleWhere((f) => f.name == file['name']).bytes,
        );
      }

      final secondDevice = _api(fixture['teamToken'] as String);
      await expectLater(
        secondDevice.updateWebsiteProject(id, {
          'status': 'new',
          'draft_files_revision': originalRevision,
        }),
        throwsA(
          isA<AirmiusApiException>()
              .having((error) => error.statusCode, 'HTTP', 409)
              .having(
                (error) => jsonDecode(error.body)['code'],
                'code',
                'draft_files_changed',
              ),
        ),
      );
      expect(await inInbox(), isFalse);
      final reviewed = await secondDevice.websiteProject(id);
      expect(reviewed['data']['status'], 'draft');
      final reviewedRevision =
          reviewed['data']['draft_files_revision'] as String;
      expect(reviewedRevision, isNot(originalRevision));
      expect(
        attachments(reviewed).map((file) => file['id']),
        private.map((file) => file['id']),
      );
      await secondDevice.updateWebsiteProject(id, {
        'status': 'new',
        'draft_files_revision': reviewedRevision,
      });
      expect(await inInbox(), isTrue);
      final published = await admin.websiteProject(id);
      expect(published['data']['can_manage_draft_files'], isFalse);
      expect(published['data']['draft_files_revision'], isNull);
      expect(
        (published['messages']['data'] as List).any(
          (m) => m.containsKey('request_key'),
        ),
        isFalse,
      );
      final shared = attachments(published);
      expect(shared.map((f) => f['id']), private.map((f) => f['id']));
      for (final file in shared) {
        expect(
          await read(admin, file),
          files.singleWhere((f) => f.name == file['name']).bytes,
        );
      }
      await expectLater(other.websiteProject(id), failure(403));
      await expectLater(read(other, shared.first), failure(403));
      await expectLater(
        owner.removeWebsiteDraftAttachment(id, shared.first['id'] as int),
        failure(409),
      );
      await expectLater(upload('no-more-drafts', files), failure(409));
      await admin.sendWebsiteProjectMessage(id, {
        'body': 'Beide Dateien erhalten',
        'request_key': 'acknowledge',
      });
      final finalState = await owner.websiteProject(id);
      expect(finalState['data']['id'], id);
      expect(
        (finalState['messages']['data'] as List).any(
          (m) => m.containsKey('request_key'),
        ),
        isFalse,
      );
      expect(
        (finalState['messages']['data'] as List).where(
          (m) => m['body'] == 'Beide Dateien erhalten',
        ),
        hasLength(1),
      );
      expect(attachments(finalState), hasLength(2));
    },
  );
}
