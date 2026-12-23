import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

const _tabs = [('pending', 'Pending'), ('approved', 'Approved'), ('rejected', 'Rejected')];

/// Approver view: opens straight on submitted salary sheets. Generation lives
/// only on the Center Manager's Generate Salary screen.
class PayrollApprovalsScreen extends StatefulWidget {
  const PayrollApprovalsScreen({super.key});

  @override
  State<PayrollApprovalsScreen> createState() => _PayrollApprovalsScreenState();
}

class _PayrollApprovalsScreenState extends State<PayrollApprovalsScreen> {
  List<dynamic> _centers = const [];

  @override
  void initState() {
    super.initState();
    _loadCenters();
  }

  Future<void> _loadCenters() async {
    try {
      final api = await PayrollApi.create();
      final dashboard = await api.dashboard();
      if (!mounted) return;
      setState(() => _centers = (dashboard['centers'] as List?) ?? const []);
    } catch (_) {
      // The lists below report their own errors.
    }
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: _tabs.length,
      child: PgPageScaffold(
        title: 'Salary Approvals',
        showBack: true,
        bottom: TabBar(tabs: [for (final tab in _tabs) Tab(text: tab.$2)]),
        body: TabBarView(
          children: [for (final tab in _tabs) _RunList(key: ValueKey('${tab.$1}-${_centers.length}'), tab: tab.$1, centers: _centers)],
        ),
      ),
    );
  }
}

class _RunList extends StatefulWidget {
  const _RunList({super.key, required this.tab, required this.centers});
  final String tab;
  final List<dynamic> centers;

  @override
  State<_RunList> createState() => _RunListState();
}

class _RunListState extends State<_RunList> with AutomaticKeepAliveClientMixin {
  List<Map<String, dynamic>> _rows = [];
  bool _loading = true;
  String? _error;
  int? _centerId;

  @override
  bool get wantKeepAlive => true;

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
      final rows = await api.runs(tab: widget.tab, centerId: _centerId);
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

  @override
  Widget build(BuildContext context) {
    super.build(context);
    final centers = widget.centers.whereType<Map>().toList();
    return PayrollAsyncList(
      loading: _loading,
      error: _error,
      rows: _rows,
      onRefresh: _load,
      emptyMessage: switch (widget.tab) {
        'pending' => 'No salary sheets are waiting for approval.',
        'approved' => 'No approved salary sheets yet.',
        _ => 'No rejected or returned salary sheets.',
      },
      header: centers.length > 1
          ? Padding(
              padding: const EdgeInsets.only(bottom: AppSpacing.sm),
              child: PayrollCenterDropdown(
                centers: centers,
                centerId: _centerId,
                onChanged: (value) {
                  _centerId = value;
                  _load();
                },
              ),
            )
          : null,
      itemBuilder: (context, row) => PayrollRunCard(
        row: row,
        onTap: () async {
          await context.push('/payroll/runs/${row['id']}');
          if (mounted) _load();
        },
      ),
    );
  }
}

class PayrollRunCard extends StatelessWidget {
  const PayrollRunCard({super.key, required this.row, required this.onTap});
  final Map<String, dynamic> row;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final month = payrollInt(row['month']).clamp(1, 12);
    return PgCard(
      onTap: onTap,
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  '${row['center_name'] ?? 'Center'}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              PayrollStatusBadge(row: row),
            ],
          ),
          Text(
            '${payrollMonthLabel(month, payrollInt(row['year']))} · ${row['employees'] ?? 0} employees',
            style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(child: PayrollStatTile(label: 'Gross', value: payrollMoney(row['gross']))),
              const SizedBox(width: 6),
              Expanded(child: PayrollStatTile(label: 'Deductions', value: payrollMoney(row['deductions']), color: AppColors.error)),
              const SizedBox(width: 6),
              Expanded(child: PayrollStatTile(label: 'Net', value: payrollMoney(row['net_payable']), color: AppColors.success)),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            row['submitted_at'] == null
                ? 'Not submitted yet'
                : 'Submitted by ${row['submitted_by'] ?? '—'} · ${payrollDateTime(row['submitted_at'])}',
            style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
          ),
          if (row['can_decide'] == true)
            const Padding(
              padding: EdgeInsets.only(top: 4),
              child: Text('Awaiting your decision · tap to review', style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600, fontSize: 12)),
            )
          else
            PayrollPendingWith(row: row),
        ],
      ),
    );
  }
}

