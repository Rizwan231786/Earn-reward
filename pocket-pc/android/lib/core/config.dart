import 'package:flutter/foundation.dart';

/// Build-time configuration. Contains NO secrets: only the public API endpoint.
///
///   flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000
///   flutter build appbundle --dart-define=API_BASE_URL=https://api.yourdomain.com
class AppConfig {
  static const String apiBaseUrl =
      String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000');

  /// Release builds must talk to the backend over HTTPS.
  static void assertSecure() {
    if (kReleaseMode && !apiBaseUrl.startsWith('https://')) {
      throw StateError('Release builds require an https:// API_BASE_URL');
    }
  }
}
