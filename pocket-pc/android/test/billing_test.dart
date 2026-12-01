import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:material_ui/material_ui.dart';
import 'package:pocket_pc/core/api_client.dart';
import 'package:pocket_pc/core/token_store.dart';
import 'package:pocket_pc/features/auth/auth_controller.dart';
import 'package:pocket_pc/features/plans/billing_controller.dart';
import 'package:pocket_pc/features/plans/plans_screen.dart';
import 'package:pocket_pc/features/plans/store_billing.dart';
import 'package:provider/provider.dart';

class FakeStore implements StoreBilling {
  bool available = true;
  final ctl = StreamController<List<StorePurchase>>.broadcast();
  final buys = <(String, String)>[];
  final completed = <String>[];
  @override
  Future<bool> isAvailable() async => available;
  @override
  Future<Map<String, StoreProduct>> products(Set<String> ids) async =>
      {for (final id in ids) if (id == 'pocketpc_premium_8') id: StoreProduct(id, 'PKR 2,999')};
  @override
  Future<bool> buy(StoreProduct p, String accountId) async {
    buys.add((p.id, accountId));
    return true;
  }
  @override
  Stream<List<StorePurchase>> get purchases => ctl.stream;
  @override
  Future<void> complete(StorePurchase p) async => completed.add(p.purchaseToken);
  @override
  Future<void> restore(String accountId) async {}
}

Map<String, dynamic> plan(String code, String name, {bool free = false, String? product}) => {
      'id': code, 'code': code, 'name': name, 'description': '$name plan', 'is_free': free, 'price_amount': free ? '0.00' : '9.99',
      'currency': 'USD', 'billing_period': free ? 'none' : 'month', 'google_play_product_id': product, 'vcpus': 2,
      'ram_mb': 4096, 'storage_gb': 5, 'daily_minutes': 30, 'monthly_minutes': 600, 'max_session_minutes': 30,
      'idle_timeout_minutes': 5, 'queue_priority': 0, 'features': [],
    };

void main() {
  late String currentPlan;
  late List<Map<String, dynamic>> verifyCalls;
  late String? verifyError;

  http.Response json(int c, Object b) => http.Response(jsonEncode(b), c, headers: {'content-type': 'application/json'});

  MockClient backend() => MockClient((req) async {
        switch (req.url.path) {
          case '/api/v1/plans':
            return json(200, [plan('free', 'Free', free: true), plan('premium_8', 'Premium 8 GB', product: 'pocketpc_premium_8'),
              plan('premium_16', 'Premium 16 GB', product: 'pocketpc_premium_16')]);
          case '/api/v1/me/subscription':
            final p = currentPlan == 'free' ? plan('free', 'Free', free: true) : plan('premium_8', 'Premium 8 GB', product: 'pocketpc_premium_8');
            return json(200, {'id': 's', 'status': 'active', 'source': currentPlan == 'free' ? 'system' : 'google_play',
              'current_period_start': '2026-12-01T00:00:00Z', 'current_period_end': null, 'cancel_at_period_end': false, 'plan': p});
          case '/api/v1/billing/account-id':
            return json(200, {'obfuscated_account_id': 'a' * 64});
          case '/api/v1/billing/google-play/verify':
            verifyCalls.add(jsonDecode(req.body) as Map<String, dynamic>);
            if (verifyError != null) return json(403, {'error': {'code': verifyError, 'message': 'This purchase belongs to a different Pocket PC account'}});
            currentPlan = 'premium_8';
            return json(200, {});
        }
        return json(404, {});
      });

  Future<void> settle(WidgetTester t) async {
    for (var i = 0; i < 4; i++) {
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 20)));
      await t.pump(const Duration(milliseconds: 100));
    }
  }

  Future<(FakeStore, BillingController)> pump(WidgetTester tester, {bool available = true}) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.75;
    addTearDown(tester.view.reset);
    final store = MemoryTokenStore();
    await store.write(const Tokens('a', 'r'));
    final api = ApiClient(baseUrl: 'http://x', tokens: store, client: backend());
    final fs = FakeStore()..available = available;
    final billing = BillingController(api, fs);
    await tester.pumpWidget(MultiProvider(providers: [
      ChangeNotifierProvider.value(value: AuthController(api)),
      ChangeNotifierProvider.value(value: billing),
    ], child: const MaterialApp(home: PlansScreen())));
    await settle(tester);
    return (fs, billing);
  }

  setUp(() {
    currentPlan = 'free';
    verifyCalls = [];
    verifyError = null;
  });

  testWidgets('buy shows Play price, binds account id, server verifies, plan updates', (tester) async {
    final (fs, _) = await pump(tester);
    expect(find.text('PKR 2,999/month'), findsOneWidget);
    // Only products Google Play actually offers get a buy button.
    await tester.scrollUntilVisible(find.text('Premium 16 GB'), 200, scrollable: find.byType(Scrollable).first);
    expect(find.byKey(const Key('buy_premium_16')), findsNothing);
    await tester.scrollUntilVisible(find.byKey(const Key('buy_premium_8')), 200, scrollable: find.byType(Scrollable).first);
    await tester.tap(find.byKey(const Key('buy_premium_8')));
    await settle(tester);
    expect(fs.buys.single, ('pocketpc_premium_8', 'a' * 64));

    fs.ctl.add([const StorePurchase('pocketpc_premium_8', 'play-token-123', StorePurchaseStatus.purchased)]);
    await settle(tester);
    await settle(tester);
    expect(verifyCalls.single, {'purchase_token': 'play-token-123', 'product_id': 'pocketpc_premium_8'});
    expect(fs.completed, ['play-token-123']);
    await tester.scrollUntilVisible(find.textContaining('Current plan: Premium 8 GB'), -300, scrollable: find.byType(Scrollable).first);
    expect(find.textContaining('Current plan: Premium 8 GB'), findsOneWidget);
  });

  testWidgets('pending and rejected purchases are explained, nothing unlocked', (tester) async {
    final (fs, _) = await pump(tester);
    fs.ctl.add([const StorePurchase('pocketpc_premium_8', 't1', StorePurchaseStatus.pending)]);
    await settle(tester);
    expect(find.textContaining('Payment pending'), findsOneWidget);
    expect(verifyCalls, isEmpty);

    verifyError = 'purchase_account_mismatch';
    fs.ctl.add([const StorePurchase('pocketpc_premium_8', 't2', StorePurchaseStatus.purchased)]);
    await settle(tester);
    expect(find.textContaining('different Pocket PC account'), findsOneWidget);
    expect(find.textContaining('Current plan: Free'), findsOneWidget);
  });

  testWidgets('no store on device: no buy buttons, honest note', (tester) async {
    await pump(tester, available: false);
    await tester.scrollUntilVisible(find.textContaining('not available on this device'), 300, scrollable: find.byType(Scrollable).first);
    expect(find.byKey(const Key('buy_premium_8')), findsNothing);
    expect(find.textContaining('not available on this device'), findsOneWidget);
  });
}
