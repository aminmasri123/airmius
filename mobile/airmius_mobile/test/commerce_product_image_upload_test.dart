import 'dart:typed_data';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/commerce_product_image_upload.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

class _UnusedTransport extends AirmiusApiTransport {
  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) =>
      throw UnimplementedError();
}

void main() {
  final api = AirmiusApiClient(
    transport: _UnusedTransport(),
    baseUrl: 'https://example.test/api/v1',
    token: 'test-token',
  );
  test('sends authenticated multipart and reads image URL', () async {
    final transport = MockClient((request) async {
      expect(
        request.url.toString(),
        'https://example.test/api/v1/admin/commerce/product-images',
      );
      expect(request.headers['Authorization'], 'Bearer test-token');
      expect(request.headers['content-type'], contains('multipart/form-data'));
      expect(request.body, contains('name="image"; filename="shirt.png"'));
      return http.Response(
        '{"data":{"url":"https://example.test/shirt.png"}}',
        201,
      );
    });
    expect(
      await uploadCommerceProductImage(
        api: api,
        bytes: Uint8List.fromList([1, 2, 3]),
        filename: 'shirt.png',
        transport: transport,
      ),
      'https://example.test/shirt.png',
    );
  });
  test(
    'rejects bad files without network and exposes failed server responses',
    () async {
      var calls = 0;
      final transport = MockClient((_) async {
        calls++;
        return http.Response('{"message":"Forbidden"}', 403);
      });
      for (final filename in ['script.svg', 'text.txt']) {
        await expectLater(
          uploadCommerceProductImage(
            api: api,
            bytes: Uint8List(3),
            filename: filename,
            transport: transport,
          ),
          throwsArgumentError,
        );
      }
      await expectLater(
        uploadCommerceProductImage(
          api: api,
          bytes: Uint8List(8192 * 1024 + 1),
          filename: 'big.png',
          transport: transport,
        ),
        throwsArgumentError,
      );
      expect(calls, 0);
      await expectLater(
        uploadCommerceProductImage(
          api: api,
          bytes: Uint8List(3),
          filename: 'shirt.png',
          transport: transport,
        ),
        throwsA(isA<AirmiusApiException>()),
      );
      expect(calls, 1);
    },
  );
}
