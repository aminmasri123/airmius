import 'airmius_api_client.dart';
import 'airmius_external_url.dart';

Map<String, String> learningVideoHeaders(String url, AirmiusApiClient api) {
  final uri = safeExternalHttpUrl(url);
  final origin = safeExternalHttpUrl(api.baseUrl);
  final token = api.token?.trim();
  if (uri == null ||
      origin == null ||
      uri.origin != origin.origin ||
      uri.hasQuery ||
      uri.hasFragment ||
      token == null ||
      token.isEmpty ||
      !RegExp(
        r'^/api/v1/learning/courses/[0-9]+/videos/[a-zA-Z0-9-]+\.[a-zA-Z0-9]+$',
      ).hasMatch(uri.path)) {
    return const {};
  }
  return {'Authorization': 'Bearer $token'};
}
