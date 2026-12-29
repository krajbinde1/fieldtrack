import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_design_tokens.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/routing/center_scope.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../../core/widgets/design/pg_welcome_card.dart';
import '../../auth/providers/auth_controller.dart';
import '../../dashboard/screens/dashboard_module_group_screen.dart';
import '../../../core/widgets/dashboard/dashboard_layout.dart';
import '../../../core/widgets/dashboard/dashboard_module_card.dart';
import '../widgets/center_financial_overview_panel.dart';
class DirectorDashboardScreen extends StatefulWidget {
  const DirectorDashboardScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<DirectorDashboardScreen> createState() =>
      _DirectorDashboardScreenState();
}

class _DirectorDashboardScreenState extends State<DirectorDashboardScreen> {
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

  Future<void> _refresh() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  Future<void> _openGroup(DashboardModuleGroupArgs group) async {
    await context.push(dashboardModuleGroupPath, extra: group);
    if (!mounted) return;
    await _refresh();
  }

  Future<void> _open(String path) async {
    await context.push(path);
    if (!mounted) return;
    await _refresh();
  }

  @override
  Widget build(BuildContext context) {
    final session = widget.auth.session;
    final displayName = session?.displayName.trim() ?? '';
    final name = displayName.isNotEmpty ? displayName : widget.auth.userRole.label;

    return PgPageScaffold(
      auth: widget.auth,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          return RefreshIndicator(
            onRefresh: _refresh,
            child: DirectorDashboardView(
              name: name,
              role: widget.auth.userRole,
              data: snapshot.data ?? const {},
              onOpen: _open,
              onOpenGroup: _openGroup,
            ),
          );
        },
      ),
    );
  }
}

class DirectorDashboardView extends StatelessWidget {
  const DirectorDashboardView({
    super.key,
    required this.name,
    required this.role,
    required this.data,
    required this.onOpen,
    this.onOpenGroup,
    this.centerId,
    this.centerName,
    this.centerManagerName,
    this.schemeName,
    this.auth,
    this.financialRefreshSignal = 0,
    this.financialApiPrefix = 'director',
  });

  final String name;
  final UserRole role;
  final Map<String, dynamic> data;
  final int? centerId;
  final String? centerName;
  final String? centerManagerName;
  final String? schemeName;
  final AuthController? auth;
  final int financialRefreshSignal;
  final String financialApiPrefix;
  final ValueChanged<String> onOpen;
  final ValueChanged<DashboardModuleGroupArgs>? onOpenGroup;

  bool get _centerScoped => centerId != null;

  String _path(String path) => withCenterId(path, centerId);

  void _openTile(_DirectorTile tile) {
    if (tile.children.length >= 2) {
      onOpenGroup?.call(
        DashboardModuleGroupArgs(title: tile.label, links: tile.children),
      );
      return;
    }
    onOpen(tile.path);
  }

  List<_DirectorTile> _taskTiles() {
    if (!role.isDirector && !role.isCenterCoordinator) return const [];
    final tasks = <_DirectorTile>[
      _DirectorTile(
        icon: const Icon(Icons.checklist_rounded),
        label: 'Task Management',
        subtitle: 'Assign, share, and monitor',
        path: '/tasks',
        color: const Color(0xFF0F766E),
        background: const Color(0xFFE6F7F1),
      ),
    ];
    return groupedDashboardModules(tasks, (grouped) {
      return _DirectorTile(
        icon: const Icon(Icons.checklist_rounded),
        label: 'My Tasks',
        subtitle: 'Assign & track',
        path: '',
        color: AppColors.primary,
        background: const Color(0xFFE8F1FF),
        children: [
          for (final tile in grouped)
            DashboardModuleLink(
              icon: tile.icon,
              label: tile.label,
              subtitle: tile.subtitle,
              path: tile.path,
              color: tile.color,
              background: tile.background,
            ),
        ],
      );
    });
  }

  int _count(String key) {
    final value = data[key];
    if (value is int) return value;
    if (value is num) return value.toInt();
    return int.tryParse('$value') ?? 0;
  }

