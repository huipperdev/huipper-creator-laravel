import 'package:flutter/material.dart';
import '../../bootstrap/bootstrap_models.dart';

@immutable
class BrandTokensExtension extends ThemeExtension<BrandTokensExtension> {
  const BrandTokensExtension({
    required this.primaryHover,
    required this.primaryPressed,
    required this.primarySubtle,
    required this.focus,
    required this.link,
    required this.surfaceElevated,
    required this.textMuted,
    required this.border,
    required this.success,
    required this.warning,
  });

  final Color primaryHover;
  final Color primaryPressed;
  final Color primarySubtle;
  final Color focus;
  final Color link;
  final Color surfaceElevated;
  final Color textMuted;
  final Color border;
  final Color success;
  final Color warning;

  @override
  BrandTokensExtension copyWith({
    Color? primaryHover,
    Color? primaryPressed,
    Color? primarySubtle,
    Color? focus,
    Color? link,
    Color? surfaceElevated,
    Color? textMuted,
    Color? border,
    Color? success,
    Color? warning,
  }) {
    return BrandTokensExtension(
      primaryHover: primaryHover ?? this.primaryHover,
      primaryPressed: primaryPressed ?? this.primaryPressed,
      primarySubtle: primarySubtle ?? this.primarySubtle,
      focus: focus ?? this.focus,
      link: link ?? this.link,
      surfaceElevated: surfaceElevated ?? this.surfaceElevated,
      textMuted: textMuted ?? this.textMuted,
      border: border ?? this.border,
      success: success ?? this.success,
      warning: warning ?? this.warning,
    );
  }

  @override
  BrandTokensExtension lerp(ThemeExtension<BrandTokensExtension>? other, double t) {
    if (other is! BrandTokensExtension) return this;
    return BrandTokensExtension(
      primaryHover: Color.lerp(primaryHover, other.primaryHover, t)!,
      primaryPressed: Color.lerp(primaryPressed, other.primaryPressed, t)!,
      primarySubtle: Color.lerp(primarySubtle, other.primarySubtle, t)!,
      focus: Color.lerp(focus, other.focus, t)!,
      link: Color.lerp(link, other.link, t)!,
      surfaceElevated: Color.lerp(surfaceElevated, other.surfaceElevated, t)!,
      textMuted: Color.lerp(textMuted, other.textMuted, t)!,
      border: Color.lerp(border, other.border, t)!,
      success: Color.lerp(success, other.success, t)!,
      warning: Color.lerp(warning, other.warning, t)!,
    );
  }
}

class BrandThemeBuilder {
  const BrandThemeBuilder._();

  static ThemeData build({
    required SemanticTokenSet tokens,
    required Brightness brightness,
  }) {
    final colorScheme = ColorScheme(
      brightness: brightness,
      primary: tokens.primary,
      onPrimary: tokens.onPrimary,
      primaryContainer: tokens.primarySubtle,
      onPrimaryContainer: tokens.textPrimary,
      secondary: tokens.link,
      onSecondary: tokens.onPrimary,
      error: tokens.error,
      onError: Colors.white,
      surface: tokens.surface,
      onSurface: tokens.textPrimary,
      outline: tokens.border,
    );

    return ThemeData(
      useMaterial3: true,
      brightness: brightness,
      colorScheme: colorScheme,
      scaffoldBackgroundColor: tokens.surface,
      materialTapTargetSize: MaterialTapTargetSize.padded,
      visualDensity: VisualDensity.standard,
      appBarTheme: AppBarTheme(
        backgroundColor: tokens.surfaceElevated,
        foregroundColor: tokens.textPrimary,
        elevation: 0,
        scrolledUnderElevation: 0,
        surfaceTintColor: Colors.transparent,
      ),
      cardTheme: CardThemeData(
        color: tokens.surfaceElevated,
        elevation: 0,
        margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(14),
          side: BorderSide(color: tokens.border),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: tokens.surfaceElevated,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
        border: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: tokens.border),
        ),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: tokens.border),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: tokens.focus, width: 2),
        ),
        errorBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(12),
          borderSide: BorderSide(color: tokens.error),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: tokens.primary,
          foregroundColor: tokens.onPrimary,
          minimumSize: const Size(88, 48),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: tokens.textPrimary,
          minimumSize: const Size(88, 48),
          side: BorderSide(color: tokens.border),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w500),
        ),
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: tokens.surfaceElevated,
        indicatorColor: tokens.primarySubtle,
        surfaceTintColor: Colors.transparent,
        iconTheme: WidgetStateProperty.resolveWith((states) {
          if (states.contains(WidgetState.selected)) {
            return IconThemeData(color: tokens.primary);
          }
          return IconThemeData(color: tokens.textMuted);
        }),
      ),
      dividerTheme: DividerThemeData(color: tokens.border, thickness: 1),
      extensions: [
        BrandTokensExtension(
          primaryHover: tokens.primaryHover,
          primaryPressed: tokens.primaryPressed,
          primarySubtle: tokens.primarySubtle,
          focus: tokens.focus,
          link: tokens.link,
          surfaceElevated: tokens.surfaceElevated,
          textMuted: tokens.textMuted,
          border: tokens.border,
          success: tokens.success,
          warning: tokens.warning,
        ),
      ],
    );
  }
}
