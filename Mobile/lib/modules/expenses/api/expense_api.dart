import 'dart:convert';
import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/api/api_dio.dart';

class ExpenseApiException implements Exception {
  const ExpenseApiException(this.message);
  final String message;
  @override
  String toString() => message;
}

class ExpenseSummary {
  const ExpenseSummary({
    required this.totalSubmitted,
    required this.pendingApproval,
    required this.approved,
    required this.paid,
  });

  final String totalSubmitted;
  final String pendingApproval;
  final String approved;
  final String paid;

  factory ExpenseSummary.fromJson(Map<String, dynamic> json) {
    return ExpenseSummary(
      totalSubmitted: '${json['total_submitted'] ?? '0.00'}',
      pendingApproval: '${json['pending_approval'] ?? '0.00'}',
      approved: '${json['approved'] ?? '0.00'}',
      paid: '${json['paid'] ?? '0.00'}',
    );
  }
}

class ExpenseRecord {
  const ExpenseRecord(this.json);
  final Map<String, dynamic> json;

  int get id => int.tryParse('${json['id']}') ?? 0;
  String get number => '${json['claim_number'] ?? ''}';
  String get status => '${json['status'] ?? ''}';
  String get statusLabel => '${json['status_label'] ?? status}';
  String get paymentStatus => '${json['payment_status'] ?? ''}';
  String get paymentType => '${json['payment_type'] ?? ''}';
  String get paymentTypeLabel => '${json['payment_type_label'] ?? 'Reimbursement'}';
  bool get walletConfirmationRequired => json['wallet_confirmation_required'] == true;
  Map<String, dynamic>? get wallet {
    final value = json['wallet'];
    return value is Map ? Map<String, dynamic>.from(value) : null;
  }
  String get amount => '${json['total_amount'] ?? '0.00'}';
  String get employeeName => '${json['employee_name'] ?? ''}';
  String get designation => '${json['employee_designation'] ?? ''}';
  String get vendorName {
    for (final key in const ['vendor_name', 'vendorName']) {
      final value = '${json[key] ?? ''}'.trim();
      if (value.isNotEmpty && value.toLowerCase() != 'null') return value;
    }
    final vendor = json['vendor'];
    if (vendor is Map) {
      final name = '${vendor['name'] ?? vendor['vendor_name'] ?? ''}'.trim();
      if (name.isNotEmpty && name.toLowerCase() != 'null') return name;
    }
    return '';
  }

  bool get isWalletExpense {
    if (json['is_paid'] == true && (actualPaymentType == 'wallet' || paymentStatus == 'settled_via_wallet')) {
      return true;
    }
    return settlesFromWallet || paymentType == 'wallet' || actualPaymentType == 'wallet';
  }

  String get walletDisplayName {
    final named = '${json['wallet_name'] ?? ''}'.trim();
    if (named.isNotEmpty && named.toLowerCase() != 'null') return named;
    final center = centerName.trim();
    return center.isEmpty ? 'Center Wallet' : '$center – Center Wallet';
  }

  String get vendorDisplayName {
    final payee = '${json['payee_name'] ?? ''}'.trim();
    if (payee.isNotEmpty && payee.toLowerCase() != 'null') return payee;
    if (isWalletExpense) return walletDisplayName;
    return vendorName.isEmpty ? 'Vendor not specified' : vendorName;
  }

  bool get isPaid {
    if (json['is_paid'] == true) return true;
    if (paymentStatus == 'paid' || paymentStatus == 'settled_via_wallet') return true;
    final walletStatus = '${json['wallet_settlement_status'] ?? ''}'.trim().toLowerCase();
    return walletStatus == 'settled';
  }

  bool get isPartiallyPaid => json['is_partially_paid'] == true;

  String get paymentBadgeLabel {
    final badge = '${json['payment_badge_label'] ?? ''}'.trim();
    if (badge.isNotEmpty && badge.toLowerCase() != 'null') return badge;
    if (status == 'rejected') return 'Rejected';
    if (isPaid) return 'Paid';
    if (isPartiallyPaid) return 'Partially Paid';
    if (status == 'approved') return 'Pending Payment';
    return 'Pending';
  }
  String get employeeRole => '${json['employee_role'] ?? ''}';
  String get centerName => '${json['center_name'] ?? ''}';
  String get submittedAt => '${json['submitted_at'] ?? ''}';
  String get rejection => '${json['rejection_remarks'] ?? ''}';
  String get pendingWith => '${json['pending_with'] ?? ''}'.trim();
  Map<String, dynamic> get reminder {
    final value = json['reminder'];
    return value is Map ? Map<String, dynamic>.from(value) : const {};
  }