/// Employee-wise salary sheet review with stage-aware actions.
class PayrollRunDetailScreen extends StatefulWidget {
  const PayrollRunDetailScreen({super.key, required this.runId});
  final int runId;

  @override
  State<PayrollRunDetailScreen> createState() => _PayrollRunDetailScreenState();
}

class _PayrollRunDetailScreenState extends State<PayrollRunDetailScreen> {
  Map<String, dynamic> _run = {};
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
      final run = await api.showRun(widget.runId);
      if (!mounted) return;
      setState(() {
        _run = run;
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

  Future<void> _decide(String decision, String? reason) async {
    try {
      final api = await PayrollApi.create();
      await api.decideRun(widget.runId, decision, reason: reason);
      if (!mounted) return;
      payrollToast(context, switch (decision) {
        'approve' => 'Salary sheet approved.',
        'return' => 'Salary sheet returned for revision.',
        _ => 'Salary sheet rejected.',
      });
    } catch (error) {
      if (mounted) payrollToast(context, PayrollApi.errorMessage(error), error: true);
    }
    await _load();
  }

  @override
  Widget build(BuildContext context) {
    final summary = _run['summary'] is Map ? Map<String, dynamic>.from(_run['summary'] as Map) : <String, dynamic>{};
    final lines = (_run['lines'] as List?)?.whereType<Map>().map((l) => Map<String, dynamic>.from(l)).toList() ?? const [];
    return PgPageScaffold(
      title: 'Salary Sheet',
      showBack: true,
      body: _loading
          ? const PgLoadingState()
          : _error != null
              ? PgErrorState(message: _error!, onRetry: _load)
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(AppSpacing.screenPadding),
                    children: [
                      PayrollRunSummaryCard(summary: summary),
                      const SizedBox(height: AppSpacing.sm),
                      if (summary['can_decide'] == true) ...[
                        PgCard(
                          padding: const EdgeInsets.all(12),
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.stretch,
                            children: [
                              const Text('Review the employee lines below before deciding.', style: TextStyle(fontSize: 12, color: AppColors.textSecondary)),
                              const SizedBox(height: 8),
                              PayrollDecisionBar(allowReturn: true, onDecide: _decide),
                            ],
                          ),
                        ),
                        const SizedBox(height: AppSpacing.sm),
                      ],
                      Text('Employees (${lines.length})', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 6),
                      if (lines.isEmpty) const PgEmptyState(message: 'This salary sheet has no employee lines.'),
                      for (final line in lines) ...[
                        PayrollLineTile(line: line),
                        const SizedBox(height: 6),
                      ],
                      const SizedBox(height: AppSpacing.sm),
                      PgCard(
                        padding: const EdgeInsets.all(12),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text('Approval history', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                            const SizedBox(height: 8),
                            PayrollTimeline(row: summary),
                          ],
                        ),
                      ),
                    ],
                  ),
                ),
    );
  }
}

class PayrollRunSummaryCard extends StatelessWidget {
  const PayrollRunSummaryCard({super.key, required this.summary});
  final Map<String, dynamic> summary;

