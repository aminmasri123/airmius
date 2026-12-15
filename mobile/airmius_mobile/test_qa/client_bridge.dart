import 'dart:convert';
import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:flutter_test/flutter_test.dart';

Future<void> withTestAthlete(
  Future<void> Function(AirmiusApiClient, String, String, int?) exercise,
) async {
  final user = await openTestAthlete();
  try {
    await exercise(user.api, user.phase, user.key, user.id);
  } finally {
    await user.api.logout();
  }
}

Future<({AirmiusApiClient api, String phase, String key, int? id})>
openTestAthlete() async {
  final env = Platform.environment;
  final base = env['QA_BRIDGE_URL']!;
  final state = env['QA_BRIDGE_DIR']!;
  final email = env['QA_BRIDGE_ACCOUNT'] ?? 'sportler@airmius.test';
  expect(
    email,
    matches(
      r'^(sportler|qa-(ai|recipient|teammitglied|motivation|workspace|team-[ab]|chat-(ada|ben|caro))-[a-f0-9]{10})@airmius\.test$',
    ),
  );
  final phase = env['QA_BRIDGE_PHASE']!;
  final parts = env['QA_BRIDGE_ID']!.split(':');
  final digest = parts.first;
  final logId = parts.length == 2 ? int.parse(parts.last) : null;
  expect(base, matches(r'^http://127\.0\.0\.1:[0-9]+$'));
  expect(digest, matches(r'^[a-f0-9]{32}$'));
  expect(phase, anyOf('start', 'verify'));
  expect(env['APPDATA'], state);
  final http = HttpClient();
  try {
    final request = await http.getUrl(Uri.parse('$base/up'));
    request.followRedirects = false;
    final response = await request.close();
    expect(response.statusCode, 200);
    expect(response.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
    await response.drain<void>();
  } finally {
    http.close(force: true);
  }

  final credentials = jsonDecode(
    await File('$state/credentials.json').readAsString(),
  );
  final api = AirmiusApiClient(
    transport: AirmiusHttpTransport(baseUrl: base),
    baseUrl: base,
  );
  final signed = await api.login(
    email: email,
    password: credentials['password'],
  );
  final token = signed['data']?['token'] as String?;
  if (token == null || token.isEmpty) fail('QA login failed');
  final auth = AirmiusApiClient(
    transport: api.transport,
    baseUrl: base,
    token: token,
  );
  return (api: auth, phase: phase, key: digest, id: logId);
}
