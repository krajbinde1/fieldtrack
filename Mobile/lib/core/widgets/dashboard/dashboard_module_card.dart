import 'package:flutter/material.dart';

import '../../design/app_colors.dart';
import '../../design/app_design_tokens.dart';
import 'dashboard_typography.dart';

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
  /// Numeric KPI only — never use module descriptions here.
  final String? metric;

  @override
  Widget build(BuildContext context) {
    final showMetric = metric != null && metric!.trim().isNotEmpty;

    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius:
            BorderRadius.circular(AppDesignTokens.dashboardCardRadius),
        child: Ink(
          decoration: BoxDecoration(
            color: data.background,
            borderRadius:
                BorderRadius.circular(AppDesignTokens.dashboardCardRadius),
            border: Border.all(color: AppColors.border.withValues(alpha: 0.65)),
            boxShadow: AppDesignTokens.cardShadow(data.accent),
          ),
          child: Padding(
            padding: const EdgeInsets.all(12),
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
                      Icons.chevron_right_rounded,
                      size: 20,
                      color: data.accent.withValues(alpha: 0.8),
                    ),
                  ],
                ),
                const SizedBox(height: 10),
                if (showMetric) ...[
                  Text(
                    metric!,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: DashboardTypography.metric(context),
                  ),
                  const SizedBox(height: 4),
                ],
                Text(
                  data.title,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: DashboardTypography.moduleTitle(context),
                ),
                if (data.subtitle.trim().isNotEmpty) ...[
                  const SizedBox(height: 2),
                  Text(
                    data.subtitle,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: DashboardTypography.moduleSubtitle(context),
                  ),
                ],
              ],
            ),
          ),
        ),
      ),
    );
  }
}