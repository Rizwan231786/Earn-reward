import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pocket_pc/app.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/config.dart';
import 'package:pocket_pc/core/models.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  test('server address validation: release builds require https', () {
    expect(AppConfig.validate('https://api.example.com', release: true), isNull);
    expect(AppConfig.validate('http://api.example.com', release: true), isNotNull);
    expect(AppConfig.validate('http://10.0.2.2:8000', release: false), isNull);
    expect(AppConfig.validate('ftp://x', release: false), isNotNull);
    expect(AppConfig.validate('https://api.example.com/some/path', release: true), isNotNull);
    expect(AppConfig.validate('not a url', release: false), isNotNull);
    expect(AppConfig.normalise('https://api.example.com/'), 'https://api.example.com');
  });

  test('host_reserved is explained', () {
    final st = PcStatus.fromJson({
      'provisioning_available': false, 'unavailable_reason': 'host_reserved', 'maintenance_message': null,
      'instance': null, 'active_session': null, 'plan': null, 'server_time': '2026-12-02T00:00:00Z',
      'usage': {'today_seconds': 0, 'month_seconds': 0, 'daily_limit_minutes': 30, 'monthly_limit_minutes': 600,
        'remaining_today_minutes': 30, 'remaining_month_minutes': 600, 'remaining_minutes': 30, 'resets_at': '2026-12-03T00:00:00Z'},
    });
    expect(st.unavailableText, contains('reserved for its owner'));
  });

  testWidgets('switching server from the sign-in screen checks /health and is remembered', (tester) async {
    SharedPreferences.setMockInitialValues({'onboarding_seen': true});
    final client = MockClient((req) async {
      if (req.url.host == 'new-server.example.com' && req.url.path == '/health') {
        return http.Response(jsonEncode({'status': 'ok'}), 200, headers: {'content-type': 'application/json'});
      }
      if (req.url.host == 'not-pocketpc.example.com') return http.Response('<html>', 200);
      throw http.ClientException('unreachable');
    });
    final api = ApiClient(baseUrl: 'http://10.0.2.2:8000', tokens: MemoryTokenStore(), client: client);
    final auth = AuthController(api);
    await tester.pumpWidget(PocketPcApp(auth: auth));
    await auth.bootstrap();
    await tester.pumpAndSettle();
    expect(find.text('Server: 10.0.2.2'), findsOneWidget);

    await tester.tap(find.byKey(const Key('server_button')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('server_url')), 'http://down.example.com');
    await tester.tap(find.byKey(const Key('server_save')));
    await tester.pumpAndSettle();
    expect(find.text('Could not reach that server'), findsOneWidget);
    expect(api.baseUrl, 'http://10.0.2.2:8000');

    await tester.enterText(find.byKey(const Key('server_url')), 'http://new-server.example.com/');
    await tester.tap(find.byKey(const Key('server_save')));
    await tester.pumpAndSettle();
    expect(api.baseUrl, 'http://new-server.example.com');
    expect(find.text('Server: new-server.example.com'), findsOneWidget);
    expect((await SharedPreferences.getInstance()).getString('server_url'), 'http://new-server.example.com');
    expect(await AppConfig.load(), 'http://new-server.example.com');
  });
}
