import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

/// In-memory stand-in for the Pocket PC API, following the backend's JSON contract
/// (verified separately by the backend pytest suite). Records requests for assertions.
class FakeBackend {
  final requests = <http.Request>[];
  Map<String, dynamic>? activeSession;
  bool provisioningAvailable = false;
  String? unavailableReason = 'provisioning_disabled';
  int todaySeconds = 0;
  String performanceMode = 'auto';
  final tickets = <Map<String, dynamic>>[];
  final tokenRequests = <Map<String, dynamic>>[];
  /// In-memory "Pocket PC Files": path -> bytes (null = folder).
  final files = <String, List<int>?>{};
  int quotaBytes = 5 * 1024 * 1024 * 1024;

  List<Map<String, dynamic>> _listing(String dir) {
    final prefix = dir == '/' ? '/' : '$dir/';
    return [
      for (final e in files.entries)
        if (e.key.startsWith(prefix) && !e.key.substring(prefix.length).contains('/'))
          {'name': e.key.substring(prefix.length), 'path': e.key, 'is_dir': e.value == null, 'size': e.value?.length ?? 0,
            'modified': '2026-12-01T10:00:00Z', 'content_type': e.value == null ? null : 'text/plain'}
    ];
  }

  int get usedBytes => files.values.fold(0, (a, v) => a + (v?.length ?? 0));
  String? desktopTokenError;
  bool accountDeleted = false;

  static final plan = {
    'id': 'p1', 'code': 'free', 'name': 'Free', 'description': 'Try it', 'is_free': true, 'price_amount': '0.00',
    'currency': 'USD', 'billing_period': 'none', 'google_play_product_id': null, 'vcpus': 2, 'ram_mb': 4096,
    'storage_gb': 5, 'daily_minutes': 30, 'monthly_minutes': 600, 'max_session_minutes': 30,
    'idle_timeout_minutes': 5, 'queue_priority': 0, 'features': ['Standard queue'],
  };

  Map<String, dynamic> get user => {
        'id': '00000000-0000-0000-0000-000000000001',
        'email': 'alice@example.com',
        'status': 'active',
        'email_verified': false,
        'created_at': '2026-12-01T00:00:00Z',
        'profile': {'display_name': 'Alice', 'country': null, 'avatar_url': null, 'performance_mode': performanceMode, 'marketing_opt_in': false},
        'admin_role': null,
      };

  Map<String, dynamic> get usage => {
        'today_seconds': todaySeconds, 'month_seconds': todaySeconds, 'daily_limit_minutes': 30,
        'monthly_limit_minutes': 600, 'remaining_today_minutes': 30 - todaySeconds ~/ 60,
        'remaining_month_minutes': 600 - todaySeconds ~/ 60, 'remaining_minutes': 30 - todaySeconds ~/ 60,
        'resets_at': '2026-12-02T00:00:00Z',
      };

  static Map<String, dynamic> session(String state, {int progress = 0, String? message, String? connectedAt}) => {
        'id': 's1', 'state': state, 'requested_at': '2026-12-01T10:00:00Z', 'ready_at': null,
        'connected_at': connectedAt, 'ended_at': null, 'billable_seconds': 0, 'stop_reason': null,
        'failure_reason': null, 'performance_mode': 'auto', 'progress': progress, 'status_message': message,
      };

  http.Response _json(int code, Object? body) =>
      http.Response(jsonEncode(body), code, headers: {'content-type': 'application/json'});

  bool called(String method, String path) => requests.any((r) => r.method == method && r.url.path == path);

  late final client = MockClient.streaming((req, bodyStream) async {
    final bytes = await bodyStream.expand((c) => c).toList();
    final r = http.Request(req.method, req.url)..headers.addAll(req.headers)..bodyBytes = bytes;
    final res = await _handle(r);
    return http.StreamedResponse(Stream.value(res.bodyBytes), res.statusCode, headers: res.headers,
        contentLength: res.bodyBytes.length);
  });

