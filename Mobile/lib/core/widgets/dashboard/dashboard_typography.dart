import 'package:flutter/material.dart';

import '../../brand/brand.dart';
import '../../design/app_colors.dart';

/// Scaled dashboard text styles (Poppins / login screen family).
abstract final class DashboardTypography {
  static double _scale(BuildContext context) =>
      MediaQuery.textScalerOf(context).scale(1).clamp(0.85, 1.35);

  static TextStyle metric(BuildContext context) => TextStyle(
        fontFamily: Brand.fontFamily,
        fontSize: 23 * _scale(context),
        fontWeight: FontWeight.w600,
        height: 1.15,
        color: AppColors.textPrimary,
      );

  static TextStyle moduleTitle(BuildContext context) => TextStyle(
        fontFamily: Brand.fontFamily,
        fontSize: 13.5 * _scale(context),
        fontWeight: FontWeight.w600,
        height: 1.22,
        color: AppColors.textPrimary,
      );

  static TextStyle moduleSubtitle(BuildContext context) => TextStyle(
        fontFamily: Brand.fontFamily,
        fontSize: 11.5 * _scale(context),
        fontWeight: FontWeight.w400,
        height: 1.28,
        color: AppColors.textSecondary,
      );

  static TextStyle sectionHeading(BuildContext context) => TextStyle(
        fontFamily: Brand.fontFamily,
        fontSize: 17 * _scale(context),
        fontWeight: FontWeight.w600,
        height: 1.25,
        color: AppColors.textPrimary,
      );
}