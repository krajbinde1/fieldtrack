import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../modules/auth/providers/auth_controller.dart';
import '../../../modules/auth/widgets/account_switch_sheet.dart';
import '../../../modules/dashboard/screens/dashboard_module_group_screen.dart';
import '../../../modules/notifications/widgets/notification_bell_button.dart';
import '../../../modules/profile/profile_photo.dart';
import '../../auth/user_role.dart';
import '../../brand/brand.dart';
import '../../design/app_design_tokens.dart';
import '../design/pg_brand.dart';
import '../../routing/center_scope.dart';
import '../../routing/route_permissions.dart';
import 'dashboard_layout.dart';

int dashboardCount(Map<String, dynamic> data, String key) {
  final value = data[key];
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse('$value') ?? 0;
}

String dashboardRoleLabel(AuthController auth) {
  final designation = auth.session?.employee.designation.trim() ?? '';
  if (designation.isNotEmpty) return designation;
  final staff = auth.session?.employee.staffRoleLabel?.trim() ?? '';
  if (staff.isNotEmpty) return staff;
  return auth.userRole.label;
}

String dashboardDateLabel([DateTime? now]) {
  return DateFormat('EEEE, d MMMM yyyy').format(now ?? DateTime.now());
}

class ExecutiveDashboardBody extends StatelessWidget {
  const ExecutiveDashboardBody({
    super.key,
    required this.auth,
    required this.data,
    required this.onOpen,
    this.onOpenGroup,
    this.centerId,
    this.header,
    this.afterWelcome = const [],
    this.footer = const [],
    this.showWelcome = true,
    this.padding,
  });

  final AuthController auth;
  final Map<String, dynamic> data;
  final ValueChanged<String> onOpen;
  final ValueChanged<DashboardModuleGroupArgs>? onOpenGroup;
  final int? centerId;
  final Widget? header;
  final List<Widget> afterWelcome;
  final List<Widget> footer;
  final bool showWelcome;
  final EdgeInsetsGeometry? padding;

  @override
  Widget build(BuildContext context) {
    final role = auth.userRole;
    final session = auth.session;
    final name = (session?.displayName.trim().isNotEmpty ?? false)
        ? session!.displayName.trim()
        : role.label;
    final catalog = ExecutiveDashboardCatalog(
      role: role,
      data: data,
      centerId: centerId,
      staffRole: session?.employee.staffRole,
    );
    final groups = catalog.managementGroups();

    return ColoredBox(
      color: AppDesignTokens.dashboardBackground,
      child: SafeArea(
        bottom: false,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: padding ?? dashboardScrollPadding(context),
          children: [
            ?header,
            if (showWelcome)
              ExecutiveWelcomeCard(
                auth: auth,
                name: name,
                roleLabel: dashboardRoleLabel(auth),
                photoUrl: session?.profilePhotoUrl,
                dateLabel: dashboardDateLabel(),
              ),
            if (catalog.showFinancialReports) ...[
              const SizedBox(height: 12),
              FinancialReportsBar(
                onTap: () => onOpen(
                  withCenterId('/financial-reports', centerId),
                ),
              ),
            ],
            ...afterWelcome,
            if (catalog.showOverview) ...[
              const SizedBox(height: 12),
              OverviewDailyMonitoringCard(
                centers: catalog.centerCount,
                employees: catalog.employeeCount,
                punchedIn: catalog.punchedInCount,
                showCenters: catalog.showCentersMetric,
                onCenters: catalog.centersPath == null
                    ? null
                    : () => onOpen(catalog.centersPath!),
                onEmployees: catalog.employeesPath == null
                    ? null
                    : () => onOpen(catalog.employeesPath!),
                onAttendance: catalog.attendancePath == null
                    ? null
                    : () => onOpen(catalog.attendancePath!),
              ),
            ],
            if (catalog.showActiveRoutes) ...[
              const SizedBox(height: 12),
              ActiveRoutesCard(
                count: catalog.activeRoutesCount,
                onTap: () => onOpen(catalog.routesPath!),
              ),
            ],
            if (catalog.showExpenseApproval) ...[
              const SizedBox(height: 12),
              ExpenseApprovalCard(
                count: catalog.pendingExpenseCount,
                onTap: () => onOpen(catalog.expensesPath!),
              ),
            ],
            if (groups.isNotEmpty) ...[
              const SizedBox(height: 12),
              ManagementSuiteCard(
                groups: groups,
                onOpenGroup: (group) => _openGroup(context, group),
              ),
            ],
            ...footer,
          ],
        ),
      ),
    );
  }

  void _openGroup(BuildContext context, DashboardManagementGroup group) {
    if (group.modules.length == 1) {
      _openModule(context, group.modules.first);
      return;
    }
    final args = DashboardModuleGroupArgs(
      title: group.title,
      links: [
        for (final module in group.modules)
          DashboardModuleLink(
            icon: Icon(module.icon),
            label: module.title,
            subtitle: module.subtitle,
            path: module.title == 'Center Inspection'
                ? '/inspections'
                : module.path,
            color: group.iconColor,
            background: group.iconBackground,
          ),
      ],
    );
    final opener = onOpenGroup;
    if (opener != null) {
      opener(args);
      return;
    }
    context.push(dashboardModuleGroupPath, extra: args);
  }

  void _openModule(BuildContext context, DashboardManagementModule module) {
    if (module.title == 'Center Inspection') {
      final args = const DashboardModuleGroupArgs(
        title: centerInspectionGroupTitle,
        links: centerInspectionGroupLinks,
      );
      final opener = onOpenGroup;
      if (opener != null) {
        opener(args);
        return;
      }
      context.push(dashboardModuleGroupPath, extra: args);
      return;
    }
    onOpen(module.path);
  }
}

