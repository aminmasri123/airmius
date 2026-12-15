import 'package:airmius/airmius_app.dart';
import 'package:airmius/core/airmius_api_client.dart';
import 'package:airmius/core/airmius_auth_state.dart';
import 'package:airmius/core/airmius_social_login.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();
  late AirmiusSocialLogin login;
  late AirmiusAuthState state;
  late AirmiusMemoryTokenStore store;
  late _Client client;

  setUp(() {
    FlutterSecureStorage.setMockInitialValues({});
    store = AirmiusMemoryTokenStore();
    client = _Client();
    state = AirmiusAuthState(
      tokenStore: store,
      clientFactory: (session) => AirmiusApiClient(
        transport: client,
        baseUrl: 'https://airmius.test',
        token: session?.token,
      ),
    );
    login = AirmiusSocialLogin();
    addTearDown(state.dispose);
  });

  Uri result(
    String challenge, {
    String result = 'code=qa-code',
    String provider = 'google',
  }) => Uri.parse(
    'airmius://auth/callback#$result&provider=$provider&challenge=$challenge',
  );

  test(
    'app restart retains the proof and repeated delivery creates one session',
    () async {
      final challenge = await login.begin('google');
      final callback = result(challenge);
      final afterRestart = AirmiusSocialLogin();
      await Future.wait([
        afterRestart.complete(callback, state, 'de'),
        afterRestart.complete(callback, state, 'de'),
      ]);
      expect(client.paths, ['/api/v1/auth/social/exchange', '/api/v1/me']);
      expect(
        AirmiusSocialLogin.challenge(client.body['verifier'] as String),
        challenge,
      );
      expect(client.body['code'], 'qa-code');
      expect(state.user?.id, 12);
      expect((await store.read())?.token, 'session-from-api');
      expect(callback.toString(), isNot(contains('session-from-api')));
      await login.complete(callback, state, 'de');
      expect(client.paths, hasLength(2));
    },
  );

  test(
    'a previous login, different provider and raw link cannot switch accounts',
    () async {
      final stale = await login.begin('google');
      final challenge = await login.begin('google');
      await login.complete(result(stale), state, 'de');
      await login.complete(
        result(challenge, provider: 'microsoft'),
        state,
        'de',
      );
      await login.complete(
        Uri.parse('airmius://auth/callback?token=legacy'),
        state,
        'de',
      );
      expect(client.paths, isEmpty);
      await login.complete(result(challenge), state, 'de');
      expect(state.isAuthenticated, isTrue);
    },
  );

  test(
    'a second factor is required before persisting a social session',
    () async {
      client.mfa = true;
      final challenge = await login.begin('google');
      await login.complete(result(challenge), state, 'de');
      expect(state.requiresTwoFactor, isTrue);
      expect(state.supportsTwoFactorEmail, isTrue);
      expect(await store.read(), isNull);
      expect(client.paths, ['/api/v1/auth/social/exchange']);
    },
  );

  test(
    'cancel and account linking prompt are readable, and a fresh attempt works',
    () async {
      for (final reason in ['cancelled', 'link', 'failed']) {
        final challenge = await login.begin('google');
        await login.complete(
          result(challenge, result: 'error=$reason'),
          state,
          'de',
        );
        expect(
          state.error,
          contains(switch (reason) {
            'cancelled' => 'abgebrochen',
            'link' => 'Einstellungen',
            _ => 'erneut',
          }),
        );
        expect(await store.read(), isNull);
      }
      expect(client.paths, isEmpty);
      final challenge = await login.begin('google');
      await login.complete(result(challenge), state, 'de');
      expect(state.isAuthenticated, isTrue);
    },
  );

  test('web callback at the app root is recognized without a query token', () {
    final callback = Uri.parse('https://app.airmius.com/#code=x&challenge=c');
    expect(isAirmiusSocialLoginCallback(callback, web: true), isTrue);
    expect(isAirmiusSocialLoginCallback(callback, web: false), isFalse);
    expect(
      isAirmiusSocialLoginCallback(callback.replace(scheme: 'http'), web: true),
      isFalse,
    );
  });
}

class _Client implements AirmiusApiTransport {
  bool mfa = false;
  final paths = <String>[];
  AirmiusJson body = {};

  @override
  Future<AirmiusApiResponse> send(AirmiusApiRequest request) async {
    paths.add(request.path);
    if (request.path == '/api/v1/auth/social/exchange') {
      expect(request.method, 'POST');
      expect(request.query, isEmpty);
      body = request.body!;
      return AirmiusApiResponse(
        statusCode: mfa ? 202 : 200,
        body: mfa
            ? '{"data":{"two_factor_required":true,"challenge_token":"test-only","available_methods":["email_otp"]}}'
            : '{"data":{"token":"session-from-api"}}',
      );
    }
    return const AirmiusApiResponse(
      statusCode: 200,
      body: '{"data":{"id":12,"name":"QA","role":"athlete"}}',
    );
  }
}
