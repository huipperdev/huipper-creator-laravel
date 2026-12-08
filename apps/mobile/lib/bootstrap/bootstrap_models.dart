import 'package:flutter/material.dart';

Color parseHexColor(String hex, {Color fallback = const Color(0xFF0F766E)}) {
  final cleaned = hex.trim().replaceFirst('#', '');
  if (cleaned.length == 6) {
    final parsed = int.tryParse('FF$cleaned', radix: 16);
    if (parsed != null) {
      return Color(parsed);
    }
  } else if (cleaned.length == 8) {
    final parsed = int.tryParse(cleaned, radix: 16);
    if (parsed != null) {
      return Color(parsed);
    }
  }
  return fallback;
}

class SemanticTokenSet {
  const SemanticTokenSet({
    required this.primary,
    required this.onPrimary,
    required this.primaryHover,
    required this.primaryPressed,
    required this.primarySubtle,
    required this.focus,
    required this.link,
    required this.surface,
    required this.surfaceElevated,
    required this.textPrimary,
    required this.textMuted,
    required this.border,
    required this.success,
    required this.warning,
    required this.error,
  });

  final Color primary;
  final Color onPrimary;
  final Color primaryHover;
  final Color primaryPressed;
  final Color primarySubtle;
  final Color focus;
  final Color link;
  final Color surface;
  final Color surfaceElevated;
  final Color textPrimary;
  final Color textMuted;
  final Color border;
  final Color success;
  final Color warning;
  final Color error;

  factory SemanticTokenSet.fromJson(Map<String, dynamic> json, {required bool isDark}) {
    final fallbackSurface = isDark ? const Color(0xFF0B0F14) : const Color(0xFFF8FAFC);
    final fallbackElevated = isDark ? const Color(0xFF131A22) : const Color(0xFFFFFFFF);
    final fallbackText = isDark ? const Color(0xFFF1F5F9) : const Color(0xFF0F172A);
    final fallbackMuted = isDark ? const Color(0xFF94A3B8) : const Color(0xFF475569);
    final fallbackBorder = isDark ? const Color(0xFF1E293B) : const Color(0xFFE2E8F0);

    return SemanticTokenSet(
      primary: parseHexColor(json['primary']?.toString() ?? '#0F766E'),
      onPrimary: parseHexColor(
        json['on_primary']?.toString() ?? '#FFFFFF',
        fallback: Colors.white,
      ),
      primaryHover: parseHexColor(json['primary_hover']?.toString() ?? '#115E59'),
      primaryPressed: parseHexColor(json['primary_pressed']?.toString() ?? '#134E4A'),
      primarySubtle: parseHexColor(
        json['primary_subtle']?.toString() ?? (isDark ? '#0D2F2D' : '#CCFBF1'),
      ),
      focus: parseHexColor(json['focus']?.toString() ?? '#14B8A6'),
      link: parseHexColor(json['link']?.toString() ?? (isDark ? '#2DD4BF' : '#0F766E')),
      surface: parseHexColor(json['surface']?.toString() ?? '', fallback: fallbackSurface),
      surfaceElevated: parseHexColor(
        json['surface_elevated']?.toString() ?? '',
        fallback: fallbackElevated,
      ),
      textPrimary: parseHexColor(
        json['text_primary']?.toString() ?? '',
        fallback: fallbackText,
      ),
      textMuted: parseHexColor(json['text_muted']?.toString() ?? '', fallback: fallbackMuted),
      border: parseHexColor(json['border']?.toString() ?? '', fallback: fallbackBorder),
      success: parseHexColor(
        json['success']?.toString() ?? '#15803D',
        fallback: const Color(0xFF15803D),
      ),
      warning: parseHexColor(
        json['warning']?.toString() ?? '#B45309',
        fallback: const Color(0xFFB45309),
      ),
      error: parseHexColor(
        json['error']?.toString() ?? '#B91C1C',
        fallback: const Color(0xFFB91C1C),
      ),
    );
  }

  Map<String, String> toJson() => {
        'primary': _toHex(primary),
        'on_primary': _toHex(onPrimary),
        'primary_hover': _toHex(primaryHover),
        'primary_pressed': _toHex(primaryPressed),
        'primary_subtle': _toHex(primarySubtle),
        'focus': _toHex(focus),
        'link': _toHex(link),
        'surface': _toHex(surface),
        'surface_elevated': _toHex(surfaceElevated),
        'text_primary': _toHex(textPrimary),
        'text_muted': _toHex(textMuted),
        'border': _toHex(border),
        'success': _toHex(success),
        'warning': _toHex(warning),
        'error': _toHex(error),
      };

