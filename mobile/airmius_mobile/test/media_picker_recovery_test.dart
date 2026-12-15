import 'dart:async';
import 'dart:convert';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/club_asset_inventory_checkout_suite_screen.dart';
import 'package:airmius/screens/feed_community_social_suite_screen.dart';
import 'package:airmius/widgets/media_picker_error.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
// Use the image_picker plugin's in-memory test platform.
// ignore: depend_on_referenced_packages
import 'package:image_picker_platform_interface/image_picker_platform_interface.dart';

final _pixel = base64Decode(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M/wHwAF/gL+XBrT6gAAAABJRU5ErkJggg==',
);

class _Offline implements AirmiusApiTransport {
  _Offline(this.existingPost);
  final bool existingPost;
  final writes = <String>[];
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    if (request.method != 'GET') writes.add(request.path);
    final data = request.path.contains('/inventory')
        ? {
            'can_manage': true,
            'can_create': true,
            'items': [],
            'maintenance': [],
            'loans': [],
          }
        : request.path.contains('/clubs')
        ? [
            {'id': 39, 'name': 'QA'},
          ]
        : request.path.contains('settings')
        ? {}
        : existingPost && request.path == '/api/v1/feed'
        ? [
            {'id': 39, 'content': 'Vorher', 'can_update': true},
          ]
        : [];
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

class _Images extends ImagePickerPlatform {
  final calls = <ImageSource>[];
  bool cancel = false;
  bool deny = true;
  @override
  Future<XFile?> getImageFromSource({
    required ImageSource source,
    ImagePickerOptions options = const ImagePickerOptions(),
  }) async {
    calls.add(source);
    if (cancel) return null;
    if (deny && source == ImageSource.camera) {
      throw PlatformException(
        code: 'camera_access_denied',
        message: 'native-only',
      );
    }
    return XFile.fromData(_pixel, name: 'qa.png', mimeType: 'image/png');
  }
}

class _Files extends FilePicker {
  late Future<FilePickerResult?> Function(bool multiple) pick;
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
  }) => pick(allowMultiple);
}

