import 'package:material_ui/material_ui.dart';

import '../../core/theme.dart';

class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: Container(
        decoration: const BoxDecoration(
          gradient: LinearGradient(
            colors: [PocketColors.brandDeep, PocketColors.brand],
            begin: Alignment.topLeft,
            end: Alignment.bottomRight,
          ),
        ),
        child: const Center(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Icon(Icons.computer_rounded, size: 84, color: Colors.white),
            SizedBox(height: 16),
            Text('POCKET PC', style: TextStyle(color: Colors.white, fontSize: 30, fontWeight: FontWeight.w800, letterSpacing: 2)),
            SizedBox(height: 6),
            Text('Your Computer in Your Pocket.', style: TextStyle(color: Colors.white70, fontSize: 15)),
            SizedBox(height: 36),
            SizedBox(width: 28, height: 28, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3)),
          ]),
        ),
      ),
    );
  }
}
