import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';

import '../../core/api_client.dart';
import 'desktop_bridge.dart';

enum DesktopPhase { loading, connecting, connected, reconnecting, ended, failed }

/// Connects the desktop view to the user's running cloud PC and keeps it connected.
/// Each (re)connection uses a fresh one-time token; RDP credentials never reach the phone.
class DesktopController extends ChangeNotifier {
  final ApiClient api;
  final DesktopBridge bridge;
  final String apiBaseUrl;
  final Duration Function(int attempt) backoff;
  static const maxReconnects = 5;

  DesktopPhase phase = DesktopPhase.loading;
  String message = 'Opening your PC…';
  String inputMode = 'touchpad';
  /// Remote pixels per screen point: 1.0 = largest text, 1.5 = normal, 2.0 = small text / most desktop space.
  static const textSizes = {'Large text': 1.0, 'Normal text': 1.5, 'Small text': 2.0};
  double scale = 1.5;
  String? lastClipboard;
  int reconnects = 0;
  int width = 0, height = 0, dpi = 96;
  String? mode;
  bool _closing = false;
  bool _disposed = false;
  StreamSubscription? _sub;

  DesktopController({required this.api, required this.bridge, required this.apiBaseUrl, Duration Function(int)? backoff})
      : backoff = backoff ?? ((a) => Duration(seconds: 1 << a.clamp(0, 4)));

  static String wsUrlFor(String apiBaseUrl, String tunnelPath) {
    final base = Uri.parse(apiBaseUrl);
    return base.replace(scheme: base.scheme == 'https' ? 'wss' : 'ws', path: tunnelPath).toString();
  }

  Future<void> open({required int width, required int height, int dpi = 96, String? mode}) async {
    this.width = width;
    this.height = height;
    this.dpi = dpi;
    this.mode = mode;
    _sub = bridge.events.listen(_onEvent);
    try {
      await bridge.load();
    } catch (_) {
      _set(DesktopPhase.failed, 'Could not load the desktop viewer.');
      return;
    }
    await _connect();
  }

  Future<void> _connect() async {
    _set(reconnects == 0 ? DesktopPhase.connecting : DesktopPhase.reconnecting,
        reconnects == 0 ? 'Connecting to your PC…' : 'Reconnecting…');
    try {
      final t = await api.post('/api/v1/desktop/token', {
        'width': width, 'height': height, 'dpi': dpi, 'mode': ?mode,
      }) as Map<String, dynamic>;
      await bridge.connect(
        wsUrl: wsUrlFor(apiBaseUrl, t['tunnel_path'] as String),
        token: t['token'] as String,
        width: t['width'] as int,
        height: t['height'] as int,
        inputMode: inputMode,
        scale: scale,
        maxWidth: t['max_width'] as int?,
        maxHeight: t['max_height'] as int?,
      );
    } on ApiException catch (e) {
      if (e.code == 'not_ready' || e.code == 'no_active_session') {
        _set(DesktopPhase.ended, 'Your PC is not running any more.');
      } else if (e.isNetwork) {
        await _scheduleReconnect();
      } else {
        _set(DesktopPhase.failed, e.userMessage);
      }
    }
  }

  void _onEvent(Map<String, dynamic> e) {
    switch (e['type']) {
      case 'state':
        if (e['state'] == 'connected') {
          reconnects = 0;
          _set(DesktopPhase.connected, 'Connected');
        } else if (e['state'] == 'disconnected' && !_closing && phase != DesktopPhase.ended) {
          _scheduleReconnect();
        }
      case 'error':
        // 0x0209 (521) is sent by the server when the PC session itself ended.
        if (e['code'] == 521) {
          _set(DesktopPhase.ended, 'Your PC session has ended.');
        }
      case 'clipboard':
        final text = (e['text'] ?? '') as String;
        lastClipboard = text;
        Clipboard.setData(ClipboardData(text: text));
        _notify();
    }
  }

  Future<void> _scheduleReconnect() async {
    if (_closing || phase == DesktopPhase.ended) return;
    if (reconnects >= maxReconnects) {
      _set(DesktopPhase.failed, 'Lost connection to your PC. Check your internet and try again.');
      return;
    }
    reconnects++;
    _set(DesktopPhase.reconnecting, 'Connection lost. Reconnecting (attempt $reconnects)…');
    await Future<void>.delayed(backoff(reconnects));
    if (_closing || _disposed) return;
    await _connect();
  }

  Future<void> retry() async {
    reconnects = 0;
    await _connect();
  }

  Future<void> pasteFromPhone() async {
    final data = await Clipboard.getData(Clipboard.kTextPlain);
    final text = data?.text ?? '';
    if (text.isNotEmpty) await bridge.setClipboard(text);
  }

  /// Cycles Large → Normal → Small text; Windows resizes its desktop to match (no reconnect).
  Future<String> cycleTextSize() async {
    final entries = textSizes.entries.toList();
    final i = entries.indexWhere((e) => e.value == scale);
    final next = entries[(i + 1) % entries.length];
    scale = next.value;
    await bridge.setScale(scale);
    _notify();
    return next.key;
  }

  String get textSizeLabel => textSizes.entries.firstWhere((e) => e.value == scale, orElse: () => textSizes.entries.elementAt(1)).key;

  Future<void> toggleInputMode() async {
    inputMode = inputMode == 'touchpad' ? 'touch' : 'touchpad';
    await bridge.setInputMode(inputMode);
    _notify();
  }

  Future<void> close() async {
    _closing = true;
    await bridge.disconnect();
  }

  void _set(DesktopPhase p, String msg) {
    phase = p;
    message = msg;
    _notify();
  }

  void _notify() {
    if (!_disposed) notifyListeners();
  }

  @override
  void dispose() {
    _disposed = true;
    _closing = true;
    _sub?.cancel();
    bridge.dispose();
    super.dispose();
  }
}
