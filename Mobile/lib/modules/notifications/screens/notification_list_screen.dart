import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/push/notification_routes.dart';
import '../../../core/push/push_notification_service.dart';
import '../../../core/widgets/design/pg_empty_state.dart' show PgEmptyState, PgErrorState;
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/notification_api.dart';
import '../notification_badge.dart';

enum _NotificationFilter { all, unread }

class NotificationListScreen extends StatefulWidget {
  const NotificationListScreen({super.key});

  @override
  State<NotificationListScreen> createState() => _NotificationListScreenState();
}

class _NotificationListScreenState extends State<NotificationListScreen> {
  late Future<({int unread, List<Map<String, dynamic>> items})> _future;
  _NotificationFilter _filter = _NotificationFilter.all;
  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<({int unread, List<Map<String, dynamic>> items})> _load() {
    setState(() {
      _future = _fetch();
    });
    return _future;
  }

  Future<({int unread, List<Map<String, dynamic>> items})> _fetch() async {
    final api = await NotificationApi.create();
    final result = await api.list(
      unreadOnly: _filter == _NotificationFilter.unread,
    );
    refreshNotificationBadge(result.unread);
    return result;
  }

  Future<void> _markAllRead() async {
    final api = await NotificationApi.create();
    final unread = await api.markAllRead();
    refreshNotificationBadge(unread);
    await _load();
  }

