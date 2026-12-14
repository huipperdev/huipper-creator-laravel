import 'package:flutter_riverpod/flutter_riverpod.dart';
import '../../bootstrap/bootstrap_service.dart';
import '../../core/api/api_client.dart';
import 'content_models.dart';

class ContentRepository {
  const ContentRepository({required this.apiClient});

  final CreatorApiClient apiClient;

  Future<FeedPageResult> fetchFeed({String? cursor}) async {
    final res = await apiClient.getJson(
      '/feed',
      queryParameters: {
        if (cursor != null && cursor.isNotEmpty) 'cursor': cursor,
      },
    );
    final body = res.data ?? const <String, dynamic>{};
    final data = (body['data'] as Map<String, dynamic>?) ?? const {};
    final meta = (body['meta'] as Map<String, dynamic>?) ?? const {};

    final posts = ((data['posts'] as List?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(FeedPost.fromJson)
        .toList();
    final storyGroups = ((data['story_groups'] as List?) ?? const [])
        .whereType<Map<String, dynamic>>()
        .map(StoryGroupModel.fromJson)
        .toList();

    return FeedPageResult(
      posts: posts,
      storyGroups: storyGroups,
      nextCursor: meta['next_cursor']?.toString(),
    );
  }

  Future<List<Map<String, dynamic>>> fetchCategories() async {
    final res = await apiClient.getJson('/categories');
    final body = res.data ?? const <String, dynamic>{};
    final list = (body['data'] as List?) ?? const [];
    return list.whereType<Map<String, dynamic>>().toList();
  }

  Future<List<DiscoverCreatorModel>> discoverCreators({
    String? query,
    String? category,
    String? profileMode,
  }) async {
    final res = await apiClient.getJson(
      '/creators',
      queryParameters: {
        if (query != null && query.trim().isNotEmpty) 'q': query.trim(),
        if (category != null && category.isNotEmpty) 'category': category,
        if (profileMode != null && profileMode.isNotEmpty) 'profile_mode': profileMode,
      },
    );
    final body = res.data ?? const <String, dynamic>{};
    final list = (body['data'] as List?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(DiscoverCreatorModel.fromJson)
        .toList();
  }

  Future<List<FeedPost>> fetchBookmarks() async {
    final res = await apiClient.getJson('/bookmarks');
    final body = res.data ?? const <String, dynamic>{};
    final list = (body['data'] as List?) ?? const [];
    return list
        .whereType<Map<String, dynamic>>()
        .map(FeedPost.fromJson)
        .toList();
  }

  Future<void> setFollow(String creatorPublicId, {required bool follow}) async {
    if (follow) {
      await apiClient.postJson('/creators/$creatorPublicId/follow');
    } else {
      await apiClient.deleteJson('/creators/$creatorPublicId/follow');
    }
  }

  Future<void> setLike(String postPublicId, {required bool like}) async {
    if (like) {
      await apiClient.postJson('/posts/$postPublicId/like');
    } else {
      await apiClient.deleteJson('/posts/$postPublicId/like');
    }
  }

  Future<void> setBookmark(String postPublicId, {required bool bookmark}) async {
    if (bookmark) {
      await apiClient.postJson('/posts/$postPublicId/bookmark');
    } else {
      await apiClient.deleteJson('/posts/$postPublicId/bookmark');
    }
  }

  Future<void> recordStoryView(String storyPublicId) async {
    await apiClient.postJson('/stories/$storyPublicId/view');
  }

  Future<Map<String, dynamic>> replyToStory(String storyPublicId, String body) async {
    final res = await apiClient.postJson(
      '/stories/$storyPublicId/reply',
      data: {'body': body.trim()},
    );
    return (res['data'] as Map<String, dynamic>?) ?? const {};
  }

  Future<void> blockUser(String userPublicId) async {
    await apiClient.postJson('/users/$userPublicId/block');
  }

  Future<void> muteUser(String userPublicId) async {
    await apiClient.postJson('/users/$userPublicId/mute');
  }

  Future<void> publishTextPost({
    required String caption,
    required String accessMode,
    String? teaserText,
    int? ppvPriceMinor,
    List<String>? mediaPublicIds,
    String publishAction = 'publish',
    String? scheduledForUtc,
  }) async {
    await apiClient.postJson(
      '/posts',
      data: {
        'caption': caption.trim(),
        'access_mode': accessMode,
        'publish_action': publishAction,
        if (scheduledForUtc != null && scheduledForUtc.trim().isNotEmpty)
          'scheduled_for_utc': scheduledForUtc.trim(),
        if (teaserText != null && teaserText.trim().isNotEmpty)
          'teaser_text': teaserText.trim(),
        if (accessMode == 'ppv' && ppvPriceMinor != null)
          'ppv_price_minor': ppvPriceMinor,
        if (mediaPublicIds != null && mediaPublicIds.isNotEmpty)
          'media_public_ids': mediaPublicIds,
      },
    );
  }

  Future<void> publishStory({
    required String mediaPublicId,
    required String accessMode,
    String? caption,
  }) async {
    await apiClient.postJson(
      '/stories',
      data: {
        'media_public_id': mediaPublicId,
        'access_mode': accessMode,
        if (caption != null && caption.trim().isNotEmpty) 'caption': caption.trim(),
      },
    );
  }

  Future<void> submitReport({
    required String targetType,
    required String targetPublicId,
    required String reasonCode,
  }) async {
    await apiClient.postJson(
      '/reports',
      data: {
        'target_type': targetType,
        'target_public_id': targetPublicId,
        'reason_code': reasonCode,
      },
    );
  }
}

final contentRepositoryProvider = Provider<ContentRepository>(
  (ref) => ContentRepository(apiClient: ref.watch(apiClientProvider)),
);
