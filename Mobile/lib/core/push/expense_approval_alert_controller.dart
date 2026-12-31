import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../modules/notifications/api/notification_api.dart';
import 'push_notification_service.dart';

class ExpenseApprovalAlertData {
  const ExpenseApprovalAlertData({
    required this.notificationId,
    required this.dedupeKey,
    required this.route,
    required this.claimNumber,
    required this.totalAmount,
    required this.requestedBy,
    required this.employeeDesignation,
    required this.centerName,
    required this.expenseCategory,
    required this.paymentType,
    required this.submittedAt,
    required this.approvalStage,
  });

  factory ExpenseApprovalAlertData.fromJson(Map<String, dynamic> json) {
    return ExpenseApprovalAlertData(
      notificationId: int.tryParse('${json['notification_id']}') ?? 0,
      dedupeKey: '${json['dedupe_key'] ?? ''}',
      route: '${json['route'] ?? ''}',
      claimNumber: '${json['claim_number'] ?? ''}',
      totalAmount: '${json['total_amount'] ?? ''}',
      requestedBy: '${json['requested_by'] ?? ''}',
      employeeDesignation: '${json['employee_designation'] ?? ''}',
      centerName: '${json['center_name'] ?? ''}',
      expenseCategory: '${json['expense_category'] ?? ''}',
      paymentType: '${json['payment_type'] ?? ''}',
      submittedAt: '${json['submitted_at'] ?? ''}',
      approvalStage: '${json['approval_stage'] ?? ''}',
    );
  }

  final int notificationId;
  final String dedupeKey;
  final String route;
  final String claimNumber;
  final String totalAmount;
  final String requestedBy;
  final String employeeDesignation;
  final String centerName;
  final String expenseCategory;
  final String paymentType;
  final String submittedAt;
  final String approvalStage;
}

class ExpenseApprovalAlertController extends ChangeNotifier {
  ExpenseApprovalAlertController._();

  static final ExpenseApprovalAlertController instance =
      ExpenseApprovalAlertController._();

  static const _ignoredKey = 'ignored_expense_approval_alert_keys';

  bool Function()? _isAuthenticated;
  bool Function(String route)? _canOpenRoute;
  void Function(String route)? _navigate;

  final List<int> _queue = <int>[];
  final Set<String> _queuedKeys = <String>{};
  Set<String> _ignoredKeys = <String>{};
  ExpenseApprovalAlertData? activeAlert;
  bool loading = false;
  Timer? _pollTimer;
  Timer? _retryTimer;
  bool _polling = false;
  int _pollFailures = 0;

  void bind({
    required bool Function() isAuthenticated,
    required bool Function(String route) canOpenRoute,
    required void Function(String route) navigate,
  }) {
    _isAuthenticated = isAuthenticated;
    _canOpenRoute = canOpenRoute;
    _navigate = navigate;
    unawaited(_loadIgnored());
    PushNotificationService.instance.onExpenseApprovalPush = _enqueueFromPush;
  }

  void onAuthenticated() {
    unawaited(pollUnread());
    _startPolling();
  }

  void onLoggedOut() {
    _pollTimer?.cancel();
    _pollTimer = null;
    _retryTimer?.cancel();
    _retryTimer = null;
    _pollFailures = 0;
    _queue.clear();
    _queuedKeys.clear();
    activeAlert = null;
    loading = false;
    notifyListeners();
  }

  void onAppResumed() {
    if (_isAuthenticated?.call() != true) return;
    unawaited(pollUnread());
  }

  Future<void> _loadIgnored() async {
    final prefs = await SharedPreferences.getInstance().timeout(
      const Duration(seconds: 4),
    );
    _ignoredKeys = (prefs.getStringList(_ignoredKey) ?? const [])
        .where((key) => key.isNotEmpty)
        .toSet();
  }

