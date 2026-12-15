import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_api_models.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_l10n.dart';
import 'package:airmius/core/airmius_service_container.dart';
import 'package:airmius/core/airmius_services_scope.dart';
import 'package:airmius/screens/marketplace_screen.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

class _Files extends FilePicker {
  final saved = <String, Uint8List>{};
  @override
  Future<String?> saveFile({
    String? dialogTitle,
    String? fileName,
    String? initialDirectory,
    FileType type = FileType.any,
    List<String>? allowedExtensions,
    Uint8List? bytes,
    bool lockParentWindow = false,
  }) async {
    expect(allowedExtensions, ['pdf']);
    saved[fileName!] = bytes!;
    return fileName;
  }
}

class _Orders implements AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    const order = {
      'id': 42,
      'status': 'completed',
      'amount_cents': 5220,
      'currency': 'EUR',
      'refunded_cents': 1980,
      'documents': {
        'invoice': {
          'number': 'QA-RE',
          'available': true,
          'url': 'https://external.example.test/old-link',
        },
        'credit_note': {
          'number': 'QA-GS',
          'available': true,
          'url': 'https://external.example.test/old-link',
        },
      },
    };
    final Object data = request.path.endsWith('/orders')
        ? [order]
        : request.path.endsWith('/orders/42')
        ? order
        : [];
    return AirmiusApiResponse(
      statusCode: 200,
      body: jsonEncode({'data': data}),
    );
  }
}

List<int> _document(String type) {
  const dir = String.fromEnvironment('QA_COMMERCE_PDF_DIR');
  if (dir.isEmpty) return ascii.encode('%PDF-1.4\n$type\n%%EOF');
  return File('$dir/a28-$type.pdf').readAsBytesSync();
}

void main() {
  testWidgets(
    'T30-09 downloads both authenticated order PDFs and rejects error responses and a changed account',
    (tester) async {
      final files = _Files();
      FilePicker.platform = files;
      await tester.binding.setSurfaceSize(const Size(390, 844));
      addTearDown(() => tester.binding.setSurfaceSize(null));
      final store = AirmiusMemoryTokenStore();
      final services = AirmiusServiceContainer(
        environment: const AirmiusAppEnvironment(
          apiBaseUrl: 'https://example.test',
          enableOfflineQueue: false,
        ),
        transport: _Orders(),
        tokenStore: store,
      );
      addTearDown(services.authState.dispose);
      Future<void> switchUser(int id) async {
        await store.write(
          AirmiusSession(
            token: 'test-$id',
            locale: 'de',
            user: AirmiusUser.fromJson({'id': id, 'name': 'Synthetic'}),
          ),
        );
        await services.authState.restore();
      }

      await switchUser(1);
      final requested = <String>[];
      var mode = 'pdf';
      Future<http.Response> send(http.Request request) async {
        expect(request.url.origin, 'https://example.test');
        expect(request.followRedirects, isFalse);
        expect(request.headers['Authorization'], 'Bearer test-1');
        expect(request.headers['Accept'], 'application/pdf');
        requested.add(request.url.path);
        if (mode == 'other') await switchUser(2);
        if (mode == 'forbidden') return http.Response('Denied', 403);
        if (mode == 'html') {
          return http.Response(
            'Login',
            200,
            headers: {'content-type': 'application/pdf'},
          );
        }
        return http.Response.bytes(
          _document(request.url.pathSegments.last),
          200,
          headers: {'content-type': 'application/pdf'},
        );
      }

      await http.runWithClient(() async {
        await tester.pumpWidget(
          AirmiusScope(
            language: AirmiusLanguage.de,
            setLanguage: (_) {},
            child: AirmiusServicesScope(
              container: services,
              child: const MaterialApp(
                locale: Locale('de'),
                supportedLocales: [Locale('de')],
                localizationsDelegates: GlobalMaterialLocalizations.delegates,
                home: MarketplaceScreen(initialSection: 'orders'),
              ),
            ),
          ),
        );
        await tester.pumpAndSettle();
        final row = find.textContaining('#42');
        await tester.ensureVisible(row);
        await tester.tap(row);
        await tester.pumpAndSettle();
        Future<void> tap(String label) async {
          final button = find.text(label);
          await tester.scrollUntilVisible(
            button,
            130,
            scrollable: find.byType(Scrollable).last,
          );
          await tester.pumpAndSettle();
          await tester.tap(button);
          await tester.pumpAndSettle();
        }

        await tap('Rechnung');
        await tap('Gutschrift');
        expect(requested, [
          '/api/v1/commerce/orders/42/invoice',
          '/api/v1/commerce/orders/42/credit-note',
        ]);
        expect(files.saved['QA-RE.pdf'], _document('invoice'));
        expect(files.saved['QA-GS.pdf'], _document('credit-note'));
        files.saved.clear();
        for (final attempt in ['forbidden', 'html', 'other']) {
          mode = attempt;
          await tap('Rechnung');
          expect(files.saved, isEmpty);
          await tester.pump(const Duration(seconds: 5));
          await tester.pumpAndSettle();
        }
        expect(requested, hasLength(5));
        await tap('Gutschrift');
        expect(requested, hasLength(5));
        expect(files.saved, isEmpty);
        expect(tester.takeException(), isNull);
      }, () => MockClient(send));
    },
  );
}
