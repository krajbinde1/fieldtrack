import 'dart:io';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/dashboard/dashboard_layout.dart';
import '../../../core/widgets/dashboard/dashboard_module_card.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

class PayrollModule {
  const PayrollModule({
    required this.title,
    required this.subtitle,
    required this.path,
    required this.icon,
    required this.color,
    required this.background,
    this.countKey,
  });

  final String title;
  final String subtitle;
  final String path;
  final IconData icon;
  final Color color;
  final Color background;

  /// Key inside the dashboard `awaiting_me` map shown as the card metric.
  final String? countKey;
}

/// Payroll modules per role. Full & Final Settlement is intentionally not
/// offered on mobile; it stays available to the web panel and backend.
List<PayrollModule> payrollModulesFor(UserRole role) {
  if (role.isEmployee) {
    return const [
      PayrollModule(title: 'My Salary Slips', subtitle: 'Paid salary slips', path: '/payroll/slips', icon: Icons.receipt_long_rounded, color: Color(0xFF1D4ED8), background: Color(0xFFDBEAFE)),
      PayrollModule(title: 'Salary Advance', subtitle: 'Request and track', path: '/payroll/advances', icon: Icons.request_quote_outlined, color: Color(0xFF0F766E), background: Color(0xFFCCFBF1)),
    ];
  }
  if (role.isCenterManager) {
    return const [
      PayrollModule(title: 'Generate Salary', subtitle: 'Draft, review, submit', path: '/payroll/generate', icon: Icons.calculate_outlined, color: Color(0xFF1D4ED8), background: Color(0xFFDBEAFE)),
      PayrollModule(title: 'Attendance Correction', subtitle: 'Submit and track', path: '/payroll/corrections', icon: Icons.edit_calendar_outlined, color: Color(0xFF7C3AED), background: Color(0xFFEDE9FE)),
      PayrollModule(title: 'Salary Advance', subtitle: 'Request for employees', path: '/payroll/advances', icon: Icons.request_quote_outlined, color: Color(0xFF0F766E), background: Color(0xFFCCFBF1)),
      PayrollModule(title: 'Approval Tracking', subtitle: 'Track submitted requests', path: '/payroll/tracking', icon: Icons.timeline_rounded, color: Color(0xFFB45309), background: Color(0xFFFFF7ED)),
      PayrollModule(title: 'Salary History', subtitle: 'Previous salary sheets', path: '/payroll/history', icon: Icons.history_rounded, color: Color(0xFF1D4ED8), background: Color(0xFFDBEAFE)),
      PayrollModule(title: 'Payroll Reports', subtitle: 'Center salary totals', path: '/payroll/reports', icon: Icons.bar_chart_rounded, color: Color(0xFF0F766E), background: Color(0xFFCCFBF1)),
    ];
  }
  return const [
    PayrollModule(title: 'Attendance Corrections', subtitle: 'Awaiting your decision', path: '/payroll/corrections', icon: Icons.edit_calendar_outlined, color: Color(0xFF7C3AED), background: Color(0xFFEDE9FE), countKey: 'corrections'),
    PayrollModule(title: 'Salary Approvals', subtitle: 'Submitted salary sheets', path: '/payroll/approvals', icon: Icons.fact_check_outlined, color: Color(0xFF1D4ED8), background: Color(0xFFDBEAFE), countKey: 'runs'),
    PayrollModule(title: 'Salary Advances', subtitle: 'Advance requests', path: '/payroll/advances', icon: Icons.request_quote_outlined, color: Color(0xFF0F766E), background: Color(0xFFCCFBF1), countKey: 'advances'),
    PayrollModule(title: 'Approval History', subtitle: 'Tracking & timeline', path: '/payroll/tracking', icon: Icons.timeline_rounded, color: Color(0xFFB45309), background: Color(0xFFFFF7ED)),
    PayrollModule(title: 'Payroll Reports', subtitle: 'Center salary totals', path: '/payroll/reports', icon: Icons.bar_chart_rounded, color: Color(0xFF0F766E), background: Color(0xFFCCFBF1)),
  ];
}

class PayrollHubScreen extends StatefulWidget {
  const PayrollHubScreen({super.key});

  @override
  State<PayrollHubScreen> createState() => _PayrollHubScreenState();
}

