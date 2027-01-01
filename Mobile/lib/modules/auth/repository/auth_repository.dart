import 'dart:async';

import 'package:flutter/foundation.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/storage/session_store.dart';
import '../api/auth_api.dart';
import '../models/auth_session.dart';

class AuthRepository {
  const AuthRepository(this.api, this.store);
  final AuthApi api;
  final SessionStore store;

  static const restoreTimeout = Duration(seconds: 10);
  /// Login must outlive Dio connect/receive timeouts so we do not mask a
  /// successful API response as a credentials/connection failure.
  static const loginTimeout = Duration(seconds: 30);

  /// Restores a session from secure storage and validates it with `/me`.
  ///
  /// On connection failure, returns the cached session (if any) and attaches
  /// [AuthApiException] via [restoreConnectionError] so the UI can show
  /// "Unable to connect to server" without freezing.
  Future<AuthRestoreResult> restore({bool clearOnAuthFailure = true}) async {
    final stored = await store.read();
    if (stored == null) {
      return const AuthRestoreResult(session: null);
    }

    try {
      final fresh = await api.me(stored.token).timeout(restoreTimeout);
      await store.write(fresh);
      return AuthRestoreResult(session: fresh);
    } on TimeoutException {
      return AuthRestoreResult(
        session: stored,
        connectionError: AuthApiException(connectionFailureMessage()),
      );
    } on AuthApiException catch (error) {
      if (_isConnectionMessage(error.message)) {
        return AuthRestoreResult(session: stored, connectionError: error);
      }
      if (_isAuthRejection(error)) {
        if (clearOnAuthFailure) {
          await store.clear();
        }
        return AuthRestoreResult(
          session: null,
          connectionError: error.isSessionReplaced
              ? const AuthApiException(
                  SessionReplacedException.userMessage,
                  code: SessionReplacedException.code,
                )
              : error,
        );
      }
      return AuthRestoreResult(session: stored, connectionError: error);
    } catch (_) {
      return AuthRestoreResult(
        session: stored,
        connectionError: AuthApiException(connectionFailureMessage()),
      );
    }
  }

  Future<AuthSession> login(String loginId, String password) async {
    try {
      final session = await api.login(loginId, password).timeout(loginTimeout);
      await store.write(session);
      debugPrint('AuthRepository.login session save completed');
      return session;
    } on TimeoutException {
      debugPrint('AuthRepository.login timed out after ${loginTimeout.inSeconds}s');
      throw AuthApiException(connectionFailureMessage());
    }
  }

  Future<AuthSession> changePassword(
    AuthSession session,
    String currentPassword,
    String password,
  ) async {
    final user = await api.changePassword(
      currentPassword: currentPassword,
      password: password,
    );
    final merged = user.copyWith(
      permissions: user.permissions.isEmpty ? session.user.permissions : user.permissions,
      profilePhotoUrl: user.profilePhotoUrl ?? session.user.profilePhotoUrl,
      canViewProductionCosts:
          user.canViewProductionCosts || session.user.canViewProductionCosts,
    );
    final updated = session.copyWith(user: merged);
    await store.write(updated);
    return updated;
  }

  Future<AuthSession> updateProfilePhoto(
    AuthSession session,
    String filePath, {
    void Function(int sent, int total)? onProgress,
  }) async {
    final payload = await api.uploadProfilePhoto(
      filePath,
      onProgress: onProgress,
    );
    return _storePhoto(session, payload);
  }

  Future<AuthSession> removeProfilePhoto(AuthSession session) async {
    final payload = await api.removeProfilePhoto();
    return _storePhoto(session, payload);
  }

  Future<AuthSession> refreshProfilePhoto(AuthSession session) async {
    final payload = await api.fetchProfilePhoto();
    return _storePhoto(session, payload);
  }

  Future<AuthSession> _storePhoto(
    AuthSession session,
    ProfilePhotoPayload payload,
  ) async {
    final user = payload.user == null
        ? session.user
        : payload.user!.copyWith(
            permissions: payload.user!.permissions.isEmpty
                ? session.user.permissions
                : payload.user!.permissions,
            canViewProductionCosts: payload.user!.canViewProductionCosts ||
                session.user.canViewProductionCosts,
          );
    final employee = payload.employee ?? session.employee;
    final updated = session.applyProfilePhoto(
      user: user,
      employee: employee,
      profilePhotoUrl: payload.profilePhotoUrl,
    );
    await store.write(updated);
    return updated;
  }

  Future<String> requestAccountDeletion() => api.requestAccountDeletion();

  Future<void> logout() async {
    try {
      await api.logout().timeout(restoreTimeout);
    } finally {
      await store.clear();
    }
  }

  bool _isConnectionMessage(String message) => isConnectionFailureMessage(message);

  bool _isAuthRejection(AuthApiException error) {
    if (error.isSessionReplaced) return true;
    final lower = error.message.toLowerCase();
    return lower.contains('session expired') ||
        lower.contains('employee account is inactive') ||
        lower.contains('unauthenticated') ||
        lower.contains('unauthorized');
  }
}

class AuthRestoreResult {
  const AuthRestoreResult({required this.session, this.connectionError});

  final AuthSession? session;
  final AuthApiException? connectionError;
}
