class NativeCatalogInfo {
  const NativeCatalogInfo({
    required this.store,
    required this.readinessState,
    required this.purchasable,
    this.externalProductId,
    this.storefrontPriceFormatted,
  });

  final String store;
  final String? externalProductId;
  final String readinessState; // inactive | pending | ready | error
  final bool purchasable;
  final String? storefrontPriceFormatted;

  factory NativeCatalogInfo.fromJson(Map<String, dynamic> json) {
    final price = json['storefront_price'] as Map<String, dynamic>?;
    final state = json['readiness_state']?.toString() ?? 'inactive';
    return NativeCatalogInfo(
      store: json['store']?.toString() ?? 'google_play',
      externalProductId: json['external_product_id']?.toString(),
      readinessState: state,
      purchasable: json['purchasable'] == true && state == 'ready',
      storefrontPriceFormatted: price?['formatted']?.toString(),
    );
  }
}

class CreatorPlanOption {
  const CreatorPlanOption({
    required this.planVersionPublicId,
    required this.interval,
    required this.priceFormatted,
    required this.benefitDescription,
    this.nativeCatalog,
  });

  final String planVersionPublicId;
  final String interval; // weekly | monthly
  final String priceFormatted;
  final String benefitDescription;
  final NativeCatalogInfo? nativeCatalog;

  bool get canPurchaseInNativeApp =>
      nativeCatalog != null && nativeCatalog!.purchasable;

  factory CreatorPlanOption.fromJson(Map<String, dynamic> json) {
    final price = (json['price'] as Map<String, dynamic>?) ?? const {};
    final native = json['native_catalog'] as Map<String, dynamic>?;
    return CreatorPlanOption(
      planVersionPublicId: json['plan_version_public_id']?.toString() ?? '',
      interval: json['interval']?.toString() ?? 'monthly',
      priceFormatted: price['formatted']?.toString() ?? '',
      benefitDescription: json['benefit_description']?.toString() ?? '',
      nativeCatalog: native != null ? NativeCatalogInfo.fromJson(native) : null,
    );
  }
}

class FanSubscriptionItem {
  const FanSubscriptionItem({
    required this.publicId,
    required this.creatorDisplayName,
    required this.creatorUsername,
    required this.interval,
    required this.priceFormatted,
    required this.status,
    required this.cancelAtPeriodEnd,
    required this.paidThroughAtUtc,
    required this.provider,
  });

  final String publicId;
  final String creatorDisplayName;
  final String creatorUsername;
  final String interval;
  final String priceFormatted;
  final String status;
  final bool cancelAtPeriodEnd;
  final String paidThroughAtUtc;
  final String provider;

  factory FanSubscriptionItem.fromJson(Map<String, dynamic> json) {
    final price = (json['price'] as Map<String, dynamic>?) ?? const {};
    return FanSubscriptionItem(
      publicId: json['public_id']?.toString() ?? '',
      creatorDisplayName: json['creator_display_name']?.toString() ?? '',
      creatorUsername: json['creator_username']?.toString() ?? '',
      interval: json['interval']?.toString() ?? 'monthly',
      priceFormatted: price['formatted']?.toString() ?? '',
      status: json['status']?.toString() ?? 'active',
      cancelAtPeriodEnd: json['cancel_at_period_end'] == true,
      paidThroughAtUtc: json['paid_through_at_utc']?.toString() ?? '',
      provider: json['provider']?.toString() ?? '',
    );
  }
}
