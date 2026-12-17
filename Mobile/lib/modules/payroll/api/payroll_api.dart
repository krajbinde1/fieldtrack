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

  Future<Map<String, dynamic>> dashboard({int? month, int? year}) async {
    final response = await _dio.get('/payroll/dashboard', queryParameters: {
      'month': ?month,
      'year': ?year,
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

  Future<Map<String, dynamic>> attendanceDay(int employeeId, String date) async {
    final response = await _dio.get('/payroll/attendance', queryParameters: {
      'employee_id': employeeId,
      'attendance_date': date,
    });
    return _map(response.data);
  }

  Future<List<Map<String, dynamic>>> corrections() async {
    final response = await _dio.get('/payroll/corrections');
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

  Future<List<Map<String, dynamic>>> runs() async {
    final response = await _dio.get('/payroll/runs');
    return _list(response.data);
  }

  Future<void> generate(int centerId, int month, int year) async {
    await _dio.post('/payroll/runs', data: {
      'center_id': centerId,
      'month': month,
      'year': year,
    });
  }

  Future<Map<String, dynamic>> showRun(int id) async {
    final response = await _dio.get('/payroll/runs/$id');
    return _map(response.data);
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

  Future<List<Map<String, dynamic>>> advances() async {
    final response = await _dio.get('/payroll/advances');
    return _list(response.data);
  }

  Future<void> requestAdvance(Map<String, dynamic> body) async {
    await _dio.post('/payroll/advances', data: body);
  }

  Future<void> decideAdvance(int id, String decision, {String? reason}) async {
    await _dio.post('/payroll/advances/$id/decide', data: {
      'decision': decision,
      'reason': ?reason,
    });
  }

  Future<Map<String, dynamic>> ledger() async {
    final response = await _dio.get('/payroll/ledger');
    return _map(response.data);
  }

  Future<List<Map<String, dynamic>>> settlements() async {
    final response = await _dio.get('/payroll/settlements');
    return _list(response.data);
  }

  Future<void> startSettlement(Map<String, dynamic> body) async {
    await _dio.post('/payroll/settlements', data: body);
  }

  Future<void> decideSettlement(int id, String decision, {String? reason}) async {
    await _dio.post('/payroll/settlements/$id/decide', data: {
      'decision': decision,
      'reason': ?reason,
    });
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
