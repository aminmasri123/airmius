import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;
import 'package:http_parser/http_parser.dart';

import 'airmius_api_client.dart';
import 'commerce_product_draft.dart';

Future<String> uploadCommerceProductImage({
  required AirmiusApiClient api,
  required Uint8List bytes,
  required String filename,
  http.Client? transport,
}) async {
  final extension = filename.split('.').last.toLowerCase();
  if (!['jpg', 'jpeg', 'png', 'webp'].contains(extension) ||
      bytes.isEmpty ||
      bytes.length > 8192 * 1024) {
    throw ArgumentError('Bitte JPEG, PNG oder WebP bis 8 MB wählen.');
  }
  final base = Uri.parse(api.baseUrl);
  var prefix = base.path.replaceFirst(RegExp(r'/+$'), '');
  if (prefix == '/api' || prefix == '/api/v1') prefix = '';
  const path = '/api/v1/admin/commerce/product-images';
  final request =
      http.MultipartRequest(
          'POST',
          Uri(
            scheme: base.scheme,
            host: base.host == 'app.airmius.com' ? 'airmius.com' : base.host,
            port: base.hasPort ? base.port : null,
            path: '$prefix$path',
          ),
        )
        ..headers.addAll({
          'Accept': 'application/json',
          'X-Airmius-Locale': api.locale,
          if (api.token != null) 'Authorization': 'Bearer ${api.token}',
        })
        ..files.add(
          http.MultipartFile.fromBytes(
            'image',
            bytes,
            filename: filename,
            contentType: MediaType(
              'image',
              extension == 'jpg' ? 'jpeg' : extension,
            ),
          ),
        );
  final client = transport ?? http.Client();
  try {
    final response = await http.Response.fromStream(
      await client.send(request).timeout(const Duration(seconds: 60)),
    ).timeout(const Duration(seconds: 60));
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw AirmiusApiException(
        statusCode: response.statusCode,
        body: response.body,
        path: path,
      );
    }
    final decoded = jsonDecode(response.body) as Map;
    final url = (decoded['data'] as Map?)?['url'] as String?;
    if (url == null || url.isEmpty || !commerceImageUrlValid(url)) {
      throw const FormatException('Ungültige Bildadresse vom Server.');
    }
    return url;
  } finally {
    if (transport == null) client.close();
  }
}
