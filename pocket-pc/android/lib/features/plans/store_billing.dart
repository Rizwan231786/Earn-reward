import 'dart:async';

import 'package:in_app_purchase/in_app_purchase.dart';

class StoreProduct {
  final String id;
  final String price; // localized by Google Play, e.g. "Rs 1,200.00"
  final Object? native;
  const StoreProduct(this.id, this.price, [this.native]);
}

enum StorePurchaseStatus { pending, purchased, restored, error, canceled }

class StorePurchase {
  final String productId;
  final String purchaseToken;
  final StorePurchaseStatus status;
  final String? error;
  final Object? native;
  const StorePurchase(this.productId, this.purchaseToken, this.status, {this.error, this.native});
}

/// Thin seam over Google Play Billing so the purchase flow can be tested without a device.
abstract class StoreBilling {
  Future<bool> isAvailable();
  Future<Map<String, StoreProduct>> products(Set<String> ids);
  /// [accountId] is passed as Google Play's obfuscatedAccountId so the server can bind the purchase to this user.
  Future<bool> buy(StoreProduct product, String accountId);
  Stream<List<StorePurchase>> get purchases;
  Future<void> complete(StorePurchase p);
  Future<void> restore(String accountId);
}

class PlayStoreBilling implements StoreBilling {
  // Resolved lazily: the plugin only exists on a real device.
  InAppPurchase get _iap => InAppPurchase.instance;

  @override
  Future<bool> isAvailable() => _iap.isAvailable();

  @override
  Future<Map<String, StoreProduct>> products(Set<String> ids) async {
    final r = await _iap.queryProductDetails(ids);
    return {for (final p in r.productDetails) p.id: StoreProduct(p.id, p.price, p)};
  }

  @override
  Future<bool> buy(StoreProduct product, String accountId) => _iap.buyNonConsumable(
      purchaseParam: PurchaseParam(productDetails: product.native! as ProductDetails, applicationUserName: accountId));

  @override
  Stream<List<StorePurchase>> get purchases => _iap.purchaseStream.map((list) => [
        for (final p in list)
          StorePurchase(
            p.productID,
            p.verificationData.serverVerificationData, // the Play purchase token
            switch (p.status) {
              PurchaseStatus.pending => StorePurchaseStatus.pending,
              PurchaseStatus.purchased => StorePurchaseStatus.purchased,
              PurchaseStatus.restored => StorePurchaseStatus.restored,
              PurchaseStatus.canceled => StorePurchaseStatus.canceled,
              PurchaseStatus.error => StorePurchaseStatus.error,
            },
            error: p.error?.message,
            native: p,
          )
      ]);

  @override
  Future<void> complete(StorePurchase p) async {
    final native = p.native;
    if (native is PurchaseDetails && native.pendingCompletePurchase) await _iap.completePurchase(native);
  }

  @override
  Future<void> restore(String accountId) => _iap.restorePurchases(applicationUserName: accountId);
}
