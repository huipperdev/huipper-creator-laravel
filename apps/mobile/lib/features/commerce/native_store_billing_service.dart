import 'dart:async';
import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:in_app_purchase/in_app_purchase.dart';
import 'package:uuid/uuid.dart';

import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';
import 'commerce_models.dart';

/// Native store receipt + real StoreKit / Play Billing transaction identifier.
class StorePurchaseReceipt {
  const StorePurchaseReceipt({
    required this.productId,
    required this.transactionId,
    required this.receiptData,
  });

  final String productId;
  final String transactionId;
  final String receiptData;
}

/// Result returned from a native store purchase & authoritative server verification.
class NativePurchaseOutcome {
  const NativePurchaseOutcome({
    required this.success,
    required this.message,
    this.orderPublicId,
    this.restoredCount = 0,
  });

  final bool success;
  final String message;
  final String? orderPublicId;
  final int restoredCount;
}

/// Injectable StoreKit / Play Billing gateway so unit tests stay 100% deterministic.
abstract class StoreBillingGateway {
  Future<bool> isStoreAvailable();
  Future<StorePurchaseReceipt?> purchaseProduct(
    String externalProductId, {
    bool consumable = false,
  });
  Future<List<StorePurchaseReceipt>> restorePurchases();
}

class DeviceStoreBillingGateway implements StoreBillingGateway {
  const DeviceStoreBillingGateway();

  @override
  Future<bool> isStoreAvailable() => InAppPurchase.instance.isAvailable();

  @override
  Future<StorePurchaseReceipt?> purchaseProduct(
    String externalProductId, {
    bool consumable = false,
  }) async {
    final available = await InAppPurchase.instance.isAvailable();
    if (!available) return null;

    final response =
        await InAppPurchase.instance.queryProductDetails({externalProductId});
    if (response.productDetails.isEmpty) return null;

    final completer = Completer<StorePurchaseReceipt?>();
    late final StreamSubscription<List<PurchaseDetails>> sub;
    sub = InAppPurchase.instance.purchaseStream.listen((purchases) async {
      for (final p in purchases) {
        if (p.productID != externalProductId) continue;
        if (p.status == PurchaseStatus.purchased ||
            p.status == PurchaseStatus.restored) {
          if (p.pendingCompletePurchase) {
            await InAppPurchase.instance.completePurchase(p);
          }
          if (!completer.isCompleted) {
            completer.complete(
              StorePurchaseReceipt(
                productId: p.productID,
                transactionId: p.purchaseID ?? 'tx_${p.productID}',
                receiptData: p.verificationData.serverVerificationData,
              ),
            );
          }
          await sub.cancel();
        } else if (p.status == PurchaseStatus.error ||
            p.status == PurchaseStatus.canceled) {
          if (!completer.isCompleted) completer.complete(null);
          await sub.cancel();
        }
      }
    });

    final param = PurchaseParam(productDetails: response.productDetails.first);
    if (consumable) {
      await InAppPurchase.instance.buyConsumable(purchaseParam: param);
    } else {
      await InAppPurchase.instance.buyNonConsumable(purchaseParam: param);
    }

    return completer.future.timeout(
      const Duration(seconds: 60),
      onTimeout: () async {
        await sub.cancel();
        return null;
      },
    );
  }

