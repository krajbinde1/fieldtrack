import 'package:flutter/material.dart';

import '../../brand/brand.dart';
import '../../design/app_colors.dart';
import '../../design/app_spacing.dart';

/// Official SkillNexus ERP icon used where a compact mark is required.
class PgBrandMark extends StatelessWidget {
  const PgBrandMark({
    super.key,
    this.size = 72,
    this.showShadow = true,
  });

  final double size;
  final bool showShadow;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(size * 0.22),
        boxShadow: showShadow
            ? [
                BoxShadow(
                  color: AppColors.primary.withValues(alpha: 0.18),
                  blurRadius: 16,
                  offset: const Offset(0, 6),
                ),
              ]
            : null,
      ),
      child: ClipRRect(
        borderRadius: BorderRadius.circular(size * 0.22),
        child: Image.asset(
          'assets/brand/skillnexus-icon.png',
          width: size,
          height: size,
          fit: BoxFit.contain,
        ),
      ),
    );
  }
}

class PgBrandHeader extends StatelessWidget {
  const PgBrandHeader({
    super.key,
    this.markSize = 64,
    this.compact = false,
    this.light = false,
  });

  final double markSize;
  final bool compact;
  final bool light;

  @override
  Widget build(BuildContext context) {
    final titleColor = light ? Colors.white : AppColors.primary;
    final subtitleColor = light
        ? Colors.white.withValues(alpha: 0.82)
        : AppColors.textSecondary;

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        PgBrandMark(size: markSize, showShadow: false),
        SizedBox(height: compact ? AppSpacing.sm : AppSpacing.md),
        Text(
          Brand.productName,
          textAlign: TextAlign.center,
          style: Theme.of(context).textTheme.titleMedium?.copyWith(
                fontWeight: FontWeight.w800,
                color: titleColor,
              ),
        ),
        const SizedBox(height: 4),
        Text(
          Brand.tagline,
          textAlign: TextAlign.center,
          style: Theme.of(context).textTheme.bodySmall?.copyWith(
                fontWeight: FontWeight.w600,
                color: subtitleColor,
              ),
        ),
      ],
    );
  }
}

/// Soft corporate backdrop for auth entry screens.
class PgAuthBackdrop extends StatelessWidget {
  const PgAuthBackdrop({super.key, required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return DecoratedBox(
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [
            Color(0xFF0B2D6B),
            Color(0xFF0D6EFD),
            Color(0xFFF8FAFC),
          ],
          stops: [0.0, 0.38, 0.72],
        ),
      ),
      child: Stack(
        children: [
          Positioned(
            top: -80,
            right: -60,
            child: _GlowOrb(
              size: 220,
              color: Colors.white.withValues(alpha: 0.08),
            ),
          ),
          Positioned(
            top: 120,
            left: -70,
            child: _GlowOrb(
              size: 180,
              color: const Color(0xFFF97316).withValues(alpha: 0.16),
            ),
          ),
          Positioned(
            bottom: 80,
            right: -40,
            child: _GlowOrb(
              size: 160,
              color: AppColors.primary.withValues(alpha: 0.08),
            ),
          ),
          child,
        ],
      ),
    );
  }
}

class _GlowOrb extends StatelessWidget {
  const _GlowOrb({required this.size, required this.color});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return IgnorePointer(
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(
          shape: BoxShape.circle,
          color: color,
        ),
      ),
    );
  }
}
