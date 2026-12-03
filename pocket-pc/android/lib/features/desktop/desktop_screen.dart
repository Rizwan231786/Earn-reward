import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/device_service.dart';
import '../auth/auth_controller.dart';
import 'desktop_bridge.dart';
import 'desktop_controller.dart';

/// Full-screen remote Windows desktop.
class DesktopScreen extends StatefulWidget {
  /// Injected in tests; defaults to the WebView implementation.
  final DesktopBridge Function()? bridgeFactory;
  const DesktopScreen({super.key, this.bridgeFactory});
  @override
  State<DesktopScreen> createState() => _DesktopScreenState();
}

class _DesktopScreenState extends State<DesktopScreen> {
  DesktopController? _c;
  bool _toolbar = true;
  bool _keyboard = false;

  @override
  void initState() {
    super.initState();
    // Any orientation: the Windows desktop resizes itself to the exact screen shape when the phone rotates.
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.immersiveSticky);
    WidgetsBinding.instance.addPostFrameCallback((_) => _open());
  }

  Future<void> _open() async {
    final auth = context.read<AuthController>();
    final mq = MediaQuery.of(context);
    final size = mq.size; // logical points; the page multiplies by the text-size scale
    final c = DesktopController(
      api: auth.api,
      bridge: (widget.bridgeFactory ?? WebViewDesktopBridge.new)(),
      apiBaseUrl: auth.api.baseUrl,
    );
    setState(() => _c = c);
    final w = (size.width * c.scale).round(), h = (size.height * c.scale).round();
    final profileMode = auth.user?.profile?.performanceMode ?? 'auto';
    final latency = profileMode == 'auto' ? await auth.device.measureLatencyMs(samples: 2) : null;
    final mode = chooseStreamMode(profileMode: profileMode, recommended: auth.device.recommendedMode, latencyMs: latency);
    await c.open(width: w, height: h, dpi: 96, mode: mode);
  }

  @override
  void dispose() {
    _c?.close();
    _c?.dispose();
    SystemChrome.setPreferredOrientations(DeviceOrientation.values);
    SystemChrome.setEnabledSystemUIMode(SystemUiMode.edgeToEdge);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final c = _c;
    return Scaffold(
      backgroundColor: Colors.black,
      body: c == null
          ? const Center(child: CircularProgressIndicator())
          : ListenableBuilder(
              listenable: c,
              builder: (context, _) => Stack(children: [
                Positioned.fill(child: c.bridge.view()),
                if (c.phase != DesktopPhase.connected) _StatusOverlay(controller: c),
                Positioned(
                  top: 8,
                  right: 8,
                  child: SafeArea(
                    child: _toolbar
                        ? _Toolbar(
                            controller: c,
                            keyboardOn: _keyboard,
                            onKeyboard: () {
                              setState(() => _keyboard = !_keyboard);
                              c.bridge.showKeyboard(_keyboard);
                            },
                            onHide: () => setState(() => _toolbar = false),
                            onExit: () => Navigator.of(context).maybePop(),
                          )
                        : IconButton.filledTonal(
                            key: const Key('show_toolbar'),
                            tooltip: 'Show controls',
                            onPressed: () => setState(() => _toolbar = true),
                            icon: const Icon(Icons.more_horiz),
                          ),
                  ),
                ),
              ]),
            ),
    );
  }
}

class _StatusOverlay extends StatelessWidget {
  final DesktopController controller;
  const _StatusOverlay({required this.controller});
  @override
  Widget build(BuildContext context) {
    final c = controller;
    final terminal = c.phase == DesktopPhase.ended || c.phase == DesktopPhase.failed;
    return Container(
      color: Colors.black87,
      alignment: Alignment.center,
      child: Column(mainAxisSize: MainAxisSize.min, children: [
        if (!terminal) const CircularProgressIndicator(color: Colors.white),
        if (terminal) Icon(c.phase == DesktopPhase.ended ? Icons.power_settings_new : Icons.wifi_off, color: Colors.white, size: 48),
        const SizedBox(height: 16),
        Text(c.message, key: const Key('desktop_status'), textAlign: TextAlign.center,
            style: const TextStyle(color: Colors.white, fontSize: 16)),
        if (terminal) ...[
          const SizedBox(height: 16),
          Row(mainAxisSize: MainAxisSize.min, children: [
            if (c.phase == DesktopPhase.failed)
              FilledButton(key: const Key('desktop_retry'), onPressed: c.retry, child: const Text('Try again')),
            const SizedBox(width: 12),
            OutlinedButton(
              style: OutlinedButton.styleFrom(foregroundColor: Colors.white),
              onPressed: () => Navigator.of(context).maybePop(),
              child: const Text('Back to dashboard'),
            ),
          ]),
        ],
      ]),
    );
  }
}