  static String _toHex(Color c) {
    final r = (c.r * 255.0).round().clamp(0, 255).toRadixString(16).padLeft(2, '0');
    final g = (c.g * 255.0).round().clamp(0, 255).toRadixString(16).padLeft(2, '0');
    final b = (c.b * 255.0).round().clamp(0, 255).toRadixString(16).padLeft(2, '0');
    return '#${r.toUpperCase()}${g.toUpperCase()}${b.toUpperCase()}';
  }
}

class BrandingConfig {
  const BrandingConfig({
    required this.appName,
    required this.primaryHex,
    required this.supportEmail,
    required this.footerText,
    required this.lightTokens,
    required this.darkTokens,
    this.logoLightUrl,
    this.logoDarkUrl,
    this.squareMarkUrl,
  });

  final String appName;
  final String primaryHex;
  final String? logoLightUrl;
  final String? logoDarkUrl;
  final String? squareMarkUrl;
  final String supportEmail;
  final String footerText;
  final SemanticTokenSet lightTokens;
  final SemanticTokenSet darkTokens;

  factory BrandingConfig.fromJson(Map<String, dynamic> json) {
    return BrandingConfig(
      appName: json['app_name']?.toString() ?? 'Creator Platform',
      primaryHex: json['primary_hex']?.toString() ?? '#0F766E',
      logoLightUrl: json['logo_light_url']?.toString(),
      logoDarkUrl: json['logo_dark_url']?.toString(),
      squareMarkUrl: json['square_mark_url']?.toString(),
      supportEmail: json['support_email']?.toString() ?? 'support@creatorplatform.local',
      footerText: json['footer_text']?.toString() ?? 'Creator Platform',
      lightTokens: SemanticTokenSet.fromJson(
        (json['light_tokens'] as Map<String, dynamic>?) ?? const {},
        isDark: false,
      ),
      darkTokens: SemanticTokenSet.fromJson(
        (json['dark_tokens'] as Map<String, dynamic>?) ?? const {},
        isDark: true,
      ),
    );
  }

  Map<String, dynamic> toJson() => {
        'app_name': appName,
        'primary_hex': primaryHex,
        'logo_light_url': logoLightUrl,
        'logo_dark_url': logoDarkUrl,
        'square_mark_url': squareMarkUrl,
        'support_email': supportEmail,
        'footer_text': footerText,
        'light_tokens': lightTokens.toJson(),
        'dark_tokens': darkTokens.toJson(),
      };
}

class LegalUrls {
  const LegalUrls({
    required this.termsUrl,
    required this.privacyUrl,
    required this.communityRulesUrl,
    required this.supportUrl,
    required this.accountDeletionUrl,
  });

  final String termsUrl;
  final String privacyUrl;
  final String communityRulesUrl;
  final String supportUrl;
  final String accountDeletionUrl;

  factory LegalUrls.fromJson(Map<String, dynamic> json) => LegalUrls(
        termsUrl: json['terms_url']?.toString() ?? '/terms',
        privacyUrl: json['privacy_url']?.toString() ?? '/privacy',
        communityRulesUrl: json['community_rules_url']?.toString() ?? '/community-rules',
        supportUrl: json['support_url']?.toString() ?? '/support',
        accountDeletionUrl: json['account_deletion_url']?.toString() ?? '/account-deletion',
      );

  Map<String, dynamic> toJson() => {
        'terms_url': termsUrl,
        'privacy_url': privacyUrl,
        'community_rules_url': communityRulesUrl,
        'support_url': supportUrl,
        'account_deletion_url': accountDeletionUrl,
      };
}

class AppVersionPolicy {
  const AppVersionPolicy({
    required this.minAndroidBuild,
    required this.recommendedAndroidBuild,
    required this.minIosBuild,
    required this.recommendedIosBuild,
    required this.maintenanceMode,
    this.maintenanceMessage,
    this.androidStoreUrl,
    this.iosStoreUrl,
  });

