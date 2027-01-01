import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../auth/providers/auth_controller.dart';
import '../api/notification_api.dart';
import '../notification_badge.dart';

class NotificationBellButton extends StatefulWidget {
  const NotificationBellButton({super.key, required this.auth, this.iconColor});

  final AuthController auth;
  final Color? iconColor;

  @override
  State<NotificationBellButton> createState() => _NotificationBellButtonState();
}

class _NotificationBellButtonState extends State<NotificationBellButton> {
  int _unread = 0;

  @override
  void initState() {
    super.initState();
    _load();
    notificationBadgeRefresh.addListener(_onBadgeSignal);
  }

  @override
  void dispose() {
    notificationBadgeRefresh.removeListener(_onBadgeSignal);
    super.dispose();
  }

  void _onBadgeSignal() {
    _load();
  }

  Future<void> _load() async {
    if (!widget.auth.authenticated) return;
    try {
      final result = await (await NotificationApi.create()).list();
      if (mounted) setState(() => _unread = result.unread);
    } catch (_) {}
  }

  @override
  Widget build(BuildContext context) {
    return IconButton(
      tooltip: 'Notifications',
      onPressed: () async {
        await context.push('/notifications');
        await _load();
      },
      icon: Badge(
        isLabelVisible: _unread > 0,
        label: Text(_unread > 99 ? '99+' : '$_unread'),
        child: Icon(Icons.notifications_none_rounded, color: widget.iconColor),
      ),
    );
  }
}