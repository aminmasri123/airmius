import 'dart:io';

import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_http_transport_io.dart';
import 'package:airmius/core/airmius_social_login.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const base = 'http://127.0.0.1:45193';
  final previous = HttpOverrides.current;
  TestWidgetsFlutterBinding.ensureInitialized();
  HttpOverrides.global = previous;

  test(
    'T01-14 real Laravel callback, Flutter exchange and profile fetch',
    () async {
      expect(Platform.environment['AIRMIUS_QA_SOCIAL'], '1');
      // This opt-in integration test runs outside test/ and must never use real keys.
      // ignore: invalid_use_of_visible_for_testing_member
      FlutterSecureStorage.setMockInitialValues({});
      final http = HttpClient()..findProxy = (_) => 'DIRECT';
      addTearDown(() => http.close(force: true));
      final cookies = <String, Cookie>{};
      Future<String?> read(Uri url, int status) async {
        expect(url.origin, base);
        final req = await http.getUrl(url);
        req.followRedirects = false;
        req.cookies.addAll(cookies.values);
        final res = await req.close();
        expect(res.headers.value('x-airmius-browser-qa'), 'isolated-sqlite');
        expect(res.headers.value('x-airmius-qa-suite'), 'social');
        expect(res.statusCode, status);
        for (final cookie in res.cookies) {
          cookies[cookie.name] = cookie;
        }
        await res.drain<void>();
        return res.headers.value(HttpHeaders.locationHeader);
      }

      await read(Uri.parse('$base/login'), 200);
      final state = AirmiusAuthState(
        tokenStore: AirmiusMemoryTokenStore(),
        clientFactory: (session) => AirmiusApiClient(
          transport: const AirmiusHttpTransport(baseUrl: base),
          baseUrl: base,
          token: session?.token,
        ),
      );
      addTearDown(state.dispose);
      final login = AirmiusSocialLogin();
      final challenge = await login.begin('google');
      final redirect = await read(
        Uri.parse('$base/auth/google/redirect').replace(
          queryParameters: {
            'mobile': '1',
            'return_url': 'airmius://auth/callback',
            'locale': 'de',
            'code_challenge': challenge,
          },
        ),
        302,
      );
      final callback = Uri.parse(redirect!);
      expect(callback.path, '/auth/google/callback');
      final result = Uri.parse((await read(callback, 302))!);
      expect(
        result.replace(fragment: '').toString().split('#').first,
        'airmius://auth/callback',
      );
      final params = Uri.splitQueryString(result.fragment);
      expect(params.containsKey('token'), isFalse);
      expect(params.containsKey('code'), isTrue);
      await AirmiusSocialLogin().complete(result, state, 'de');
      expect(state.isAuthenticated, isTrue, reason: state.error);
      expect(state.user?.email, 'social-roundtrip@airmius.test');
      await state.signOut();
      expect(state.isAuthenticated, isFalse);
    },
  );
}