/// Existing Financial Reports bar. Gradient, padding, radius and type stay unchanged.
class FinancialReportsBar extends StatelessWidget {
  const FinancialReportsBar({super.key, required this.onTap});

  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.all(14),
        decoration: BoxDecoration(
          borderRadius: BorderRadius.circular(14),
          gradient: const LinearGradient(
            colors: [Color(0xFF0B2D6B), Color(0xFF0D6EFD), Color(0xFF00C2A8)],
          ),
        ),
        child: const Text(
          'Financial Reports',
          style: TextStyle(color: Colors.white, fontWeight: FontWeight.w800),
        ),
      ),
    );
  }
}

class ExecutiveWelcomeCard extends StatelessWidget {
  const ExecutiveWelcomeCard({
    super.key,
    required this.auth,
    required this.name,
    required this.roleLabel,
    required this.dateLabel,
    this.photoUrl,
  });

  final AuthController auth;
  final String name;
  final String roleLabel;
  final String dateLabel;
  final String? photoUrl;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(16, 14, 12, 14),
      decoration: BoxDecoration(
        gradient: AppDesignTokens.welcomeCardGradient,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppDesignTokens.cardBorder),
      ),
      child: Stack(
        children: [
          Positioned(
            right: -18,
            top: -22,
            child: _DecorCircle(
              size: 88,
              color: Colors.white.withValues(alpha: 0.28),
            ),
          ),
          Positioned(
            right: 36,
            bottom: -28,
            child: _DecorCircle(
              size: 72,
              color: AppDesignTokens.brandTurquoise.withValues(alpha: 0.12),
            ),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  const PgBrandMark(size: 28, showShadow: false),
                  const SizedBox(width: 8),
                  const Expanded(
                    child: Text(
                      Brand.productName,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        color: AppDesignTokens.brandNavy,
                        fontWeight: FontWeight.w800,
                        fontSize: 16,
                      ),
                    ),
                  ),
                  AccountSwitchButton(auth: auth),
                  NotificationBellButton(
                    auth: auth,
                    iconColor: AppDesignTokens.primaryText,
                  ),
                ],
              ),
              const SizedBox(height: 8),
              const Divider(height: 1, color: AppDesignTokens.divider),
              const SizedBox(height: 12),
              Row(
                children: [
                  Container(
                    decoration: BoxDecoration(
                      shape: BoxShape.circle,
                      border: Border.all(color: Colors.white, width: 2),
                    ),
                    child: ProfilePhotoAvatar(
                      name: name,
                      photoUrl: photoUrl,
                      radius: 26,
                      backgroundColor: AppDesignTokens.selectedNavBackground,
                      foregroundColor: AppDesignTokens.primaryBlueAccent,
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Welcome back',
                          style: TextStyle(
                            color: AppDesignTokens.secondaryText,
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        Text(
                          name,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: AppDesignTokens.primaryText,
                            fontSize: 18,
                            fontWeight: FontWeight.w800,
                            height: 1.15,
                          ),
                        ),
                        Text(
                          roleLabel,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: AppDesignTokens.secondaryText,
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          dateLabel,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: const TextStyle(
                            color: AppDesignTokens.primaryText,
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ],
          ),
        ],
      ),
    );
  }
}