  @override
  Widget build(BuildContext context) {
    final month = payrollInt(summary['month']).clamp(1, 12);
    return PgCard(
      padding: const EdgeInsets.all(12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text('${summary['center_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
              ),
              PayrollStatusBadge(row: summary),
            ],
          ),
          Text(payrollMonthLabel(month, payrollInt(summary['year'])), style: const TextStyle(color: AppColors.textSecondary)),
          const SizedBox(height: 8),
          LayoutBuilder(
            builder: (context, constraints) {
              final width = (constraints.maxWidth - 12) / 3;
              final tiles = [
                ('Employees', '${summary['employees'] ?? 0}', null),
                ('Gross', payrollMoney(summary['gross']), null),
                ('Deductions', payrollMoney(summary['deductions']), AppColors.error),
                ('Advance recovery', payrollMoney(summary['advance_recovery']), null),
                ('Net payable', payrollMoney(summary['net_payable']), AppColors.success),
                ('Payment', switch ('${summary['payment_status']}') {
                  'paid' => 'Paid',
                  'partially_paid' => 'Partially paid',
                  'pending_payment' => 'Pending',
                  _ => '—',
                }, null),
              ];
              return Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [for (final t in tiles) SizedBox(width: width, child: PayrollStatTile(label: t.$1, value: t.$2, color: t.$3))],
              );
            },
          ),
          const SizedBox(height: 8),
          PayrollInfoRow('Submitted by', [summary['submitted_by'], summary['submitted_by_role']].whereType<Object>().join(' · ')),
          PayrollInfoRow('Submitted on', payrollDateTime(summary['submitted_at'])),
          PayrollPendingWith(row: summary),
        ],
      ),
    );
  }
}

class PayrollLineTile extends StatelessWidget {
  const PayrollLineTile({super.key, required this.line, this.onAdjust});
  final Map<String, dynamic> line;
  final VoidCallback? onAdjust;

  @override
  Widget build(BuildContext context) {
    final snapshot = line['snapshot'] is Map ? line['snapshot'] as Map : const {};
    final deductions = (double.tryParse('${line['attendance_deduction'] ?? 0}') ?? 0) +
        (double.tryParse('${line['statutory_deduction'] ?? 0}') ?? 0) +
        (double.tryParse('${line['other_deductions'] ?? 0}') ?? 0);
    final missing = snapshot['missing_salary'] == true;
    return PgCard(
      padding: const EdgeInsets.all(10),
      child: Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          tilePadding: EdgeInsets.zero,
          childrenPadding: EdgeInsets.zero,
          dense: true,
          title: Text('${line['employee_name'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w600)),
          subtitle: Text(
            missing ? 'Salary structure missing' : 'Net ${payrollMoney(line['net_payable'])} · ${snapshot['payable_days'] ?? '—'} payable days',
            style: TextStyle(fontSize: 12, color: missing ? AppColors.error : AppColors.textSecondary),
          ),
          children: [
            PayrollInfoRow('Designation', '${line['designation'] ?? ''}'),
            PayrollInfoRow('Monthly gross', payrollMoney(line['monthly_gross'])),
            PayrollInfoRow('Present / Half', '${snapshot['present_days'] ?? 0} / ${snapshot['half_days'] ?? 0}'),
            PayrollInfoRow('Absent / Leave', '${snapshot['absent_days'] ?? 0} / ${(num.tryParse('${snapshot['paid_leave_days'] ?? 0}') ?? 0) + (num.tryParse('${snapshot['unpaid_leave_days'] ?? 0}') ?? 0)}'),
            PayrollInfoRow('Earned salary', payrollMoney(line['earned_salary'])),
            PayrollInfoRow('Incentive / Bonus', '${payrollMoney(line['incentive'])} / ${payrollMoney(line['bonus'])}'),
            PayrollInfoRow('Deductions', payrollMoney(deductions)),
            PayrollInfoRow('Advance recovery', payrollMoney(line['advance_recovery'])),
            PayrollInfoRow('Net payable', payrollMoney(line['net_payable'])),
            PayrollInfoRow('Payment', '${line['payment_status'] ?? ''}'),
            if (line['adjustment_reason'] != null) PayrollInfoRow('Adjustment note', '${line['adjustment_reason']}'),
            if (onAdjust != null)
              Align(
                alignment: Alignment.centerRight,
                child: TextButton.icon(onPressed: onAdjust, icon: const Icon(Icons.edit_outlined, size: 18), label: const Text('Edit adjustment')),
              ),
          ],
        ),
      ),
    );
  }
}
