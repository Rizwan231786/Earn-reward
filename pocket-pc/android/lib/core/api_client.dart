import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'token_store.dart';

class ApiException implements Exception {
  final int statusCode;
  final String code;
  final String message;
  final List<dynamic> details;
  ApiException(this.statusCode, this.code, this.message, [this.details = const []]);

  bool get isNetwork => statusCode == 0;

  /// Human readable, including the first validation detail if present.
  String get userMessage {
    if (details.isNotEmpty && details.first is Map) {
      final d = details.first as Map;
      final field = (d['field'] ?? '').toString();
      final msg = (d['message'] ?? '').toString().replaceFirst('Value error, ', '');
      return field.isEmpty ? msg : '$field: $msg';
    }
    return message;
  }

  @override
  String toString() => 'ApiException($statusCode, $code, $message)';
}

/// Thin JSON client for the Pocket PC backend.
///
/// * Attaches the bearer access token.
/// * On a 401 `token_expired`/`invalid_token`, rotates the refresh token once (single-flight)
///   and retries the request.
/// * If refresh fails, clears tokens and notifies [onSessionExpired].
class ApiClient {
  /// Can change at runtime (Sign-in → Server) without rebuilding the app.
  String baseUrl;
  final http.Client _http;
  final TokenStore tokens;
  void Function()? onSessionExpired;
  Future<bool>? _refreshing;
  final Duration timeout;

  ApiClient({required this.baseUrl, required this.tokens, http.Client? client, this.timeout = const Duration(seconds: 20)})
      : _http = client ?? http.Client();

  Uri _uri(String path) => Uri.parse('$baseUrl$path');

  Future<dynamic> get(String path) => _send('GET', path);
  Future<dynamic> post(String path, [Object? body, bool auth = true]) => _send('POST', path, body: body, auth: auth);
  Future<dynamic> put(String path, Object? body) => _send('PUT', path, body: body);
  Future<dynamic> patch(String path, Object? body) => _send('PATCH', path, body: body);
  Future<dynamic> delete(String path) => _send('DELETE', path);

  Future<dynamic> _send(String method, String path, {Object? body, bool auth = true, bool retried = false}) async {
    final headers = <String, String>{'Accept': 'application/json'};
    if (body != null) headers['Content-Type'] = 'application/json';
    if (auth) {
      final t = await tokens.read();
      if (t != null) headers['Authorization'] = 'Bearer ${t.accessToken}';
    }
    final req = http.Request(method, _uri(path))..headers.addAll(headers);
    if (body != null) req.body = jsonEncode(body);

    http.Response res;
    try {
      res = await http.Response.fromStream(await _http.send(req).timeout(timeout));
    } on TimeoutException {
      throw ApiException(0, 'timeout', 'The server took too long to respond. Check your connection.');
    } catch (e) {
      throw ApiException(0, 'network', 'Cannot reach Pocket PC servers. Check your internet connection.');
    }

    if (res.statusCode == 401 && auth && !retried) {
      final code = _errorCode(res);
      if (code == 'token_expired' || code == 'invalid_token') {
        if (await refresh()) {
          return _send(method, path, body: body, auth: auth, retried: true);
        }
      }
    }
    return _decode(res);
  }

  String? _errorCode(http.Response res) {
    try {
      return (jsonDecode(res.body)['error'] ?? {})['code'] as String?;
    } catch (_) {
      return null;
    }
  }

  dynamic _decode(http.Response res) {
    final ok = res.statusCode >= 200 && res.statusCode < 300;
    dynamic data;
    if (res.body.isNotEmpty) {
      try {
        data = jsonDecode(utf8.decode(res.bodyBytes));
      } catch (_) {
        data = null;
      }
    }
    if (ok) return data;
    final err = (data is Map && data['error'] is Map) ? data['error'] as Map : const {};
    throw ApiException(
      res.statusCode,
      (err['code'] ?? 'http_${res.statusCode}').toString(),
      (err['message'] ?? 'Unexpected server error (${res.statusCode})').toString(),
      (err['details'] as List?) ?? const [],
    );
  }

  Future<Map<String, String>> _authHeaders() async {
    final t = await tokens.read();
    return {if (t != null) 'Authorization': 'Bearer ${t.accessToken}'};
  }

  /// Streams [data] as the raw request body (no buffering of the whole file in memory).
  /// The caller should make an authenticated call first so the access token is fresh,
  /// because a consumed stream cannot be replayed after a 401.
  Future<dynamic> uploadStream(String path, Stream<List<int>> data, int length,
      {void Function(int sent, int total)? onProgress}) async {
    final req = http.StreamedRequest('PUT', _uri(path))
      ..headers.addAll(await _authHeaders())
      ..headers['Content-Type'] = 'application/octet-stream'
      ..contentLength = length;
    var sent = 0;
    data.listen((chunk) {
      sent += chunk.length;
      req.sink.add(chunk);
      onProgress?.call(sent, length);
    }, onDone: req.sink.close, onError: (Object e) {
      req.sink.addError(e);
      req.sink.close();
    }, cancelOnError: true);
    http.Response res;
    try {
      res = await http.Response.fromStream(await _http.send(req));
    } catch (_) {
      throw ApiException(0, 'network', 'Upload interrupted. Check your connection and try again.');
    }
    return _decode(res);
  }

  /// Downloads to [dest] via a temporary file; refreshes the token once if needed.
  Future<File> downloadToFile(String path, File dest, {void Function(int received, int? total)? onProgress, bool retried = false}) async {
    final req = http.Request('GET', _uri(path))..headers.addAll(await _authHeaders());
    http.StreamedResponse res;
    try {
      res = await _http.send(req);
    } catch (_) {
      throw ApiException(0, 'network', 'Download interrupted. Check your connection and try again.');
    }
    if (res.statusCode == 401 && !retried && await refresh()) {
      return downloadToFile(path, dest, onProgress: onProgress, retried: true);
    }
    if (res.statusCode != 200) {
      _decode(await http.Response.fromStream(res));
    }
    final tmp = File('${dest.path}.part');
    await tmp.parent.create(recursive: true);
    final sink = tmp.openWrite();
    var received = 0;
    try {
      await for (final chunk in res.stream) {
        received += chunk.length;
        sink.add(chunk);
        onProgress?.call(received, res.contentLength);
      }
      await sink.close();
    } catch (_) {
      await sink.close();
      if (await tmp.exists()) await tmp.delete();
      throw ApiException(0, 'network', 'Download interrupted. Check your connection and try again.');
    }
    return tmp.rename(dest.path);
  }

  /// Rotate the refresh token. Concurrent callers share one in-flight refresh.
  Future<bool> refresh() {
    return _refreshing ??= _doRefresh().whenComplete(() => _refreshing = null);
  }

  Future<bool> _doRefresh() async {
    final t = await tokens.read();
    if (t == null) return false;
    try {
      final data = await _send('POST', '/api/v1/auth/refresh', body: {'refresh_token': t.refreshToken}, auth: false);
      await tokens.write(Tokens(data['access_token'] as String, data['refresh_token'] as String));
      return true;
    } on ApiException catch (e) {
      if (e.isNetwork) return false; // keep tokens; try again later
      await tokens.clear();
      onSessionExpired?.call();
      return false;
    }
  }
}
