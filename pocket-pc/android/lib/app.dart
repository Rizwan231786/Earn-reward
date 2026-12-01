import 'package:material_ui/material_ui.dart';
import 'package:go_router/go_router.dart';
import 'package:provider/provider.dart';

import 'core/app_settings.dart';
import 'core/theme.dart';
import 'features/auth/auth_controller.dart';
import 'features/auth/forgot_password_screen.dart';
import 'features/auth/login_screen.dart';
import 'features/auth/register_screen.dart';
import 'features/desktop/desktop_screen.dart';
import 'features/onboarding/onboarding_screen.dart';
import 'features/plans/billing_controller.dart';
import 'features/plans/store_billing.dart';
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
          if (auth.onboardingSeen && !(loc == '/login' || loc == '/register' || loc == '/forgot')) return '/login';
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
      GoRoute(path: '/forgot', builder: (_, _) => const ForgotPasswordScreen()),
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
  final StoreBilling? store;
  PocketPcApp({super.key, required this.auth, AppSettings? settings, this.store}) : settings = settings ?? AppSettings();
  @override
  State<PocketPcApp> createState() => _PocketPcAppState();
}

class _PocketPcAppState extends State<PocketPcApp> {
  late final GoRouter _router = buildRouter(widget.auth);
  late final BillingController _billing = BillingController(widget.auth.api, widget.store ?? PlayStoreBilling());

  @override
  void initState() {
    super.initState();
    // Purchases completed while the app was closed are redelivered by Google Play; verify them once signed in.
    widget.auth.addListener(_maybeStartBilling);
    _maybeStartBilling();
  }

  void _maybeStartBilling() {
    if (widget.auth.status == AuthStatus.signedIn && widget.store != null) _billing.start();
  }

  @override
  void dispose() {
    widget.auth.removeListener(_maybeStartBilling);
    _billing.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        ChangeNotifierProvider.value(value: widget.auth),
        ChangeNotifierProvider.value(value: widget.settings),
        ChangeNotifierProvider.value(value: _billing),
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
