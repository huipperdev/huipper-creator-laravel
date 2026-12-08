class AuthenticatedUser {
  const AuthenticatedUser({
    required this.publicId,
    required this.displayName,
    required this.username,
    required this.email,
    required this.emailVerified,
    required this.primaryRole,
    required this.accountState,
    required this.creatorReviewState,
    required this.restrictions,
    required this.mfaEnabled,
  });

  final String publicId;
  final String displayName;
  final String username;
  final String email;
  final bool emailVerified;
  final String primaryRole; // 'fan' | 'creator'
  final String accountState; // 'unverified' | 'active' | 'restricted' | 'suspended' | 'deletion_requested'
  final String creatorReviewState; // 'not_applied' | 'draft' | 'submitted' | 'changes_requested' | 'approved' | 'rejected'
  final List<String> restrictions;
  final bool mfaEnabled;

  bool get isApprovedCreator =>
      primaryRole == 'creator' && creatorReviewState == 'approved';

  bool get isRestricted => accountState == 'restricted' || restrictions.isNotEmpty;

  factory AuthenticatedUser.fromJson(Map<String, dynamic> json) {
    final rawRestrictions = (json['restrictions'] as List?) ?? const [];
    return AuthenticatedUser(
      publicId: json['public_id']?.toString() ?? '',
      displayName: json['display_name']?.toString() ?? '',
      username: json['username']?.toString() ?? '',
      email: json['email']?.toString() ?? '',
      emailVerified: json['email_verified'] == true,
      primaryRole: json['primary_role']?.toString() ?? 'fan',
      accountState: json['account_state']?.toString() ?? 'unverified',
      creatorReviewState: json['creator_review_state']?.toString() ?? 'not_applied',
      restrictions: rawRestrictions.map((e) => e.toString()).toList(),
      mfaEnabled: json['mfa_enabled'] == true,
    );
  }
}

class ConnectedDevice {
  const ConnectedDevice({
    required this.publicId,
    required this.deviceName,
    required this.platform,
    required this.lastActiveAt,
    required this.isCurrent,
  });

  final String publicId;
  final String deviceName;
  final String platform;
  final String lastActiveAt;
  final bool isCurrent;

  factory ConnectedDevice.fromJson(Map<String, dynamic> json) {
    return ConnectedDevice(
      publicId: json['public_id']?.toString() ?? '',
      deviceName: json['device_name']?.toString() ?? 'Unknown device',
      platform: json['platform']?.toString() ?? 'mobile',
      lastActiveAt: json['last_active_at']?.toString() ?? '',
      isCurrent: json['is_current'] == true,
    );
  }
}

enum AuthSessionStatus {
  initializing,
  unauthenticated,
  authenticated,
}

class AuthState {
  const AuthState({
    required this.status,
    this.user,
    this.isSubmitting = false,
    this.errorMessage,
    this.infoMessage,
    this.fieldErrors = const {},
  });

  final AuthSessionStatus status;
  final AuthenticatedUser? user;
  final bool isSubmitting;
  final String? errorMessage;
  final String? infoMessage;
  final Map<String, List<String>> fieldErrors;

  AuthState copyWith({
    AuthSessionStatus? status,
    AuthenticatedUser? user,
    bool clearUser = false,
    bool? isSubmitting,
    String? errorMessage,
    bool clearError = false,
    String? infoMessage,
    bool clearInfo = false,
    Map<String, List<String>>? fieldErrors,
  }) {
    return AuthState(
      status: status ?? this.status,
      user: clearUser ? null : (user ?? this.user),
      isSubmitting: isSubmitting ?? this.isSubmitting,
      errorMessage: clearError ? null : (errorMessage ?? this.errorMessage),
      infoMessage: clearInfo ? null : (infoMessage ?? this.infoMessage),
      fieldErrors: fieldErrors ?? this.fieldErrors,
    );
  }
}