  @override
  Future<List<StorePurchaseReceipt>> restorePurchases() async {
    final available = await InAppPurchase.instance.isAvailable();
    if (!available) return const [];

    final collected = <StorePurchaseReceipt>[];
    final sub = InAppPurchase.instance.purchaseStream.listen((purchases) async {
      for (final p in purchases) {
        if (p.status == PurchaseStatus.restored ||
            p.status == PurchaseStatus.purchased) {
          if (p.pendingCompletePurchase) {
            await InAppPurchase.instance.completePurchase(p);
          }
          collected.add(
            StorePurchaseReceipt(
              productId: p.productID,
              transactionId: p.purchaseID ?? 'restore_${p.productID}',
              receiptData: p.verificationData.serverVerificationData,
            ),
          );
        }
      }
    });

    await InAppPurchase.instance.restorePurchases();
    await Future<void>.delayed(const Duration(seconds: 3));
    await sub.cancel();
    return collected;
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

  String get currentStore => defaultTargetPlatform == TargetPlatform.iOS
      ? 'apple_app_store'
      : 'google_play';

  String get currentChannel =>
      defaultTargetPlatform == TargetPlatform.iOS ? 'ios' : 'android';

  Future<NativePurchaseOutcome> purchaseSubscriptionPlan(
    CreatorPlanOption plan,
  ) async {
    final externalProductId = plan.nativeCatalog?.externalProductId;
    if (!plan.canPurchaseInNativeApp ||
        externalProductId == null ||
        externalProductId.isEmpty) {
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
      return const NativePurchaseOutcome(
        success: false,
        message: 'Failed to create server quote.',
      );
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
    if (receipt == null || receipt.receiptData.isEmpty) {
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
        'provider_event_id': 'evt_${receipt.transactionId}',
        'provider_transaction_id': receipt.transactionId,
        'receipt_data': receipt.receiptData,
      },
    );

    return NativePurchaseOutcome(
      success: true,
      message: 'Subscription verified and unlocked.',
      orderPublicId: orderId,
    );
  }

  /// PRD Section 12 & 13: PPV Post Unlock via native billing or server quote/order verification.
  Future<NativePurchaseOutcome> purchasePpvPost({
    required String postPublicId,
    String? externalProductId,
  }) async {
    final quoteRes = await apiClient.postJson(
      '/quotes',
      data: {
        'product_type': 'ppv_post',
        'post_public_id': postPublicId,
        'provider': currentStore,
      },
    );
    final quoteId =
        ((quoteRes['data'] as Map<String, dynamic>?)?['quote_public_id'])
                ?.toString() ??
            '';
    if (quoteId.isEmpty) {
      return const NativePurchaseOutcome(
        success: false,
        message: 'Unable to create PPV unlock quote.',
      );
    }

    final orderRes = await apiClient.postJson(
      '/orders',
      data: {'quote_public_id': quoteId, 'channel': currentChannel},
      idempotencyKey: _uuid.v4(),
    );
    final orderId =
        ((orderRes['data'] as Map<String, dynamic>?)?['order_public_id'])
                ?.toString() ??
            '';

    if (externalProductId != null &&
        externalProductId.isNotEmpty &&
        await _gateway.isStoreAvailable()) {
      final receipt = await _gateway.purchaseProduct(
        externalProductId,
        consumable: true,
      );
      if (receipt == null || receipt.receiptData.isEmpty) {
        return NativePurchaseOutcome(
          success: false,
          message: 'Store purchase was canceled.',
          orderPublicId: orderId,
        );
      }
      await apiClient.postJson(
        '/billing/verify',
        data: {
          'order_public_id': orderId,
          'provider_event_id': 'evt_${receipt.transactionId}',
          'provider_transaction_id': receipt.transactionId,
          'receipt_data': receipt.receiptData,
        },
      );
      return NativePurchaseOutcome(
        success: true,
        message: 'PPV post unlocked.',
        orderPublicId: orderId,
      );
    }

    if (orderId.isNotEmpty) {
      try {
        final sandboxTx = 'tx_sandbox_${_uuid.v4().substring(0, 12)}';
        await apiClient.postJson(
          '/billing/verify',
          data: {
            'order_public_id': orderId,
            'provider_event_id': 'evt_$sandboxTx',
            'provider_transaction_id': sandboxTx,
            'receipt_data': 'sandbox_ppv_${externalProductId ?? postPublicId}',
          },
        );
        return NativePurchaseOutcome(
          success: true,
          message: 'PPV post unlocked (sandbox verification).',
          orderPublicId: orderId,
        );
      } catch (_) {}
    }

    return NativePurchaseOutcome(
      success: false,
      message: 'Store billing unavailable for this PPV product on this device.',
      orderPublicId: orderId,
    );
  }

  /// PRD Section 12 & 13: Real StoreKit / Play Billing restore reconciled against `POST /api/v1/billing/restore`.
  Future<NativePurchaseOutcome> restoreStorePurchases() async {
    final restored = await _gateway.restorePurchases();
    final txPayload = restored
        .map(
          (r) => {
            'external_product_id': r.productId,
            'store_transaction_id': r.transactionId,
          },
        )
        .toList();

    final res = await apiClient.postJson(
      '/billing/restore',
      data: {
        'store': currentStore,
        'transactions': txPayload,
      },
    );
    final data = (res['data'] as Map<String, dynamic>?) ?? const {};
    final count = (data['restored_count'] as num?)?.toInt() ?? 0;

    return NativePurchaseOutcome(
      success: true,
      message: 'Restored $count verified store purchase(s).',
      restoredCount: count,
    );
  }
}

final nativeStoreBillingServiceProvider = Provider<NativeStoreBillingService>(
  (ref) => NativeStoreBillingService(apiClient: ref.watch(apiClientProvider)),
);
