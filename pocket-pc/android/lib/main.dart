import 'package:material_ui/material_ui.dart';

import 'app.dart';
import 'core/app_settings.dart';
import 'core/api_client.dart';
import 'core/config.dart';
import 'core/token_store.dart';
import 'features/auth/auth_controller.dart';
import 'features/plans/store_billing.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  AppConfig.assertSecure();
  final api = ApiClient(baseUrl: AppConfig.apiBaseUrl, tokens: SecureTokenStore());
  final auth = AuthController(api);
  final settings = AppSettings();
  runApp(PocketPcApp(auth: auth, settings: settings, store: PlayStoreBilling()));
  await settings.load();
  await auth.bootstrap();
}