  Future<http.Response> _handle(http.Request req) async {
    requests.add(req);
    final p = req.url.path;
    final q = req.url.queryParameters;
    switch ((req.method, p)) {
      case ('GET', '/api/v1/files'):
        return _json(200, {'path': q['path'] ?? '/', 'entries': _listing(q['path'] ?? '/'),
          'usage': {'used_bytes': usedBytes, 'quota_bytes': quotaBytes}});
      case ('PUT', '/api/v1/files/content'):
        if (files.containsKey(q['path'])) return _json(409, {'error': {'code': 'exists', 'message': 'exists'}});
        files[q['path']!] = req.bodyBytes;
        return _json(201, {'name': q['path']!.split('/').last, 'path': q['path'], 'is_dir': false, 'size': req.bodyBytes.length,
          'modified': '2026-12-01T10:00:00Z', 'content_type': 'text/plain'});
      case ('GET', '/api/v1/files/content'):
        final data = files[q['path']];
        if (data == null) return _json(404, {'error': {'code': 'not_found', 'message': 'File not found'}});
        return http.Response.bytes(data, 200);
      case ('POST', '/api/v1/files/folder'):
        final path = (jsonDecode(req.body) as Map)['path'] as String;
        files[path] = null;
        return _json(201, {'name': path.split('/').last, 'path': path, 'is_dir': true, 'size': 0, 'modified': '2026-12-01T10:00:00Z', 'content_type': null});
      case ('POST', '/api/v1/files/move'):
        final b = jsonDecode(req.body) as Map;
        final moved = files.remove(b['from_path']);
        files[b['to_path'] as String] = moved;
        return _json(200, {'name': (b['to_path'] as String).split('/').last, 'path': b['to_path'], 'is_dir': moved == null, 'size': moved?.length ?? 0, 'modified': '2026-12-01T10:00:00Z', 'content_type': null});
      case ('DELETE', '/api/v1/files'):
        files.removeWhere((k, _) => k == q['path'] || k.startsWith('${q['path']}/'));
        return http.Response('', 204);
    }
    final body = req.body.isEmpty ? null : jsonDecode(req.body);
    switch ((req.method, p)) {
      case ('POST', '/api/v1/auth/login'):
        if (body['password'] != 'Correct-Horse-9') {
          return _json(401, {'error': {'code': 'invalid_credentials', 'message': 'Incorrect email or password'}});
        }
        return _json(200, {'user': user, 'tokens': {'access_token': 'a', 'refresh_token': 'r', 'token_type': 'bearer', 'expires_in': 900}});
      case ('GET', '/api/v1/me'):
        return _json(200, user);
      case ('PATCH', '/api/v1/me/profile'):
        performanceMode = (body['performance_mode'] ?? performanceMode) as String;
        return _json(200, user);
      case ('PUT', '/api/v1/me/devices'):
        return _json(200, {...body, 'id': 'd1', 'recommended_mode': 'balanced', 'last_seen_at': null});
      case ('GET', '/health'):
        return _json(200, {'status': 'ok'});
      case ('GET', '/api/v1/plans'):
        return _json(200, [plan]);
      case ('GET', '/api/v1/me/subscription'):
        return _json(200, {'id': 's1', 'status': 'active', 'source': 'system', 'current_period_start': '2026-12-01T00:00:00Z',
          'current_period_end': null, 'cancel_at_period_end': false, 'plan': plan});
      case ('GET', '/api/v1/me/usage'):
        return _json(200, usage);
      case ('GET', '/api/v1/me/usage/daily'):
        return _json(200, List.generate(14, (i) => {'date': '2026-11-${(18 + i).toString().padLeft(2, '0')}', 'seconds': i == 13 ? todaySeconds : 0}));
      case ('GET', '/api/v1/me/sessions'):
        return _json(200, {'items': [], 'total': 0, 'limit': 50, 'offset': 0});
      case ('GET', '/api/v1/pc/status'):
        return _json(200, {
          'provisioning_available': provisioningAvailable, 'unavailable_reason': unavailableReason,
          'maintenance_message': null, 'instance': null, 'active_session': activeSession, 'plan': plan,
          'usage': usage, 'server_time': DateTime.now().toUtc().toIso8601String(),
        });
      case ('POST', '/api/v1/pc/start'):
        if (!provisioningAvailable) {
          return _json(503, {'error': {'code': unavailableReason, 'message': 'START PC is unavailable right now'}});
        }
        activeSession = session('queued', progress: 2, message: 'Waiting for a free machine slot');
        return _json(202, activeSession);
      case ('POST', '/api/v1/pc/stop'):
        if (activeSession == null) return _json(404, {'error': {'code': 'no_active_session', 'message': 'Your PC is not running'}});
        activeSession = session('stopping', progress: 100, message: 'Saving your session and shutting down');
        return _json(202, activeSession);
      case ('POST', '/api/v1/pc/restart'):
        activeSession = session('booting', progress: 60, message: 'Restarting Windows');
        return _json(202, activeSession);
      case ('POST', '/api/v1/desktop/token'):
        tokenRequests.add(body as Map<String, dynamic>);
        if (desktopTokenError != null) {
          return _json(409, {'error': {'code': desktopTokenError, 'message': 'Your PC is not ready yet'}});
        }
        return _json(200, {'token': 'tok${tokenRequests.length}', 'expires_in': 60, 'tunnel_path': '/api/v1/desktop/tunnel',
          'session_id': 's1', 'width': 1600, 'height': 720, 'dpi': body['dpi'], 'mode': 'balanced',
          'max_width': 1600, 'max_height': 900});
      case ('POST', '/api/v1/me/delete'):
        final b = jsonDecode(req.body) as Map;
        if (b['password'] != 'my-password') return _json(401, {'error': {'code': 'invalid_credentials', 'message': 'Password is incorrect'}});
        accountDeleted = true;
        return http.Response('', 204);
      case ('GET', '/api/v1/pc/metrics'):
        return _json(200, {'latest': null});
      case ('GET', '/api/v1/me/notifications'):
        return _json(200, []);
      case ('GET', '/api/v1/me/support'):
        return _json(200, tickets);
      case ('POST', '/api/v1/me/support'):
        final t = {...body as Map<String, dynamic>, 'id': 't${tickets.length}', 'created_at': '2026-12-01T10:00:00Z',
          'status': 'open', 'admin_reply': null};
        tickets.add(t);
        return _json(201, t);
    }
    return _json(404, {'error': {'code': 'not_found', 'message': 'No route $p'}});
  }
}
