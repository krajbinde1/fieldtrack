import 'dart:async';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/painting.dart';
import 'package:flutter/scheduler.dart';
import '../../../core/api/api_errors.dart';
import '../../../core/api/api_client.dart';
import '../../../core/push/expense_approval_alert_controller.dart';
import '../../../core/push/push_notification_service.dart';
import '../../../core/auth/permission_service.dart';
import '../../../core/auth/user_role.dart';
import '../../../core/storage/session_store.dart';
import '../api/auth_api.dart';
import '../models/auth_session.dart';
import '../repository/auth_repository.dart';

class AuthController extends ChangeNotifier {
  AuthController() {
    final store = SessionStore();
    final client = ApiClient(
      store,
      onUnauthorized: sessionExpired,
      onSessionReplaced: sessionReplaced,
    );
    _repository = AuthRepository(AuthApi(client.dio), store);
    unawaited(initialize());
  }

  late final AuthRepository _repository;
  AuthSession? session;
  bool initializing = true;
  bool loading = false;
  bool photoBusy = false;
  bool needsStartupRetry = false;
  double? photoProgress;
  String? message;

  bool get authenticated => session != null;
  bool get mustChangePassword => session?.user.mustChangePassword == true;
  UserRole get userRole =>
      UserRole.fromValue(session?.user.role ?? UserRole.employee.value);
  PermissionService get permissions => PermissionService(
    session?.user.permissions ?? const [],
    userRole,
  );
  bool get canAccessEmployeeWorkflow => userRole.canAccessEmployeeWorkflow();

  /// Defers listener notification when called during build/layout to avoid
  /// GoRouter/inherited-widget teardown races (`_dependents.isEmpty`).
  void _notify() {
    if (!hasListeners) return;

    final phase = SchedulerBinding.instance.schedulerPhase;
    if (phase == SchedulerPhase.idle ||
        phase == SchedulerPhase.postFrameCallbacks) {
      notifyListeners();
      return;
    }

    SchedulerBinding.instance.addPostFrameCallback((_) {
      if (hasListeners) notifyListeners();
    });
  }

  Future<void> initialize() async {
    initializing = true;
    needsStartupRetry = false;
    message = null;
    _notify();
    try {
      final result = await _repository.restore().timeout(
        const Duration(seconds: 12),
        onTimeout: () async {
          AuthSession? cached;
          try {
            cached = await SessionStore().read().timeout(
              const Duration(seconds: 3),
            );
          } catch (_) {
            cached = null;
          }
          return AuthRestoreResult(
            session: cached,
            connectionError: AuthApiException(connectionFailureMessage()),
          );
        },
      );

      // Prefer cached/validated session so cold start always reaches a screen.
      session = result.session;
      if (session != null) {
        unawaited(PushNotificationService.instance.sync());
        PushNotificationService.instance.consumePending();
        ExpenseApprovalAlertController.instance.onAuthenticated();
      }
      if (result.connectionError != null) {
        if (result.connectionError!.isSessionReplaced) {
          message = SessionReplacedException.userMessage;
        } else {
          message = _shortConnectionMessage(result.connectionError!.message);
          needsStartupRetry = session == null;
        }
      }
    } catch (error) {
      debugPrint('Auth initialize failed: $error');
      try {
        session = await SessionStore().read().timeout(const Duration(seconds: 3));
      } catch (_) {
        session = null;
      }
      message = connectionFailureMessage();
      needsStartupRetry = session == null;
    } finally {
      initializing = false;
      _notify();
    }
  }

  Future<void> retryStartup() => initialize();

