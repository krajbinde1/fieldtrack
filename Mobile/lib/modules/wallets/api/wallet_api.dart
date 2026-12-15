import 'dart:io';

import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/api/api_dio.dart';

class WalletApiException implements Exception {
  const WalletApiException(this.message);
  final String message;

  @override
  String toString() => message;
}

class WalletApi {
  WalletApi(this._dio);
  final Dio _dio;

  static Future<WalletApi> create() async {
    final prefs = await SharedPreferences.getInstance();
    final dio = ApiDio.create(logTag: 'Wallet API');
    dio.options
      ..sendTimeout = const Duration(seconds: 60)
      ..receiveTimeout = const Duration(seconds: 60);
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final token = prefs.getString('login_token') ?? prefs.getString('token') ?? '';
          if (token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
      ),
    );
    return WalletApi(dio);
  }

  Future<Map<String, dynamic>> show(int centerId) {
    return _call(() async => _object(await _dio.get('/wallets/$centerId')));
  }

  Future<Map<String, dynamic>> balance({int? centerId}) {
    return _call(() async => _object(await _dio.get('/wallets/balance', queryParameters: {
      'center_id': ?centerId,
    })));
  }

  Future<({Map<String, dynamic> summary, List<Map<String, dynamic>> wallets})> list({
    int? schemeId,
    String? from,
    String? to,
  }) {
    return _call(() async {
      final data = _object(await _dio.get('/wallets', queryParameters: {
        'scheme_id': ?schemeId,
        if (from != null && from.isNotEmpty) 'from': from,
        if (to != null && to.isNotEmpty) 'to': to,
      }));
      final summary = data['summary'] is Map
          ? Map<String, dynamic>.from(data['summary'] as Map)
          : <String, dynamic>{};
      final wallets = (data['wallets'] as List? ?? const [])
          .whereType<Map>()
          .map((row) => Map<String, dynamic>.from(row))
          .toList();
      return (summary: summary, wallets: wallets);
    });
  }

  Future<Map<String, dynamic>> transactions(
    int centerId, {
    String? entryType,
    String? transactionType,
    String? from,
    String? to,
    int page = 1,
  }) {
    return _call(() async => _object(await _dio.get('/wallets/$centerId/transactions', queryParameters: {
      'page': page,
      'per_page': 20,
      'entry_type': ?entryType,
      'transaction_type': ?transactionType,
      if (from != null && from.isNotEmpty) 'from': from,
      if (to != null && to.isNotEmpty) 'to': to,
    })));
  }

  Future<Map<String, dynamic>> transaction(int centerId, int id) {
    return _call(() async => _object(await _dio.get('/wallets/$centerId/transactions/$id')));
  }

  Future<Map<String, dynamic>> addFunds({
    required int centerId,
    required String amount,
    required String paymentDate,
    required String paymentMode,
    required String idempotencyKey,
    String? paymentReference,
    String? remarks,
    String? attachmentPath,
  }) {
    return _call(() async {
      final form = FormData.fromMap({
        'center_id': centerId,
        'amount': amount,
        'payment_date': paymentDate,
        'payment_mode': paymentMode,
        'idempotency_key': idempotencyKey,
        if (paymentReference != null && paymentReference.isNotEmpty) 'payment_reference': paymentReference,
        if (remarks != null && remarks.isNotEmpty) 'remarks': remarks,
      });
      if (attachmentPath != null && attachmentPath.isNotEmpty) {
        form.files.add(MapEntry(
          'attachment',
          await MultipartFile.fromFile(attachmentPath, filename: attachmentPath.split(Platform.pathSeparator).last),
        ));
      }
      return _object(await _dio.post('/wallets/fund-transfers', data: form));
    });
  }

  Future<Map<String, dynamic>> requestReturn({
    required int centerId,
    required String amount,
    required String returnDate,
    required String paymentMode,
    String? paymentReference,
    String? remarks,
    String? attachmentPath,
  }) {
    return _call(() async {
      final form = FormData.fromMap({
        'center_id': centerId,
        'amount': amount,
        'return_date': returnDate,
        'payment_mode': paymentMode,
        if (paymentReference != null && paymentReference.isNotEmpty) 'payment_reference': paymentReference,
        if (remarks != null && remarks.isNotEmpty) 'remarks': remarks,
      });
      if (attachmentPath != null && attachmentPath.isNotEmpty) {
        form.files.add(MapEntry(
          'attachment',
          await MultipartFile.fromFile(attachmentPath, filename: attachmentPath.split(Platform.pathSeparator).last),
        ));
      }
      return _object(await _dio.post('/wallets/fund-returns', data: form));
    });
  }

  Future<List<Map<String, dynamic>>> returns() {
    return _call(() async => _list(await _dio.get('/wallets/fund-returns')));
  }

  Future<Map<String, dynamic>> confirmReturn(int id) {
    return _call(() async => _object(await _dio.post('/wallets/fund-returns/$id/confirm')));
  }

  Future<Map<String, dynamic>> rejectReturn(int id, String remarks) {
    return _call(() async => _object(await _dio.post('/wallets/fund-returns/$id/reject', data: {
      'remarks': remarks,
    })));
  }

  Future<List<int>> download(int centerId, String extension, {String? from, String? to}) {
    return _call(() async {
      final response = await _dio.get<List<int>>(
        '/wallets/$centerId/ledger.$extension',
        queryParameters: {
          if (from != null && from.isNotEmpty) 'from': from,
          if (to != null && to.isNotEmpty) 'to': to,
        },
        options: Options(responseType: ResponseType.bytes),
      );
      return response.data ?? const <int>[];
    });
  }

  Future<T> _call<T>(Future<T> Function() action) async {
    try {
      return await action();
    } on WalletApiException {
      rethrow;
    } on DioException catch (error) {
      throw WalletApiException(_errorMessage(error.response?.data, error.message));
    }
  }

  Map<String, dynamic> _object(Response<dynamic> response) {
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    throw WalletApiException(body is Map ? '${body['message'] ?? 'Could not load the wallet.'}' : 'Could not load the wallet.');
  }

  List<Map<String, dynamic>> _list(Response<dynamic> response) {
    final body = response.data;
    final data = body is Map ? body['data'] : null;
    if (data is List) {
      return data.whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
    }
    throw WalletApiException(body is Map ? '${body['message'] ?? 'Could not load wallet records.'}' : 'Could not load wallet records.');
  }

  String _errorMessage(dynamic body, String? fallback) {
    if (body is Map && body['errors'] is Map) {
      for (final value in (body['errors'] as Map).values) {
        if (value is List && value.isNotEmpty) return '${value.first}';
        if (value != null && '$value'.trim().isNotEmpty) return '$value';
      }
    }
    if (body is Map && body['message'] != null) return '${body['message']}';
    return fallback ?? 'Request failed.';
  }
}