class _DecorCircle extends StatelessWidget {
  const _DecorCircle({required this.size, required this.color});

  final double size;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return IgnorePointer(
      child: Container(
        width: size,
        height: size,
        decoration: BoxDecoration(shape: BoxShape.circle, color: color),
      ),
    );
  }
}

class OverviewDailyMonitoringCard extends StatelessWidget {
  const OverviewDailyMonitoringCard({
    super.key,
    required this.centers,
    required this.employees,
    required this.punchedIn,
    required this.showCenters,
    this.onCenters,
    this.onEmployees,
    this.onAttendance,
  });

  final int centers;
  final int employees;
  final int punchedIn;
  final bool showCenters;
  final VoidCallback? onCenters;
  final VoidCallback? onEmployees;
  final VoidCallback? onAttendance;

  @override
  Widget build(BuildContext context) {
    final percent = employees <= 0 ? 0.0 : (punchedIn / employees).clamp(0.0, 1.0);
    final percentLabel = employees <= 0
        ? '0%'
        : '${((punchedIn / employees) * 100).round()}%';

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      decoration: BoxDecoration(
        color: AppDesignTokens.cardBackground,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppDesignTokens.cardBorder),
      ),
      child: Column(
        children: [
          const Row(
            children: [
              Expanded(
                child: Text(
                  'Overview',
                  style: TextStyle(
                    color: AppDesignTokens.primaryText,
                    fontWeight: FontWeight.w800,
                    fontSize: 15,
                  ),
                ),
              ),
              Text(
                'Daily Monitoring',
                style: TextStyle(
                  color: AppDesignTokens.secondaryText,
                  fontWeight: FontWeight.w600,
                  fontSize: 12,
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              if (showCenters)
                Expanded(
                  child: _OverviewMetric(
                    icon: Icons.apartment_rounded,
                    label: 'Total Centers',
                    value: '$centers',
                    onTap: onCenters,
                  ),
                ),
              if (showCenters) const SizedBox(width: 10),
              Expanded(
                child: _OverviewMetric(
                  icon: Icons.groups_rounded,
                  label: 'Employees',
                  value: '$employees',
                  onTap: onEmployees,
                ),
              ),
            ],
          ),
          const Padding(
            padding: EdgeInsets.symmetric(vertical: 10),
            child: Divider(height: 1, color: AppDesignTokens.divider),
          ),
          InkWell(
            onTap: onAttendance,
            borderRadius: BorderRadius.circular(12),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Row(
                children: [
                  Container(
                    width: 36,
                    height: 36,
                    decoration: BoxDecoration(
                      color: AppDesignTokens.attendanceIconBackground,
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: const Icon(
                      Icons.fingerprint_rounded,
                      color: AppDesignTokens.attendanceAccent,
                      size: 20,
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Punched In Today',
                          style: TextStyle(
                            color: AppDesignTokens.secondaryText,
                            fontSize: 12,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                        Text(
                          '$punchedIn / $employees',
                          style: const TextStyle(
                            color: AppDesignTokens.attendanceAccent,
                            fontSize: 16,
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                        const SizedBox(height: 6),
                        ClipRRect(
                          borderRadius: BorderRadius.circular(99),
                          child: LinearProgressIndicator(
                            value: percent,
                            minHeight: 6,
                            color: AppDesignTokens.attendanceProgress,
                            backgroundColor:
                                AppDesignTokens.attendanceProgressBackground,
                          ),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 8),
                  Text(
                    percentLabel,
                    style: const TextStyle(
                      color: AppDesignTokens.attendanceAccent,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                  const Icon(
                    Icons.chevron_right_rounded,
                    color: AppDesignTokens.chevron,
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _OverviewMetric extends StatelessWidget {
  const _OverviewMetric({
    required this.icon,
    required this.label,
    required this.value,
    this.onTap,
  });

  final IconData icon;
  final String label;
  final String value;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: Row(
        children: [
          Container(
            width: 36,
            height: 36,
            decoration: BoxDecoration(
              color: AppDesignTokens.overviewIconBackground,
              borderRadius: BorderRadius.circular(10),
            ),
            child: Icon(icon, color: AppDesignTokens.primaryBlueAccent, size: 20),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  label,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: AppDesignTokens.secondaryText,
                    fontSize: 11,
                    fontWeight: FontWeight.w600,
                  ),
                ),
                Text(
                  value,
                  style: const TextStyle(
                    color: AppDesignTokens.primaryText,
                    fontSize: 18,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

class ActiveRoutesCard extends StatelessWidget {
  const ActiveRoutesCard({
    super.key,
    required this.count,
    required this.onTap,
  });

  final int count;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(16),
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
        decoration: BoxDecoration(
          gradient: AppDesignTokens.activeRoutesGradient,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppDesignTokens.cardBorder),
        ),
        child: Row(
          children: [
            Container(
              width: 40,
              height: 40,
              decoration: BoxDecoration(
                color: Colors.white.withValues(alpha: 0.7),
                borderRadius: BorderRadius.circular(12),
              ),
              child: const Icon(
                Icons.route_rounded,
                color: AppDesignTokens.activeRoutesIcon,
              ),
            ),
            const SizedBox(width: 12),
            const Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Active Routes',
                    style: TextStyle(
                      color: AppDesignTokens.activeRoutesText,
                      fontWeight: FontWeight.w800,
                      fontSize: 15,
                    ),
                  ),
                  Text(
                    'Live Employee Tracking',
                    style: TextStyle(
                      color: AppDesignTokens.activeRoutesText,
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
            Text(
              '$count',
              style: const TextStyle(
                color: AppDesignTokens.activeRoutesText,
                fontSize: 20,
                fontWeight: FontWeight.w800,
              ),
            ),
            const Icon(
              Icons.chevron_right_rounded,
              color: AppDesignTokens.activeRoutesIcon,
            ),
          ],
        ),
      ),
    );
  }
}

class ExpenseApprovalCard extends StatelessWidget {
  const ExpenseApprovalCard({
    super.key,
    required this.count,
    required this.onTap,
  });

  final int count;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(16),
      child: Container(
        width: double.infinity,
        padding: const EdgeInsets.fromLTRB(14, 12, 10, 12),
        decoration: BoxDecoration(
          color: AppDesignTokens.expenseCardBackground,
          borderRadius: BorderRadius.circular(16),
          border: Border.all(color: AppDesignTokens.cardBorder),
        ),
        child: Row(
          children: [
            Container(
              width: 40,
              height: 40,
              decoration: BoxDecoration(
                color: AppDesignTokens.expenseIconBackground,
                borderRadius: BorderRadius.circular(12),
              ),
              child: const Icon(
                Icons.receipt_long_rounded,
                color: AppDesignTokens.expenseAccent,
              ),
            ),
            const SizedBox(width: 12),
            const Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Expense Approval',
                    style: TextStyle(
                      color: AppDesignTokens.primaryText,
                      fontWeight: FontWeight.w800,
                      fontSize: 15,
                    ),
                  ),
                  Text(
                    'Pending expense requests',
                    style: TextStyle(
                      color: AppDesignTokens.secondaryText,
                      fontSize: 12,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
            Text(
              '$count',
              style: const TextStyle(
                color: AppDesignTokens.expenseAccent,
                fontSize: 20,
                fontWeight: FontWeight.w800,
              ),
            ),
            const Icon(
              Icons.chevron_right_rounded,
              color: AppDesignTokens.chevron,
            ),
          ],
        ),
      ),
    );
  }
}

class DashboardManagementModule {
  const DashboardManagementModule({
    required this.title,
    required this.path,
    required this.icon,
    this.subtitle,
  });

  final String title;
  final String path;
  final IconData icon;
  final String? subtitle;
}

class DashboardManagementGroup {
  const DashboardManagementGroup({
    required this.title,
    required this.subtitle,
    required this.icon,
    required this.iconBackground,
    required this.iconColor,
    required this.modules,
    this.badgeCount,
  });

  final String title;
  final String subtitle;
  final IconData icon;
  final Color iconBackground;
  final Color iconColor;
  final List<DashboardManagementModule> modules;
  final int? badgeCount;
}

class ManagementSuiteCard extends StatelessWidget {
  const ManagementSuiteCard({
    super.key,
    required this.groups,
    required this.onOpenGroup,
  });

  final List<DashboardManagementGroup> groups;
  final ValueChanged<DashboardManagementGroup> onOpenGroup;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: double.infinity,
      decoration: BoxDecoration(
        color: AppDesignTokens.cardBackground,
        borderRadius: BorderRadius.circular(16),
        border: Border.all(color: AppDesignTokens.cardBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Padding(
            padding: EdgeInsets.fromLTRB(14, 12, 14, 4),
            child: Text(
              'Management Suite',
              style: TextStyle(
                color: AppDesignTokens.primaryText,
                fontWeight: FontWeight.w800,
                fontSize: 15,
              ),
            ),
          ),
          for (var i = 0; i < groups.length; i++) ...[
            if (i > 0)
              const Divider(height: 1, indent: 14, endIndent: 14, color: AppDesignTokens.divider),
            _ManagementRow(
              group: groups[i],
              onTap: () => onOpenGroup(groups[i]),
            ),
          ],
        ],
      ),
    );
  }
}

class _ManagementRow extends StatelessWidget {
  const _ManagementRow({required this.group, required this.onTap});

  final DashboardManagementGroup group;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final badge = group.badgeCount ?? 0;
    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(14, 10, 8, 10),
        child: Row(
          children: [
            Container(
              width: 38,
              height: 38,
              decoration: BoxDecoration(
                color: group.iconBackground,
                borderRadius: BorderRadius.circular(11),
              ),
              child: Icon(group.icon, color: group.iconColor, size: 20),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    group.title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      color: AppDesignTokens.primaryText,
                      fontWeight: FontWeight.w800,
                      fontSize: 14,
                    ),
                  ),
                  Text(
                    group.subtitle,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(
                      color: AppDesignTokens.secondaryText,
                      fontSize: 11,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ],
              ),
            ),
            if (badge > 0)
              Container(
                margin: const EdgeInsets.only(right: 4),
                padding: const EdgeInsets.symmetric(horizontal: 7, vertical: 2),
                decoration: BoxDecoration(
                  color: AppDesignTokens.selectedNavBackground,
                  borderRadius: BorderRadius.circular(99),
                ),
                child: Text(
                  badge > 99 ? '99+' : '$badge',
                  style: const TextStyle(
                    color: AppDesignTokens.primaryBlueAccent,
                    fontSize: 11,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            const Icon(
              Icons.chevron_right_rounded,
              color: AppDesignTokens.chevron,
            ),
          ],
        ),
      ),
    );
  }
}

class ExecutiveDashboardCatalog {
  const ExecutiveDashboardCatalog({
    required this.role,
    required this.data,
    this.centerId,
    this.staffRole,
  });

  final UserRole role;
  final Map<String, dynamic> data;
  final int? centerId;
  final String? staffRole;

  bool get showFinancialReports =>
      RoutePermissions.canAccessPath('/financial-reports', role);

  bool get showOverview =>
      role.isAdmin ||
      role.isDirector ||
      role.isCenterCoordinator ||
      role.isCenterManager ||
      role.isQaTeam ||
      role.isProjectHead ||
      role.isFinanceTeam;

  bool get showCentersMetric =>
      centerId == null &&
      (role.isAdmin ||
          role.isDirector ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isProjectHead ||
          role.isFinanceTeam);

  bool get showActiveRoutes => routesPath != null;

  bool get showExpenseApproval =>
      expensesPath != null &&
      (role.isAdmin ||
          role.isDirector ||
          role.isCenterCoordinator ||
          role.isCenterManager ||
          role.isFinanceTeam ||
          role.isProjectHead ||
          role.isQaTeam);

  int get centerCount {
    final active = dashboardCount(data, 'active_centers');
    final centers = dashboardCount(data, 'centers');
    if (role.isFinanceTeam) {
      final assigned = dashboardCount(data, 'assigned_centers');
      if (assigned > 0) return assigned;
    }
    return active == 0 && centers > 0 ? centers : active;
  }

  int get employeeCount => dashboardCount(data, 'employees');

  int get punchedInCount => dashboardCount(data, 'punched_in_today');

  int get activeRoutesCount => dashboardCount(data, 'active_routes');

  int get pendingExpenseCount {
    if (role.isFinanceTeam) {
      return dashboardCount(data, 'pending_count') > 0
          ? dashboardCount(data, 'pending_count')
          : dashboardCount(data, 'pending_expenses');
    }
    return dashboardCount(data, 'pending_expenses');
  }

  int get pendingLeaveCount => dashboardCount(data, 'pending_leaves');

  String? get centersPath {
    if (!showCentersMetric) return null;
    if (role.canAccessDirectorRoutes()) return '/director/centers';
    if (role.isProjectHead) return '/project-manager/centers';
    if (role.isCenterManager) return '/manager/centers';
    if (role.isFinanceTeam) return '/finance/wallets';
    return null;
  }

  String? get employeesPath {
    if (role.canAccessDirectorRoutes()) {
      return withCenterId('/director/employees', centerId);
    }
    if (role.isProjectHead) return '/project-manager/employees';
    if (role.isCenterManager) {
      return withCenterId('/manager/employees', centerId);
    }
    return null;
  }

  String? get attendancePath {
    if (role.canAccessDirectorRoutes()) {
      return withCenterId('/director/team-attendance', centerId);
    }
    if (role.isProjectHead) return '/project-manager/team-attendance';
    if (role.isCenterManager || role.isQaTeam) {
      return withCenterId('/manager/team-attendance', centerId);
    }
    if (role.isEmployee || role.isCenterManager) return '/attendance';
    return null;
  }

  String? get routesPath {
    if (role.canAccessDirectorRoutes()) {
      return withCenterId('/director/route-tracking?active=1', centerId);
    }
    if (role.isProjectHead) return '/project-manager/route-tracking?active=1';
    if (role.isCenterManager || role.isQaTeam) {
      return withCenterId('/manager/route-tracking?active=1', centerId);
    }
    return null;
  }

  String? get expensesPath {
    if (role.canAccessDirectorRoutes()) {
      return withCenterId('/director/expenses', centerId);
    }
    if (role.isFinanceTeam) return '/finance/expenses';
    if (role.isCenterManager) return withCenterId('/manager/expenses', centerId);
    if (role.isQaTeam) return '/manager/expenses';
    if (role.isProjectHead) return '/project-manager/expenses';
    if (role.isEmployee) return '/expenses';
    return null;
  }

  List<DashboardManagementGroup> managementGroups() {
    return [
      _group(
        title: 'Center Management',
        subtitle: 'Students, Batches, Assets & Inspection',
        icon: Icons.apartment_rounded,
        iconBackground: AppDesignTokens.centerManagementIconBackground,
        iconColor: AppDesignTokens.centerManagementIcon,
        modules: _centerModules(),
      ),
      _group(
        title: 'Finance Management',
        subtitle: 'Wallets, Expenses & Payroll',
        icon: Icons.account_balance_wallet_outlined,
        iconBackground: AppDesignTokens.financeManagementIconBackground,
        iconColor: AppDesignTokens.financeManagementIcon,
        modules: _financeModules(),
      ),
      _group(
        title: 'HR Management',
        subtitle: 'Attendance Register & Leave Management',
        icon: Icons.badge_outlined,
        iconBackground: AppDesignTokens.hrManagementIconBackground,
        iconColor: AppDesignTokens.hrManagementIcon,
        modules: _hrModules(),
        badgeCount: _canSeeLeaveBadge ? pendingLeaveCount : null,
      ),
      _group(
        title: 'Task Management',
        subtitle: 'Assign, Track & Monitor',
        icon: Icons.checklist_rounded,
        iconBackground: AppDesignTokens.taskManagementIconBackground,
        iconColor: AppDesignTokens.taskManagementIcon,
        modules: _taskModules(),
      ),
      _group(
        title: 'Admissions & Field Work',
        subtitle: 'Admissions, Targets & Field Activities',
        icon: Icons.how_to_reg_rounded,
        iconBackground: AppDesignTokens.overviewIconBackground,
        iconColor: AppDesignTokens.primaryBlueAccent,
        modules: _operationsModules(),
      ),
    ].whereType<DashboardManagementGroup>().toList();
  }

  bool get _canSeeLeaveBadge =>
      role.isAdmin ||
      role.isDirector ||
      role.isCenterCoordinator ||
      role.isCenterManager ||
      role.isProjectHead;

  DashboardManagementGroup? _group({
    required String title,
    required String subtitle,
    required IconData icon,
    required Color iconBackground,
    required Color iconColor,
    required List<DashboardManagementModule> modules,
    int? badgeCount,
  }) {
    if (modules.isEmpty) return null;
    return DashboardManagementGroup(
      title: title,
      subtitle: subtitle,
      icon: icon,
      iconBackground: iconBackground,
      iconColor: iconColor,
      modules: modules,
      badgeCount: badgeCount,
    );
  }

  List<DashboardManagementModule> _centerModules() {
    final modules = <DashboardManagementModule>[];
    if (RoutePermissions.canAccessPath('/student-batches', role) &&
        (!role.isEmployee || const {'trainer', 'mis'}.contains(staffRole))) {
      modules.add(
        const DashboardManagementModule(
          title: 'Student Management',
          subtitle: 'Students and batches',
          path: '/student-batches',
          icon: Icons.groups_outlined,
        ),
      );
      modules.add(
        const DashboardManagementModule(
          title: 'Batch Management',
          subtitle: 'Assigned batches',
          path: '/student-batches',
          icon: Icons.view_module_outlined,
        ),
      );
    }
    if (RoutePermissions.canAccessPath('/assets', role)) {
      modules.add(
        const DashboardManagementModule(
          title: 'Assets & Equipment',
          subtitle: 'Register, allocation and repair',
          path: '/assets',
          icon: Icons.inventory_2_outlined,
        ),
      );
    }
    if (inspectionModuleVisible(data) &&
        RoutePermissions.canAccessPath('/inspections', role)) {
      modules.add(
        DashboardManagementModule(
          title: role.isEmployee ? 'Centre Inspection' : 'Center Inspection',
          subtitle: 'Inspection modules',
          path: '/inspections',
          icon: Icons.fact_check_outlined,
        ),
      );
    }
    return modules;
  }

  List<DashboardManagementModule> _financeModules() {
    final modules = <DashboardManagementModule>[];
    final walletPath = _walletPath;
    if (walletPath != null) {
      modules.add(
        DashboardManagementModule(
          title: 'Center Wallets',
          subtitle: 'View balances',
          path: walletPath,
          icon: Icons.account_balance_wallet_outlined,
        ),
      );
    }
    final expensePath = expensesPath;
    if (expensePath != null) {
      modules.add(
        DashboardManagementModule(
          title: 'Expenses',
          subtitle: 'Claims and payments',
          path: expensePath,
          icon: Icons.receipt_long_rounded,
        ),
      );
    }
    if (RoutePermissions.canAccessPath('/payroll', role)) {
      modules.add(
        const DashboardManagementModule(
          title: 'Payroll',
          subtitle: 'Salary and approvals',
          path: '/payroll',
          icon: Icons.payments_outlined,
        ),
      );
    }
    return modules;
  }

  String? get _walletPath {
    if (role.canAccessDirectorRoutes()) return '/director/wallets';
    if (role.isFinanceTeam) return '/finance/wallets';
    if (role.isCenterManager) return withCenterId('/manager/wallet', centerId);
    if (role.isProjectHead) return '/project-manager/wallets';
    return null;
  }

  List<DashboardManagementModule> _hrModules() {
    final modules = <DashboardManagementModule>[];
    final attendance = attendancePath;
    if (attendance != null) {
      modules.add(
        DashboardManagementModule(
          title: 'Attendance Register',
          subtitle: 'Daily attendance',
          path: attendance,
          icon: Icons.event_available_rounded,
        ),
      );
    } else if (role.canAccessOwnAttendance()) {
      modules.add(
        const DashboardManagementModule(
          title: 'Attendance Register',
          subtitle: 'Mark and review attendance',
          path: '/attendance',
          icon: Icons.event_available_rounded,
        ),
      );
    }
    final leavePath = _leavePath;
    if (leavePath != null) {
      modules.add(
        DashboardManagementModule(
          title: 'Leave Management',
          subtitle: 'Leave requests',
          path: leavePath,
          icon: Icons.event_note_rounded,
        ),
      );
    }
    return modules;
  }

  String? get _leavePath {
    if (RoutePermissions.canAccessPath('/leave-management', role)) {
      return '/leave-management';
    }
    if (role.isEmployee) return '/leaves';
    if (role.isCenterManager || role.isQaTeam) {
      return withCenterId('/manager/leaves', centerId);
    }
    if (role.canAccessDirectorRoutes()) {
      return withCenterId('/director/leaves', centerId);
    }
    return null;
  }

  List<DashboardManagementModule> _taskModules() {
    final modules = <DashboardManagementModule>[];
    if (RoutePermissions.canAccessPath('/tasks/mine', role)) {
      modules.add(
        const DashboardManagementModule(
          title: 'My Task',
          subtitle: 'Tasks assigned to you',
          path: '/tasks/mine',
          icon: Icons.task_alt_rounded,
        ),
      );
    }
    if (RoutePermissions.canAccessPath('/tasks/assign', role)) {
      modules.add(
        const DashboardManagementModule(
          title: 'Assign Task',
          subtitle: 'Assign work to the team',
          path: '/tasks/assign',
          icon: Icons.assignment_ind_outlined,
        ),
      );
    }
    if (RoutePermissions.canAccessPath('/tasks/assigned', role)) {
      modules.add(
        const DashboardManagementModule(
          title: 'Assigned Task',
          subtitle: 'Track assigned work',
          path: '/tasks/assigned',
          icon: Icons.assignment_turned_in_outlined,
        ),
      );
    }
    return modules;
  }

  List<DashboardManagementModule> _operationsModules() {
    final modules = <DashboardManagementModule>[];
    if (role.isProjectHead) {
      modules.add(
        const DashboardManagementModule(
          title: 'My Projects',
          subtitle: 'Assigned projects',
          path: '/project-manager/projects',
          icon: Icons.work_outline_rounded,
        ),
      );
      modules.add(
        const DashboardManagementModule(
          title: 'Project Reports',
          subtitle: 'Project and center performance',
          path: '/project-manager/projects',
          icon: Icons.insights_rounded,
        ),
      );
    }
    if (role.isEmployee &&
        const {
          'food_hostel_supervisor',
          'q_team',
          'counsellor',
          'receptionist',
          'placement_officer',
          'warden',
          'watchman',
        }.contains(staffRole) ==
            false) {
      modules.add(
        const DashboardManagementModule(
          title: 'Admissions',
          subtitle: 'Add and track admissions',
          path: '/admissions',
          icon: Icons.how_to_reg_rounded,
        ),
      );
      modules.add(
        const DashboardManagementModule(
          title: 'My Targets',
          subtitle: 'Targets and performance',
          path: '/admissions/targets',
          icon: Icons.flag_rounded,
        ),
      );
    } else if (role.canAccessDirectorRoutes()) {
      modules.add(
        DashboardManagementModule(
          title: 'Admissions',
          subtitle: 'Confirmed admissions',
          path: centerId != null
              ? withCenterId('/director/admissions?status=confirmed', centerId)
              : '/director/admissions',
          icon: Icons.how_to_reg_rounded,
        ),
      );
    } else if (role.isCenterManager) {
      modules.add(
        DashboardManagementModule(
          title: 'Admissions',
          subtitle: 'Review field admissions',
          path: withCenterId('/manager/admissions', centerId),
          icon: Icons.how_to_reg_rounded,
        ),
      );
      modules.add(
        DashboardManagementModule(
          title: 'Admission Targets',
          subtitle: 'Set employee targets',
          path: withCenterId('/manager/admission-targets', centerId),
          icon: Icons.flag_rounded,
        ),
      );
    } else if (role.isProjectHead) {
      modules.add(
        const DashboardManagementModule(
          title: 'Admissions',
          subtitle: 'Confirmed admissions',
          path: '/project-manager/admissions',
          icon: Icons.how_to_reg_rounded,
        ),
      );
      modules.add(
        const DashboardManagementModule(
          title: 'Target Achievement',
          subtitle: 'Confirmed vs target',
          path: '/project-manager/admission-targets',
          icon: Icons.track_changes_rounded,
        ),
      );
    } else if (role.isQaTeam) {
      modules.add(
        const DashboardManagementModule(
          title: 'Admissions',
          subtitle: 'Review field admissions',
          path: '/manager/admissions',
          icon: Icons.how_to_reg_rounded,
        ),
      );
    }

    if (role.isEmployee) {
      modules.add(
        const DashboardManagementModule(
          title: 'Field Activities',
          subtitle: 'Add and view field work',
          path: '/field-activities',
          icon: Icons.photo_camera_outlined,
        ),
      );
    } else if (role.canAccessDirectorRoutes()) {
      modules.add(
        DashboardManagementModule(
          title: 'Field Activities',
          subtitle: 'Captured today',
          path: withCenterId('/director/field-activities?period=today', centerId),
          icon: Icons.photo_camera_outlined,
        ),
      );
    } else if (role.isCenterManager) {
      modules.add(
        DashboardManagementModule(
          title: 'Field Activities',
          subtitle: 'Mobilizer and employee field work',
          path: withCenterId('/manager/field-activities?period=today', centerId),
          icon: Icons.photo_camera_outlined,
        ),
      );
      modules.add(
        DashboardManagementModule(
          title: 'Reports',
          subtitle: 'Assigned-center reports',
          path: withCenterId('/manager/reports', centerId),
          icon: Icons.analytics_rounded,
        ),
      );
    }
    return modules;
  }
}
