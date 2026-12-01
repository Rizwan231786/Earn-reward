import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/token_store.dart';

http.Response _json(int code, Object body) =>
    http.Response(jsonEncode(body), code, headers: {'content-type': 'application/json'});

void main() {
  test('refreshes an expired access token once and retries', () async {
    final store = MemoryTokenStore();
    await store.write(const Tokens('old-access', 'refresh-1'));
    var meCalls = 0;
    var refreshCalls = 0;
    final client = MockClient((req) async {
      if (req.url.path == '/api/v1/me') {
        meCalls++;
        if (req.headers['Authorization'] == 'Bearer old-access') {
          return _json(401, {'error': {'code': 'token_expired', 'message': 'expired'}});
        }
        return _json(200, {'email': 'a@b.co'});
      }
      if (req.url.path == '/api/v1/auth/refresh') {
        refreshCalls++;
        expect(jsonDecode(req.body)['refresh_token'], 'refresh-1');
        return _json(200, {'access_token': 'new-access', 'refresh_token': 'refresh-2', 'expires_in': 900});
      }
      return _json(404, {});
    });
    final api = ApiClient(baseUrl: 'http://x', tokens: store, client: client);
    final me = await api.get('/api/v1/me');
    expect(me['email'], 'a@b.co');
    expect(meCalls, 2);
    expect(refreshCalls, 1);
    expect((await store.read())!.refreshToken, 'refresh-2');
  });

  test('failed refresh clears tokens and signals session expiry', () async {
    final store = MemoryTokenStore();
    await store.write(const Tokens('old', 'stale'));
    var expired = false;
    final client = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/refresh') {
        return _json(401, {'error': {'code': 'refresh_token_reused', 'message': 'reused'}});
      }
      return _json(401, {'error': {'code': 'token_expired', 'message': 'expired'}});
    });
    final api = ApiClient(baseUrl: 'http://x', tokens: store, client: client)..onSessionExpired = () => expired = true;
    await expectLater(api.get('/api/v1/me'), throwsA(isA<ApiException>()));
    expect(expired, isTrue);
    expect(await store.read(), isNull);
  });

  test('concurrent 401s share a single refresh', () async {
    final store = MemoryTokenStore();
    await store.write(const Tokens('old', 'r1'));
    var refreshCalls = 0;
    final client = MockClient((req) async {
      if (req.url.path == '/api/v1/auth/refresh') {
        refreshCalls++;
        await Future<void>.delayed(const Duration(milliseconds: 20));
        return _json(200, {'access_token': 'new', 'refresh_token': 'r2', 'expires_in': 900});
      }
      return req.headers['Authorization'] == 'Bearer new'
          ? _json(200, {'ok': true})
          : _json(401, {'error': {'code': 'token_expired', 'message': 'x'}});
    });
    final api = ApiClient(baseUrl: 'http://x', tokens: store, client: client);
    await Future.wait([api.get('/a'), api.get('/b'), api.get('/c')]);
    expect(refreshCalls, 1);
  });

  test('validation errors surface the first field message', () async {
    final client = MockClient((_) async => _json(422, {
          'error': {'code': 'validation_error', 'message': 'Invalid request',
            'details': [{'field': 'password', 'message': 'Value error, Password must contain at least 3 of: x'}]}
        }));
    final api = ApiClient(baseUrl: 'http://x', tokens: MemoryTokenStore(), client: client);
    try {
      await api.post('/api/v1/auth/register', {}, false);
      fail('expected exception');
    } on ApiException catch (e) {
      expect(e.statusCode, 422);
      expect(e.userMessage, 'password: Password must contain at least 3 of: x');
    }
  });

  test('network failure is reported as a network error', () async {
    final client = MockClient((_) async => throw const SocketLikeException());
    final api = ApiClient(baseUrl: 'http://x', tokens: MemoryTokenStore(), client: client);
    await expectLater(api.get('/health'), throwsA(predicate((e) => e is ApiException && e.isNetwork)));
  });
}

class SocketLikeException implements Exception {
  const SocketLikeException();
}
