import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Server configuration. Contains NO secrets: only the public API endpoint.
///
/// The build-time default comes from `--dart-define=API_BASE_URL=...`. The user (or operator) can change it at runtime
/// (Sign-in screen → Server), so the same APK keeps working when the backend moves — e.g. from the first VPS to a paid
/// cloud — without rebuilding or reinstalling. Which cloud runs the Windows PCs is decided by the backend, not the app.
class AppConfig {
  static const String defaultApiBaseUrl =
      String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000');
  static const _prefsKey = 'server_url';

  /// Returns an error message, or null when [url] is acceptable.
  /// Release builds only accept HTTPS; plain HTTP is allowed in debug builds for local testing.
  static String? validate(String url, {bool release = kReleaseMode}) {
    final u = Uri.tryParse(url.trim());
    if (u == null || !u.hasScheme || u.host.isEmpty) return 'Enter a full address, e.g. https://api.example.com';
    if (u.scheme != 'https' && (release || u.scheme != 'http')) return 'The server address must start with https://';
    if (u.hasQuery || u.hasFragment || (u.path.isNotEmpty && u.path != '/')) return 'Use only the server address, without a path';
    return null;
  }

  static String normalise(String url) {
    final u = Uri.parse(url.trim());
    return u.replace(path: '', query: null, fragment: null).toString().replaceAll(RegExp(r'[/?#]+$'), '');
  }

  /// The address to use at start-up: a saved override, else the build default (if valid for this build).
  static Future<String> load() async {
    final saved = (await SharedPreferences.getInstance()).getString(_prefsKey);
    if (saved != null && validate(saved) == null) return saved;
    return defaultApiBaseUrl;
  }

  static Future<void> save(String url) async =>
      (await SharedPreferences.getInstance()).setString(_prefsKey, normalise(url));
}
