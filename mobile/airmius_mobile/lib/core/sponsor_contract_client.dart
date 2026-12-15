import 'dart:convert';
import 'dart:typed_data';
import 'package:file_picker/file_picker.dart';
import 'package:http/http.dart' as http;
import 'airmius_api_client.dart';

Future<({String name, Uint8List bytes})> downloadSponsorContract(
  AirmiusApiClient api,
  int sponsorId, {
  http.Client? transport,
}) async {
  if (api.token?.isNotEmpty != true || sponsorId < 1) {
    throw StateError('Expected an authenticated sponsor contract download');
  }
  final base = Uri.parse(api.baseUrl);
  var prefix = base.path.replaceFirst(RegExp(r'/+$'), '');
  if (prefix == '/api' || prefix == '/api/v1') prefix = '';
  final path = '$prefix/api/v1/sponsor-management/$sponsorId/contract';
  final request =
      http.Request('GET', base.replace(path: path, query: '', fragment: ''))
        ..followRedirects = false
        ..headers['Authorization'] = 'Bearer ${api.token}'
        ..headers['Accept'] = 'application/json';
  final client = transport ?? http.Client();
  try {
    final response = await http.Response.fromStream(
      await client.send(request).timeout(const Duration(seconds: 30)),
    ).timeout(const Duration(seconds: 90));
    if (response.statusCode != 200) {
      throw AirmiusApiException(
        statusCode: response.statusCode,
        body: '',
        path: path,
      );
    }
    // A replacement may have a new name. Never use a stale label or save a login response.
    final header = response.headers['content-disposition'] ?? '';
    final encoded = RegExp(
      "filename\\*\\s*=\\s*UTF-8''([^;]+)",
      caseSensitive: false,
    ).firstMatch(header);
    final plain = RegExp(
      r'filename\s*=\s*(?:"([^"]+)"|([^;]+))',
      caseSensitive: false,
    ).firstMatch(header);
    final name = encoded == null
        ? (plain?.group(1) ?? plain?.group(2) ?? '').trim()
        : Uri.decodeComponent(encoded.group(1)!.trim());
    if (!header.toLowerCase().startsWith('attachment;') ||
        !RegExp(r'\.(pdf|docx?)$', caseSensitive: false).hasMatch(name) ||
        RegExp(r'[/\\\x00-\x1f]').hasMatch(name) ||
        response.bodyBytes.isEmpty) {
      throw StateError('Invalid contract response');
    }
    return (name: name, bytes: response.bodyBytes);
  } finally {
    if (transport == null) client.close();
  }
}

Future<AirmiusJson> saveSponsorWithContract(
  AirmiusApiClient api,
  AirmiusJson body,
  int? sponsorId,
  PlatformFile file, {
  http.Client? transport,
}) async {
  final path =
      '/api/v1/sponsor-management${sponsorId == null ? '' : '/$sponsorId'}';
  final base = Uri.parse(api.baseUrl);
  var prefix = base.path.replaceFirst(RegExp(r'/+$'), '');
  if (prefix == '/api' || prefix == '/api/v1') prefix = '';
  final request =
      http.MultipartRequest(
          'POST',
          base.replace(path: '$prefix$path', query: '', fragment: ''),
        )
        ..followRedirects = false
        ..headers.addAll({
          'Accept': 'application/json',
          'X-Airmius-Locale': api.locale,
          if (api.token != null) 'Authorization': 'Bearer ${api.token}',
        })
        ..fields.addAll({
          for (final entry in body.entries)
            entry.key: entry.value?.toString() ?? '',
          if (sponsorId != null) '_method': 'PUT',
        });
  if (file.bytes != null) {
    request.files.add(
      http.MultipartFile.fromBytes(
        'contract_file',
        file.bytes!,
        filename: file.name,
      ),
    );
  } else if (file.path != null) {
    request.files.add(
      await http.MultipartFile.fromPath(
        'contract_file',
        file.path!,
        filename: file.name,
      ),
    );
  } else {
    throw AirmiusApiException(
      statusCode: 0,
      body: 'File could not be read',
      path: path,
    );
  }
  final client = transport ?? http.Client();
  try {
    final response = await http.Response.fromStream(
      await client.send(request).timeout(const Duration(seconds: 90)),
    );
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw AirmiusApiException(
        statusCode: response.statusCode,
        body: response.body,
        path: path,
      );
    }
    final decoded = jsonDecode(response.body);
    if (decoded is! Map<String, dynamic> ||
        decoded['data'] is! Map<String, dynamic>) {
      throw StateError('Invalid upload response');
    }
    return decoded['data'] as Map<String, dynamic>;
  } finally {
    if (transport == null) client.close();
  }
}
