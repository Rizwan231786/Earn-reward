import 'package:material_ui/material_ui.dart';

import '../dashboard/dashboard_screen.dart';
import '../files/files_screen.dart';
import '../mypc/my_pc_screen.dart';
import '../profile/profile_screen.dart';
import '../usage/usage_screen.dart';

class HomeShell extends StatefulWidget {
  const HomeShell({super.key});
  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;
  // Built lazily so each tab only calls the API when first opened.
  final _built = <int, Widget>{};

  Widget _tab(int i) => _built.putIfAbsent(i, () => switch (i) {
        0 => const DashboardScreen(),
        1 => const MyPcScreen(),
        2 => const FilesScreen(),
        3 => const UsageScreen(),
        _ => const ProfileScreen(),
      });

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: IndexedStack(index: _index, children: [for (var i = 0; i < 5; i++) _built.containsKey(i) || i == _index ? _tab(i) : const SizedBox()]),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: (i) => setState(() => _index = i),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: 'Home'),
          NavigationDestination(icon: Icon(Icons.computer_outlined), selectedIcon: Icon(Icons.computer), label: 'My PC'),
          NavigationDestination(icon: Icon(Icons.folder_outlined), selectedIcon: Icon(Icons.folder), label: 'Files'),
          NavigationDestination(icon: Icon(Icons.bar_chart_outlined), selectedIcon: Icon(Icons.bar_chart), label: 'Usage'),
          NavigationDestination(icon: Icon(Icons.person_outline), selectedIcon: Icon(Icons.person), label: 'Profile'),
        ],
      ),
    );
  }
}