class _Toolbar extends StatelessWidget {
  final DesktopController controller;
  final bool keyboardOn;
  final VoidCallback onKeyboard, onHide, onExit;
  const _Toolbar({required this.controller, required this.keyboardOn, required this.onKeyboard, required this.onHide, required this.onExit});

  @override
  Widget build(BuildContext context) {
    final c = controller;
    Widget btn(String key, IconData icon, String tip, VoidCallback onTap, {bool active = false}) => IconButton(
          key: Key(key),
          tooltip: tip,
          isSelected: active,
          color: Colors.white,
          onPressed: onTap,
          icon: Icon(icon),
        );
    return Material(
      color: Colors.black.withValues(alpha: 0.65),
      borderRadius: BorderRadius.circular(28),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 4),
        child: Row(mainAxisSize: MainAxisSize.min, children: [
          btn('tb_keyboard', Icons.keyboard, 'Keyboard', onKeyboard, active: keyboardOn),
          btn('tb_windows', Icons.window, 'Windows key', () => c.bridge.sendKeys(['Super_L'])),
          PopupMenuButton<List<String>>(
            key: const Key('tb_keys'),
            tooltip: 'Special keys',
            iconColor: Colors.white,
            icon: const Icon(Icons.keyboard_command_key),
            onSelected: c.bridge.sendKeys,
            itemBuilder: (_) => const [
              PopupMenuItem(value: ['Control_L', 'Alt_L', 'Delete'], child: Text('Ctrl + Alt + Del')),
              PopupMenuItem(value: ['Escape'], child: Text('Esc')),
              PopupMenuItem(value: ['Tab'], child: Text('Tab')),
              PopupMenuItem(value: ['Alt_L', 'Tab'], child: Text('Alt + Tab')),
              PopupMenuItem(value: ['Control_L', 'c'], child: Text('Ctrl + C')),
              PopupMenuItem(value: ['Control_L', 'v'], child: Text('Ctrl + V')),
              PopupMenuItem(value: ['Control_L', 'z'], child: Text('Ctrl + Z')),
              PopupMenuItem(value: ['Alt_L', 'F4'], child: Text('Alt + F4')),
              PopupMenuItem(value: ['Super_L', 'e'], child: Text('File Explorer (Win + E)')),
              PopupMenuItem(value: ['Print'], child: Text('Print Screen')),
            ],
          ),
          btn('tb_mouse', c.inputMode == 'touch' ? Icons.touch_app : Icons.mouse, 
              c.inputMode == 'touch' ? 'Direct touch (tap to switch to touchpad)' : 'Touchpad mode (tap to switch to direct touch)',
              c.toggleInputMode),
          btn('tb_text', Icons.format_size, 'Text size: ${c.textSizeLabel}', () async {
            final label = await c.cycleTextSize();
            if (context.mounted) {
              ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(label), duration: const Duration(seconds: 1)));
            }
          }),
          btn('tb_paste', Icons.content_paste, 'Send phone clipboard to PC', () async {
            await c.pasteFromPhone();
            if (context.mounted) {
              ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Clipboard sent to your PC. Press Ctrl+V there.')));
            }
          }),
          btn('tb_hide', Icons.unfold_less, 'Hide controls', onHide),
          btn('tb_exit', Icons.close, 'Leave desktop (PC keeps running)', onExit),
        ]),
      ),
    );
  }
}
