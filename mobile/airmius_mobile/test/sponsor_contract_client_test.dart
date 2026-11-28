import 'dart:typed_data';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/sponsor_contract_client.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;

class _UnusedTransport extends AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) =>
      throw UnimplementedError();
}

class _UploadTransport extends http.BaseClient {
  int status = 201;
  http.MultipartRequest? lastRequest;
  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    lastRequest = request as http.MultipartRequest;
    return http.StreamedResponse(Stream.value('{}'.codeUnits), status);
  }
}

void main() {
  final api = AirmiusApiClient(
    transport: _UnusedTransport(),
    baseUrl: 'https://example.test/api/v1',
    token: 'test-token',
  );
  final file = PlatformFile(
    name: 'contract.pdf',
    size: 4,
    bytes: Uint8List.fromList([1, 2, 3, 4]),
  );

  test(
    'update sends method override, authentication and contract bytes',
    () async {
      final transport = _UploadTransport();
      // A malformed success response must also keep the editor open.
      await expectLater(
        saveSponsorWithContract(
          api,
          {'name': 'Partner', 'club_id': null},
          7,
          file,
          transport: transport,
        ),
        throwsStateError,
      );
      final request = transport.lastRequest!;
      expect(request.url.path, '/api/v1/sponsor-management/7');
      expect(request.fields['_method'], 'PUT');
      expect(request.fields['name'], 'Partner');
      expect(request.fields['club_id'], '');
      expect(request.headers['Authorization'], 'Bearer test-token');
      expect(request.files.single.field, 'contract_file');
      expect(request.files.single.filename, 'contract.pdf');
      expect(request.files.single.length, 4);
    },
  );

  test(
    'failed upload propagates error and can be retried with same file',
    () async {
      final transport = _UploadTransport()..status = 422;
      for (var attempt = 0; attempt < 2; attempt++) {
        await expectLater(
          saveSponsorWithContract(
            api,
            {'name': 'Partner'},
            null,
            file,
            transport: transport,
          ),
          throwsA(isA<AirmiusApiException>()),
        );
        expect(transport.lastRequest!.url.path, '/api/v1/sponsor-management');
        expect(transport.lastRequest!.fields.containsKey('_method'), false);
        expect(transport.lastRequest!.files.single.length, 4);
      }
      expect(file.bytes, [1, 2, 3, 4]);
    },
  );
}
