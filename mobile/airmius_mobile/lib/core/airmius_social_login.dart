import 'dart:convert';
import 'dart:math';

import 'package:crypto/crypto.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'airmius_auth_state.dart';

/// Retain the verifier across a browser round trip or an Android process restart.
class AirmiusSocialLogin {
  AirmiusSocialLogin({FlutterSecureStorage? storage})
    : _storage =
          storage ??
          FlutterSecureStorage(
            aOptions: AndroidOptions(migrateWithBackup: true),
          );

  static const _key = 'airmius.social.pending.v1';
  final FlutterSecureStorage _storage;
  bool _busy = false;

  static String challenge(String verifier) => base64Url
      .encode(sha256.convert(utf8.encode(verifier)).bytes)
      .replaceAll('=', '');

  Future<String> begin(String provider) async {
    final random = Random.secure();
    final verifier = base64Url
        .encode(List.generate(32, (_) => random.nextInt(256)))
        .replaceAll('=', '');
    await _storage.write(
      key: _key,
      value: jsonEncode({
        'provider': provider,
        'verifier': verifier,
        'created': DateTime.now().millisecondsSinceEpoch,
      }),
    );
    return challenge(verifier);
  }

  Future<void> complete(Uri uri, AirmiusAuthState auth, String locale) async {
    if (_busy || auth.isAuthenticated) return;
    _busy = true;
    try {
      final raw = await _storage.read(key: _key);
      if (raw == null || auth.isAuthenticated) return;
      final data = jsonDecode(raw) as Map<String, dynamic>;
      final params = Uri.splitQueryString(uri.fragment);
      final verifier = data['verifier'] as String;
      if (params['provider'] != data['provider'] ||
          params['challenge'] != challenge(verifier)) {
        return;
      }
      await _storage.delete(key: _key);
      if (auth.isAuthenticated) return;
      final elapsed =
          DateTime.now().millisecondsSinceEpoch - (data['created'] as int);
      final code = params['code'] ?? '';
      if (elapsed < 0 ||
          elapsed > const Duration(minutes: 17).inMilliseconds ||
          params.containsKey('error') ||
          code.isEmpty) {
        auth.socialLoginError(params['error'], locale);
        return;
      }
      await auth.exchangeSocialLogin(
        code: code,
        verifier: verifier,
        locale: locale,
      );
    } catch (_) {
      auth.socialLoginError(null, locale);
    } finally {
      _busy = false;
    }
  }
}
