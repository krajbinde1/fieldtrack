import 'package:flutter/material.dart';

import '../../design/app_colors.dart';
import '../../design/app_design_tokens.dart';

class DashboardModuleCardData {
  const DashboardModuleCardData({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.accent,
    required this.background,
  });

  final Widget icon;
  final String title;
  final String subtitle;
  final Color accent;
  final Color background;
}

class DashboardModuleCard extends StatelessWidget {
  const DashboardModuleCard({
    super.key,
    required this.data,
    required this.onTap,
    this.metric,
  });

  final DashboardModuleCardData data;
  final VoidCallback onTap;
  final String? metric;

  static const double titleSize = 13.5;
  static const double subtitleSize = 11.5;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(AppDesignTokens.dashboardCardRadius),
        child: Ink(
          decoration: BoxDecoration(
            color: data.background,
            borderRadius: BorderRadius.circular(AppDesignTokens.dashboardCardRadius),
            boxShadow: AppDesignTokens.cardShadow(data.accent),
          ),
          child: Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 10, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Row(
                  children: [
                    Container(
                      width: AppDesignTokens.dashboardIconSize,
                      height: AppDesignTokens.dashboardIconSize,
                      decoration: BoxDecoration(
                        color: data.accent,
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: IconTheme(
                        data: const IconThemeData(
                          color: Colors.white,
                          size: AppDesignTokens.dashboardIconGlyphSize,
                        ),
                        child: Center(child: data.icon),
                      ),
                    ),
                    const Spacer(),
                    Icon(
                      Icons.arrow_forward_ios_rounded,
                      size: 13,
                      color: data.accent.withValues(alpha: 0.75),
                    ),
                  ],
                ),
                const Spacer(),
                if (metric != null) ...[
                  Text(
                    metric!,
                    maxLines: 1,
                    softWrap: false,
                    overflow: TextOverflow.fade,
                    style: const TextStyle(
                      fontSize: 20,
                      fontWeight: FontWeight.w800,
                      height: 1.05,
                      color: AppColors.textPrimary,
                    ),
                  ),
                  const SizedBox(height: 4),
                ],
                Text(
                  data.title,
                  maxLines: 2,
                  softWrap: true,
                  overflow: TextOverflow.fade,
                  style: const TextStyle(
                    fontSize: titleSize,
                    fontWeight: FontWeight.w700,
                    height: 1.2,
                    color: AppColors.textPrimary,
                  ),
                ),
                const SizedBox(height: 3),
                Text(
                  data.subtitle,
                  maxLines: 2,
                  softWrap: true,
                  overflow: TextOverflow.fade,
                  style: const TextStyle(
                    fontSize: subtitleSize,
                    fontWeight: FontWeight.w500,
                    height: 1.25,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}