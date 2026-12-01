import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pocket_pc/app.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'dashboard_test.dart' show settle, signedIn, unmount;
import 'fake_backend.dart';

void main() {
  testWidgets('forgot password: request code, then set a new password', (tester) async {
    SharedPreferences.setMockInitialValues({'onboarding_seen': true});
    final calls = <String, Map>{};
    final client = MockClient((req) async {
      calls[req.url.path] = jsonDecode(req.body) as Map;
      if (req.url.path.endsWith('/request')) {
        return http.Response(jsonEncode({'message': "If an account exists for that email, we've sent a 6-digit code."}), 202,
            headers: {'content-type': 'application/json'});
      }
      return http.Response('', 204);
    });
    final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: MemoryTokenStore(), client: client));
    await tester.pumpWidget(PocketPcApp(auth: auth));
    await auth.bootstrap();
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('forgot')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const Key('reset_email')), 'alice@example.com');
    await tester.tap(find.byKey(const Key('reset_submit')));
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('reset_info')), findsOneWidget);
    await tester.enterText(find.byKey(const Key('reset_code')), '12345');
    await tester.tap(find.byKey(const Key('reset_submit')));
    await tester.pumpAndSettle();
    expect(find.text('Enter the 6 digits from the email'), findsOneWidget);
    await tester.enterText(find.byKey(const Key('reset_code')), '123456');
    await tester.enterText(find.byKey(const Key('reset_password')), 'Brand-New-Pass-77');
    await tester.tap(find.byKey(const Key('reset_submit')));
    await tester.pumpAndSettle();
    expect(calls['/api/v1/auth/password-reset/confirm'], {'email': 'alice@example.com', 'code': '123456', 'new_password': 'Brand-New-Pass-77'});
    expect(find.text('Welcome back'), findsOneWidget);
  });

  testWidgets('delete account asks for password and signs out', (tester) async {
    final fb = FakeBackend();
    final (_, auth) = await signedIn(tester, backend: fb);
    await tester.tap(find.text('Profile'));
    await settle(tester);
    await tester.scrollUntilVisible(find.byKey(const Key('delete_account')), 200, scrollable: find.byType(Scrollable).last);
    await tester.tap(find.byKey(const Key('delete_account')));
    await settle(tester);
    await tester.enterText(find.byKey(const Key('delete_password')), 'my-password');
    await tester.tap(find.byKey(const Key('confirm_delete_account')));
    await settle(tester);
    expect(fb.accountDeleted, isTrue);
    expect(auth.status, AuthStatus.signedOut);
    await unmount(tester);
  });
}