  bool get canSendReminder => reminder['can_send'] == true;
  bool get reminderVisible {
    final stage = '${reminder['stage'] ?? ''}'.trim();
    return stage.isNotEmpty && stage.toLowerCase() != 'null';
  }

  String get reminderPendingWithRole => '${reminder['pending_with_role'] ?? ''}'.trim();
  String get reminderPendingWithUser => '${reminder['pending_with_user'] ?? ''}'.trim();
  String get reminderPendingSince => '${reminder['pending_since_label'] ?? ''}'.trim();
  String get reminderLastSent => '${reminder['last_reminder_label'] ?? ''}'.trim();
  bool get reminderCoolingDown {
    final until = '${reminder['cooldown_until'] ?? ''}'.trim();
    return until.isNotEmpty && until.toLowerCase() != 'null';
  }

  List<String> get reminderHistory {
    final rows = reminder['history'];
    if (rows is! List) return const [];
    return [
      for (final row in rows)
        if (row is Map)
          [
            '${row['sent_label'] ?? ''}'.trim(),
            [
              '${row['sender'] ?? ''}'.trim(),
              '${row['recipient'] ?? ''}'.trim(),
            ].where((part) => part.isNotEmpty).join(' → '),
            '${row['stage_label'] ?? ''}'.trim(),
          ].where((part) => part.isNotEmpty).join(' · '),
    ].where((line) => line.isNotEmpty).toList();
  }
  bool get canDecide => json['can_decide'] == true;
  bool get canApprove => json.containsKey('can_approve') ? json['can_approve'] == true : canDecide;
  bool get canReject => json.containsKey('can_reject') ? json['can_reject'] == true : canDecide;
  bool get alreadyApproved => json['already_approved'] == true;
  int get remainingRequiredApprovals => int.tryParse('${json['remaining_required_approvals'] ?? 0}') ?? 0;
  String get individualApprovalStatus => '${json['individual_approval_status'] ?? ''}'.trim();
  bool get canPay => json['can_pay'] == true;
  bool get canRejectPayment => json['can_reject_payment'] == true;
  String get settlementAction => '${json['settlement_action'] ?? 'complete'}';
  String get suggestedPaymentType => '${json['suggested_payment_type'] ?? paymentType}';
  String get actualPaymentType => '${json['actual_payment_type'] ?? ''}';
  bool get settlesFromWallet => actualPaymentType == 'wallet' || (actualPaymentType.isEmpty && paymentType == 'wallet');
  String suggestedCompletionMethod() => suggestedPaymentType == 'wallet' ? 'wallet' : 'vendor_payment';
  String get directorApprovalProgress =>
      '${json['director_approval_progress'] ?? ''}'.trim();
  bool get editable => json['editable'] == true;
  bool get editLocked => json['edit_locked'] == true;
  String get editLockMessage => '${json['edit_lock_message'] ?? ''}'.trim();
  int get contentRevision => int.tryParse('${json['content_revision'] ?? 0}') ?? 0;
  List<Map<String, dynamic>> get items => (json['items'] as List? ?? const [])
      .whereType<Map>()
      .map((item) => Map<String, dynamic>.from(item))
      .toList();
  List<Map<String, dynamic>> get approvals =>
      (json['approvals'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => Map<String, dynamic>.from(item))
          .toList();
  Map<String, dynamic>? get payment => json['payment'] is Map
      ? Map<String, dynamic>.from(json['payment'] as Map)
      : null;

  Map<String, dynamic>? get interest => json['interest'] is Map
      ? Map<String, dynamic>.from(json['interest'] as Map)
      : null;

  Map<String, dynamic>? get timeline {
    final value = json['timeline'];
    return value is Map ? Map<String, dynamic>.from(value) : null;
  }

  bool get timelineVisible => timeline?['visible'] == true;

  String? get timelinePendingText {
    final text = '${timeline?['pending_text'] ?? ''}'.trim();
    return text.isEmpty ? null : text;
  }

  List<Map<String, dynamic>> get timelineStages =>
      (timeline?['stages'] as List? ?? const [])
          .whereType<Map>()
          .map((stage) => Map<String, dynamic>.from(stage))
          .toList();
}

class ExpenseQueueResult {
  const ExpenseQueueResult({required this.claims, required this.counts});

  final List<ExpenseRecord> claims;
  final Map<String, int> counts;
}

class ExpenseApi {
  ExpenseApi(this._dio);
  final Dio _dio;

  @visibleForTesting
  static Future<ExpenseApi> Function()? debugCreate;

