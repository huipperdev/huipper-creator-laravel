class FeedCreatorSummary {
  const FeedCreatorSummary({
    required this.publicId,
    required this.displayName,
    required this.username,
    this.avatarUrl,
    this.coverUrl,
    this.isVerifiedBadge = false,
  });

  final String publicId;
  final String displayName;
  final String username;
  final String? avatarUrl;
  final String? coverUrl;
  final bool isVerifiedBadge;

  factory FeedCreatorSummary.fromJson(Map<String, dynamic> json) => FeedCreatorSummary(
        publicId: json['public_id']?.toString() ?? '',
        displayName: json['display_name']?.toString() ?? '',
        username: json['username']?.toString() ?? '',
        avatarUrl: json['avatar_url']?.toString(),
        coverUrl: json['cover_url']?.toString(),
        isVerifiedBadge: json['is_verified_badge'] == true,
      );
}

class FeedMediaItem {
  const FeedMediaItem({
    required this.publicId,
    required this.mediaKind,
    required this.playbackUrl,
    this.altText,
  });

  final String publicId;
  final String mediaKind;
  final String playbackUrl;
  final String? altText;

  factory FeedMediaItem.fromJson(Map<String, dynamic> json) => FeedMediaItem(
        publicId: json['public_id']?.toString() ?? '',
        mediaKind: json['media_kind']?.toString() ?? 'image',
        playbackUrl: json['playback_url']?.toString() ?? '',
        altText: json['alt_text']?.toString(),
      );
}

class FeedPost {
  const FeedPost({
    required this.publicId,
    required this.accessMode,
    required this.isUnlocked,
    required this.creator,
    required this.likesCount,
    required this.commentsCount,
    required this.liked,
    required this.bookmarked,
    required this.media,
    this.lockReason,
    this.teaserText,
    this.caption,
    this.ppvFormatted,
    this.ppvExternalProductId,
  });

  final String publicId;
  final String accessMode;
  final bool isUnlocked;
  final String? lockReason;
  final String? teaserText;
  final String? caption;
  final String? ppvFormatted;
  final String? ppvExternalProductId;
  final FeedCreatorSummary creator;
  final int likesCount;
  final int commentsCount;
  final bool liked;
  final bool bookmarked;
  final List<FeedMediaItem> media;

  FeedPost copyWith({
    int? likesCount,
    bool? liked,
    bool? bookmarked,
  }) =>
      FeedPost(
        publicId: publicId,
        accessMode: accessMode,
        isUnlocked: isUnlocked,
        lockReason: lockReason,
        teaserText: teaserText,
        caption: caption,
        ppvFormatted: ppvFormatted,
        ppvExternalProductId: ppvExternalProductId,
        creator: creator,
        likesCount: likesCount ?? this.likesCount,
        commentsCount: commentsCount,
        liked: liked ?? this.liked,
        bookmarked: bookmarked ?? this.bookmarked,
        media: media,
      );

  factory FeedPost.fromJson(Map<String, dynamic> json) {
    final counts = (json['counts'] as Map<String, dynamic>?) ?? const {};
    final viewerState = (json['viewer_state'] as Map<String, dynamic>?) ?? const {};
    final ppv = json['ppv_price'] as Map<String, dynamic>?;
    final rawMedia = (json['media'] as List?) ?? const [];

    return FeedPost(
      publicId: json['public_id']?.toString() ?? '',
      accessMode: json['access_mode']?.toString() ?? 'public_free',
      isUnlocked: json['is_unlocked'] == true,
      lockReason: json['lock_reason']?.toString(),
      teaserText: json['teaser_text']?.toString(),
      caption: json['caption']?.toString(),
      ppvFormatted: ppv?['formatted']?.toString(),
      ppvExternalProductId: json['ppv_external_product_id']?.toString(),
      creator: FeedCreatorSummary.fromJson(
        (json['creator'] as Map<String, dynamic>?) ?? const {},
      ),
      likesCount: (counts['likes'] as num?)?.toInt() ?? 0,
      commentsCount: (counts['comments'] as num?)?.toInt() ?? 0,
      liked: viewerState['liked'] == true,
      bookmarked: viewerState['bookmarked'] == true,
      media: rawMedia
          .whereType<Map<String, dynamic>>()
          .map(FeedMediaItem.fromJson)
          .toList(),
    );
  }
}

class StoryItemModel {
  const StoryItemModel({
    required this.publicId,
    required this.accessMode,
    required this.isUnlocked,
    this.benefitExplanation,
    this.caption,
    this.playbackUrl,
    this.mediaKind = 'image',
  });

  final String publicId;
  final String accessMode;
  final bool isUnlocked;
  final String? benefitExplanation;
  final String? caption;
  final String? playbackUrl;
  final String mediaKind;

  factory StoryItemModel.fromJson(Map<String, dynamic> json) {
    final media = json['media'] as Map<String, dynamic>?;
    return StoryItemModel(
      publicId: json['public_id']?.toString() ?? '',
      accessMode: json['access_mode']?.toString() ?? 'public_free',
      isUnlocked: json['is_unlocked'] == true,
      benefitExplanation: json['benefit_explanation']?.toString(),
      caption: json['caption']?.toString(),
      playbackUrl: media?['playback_url']?.toString(),
      mediaKind: media?['media_kind']?.toString() ?? 'image',
    );
  }
}

class StoryGroupModel {
  const StoryGroupModel({
    required this.creator,
    required this.items,
  });

  final FeedCreatorSummary creator;
  final List<StoryItemModel> items;

  factory StoryGroupModel.fromJson(Map<String, dynamic> json) {
    final rawItems = (json['items'] as List?) ?? const [];
    return StoryGroupModel(
      creator: FeedCreatorSummary.fromJson(
        (json['creator'] as Map<String, dynamic>?) ?? const {},
      ),
      items: rawItems
          .whereType<Map<String, dynamic>>()
          .map(StoryItemModel.fromJson)
          .toList(),
    );
  }
}

class DiscoverCreatorModel {
  const DiscoverCreatorModel({
    required this.publicId,
    required this.displayName,
    required this.username,
    required this.profileMode,
    required this.isVerifiedBadge,
    required this.followersCount,
    required this.isFollowing,
    this.headline,
  });

  final String publicId;
  final String displayName;
  final String username;
  final String profileMode;
  final bool isVerifiedBadge;
  final int followersCount;
  final bool isFollowing;
  final String? headline;

  DiscoverCreatorModel copyWith({bool? isFollowing, int? followersCount}) =>
      DiscoverCreatorModel(
        publicId: publicId,
        displayName: displayName,
        username: username,
        profileMode: profileMode,
        isVerifiedBadge: isVerifiedBadge,
        followersCount: followersCount ?? this.followersCount,
        isFollowing: isFollowing ?? this.isFollowing,
        headline: headline,
      );

  factory DiscoverCreatorModel.fromJson(Map<String, dynamic> json) =>
      DiscoverCreatorModel(
        publicId: json['public_id']?.toString() ?? '',
        displayName: json['display_name']?.toString() ?? '',
        username: json['username']?.toString() ?? '',
        profileMode: json['profile_mode']?.toString() ?? 'free',
        isVerifiedBadge: json['is_verified_badge'] == true,
        followersCount: (json['followers_count'] as num?)?.toInt() ?? 0,
        isFollowing: json['is_following'] == true,
        headline: json['headline']?.toString(),
      );
}

class FeedPageResult {
  const FeedPageResult({
    required this.posts,
    required this.storyGroups,
    this.nextCursor,
  });

  final List<FeedPost> posts;
  final List<StoryGroupModel> storyGroups;
  final String? nextCursor;
}