class _PayrollHubScreenState extends State<PayrollHubScreen> {
  UserRole? _role;
  Map<String, dynamic> _summary = {};
  bool _loading = true;
  String? _error;
  late int _month;
  late int _year;
  int? _centerId;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _month = now.month;
    _year = now.year;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    final session = await SessionStore().read();
    final role = UserRole.fromValue(session?.user.role);
    try {
      final api = await PayrollApi.create();
      final summary = await api.dashboard(month: _month, year: _year, centerId: _centerId);
      if (!mounted) return;
      setState(() {
        _role = role;
        _summary = summary;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _role = role;
        _error = PayrollApi.errorMessage(error);
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final role = _role;
    final modules = role == null ? const <PayrollModule>[] : payrollModulesFor(role);
    final awaiting = _summary['awaiting_me'] is Map ? Map<String, dynamic>.from(_summary['awaiting_me'] as Map) : const <String, dynamic>{};
    final showSummary = role != null && !role.isEmployee;
    return PgPageScaffold(
      title: role?.isEmployee == true ? 'My Salary' : 'Payroll Management',
      showBack: true,
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(AppSpacing.screenPadding),
          children: [
            if (showSummary) ...[
              PayrollPeriodBar(
                month: _month,
                year: _year,
                centers: (_summary['centers'] as List?) ?? const [],
                centerId: _centerId,
                onPeriod: (month, year) {
                  _month = month;
                  _year = year;
                  _load();
                },
                onCenter: (value) {
                  _centerId = value;
                  _load();
                },
              ),
              const SizedBox(height: AppSpacing.sm),
            ],
            if (_loading && role == null)
              const PgLoadingState(height: 200)
            else ...[
              if (_error != null) ...[
                PgErrorState(message: _error!, onRetry: _load),
                const SizedBox(height: AppSpacing.sm),
              ],
              if (showSummary && _error == null) ...[
                _SummaryGrid(summary: _summary, loading: _loading),
                const SizedBox(height: AppSpacing.md),
              ],
              DashboardModuleGrid(
                itemCount: modules.length,
                withMetric: modules.any((m) => m.countKey != null),
                itemBuilder: (context, index) {
                  final module = modules[index];
                  final count = module.countKey == null ? null : payrollInt(awaiting[module.countKey]);
                  return DashboardModuleCard(
                    metric: count == null ? null : '$count',
                    data: DashboardModuleCardData(
                      icon: Icon(module.icon),
                      title: module.title,
                      subtitle: count == null ? module.subtitle : (count == 0 ? 'Nothing pending' : '$count awaiting you'),
                      accent: module.color,
                      background: module.background,
                    ),
                    onTap: () async {
                      await context.push(module.path);
                      if (mounted) _load();
                    },
                  );
                },
              ),
              if (role?.isProjectHead == true || role?.isCenterCoordinator == true) ...[
                const SizedBox(height: AppSpacing.md),
                const Text(
                  'Center Coordinator and Project Manager share the center-level approval. When either one approves, the request moves to the Director.',
                  style: TextStyle(color: AppColors.textSecondary, fontSize: 12),
                ),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

class _SummaryGrid extends StatelessWidget {
  const _SummaryGrid({required this.summary, required this.loading});
  final Map<String, dynamic> summary;
  final bool loading;

  @override
  Widget build(BuildContext context) {
    final tiles = [
      ('Employees', '${summary['total_employees'] ?? 0}', null),
      ('Gross salary', payrollMoney(summary['total_gross_salary']), null),
      ('Deductions', payrollMoney((double.tryParse('${summary['total_attendance_deductions'] ?? 0}') ?? 0) + (double.tryParse('${summary['total_other_deductions'] ?? 0}') ?? 0)), AppColors.error),
      ('Advance recovery', payrollMoney(summary['total_advance_recovery']), null),
      ('Net payable', payrollMoney(summary['total_net_payable']), AppColors.success),
      ('Pending payments', '${summary['pending_salary_payments'] ?? 0}', AppColors.pendingFg),
    ];
    return Opacity(
      opacity: loading ? 0.5 : 1,
      child: LayoutBuilder(
        builder: (context, constraints) {
          final columns = constraints.maxWidth >= 300 ? 3 : 2;
          final width = (constraints.maxWidth - (columns - 1) * 8) / columns;
          return Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              for (final tile in tiles)
                SizedBox(width: width, child: PayrollStatTile(label: tile.$1, value: tile.$2, color: tile.$3)),
            ],
          );
        },
      ),
    );
  }
}

class PayrollSlipsScreen extends StatefulWidget {
  const PayrollSlipsScreen({super.key});

  @override
  State<PayrollSlipsScreen> createState() => _PayrollSlipsScreenState();
}

class _PayrollSlipsScreenState extends State<PayrollSlipsScreen> {
  List<Map<String, dynamic>> _rows = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = await PayrollApi.create();
      final rows = await api.slips();
      if (!mounted) return;
      setState(() {
        _rows = rows;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = PayrollApi.errorMessage(error);
        _loading = false;
      });
    }
  }

  Future<void> _open(Map<String, dynamic> row) async {
    try {
      final api = await PayrollApi.create();
      final bytes = await api.slipPdf(int.parse('${row['id']}'));
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/${row['slip_number'] ?? 'salary-slip'}.pdf');
      await file.writeAsBytes(bytes, flush: true);
      await OpenFilex.open(file.path);
    } catch (error) {
      if (mounted) payrollToast(context, PayrollApi.errorMessage(error), error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'My Salary Slips',
      showBack: true,
      body: PayrollAsyncList(
        loading: _loading,
        error: _error,
        rows: _rows,
        emptyMessage: 'No paid salary slips yet.',
        onRefresh: _load,
        itemBuilder: (context, row) => PgCard(
          padding: EdgeInsets.zero,
          child: ListTile(
            title: Text(payrollMonthLabel(payrollInt(row['month']).clamp(1, 12), payrollInt(row['year']))),
            subtitle: Text('Net ${payrollMoney(row['net_payable'])} · ${row['payment_status']}'),
            trailing: const Icon(Icons.picture_as_pdf_outlined),
            onTap: () => _open(row),
          ),
        ),
      ),
    );
  }
}