Future<void> _open(
  WidgetTester tester,
  Widget screen, {
  bool existingPost = false,
  double width = 360,
}) async {
  tester.view.physicalSize = Size(width, 800);
  tester.view.devicePixelRatio = 1;
  addTearDown(tester.view.reset);
  final offline = _Offline(existingPost);
  addTearDown(() => expect(offline.writes, isEmpty));
  await tester.pumpWidget(
    AirmiusScope(
      language: AirmiusLanguage.de,
      setLanguage: (_) {},
      child: AirmiusServicesScope(
        container: AirmiusServiceContainer(
          environment: const AirmiusAppEnvironment(
            apiBaseUrl: 'http://127.0.0.1:44941',
            enableOfflineQueue: false,
          ),
          transport: offline,
        ),
        child: MaterialApp(home: screen),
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
  for (final (language, text) in [
    (AirmiusLanguage.en, 'Camera access is off'),
    (AirmiusLanguage.fr, 'L’accès à la caméra'),
    (AirmiusLanguage.ar, 'الوصول إلى الكاميرا'),
  ]) {
    testWidgets('T35-15 localized camera denial at 160% in ${language.code}', (
      tester,
    ) async {
      tester.view.physicalSize = const Size(360, 800);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.reset);
      late Future<bool> choice;
      await tester.pumpWidget(
        AirmiusScope(
          language: language,
          setLanguage: (_) {},
          child: MaterialApp(
            builder: (context, child) => Directionality(
              textDirection: language.isRtl
                  ? TextDirection.rtl
                  : TextDirection.ltr,
              child: MediaQuery(
                data: MediaQuery.of(
                  context,
                ).copyWith(textScaler: TextScaler.linear(1.6)),
                child: child!,
              ),
            ),
            home: Builder(
              builder: (context) => Scaffold(
                body: TextButton(
                  onPressed: () {
                    choice = showMediaPickerError(
                      context,
                      MediaPickerFailure.cameraDenied,
                      alternative: AirmiusScope.of(
                        context,
                      ).t('inventory.image.gallery'),
                    );
                  },
                  child: const Text('QA39'),
                ),
              ),
            ),
          ),
        ),
      );
      await _tap(tester, find.text('QA39'));
      expect(find.textContaining(text), findsOneWidget);
      await _tap(tester, find.byType(FilledButton));
      expect(await choice, isTrue);
    });
  }
  testWidgets('T35-15 denied camera offers gallery and permits a later retry', (
    tester,
  ) async {
    final old = ImagePickerPlatform.instance;
    final images = _Images();
    ImagePickerPlatform.instance = images;
    addTearDown(() => ImagePickerPlatform.instance = old);
    await _open(tester, const ClubAssetInventoryCheckoutSuiteScreen());
    await _tap(tester, find.byIcon(Icons.add_circle_outline));
    final select = find.text('Bild hinzufügen oder ersetzen');
    await _tap(tester, select);
    await _tap(tester, find.text('Foto aufnehmen'));
    expect(find.textContaining('Kamerazugriff'), findsOneWidget);
    expect(find.textContaining('native-only'), findsNothing);
    expect(images.calls, [ImageSource.camera]);
    await _tap(tester, find.text('Aus Galerie auswählen'));
    expect(find.text('Bild entfernen'), findsOneWidget);
    images.cancel = true;
    await _tap(tester, select);
    await _tap(tester, find.text('Foto aufnehmen'));
    expect(find.text('Bild entfernen'), findsOneWidget);
    expect(find.byType(AlertDialog), findsNothing);
    images.cancel = false;
    images.deny = false;
    await _tap(tester, select);
    await _tap(tester, find.text('Foto aufnehmen'));
    expect(images.calls, [
      ImageSource.camera,
      ImageSource.gallery,
      ImageSource.camera,
      ImageSource.camera,
    ]);
    expect(find.text('Bild entfernen'), findsOneWidget);
  });
  testWidgets(
    'T35-15 failed and cancelled picks retain draft, late results do not leak',
    (tester) async {
      final files = _Files();
      FilePicker.platform = files;
      await _open(tester, const FeedCommunitySocialSuiteScreen());
      await _tap(tester, find.text('Ersten Beitrag erstellen'));
      await tester.enterText(find.byType(TextField).first, 'Probe 39');
      final choose = find.text('Video / Dateien');
      files.pick = (_) async => throw PlatformException(
        code: 'file_picker_error',
        message: 'native-only',
      );
      await _tap(tester, choose);
      expect(find.textContaining('Dateiauswahl'), findsOneWidget);
      expect(find.textContaining('native-only'), findsNothing);
      await _tap(tester, find.text('Schließen').last);
      files.pick = (many) async => FilePickerResult([
        PlatformFile(
          name: 'probe.txt',
          size: 1,
          bytes: Uint8List.fromList([97]),
        ),
      ]);
      await _tap(tester, choose);
      expect(find.text('Video / Dateien (1)'), findsOneWidget);
      files.pick = (_) async => null;
      await _tap(tester, choose);
      expect(find.text('Video / Dateien (1)'), findsOneWidget);
      expect(find.text('Probe 39'), findsOneWidget);
      final late = Completer<FilePickerResult?>();
      files.pick = (_) => late.future;
      await _tap(tester, find.text('Bild'));
      await tester.binding.handlePopRoute();
      await tester.pumpAndSettle();
      late.complete(
        FilePickerResult([
          PlatformFile(
            name: 'verspaetet.png',
            size: _pixel.length,
            bytes: _pixel,
          ),
        ]),
      );
      await tester.pumpAndSettle();
      expect(tester.takeException(), isNull);
      await _tap(tester, find.text('Ersten Beitrag erstellen'));
      expect(find.text('verspaetet.png'), findsNothing);
      expect(find.text('Probe 39'), findsNothing);
    },
  );
  for (final width in [768.0, 1440.0]) {
    testWidgets(
      'T35-15 edit at $width keeps the chosen file on provider failure',
      (tester) async {
        final files = _Files();
        FilePicker.platform = files;
        await _open(
          tester,
          const FeedCommunitySocialSuiteScreen(),
          existingPost: true,
          width: width,
        );
        await _tap(tester, find.byIcon(Icons.more_horiz).first);
        await _tap(tester, find.text('Beitrag bearbeiten'));
        files.pick = (_) async => FilePickerResult([
          PlatformFile(name: 'logo.png', size: 1, path: '/qa39/logo.png'),
        ]);
        await _tap(tester, find.text('Bild'));
        expect(find.text('logo.png'), findsOneWidget);
        files.pick = (_) async =>
            FilePickerResult([PlatformFile(name: 'blocked.png', size: 1)]);
        await _tap(tester, find.text('Bild'));
        expect(find.textContaining('Dateiauswahl'), findsOneWidget);
        await _tap(tester, find.text('Schließen').last);
        expect(find.text('logo.png'), findsOneWidget);
        files.pick = (_) async =>
            throw PlatformException(code: 'file_picker_error');
        await _tap(tester, find.text('Video / Dateien'));
        await _tap(tester, find.text('Schließen').last);
        expect(find.text('logo.png'), findsOneWidget);
      },
    );
  }
}
