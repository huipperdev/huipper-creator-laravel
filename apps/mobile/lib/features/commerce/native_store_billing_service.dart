import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:in_app_purchase/in_app_purchase.dart';
import 'package:uuid/uuid.dart';

import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';
import 'commerce_models.dart';

/// Result returned from a native store purchase & authoritative server verification.
class NativePurchaseOutcome {
  const NativePurchaseOutcome({
    required this.success,
    required this.message,
    this.orderPublicId,
  });

  final bool success;
  final String message;
  final String? orderPublicId;
}

/// Injectable StoreKit / Play Billing gateway so unit tests stay 100% deterministic.
abstract class StoreBillingGateway {
  Future<bool> isStoreAvailable();
  Future<String?> purchaseProduct(String externalProductId);
}

class DeviceStoreBillingGateway implements StoreBillingGateway {
  const DeviceStoreBillingGateway();

  @override
  Future<bool> isStoreAvailable() => InAppPurchase.instance.isAvailable();

  @override
  Future<String?> purchaseProduct(String externalProductId) async {
    final available = await InAppPurchase.instance.isAvailable();
    if (!available) return null;

    final response = await InAppPurchase.instance.queryProductDetails({externalProductId});
    if (response.productDetails.isEmpty) return null;

    final completer = Completer<String?>();
    late final StreamSubscription<List<PurchaseDetails>> sub;
    sub = InAppPurchase.instance.purchaseStream.listen((purchases) async {
      for (final p in purchases) {
        if (p.productID != externalProductId) continue;
        if (p.status == PurchaseStatus.purchased || p.status == PurchaseStatus.restored) {
          if (p.pendingCompletePurchase) {
            await InAppPurchase.instance.completePurchase(p);
          }
          if (!completer.isCompleted) {
            completer.complete(p.verificationData.serverVerificationData);
          }
          await sub.cancel();
        } else if (p.status == PurchaseStatus.error || p.status == PurchaseStatus.canceled) {
          if (!completer.isCompleted) completer.complete(null);
          await sub.cancel();
        }
      }
    });

    final param = PurchaseParam(productDetails: response.productDetails.first);
    await InAppPurchase.instance.buyNonConsumable(purchaseParam: param);

    return completer.future.timeout(
      const Duration(seconds: 60),
      onTimeout: () async {
        await sub.cancel();
        return null;
      },
    );
  }
}

/// PRD Section 13 & INT-14: Orchestrates server quote -> order -> native StoreKit/Play sheet -> server verification.
class NativeStoreBillingService {
  NativeStoreBillingService({
    required this.apiClient,
    StoreBillingGateway? gateway,
  }) : _gateway = gateway ?? const DeviceStoreBillingGateway();

  final CreatorApiClient apiClient;
  final StoreBillingGateway _gateway;
  static const _uuid = Uuid();

  String get currentStore =>
      defaultTargetPlatform == TargetPlatform.iOS ? 'apple_app_store' : 'google_play';

  String get currentChannel =>
      defaultTargetPlatform == TargetPlatform.iOS ? 'ios' : 'android';

  Future<NativePurchaseOutcome> purchaseSubscriptionPlan(CreatorPlanOption plan) async {
    final externalProductId = plan.nativeCatalog?.externalProductId;
    if (!plan.canPurchaseInNativeApp || externalProductId == null || externalProductId.isEmpty) {
      return const NativePurchaseOutcome(
        success: false,
        message: 'Native store catalog product is not ready for purchase.',
      );
    }

    final storeAvailable = await _gateway.isStoreAvailable();
    if (!storeAvailable) {
      return const NativePurchaseOutcome(
        success: false,
        message: 'App Store / Google Play billing is unavailable on this device.',
      );
    }

    final quoteRes = await apiClient.postJson(
      '/quotes',
      data: {
        'product_type': 'subscription',
        'plan_version_public_id': plan.planVersionPublicId,
        'provider': currentStore,
      },
    );
    final quoteData = (quoteRes['data'] as Map<String, dynamic>?) ?? const {};
    final quoteId = quoteData['quote_public_id']?.toString() ?? '';
    if (quoteId.isEmpty) {
      return const NativePurchaseOutcome(success: false, message: 'Failed to create server quote.');
    }

    final orderRes = await apiClient.postJson(
      '/orders',
      data: {
        'quote_public_id': quoteId,
        'channel': currentChannel,
      },
      idempotencyKey: _uuid.v4(),
    );
    final orderData = (orderRes['data'] as Map<String, dynamic>?) ?? const {};
    final orderId = orderData['order_public_id']?.toString() ?? '';

    final receipt = await _gateway.purchaseProduct(externalProductId);
    if (receipt == null || receipt.isEmpty) {
      return NativePurchaseOutcome(
        success: false,
        message: 'Store purchase was canceled or did not complete.',
        orderPublicId: orderId,
      );
    }

    await apiClient.postJson(
      '/billing/verify',
      data: {
        'order_public_id': orderId,
        'provider_event_id': 'evt_native_${_uuid.v4()}',
        'provider_transaction_id': 'tx_native_${_uuid.v4()}',
        'receipt_data': receipt,
      },
    );

    return NativePurchaseOutcome(
      success: true,
      message: 'Subscription verified and unlocked.',
      orderPublicId: orderId,
    );
  }
}

final nativeStoreBillingServiceProvider = Provider<NativeStoreBillingService>(
  (ref) => NativeStoreBillingService(apiClient: ref.watch(apiClientProvider)),
);
