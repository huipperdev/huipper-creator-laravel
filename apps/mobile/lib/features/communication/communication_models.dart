class ConversationSummary {
  const ConversationSummary({
    required this.publicId,
    required this.counterpartyUsername,
    required this.counterpartyDisplayName,
    required this.unreadCount,
    required this.isLockedByModeration,
  });

  final String publicId;
  final String counterpartyUsername;
  final String counterpartyDisplayName;
  final int unreadCount;
  final bool isLockedByModeration;

  factory ConversationSummary.fromJson(Map<String, dynamic> json) {
    final counterparty =
        (json['counterparty'] as Map<String, dynamic>?) ?? const {};
    return ConversationSummary(
      publicId: (json['public_id'] ?? '') as String,
      counterpartyUsername: (counterparty['username'] ?? 'user') as String,
      counterpartyDisplayName:
          (counterparty['display_name'] ?? 'User') as String,
      unreadCount: (json['unread_count'] as num?)?.toInt() ?? 0,
      isLockedByModeration: (json['is_locked_by_moderation'] as bool?) ?? false,
    );
  }
}

class LiveSessionSummary {
  const LiveSessionSummary({
    required this.publicId,
    required this.title,
    required this.accessMode,
    required this.status,
    required this.viewerCountCurrent,
    required this.creatorUsername,
  });

  final String publicId;
  final String title;
  final String accessMode;
  final String status;
  final int viewerCountCurrent;
  final String creatorUsername;

  factory LiveSessionSummary.fromJson(Map<String, dynamic> json) {
    final creator = (json['creator'] as Map<String, dynamic>?) ?? const {};
    return LiveSessionSummary(
      publicId: (json['public_id'] ?? '') as String,
      title: (json['title'] ?? 'Live Stream') as String,
      accessMode: (json['access_mode'] ?? 'public') as String,
      status: (json['status'] ?? 'live') as String,
      viewerCountCurrent: (json['viewer_count_current'] as num?)?.toInt() ?? 0,
      creatorUsername: (creator['username'] ?? 'creator') as String,
    );
  }
}

class ReferralSummary {
  const ReferralSummary({
    required this.referralCode,
    required this.attributionsCount,
    required this.rewardsCount,
  });

  final String referralCode;
  final int attributionsCount;
  final int rewardsCount;

  factory ReferralSummary.fromJson(Map<String, dynamic> json) {
    final attributions = (json['attributions'] as List<dynamic>?) ?? const [];
    final rewards = (json['rewards'] as List<dynamic>?) ?? const [];
    return ReferralSummary(
      referralCode: (json['referral_code'] ?? '') as String,
      attributionsCount: attributions.length,
      rewardsCount: rewards.length,
    );
  }
}