  final int minAndroidBuild;
  final int recommendedAndroidBuild;
  final int minIosBuild;
  final int recommendedIosBuild;
  final bool maintenanceMode;
  final String? maintenanceMessage;
  final String? androidStoreUrl;
  final String? iosStoreUrl;

  factory AppVersionPolicy.fromJson(Map<String, dynamic> json) => AppVersionPolicy(
        minAndroidBuild: (json['min_android_build'] as num?)?.toInt() ?? 1,
        recommendedAndroidBuild: (json['recommended_android_build'] as num?)?.toInt() ?? 1,
        minIosBuild: (json['min_ios_build'] as num?)?.toInt() ?? 1,
        recommendedIosBuild: (json['recommended_ios_build'] as num?)?.toInt() ?? 1,
        maintenanceMode: json['maintenance_mode'] == true,
        maintenanceMessage: json['maintenance_message']?.toString(),
        androidStoreUrl: json['android_store_url']?.toString(),
        iosStoreUrl: json['ios_store_url']?.toString(),
      );

  Map<String, dynamic> toJson() => {
        'min_android_build': minAndroidBuild,
        'recommended_android_build': recommendedAndroidBuild,
        'min_ios_build': minIosBuild,
        'recommended_ios_build': recommendedIosBuild,
        'maintenance_mode': maintenanceMode,
        'maintenance_message': maintenanceMessage,
        'android_store_url': androidStoreUrl,
        'ios_store_url': iosStoreUrl,
      };
}

class BootstrapConfig {
  const BootstrapConfig({
    required this.schemaVersion,
    required this.configVersion,
    required this.apiVersion,
    required this.environment,
    required this.branding,
    required this.legalUrls,
    required this.capabilities,
    required this.uploadLimits,
    required this.appVersions,
    this.etag,
  });

  final int schemaVersion;
  final int configVersion;
  final String apiVersion;
  final String environment;
  final BrandingConfig branding;
  final LegalUrls legalUrls;
  final Map<String, bool> capabilities;
  final Map<String, int> uploadLimits;
  final AppVersionPolicy appVersions;
  final String? etag;

  factory BootstrapConfig.fromJson(Map<String, dynamic> json, {String? etag}) {
    final rawCaps = (json['capabilities'] as Map<String, dynamic>?) ?? const {};
    final rawLimits = (json['upload_limits'] as Map<String, dynamic>?) ?? const {};

    return BootstrapConfig(
      schemaVersion: (json['schema_version'] as num?)?.toInt() ?? 1,
      configVersion: (json['config_version'] as num?)?.toInt() ?? 1,
      apiVersion: json['api_version']?.toString() ?? 'v1',
      environment: json['environment']?.toString() ?? 'local',
      branding: BrandingConfig.fromJson(
        (json['branding'] as Map<String, dynamic>?) ?? const {},
      ),
      legalUrls: LegalUrls.fromJson(
        (json['legal_urls'] as Map<String, dynamic>?) ?? const {},
      ),
      capabilities: rawCaps.map((k, v) => MapEntry(k, v == true)),
      uploadLimits: rawLimits.map(
        (k, v) => MapEntry(k, (v is num) ? v.toInt() : int.tryParse('$v') ?? 0),
      ),
      appVersions: AppVersionPolicy.fromJson(
        (json['app_versions'] as Map<String, dynamic>?) ?? const {},
      ),
      etag: etag,
    );
  }

  factory BootstrapConfig.fallbackDefault() => BootstrapConfig.fromJson(const {
        'schema_version': 1,
        'config_version': 1,
        'api_version': 'v1',
        'environment': 'offline-fallback',
        'branding': {
          'app_name': 'Creator Platform',
          'primary_hex': '#0F766E',
          'support_email': 'support@creatorplatform.local',
          'footer_text': 'Creator Platform',
        },
        'capabilities': {
          'stories': true,
          'subscriptions': true,
          'ppv_posts': true,
          'messaging': true,
          'live_streaming': true,
          'private_calls': true,
          'referrals': true,
        },
      });

  Map<String, dynamic> toJson() => {
        'schema_version': schemaVersion,
        'config_version': configVersion,
        'api_version': apiVersion,
        'environment': environment,
        'branding': branding.toJson(),
        'legal_urls': legalUrls.toJson(),
        'capabilities': capabilities,
        'upload_limits': uploadLimits,
        'app_versions': appVersions.toJson(),
      };
}
