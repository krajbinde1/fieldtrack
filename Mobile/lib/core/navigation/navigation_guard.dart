import 'package:flutter/material.dart';
import 'package:flutter/scheduler.dart';
import 'package:flutter/services.dart';
import 'package:go_router/go_router.dart';

const String kRoleHomePath = '/dashboard';
const String kProfilePath = '/profile';

bool _navigationLocked = false;
bool _exitDialogOpen = false;

bool _canNavigateNow() {
  final phase = SchedulerBinding.instance.schedulerPhase;
  return phase == SchedulerPhase.idle ||
      phase == SchedulerPhase.postFrameCallbacks;
}

void _unlockAfterFrame() {
  SchedulerBinding.instance.addPostFrameCallback((_) {
    _navigationLocked = false;
  });
}

void runGuardedNavigation(BuildContext context, void Function() action) {
  if (!context.mounted || _navigationLocked) return;
  _navigationLocked = true;

  void run() {
    try {
      if (!context.mounted) return;
      action();
    } finally {
      _unlockAfterFrame();
    }
  }

  if (_canNavigateNow()) {
    run();
    return;
  }

  SchedulerBinding.instance.addPostFrameCallback((_) => run());
}

bool isDashboardRootPath(String path) => path == kRoleHomePath;

bool isProfileRootPath(String path) => path == kProfilePath;

bool isProfileSubpagePath(String path) =>
    path.startsWith('$kProfilePath/') || path == '/change-password';

bool isAuthGatePath(String path) =>
    path == '/login' || path == '/splash' || path == '/update-required';

void _popIfPossible(BuildContext context, [Object? result]) {
  if (!context.mounted) return;
  if (context.canPop()) {
    context.pop(result);
    return;
  }
  final navigator = Navigator.maybeOf(context);
  if (navigator != null && navigator.canPop()) {
    navigator.pop(result);
  }
}

void _goFallback(BuildContext context, String fallback) {
  if (!context.mounted) return;
  final current = GoRouterState.of(context).uri.path;
  if (current == fallback) return;
  context.go(fallback);
}

void safePop(BuildContext context, [Object? result]) {
  runGuardedNavigation(context, () => _popIfPossible(context, result));
}

void safeGo(BuildContext context, String location) {
  runGuardedNavigation(context, () {
    if (!context.mounted) return;
    context.go(location);
  });
}

/// Opens a bottom-navigation tab without stacking a second Dashboard.
void openBottomNavTab(BuildContext context, String targetPath) {
  runGuardedNavigation(context, () {
    if (!context.mounted) return;
    final current = GoRouterState.of(context).uri.path;
    if (current == targetPath) return;

    if (targetPath == kProfilePath) {
      if (isDashboardRootPath(current)) {
        context.push(kProfilePath);
        return;
      }
      context.go(kProfilePath);
      return;
    }

    if (targetPath == kRoleHomePath) {
      if (isProfileRootPath(current) && context.canPop()) {
        context.pop();
        return;
      }
      if (!isDashboardRootPath(current)) {
        context.go(kRoleHomePath);
      }
    }
  });
}

void smartBack(
  BuildContext context, {
  String fallback = kRoleHomePath,
  Object? result,
}) {
  runGuardedNavigation(context, () {
    if (!context.mounted) return;
    if (context.canPop() || (Navigator.maybeOf(context)?.canPop() ?? false)) {
      _popIfPossible(context, result);
      return;
    }
    final path = GoRouterState.of(context).uri.path;
    if (isProfileSubpagePath(path)) {
      context.go(kProfilePath);
      return;
    }
    if (isProfileRootPath(path)) {
      context.go(kRoleHomePath);
      return;
    }
    _goFallback(context, fallback);
  });
}

Future<void> afterNavigation(
  BuildContext context,
  Future<void> Function() action,
) async {
  if (!context.mounted) return;
  await SchedulerBinding.instance.endOfFrame;
  if (!context.mounted) return;
  await action();
}

Future<void> confirmExitApp(BuildContext context) async {
  if (!context.mounted || _exitDialogOpen) return;
  _exitDialogOpen = true;
  try {
    final shouldExit = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Exit App?'),
        content: const Text('Are you sure you want to exit SkillNexus?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(dialogContext, false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.pop(dialogContext, true),
            child: const Text('Exit'),
          ),
        ],
      ),
    );
    if (shouldExit == true) {
      await SystemNavigator.pop();
    }
  } finally {
    _exitDialogOpen = false;
  }
}

/// Handles system back when the current route cannot pop.
Future<bool> handleRootSystemBack({
  required GoRouter router,
  required GlobalKey<NavigatorState> navigatorKey,
  required bool authenticated,
  required bool mustChangePassword,
}) async {
  if (router.canPop()) return false;

  final path = router.state.uri.path;
  if (isAuthGatePath(path) || !authenticated) return false;
  if (mustChangePassword) {
    return true;
  }

  if (isProfileSubpagePath(path)) {
    router.go(kProfilePath);
    return true;
  }
  if (isProfileRootPath(path) || path.startsWith('$kProfilePath/')) {
    router.go(kRoleHomePath);
    return true;
  }
  if (isDashboardRootPath(path)) {
    final dialogContext = navigatorKey.currentContext;
    if (dialogContext != null && dialogContext.mounted) {
      await confirmExitApp(dialogContext);
    }
    return true;
  }

  router.go(kRoleHomePath);
  return true;
}

class SafeBackScope extends StatelessWidget {
  const SafeBackScope({
    super.key,
    required this.child,
    this.onBack,
    this.fallback = kRoleHomePath,
  });

  final Widget child;
  final VoidCallback? onBack;
  final String fallback;

  @override
  Widget build(BuildContext context) {
    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        handleBack(context);
      },
      child: child,
    );
  }

  void handleBack(BuildContext context) {
    if (!context.mounted) return;
    if (onBack != null) {
      onBack!();
      return;
    }
    smartBack(context, fallback: fallback);
  }
}

/// System-back handling for the shared Dashboard / Profile bottom-nav shell.
class ShellBackScope extends StatelessWidget {
  const ShellBackScope({
    super.key,
    required this.child,
  });

  final Widget child;

  @override
  Widget build(BuildContext context) {
    final path = GoRouterState.of(context).uri.path;
    final canPop = context.canPop();
    final isDashboardRoot = isDashboardRootPath(path);
    final isProfileRoot = isProfileRootPath(path);

    return PopScope(
      canPop: !isDashboardRoot && canPop,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop || !context.mounted) return;
        if (isDashboardRoot) {
          confirmExitApp(context);
          return;
        }
        if (isProfileRoot) {
          smartBack(context, fallback: kRoleHomePath);
          return;
        }
        smartBack(context);
      },
      child: child,
    );
  }
}
