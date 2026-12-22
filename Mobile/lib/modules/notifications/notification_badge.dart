import 'package:flutter/foundation.dart';

/// Broadcasts unread-count changes after inbox actions (mark/clear).
final ValueNotifier<int> notificationBadgeRefresh = ValueNotifier<int>(0);

void refreshNotificationBadge([int? unread]) {
  notificationBadgeRefresh.value =
      unread ?? notificationBadgeRefresh.value + 1;
}