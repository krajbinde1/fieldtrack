import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import '../../design/app_spacing.dart';
import '../../navigation/navigation_guard.dart';
import '../../../modules/auth/providers/auth_controller.dart';
import '../../../modules/notifications/widgets/notification_bell_button.dart';
import 'pg_brand.dart';
import 'pg_floating_bottom_nav.dart';

/// Wraps employee screens with floating bottom navigation on main tabs.
class PgEmployeeShell extends StatelessWidget {
  const PgEmployeeShell({
    super.key,
    required this.auth,
    required this.child,
    this.floatingActionButton,
  });

  final AuthController auth;
  final Widget child;
  final Widget? floatingActionButton;

  @override
  Widget build(BuildContext context) {
    final location = GoRouterState.of(context).matchedLocation;
    final tab = EmployeeNavRoutes.tabForPath(location);
    final showNav = tab != null && auth.authenticated;

    return ShellBackScope(
      child: Scaffold(
        backgroundColor: const Color(0xFFF3F7FA),
        body: child,
        floatingActionButton: floatingActionButton,
        bottomNavigationBar: showNav
            ? PgFloatingBottomNav(
                current: tab,
                onTap: (selected) {
                  openBottomNavTab(
                    context,
                    EmployeeNavRoutes.pathForTab(selected),
                  );
                },
              )
            : null,
      ),
    );
  }
}

/// Standard page scaffold with optional app bar for detail/sub screens.
class PgPageScaffold extends StatelessWidget {
  const PgPageScaffold({
    super.key,
    required this.body,
    this.title,
    this.actions,
    this.auth,
    this.floatingActionButton,
    this.showBack = false,
    this.onBack,
    this.backFallback = '/dashboard',
    this.bottom,
  });

  final Widget body;
  final String? title;
  final List<Widget>? actions;
  final AuthController? auth;
  final Widget? floatingActionButton;
  final bool showBack;
  /// When set, used for AppBar + system back instead of default [smartBack].
  final VoidCallback? onBack;
  final String backFallback;
  final PreferredSizeWidget? bottom;

  void _handleBack(BuildContext context) {
    if (!context.mounted) return;
    if (onBack != null) {
      onBack!();
      return;
    }
    smartBack(context, fallback: backFallback);
  }

  @override
  Widget build(BuildContext context) {
    final location = GoRouterState.of(context).matchedLocation;
    final isMainTab = EmployeeNavRoutes.tabForPath(location) != null;
    final useShell = auth != null && isMainTab && !showBack;

    if (useShell) {
      return PgEmployeeShell(
        auth: auth!,
        floatingActionButton: floatingActionButton,
        child: _buildBody(context, showAppBar: title != null),
      );
    }

    final scaffold = Scaffold(
      resizeToAvoidBottomInset: true,
      appBar: title == null
          ? null
          : AppBar(
              title: Row(
                children: [
                  const PgBrandMark(size: 28, showShadow: false),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      title!,
                      overflow: TextOverflow.ellipsis,
                    ),
                  ),
                ],
              ),
              actions: actions,
              bottom: bottom,
              automaticallyImplyLeading: false,
              leading: showBack
                  ? IconButton(
                      icon: const Icon(Icons.arrow_back_rounded),
                      onPressed: () => _handleBack(context),
                    )
                  : null,
            ),
      floatingActionButton: floatingActionButton,
      body: body,
    );

    if (!showBack) return scaffold;

    return SafeBackScope(
      onBack: () => _handleBack(context),
      fallback: backFallback,
      child: scaffold,
    );
  }

  Widget _buildBody(BuildContext context, {required bool showAppBar}) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (showAppBar)
          Padding(
            padding: const EdgeInsets.fromLTRB(
              AppSpacing.screenPadding,
              AppSpacing.md,
              AppSpacing.screenPadding,
              AppSpacing.sm,
            ),
            child: Row(
              children: [
                const PgBrandMark(size: 28, showShadow: false),
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    title!,
                    style: Theme.of(context).textTheme.headlineSmall,
                  ),
                ),
                ...?actions,
                if (auth != null) NotificationBellButton(auth: auth!),
              ],
            ),
          ),
        Expanded(child: body),
      ],
    );
  }
}
