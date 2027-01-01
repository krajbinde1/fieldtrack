import 'dart:async';
import 'dart:io';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:permission_handler/permission_handler.dart';

import '../../modules/notifications/notification_badge.dart';
import '../api/api_client.dart';
import '../storage/device_id_store.dart';
import '../storage/session_store.dart';
import 'notification_routes.dart';

@pragma('vm:entry-point')
Future<void> firebaseMessagingBackgroundHandler(RemoteMessage message) async {
  // The system shows the notification payload while the app is not in front.
}

class PushNotificationService {
  PushNotificationService._();

  static final PushNotificationService instance = PushNotificationService._();

  final FlutterLocalNotificationsPlugin _local = FlutterLocalNotificationsPlugin();
  final Set<String> _shown = <String>{};
  bool _started = false;
  String? pendingRoute;
  void Function(String route)? onOpenRoute;
  void Function(Map<String, String> data)? onExpenseApprovalPush;

  static const channels = <(String, String, String)>[
    ('fieldtrack_expenses', 'SkillNexus Expenses', 'Expense submissions, approvals, and payments'),
    ('skillnexus_tasks', 'SkillNexus Tasks', 'Task assignments and completions'),
    ('skillnexus_leave', 'SkillNexus Leave', 'Leave requests and decisions'),
    ('skillnexus_attendance', 'SkillNexus Attendance', 'Attendance corrections and presence alerts'),
    ('skillnexus_payroll', 'SkillNexus Payroll', 'Payroll, salary, advance, and settlement updates'),
    ('skillnexus_general', 'SkillNexus', 'Wallet, admissions, and other updates'),
  ];

  bool get _firebaseReady {
    try {
      return Firebase.apps.isNotEmpty;
    } catch (_) {
      return false;
    }
  }

  Future<void> start() async {
    if (_started || kIsWeb || !Platform.isAndroid) return;
    if (!_firebaseReady) return;
    _started = true;
    try {
      await _local.initialize(
        const InitializationSettings(
          android: AndroidInitializationSettings('@mipmap/ic_launcher'),
        ),
        onDidReceiveNotificationResponse: (response) {
          rememberRoute(response.payload);
        },
      );
      final android = _local.resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin>();
      for (final channel in channels) {
        await android?.createNotificationChannel(AndroidNotificationChannel(
          channel.$1,
          channel.$2,
          description: channel.$3,
          importance: channel.$1 == 'skillnexus_attendance' ||
                  channel.$1 == 'fieldtrack_expenses'
              ? Importance.high
              : Importance.defaultImportance,
          playSound: channel.$1 == 'skillnexus_attendance' ||
              channel.$1 == 'fieldtrack_expenses',
        ));
      }
      FirebaseMessaging.onMessage.listen(_showForeground);
      FirebaseMessaging.onMessageOpenedApp.listen((message) {
        rememberRoute(_routeOf(message));
      });
      FirebaseMessaging.instance.onTokenRefresh.listen((_) {
        unawaited(sync());
      });
      final initial = await FirebaseMessaging.instance.getInitialMessage();
      rememberRoute(_routeOf(initial));
    } catch (error) {
      debugPrint('Push notification setup failed.');
      _started = false;
    }
  }

  Future<NotificationPermissionState> permissionState() async {
    if (kIsWeb || !Platform.isAndroid) {
      return NotificationPermissionState.unsupported;
    }
    final status = await Permission.notification.status;
    if (status.isGranted) return NotificationPermissionState.granted;
    if (status.isPermanentlyDenied) return NotificationPermissionState.permanentlyDenied;
    if (status.isDenied) return NotificationPermissionState.denied;
    return NotificationPermissionState.denied;
  }

  Future<NotificationPermissionState> requestPermission() async {
    if (kIsWeb || !Platform.isAndroid) {
      return NotificationPermissionState.unsupported;
    }
    final current = await Permission.notification.status;
    if (current.isGranted) return NotificationPermissionState.granted;
    if (current.isPermanentlyDenied) {
      return NotificationPermissionState.permanentlyDenied;
    }
    final next = await Permission.notification.request();
    if (next.isGranted) return NotificationPermissionState.granted;
    if (next.isPermanentlyDenied) return NotificationPermissionState.permanentlyDenied;
    return NotificationPermissionState.denied;
  }

  Future<void> openSettings() async {
    await openAppSettings();
  }

