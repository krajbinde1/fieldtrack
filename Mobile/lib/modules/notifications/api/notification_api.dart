import 'dart:async';

import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/api/api_dio.dart';
import '../../../core/push/expense_approval_alert_controller.dart';
import '../../../core/storage/device_id_store.dart';

class NotificationApiException implements Exception {
  NotificationApiException(this.message);

  final String message;

  @override
  String toString() => message;
}

class NotificationApi {
  NotificationApi(this._dio);

  final Dio _dio;

  static Future<NotificationApi> create() async {
    final prefs = await SharedPreferences.getInstance().timeout(
      const Duration(seconds: 4),
    );
    final dio = ApiDio.create(logTag: 'Notifications API');
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token =
              prefs.getString('login_token') ?? prefs.getString('token') ?? '';
          if (token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          try {
            options.headers.addAll((await DeviceIdStore().identity()).headers);
          } catch (_) {}
          handler.next(options);
        },
      ),
    );
    return NotificationApi(dio);
  }

  Future<({int unread, List<Map<String, dynamic>> items})> list({
    bool unreadOnly = false,
  }) {
    return _call(() async {
      final response = await _dio.get(
        '/notifications',
        queryParameters: unreadOnly ? {'unread': '1'} : null,
      ).timeout(const Duration(seconds: 12));
      final body = response.data;
      final rows = body is Map ? body['data'] : null;
      return (
        unread: int.tryParse('${body is Map ? body['unread_count'] : 0}') ?? 0,
        items: (rows as List? ?? const [])
            .whereType<Map>()
            .map((item) => Map<String, dynamic>.from(item))
            .toList(),
      );
    });
  }

  Future<int> markRead(int id) async {
    final response = await _dio.post('/notifications/$id/read');
    return _unreadFrom(response.data);
  }

  Future<int> markAllRead() async {
    final response = await _dio.post('/notifications/read-all');
    return _unreadFrom(response.data);
  }

  Future<int> dismiss(int id) async {
    final response = await _dio.post('/notifications/$id/dismiss');
    return _unreadFrom(response.data);
  }

  Future<int> dismissAll() async {
    final response = await _dio.post('/notifications/dismiss-all');
    return _unreadFrom(response.data);
  }

  Future<({bool eligible, ExpenseApprovalAlertData? data})> expenseApprovalAlert(
    int id,
  ) {
    return _call(() async {
      final response = await _dio
          .get('/notifications/$id/expense-approval-alert')
          .timeout(const Duration(seconds: 12));
      final body = response.data;
      if (body is! Map) {
        return (eligible: false, data: null);
      }
      final eligible = body['eligible'] == true;
      final raw = body['data'];
      if (!eligible || raw is! Map) {
        return (eligible: eligible, data: null);
      }
      return (
        eligible: true,
        data: ExpenseApprovalAlertData.fromJson(
          Map<String, dynamic>.from(raw),
        ),
      );
    });
  }

  int _unreadFrom(dynamic body) {
    if (body is Map) {
      return int.tryParse('${body['unread_count']}') ?? 0;
    }
    return 0;
  }

  Future<T> _call<T>(Future<T> Function() action) async {
    try {
      return await action();
    } on NotificationApiException {
      rethrow;
    } catch (error) {
      throw NotificationApiException('$error');
    }
  }
}