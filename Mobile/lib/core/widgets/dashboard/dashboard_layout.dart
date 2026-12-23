import 'package:flutter/material.dart';

import '../../design/app_design_tokens.dart';
import '../../design/app_spacing.dart';
import 'dashboard_typography.dart';

/// Scroll padding that clears the floating bottom nav and system insets.
EdgeInsets dashboardScrollPadding(BuildContext context) {
  final bottomInset = MediaQuery.paddingOf(context).bottom;
  return EdgeInsets.fromLTRB(
    AppSpacing.screenPadding,
    AppSpacing.sm,
    AppSpacing.screenPadding,
    AppSpacing.bottomNavHeight + bottomInset + AppSpacing.md,
  );
}

class DashboardModuleGrid extends StatelessWidget {
  const DashboardModuleGrid({
    super.key,
    required this.itemCount,
    required this.itemBuilder,
    this.minTileHeight = 128,
    this.withMetric = false,
  });

  final int itemCount;
  final Widget Function(BuildContext context, int index) itemBuilder;
  final double minTileHeight;
  final bool withMetric;

  @override
  Widget build(BuildContext context) {
    return LayoutBuilder(
      builder: (context, constraints) {
        final width = constraints.maxWidth;
        // 360dp phones leave 328dp after screen padding and must still get
        // two columns; only 320dp-class screens fall back to one.
        final columns = width >= 300 ? 2 : 1;
        const gap = 12.0;
        final textScale =
            MediaQuery.textScalerOf(context).scale(1).clamp(1.0, 1.35);
        final iconBlock = AppDesignTokens.dashboardIconSize + 22;
        final metricBlock = withMetric ? 34 * textScale : 0;
        final titleBlock = 13.5 * textScale * 1.22 * 2;
        final subtitleBlock = 11.5 * textScale * 1.28 * 2;
        final tileHeight = (iconBlock + metricBlock + titleBlock + subtitleBlock + 28)
            .clamp(minTileHeight * textScale, 220 * textScale);

        return GridView.builder(
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          itemCount: itemCount,
          gridDelegate: SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: columns,
            crossAxisSpacing: gap,
            mainAxisSpacing: gap,
            mainAxisExtent: tileHeight,
          ),
          itemBuilder: itemBuilder,
        );
      },
    );
  }
}

class DashboardSectionHeader extends StatelessWidget {
  const DashboardSectionHeader(this.title, {super.key});

  final String title;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Text(title, style: DashboardTypography.sectionHeading(context)),
    );
  }
}