  List<_DirectorTile> get _tiles {
    final employees = _count('employees');
    final punchedIn = _count('punched_in_today');
    final pendingLeave = _count('pending_leaves');
    final confirmed = _count('confirmed_admissions');
    final confirmedFromCounts = data['admission_counts'];
    final confirmedCount = confirmed > 0
        ? confirmed
        : (confirmedFromCounts is Map
            ? int.tryParse('${confirmedFromCounts['confirmed'] ?? 0}') ?? 0
            : 0);

    return [
      if (!_centerScoped)
        _DirectorTile(
          icon: const Icon(Icons.apartment_rounded),
          label: 'Total Centers',
          subtitle: 'Active centers',
          metric:
              '${_count('active_centers') == 0 && _count('centers') > 0 ? _count('centers') : _count('active_centers')}',
          path: '/director/centers',
          color: const Color(0xFF0369A1),
          background: const Color(0xFFE0F2FE),
        ),
      _DirectorTile(
        icon: const Icon(Icons.groups_rounded),
        label: 'Employees',
        subtitle: 'Team members',
        metric: '$employees',
        path: _path('/director/employees'),
        color: const Color(0xFF2563EB),
        background: const Color(0xFFE8F1FF),
      ),
      _DirectorTile(
        icon: const Icon(Icons.fingerprint_rounded),
        label: 'Punched In Today',
        subtitle: 'Attendance today',
        metric: '$punchedIn / $employees',
        path: _path('/director/team-attendance'),
        color: const Color(0xFF0F766E),
        background: const Color(0xFFE6F7F1),
      ),
      _DirectorTile(
        icon: const Icon(Icons.route_rounded),
        label: 'Active Routes',
        subtitle: 'Live tracking',
        metric: '${_count('active_routes')}',
        path: _path('/director/route-tracking?active=1'),
        color: const Color(0xFF7C3AED),
        background: const Color(0xFFF0E9FF),
      ),
      if (!_centerScoped && (role.isDirector || role.isAdmin || role.isCenterCoordinator))
        _DirectorTile(
          icon: const Icon(Icons.event_note_rounded),
          label: 'Leave Management',
          subtitle: 'Pending requests',
          metric: '$pendingLeave',
          path: '/leave-management',
          color: const Color(0xFFEA580C),
          background: const Color(0xFFFFF6E5),
        ),
      _DirectorTile(
        icon: const Icon(Icons.account_balance_wallet_outlined),
        label: 'Center Wallets',
        subtitle: 'View balances',
        path: '/director/wallets',
        color: const Color(0xFF064E3B),
        background: const Color(0xFFD1FAE5),
      ),
      ..._taskTiles(),
      if (inspectionModuleVisible(data))
      _DirectorTile(
        icon: const Icon(Icons.fact_check_outlined),
        label: centerInspectionGroupTitle,
        subtitle: centerInspectionGroupSubtitle,
        path: '',
        color: const Color(0xFF18374D),
        background: const Color(0xFFE8EEF2),
        children: centerInspectionGroupLinks,
      ),
      _DirectorTile(
        icon: const Icon(Icons.groups_outlined),
        label: 'Student & Batch Management',
        subtitle: 'Assigned centre students and batches',
        path: '/student-batches',
        color: const Color(0xFF18374D),
        background: const Color(0xFFE8EEF2),
      ),
      _DirectorTile(
        icon: const Icon(Icons.inventory_2_outlined),
        label: 'Asset & Equipment Management',
        subtitle: 'Assigned centre assets and approvals',
        path: '/assets',
        color: const Color(0xFF287D80),
        background: const Color(0xFFE5F3F3),
      ),
      _DirectorTile(
        icon: const Icon(Icons.payments_outlined),
        label: 'Payroll',
        subtitle: 'Manage salary',
        path: '/payroll',
        color: AppColors.primary,
        background: const Color(0xFFE8F1FF),
      ),
      _DirectorTile(
        icon: const Icon(Icons.receipt_long_rounded),
        label: 'Expenses',
        subtitle: 'Payment approvals',
        metric: '${_count('pending_expenses')}',
        path: _path('/director/expenses'),
        color: const Color(0xFFB45309),
        background: const Color(0xFFFFF7ED),
      ),
      _DirectorTile(
        icon: const Icon(Icons.how_to_reg_rounded),
        label: 'Admissions',
        subtitle: 'Confirmed admissions',
        metric: '$confirmedCount',
        path: _centerScoped
            ? _path('/director/admissions?status=confirmed')
            : '/director/admissions',
        color: const Color(0xFF0EA5E9),
        background: const Color(0xFFE0F4FF),
      ),
      _DirectorTile(
        icon: const Icon(Icons.photo_camera_outlined),
        label: 'Field Activities',
        subtitle: 'Captured today',
        metric: '${_count('field_activities_today')}',
        path: _path('/director/field-activities?period=today'),
        color: const Color(0xFF0F766E),
        background: const Color(0xFFE6F7F1),
      ),
    ];
  }