  Future<void> sync() async {
    if (kIsWeb || !Platform.isAndroid || !_firebaseReady) return;
    await start();
    await requestPermission();
    try {
      final token = await FirebaseMessaging.instance.getToken();
      if (token == null || token.isEmpty) return;
      final identity = await DeviceIdStore().identity();
      final dio = ApiClient(
        SessionStore(),
        clearSessionOnUnauthorized: false,
      ).dio;
      await _retry(() => dio.post('/device-tokens', data: {
            'token': token,
            'platform': 'android',
            'device_name': 'Android',
            'installation_id': identity.primary,
          }));
    } catch (_) {
      debugPrint('Device registration could not be completed.');
    }
  }

  Future<void> unregister() async {
    if (kIsWeb || !Platform.isAndroid || !_firebaseReady) return;
    try {
      final token = await FirebaseMessaging.instance.getToken();
      if (token == null || token.isEmpty) return;
      final identity = await DeviceIdStore().identity();
      final dio = ApiClient(
        SessionStore(),
        clearSessionOnUnauthorized: false,
      ).dio;
      await dio.delete('/device-tokens', data: {
        'token': token,
        'installation_id': identity.primary,
      });
    } catch (_) {
      debugPrint('Device registration could not be removed.');
    }
  }

  void rememberRoute(String? raw) {
    final route = NotificationRoutes.sanitize(raw);
    if (route == null) return;
    pendingRoute = route;
    onOpenRoute?.call(route);
  }

  void consumePending() {
    final route = pendingRoute;
    if (route == null) return;
    pendingRoute = null;
    onOpenRoute?.call(route);
  }

  Future<void> _showForeground(RemoteMessage message) async {
    final id = message.messageId ?? '${message.sentTime?.millisecondsSinceEpoch}';
    if (id.isNotEmpty && !_shown.add(id)) return;
    if (_shouldShowExpenseApprovalAlert(message.data)) {
      onExpenseApprovalPush?.call(_stringData(message.data));
      return;
    }
    refreshNotificationBadge();
    final title = message.notification?.title ?? message.data['title']?.toString();
    final body = message.notification?.body ?? message.data['body']?.toString();
    if ((title == null || title.isEmpty) && (body == null || body.isEmpty)) return;
    final channel = _channel(message.data['type']?.toString());
    final route = NotificationRoutes.sanitize(message.data['route']?.toString());
    try {
      await _local.show(
        id.hashCode,
        title,
        body,
        NotificationDetails(
          android: AndroidNotificationDetails(
            channel.$1,
            channel.$2,
            channelDescription: channel.$3,
            importance: channel.$1 == 'skillnexus_attendance' ||
                    channel.$1 == 'fieldtrack_expenses'
                ? Importance.high
                : Importance.defaultImportance,
            priority: channel.$1 == 'skillnexus_attendance' ||
                    channel.$1 == 'fieldtrack_expenses'
                ? Priority.high
                : Priority.defaultPriority,
          ),
        ),
        payload: route,
      );
    } catch (_) {
      debugPrint('Foreground notification could not be shown.');
    }
  }

  (String, String, String) _channel(String? type) {
    final value = type ?? '';
    if (value.startsWith('expense')) return channels[0];
    if (value.startsWith('task')) return channels[1];
    if (value.startsWith('leave')) return channels[2];
    if (value == 'mobilizer_presence' ||
        value.startsWith('attendance') ||
        value.startsWith('correction')) {
      return channels[3];
    }
    if (value.startsWith('payroll') ||
        value.startsWith('salary') ||
        value.startsWith('advance') ||
        value.startsWith('settlement') ||
        value.startsWith('slip')) {
      return channels[4];
    }
    return channels[5];
  }

  String? _routeOf(RemoteMessage? message) => message?.data['route']?.toString();

  bool _shouldShowExpenseApprovalAlert(Map<String, dynamic> data) {
    final type = data['type']?.toString() ?? '';
    return data['approval_alert']?.toString() == '1' ||
        type == 'expense_pending_level_1' ||
        type == 'expense_pending_level_2' ||
        type == 'expense_pending_level_3';
  }

  Map<String, String> _stringData(Map<String, dynamic> data) {
    return data.map(
      (key, value) => MapEntry(key, value?.toString() ?? ''),
    );
  }

  Future<void> _retry(Future<void> Function() action) async {
    Object? last;
    for (var attempt = 0; attempt < 3; attempt++) {
      try {
        await action();
        return;
      } catch (error) {
        last = error;
        await Future<void>.delayed(Duration(milliseconds: 250 * (attempt + 1)));
      }
    }
    if (last != null) {
      throw last;
    }
  }
}

enum NotificationPermissionState {
  granted,
  denied,
  permanentlyDenied,
  unsupported,
}
