import 'dart:async';
import 'dart:convert';

import 'package:material_ui/material_ui.dart';
import 'package:webview_flutter/webview_flutter.dart';
import 'package:webview_flutter_android/webview_flutter_android.dart';

/// Talks to the remote desktop page (assets/desktop) that renders the real Windows desktop
/// with Apache Guacamole's client. Abstracted so the controller can be tested without a WebView.
abstract class DesktopBridge {
  Stream<Map<String, dynamic>> get events;
  Future<void> load();
  Future<void> connect({required String wsUrl, required String token, required int width, required int height,
      String inputMode, double scale, int? maxWidth, int? maxHeight});
  Future<void> setScale(double scale);
  Future<void> disconnect();
  Future<void> sendKeys(List<String> keys);
  Future<void> typeText(String text);
  Future<void> setClipboard(String text);
  Future<void> setInputMode(String mode);
  Future<void> showKeyboard(bool show);
  Widget view();
  void dispose();
}

class WebViewDesktopBridge implements DesktopBridge {
  final _events = StreamController<Map<String, dynamic>>.broadcast();
  late final WebViewController _web;
  final _loaded = Completer<void>();

  WebViewDesktopBridge() {
    _web = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..setBackgroundColor(Colors.black)
      ..addJavaScriptChannel('PocketBridge', onMessageReceived: (m) {
        try {
          final e = jsonDecode(m.message) as Map<String, dynamic>;
          if (e['type'] == 'loaded' && !_loaded.isCompleted) _loaded.complete();
          _events.add(e);
        } catch (_) {}
      })
      ..setNavigationDelegate(NavigationDelegate(
        // The page is a local asset; never navigate anywhere else.
        onNavigationRequest: (r) => r.url.startsWith('file:') ? NavigationDecision.navigate : NavigationDecision.prevent,
      ));
    // Let the desktop's sound play without an extra tap inside the page.
    final platform = _web.platform;
    if (platform is AndroidWebViewController) {
      platform.setMediaPlaybackRequiresUserGesture(false);
    }
  }

  @override
  Stream<Map<String, dynamic>> get events => _events.stream;

  @override
  Future<void> load() async {
    await _web.loadFlutterAsset('assets/desktop/index.html');
    await _loaded.future.timeout(const Duration(seconds: 20));
  }

  Future<void> _call(String fn, List<Object?> args) =>
      _web.runJavaScript('window.PocketDesktop.$fn(${args.map(jsonEncode).join(',')});');

  @override
  Future<void> connect({required String wsUrl, required String token, required int width, required int height,
          String inputMode = 'touchpad', double scale = 1.5, int? maxWidth, int? maxHeight}) =>
      _call('connect', [
        {'wsUrl': wsUrl, 'token': token, 'width': width, 'height': height, 'inputMode': inputMode, 'scale': scale,
          'maxWidth': ?maxWidth, 'maxHeight': ?maxHeight}
      ]);

  @override
  Future<void> setScale(double scale) => _call('setScale', [scale]);

  @override
  Future<void> disconnect() => _call('disconnect', []);
  @override
  Future<void> sendKeys(List<String> keys) => _call('sendKeys', [keys]);
  @override
  Future<void> typeText(String text) => _call('typeText', [text]);
  @override
  Future<void> setClipboard(String text) => _call('setClipboard', [text]);
  @override
  Future<void> setInputMode(String mode) => _call('setInputMode', [mode]);
  @override
  Future<void> showKeyboard(bool show) => _call('showKeyboard', [show]);

  @override
  Widget view() => WebViewWidget(controller: _web);

  @override
  void dispose() => _events.close();
}