  @override
  Widget build(BuildContext context) {
    return ColoredBox(
      color: const Color(0xFFFAFBFC),
      child: SafeArea(
        bottom: false,
        child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: _centerScoped
            ? const EdgeInsets.fromLTRB(
                AppSpacing.screenPadding,
                AppSpacing.sm,
                AppSpacing.screenPadding,
                AppSpacing.xl,
              )
            : dashboardScrollPadding(context),
        children: [
          if (_centerScoped)
            _DirectorCenterHeader(
              centerName: centerName ?? 'Center',
              schemeName: schemeName,
              managerName: centerManagerName,
            )
          else
            PgWelcomeCard(
              name: name,
              dateLabel: DateFormat('EEEE, d MMM yyyy').format(DateTime.now()),
              role: role.label,
              photoUrl: auth?.session?.profilePhotoUrl,
              prominent: true,
              padding: const EdgeInsets.fromLTRB(20, 22, 20, 22),
              avatarRadius: 36,
            ),
          const SizedBox(height: 12),
          if (data['center_budget'] is Map) ...[
            InkWell(
              onTap: () => onOpen('/center-budget${centerId != null ? '?center_id=$centerId' : ''}'),
              child: Padding(
                padding: const EdgeInsets.only(bottom: 12),
                child: Text(
                  'Available Budget ₹${((data['center_budget'] as Map)['summary'] as Map?)?['available_budget'] ?? '0.00'}',
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
              ),
            ),
          ],
          if (_centerScoped &&
              auth != null &&
              (role.isDirector || role.isCenterCoordinator)) ...[
            CenterFinancialOverviewPanel(
              auth: auth!,
              centerId: centerId!,
              refreshSignal: financialRefreshSignal,
              apiPrefix: financialApiPrefix,
            ),
            const SizedBox(height: 12),
          ],
          if (!_centerScoped &&
              (role.isDirector || role.isAdmin || role.isCenterCoordinator))
            _TotalExpensesCard(data: data, onOpen: onOpen),
          if (role.isDirector || role.isAdmin || role.isCenterCoordinator)
            _InterestSummary(data: data, onOpen: onOpen),
          _DirectorSummaryGrid(
            tiles: _tiles,
            onOpen: _openTile,
          ),
        ],
      ),
      ),
    );
  }
}

class _DirectorCenterHeader extends StatelessWidget {
  const _DirectorCenterHeader({
    required this.centerName,
    this.schemeName,
    this.managerName,
  });

  final String centerName;
  final String? schemeName;
  final String? managerName;

  @override
  Widget build(BuildContext context) {
    final scheme = schemeName?.trim() ?? '';
    final manager = managerName?.trim() ?? '';
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 20),
      decoration: BoxDecoration(
        gradient: AppDesignTokens.brandHeaderGradient,
        borderRadius: BorderRadius.circular(22),
        boxShadow: AppDesignTokens.headerShadow,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Selected Center',
            style: Theme.of(context).textTheme.labelMedium?.copyWith(
                  color: Colors.white.withValues(alpha: 0.8),
                  fontWeight: FontWeight.w600,
                ),
          ),
          const SizedBox(height: 4),
          Text(
            centerName,
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  color: Colors.white,
                  fontWeight: FontWeight.w800,
                  height: 1.15,
                ),
          ),
          if (scheme.isNotEmpty) ...[
            const SizedBox(height: 4),
            Text(
              scheme,
              style: Theme.of(context).textTheme.bodyMedium?.copyWith(
                    color: Colors.white.withValues(alpha: 0.9),
                    fontWeight: FontWeight.w600,
                  ),
            ),
          ],
          const SizedBox(height: 12),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
            decoration: BoxDecoration(
              color: Colors.white.withValues(alpha: 0.16),
              borderRadius: BorderRadius.circular(14),
            ),
            child: Row(
              children: [
                const Icon(Icons.badge_rounded, color: Colors.white, size: 20),
                const SizedBox(width: 8),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        'Center Manager',
                        style: Theme.of(context).textTheme.labelSmall?.copyWith(
                              color: Colors.white.withValues(alpha: 0.75),
                              fontWeight: FontWeight.w600,
                            ),
                      ),
                      Text(
                        manager.isEmpty ? 'Not assigned' : manager,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: Theme.of(context).textTheme.titleSmall?.copyWith(
                              color: Colors.white,
                              fontWeight: FontWeight.w800,
                            ),
                      ),
                    ],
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

