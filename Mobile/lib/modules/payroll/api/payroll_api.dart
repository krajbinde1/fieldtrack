import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/api/api_dio.dart';

class PayrollApi {
  PayrollApi(this._dio);
  final Dio _dio;

  static Future<PayrollApi> create() async {
    final prefs = await SharedPreferences.getInstance();
    final dio = ApiDio.create(logTag: 'Payroll API');
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final token =
              prefs.getString('login_token') ??
              prefs.getString('token') ??
              '';
          if (token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
      ),
    );
    return PayrollApi(dio);
  }

  /// Readable message for a failed payroll request; the backend returns
  /// workflow errors as `{message}` with HTTP 422.
  static String errorMessage(Object error) {
    if (error is DioException) {
      final data = error.response?.data;
      if (data is Map && data['message'] is String && '${data['message']}'.trim().isNotEmpty) {
        return '${data['message']}';
      }
      final status = error.response?.statusCode;
      if (status == 403) return 'You do not have access to this payroll record.';
      if (status == 404) return 'This payroll record was not found.';
      if (error.type == DioExceptionType.connectionError ||
          error.type == DioExceptionType.connectionTimeout ||
          error.type == DioExceptionType.receiveTimeout) {
        return 'Could not reach the server. Check your connection and try again.';
      }
      return 'Payroll request failed${status == null ? '' : ' ($status)'}. Please try again.';
    }
    return 'Something went wrong. Please try again.';
  }

  Future<Map<String, dynamic>> dashboard({int? month, int? year, int? centerId}) async {
    final response = await _dio.get('/payroll/dashboard', queryParameters: {
      'month': ?month,
      'year': ?year,
      'center_id': ?centerId,
    });
    return _map(response.data);
  }

  Future<List<Map<String, dynamic>>> slips() async {
    final response = await _dio.get('/payroll/slips');
    return _list(response.data);
  }

  Future<Uint8List> slipPdf(int id) async {
    final response = await _dio.get<List<int>>(
      '/payroll/slips/$id/pdf',
      options: Options(responseType: ResponseType.bytes),
    );
    return Uint8List.fromList(response.data ?? const []);
  }

  Future<Uint8List> attachment(String path) async {
    final response = await _dio.get<List<int>>(
      path,
      options: Options(responseType: ResponseType.bytes),
    );
    return Uint8List.fromList(response.data ?? const []);
  }

  Future<Map<String, dynamic>> attendanceDay(int employeeId, String date) async {
    final response = await _dio.get('/payroll/attendance', queryParameters: {
      'employee_id': employeeId,
      'attendance_date': date,
    });
    return _map(response.data);
  }

  Future<List<Map<String, dynamic>>> attendancePreview(int centerId, int month, int year) async {
    final response = await _dio.get('/payroll/attendance-preview', queryParameters: {
      'center_id': centerId,
      'month': month,
      'year': year,
    });
    return _list(response.data);
  }

  Future<List<Map<String, dynamic>>> corrections({String? tab, int? centerId}) async {
    final response = await _dio.get('/payroll/corrections', queryParameters: {
      'tab': ?tab,
      'center_id': ?centerId,
    });
    return _list(response.data);
  }

  Future<void> submitCorrection(Map<String, dynamic> body, {String? evidencePath}) async {
    if (evidencePath == null || evidencePath.isEmpty) {
      await _dio.post('/payroll/corrections', data: body);
      return;
    }
    final form = FormData.fromMap({
      ...body,
      'evidence': await MultipartFile.fromFile(
        evidencePath,
        filename: evidencePath.split(Platform.pathSeparator).last,
      ),
    });
    await _dio.post('/payroll/corrections', data: form);
  }

  Future<void> decideCorrection(int id, String decision, {String? reason}) async {
    await _dio.post('/payroll/corrections/$id/decide', data: {
      'decision': decision,
      'reason': ?reason,
    });
  }

  Future<List<Map<String, dynamic>>> runs({String? tab, int? centerId, int? month, int? year}) async {
    final response = await _dio.get('/payroll/runs', queryParameters: {
      'tab': ?tab,
      'center_id': ?centerId,
      'month': ?month,
      'year': ?year,
    });
    return _list(response.data);
  }

  Future<Map<String, dynamic>> generate(int centerId, int month, int year) async {
    final response = await _dio.post('/payroll/runs', data: {
      'center_id': centerId,
      'month': month,
      'year': year,
    });
    return _map(response.data);
  }

  Future<Map<String, dynamic>> showRun(int id) async {
    final response = await _dio.get('/payroll/runs/$id');
    return _map(response.data);
  }

  Future<void> adjustLine(int lineId, Map<String, dynamic> body) async {
    await _dio.post('/payroll/lines/$lineId/adjust', data: body);
  }

  Future<void> submitRun(int id) async {
    await _dio.post('/payroll/runs/$id/submit');
  }

  Future<void> decideRun(int id, String decision, {String? reason}) async {
    await _dio.post('/payroll/runs/$id/decide', data: {
      'decision': decision,
      'reason': ?reason,
    });
  }

  Future<List<Map<String, dynamic>>> advances({String? tab, int? centerId}) async {
    final response = await _dio.get('/payroll/advances', queryParameters: {
      'tab': ?tab,
      'center_id': ?centerId,
    });
    return _list(response.data);
  }

  Future<void> requestAdvance(Map<String, dynamic> body, {String? documentPath}) async {
    if (documentPath == null || documentPath.isEmpty) {
      await _dio.post('/payroll/advances', data: body);
      return;
    }
    final form = FormData.fromMap({
      ...body,
      'document': await MultipartFile.fromFile(
        documentPath,
        filename: documentPath.split(Platform.pathSeparator).last,
      ),
    });
    await _dio.post('/payroll/advances', data: form);
  }

  Future<void> decideAdvance(int id, String decision, {String? reason}) async {
    await _dio.post('/payroll/advances/$id/decide', data: {
      'decision': decision,
      'reason': ?reason,
    });
  }

  Future<List<Map<String, dynamic>>> tracking({String type = 'all'}) async {
    final response = await _dio.get('/payroll/tracking', queryParameters: {'type': type});
    return _list(response.data);
  }

  Future<Map<String, dynamic>> ledger() async {
    final response = await _dio.get('/payroll/ledger');
    return _map(response.data);
  }

  Map<String, dynamic> _map(dynamic body) {
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    return {};
  }

  List<Map<String, dynamic>> _list(dynamic body) {
    final data = body is Map ? body['data'] : null;
    if (data is! List) return const [];
    return data.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
  }
}
