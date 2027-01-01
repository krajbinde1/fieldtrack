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
import '../../../core/storage/multi_account_store.dart';
import '../../../core/storage/session_store.dart';
import '../api/account_switch_api.dart';
import '../api/auth_api.dart';
import '../models/auth_session.dart';
import '../models/multiple_account_status.dart';
import '../repository/auth_repository.dart';

class AuthController extends ChangeNotifier {
  AuthController() {
    final store = SessionStore();
    final client = ApiClient(
      store,
      onUnauthorized: sessionExpired,
      onSessionReplaced: sessionReplaced,
    );
    _store = store;
    _vaultStore = MultiAccountStore();
    _switchApi = AccountSwitchApi(client.dio);
    _authApi = AuthApi(client.dio);
    _repository = AuthRepository(_authApi, store);
    unawaited(initialize());
  }

  late final SessionStore _store;
  late final MultiAccountStore _vaultStore;
  late final AccountSwitchApi _switchApi;
  late final AuthApi _authApi;
  late final AuthRepository _repository;
  AuthSession? session;
  MultiAccountVault vault = const MultiAccountVault();
  MultipleAccountStatus multipleAccounts = const MultipleAccountStatus();
  int sessionEpoch = 0;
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
  bool get hasAdditionalAccount => vault.hasAdditional;
  bool get canShowAccountSwitcher {
    if (!authenticated || !multipleAccounts.enabled) return false;
    if (userRole == UserRole.director) return true;
    return hasAdditionalAccount && vault.primaryUserId != null;
  }

  bool get canAddFinanceAccount =>
      canShowAccountSwitcher &&
      userRole == UserRole.director &&
      multipleAccounts.canAdd &&
      (!hasAdditionalAccount || vault.isExpired(vault.additionalUserId));

  bool isAccountExpired(int userId) => vault.isExpired(userId);