  Future<bool> login(String loginId, String password) async {
    if (loading) return false;

    loading = true;
    message = null;
    _notify();
    try {
      session = await _repository.login(loginId, password);
      needsStartupRetry = false;
      debugPrint(
        'AuthController.login success '
        '(authenticated=$authenticated, role=${session?.user.role})',
      );
      unawaited(PushNotificationService.instance.sync());
      PushNotificationService.instance.consumePending();
      ExpenseApprovalAlertController.instance.onAuthenticated();
      return true;
    } catch (error, stackTrace) {
      debugPrint('AuthController.login failed: $error');
      debugPrintStack(stackTrace: stackTrace, label: 'AuthController.login');
      final raw = error is AuthApiException
          ? error.message
          : errorMessage(error);
      message = _friendlyLoginMessage(raw);
      return false;
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<bool> changePassword(String currentPassword, String password) async {
    final current = session;
    if (current == null || loading) return false;

    loading = true;
    message = null;
    _notify();
    try {
      session = await _repository.changePassword(
        current,
        currentPassword,
        password,
      );
      return true;
    } catch (error) {
      message = error is AuthApiException
          ? _shortConnectionMessage(error.message)
          : _shortConnectionMessage(errorMessage(error));
      return false;
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<bool> updateProfilePhoto(String filePath) async {
    final current = session;
    if (current == null || loading || photoBusy) return false;

    photoBusy = true;
    photoProgress = 0;
    message = null;
    _notify();
    try {
      final previousUrl = current.profilePhotoUrl;
      session = await _repository.updateProfilePhoto(
        current,
        filePath,
        onProgress: (sent, total) {
          if (total <= 0) return;
          photoProgress = sent / total;
          _notify();
        },
      );
      await _evictProfilePhoto(previousUrl);
      photoProgress = 1;
      return true;
    } catch (error) {
      message = error is AuthApiException
          ? _shortConnectionMessage(error.message)
          : _shortConnectionMessage(errorMessage(error));
      return false;
    } finally {
      photoBusy = false;
      photoProgress = null;
      _notify();
    }
  }

  Future<bool> removeProfilePhoto() async {
    final current = session;
    if (current == null || loading || photoBusy) return false;

    photoBusy = true;
    photoProgress = null;
    message = null;
    _notify();
    try {
      final previousUrl = current.profilePhotoUrl;
      session = await _repository.removeProfilePhoto(current);
      await _evictProfilePhoto(previousUrl);
      return true;
    } catch (error) {
      message = error is AuthApiException
          ? _shortConnectionMessage(error.message)
          : _shortConnectionMessage(errorMessage(error));
      return false;
    } finally {
      photoBusy = false;
      _notify();
    }
  }

  Future<String> requestAccountDeletion() {
    return _repository.requestAccountDeletion();
  }

  Future<void> logout() async {
    if (loading) return;

    loading = true;
    _notify();
    try {
      await PushNotificationService.instance.unregister();
      await _repository.logout();
    } finally {
      session = null;
      ExpenseApprovalAlertController.instance.onLoggedOut();
      loading = false;
      _notify();
    }
  }

  void sessionExpired() {
    if (!authenticated) return;

    session = null;
    ExpenseApprovalAlertController.instance.onLoggedOut();
    loading = false;
    message = 'Session expired. Please login again.';
    _notify();
  }

  void sessionReplaced() {
    session = null;
    ExpenseApprovalAlertController.instance.onLoggedOut();
    loading = false;
    message = SessionReplacedException.userMessage;
    _notify();
  }

  void clearMessage() {
    if (message == null) return;
    message = null;
    _notify();
  }

  Future<void> _evictProfilePhoto(String? url) async {
    final value = url?.trim();
    if (value == null || value.isEmpty) return;
    await CachedNetworkImage.evictFromCache(value);
    await NetworkImage(value).evict();
  }

  String _shortConnectionMessage(String raw) {
    if (isConnectionFailureMessage(raw)) {
      return connectionFailureMessage();
    }
    return raw;
  }

  /// User-facing login failure copy (never expose raw server/API text).
  String _friendlyLoginMessage(String raw) {
    final shortened = _shortConnectionMessage(raw);
    final lower = shortened.toLowerCase();
    if (lower.contains('session expired')) return shortened;
    if (lower.contains('signed in on another device')) return shortened;
    if (lower.contains('registered on another device')) return shortened;
    return 'Unable to login. Please check your credentials or connection.';
  }
}

class LoginValidators {
  static String? loginId(String? value) {
    if (value == null || value.trim().isEmpty) {
      return 'Login ID is required.';
    }
    if (value.trim().length > 32) {
      return 'Login ID must be 32 characters or fewer.';
    }
    return null;
  }

  static String? password(String? value) =>
      value == null || value.isEmpty ? 'Password is required.' : null;
}
