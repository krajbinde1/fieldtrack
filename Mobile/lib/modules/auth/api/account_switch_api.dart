import 'package:dio/dio.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/storage/device_id_store.dart';
import '../models/auth_session.dart';
import '../models/multiple_account_status.dart';
import 'auth_api.dart';

class AccountSwitchApi {
  const AccountSwitchApi(this._dio);
  final Dio _dio;

  Future<MultipleAccountStatus> status() async {
    try {
      final response = await _dio.get('/account-switch');
      final body = response.data;
      final data = body is Map ? body['data'] : null;
      return MultipleAccountStatus.fromJson(data);
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<AuthSession> addFinanceAccount(String loginId, String password) async {
    try {
      final identity = await DeviceIdStore().identity();
      final response = await _dio.post(
        '/account-switch/add',
        data: {
          'login_id': loginId,
          'password': password,
          ...identity.loginFields,
        },
        options: Options(headers: identity.headers),
      );
      final data = response.data;
      if (data is! Map) {
        throw const AuthApiException('Unexpected account response format.');
      }
      return AuthSession.fromJson(Map<String, dynamic>.from(data));
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<void> recordSwitch(int userId) async {
    try {
      await _dio.post('/account-switch/select', data: {'user_id': userId});
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<void> removeAdditional() async {
    try {
      await _dio.post('/account-switch/remove');
    } on DioException catch (error) {
      throw _exception(error);
    }
  }

  Future<void> logoutAll() async {
    try {
      await _dio.post('/account-switch/logout-all');
    } on DioException catch (error) {
      if (error.response?.statusCode != 401) throw _exception(error);
    }
  }

  AuthApiException _exception(DioException error) {
    final body = error.response?.data;
    final message = body is Map ? body['message']?.toString() : null;
    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.sendTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        isConnectionFailure(error)) {
      return AuthApiException(connectionFailureMessage());
    }
    if (error.response?.statusCode == 401) {
      return const AuthApiException('Session expired. Please login again.');
    }
    if (error.response?.statusCode == 422) {
      final errors = body is Map ? body['errors'] : null;
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) {
          return AuthApiException('${first.first}');
        }
      }
    }
    if (message != null && message.trim().isNotEmpty) {
      return AuthApiException(message.trim());
    }
    return const AuthApiException(
      'Unable to update accounts. Please try again.',
    );
  }
}