  Future<void> _persistIgnored() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setStringList(_ignoredKey, _ignoredKeys.toList());
  }

  bool _isActionableType(String? type) {
    return type == 'expense_pending_level_1' ||
        type == 'expense_pending_level_2' ||
        type == 'expense_pending_level_3';
  }

  void _enqueueFromPush(Map<String, String> data) {
    if (_isAuthenticated?.call() != true) return;
    final type = data['type'];
    final wantsAlert = data['approval_alert'] == '1' || _isActionableType(type);
    if (!wantsAlert) return;

    final id = int.tryParse(data['app_notification_id'] ?? '');
    final dedupe = data['dedupe_key'] ?? '';
    if (id != null && id > 0) {
      _enqueue(id, dedupeKey: dedupe);
      return;
    }
    unawaited(pollUnread());
  }

  Future<void> pollUnread() async {
    if (_polling || _isAuthenticated?.call() != true) return;
    _polling = true;
    try {
      final api = await NotificationApi.create().timeout(const Duration(seconds: 6));
      final response = await api.list(unreadOnly: true).timeout(
        const Duration(seconds: 12),
      );
      final ids = <int>[];
      for (final item in response.items) {
        final type = '${item['type'] ?? ''}';
        if (!_isActionableType(type)) continue;
        final id = int.tryParse('${item['id']}');
        if (id == null || id < 1) continue;
        final data = item['data'];
        final dedupe = data is Map ? '${data['dedupe_key'] ?? ''}' : '';
        if (dedupe.isNotEmpty && _ignoredKeys.contains(dedupe)) continue;
        ids.add(id);
      }
      ids.sort();
      for (final id in ids) {
        _enqueue(id);
      }
      _pollFailures = 0;
      _retryTimer?.cancel();
      _retryTimer = null;
    } catch (error) {
      debugPrint('Expense approval alert poll failed: $error');
      _schedulePollRetry();
    } finally {
      _polling = false;
    }
  }

  void _schedulePollRetry() {
    if (_isAuthenticated?.call() != true) return;
    _pollFailures = (_pollFailures + 1).clamp(1, 4);
    final delay = Duration(seconds: 4 * _pollFailures);
    _retryTimer?.cancel();
    _retryTimer = Timer(delay, () {
      unawaited(pollUnread());
    });
  }

  void _enqueue(int notificationId, {String dedupeKey = ''}) {
    final key = dedupeKey.isNotEmpty ? dedupeKey : 'id:$notificationId';
    if (_ignoredKeys.contains(key) || _queuedKeys.contains(key)) return;
    if (activeAlert?.notificationId == notificationId) return;
    _queuedKeys.add(key);
    _queue.add(notificationId);
    if (activeAlert == null && !loading) {
      unawaited(_presentNext());
    }
    notifyListeners();
  }

  Future<void> _presentNext() async {
    if (loading) return;
    while (_queue.isNotEmpty) {
      final id = _queue.removeAt(0);
      loading = true;
      activeAlert = null;
      notifyListeners();
      try {
        final api = await NotificationApi.create().timeout(const Duration(seconds: 6));
        final result = await api.expenseApprovalAlert(id).timeout(
          const Duration(seconds: 12),
        );
        if (!result.eligible || result.data == null) {
          loading = false;
          activeAlert = null;
          notifyListeners();
          continue;
        }
        final alert = result.data!;
        final dedupe = alert.dedupeKey;
        if (dedupe.isNotEmpty) {
          _queuedKeys.remove(dedupe);
          if (_ignoredKeys.contains(dedupe)) {
            loading = false;
            continue;
          }
        }
        activeAlert = alert;
        loading = false;
        notifyListeners();
        return;
      } catch (error) {
        debugPrint('Expense approval alert could not be loaded: $error');
        loading = false;
        activeAlert = null;
        notifyListeners();
      }
    }
  }

  Future<void> ignoreActive() async {
    final alert = activeAlert;
    if (alert == null) return;
    if (alert.dedupeKey.isNotEmpty) {
      _ignoredKeys.add(alert.dedupeKey);
      await _persistIgnored();
    }
    activeAlert = null;
    notifyListeners();
    await _presentNext();
  }

  Future<void> viewActive() async {
    final alert = activeAlert;
    if (alert == null) return;
    final route = alert.route;
    activeAlert = null;
    notifyListeners();
    if (route.isNotEmpty && (_canOpenRoute?.call(route.split('?').first) ?? false)) {
      _navigate?.call(route);
    }
    await _presentNext();
  }

  void _startPolling() {
    _pollTimer?.cancel();
    _pollTimer = Timer.periodic(const Duration(seconds: 45), (_) {
      unawaited(pollUnread());
    });
  }
}