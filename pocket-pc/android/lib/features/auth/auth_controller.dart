import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../core/api_client.dart';
import '../../core/device_service.dart';
import '../../core/models.dart';
import '../../core/token_store.dart';

enum AuthStatus { unknown, signedOut, signedIn }

/// Owns the signed-in user and talks to the auth endpoints.
class AuthController extends ChangeNotifier {
  final ApiClient api;
  AuthStatus status = AuthStatus.unknown;
  User? user;
  bool onboardingSeen = false;
  final DeviceService device;

  AuthController(this.api, {DeviceService? device}) : device = device ?? DeviceService(api) {
    api.onSessionExpired = _expired;
  }

  void _expired() {
    user = null;
    status = AuthStatus.signedOut;
    notifyListeners();
  }

  /// Restore a session at app start. Only marks signed-in if the backend confirms the token.
  Future<void> bootstrap() async {
    final prefs = await SharedPreferences.getInstance();
    onboardingSeen = prefs.getBool('onboarding_seen') ?? false;
    final t = await api.tokens.read();
    if (t == null) {
      status = AuthStatus.signedOut;
    } else {
      try {
        user = User.fromJson(await api.get('/api/v1/me') as Map<String, dynamic>);
        status = AuthStatus.signedIn;
        _registerDevice();
      } on ApiException catch (e) {
        if (e.isNetwork) {
          // Offline: keep the tokens but we cannot confirm the session yet.
          status = AuthStatus.signedOut;
        } else {
          await api.tokens.clear();
          status = AuthStatus.signedOut;
        }
      }
    }
    notifyListeners();
  }

  Future<void> markOnboardingSeen() async {
    onboardingSeen = true;
    (await SharedPreferences.getInstance()).setBool('onboarding_seen', true);
    notifyListeners();
  }

  Future<void> _storeAuth(Map<String, dynamic> data) async {
    final t = data['tokens'] as Map<String, dynamic>;
    await api.tokens.write(Tokens(t['access_token'] as String, t['refresh_token'] as String));
    user = User.fromJson(data['user'] as Map<String, dynamic>);
    status = AuthStatus.signedIn;
    notifyListeners();
    _registerDevice();
  }

  /// Best effort: report device capabilities so the backend can recommend a stream mode.
  Future<void> _registerDevice() async {
    try {
      await device.register();
    } catch (_) {
      // Non-fatal; retried on next launch.
    }
  }

  Future<void> reloadUser() async {
    user = User.fromJson(await api.get('/api/v1/me') as Map<String, dynamic>);
    notifyListeners();
  }

  Future<void> updateProfile(Map<String, dynamic> changes) async {
    user = User.fromJson(await api.patch('/api/v1/me/profile', changes) as Map<String, dynamic>);
    notifyListeners();
  }

  Future<void> changePassword(String current, String next) async {
    await api.post('/api/v1/me/password', {'current_password': current, 'new_password': next});
    // The server revoked every session, including this one.
    await api.tokens.clear();
    _expired();
  }

  /// Permanently deletes the account on the server (stops and erases the cloud PC, deletes files).
  Future<void> deleteAccount(String password) async {
    await api.post('/api/v1/me/delete', {'password': password, 'confirm': true});
    await api.tokens.clear();
    _expired();
  }

  Future<void> logoutAll() async {
    try {
      await api.post('/api/v1/auth/logout-all');
    } on ApiException {
      // still sign out locally
    }
    await api.tokens.clear();
    _expired();
  }

  Future<void> login(String email, String password) async {
    String? installationId;
    try {
      installationId = await device.getInstallationId();
    } catch (_) {}
    final data = await api.post('/api/v1/auth/login',
        {'email': email.trim(), 'password': password, 'installation_id': installationId}, false);
    await _storeAuth(data as Map<String, dynamic>);
  }

  Future<void> register(String name, String email, String password) async {
    final data = await api.post('/api/v1/auth/register',
        {'display_name': name.trim(), 'email': email.trim(), 'password': password, 'accept_terms': true}, false);
    await _storeAuth(data as Map<String, dynamic>);
  }

  Future<void> logout() async {
    final t = await api.tokens.read();
    if (t != null) {
      try {
        await api.post('/api/v1/auth/logout', {'refresh_token': t.refreshToken});
      } on ApiException {
        // Server unreachable: still sign out locally.
      }
    }
    await api.tokens.clear();
    _expired();
  }
}
