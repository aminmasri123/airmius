import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/core/airmius_theme.dart';
import 'package:airmius/screens/chat_detail_screen.dart';
import 'package:airmius/screens/club_membership_management_screen.dart';
import 'package:airmius/screens/nutrition_center_screen.dart';
import 'package:airmius/widgets/media_picker_error.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
// Match the platform interface used by image_picker.
// ignore: depend_on_referenced_packages
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';

class _Local implements AirmiusApiTransport {
  final writes = <String>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    final path = request.path;
    if (request.method != 'GET') writes.add(path);
    const club = {
      'id': 4,
      'owner_id': 1,
      'name': 'Testverein',
      'can_manage': true,
    };
    final Object data = path == '/api/v1/clubs'
        ? [club]
        : path.startsWith('/api/v1/clubs/4')
        ? {
            ...club,
            'management': {'can_manage': true},
          }
        : path.contains('/nutrition')
        ? {
            'today': '2026-12-15',
            'selected_date': '2026-12-15',
            'catalog': {
              'meal_types': [
                {'key': 'breakfast'},
                {'key': 'lunch'},
              ],
            },
            'ai_capabilities': {
              'nutrition_image_analysis': {'available': true},
              'privacy': {'max_image_kb': 1024},
            },
            'meals': [],
          }
        : path.endsWith('/messages')
        ? []
        : path.contains('conversations')
        ? {
            'id': 12,
            'type': 'direct',
            'can_send_messages': true,
            'users': [
              {'id': 8, 'name': 'Partner'},
            ],
          }
        : [];
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

class _Camera extends ImagePickerPlatform {
  int calls = 0;
  bool denied = true;
  @override
  Future<XFile?> getImageFromSource({
    required ImageSource source,
    ImagePickerOptions options = const ImagePickerOptions(),
  }) async {
    calls++;
    if (denied) {
      throw PlatformException(code: 'camera_access_denied', message: 'private');
    }
    return XFile.fromData(
      Uint8List.fromList([1, 2, 3]),
      path: 'Kamera.jpg',
      name: 'Kamera.jpg',
    );
  }
}

class _Documents extends FilePicker {
  int calls = 0;
  late Future<FilePickerResult?> Function() pick;
  @override
  Future<FilePickerResult?> pickFiles({
    String? dialogTitle,
    String? initialDirectory,
    FileType type = FileType.any,
    List<String>? allowedExtensions,
    Function(FilePickerStatus)? onFileLoading,
    bool allowCompression = false,
    int compressionQuality = 0,
    bool allowMultiple = false,
    bool withData = false,
    bool withReadStream = false,
    bool lockParentWindow = false,
    bool readSequential = false,
  }) {
    calls++;
    return pick();
  }
}

FilePickerResult _selection(String name) => FilePickerResult([
  PlatformFile(name: name, size: 3, bytes: Uint8List.fromList([1, 2, 3])),
]);

Future<void> _open(
  WidgetTester tester,
  Widget screen, {
  double width = 360,
}) async {
  tester.view.physicalSize = Size(width, 800);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final transport = _Local();
  addTearDown(
    () => expect(
      transport.writes.where((path) => !path.endsWith('/typing')),
      isEmpty,
    ),
  );
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: AirmiusServiceContainer(
          environment: const AirmiusAppEnvironment(
            apiBaseUrl: 'https://example.test',
            enableOfflineQueue: false,
          ),
          transport: transport,
        ),
        child: MaterialApp(theme: AirmiusTheme.dark(), home: screen),
      ),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _tap(WidgetTester tester, Finder target) async {
  await tester.ensureVisible(target);
  await tester.pumpAndSettle();
  await tester.tap(target);
  await tester.pumpAndSettle();
}

void main() {
  late _Camera camera;
  late _Documents documents;
  setUp(() {
    final previousCamera = ImagePickerPlatform.instance;
    camera = _Camera();
    documents = _Documents();
    ImagePickerPlatform.instance = camera;
    FilePicker.platform = documents;
    addTearDown(() {
      ImagePickerPlatform.instance = previousCamera;
    });
  });
  const ledger = ClubMembershipManagementScreen(
    initialClubId: 4,
    initialSection: 'payments',
  );
  const chat = ChatDetailScreen(
    conversationId: 12,
    title: 'Partner',
    kind: 'direct',
  );
  final denied = MediaPickerFailure.cameraDenied.message(AirmiusLanguage.de);
  final filesFailed = MediaPickerFailure.files.message(AirmiusLanguage.de);

  testWidgets(
    'T35-15 receipt denied, explicit fallback, cancel and retry camera preserve draft',
    (tester) async {
      documents.pick = () async => _selection('Beleg.pdf');
      await _open(tester, ledger);
      await _tap(tester, find.text('Ausgabe buchen'));
      await tester.enterText(find.byType(TextField).first, 'Abendtraining');
      await _tap(tester, find.byIcon(Icons.photo_camera_outlined));
      expect(find.text(denied), findsOneWidget);
      expect(documents.calls, 0);
      expect(find.textContaining('private'), findsNothing);
      await _tap(tester, find.text('Datei wählen').last);
      expect(find.text('Beleg.pdf'), findsOneWidget);
      documents.pick = () async => null;
      await _tap(tester, find.byIcon(Icons.upload_file_outlined));
      expect(find.text('Beleg.pdf'), findsOneWidget);
      camera.denied = false;
      await _tap(tester, find.byIcon(Icons.photo_camera_outlined));
      expect(find.text('Kamera.jpg'), findsOneWidget);
      expect(find.text('Beleg.pdf'), findsNothing);
      expect(find.text('Abendtraining'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T35-15 receipt picker returning after editor closed has no effect',
    (tester) async {
      final reply = Completer<FilePickerResult?>();
      documents.pick = () => reply.future;
      await _open(tester, ledger, width: 768);
      await _tap(tester, find.text('Ausgabe buchen'));
      await _tap(tester, find.byIcon(Icons.upload_file_outlined));
      expect(documents.calls, 1);
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      reply.complete(_selection('Alt.pdf'));
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      expect(find.text('Alt.pdf'), findsNothing);
      expect(find.text('Ausgabe buchen'), findsOneWidget);
    },
  );

  testWidgets(
    'T35-15 chat preserves text and previous attachment on failure and cancellation',
    (tester) async {
      documents.pick = () async => _selection('Erste.pdf');
      await _open(tester, chat);
      await tester.enterText(find.byType(TextField).last, 'Hallo Team');
      await _tap(tester, find.byTooltip('Datei anhängen'));
      expect(find.text('Erste.pdf'), findsOneWidget);
      documents.pick = () async =>
          throw PlatformException(code: 'provider_error', message: 'private');
      await _tap(tester, find.byTooltip('Datei anhängen'));
      expect(find.text(filesFailed), findsOneWidget);
      expect(find.textContaining('private'), findsNothing);
      documents.pick = () async => null;
      await _tap(tester, find.text('Erneut versuchen'));
      expect(documents.calls, 3);
      expect(find.text('Hallo Team'), findsOneWidget);
      expect(find.text('Erste.pdf'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T35-15 chat distinguishes attachment count from file size across picks',
    (tester) async {
      documents.pick = () async => FilePickerResult([
        for (var i = 1; i <= 4; i++) ..._selection('a$i.pdf').files,
      ]);
      await _open(tester, chat, width: 768);
      await _tap(tester, find.byTooltip('Datei anhängen'));
      documents.pick = () async => FilePickerResult([
        ..._selection('b1.pdf').files,
        ..._selection('b2.pdf').files,
      ]);
      await _tap(tester, find.byTooltip('Datei anhängen'));
      expect(find.text('b1.pdf'), findsOneWidget);
      expect(find.text('b2.pdf'), findsNothing);
      expect(find.textContaining('fünf Anhänge'), findsOneWidget);
      expect(find.textContaining('10 MB'), findsNothing);
      await tester.pump(const Duration(seconds: 6));
      await tester.pumpAndSettle();
      await _tap(tester, find.byTooltip('Datei anhängen'));
      expect(documents.calls, 2);
      expect(tester.takeException(), isNull);
    },
  );

  testWidgets(
    'T35-15 meal photo denied after one-time consent offers explicit file choice',
    (tester) async {
      documents.pick = () async => null;
      await _open(tester, const NutritionCenterScreen());
      await _tap(tester, find.byTooltip('Eintrag hinzufügen'));
      await _tap(tester, find.text('Mahlzeit per Foto schätzen'));
      expect(documents.calls, 0);
      expect(camera.calls, 0);
      await _tap(tester, find.byType(Checkbox));
      await _tap(tester, find.text('Foto auswählen'));
      await _tap(tester, find.text('Foto aufnehmen'));
      expect(find.text(denied), findsOneWidget);
      expect(camera.calls, 1);
      expect(documents.calls, 0);
      await _tap(tester, find.text('Foto auswählen'));
      expect(documents.calls, 1);
      expect(find.byTooltip('Eintrag hinzufügen'), findsOneWidget);
      expect(tester.takeException(), isNull);
    },
  );
}
