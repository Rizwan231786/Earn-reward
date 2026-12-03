import 'dart:async';

import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/device_service.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:pocket_pc/features/desktop/desktop_bridge.dart';
import 'package:pocket_pc/features/desktop/desktop_controller.dart';
import 'package:pocket_pc/features/desktop/desktop_screen.dart';
import 'package:provider/provider.dart';

import 'fake_backend.dart';

/// Records what the controller asks the desktop page to do, and lets tests emit page events.
class FakeBridge implements DesktopBridge {
  final _events = StreamController<Map<String, dynamic>>.broadcast();
  final calls = <String>[];
  final connects = <Map<String, Object>>[];

  void emit(Map<String, dynamic> e) => _events.add(e);

  @override
  Stream<Map<String, dynamic>> get events => _events.stream;
  @override
  Future<void> load() async => calls.add('load');
  @override
  Future<void> connect({required String wsUrl, required String token, required int width, required int height,
          String inputMode = 'touchpad', double scale = 1.5, int? maxWidth, int? maxHeight}) async =>
      connects.add({'wsUrl': wsUrl, 'token': token, 'width': width, 'height': height, 'inputMode': inputMode,
        'scale': scale, 'maxWidth': ?maxWidth});
  @override
  Future<void> setScale(double scale) async => calls.add('scale:$scale');
  @override
  Future<void> disconnect() async => calls.add('disconnect');
  @override
  Future<void> sendKeys(List<String> keys) async => calls.add('keys:${keys.join('+')}');
  @override
  Future<void> typeText(String text) async => calls.add('type:$text');
  @override
  Future<void> setClipboard(String text) async => calls.add('clip:$text');
  @override
  Future<void> setInputMode(String mode) async => calls.add('mode:$mode');
  @override
  Future<void> showKeyboard(bool show) async => calls.add('kbd:$show');
  @override
  Widget view() => const ColoredBox(color: Colors.black);
  @override
  void dispose() => _events.close();
}

