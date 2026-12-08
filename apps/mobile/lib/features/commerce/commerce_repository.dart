import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';
import 'commerce_models.dart';

class CommerceRepository {
  const CommerceRepository({required this.apiClient});

  final CreatorApiClient apiClient;

  Future<List<CreatorPlanOption>> fetchCreatorPlans(
    String creatorPublicId, {
    required String store,
  }) async {
    final res = await apiClient.getJson(
      '/creators/$creatorPublicId/plans',
      queryParameters: {'store': store},
    );
    final body = res.data ?? const <String, dynamic>{};
    final list = (body['data'] as List?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(CreatorPlanOption.fromJson)
        .toList();
  }

  Future<List<FanSubscriptionItem>> fetchSubscriptions() async {
    final res = await apiClient.getJson('/subscriptions');
    final body = res.data ?? const <String, dynamic>{};
    final list = (body['data'] as List?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(FanSubscriptionItem.fromJson)
        .toList();
  }

  Future<void> cancelSubscription(String subscriptionPublicId) async {
    await apiClient.postJson('/subscriptions/$subscriptionPublicId/cancel');
  }

  Future<int> restorePurchases({
    required String store,
    required List<Map<String, String>> transactions,
  }) async {
    final res = await apiClient.postJson(
      '/billing/restore',
      data: {
        'store': store,
        'transactions': transactions,
      },
    );
    final data = (res['data'] as Map<String, dynamic>?) ?? const {};
    return (data['restored_count'] as num?)?.toInt() ?? 0;
  }
}

final commerceRepositoryProvider = Provider<CommerceRepository>(
  (ref) => CommerceRepository(apiClient: ref.watch(apiClientProvider)),
);
