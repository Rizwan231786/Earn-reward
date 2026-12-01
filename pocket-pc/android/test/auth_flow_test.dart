import 'dart:convert';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:pocket_pc/app.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:pocket_pc/features/auth/validators.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Widget tests use a mocked HTTP layer that reproduces the backend's documented contract.
http.Response _json(int code, Object body) =>
    http.Response(jsonEncode(body), code, headers: {'content-type': 'application/json'});

final _user = {
  'id': '00000000-0000-0000-0000-000000000001',
  'email': 'alice@example.com',
  'status': 'active',
  'email_verified': false,
  'created_at': '2026-12-01T00:00:00Z',
  'profile': {'display_name': 'Alice', 'country': null, 'avatar_url': null, 'performance_mode': 'auto', 'marketing_opt_in': false},
  'admin_role': null,
};

final _plans = [
  {
    'id': 'p1', 'code': 'free', 'name': 'Free', 'description': 'Try it', 'is_free': true, 'price_amount': '0.00',
    'currency': 'USD', 'billing_period': 'none', 'google_play_product_id': null, 'vcpus': 2, 'ram_mb': 4096,
    'storage_gb': 5, 'daily_minutes': 30, 'monthly_minutes': 600, 'max_session_minutes': 30,
    'idle_timeout_minutes': 5, 'queue_priority': 0, 'features': [],
  }
];

void main() {
  test('password validator mirrors backend policy', () {
    expect(validateNewPassword('short'), isNotNull);
    expect(validateNewPassword('alllowercase'), isNotNull);
    expect(validateNewPassword('Correct-Horse-9'), isNull);
    expect(validateEmail('nope'), isNotNull);
    expect(validateEmail('a@b.co'), isNull);
  });

  testWidgets('returning user logs in and lands on the dashboard', (tester) async {
    SharedPreferences.setMockInitialValues({'onboarding_seen': true});
    final client = MockClient((req) async {
      switch (req.url.path) {
        case '/api/v1/auth/login':
          final body = jsonDecode(req.body);
          if (body['password'] != 'Correct-Horse-9') {
            return _json(401, {'error': {'code': 'invalid_credentials', 'message': 'Incorrect email or password'}});
          }
          return _json(200, {'user': _user, 'tokens': {'access_token': 'a', 'refresh_token': 'r', 'token_type': 'bearer', 'expires_in': 900}});
        case '/api/v1/plans':
          return _json(200, _plans);
        case '/api/v1/pc/status':
          return _json(200, {
            'provisioning_available': false, 'unavailable_reason': 'provisioning_disabled', 'maintenance_message': null,
            'instance': null, 'active_session': null, 'plan': _plans[0], 'server_time': '2026-12-01T10:00:00Z',
            'usage': {'today_seconds': 0, 'month_seconds': 0, 'daily_limit_minutes': 30, 'monthly_limit_minutes': 600,
              'remaining_today_minutes': 30, 'remaining_month_minutes': 600, 'remaining_minutes': 30,
              'resets_at': '2026-12-02T00:00:00Z'},
          });
        case '/health':
          return _json(200, {'status': 'ok'});
        case '/api/v1/me/devices':
          return _json(200, {'installation_id': 'x', 'id': 'd', 'recommended_mode': 'basic', 'last_seen_at': null});
      }
      return _json(404, {});
    });
    final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: MemoryTokenStore(), client: client));
    await tester.pumpWidget(PocketPcApp(auth: auth));
    await auth.bootstrap();
    await tester.pumpAndSettle();

    expect(find.text('Welcome back'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('login_email')), 'alice@example.com');
    await tester.enterText(find.byKey(const Key('login_password')), 'wrong');
    await tester.tap(find.byKey(const Key('login_submit')));
    await tester.pumpAndSettle();
    expect(find.text('Incorrect email or password'), findsOneWidget);

    await tester.enterText(find.byKey(const Key('login_password')), 'Correct-Horse-9');
    await tester.tap(find.byKey(const Key('login_submit')));
    await tester.pumpAndSettle();
    expect(find.text('Hi, Alice'), findsOneWidget);
    expect(find.text('START PC'), findsOneWidget);
    await tester.pumpWidget(const SizedBox());
    await tester.pump(const Duration(minutes: 2));
  });

  testWidgets('first launch shows onboarding', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: MemoryTokenStore(), client: MockClient((_) async => _json(404, {}))));
    await tester.pumpWidget(PocketPcApp(auth: auth));
    await auth.bootstrap();
    await tester.pumpAndSettle();
    expect(find.text('A real Windows PC in the cloud'), findsOneWidget);
    await tester.tap(find.text('Skip'));
    await tester.pumpAndSettle();
    expect(find.text('Create your account'), findsOneWidget);
  });
}
