import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:material_ui/material_ui.dart';
import 'package:pocket_pc/app.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_backend.dart';

Future<(FakeBackend, AuthController)> signedIn(WidgetTester tester, {FakeBackend? backend, http.Client? client}) async {
  tester.view.physicalSize = const Size(1080, 2400); // typical phone
  tester.view.devicePixelRatio = 2.75;
  addTearDown(tester.view.reset);
  SharedPreferences.setMockInitialValues({'onboarding_seen': true});
  final fb = backend ?? FakeBackend();
  final store = MemoryTokenStore();
  await store.write(const Tokens('a', 'r'));
  final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: store, client: client ?? fb.client));
  await tester.pumpWidget(PocketPcApp(auth: auth));
  await tester.runAsync(auth.bootstrap);
  await tester.pump();
  await settle(tester);
  return (fb, auth);
}

/// Let real async work (mock HTTP, platform channels) finish, then render.
Future<void> settle(WidgetTester tester) async {
  for (var i = 0; i < 3; i++) {
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 30)));
    await tester.pump(const Duration(milliseconds: 100));
  }
}

Future<void> unmount(WidgetTester tester) async {
  await tester.pumpWidget(const SizedBox());
  await tester.pump(const Duration(minutes: 2));
}

void main() {
  testWidgets('dashboard shows real status; START PC is disabled with an honest reason', (tester) async {
    final (fb, _) = await signedIn(tester);
    expect(find.text('Hi, Alice'), findsOneWidget);
    expect(find.text('START PC'), findsOneWidget);
    final btn = tester.widget<ButtonStyleButton>(find.byKey(const Key('start_pc')));
    expect(btn.onPressed, isNull);
    expect(find.byKey(const Key('unavailable_text')), findsOneWidget);
    expect(find.textContaining('not yet available in your region'), findsOneWidget);
    expect(find.text('Not created yet'), findsOneWidget);
    expect(tester.widget<Text>(find.byKey(const Key('remaining_minutes'))).data, '30');
    await tester.scrollUntilVisible(find.text('Free plan'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.text('Free plan'), findsOneWidget);
    expect(fb.called('PUT', '/api/v1/me/devices'), isTrue, reason: 'device capabilities are registered after sign-in');
    await unmount(tester);
  });

  testWidgets('quota exhausted is explained', (tester) async {
    final fb = FakeBackend()
      ..todaySeconds = 30 * 60
      ..unavailableReason = 'quota_exhausted';
    await signedIn(tester, backend: fb);
    expect(tester.widget<Text>(find.byKey(const Key('remaining_minutes'))).data, '0');
    expect(find.textContaining("used today's minutes"), findsOneWidget);
    await unmount(tester);
  });

  testWidgets('active session shows progress state instead of START', (tester) async {
    final fb = FakeBackend()
      ..activeSession = {
        'id': 's1', 'state': 'booting', 'requested_at': '2026-12-01T10:00:00Z', 'ready_at': null, 'connected_at': null,
        'ended_at': null, 'billable_seconds': 0, 'stop_reason': null, 'failure_reason': null, 'performance_mode': 'auto',
        'progress': 60, 'status_message': 'Windows is starting services',
      };
    await signedIn(tester, backend: fb);
    expect(find.text('START PC'), findsNothing);
    expect(find.text('Windows is booting'), findsOneWidget);
    expect(find.text('Windows is starting services'), findsOneWidget);
    final bar = tester.widget<LinearProgressIndicator>(find.byType(LinearProgressIndicator).first);
    expect(bar.value, closeTo(0.6, 0.001));
    await unmount(tester);
  });

  testWidgets('START PC provisions via the API; Stop asks for confirmation', (tester) async {
    final fb = FakeBackend()
      ..provisioningAvailable = true
      ..unavailableReason = null;
    await signedIn(tester, backend: fb);
    expect(find.byKey(const Key('unavailable_text')), findsNothing);
    await tester.tap(find.byKey(const Key('start_pc')));
    await settle(tester);
    expect(fb.called('POST', '/api/v1/pc/start'), isTrue);
    expect(find.text('START PC'), findsNothing);
    expect(find.text('Waiting for a free machine slot'), findsOneWidget);
    // Restart is disabled until Windows is ready.
    expect(tester.widget<ButtonStyleButton>(find.byKey(const Key('restart_pc'))).onPressed, isNull);

    fb.activeSession = FakeBackend.session('ready', progress: 100, message: 'Your PC is ready');
    await tester.drag(find.byType(Scrollable).first, const Offset(0, 300)); // pull to refresh
    await settle(tester);
    expect(find.text('OPEN DESKTOP'), findsOneWidget);
    expect(tester.widget<ButtonStyleButton>(find.byKey(const Key('restart_pc'))).onPressed, isNotNull);

    await tester.tap(find.byKey(const Key('stop_pc')));
    await settle(tester);
    expect(find.text('Stop your PC?'), findsOneWidget);
    await tester.tap(find.byKey(const Key('confirm_stop')));
    await settle(tester);
    expect(fb.called('POST', '/api/v1/pc/stop'), isTrue);
    expect(find.text('Saving your session and shutting down'), findsOneWidget);
    await unmount(tester);
  });

  testWidgets('connected session shows a running timer', (tester) async {
    final fb = FakeBackend()
      ..activeSession = FakeBackend.session('connected', progress: 100,
          connectedAt: DateTime.now().toUtc().subtract(const Duration(minutes: 5)).toIso8601String());
    await signedIn(tester, backend: fb);
    expect(find.textContaining('Session time 05:0'), findsOneWidget);
    await unmount(tester);
  });

  testWidgets('tabs: My PC, Usage and Profile load from the API', (tester) async {
    final (fb, _) = await signedIn(tester);
    await tester.tap(find.text('My PC'));
    await settle(tester);
    expect(find.text('No cloud PC yet'), findsOneWidget);
    expect(find.text('Included with Free'), findsOneWidget);

    await tester.tap(find.text('Usage'));
    await settle(tester);
    expect(find.text('Last 14 days'), findsOneWidget);
    expect(find.text('No sessions yet'), findsOneWidget);
    expect(fb.called('GET', '/api/v1/me/sessions'), isTrue);

    await tester.tap(find.text('Profile'));
    await settle(tester);
    expect(find.text('alice@example.com'), findsOneWidget);
    await unmount(tester);
  });

  testWidgets('settings: choosing a stream mode saves it to the account', (tester) async {
    final (fb, auth) = await signedIn(tester);
    await tester.tap(find.text('Profile'));
    await settle(tester);
    await tester.tap(find.text('Settings'));
    await settle(tester);
    await tester.tap(find.byKey(const Key('mode_basic')));
    await settle(tester);
    expect(fb.called('PATCH', '/api/v1/me/profile'), isTrue);
    expect(auth.user!.profile!.performanceMode, 'basic');
    await unmount(tester);
  });

  testWidgets('support: sending a ticket posts it and lists it', (tester) async {
    final (fb, _) = await signedIn(tester);
    await tester.tap(find.text('Profile'));
    await settle(tester);
    await tester.tap(find.text('Help & support'));
    await settle(tester);
    expect(find.text('No messages yet'), findsOneWidget);
    await tester.tap(find.byKey(const Key('new_ticket')));
    await settle(tester);
    await tester.enterText(find.byKey(const Key('ticket_subject')), 'Cannot connect');
    await tester.enterText(find.byKey(const Key('ticket_message')), 'The desktop never appears on 4G.');
    await tester.tap(find.byKey(const Key('ticket_send')));
    await settle(tester);
    await settle(tester);
    expect(fb.tickets.single['subject'], 'Cannot connect');
    expect(find.text('Cannot connect'), findsOneWidget);
    await unmount(tester);
  });
}