  List<AuthSession> get savedAccountSessions {
    final sessions = <AuthSession>[];
    final primary = vault.primary;
    final additional = vault.additional;
    if (primary != null) sessions.add(primary);
    if (additional != null) sessions.add(additional);
    if (sessions.isEmpty && session != null) sessions.add(session!);
    return sessions;
  }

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
      vault = await _vaultStore.read();
      final preferred = vault.active ?? await _store.read();
      if (preferred != null) {
        await _store.write(preferred);
      }
      final result = await _repository.restore(clearOnAuthFailure: false).timeout(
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

      session = result.session;
      if (session != null) {
        await _rememberActive(session!);
        await revalidateMultipleAccounts();
        unawaited(PushNotificationService.instance.sync());
        PushNotificationService.instance.consumePending();
        ExpenseApprovalAlertController.instance.onAuthenticated();
      } else if (result.connectionError != null &&
          _isAuthRejection(result.connectionError!)) {
        session = preferred;
        await _expireCurrentAccount(result.connectionError!);
      }
      if (result.connectionError != null && session == null) {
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
      await _resetVaultForLogin(session!);
      await revalidateMultipleAccounts();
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

  Future<bool> addFinanceAccount(String loginId, String password) async {
    if (loading || !canAddFinanceAccount) {
      message = hasAdditionalAccount
          ? 'This Finance account is already added.'
          : 'Multiple accounts are not enabled.';
      _notify();
      return false;
    }
    loading = true;
    message = null;
    _notify();
    try {
      await revalidateMultipleAccounts();
      if (!canAddFinanceAccount) {
        message = 'Multiple accounts are not enabled.';
        return false;
      }
      final finance = await _switchApi.addFinanceAccount(loginId, password);
      final alreadySaved = vault.sessions.containsKey(finance.user.id) &&
          !vault.isExpired(finance.user.id);
      if (alreadySaved || finance.user.id == session?.user.id) {
        message = 'This Finance account is already added.';
        return false;
      }
      final sessions = Map<int, AuthSession>.from(vault.sessions)
        ..[finance.user.id] = finance;
      final expired = Set<int>.from(vault.expiredUserIds)..remove(finance.user.id);
      vault = vault.copyWith(
        additionalUserId: finance.user.id,
        sessions: sessions,
        expiredUserIds: expired,
      );
      await _vaultStore.write(vault);
      return true;
    } catch (error) {
      message = error is AuthApiException
          ? error.message
          : _shortConnectionMessage(errorMessage(error));
      return false;
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<bool> switchAccount(int userId) async {
    if (loading || session?.user.id == userId) return false;
    loading = true;
    message = null;
    _notify();
    try {
      await revalidateMultipleAccounts();
      if (!multipleAccounts.enabled) {
        message = 'Account switching is no longer authorized.';
        await _returnToPrimaryDirector();
        return false;
      }
      if (vault.isExpired(userId)) {
        message = 'Sign in to that account again.';
        return false;
      }
      final target = vault.sessionFor(userId);
      if (target == null) {
        message = 'Sign in to that account again.';
        return false;
      }
      await _activateSession(target, recordSwitch: true);
      return true;
    } catch (error) {
      message = error is AuthApiException
          ? error.message
          : _shortConnectionMessage(errorMessage(error));
      if (error is AuthApiException &&
          error.message.toLowerCase().contains('session expired')) {
        await _expireAccount(userId);
      }
      return false;
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<bool> reauthenticateAccount(int userId, String password) async {
    final saved = vault.sessionFor(userId);
    if (saved == null || loading) return false;
    loading = true;
    message = null;
    _notify();
    try {
      final fresh = await _authApi.login(saved.user.loginId, password);
      if (fresh.user.id != userId) {
        message = 'Those credentials do not match the selected account.';
        return false;
      }
      final sessions = Map<int, AuthSession>.from(vault.sessions)
        ..[fresh.user.id] = fresh;
      final expired = Set<int>.from(vault.expiredUserIds)..remove(fresh.user.id);
      vault = vault.copyWith(sessions: sessions, expiredUserIds: expired);
      await _vaultStore.write(vault);
      if (session?.user.id == userId || session == null) {
        await _activateSession(fresh, recordSwitch: false);
      }
      return true;
    } catch (error) {
      message = error is AuthApiException
          ? error.message
          : _shortConnectionMessage(errorMessage(error));
      return false;
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<void> removeAdditionalAccount() async {
    if (loading || !hasAdditionalAccount) return;
    loading = true;
    _notify();
    try {
      try {
        await _switchApi.removeAdditional();
      } catch (_) {}
      await _dropAdditional(returnToPrimary: true);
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
      await _rememberActive(session!);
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
      await _rememberActive(session!);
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
      await _rememberActive(session!);
      await _evictProfilePhoto(previousUrl);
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
      await _forgetCurrentAndFallback();
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<void> logoutAll() async {
    if (loading) return;
    loading = true;
    _notify();
    try {
      await PushNotificationService.instance.unregister();
      try {
        await _switchApi.logoutAll();
      } catch (_) {
        await _repository.logout();
      }
      session = null;
      vault = const MultiAccountVault();
      multipleAccounts = const MultipleAccountStatus();
      await _store.clear();
      await _vaultStore.clear();
      ExpenseApprovalAlertController.instance.onLoggedOut();
    } finally {
      loading = false;
      _notify();
    }
  }

  Future<void> revalidateMultipleAccounts() async {
    if (session == null) {
      multipleAccounts = const MultipleAccountStatus();
      return;
    }
    try {
      multipleAccounts = await _switchApi.status();
    } catch (_) {
      return;
    }
    if (!multipleAccounts.enabled && hasAdditionalAccount) {
      await _dropAdditional(returnToPrimary: true);
      message = 'Multiple-account access was revoked. Returned to the Director account.';
    }
    _notify();
  }

  void sessionExpired() {
    if (!authenticated) return;
    unawaited(_expireCurrentAccount(
      const AuthApiException('Session expired. Please login again.'),
    ));
  }

  void sessionReplaced() {
    unawaited(_expireCurrentAccount(
      const AuthApiException(
        SessionReplacedException.userMessage,
        code: SessionReplacedException.code,
      ),
    ));
  }

  void clearMessage() {
    if (message == null) return;
    message = null;
    _notify();
  }

  Future<void> _activateSession(
    AuthSession target, {
    required bool recordSwitch,
  }) async {
    ExpenseApprovalAlertController.instance.onLoggedOut();
    await PushNotificationService.instance.unregister();
    await _store.write(target);
    sessionEpoch++;
    try {
      final fresh = await _authApi.me(target.token);
      session = fresh;
      await _rememberActive(fresh);
      if (recordSwitch) {
        await _switchApi.recordSwitch(fresh.user.id);
      }
    } on AuthApiException catch (error) {
      if (_isAuthRejection(error)) {
        await _expireAccount(target.user.id);
        rethrow;
      }
      session = target;
    }
    unawaited(PushNotificationService.instance.sync());
    PushNotificationService.instance.consumePending();
    ExpenseApprovalAlertController.instance.onAuthenticated();
  }

  Future<void> _rememberActive(AuthSession current) async {
    session = current;
    final sessions = Map<int, AuthSession>.from(vault.sessions)
      ..[current.user.id] = current;
    final expired = Set<int>.from(vault.expiredUserIds)..remove(current.user.id);
    final isDirector = current.user.role == UserRole.director.value;
    vault = vault.copyWith(
      primaryUserId: isDirector ? current.user.id : vault.primaryUserId,
      additionalUserId: isDirector
          ? vault.additionalUserId
          : (vault.primaryUserId == null ? null : current.user.id),
      activeUserId: current.user.id,
      sessions: sessions,
      expiredUserIds: expired,
    );
    if (isDirector && vault.primaryUserId == null) {
      vault = vault.copyWith(primaryUserId: current.user.id);
    }
    await _store.write(current);
    await _vaultStore.write(vault);
  }

  Future<void> _resetVaultForLogin(AuthSession current) async {
    vault = MultiAccountVault(
      primaryUserId:
          current.user.role == UserRole.director.value ? current.user.id : null,
      activeUserId: current.user.id,
      sessions: {current.user.id: current},
    );
    await _vaultStore.write(vault);
  }

  Future<void> _dropAdditional({required bool returnToPrimary}) async {
    final additionalId = vault.additionalUserId;
    final sessions = Map<int, AuthSession>.from(vault.sessions);
    if (additionalId != null) sessions.remove(additionalId);
    vault = vault.copyWith(
      sessions: sessions,
      clearAdditional: true,
      activeUserId: vault.primaryUserId,
    );
    await _vaultStore.write(vault);
    if (returnToPrimary) {
      await _returnToPrimaryDirector();
    }
  }

  Future<void> _returnToPrimaryDirector() async {
    final primary = vault.primary;
    if (primary == null) {
      session = null;
      await _store.clear();
      ExpenseApprovalAlertController.instance.onLoggedOut();
      return;
    }
    await _activateSession(primary, recordSwitch: false);
  }

  Future<void> _forgetCurrentAndFallback() async {
    final currentId = session?.user.id;
    final sessions = Map<int, AuthSession>.from(vault.sessions);
    if (currentId != null) sessions.remove(currentId);
    final fallbackId = currentId == vault.additionalUserId
        ? vault.primaryUserId
        : vault.additionalUserId;
    vault = MultiAccountVault(
      primaryUserId:
          vault.primaryUserId == currentId ? null : vault.primaryUserId,
      additionalUserId:
          vault.additionalUserId == currentId ? null : vault.additionalUserId,
      activeUserId: fallbackId,
      sessions: sessions,
    );
    await _vaultStore.write(vault);
    final fallback = vault.sessionFor(fallbackId);
    if (fallback != null) {
      await _activateSession(fallback, recordSwitch: false);
      return;
    }
    session = null;
    multipleAccounts = const MultipleAccountStatus();
    await _store.clear();
    await _vaultStore.clear();
    ExpenseApprovalAlertController.instance.onLoggedOut();
  }

  Future<void> _expireCurrentAccount(AuthApiException error) async {
    final currentId = session?.user.id;
    if (currentId == null) {
      session = null;
      await _store.clear();
      _notify();
      return;
    }
    await _expireAccount(currentId);
    message = error.isSessionReplaced
        ? SessionReplacedException.userMessage
        : (session == null
            ? 'Session expired. Please login again.'
            : 'This account session expired. Switched to the other saved account.');
    loading = false;
    _notify();
  }

  Future<void> _expireAccount(int userId) async {
    final expired = Set<int>.from(vault.expiredUserIds)..add(userId);
    vault = vault.copyWith(expiredUserIds: expired);
    await _vaultStore.write(vault);
    if (session?.user.id != userId) return;
    final fallbackId = vault.additionalUserId == userId
        ? vault.primaryUserId
        : vault.additionalUserId;
    final fallback = vault.sessionFor(fallbackId);
    if (fallback != null && !vault.isExpired(fallbackId)) {
      await _activateSession(fallback, recordSwitch: false);
      return;
    }
    session = null;
    await _store.clear();
    ExpenseApprovalAlertController.instance.onLoggedOut();
  }

  Future<void> _evictProfilePhoto(String? url) async {
    final value = url?.trim();
    if (value == null || value.isEmpty) return;
    await CachedNetworkImage.evictFromCache(value);
    await NetworkImage(value).evict();
  }

  bool _isAuthRejection(AuthApiException error) {
    if (error.isSessionReplaced) return true;
    final lower = error.message.toLowerCase();
    return lower.contains('session expired') ||
        lower.contains('employee account is inactive') ||
        lower.contains('unauthenticated') ||
        lower.contains('unauthorized');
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
