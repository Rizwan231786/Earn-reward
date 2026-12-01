import 'package:flutter_secure_storage/flutter_secure_storage.dart';

class Tokens {
  final String accessToken;
  final String refreshToken;
  const Tokens(this.accessToken, this.refreshToken);
}

abstract class TokenStore {
  Future<Tokens?> read();
  Future<void> write(Tokens tokens);
  Future<void> clear();
}

/// Tokens live in Android Keystore-backed encrypted storage.
class SecureTokenStore implements TokenStore {
  static const _access = 'pocketpc.access';
  static const _refresh = 'pocketpc.refresh';
  final FlutterSecureStorage _storage;

  SecureTokenStore([FlutterSecureStorage? storage]) : _storage = storage ?? const FlutterSecureStorage();

  @override
  Future<Tokens?> read() async {
    final a = await _storage.read(key: _access);
    final r = await _storage.read(key: _refresh);
    if (a == null || r == null) return null;
    return Tokens(a, r);
  }

  @override
  Future<void> write(Tokens tokens) async {
    await _storage.write(key: _access, value: tokens.accessToken);
    await _storage.write(key: _refresh, value: tokens.refreshToken);
  }

  @override
  Future<void> clear() async {
    await _storage.delete(key: _access);
    await _storage.delete(key: _refresh);
  }
}

class MemoryTokenStore implements TokenStore {
  Tokens? _t;
  @override
  Future<Tokens?> read() async => _t;
  @override
  Future<void> write(Tokens tokens) async => _t = tokens;
  @override
  Future<void> clear() async => _t = null;
}