  Future<void> _clearAll() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Clear all notifications?'),
        content: const Text(
          'This only clears your notification inbox. Expenses, tasks, approvals, and payroll records are not deleted.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Cancel'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Clear all'),
          ),
        ],
      ),
    );
    if (confirmed != true || !mounted) return;
    final api = await NotificationApi.create();
    final unread = await api.dismissAll();
    refreshNotificationBadge(unread);
    await _load();
  }

  Future<void> _markRead(int id) async {
    final api = await NotificationApi.create();
    final unread = await api.markRead(id);
    refreshNotificationBadge(unread);
    await _load();
  }

  Future<void> _dismiss(int id) async {
    final api = await NotificationApi.create();
    final unread = await api.dismiss(id);
    refreshNotificationBadge(unread);
    await _load();
  }

  Future<void> _openItem(Map<String, dynamic> item) async {
    final id = int.tryParse('${item['id']}');
    if (id != null && item['read'] != true) {
      await _markRead(id);
    }
    final data = item['data'] is Map
        ? Map<String, dynamic>.from(item['data'] as Map)
        : const <String, dynamic>{};
    final route = NotificationRoutes.sanitize('${data['route'] ?? ''}');
    if (route != null && mounted) {
      context.push(route);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Notifications',
      showBack: true,
      actions: [
        PopupMenuButton<String>(
          tooltip: 'More',
          icon: const Icon(Icons.more_vert),
          onSelected: (value) async {
            switch (value) {
              case 'mark_all':
                await _markAllRead();
              case 'clear_all':
                await _clearAll();
            }
          },
          itemBuilder: (_) => const [
            PopupMenuItem(
              value: 'mark_all',
              child: ListTile(
                dense: true,
                leading: Icon(Icons.done_all_outlined),
                title: Text('Mark all as read'),
              ),
            ),
            PopupMenuItem(
              value: 'clear_all',
              child: ListTile(
                dense: true,
                leading: Icon(Icons.delete_outline),
                title: Text('Clear all notifications'),
              ),
            ),
          ],
        ),
      ],
      bottom: PreferredSize(
        preferredSize: const Size.fromHeight(48),
        child: Padding(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.screenPadding,
            0,
            AppSpacing.screenPadding,
            AppSpacing.sm,
          ),
          child: SegmentedButton<_NotificationFilter>(
            segments: const [
              ButtonSegment(
                value: _NotificationFilter.all,
                label: Text('All'),
              ),
              ButtonSegment(
                value: _NotificationFilter.unread,
                label: Text('Unread'),
              ),
            ],
            selected: {_filter},
            onSelectionChanged: (values) {
              if (values.isEmpty) return;
              setState(() => _filter = values.first);
              _load();
            },
          ),
        ),
      ),
      body: Column(
        children: [
          FutureBuilder<NotificationPermissionState>(
            future: PushNotificationService.instance.permissionState(),
            builder: (context, permission) {
              final state = permission.data;
              if (state != NotificationPermissionState.denied &&
                  state != NotificationPermissionState.permanentlyDenied) {
                return const SizedBox.shrink();
              }
              return MaterialBanner(
                content: const Text(
                  'Notifications are turned off. The in-app inbox still works.',
                ),
                actions: [
                  TextButton(
                    onPressed: PushNotificationService.instance.openSettings,
                    child: const Text('Notification settings'),
                  ),
                ],
              );
            },
          ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: _load,
              child: FutureBuilder(
                future: _future,
                builder: (context, snapshot) {
                  if (snapshot.connectionState != ConnectionState.done) {
                    return const ListBody(
                      children: [
                        SizedBox(height: 120),
                        Center(child: CircularProgressIndicator()),
                      ],
                    );
                  }
                  if (snapshot.hasError) {
                    return ListBody(
                      children: [
                        PgErrorState(
                          message: '${snapshot.error}',
                          onRetry: _load,
                        ),
                      ],
                    );
                  }
                  final items =
                      snapshot.data?.items ?? const <Map<String, dynamic>>[];
                  if (items.isEmpty) {
                    return ListBody(
                      children: [
                        SizedBox(
                          height: MediaQuery.sizeOf(context).height * 0.35,
                          child: PgEmptyState(
                            message: _filter == _NotificationFilter.unread
                                ? 'No unread notifications.'
                                : 'No notifications yet.',
                          ),
                        ),
                      ],
                    );
                  }
                  return ListView.separated(
                    physics: const AlwaysScrollableScrollPhysics(),
                    padding: const EdgeInsets.all(AppSpacing.screenPadding),
                    itemCount: items.length,
                    separatorBuilder: (_, _) => const Divider(height: 1),
                    itemBuilder: (context, index) {
                      final item = items[index];
                      final id = int.tryParse('${item['id']}');
                      final isRead = item['read'] == true;
                      return Dismissible(
                        key: ValueKey('notification-$id'),
                        direction: DismissDirection.endToStart,
                        background: Container(
                          alignment: Alignment.centerRight,
                          padding: const EdgeInsets.only(right: 20),
                          color: AppColors.error.withValues(alpha: 0.12),
                          child: const Icon(Icons.delete_outline, color: AppColors.error),
                        ),
                        confirmDismiss: (_) async {
                          if (id == null) return false;
                          await _dismiss(id);
                          return true;
                        },
                        child: ListTile(
                          contentPadding: EdgeInsets.zero,
                          title: Text(
                            '${item['title'] ?? ''}',
                            style: TextStyle(
                              fontWeight:
                                  isRead ? FontWeight.normal : FontWeight.w600,
                            ),
                          ),
                          subtitle: Text('${item['body'] ?? ''}'),
                          leading: isRead
                              ? null
                              : const Icon(
                                  Icons.circle,
                                  size: 10,
                                  color: AppColors.secondary,
                                ),
                          trailing: PopupMenuButton<String>(
                            tooltip: 'Actions',
                            onSelected: (value) async {
                              if (id == null) return;
                              switch (value) {
                                case 'read':
                                  await _markRead(id);
                                case 'clear':
                                  await _dismiss(id);
                              }
                            },
                            itemBuilder: (_) => [
                              if (!isRead)
                                const PopupMenuItem(
                                  value: 'read',
                                  child: Text('Mark as read'),
                                ),
                              const PopupMenuItem(
                                value: 'clear',
                                child: Text('Clear notification'),
                              ),
                            ],
                          ),
                          onTap: () => _openItem(item),
                        ),
                      );
                    },
                  );
                },
              ),
            ),
          ),
        ],
      ),
    );
  }
}