Future<void> pumpMicro() => Future<void>.delayed(Duration.zero);

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('stream mode: explicit choice wins, auto adapts to phone and latency', () {
    expect(chooseStreamMode(profileMode: 'high', recommended: 'basic', latencyMs: 900), 'high');
    expect(chooseStreamMode(profileMode: 'auto', recommended: 'high', latencyMs: 40), 'high');
    expect(chooseStreamMode(profileMode: 'auto', recommended: 'high', latencyMs: 200), 'balanced');
    expect(chooseStreamMode(profileMode: 'auto', recommended: 'balanced', latencyMs: 400), 'basic');
    expect(chooseStreamMode(profileMode: 'auto', recommended: null, latencyMs: 50), 'balanced');
  });

  test('ws URL derivation keeps TLS', () {
    expect(DesktopController.wsUrlFor('https://api.pocketpc.app', '/api/v1/desktop/tunnel'), 'wss://api.pocketpc.app/api/v1/desktop/tunnel');
    expect(DesktopController.wsUrlFor('http://10.0.2.2:8000', '/api/v1/desktop/tunnel'), 'ws://10.0.2.2:8000/api/v1/desktop/tunnel');
  });

  test('text size cycles Large/Normal/Small and is sent to the page', () async {
    final bridge = FakeBridge();
    final c = DesktopController(api: ApiClient(baseUrl: 'http://x', tokens: MemoryTokenStore()), bridge: bridge, apiBaseUrl: 'http://x');
    expect(c.textSizeLabel, 'Normal text');
    expect(await c.cycleTextSize(), 'Small text');
    expect(await c.cycleTextSize(), 'Large text');
    expect(await c.cycleTextSize(), 'Normal text');
    expect(bridge.calls, ['scale:2.0', 'scale:1.0', 'scale:1.5']);
  });

  test('connects with a one-time token and reconnects with a NEW token after a drop', () async {
    final fb = FakeBackend();
    final bridge = FakeBridge();
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final c = DesktopController(api: ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client), bridge: bridge,
        apiBaseUrl: 'https://api.example.com', backoff: (_) => Duration.zero);
    await c.open(width: 2400, height: 1080, dpi: 240);
    expect(fb.tokenRequests.single, {'width': 2400, 'height': 1080, 'dpi': 240});
    expect(bridge.connects.single['token'], 'tok1');
    expect(bridge.connects.single['wsUrl'], 'wss://api.example.com/api/v1/desktop/tunnel');
    expect(c.phase, DesktopPhase.connecting);

    bridge.emit({'type': 'state', 'state': 'connected'});
    await pumpMicro();
    expect(c.phase, DesktopPhase.connected);

    bridge.emit({'type': 'state', 'state': 'disconnected'});
    for (var i = 0; i < 5; i++) {
      await pumpMicro();
    }
    expect(bridge.connects.length, 2);
    expect(bridge.connects.last['token'], 'tok2', reason: 'tokens are single-use, so a reconnect needs a new one');
  });

  test('session end from the server stops reconnecting', () async {
    final fb = FakeBackend();
    final bridge = FakeBridge();
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final c = DesktopController(api: ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client), bridge: bridge,
        apiBaseUrl: 'http://x', backoff: (_) => Duration.zero);
    await c.open(width: 1600, height: 720);
    bridge.emit({'type': 'error', 'code': 521, 'message': 'Your PC session has ended'});
    bridge.emit({'type': 'state', 'state': 'disconnected'});
    for (var i = 0; i < 5; i++) {
      await pumpMicro();
    }
    expect(c.phase, DesktopPhase.ended);
    expect(bridge.connects.length, 1);
  });

  test('PC not ready -> ended, never fakes a desktop', () async {
    final fb = FakeBackend()..desktopTokenError = 'not_ready';
    final bridge = FakeBridge();
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final c = DesktopController(api: ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client), bridge: bridge, apiBaseUrl: 'http://x');
    await c.open(width: 1600, height: 720);
    expect(c.phase, DesktopPhase.ended);
    expect(bridge.connects, isEmpty);
  });

  test('gives up after max reconnects', () async {
    final fb = FakeBackend();
    final bridge = FakeBridge();
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final c = DesktopController(api: ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client), bridge: bridge,
        apiBaseUrl: 'http://x', backoff: (_) => Duration.zero);
    await c.open(width: 1600, height: 720);
    for (var i = 0; i <= DesktopController.maxReconnects; i++) {
      bridge.emit({'type': 'state', 'state': 'disconnected'});
      for (var j = 0; j < 5; j++) {
        await pumpMicro();
      }
    }
    expect(c.phase, DesktopPhase.failed);
    expect(bridge.connects.length, DesktopController.maxReconnects + 1);
  });

  testWidgets('desktop screen: toolbar drives keys, keyboard, input mode and clipboard', (tester) async {
    tester.view.physicalSize = const Size(2400, 1080);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);
    final clip = <String>[];
    tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(SystemChannels.platform, (call) async {
      if (call.method == 'Clipboard.setData') clip.add((call.arguments as Map)['text'] as String);
      if (call.method == 'Clipboard.getData') return {'text': 'from-phone'};
      return null;
    });
    final fb = FakeBackend();
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final auth = AuthController(ApiClient(baseUrl: 'http://x', tokens: store, client: fb.client));
    final bridge = FakeBridge();
    await tester.pumpWidget(ChangeNotifierProvider.value(
      value: auth,
      child: MaterialApp(home: DesktopScreen(bridgeFactory: () => bridge)),
    ));
    await tester.pump();
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pump();
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 50)));
    await tester.pump();
    // Exact screen shape: logical 960x432 (2400x1080 px at 2.5x) times the default text-size scale 1.5.
    expect(fb.tokenRequests.single['width'], 1440);
    expect(fb.tokenRequests.single['height'], 648);
    expect(fb.tokenRequests.single['mode'], isNotNull);
    expect(find.byKey(const Key('desktop_status')), findsOneWidget);

    bridge.emit({'type': 'state', 'state': 'connected'});
    await tester.pump();
    expect(find.byKey(const Key('desktop_status')), findsNothing);

    await tester.tap(find.byKey(const Key('tb_windows')));
    await tester.tap(find.byKey(const Key('tb_keyboard')));
    await tester.tap(find.byKey(const Key('tb_mouse')));
    await tester.pump();
    await tester.tap(find.byKey(const Key('tb_keys')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Ctrl + Alt + Del'));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const Key('tb_text')));
    await tester.pump();
    await tester.tap(find.byKey(const Key('tb_paste')));
    await tester.pump();
    await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 20)));
    await tester.pump();
    expect(bridge.calls, containsAll(['keys:Super_L', 'kbd:true', 'mode:touch', 'keys:Control_L+Alt_L+Delete', 'clip:from-phone',
      'scale:2.0']));

    bridge.emit({'type': 'clipboard', 'text': 'copied-on-windows'});
    await tester.pump();
    expect(clip, contains('copied-on-windows'));

    await tester.pumpWidget(const SizedBox());
    expect(bridge.calls, contains('disconnect'));
  });
}
