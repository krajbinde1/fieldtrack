import 'package:flutter/material.dart';

import 'app_colors.dart';
import 'app_spacing.dart';

/// Shared SkillNexus visual tokens aligned with the login screen branding.
abstract final class AppDesignTokens {
  static const LinearGradient brandHeaderGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: AppColors.blueGradient,
  );

  static const LinearGradient loginBackdropGradient = LinearGradient(
    begin: Alignment.topCenter,
    end: Alignment.bottomCenter,
    colors: [
      AppColors.primary,
      AppColors.secondary,
      AppColors.background,
    ],
    stops: [0.0, 0.38, 0.72],
  );

  static const double dashboardCardRadius = AppSpacing.radiusLg;
  static const double dashboardIconSize = 38;
  static const double dashboardIconGlyphSize = 20;
  static const double dashboardGridAspectRatio = 1.05;

  static List<BoxShadow> cardShadow(Color accent) => [
        BoxShadow(
          color: accent.withValues(alpha: 0.1),
          blurRadius: 16,
          offset: const Offset(0, 6),
        ),
      ];

  static List<BoxShadow> headerShadow = [
    BoxShadow(
      color: AppColors.primary.withValues(alpha: 0.14),
      blurRadius: 18,
      offset: const Offset(0, 8),
    ),
  ];
}