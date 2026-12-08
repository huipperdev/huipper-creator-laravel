import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';
import 'communication_models.dart';

class CommunicationRepository {
  const CommunicationRepository({required this.apiClient});

  final CreatorApiClient apiClient;

  Future<List<ConversationSummary>> fetchConversations() async {
    final res = await apiClient.getJson('/conversations');
    final body = res.data ?? const <String, dynamic>{};
    final data = (body['data'] as Map<String, dynamic>?) ?? const {};
    final list = (data['conversations'] as List<dynamic>?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(ConversationSummary.fromJson)
        .toList();
  }

  Future<List<LiveSessionSummary>> fetchLiveSessions() async {
    final res = await apiClient.getJson('/live');
    final body = res.data ?? const <String, dynamic>{};
    final data = (body['data'] as Map<String, dynamic>?) ?? const {};
    final list = (data['live_sessions'] as List<dynamic>?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(LiveSessionSummary.fromJson)
        .toList();
  }

  Future<ReferralSummary> fetchReferralSummary() async {
    final res = await apiClient.getJson('/referrals');
    final body = res.data ?? const <String, dynamic>{};
    final data = (body['data'] as Map<String, dynamic>?) ?? const {};
    return ReferralSummary.fromJson(data);
  }
}

final communicationRepositoryProvider = Provider<CommunicationRepository>((ref) {
  return CommunicationRepository(apiClient: ref.watch(apiClientProvider));
});
