import 'package:flutter/material.dart';

import 'app_colors.dart';
import 'app_spacing.dart';

/// Shared SkillNexus visual tokens aligned with the login screen branding.
abstract final class AppDesignTokens {
  static const Color brandNavy = Color(0xFF102C63);
  static const Color brandRoyal = Color(0xFF0969EC);
  static const Color brandTurquoise = Color(0xFF00BBA5);
  static const Color dashboardBackground = Color(0xFFF3F7FA);
  static const Color cardBackground = Color(0xFFFFFFFF);
  static const Color primaryText = Color(0xFF163D70);
  static const Color secondaryText = Color(0xFF426D8B);
  static const Color primaryBlueAccent = Color(0xFF0969D8);
  static const Color cardBorder = Color(0xFFE0E9F1);
  static const Color divider = Color(0xFFE5EDF4);
  static const Color chevron = Color(0xFF92A5BB);
  static const Color selectedNavBackground = Color(0xFFE1ECFC);

  static const LinearGradient welcomeCardGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [Color(0xFFDFE9F9), Color(0xFFCDE5FC), Color(0xFFC2EDE9)],
  );

  static const LinearGradient activeRoutesGradient = LinearGradient(
    begin: Alignment.centerLeft,
    end: Alignment.centerRight,
    colors: [Color(0xFFDCEBFC), Color(0xFFBFECE5)],
  );

  static const Color activeRoutesText = Color(0xFF086875);
  static const Color activeRoutesIcon = Color(0xFF008C91);
  static const Color attendanceAccent = Color(0xFF008E82);
  static const Color attendanceProgress = Color(0xFF00BBA5);
  static const Color attendanceProgressBackground = Color(0xFFE0F2EF);
  static const Color attendanceIconBackground = Color(0xFFDDF4EF);
  static const Color expenseCardBackground = Color(0xFFE1ECFC);
  static const Color expenseIconBackground = Color(0xFFFFFFFF);
  static const Color expenseAccent = Color(0xFF0969D8);
  static const Color centerManagementIconBackground = Color(0xFFE1ECFC);
  static const Color centerManagementIcon = Color(0xFF0969D8);
  static const Color financeManagementIconBackground = Color(0xFFDDF4EF);
  static const Color financeManagementIcon = Color(0xFF008E82);
  static const Color hrManagementIconBackground = Color(0xFFE0F0FA);
  static const Color hrManagementIcon = Color(0xFF1684B4);
  static const Color taskManagementIconBackground = Color(0xFFDDF1F3);
  static const Color taskManagementIcon = Color(0xFF087E91);
  static const Color overviewIconBackground = Color(0xFFE1ECFC);

  /// Existing Financial Reports bar gradient. Do not restyle this identity.
  static const LinearGradient financialReportsBarGradient = LinearGradient(
    colors: [Color(0xFF0B2D6B), Color(0xFF0D6EFD), Color(0xFF00C2A8)],
  );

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