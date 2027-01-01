import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'core/api/api_config.dart';
import 'core/brand/brand.dart';
import 'core/design/app_theme.dart';
import 'core/design/material_icon_retention.dart';
import 'core/navigation/navigation_guard.dart';
import 'core/routing/app_router.dart';
import 'core/updates/app_update_controller.dart';
import 'modules/attendance/route_tracking/route_tracking_config.dart';
import 'modules/attendance/route_tracking/route_tracking_lifecycle.dart';
import 'modules/attendance/route_tracking/route_tracking_log.dart';
import 'modules/attendance/route_tracking/route_tracking_service.dart';
import 'core/push/expense_approval_alert_controller.dart';
import 'core/push/push_notification_service.dart';
import 'core/routing/route_permissions.dart';
import 'modules/expenses/widgets/expense_approval_alert_overlay.dart';
import 'modules/auth/providers/auth_controller.dart';

final authController = AuthController();
final appUpdateController = AppUpdateController();
final rootNavigatorKey = GlobalKey<NavigatorState>();

final appRouter = createRouter(
  authController,
  appUpdateController,
  navigatorKey: rootNavigatorKey,
);

void main() {
  runZonedGuarded(() async {
    WidgetsFlutterBinding.ensureInitialized();
    // ignore: unnecessary_statements
    retainMaterialIconGlyphs();

    if (kDebugMode) {
      debugPrint('API base URL: ${ApiConfig.baseUrl}');
    }

    ExpenseApprovalAlertController.instance.bind(
      isAuthenticated: () => authController.authenticated,
      canOpenRoute: (path) =>
          RoutePermissions.canAccessPath(path, authController.userRole),
      navigate: (route) => appRouter.push(route),
    );
    unawaited(_startFirebase());
    unawaited(_safeStartupHousekeeping());
    runApp(const ProviderScope(child: SkillNexusApp()));
  }, (error, stack) {
    debugPrint('Uncaught startup/runtime error: $error\n$stack');
    routeTrackingLog('Uncaught error: $error');
  });
}

Future<void> _startFirebase() async {
  if (kIsWeb || !Platform.isAndroid) return;
  if (kDebugMode &&
      (ApiConfig.usesDevelopmentApi || ApiConfig.isUsbDebugBuild)) {
    debugPrint('Skipping Firebase for USB / local development builds.');
    return;
  }
  try {
    await Firebase.initializeApp().timeout(const Duration(seconds: 8));
    FirebaseMessaging.onBackgroundMessage(firebaseMessagingBackgroundHandler);
    PushNotificationService.instance.onOpenRoute = (route) {
      if (!authController.authenticated) {
        PushNotificationService.instance.pendingRoute = route;
        return;
      }
      final path = route.split('?').first;
      if (!RoutePermissions.canAccessPath(path, authController.userRole)) {
        return;
      }
      appRouter.push(route);
    };
    await PushNotificationService.instance.start().timeout(
      const Duration(seconds: 8),
    );
  } catch (_) {
    debugPrint('Firebase initialization failed.');
  }
}

Future<void> _safeStartupHousekeeping() async {
  try {
    if (!routeTrackingRuntimeEnabled) {
      await RouteTrackingService.instance
          .disableRuntimeCleanup()
          .timeout(const Duration(seconds: 5));
    }
  } catch (error, stackTrace) {
    debugPrint('Startup housekeeping failed: $error\n$stackTrace');
  }
}

class SkillNexusApp extends StatefulWidget {
  const SkillNexusApp({super.key});

  @override
  State<SkillNexusApp> createState() => _SkillNexusAppState();
}

class _SkillNexusAppState extends State<SkillNexusApp>
    with WidgetsBindingObserver {
  bool _returnedFromBackground = false;
  bool _wasAuthenticated = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _wasAuthenticated = authController.authenticated;
    authController.addListener(_onAuthChanged);
  }

  @override
  void dispose() {
    authController.removeListener(_onAuthChanged);
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  void _onAuthChanged() {
    final isAuth = authController.authenticated;
    if (isAuth && !_wasAuthenticated) {
      unawaited(appUpdateController.checkAfterLogin());
    }
    _wasAuthenticated = isAuth;
  }

  @override
  Future<bool> didPopRoute() {
    return handleRootSystemBack(
      router: appRouter,
      navigatorKey: rootNavigatorKey,
      authenticated: authController.authenticated,
      mustChangePassword: authController.mustChangePassword,
    );
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused ||
        state == AppLifecycleState.hidden) {
      _returnedFromBackground = true;
      return;
    }
    if (state != AppLifecycleState.resumed || !_returnedFromBackground) {
      return;
    }
    _returnedFromBackground = false;
    unawaited(appUpdateController.checkOnForegroundResume());
    ExpenseApprovalAlertController.instance.onAppResumed();
    unawaited(authController.revalidateMultipleAccounts());
  }

  @override
  Widget build(BuildContext context) => RouteTrackingLifecycle(
        child: MaterialApp.router(
          title: Brand.appName,
          debugShowCheckedModeBanner: false,
          themeMode: ThemeMode.light,
          routerConfig: appRouter,
          theme: AppTheme.light(),
          darkTheme: AppTheme.light(),
          builder: (context, child) => Stack(
            children: [
              const MaterialIconRetention(),
              ?child,
              const Positioned.fill(child: ExpenseApprovalAlertOverlay()),
            ],
          ),
        ),
      );
}
