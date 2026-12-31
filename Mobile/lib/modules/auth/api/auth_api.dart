import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/storage/device_id_store.dart';
import '../../../core/api/api_config.dart';
import '../models/auth_session.dart';

class AuthApiException implements Exception {
  const AuthApiException(this.message, {this.code});
  final String message;
  final String? code;

  bool get isSessionReplaced =>
      code == SessionReplacedException.code ||
      message.toLowerCase().contains('signed in on another device');

  @override
  String toString() => message;
}

class AuthApi {
  const AuthApi(this._dio);
  final Dio _dio;

  Future<AuthSession> login(String loginId, String password) async {
    try {
      final identity = await DeviceIdStore().identity();
      final response = await _dio.post(
        '/login',
        data: {
          'login_id': loginId,
          'password': password,
          ...identity.loginFields,
        },
        options: Options(
          headers: identity.headers,
        ),
      );
      debugPrint('AuthApi.login HTTP status=${response.statusCode}');
      final data = response.data;
      if (data is! Map) {
        throw const AuthApiException('Unexpected login response format.');
      }
      final session = AuthSession.fromJson(Map<String, dynamic>.from(data));
      debugPrint(
        'AuthApi.login AuthSession parsed OK '
        '(userId=${session.user.id}, role=${session.user.role}, '
        'tokenLen=${session.token.length})',
      );
      return session;
    } on DioException catch (error) {
      debugPrint(
        'AuthApi.login DioException status=${error.response?.statusCode} '
        'type=${error.type}',
      );
      throw _exception(error);
    }
  }

  Future<AuthSession> me(String token) async {
    try {
      final response = await _dio.get('/me').timeout(const Duration(seconds: 10));
      final body = Map<String, dynamic>.from(response.data);
      return AuthSession.fromJson({...body, 'token': token});
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<AuthUser> changePassword({
    required String currentPassword,
    required String password,
  }) async {
    try {
      final response = await _dio.post(
        '/change-password',
        data: {
          'current_password': currentPassword,
          'password': password,
          'password_confirmation': password,
        },
      );
      return AuthUser.fromJson(
        Map<String, dynamic>.from(response.data['user'] as Map),
      );
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<ProfilePhotoPayload> uploadProfilePhoto(
    String filePath, {
    void Function(int sent, int total)? onProgress,
  }) async {
    try {
      final formData = FormData.fromMap({
        'photo': await MultipartFile.fromFile(
          filePath,
          filename: File(filePath).uri.pathSegments.last,
        ),
      });
      final response = await _dio.post(
        '/profile-photo',
        data: formData,
        onSendProgress: onProgress,
      );
      return ProfilePhotoPayload.fromJson(response.data);
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<ProfilePhotoPayload> fetchProfilePhoto() async {
    try {
      final response = await _dio.get('/profile-photo');
      return ProfilePhotoPayload.fromJson(response.data);
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<ProfilePhotoPayload> removeProfilePhoto() async {
    try {
      final response = await _dio.delete('/profile-photo');
      return ProfilePhotoPayload.fromJson(response.data);
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<String> requestAccountDeletion() async {
    try {
      final response = await _dio.post('/account-deletion-requests');
      final body = response.data;
      final message = body is Map ? body['message']?.toString() : null;
      return (message != null && message.trim().isNotEmpty)
          ? message.trim()
          : 'Account deletion request submitted.';
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<void> logout() async {
    try {
      await _dio.post('/logout');
    } on DioException catch (error) {
      if (error.response?.statusCode != 401) throw _exception(error);
    }
  }

  AuthApiException _exception(DioException error) {
    final body = error.response?.data;
    final message = body is Map ? body['message']?.toString() : null;
    final code = body is Map ? body['code']?.toString() : null;
    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.sendTimeout ||
        error.type == DioExceptionType.receiveTimeout) {
      return AuthApiException(connectionFailureMessage());
    }
    if (isConnectionFailure(error)) {
      return AuthApiException(connectionFailureMessage());
    }
    if (error.response?.statusCode == 401 &&
        (code == SessionReplacedException.code ||
            isSessionReplacedResponse(body))) {
      return const AuthApiException(
        SessionReplacedException.userMessage,
        code: SessionReplacedException.code,
      );
    }
    if (error.response?.statusCode == 401) {
      return const AuthApiException('Session expired. Please login again.');
    }
    if (error.response?.statusCode == 403) {
      if (isEmployeeInactiveResponse(body)) {
        return const AuthApiException('Employee account is inactive');
      }
      final fallback = (message != null && message.trim().isNotEmpty)
          ? message.trim()
          : 'You do not have permission to perform this action.';
      return AuthApiException(fallback, code: code);
    }
    if (error.response?.statusCode == 422) {
      final trimmed = message?.trim();
      if (trimmed != null && trimmed.isNotEmpty) {
        return AuthApiException(trimmed, code: code);
      }
      return const AuthApiException('Invalid mobile number or password');
    }
    return AuthApiException(message ?? connectionFailureMessage(), code: code);
  }
}

class ProfilePhotoPayload {
  const ProfilePhotoPayload({
    required this.profilePhotoUrl,
    this.user,
    this.employee,
    this.message,
  });

  final String? profilePhotoUrl;
  final AuthUser? user;
  final EmployeeProfile? employee;
  final String? message;

  factory ProfilePhotoPayload.fromJson(Object? raw) {
    if (raw is! Map) {
      throw const AuthApiException('Unexpected profile photo response.');
    }
    final body = Map<String, dynamic>.from(raw);
    final userRaw = body['user'];
    final employeeRaw = body['employee'];
    final url = body['profile_photo_url']?.toString() ??
        (userRaw is Map ? userRaw['profile_photo_url']?.toString() : null) ??
        (employeeRaw is Map ? employeeRaw['profile_photo_url']?.toString() : null);

    return ProfilePhotoPayload(
      profilePhotoUrl: ApiConfig.migrateLegacyUrl(
        (url == null || url.trim().isEmpty) ? null : url.trim(),
      ),
      user: userRaw is Map
          ? AuthUser.fromJson(Map<String, dynamic>.from(userRaw))
          : null,
      employee: employeeRaw is Map
          ? EmployeeProfile.fromJson(Map<String, dynamic>.from(employeeRaw))
          : null,
      message: body['message']?.toString(),
    );
  }
}
