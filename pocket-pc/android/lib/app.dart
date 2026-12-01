import 'package:material_ui/material_ui.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import 'core/app_settings.dart';
import 'core/theme.dart';
import 'features/auth/auth_controller.dart';
import 'features/auth/login_screen.dart';
import 'features/auth/register_screen.dart';
import 'features/desktop/desktop_screen.dart';
import 'features/onboarding/onboarding_screen.dart';
import 'features/plans/plans_screen.dart';
import 'features/profile/notifications_screen.dart';
import 'features/settings/settings_screen.dart';
import 'features/shell/home_shell.dart';
import 'features/support/support_screen.dart';
import 'features/splash/splash_screen.dart';

GoRouter buildRouter(AuthController auth) {
  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: auth,
    redirect: (context, state) {
      final loc = state.matchedLocation;
      switch (auth.status) {
        case AuthStatus.unknown:
          return loc == '/splash' ? null : '/splash';
        case AuthStatus.signedOut:
          if (!auth.onboardingSeen && loc != '/onboarding') return '/onboarding';
          if (auth.onboardingSeen && !(loc == '/login' || loc == '/register')) return '/login';
          return null;
        case AuthStatus.signedIn:
          const signedInRoutes = {'/home', '/plans', '/settings', '/support', '/notifications', '/desktop'};
          return signedInRoutes.contains(loc) ? null : '/home';
      }
    },
    routes: [
      GoRoute(path: '/splash', builder: (_, _) => const SplashScreen()),
      GoRoute(path: '/onboarding', builder: (_, _) => const OnboardingScreen()),
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, _) => const RegisterScreen()),
      GoRoute(path: '/home', builder: (_, _) => const HomeShell()),
      GoRoute(path: '/plans', builder: (_, _) => const PlansScreen()),
      GoRoute(path: '/desktop', builder: (_, _) => const DesktopScreen()),
      GoRoute(path: '/settings', builder: (_, _) => const SettingsScreen()),
      GoRoute(path: '/support', builder: (_, _) => const SupportScreen()),
      GoRoute(path: '/notifications', builder: (_, _) => const NotificationsScreen()),
    ],
  );
}

class PocketPcApp extends StatefulWidget {
  final AuthController auth;
  final AppSettings settings;
  PocketPcApp({super.key, required this.auth, AppSettings? settings}) : settings = settings ?? AppSettings();
  @override
  State<PocketPcApp> createState() => _PocketPcAppState();
}

class _PocketPcAppState extends State<PocketPcApp> {
  late final GoRouter _router = buildRouter(widget.auth);

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        ChangeNotifierProvider.value(value: widget.auth),
        ChangeNotifierProvider.value(value: widget.settings),
      ],
      child: Consumer<AppSettings>(
        builder: (_, settings, _) => MaterialApp.router(
          title: 'Pocket PC',
          debugShowCheckedModeBanner: false,
          theme: buildTheme(Brightness.light),
          darkTheme: buildTheme(Brightness.dark),
          themeMode: settings.themeMode,
          routerConfig: _router,
        ),
      ),
    );
  }
}
