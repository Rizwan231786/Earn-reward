import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../core/api_client.dart';
import '../../core/app_settings.dart';
import '../../core/async_view.dart';
import '../../core/config.dart';
import '../auth/auth_controller.dart';

const _modes = {
  'auto': ('Automatic', 'Pick the best quality for this phone and network.'),
  'basic': ('Basic', '720p, lower colour depth. Best for older phones or weak 3G/4G.'),
  'balanced': ('Balanced', 'Up to 900p. Good for most phones on 4G or Wi-Fi.'),
  'high': ('High performance', 'Up to 1080p, full colour. Needs a strong phone and fast Wi-Fi/5G.'),
};

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key});
  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  bool _saving = false;
  bool _detecting = false;

  Future<void> _setMode(String mode) async {
    setState(() => _saving = true);
    try {
      await context.read<AuthController>().updateProfile({'performance_mode': mode});
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.userMessage);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  Future<void> _redetect() async {
    setState(() => _detecting = true);
    final device = context.read<AuthController>().device;
    try {
      await device.detect();
      final mode = await device.register();
      if (mounted) showMessage(context, 'Recommended stream mode for this phone: ${_modes[mode]?.$1 ?? mode ?? 'unknown'}');
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.userMessage);
    } finally {
      if (mounted) setState(() => _detecting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthController>();
    final settings = context.watch<AppSettings>();
    final current = auth.user?.profile?.performanceMode ?? 'auto';
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: const Text('Settings')),
      body: ListView(padding: const EdgeInsets.all(16), children: [
        Text('Streaming quality', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
        const SizedBox(height: 4),
        Text('Saved to your account and applied when you connect to your PC.', style: theme.textTheme.bodySmall),
        const SizedBox(height: 8),
        Card(
          child: RadioGroup<String>(
            groupValue: current,
            onChanged: (v) => _saving || v == null ? null : _setMode(v),
            child: Column(children: [
              for (final e in _modes.entries)
                RadioListTile<String>(
                  key: Key('mode_${e.key}'),
                  value: e.key,
                  title: Text(e.value.$1),
                  subtitle: Text(e.value.$2),
                ),
            ]),
          ),
        ),
        ListTile(
          leading: const Icon(Icons.phone_android),
          title: const Text('Re-check this phone'),
          subtitle: Text(auth.device.recommendedMode == null
              ? 'Detect hardware & network to recommend a mode'
              : 'Recommended: ${_modes[auth.device.recommendedMode]?.$1 ?? auth.device.recommendedMode}'),
          trailing: _detecting ? const SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)) : null,
          onTap: _detecting ? null : _redetect,
        ),
        const SizedBox(height: 16),
        Text('Appearance', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
        const SizedBox(height: 8),
        SegmentedButton<ThemeMode>(
          segments: const [
            ButtonSegment(value: ThemeMode.system, label: Text('System')),
            ButtonSegment(value: ThemeMode.light, label: Text('Light')),
            ButtonSegment(value: ThemeMode.dark, label: Text('Dark')),
          ],
          selected: {settings.themeMode},
          onSelectionChanged: (s) => settings.setThemeMode(s.first),
        ),
        const SizedBox(height: 24),
        Text('About', style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700)),
        const ListTile(title: Text('Pocket PC'), subtitle: Text('Version 1.0.0 · Your Computer in Your Pocket.')),
        ListTile(title: const Text('Server'), subtitle: Text(AppConfig.apiBaseUrl)),
      ]),
    );
  }
}
