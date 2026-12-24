import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_errors.dart';
import '../../../core/auth/user_role.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/task_api.dart';

class TaskHubScreen extends StatefulWidget {
  const TaskHubScreen({
    super.key,
    this.auth,
    this.previewCounts,
    this.previewRole,
  });

  final AuthController? auth;
  final TaskCounts? previewCounts;
  final UserRole? previewRole;

  @override
  State<TaskHubScreen> createState() => _TaskHubScreenState();
}

class _TaskHubScreenState extends State<TaskHubScreen> {
  late Future<TaskCounts> _counts;

  UserRole get _role => widget.previewRole ?? widget.auth!.userRole;

  bool get _monitor {
    final role = _role;
    return role.isDirector ||
        role.isProjectHead ||
        role.isCenterCoordinator ||
        role.isCenterManager ||
        role.isAdmin;
  }

  bool get _canAssign {
    final role = _role;
    return role.isDirector ||
        role.isProjectHead ||
        role.isCenterCoordinator ||
        role.isCenterManager;
  }

  @override
  void initState() {
    super.initState();
    _counts = _load();
  }

  Future<TaskCounts> _load() async {
    if (widget.previewCounts != null) return widget.previewCounts!;
    if (!_monitor) return const TaskCounts();
    return (await TaskApi.create()).dashboard();
  }

  String _listPath(String status) =>
      _role.isCenterManager ? '/tasks/assigned?status=$status' : '/tasks/team?status=$status';

  Future<void> _open(String path) async {
    await context.push(path);
    if (!mounted) return;
    setState(() => _counts = _load());
  }

  @override
  Widget build(BuildContext context) {
    final bottom = MediaQuery.paddingOf(context).bottom;
    return PgPageScaffold(
      title: 'Task Management',
      showBack: true,
      body: RefreshIndicator(
        onRefresh: () async {
          setState(() => _counts = _load());
          await _counts;
        },
        child: FutureBuilder<TaskCounts>(
          future: _counts,
          builder: (context, snapshot) {
            if (_monitor && snapshot.connectionState != ConnectionState.done) {
              return const PgLoadingState();
            }
            if (_monitor && snapshot.hasError) {
              return PgErrorState(
                message: errorMessage(snapshot.error),
                onRetry: () => setState(() => _counts = _load()),
              );
            }
            final counts = snapshot.data ?? const TaskCounts();
            return ListView(
              padding: EdgeInsets.fromLTRB(16, 16, 16, 24 + bottom),
              children: [
                if (_monitor) ...[
                  GridView.count(
                    crossAxisCount: 2,
                    shrinkWrap: true,
                    physics: const NeverScrollableScrollPhysics(),
                    mainAxisSpacing: 10,
                    crossAxisSpacing: 10,
                    childAspectRatio: 1.72,
                    children: [
                      _KpiCard(
                        label: 'Total Tasks',
                        value: counts.total,
                        icon: Icons.list_alt_rounded,
                        color: const Color(0xFF2563EB),
                        background: const Color(0xFFE7F0FF),
                        onTap: () => _open(_listPath('all')),
                      ),
                      _KpiCard(
                        label: 'Pending Tasks',
                        value: counts.pending,
                        icon: Icons.schedule_rounded,
                        color: const Color(0xFFD97706),
                        background: const Color(0xFFFFF1DF),
                        onTap: () => _open(_listPath('pending')),
                      ),
                      _KpiCard(
                        label: 'Completed Tasks',
                        value: counts.completed,
                        icon: Icons.check_circle_rounded,
                        color: const Color(0xFF15803D),
                        background: const Color(0xFFE8F6E9),
                        onTap: () => _open(_listPath('completed')),
                      ),
                      _KpiCard(
                        label: 'Overdue Tasks',
                        value: counts.overdue,
                        icon: Icons.warning_amber_rounded,
                        color: const Color(0xFFB91C1C),
                        background: const Color(0xFFFEE2E2),
                        onTap: () => _open(_listPath('overdue')),
                      ),
                    ],
                  ),
                  const SizedBox(height: 16),
                ],
                if (_role.isCenterManager) ...[
                  _NavTile(
                    icon: Icons.checklist_rounded,
                    label: 'My Tasks',
                    onTap: () => _open('/tasks/mine'),
                  ),
                  if (_canAssign)
                    _NavTile(
                      icon: Icons.add_task_rounded,
                      label: 'Assign Task',
                      onTap: () => _open('/tasks/assign'),
                    ),
                  _NavTile(
                    icon: Icons.assignment_ind_rounded,
                    label: 'Assigned Tasks',
                    onTap: () => _open('/tasks/assigned'),
                  ),
                ] else ...[
                  if (_canAssign)
                    _NavTile(
                      icon: Icons.add_task_rounded,
                      label: 'Assign Task',
                      onTap: () => _open('/tasks/assign'),
                    ),
                  _NavTile(
                    icon: Icons.checklist_rounded,
                    label: 'My Tasks',
                    onTap: () => _open('/tasks/mine'),
                  ),
                  _NavTile(
                    icon: Icons.groups_rounded,
                    label: 'All Team Tasks',
                    onTap: () => _open('/tasks/team'),
                  ),
                  if (_monitor) ...[
                    _NavTile(
                      icon: Icons.apartment_rounded,
                      label: 'Center-wise Tasks',
                      onTap: () => _open('/tasks/centers'),
                    ),
                    _NavTile(
                      icon: Icons.badge_rounded,
                      label: 'Team-wise Tasks',
                      onTap: () => _open('/tasks/people'),
                    ),
                  ],
                ],
              ],
            );
          },
        ),
      ),
    );
  }
}

class _KpiCard extends StatelessWidget {
  const _KpiCard({
    required this.label,
    required this.value,
    required this.icon,
    required this.color,
    required this.background,
    required this.onTap,
  });

  final String label;
  final int value;
  final IconData icon;
  final Color color;
  final Color background;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: background,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        borderRadius: BorderRadius.circular(16),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Container(
                    width: 28,
                    height: 28,
                    decoration: BoxDecoration(
                      color: color,
                      borderRadius: BorderRadius.circular(8),
                    ),
                    child: Icon(icon, color: Colors.white, size: 16),
                  ),
                  const Spacer(),
                  Text(
                    '$value',
                    style: TextStyle(
                      fontSize: 22,
                      fontWeight: FontWeight.w700,
                      height: 1.1,
                      color: color,
                    ),
                  ),
                ],
              ),
              const Spacer(),
              Text(
                label,
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _NavTile extends StatelessWidget {
  const _NavTile({
    required this.icon,
    required this.label,
    required this.onTap,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: ListTile(
        leading: CircleAvatar(
          backgroundColor: const Color(0xFF15336B),
          child: Icon(icon, color: Colors.white),
        ),
        title: Text(label, style: const TextStyle(fontWeight: FontWeight.w700)),
        trailing: const Icon(Icons.chevron_right_rounded),
        onTap: onTap,
      ),
    );
  }
}

bool taskRoleCanMonitor(UserRole role) =>
    role.isDirector ||
    role.isProjectHead ||
    role.isCenterCoordinator ||
    role.isCenterManager ||
    role.isAdmin;