  static Future<ExpenseApi> create() async {
    final override = debugCreate;
    if (override != null) {
      return override();
    }
    final prefs = await SharedPreferences.getInstance();
    final dio = ApiDio.create(logTag: 'Expense API');
    dio.options
      ..sendTimeout = const Duration(seconds: 60)
      ..receiveTimeout = const Duration(seconds: 60);
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final token = prefs.getString('login_token') ??
              prefs.getString('token') ??
              '';
          if (token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
      ),
    );
    return ExpenseApi(dio);
  }

  Future<({ExpenseSummary summary, List<ExpenseRecord> claims})> mine() async {
    return _call(() async {
      final body = await _data('/expenses');
      final summary = ExpenseSummary.fromJson(
        body['summary'] is Map
            ? Map<String, dynamic>.from(body['summary'] as Map)
            : const {},
      );
      final claims = (body['claims'] as List? ?? const [])
          .whereType<Map>()
          .map((item) => ExpenseRecord(Map<String, dynamic>.from(item)))
          .toList();
      return (summary: summary, claims: claims);
    });
  }

  Future<ExpenseRecord> show(String prefix, int id) async {
    return _call(() async => ExpenseRecord(await _data('$prefix/$id')));
  }

  Future<({ExpenseRecord claim, String message})> remind(String prefix, int id) {
    return _call(() async {
      final response = await _dio.post('$prefix/$id/remind');
      final body = response.data;
      final message = body is Map ? '${body['message'] ?? 'Reminder sent.'}' : 'Reminder sent.';
      return (claim: ExpenseRecord(_map(body)), message: message);
    });
  }

  Future<ExpenseQueueResult> queue(String prefix, {String status = 'pending'}) async {
    return _call(() async {
      final response = await _dio.get(prefix, queryParameters: {'status': status});
      final data = response.data;
      final rows = data is Map ? data['data'] : null;
      final rawCounts = data is Map && data['counts'] is Map ? data['counts'] as Map : const {};
      return ExpenseQueueResult(
        claims: (rows as List? ?? const [])
            .whereType<Map>()
            .map((item) => ExpenseRecord(Map<String, dynamic>.from(item)))
            .toList(),
        counts: {
          for (final entry in rawCounts.entries)
            '${entry.key}': int.tryParse('${entry.value}') ?? 0,
        },
      );
    });
  }

  Future<List<Map<String, dynamic>>> expenseCategories(String classification) {
    return _call(() async {
      final response = await _dio.get('/expense-categories', queryParameters: {'classification': classification});
      final envelope = response.data is Map ? (response.data as Map)['data'] : null;
      final rows = envelope is Map ? envelope['categories'] : null;
      if (rows is! List) return const [];
      return rows.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList();
    });
  }

  Future<List<Map<String, dynamic>>> vendors({int? centerId, String? search}) {
    return _call(() async {
      final response = await _dio.get('/vendors', queryParameters: {
        'center_id': ?centerId,
        if (search != null && search.isNotEmpty) 'search': search,
      });
      final envelope = response.data is Map ? (response.data as Map)['data'] : null;
      final rows = envelope is Map ? envelope['vendors'] : null;
      if (rows is! List) return const [];
      return rows.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList();
    });
  }

  Future<Map<String, dynamic>> createVendor(Map<String, dynamic> payload) {
    return _call(() async {
      final response = await _dio.post('/vendors', data: payload);
      final data = response.data is Map ? (response.data as Map)['data'] : null;
      if (data is Map) return Map<String, dynamic>.from(data);
      return const {};
    });
  }

  Future<List<Map<String, dynamic>>> managedCenters() {
    return _call(() async {
      final response = await _dio.get('/manager/centers');
      final rows = response.data is Map ? (response.data as Map)['data'] : null;
      if (rows is! List) return const [];
      return rows.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList();
    });
  }

  Future<ExpenseRecord> save({
    required String action,
    required List<Map<String, dynamic>> items,
    required List<String?> receipts,
    int? id,
    int? centerId,
    String? paymentType,
    String? expenseClassification,
    int? vendorId,
  }) {
    return _call(() async {
      final form = FormData();
      form.fields.add(MapEntry('action', action));
      form.fields.add(MapEntry('items', jsonEncode(items)));
      if (paymentType != null && paymentType.isNotEmpty) {
        form.fields.add(MapEntry('payment_type', paymentType));
      }
      if (expenseClassification != null && expenseClassification.isNotEmpty) {
        form.fields.add(MapEntry('expense_classification', expenseClassification));
      }
      if (vendorId != null) {
        form.fields.add(MapEntry('vendor_id', '$vendorId'));
      }
      if (centerId != null) {
        form.fields.add(MapEntry('center_id', '$centerId'));
      }
      for (var index = 0; index < receipts.length; index++) {
        final path = receipts[index];
        if (path == null || path.isEmpty) continue;
        form.files.add(
          MapEntry(
            'receipts[$index]',
            await MultipartFile.fromFile(
              path,
              filename: path.split(Platform.pathSeparator).last,
            ),
          ),
        );
      }
      final response = id == null
          ? await _dio.post('/expenses', data: form)
          : await _dio.patch('/expenses/$id', data: form);
      return ExpenseRecord(_map(response.data));
    });
  }

