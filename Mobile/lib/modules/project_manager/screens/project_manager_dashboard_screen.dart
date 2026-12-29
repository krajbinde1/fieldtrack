import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/dashboard/dashboard_layout.dart';
import '../../../core/widgets/dashboard/dashboard_module_card.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../../core/widgets/design/pg_welcome_card.dart';
import '../../auth/providers/auth_controller.dart';
import '../../dashboard/screens/dashboard_module_group_screen.dart';
class ProjectManagerDashboardScreen extends StatefulWidget {
  const ProjectManagerDashboardScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<ProjectManagerDashboardScreen> createState() =>
      _ProjectManagerDashboardScreenState();
}

class _ProjectManagerDashboardScreenState
    extends State<ProjectManagerDashboardScreen> {
  late Future<Map<String, dynamic>> _future;
  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(
      SessionStore(),
      onUnauthorized: widget.auth.sessionExpired,
    ).dio;
    try {
      final response = await dio.get('/dashboard');
      final body = response.data;
      if (body is Map && body['data'] is Map) {
        return Map<String, dynamic>.from(body['data'] as Map);
      }
    } catch (_) {}
    return const {};
  }

  int _count(Map<String, dynamic> data, String key) {
    final value = data[key];
    if (value is int) return value;
    if (value is num) return value.toInt();
    return int.tryParse('$value') ?? 0;
  }

  Future<void> _refresh() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  @override
  Widget build(BuildContext context) {
    final session = widget.auth.session;
    final name = session?.displayName.trim().isNotEmpty == true
        ? session!.displayName.trim()
        : widget.auth.userRole.label;

    return PgPageScaffold(
      auth: widget.auth,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          final data = snapshot.data ?? const <String, dynamic>{};
          final projects = _count(data, 'projects');
          final centers = _count(data, 'centers');
          final employees = _count(data, 'employees');
          final punchedIn = _count(data, 'punched_in_today');
          final activeRoutes = _count(data, 'active_routes');
          final confirmed = _count(data, 'confirmed_admissions');
          final pendingTasks = _count(data, 'pending_tasks');
          final pendingExpenses = _count(data, 'pending_expenses');
          final pendingLeaves = _count(data, 'pending_leaves');
          final target = data['target_achievement'];

          final tiles = [
            _PmTile(
              icon: Icons.work_outline_rounded,
              label: 'My Projects',
              subtitle: 'Assigned projects',
              metric: '$projects',
              path: '/project-manager/projects',
              color: const Color(0xFF1D4ED8),
              background: const Color(0xFFE8F1FF),
            ),
            _PmTile(
              icon: Icons.apartment_rounded,
              label: 'My Centers',
              subtitle: 'Authorized centers',
              metric: '$centers',
              path: '/project-manager/centers',
              color: const Color(0xFF0369A1),
              background: const Color(0xFFE0F2FE),
            ),
            _PmTile(
              icon: Icons.groups_rounded,
              label: 'Team',
              subtitle: 'Employees',
              metric: '$employees',
              path: '/project-manager/employees',
              color: const Color(0xFF2563EB),
              background: const Color(0xFFE8F1FF),
            ),
            _PmTile(
              icon: Icons.fingerprint_rounded,
              label: 'Punched In Today',
              subtitle: 'Attendance',
              metric: '$punchedIn / $employees',
              path: '/project-manager/team-attendance',
              color: const Color(0xFF0F766E),
              background: const Color(0xFFE6F7F1),
            ),
            _PmTile(
              icon: Icons.route_rounded,
              label: 'Live Routes',
              subtitle: 'Active routes',
              metric: '$activeRoutes',
              path: '/project-manager/route-tracking?active=1',
              color: const Color(0xFF7C3AED),
              background: const Color(0xFFF0E9FF),
            ),
            _PmTile(
              icon: Icons.how_to_reg_rounded,
              label: 'Admissions',
              subtitle: 'Confirmed',
              metric: '$confirmed',
              path: '/project-manager/admissions',
              color: const Color(0xFF0EA5E9),
              background: const Color(0xFFE0F4FF),
            ),
            _PmTile(
              icon: Icons.track_changes_rounded,
              label: 'Target Achievement',
              subtitle: 'Confirmed vs target',
              metric: target == null ? '—' : '$target%',
              path: '/project-manager/admission-targets',
              color: const Color(0xFF059669),
              background: const Color(0xFFD1FAE5),
            ),
            _PmTile(
              icon: Icons.checklist_rounded,
              label: 'Task Management',
              subtitle: 'Assign, share, and monitor',
              metric: '$pendingTasks',
              path: '/tasks',
              color: AppColors.primary,
              background: const Color(0xFFE8F1FF),
            ),
            if (inspectionModuleVisible(data))
            _PmTile(
              icon: Icons.fact_check_outlined,
              label: centerInspectionGroupTitle,
              subtitle: centerInspectionGroupSubtitle,
              metric: '',
              path: dashboardModuleGroupPath,
              color: const Color(0xFF18374D),
              background: const Color(0xFFE8EEF2),
              opensInspectionGroup: true,
            ),
            _PmTile(
              icon: Icons.groups_outlined,
              label: 'Student & Batch Management',
              subtitle: 'Monitor students and batches',
              metric: '',
              path: '/student-batches',
              color: const Color(0xFF18374D),
              background: const Color(0xFFE8EEF2),
            ),
            _PmTile(
              icon: Icons.inventory_2_outlined,
              label: 'Asset & Equipment Management',
              subtitle: 'Monitor assets and corrective actions',
              metric: '',
              path: '/assets',
              color: const Color(0xFF287D80),
              background: const Color(0xFFE5F3F3),
            ),
            _PmTile(
              icon: Icons.event_note_rounded,
              label: 'Leave Management',
              subtitle: 'Pending requests',
              metric: '$pendingLeaves',
              path: '/leave-management',
              color: const Color(0xFFEA580C),
              background: const Color(0xFFFFF6E5),
            ),
            _PmTile(
              icon: Icons.receipt_long_rounded,
              label: 'Expenses',
              subtitle: 'View only',
              metric: '$pendingExpenses',
              path: '/project-manager/expenses',
              color: const Color(0xFFB45309),
              background: const Color(0xFFFFF7ED),
            ),
            _PmTile(
              icon: Icons.payments_outlined,
              label: 'Payroll',
              subtitle: 'Salary & approvals',
              path: '/payroll',
              color: const Color(0xFF0F766E),
              background: const Color(0xFFCCFBF1),
            ),
            _PmTile(
              icon: Icons.account_balance_wallet_outlined,
              label: 'Center Wallets',
              subtitle: 'Balances',
              path: '/project-manager/wallets',
              color: const Color(0xFF064E3B),
              background: const Color(0xFFD1FAE5),
            ),
            _PmTile(
              icon: Icons.insights_rounded,
              label: 'Financial Reports',
              subtitle: 'Project & center P/L',
              path: '/project-manager/projects',
              color: const Color(0xFF4338CA),
              background: const Color(0xFFEEF2FF),
            ),
          ];

          return RefreshIndicator(
            onRefresh: _refresh,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: dashboardScrollPadding(context),
              children: [
                PgWelcomeCard(
                  name: name,
                  dateLabel: DateFormat('EEEE, d MMM yyyy').format(DateTime.now()),
                  role: UserRole.projectHead.label,
                  photoUrl: session?.profilePhotoUrl,
                  prominent: true,
                ),
                const SizedBox(height: 12),
                DashboardModuleGrid(
                  itemCount: tiles.length,
                  withMetric: true,
                  itemBuilder: (context, index) {
                    final tile = tiles[index];
                    return DashboardModuleCard(
                      metric: tile.metric,
                      data: DashboardModuleCardData(
                        icon: Icon(tile.icon),
                        title: tile.label,
                        subtitle: tile.subtitle,
                        accent: tile.color,
                        background: tile.background,
                      ),
                      onTap: () => tile.opensInspectionGroup
                          ? context.push(
                              dashboardModuleGroupPath,
                              extra: const DashboardModuleGroupArgs(
                                title: centerInspectionGroupTitle,
                                links: centerInspectionGroupLinks,
                              ),
                            )
                          : context.push(tile.path),
                    );
                  },
                ),
              ],
            ),
          );
        },
      ),
    );
  }
}

class _PmTile {
  const _PmTile({
    required this.icon,
    required this.label,
    required this.subtitle,
    required this.path,
    required this.color,
    required this.background,
    this.metric,
    this.opensInspectionGroup = false,
  });

  final IconData icon;
  final String label;
  final String subtitle;
  final String? metric;
  final String path;
  final Color color;
  final Color background;
  final bool opensInspectionGroup;
}