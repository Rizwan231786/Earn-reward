import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Local, per-device preferences (not synced): theme.
class AppSettings extends ChangeNotifier {
  ThemeMode themeMode = ThemeMode.system;

  Future<void> load() async {
    final v = (await SharedPreferences.getInstance()).getString('theme_mode');
    themeMode = ThemeMode.values.firstWhere((m) => m.name == v, orElse: () => ThemeMode.system);
    notifyListeners();
  }

  Future<void> setThemeMode(ThemeMode m) async {
    themeMode = m;
    notifyListeners();
    await (await SharedPreferences.getInstance()).setString('theme_mode', m.name);
  }
}