class _DirectorSummaryGrid extends StatelessWidget {
  const _DirectorSummaryGrid({required this.tiles, required this.onOpen});

  final List<_DirectorTile> tiles;
  final ValueChanged<_DirectorTile> onOpen;

  @override
  Widget build(BuildContext context) {
    final hasMetric = tiles.any((tile) => tile.metric != null);
    return DashboardModuleGrid(
      itemCount: tiles.length,
      withMetric: hasMetric,
      itemBuilder: (context, index) {
        final tile = tiles[index];
        return _DirectorSummaryCard(tile: tile, onTap: () => onOpen(tile));
      },
    );
  }
}

class _DirectorSummaryCard extends StatelessWidget {
  const _DirectorSummaryCard({required this.tile, required this.onTap});

  final _DirectorTile tile;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final subtitle = tile.subtitle.isNotEmpty
        ? tile.subtitle
        : (tile.children.isNotEmpty ? '${tile.children.length} shortcuts' : '');
    return DashboardModuleCard(
      metric: tile.metric,
      data: DashboardModuleCardData(
        icon: tile.icon,
        title: tile.label,
        subtitle: subtitle,
        accent: tile.color,
        background: tile.background,
      ),
      onTap: onTap,
    );
  }
}

class _TotalExpensesCard extends StatelessWidget {
  const _TotalExpensesCard({required this.data, required this.onOpen});

  final Map<String, dynamic> data;
  final ValueChanged<String> onOpen;

  @override
  Widget build(BuildContext context) {
    final summary = data['expense_financial_summary'];
    if (summary is! Map) return const SizedBox.shrink();
    final values = Map<String, dynamic>.from(summary);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        onTap: () => onOpen('/expense-financial-summary'),
        child: Container(
          width: double.infinity,
          padding: const EdgeInsets.all(12),
          decoration: BoxDecoration(
            color: const Color(0xFFFEF2F2),
            borderRadius: BorderRadius.circular(12),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('TOTAL EXPENSES', style: TextStyle(fontWeight: FontWeight.w800, color: Color(0xFFB91C1C))),
              const SizedBox(height: 4),
              Text(
                '${values['total_original_expenses'] ?? values['total_expenses'] ?? '₹0.00'}',
                style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: Color(0xFF991B1B)),
              ),
              Text('Original Expenses: ${values['total_original_expenses'] ?? values['total_expenses'] ?? '₹0.00'}'),
              Text('As of ${values['as_of'] ?? ''}'),
            ],
          ),
        ),
      ),
    );
  }
}

class _InterestSummary extends StatelessWidget {
  const _InterestSummary({required this.data, required this.onOpen});

  final Map<String, dynamic> data;
  final ValueChanged<String> onOpen;

  @override
  Widget build(BuildContext context) {
    final budget = data['center_budget'];
    if (budget is! Map) return const SizedBox.shrink();
    final values = Map<String, dynamic>.from((budget['summary'] as Map?) ?? budget);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        onTap: () => onOpen('/center-budget'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Center Budget & Fund Management', style: TextStyle(fontWeight: FontWeight.w800)),
            const SizedBox(height: 6),
            Text('Available budget ₹${values['available_budget'] ?? '0.00'} · Paid expenses ₹${values['total_paid_expenses'] ?? '0.00'}'),
            Text('Outstanding principal ₹${values['outstanding_company_principal'] ?? '0.00'} · Monthly interest ₹${values['current_monthly_interest'] ?? '0.00'}'),
            Text('Income ₹${values['total_income_received'] ?? '0.00'} · Accrued interest ₹${values['total_accrued_interest'] ?? '0.00'}'),
          ],
        ),
      ),
    );
  }
}

class _DirectorTile {
  const _DirectorTile({
    required this.icon,
    required this.label,
    required this.path,
    required this.color,
    required this.background,
    this.subtitle = '',
    this.metric,
    this.children = const [],
  });

  final Widget icon;
  final String label;
  final String subtitle;
  final String? metric;
  final String path;
  final Color color;
  final Color background;
  final List<DashboardModuleLink> children;
}