  Future<Map<String, dynamic>> selfTravel(String date) {
    return _call(() async {
      final response = await _dio.get('/expenses/self-travel', queryParameters: {'date': date});
      final data = response.data;
      final payload = data is Map ? data['data'] : null;
      return Map<String, dynamic>.from(payload is Map ? payload : const {});
    });
  }

  Future<({String token, String filename})> uploadReceipt(String path) {
    return _call(() async {
      final form = FormData();
      form.files.add(MapEntry(
        'receipt',
        await MultipartFile.fromFile(path, filename: path.split(Platform.pathSeparator).last),
      ));
      final response = await _dio.post('/expenses/receipts', data: form);
      final data = response.data;
      final payload = data is Map ? data['data'] : null;
      final map = Map<String, dynamic>.from(payload is Map ? payload : const {});
      final token = '${map['token'] ?? ''}';
      if (token.isEmpty) {
        throw const ExpenseApiException('Upload failed.');
      }
      return (token: token, filename: '${map['filename'] ?? ''}');
    });
  }

  Future<ExpenseRecord> decide(
    String prefix,
    int id,
    String action, {
    String? remarks,
    bool confirmWalletPayment = false,
    int? contentRevision,
  }) {
    return _call(() async {
      final response = await _dio.post('$prefix/$id/$action', data: {
        'remarks': ?remarks,
        if (confirmWalletPayment) 'confirm_wallet_payment': true,
        'content_revision': ?contentRevision,
      });
      return ExpenseRecord(_map(response.data));
    });
  }

  Future<List<int>> downloadAttachment(String prefix, int claimId, int itemId, int attachmentId) {
    return _call(() async {
      final response = await _dio.get<List<int>>(
        '$prefix/$claimId/items/$itemId/attachments/$attachmentId',
        options: Options(responseType: ResponseType.bytes),
      );
      return response.data ?? const <int>[];
    });
  }

  Future<List<int>> downloadReceipt(String prefix, int claimId, int itemId) {
    return _call(() async {
      final response = await _dio.get<List<int>>(
        '$prefix/$claimId/items/$itemId/receipt',
        options: Options(responseType: ResponseType.bytes),
      );
      return response.data ?? const <int>[];
    });
  }

  Future<ExpenseRecord> pay(String prefix, int id, Map<String, dynamic> payload) {
    return _call(() async {
      final response = await _dio.post('$prefix/$id/pay', data: payload);
      return ExpenseRecord(_map(response.data));
    });
  }

  Future<({int unread, List<Map<String, dynamic>> items})> notifications({
    bool unreadOnly = false,
  }) {
    return _call(() async {
      final response = await _dio.get(
        '/notifications',
        queryParameters: unreadOnly ? {'unread': '1'} : null,
      );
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

  Future<void> markRead(int id) async {
    await _dio.post('/notifications/$id/read');
  }

  Future<Map<String, dynamic>> _data(String path) async {
    final response = await _dio.get(path);
    return _map(response.data);
  }

  Future<T> _call<T>(Future<T> Function() action) async {
    try {
      return await action();
    } on ExpenseApiException {
      rethrow;
    } on DioException catch (error) {
      final body = error.response?.data;
      final message = _errorMessage(body, error.message);
      throw ExpenseApiException(message);
    }
  }

  String _errorMessage(dynamic body, String? fallback) {
    if (body is Map && body['errors'] is Map) {
      for (final value in (body['errors'] as Map).values) {
        if (value is List && value.isNotEmpty) {
          return '${value.first}';
        }
        if (value != null && '$value'.trim().isNotEmpty) {
          return '$value';
        }
      }
    }
    if (body is Map && body['message'] != null) {
      return '${body['message']}';
    }
    return fallback ?? 'Request failed.';
  }

  Map<String, dynamic> _map(dynamic body) {
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    throw ExpenseApiException(
      body is Map ? '${body['message'] ?? 'Could not load expenses.'}' : 'Could not load expenses.',
    );
  }
}
