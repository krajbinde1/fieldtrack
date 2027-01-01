import 'package:flutter/material.dart';

import '../../../core/brand/brand.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/updates/app_update_controller.dart';
import '../providers/auth_controller.dart';

/// Lightweight bootstrap screen shown while session restore runs.
class SplashScreen extends StatelessWidget {
  const SplashScreen({super.key, required this.auth, this.updates});

  final AuthController auth;
  final AppUpdateController? updates;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.white,
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(AppSpacing.xl),
            child: ListenableBuilder(
              listenable: auth,
              builder: (context, _) {
                final message = auth.message;
                final hasError = auth.needsStartupRetry &&
                    message != null &&
                    message.isNotEmpty;
                final starting = auth.initializing || (updates?.checking ?? false);

                return Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Image.asset(
                      'assets/brand/skillnexus-icon.png',
                      width: 148,
                      height: 148,
                      fit: BoxFit.contain,
                    ),
                    const SizedBox(height: AppSpacing.lg),
                    Text(
                      Brand.productName,
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.titleLarge?.copyWith(
                            color: AppColors.primary,
                            fontWeight: FontWeight.w800,
                          ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      Brand.tagline,
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                            color: AppColors.textSecondary,
                            fontWeight: FontWeight.w600,
                          ),
                    ),
                    const SizedBox(height: AppSpacing.xl),
                    if (!hasError || starting)
                      SizedBox(
                        width: 28,
                        height: 28,
                        child: CircularProgressIndicator(
                          strokeWidth: 2.4,
                          color: AppColors.primary,
                          backgroundColor: AppColors.primary.withValues(alpha: 0.12),
                        ),
                      ),
                    if (!hasError || starting) const SizedBox(height: AppSpacing.md),
                    Text(
                      hasError ? message : 'Starting…',
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                            color: hasError
                                ? AppColors.error
                                : AppColors.textSecondary,
                            fontWeight: FontWeight.w500,
                          ),
                    ),
                    if (hasError && !starting) ...[
                      const SizedBox(height: AppSpacing.lg),
                      FilledButton(
                        onPressed: () {
                          auth.retryStartup();
                          updates?.retryCheck();
                        },
                        child: const Text('Retry'),
                      ),
                    ],
                  ],
                );
              },
            ),
          ),
        ),
      ),
    );
  }
}
