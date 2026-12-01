import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../core/api_client.dart';
import '../../core/models.dart';
import 'store_billing.dart';

/// Google Play subscription flow. The server verifies every purchase token with Google and decides the plan;
/// the app never unlocks anything on its own.
class BillingController extends ChangeNotifier {
  final ApiClient api;
  final StoreBilling store;
  bool storeAvailable = false;
  bool loading = false;
  String? message;
  bool messageIsError = false;
  String? busyProduct;
  Map<String, StoreProduct> products = {};
  String? _accountId;
  StreamSubscription? _sub;
  void Function()? onSubscriptionChanged;

  BillingController(this.api, this.store);

  Future<void> start() async {
    try {
      _sub ??= store.purchases.listen(_onPurchases);
      storeAvailable = await store.isAvailable();
    } catch (_) {
      storeAvailable = false;
    }
    notifyListeners();
  }

  Future<String> _account() async =>
      _accountId ??= ((await api.get('/api/v1/billing/account-id')) as Map<String, dynamic>)['obfuscated_account_id'] as String;

  Future<void> loadProducts(List<Plan> plans) async {
    final ids = {for (final p in plans) if (p.googlePlayProductId != null) p.googlePlayProductId!};
    if (!storeAvailable || ids.isEmpty) return;
    loading = true;
    notifyListeners();
    try {
      products = await store.products(ids);
    } catch (_) {
      products = {};
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  Future<void> buy(Plan plan) async {
    final product = products[plan.googlePlayProductId];
    if (product == null) return;
    busyProduct = product.id;
    message = null;
    notifyListeners();
    try {
      final started = await store.buy(product, await _account());
      if (!started) _set('Google Play could not start the purchase.', error: true);
    } on ApiException catch (e) {
      _set(e.userMessage, error: true);
    } catch (_) {
      _set('Google Play could not start the purchase.', error: true);
    }
  }

  Future<void> restore() async {
    message = null;
    notifyListeners();
    await store.restore(await _account());
  }

  Future<void> _onPurchases(List<StorePurchase> list) async {
    for (final p in list) {
      switch (p.status) {
        case StorePurchaseStatus.pending:
          _set('Payment pending. Your plan activates as soon as Google confirms it.');
        case StorePurchaseStatus.canceled:
          busyProduct = null;
          _set(null);
        case StorePurchaseStatus.error:
          busyProduct = null;
          _set(p.error ?? 'The purchase failed.', error: true);
        case StorePurchaseStatus.purchased:
        case StorePurchaseStatus.restored:
          try {
            await api.post('/api/v1/billing/google-play/verify', {'purchase_token': p.purchaseToken, 'product_id': p.productId});
            await store.complete(p);
            _set('Your plan is active. Enjoy your upgraded PC!');
            onSubscriptionChanged?.call();
          } on ApiException catch (e) {
            if (e.code == 'payment_pending') {
              _set(e.message);
            } else if (e.code == 'purchase_account_mismatch' || e.code == 'purchase_in_use') {
              await store.complete(p); // nothing to retry; don't keep re-delivering it
              _set(e.message, error: true);
            } else {
              // Not completed: Play redelivers it and we retry verification next launch.
              _set('We could not confirm your purchase yet (${e.userMessage}). It will be retried automatically.', error: true);
            }
          }
          busyProduct = null;
      }
    }
  }

  void _set(String? m, {bool error = false}) {
    message = m;
    messageIsError = error;
    notifyListeners();
  }

  @override
  void dispose() {
    _sub?.cancel();
    super.dispose();
  }
}
