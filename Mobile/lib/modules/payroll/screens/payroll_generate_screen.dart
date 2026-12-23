import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';
import 'payroll_approvals_screen.dart';

const _calculatedStatuses = {'salary_calculated', 'draft'};
const _adjustableStatuses = {'draft', 'salary_calculated', 'returned', 'rejected'};

/// Center Manager salary workflow: pick the month, verify attendance,
/// calculate a draft, adjust lines, then submit for center approval.
class PayrollGenerateScreen extends StatefulWidget {
  const PayrollGenerateScreen({super.key});

  @override
  State<PayrollGenerateScreen> createState() => _PayrollGenerateScreenState();
}

class _PayrollGenerateScreenState extends State<PayrollGenerateScreen> {
  late int _month;
  late int _year;
  int? _centerId;
  List<dynamic> _centers = const [];
  Map<String, dynamic>? _summary;
  Map<String, dynamic> _run = {};
  List<Map<String, dynamic>> _attendance = [];
  bool _loading = true;
  bool _working = false;
  String? _error;

  @override
  void initState() {
    super.initState();
    final previous = DateTime(DateTime.now().year, DateTime.now().month - 1);
    _month = previous.month;
    _year = previous.year;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = await PayrollApi.create();
      if (_centers.isEmpty) {
        final dashboard = await api.dashboard();
        _centers = (dashboard['centers'] as List?) ?? const [];
        if (_centers.isNotEmpty) _centerId ??= payrollInt((_centers.first as Map)['id']);
      }
      if (_centerId == null) {
        if (!mounted) return;
        setState(() {
          _loading = false;
          _error = 'No center is assigned to your account.';
        });
        return;
      }
      final runs = await api.runs(centerId: _centerId, month: _month, year: _year);
      final attendance = await api.attendancePreview(_centerId!, _month, _year);
      Map<String, dynamic> run = {};
      Map<String, dynamic>? summary;
      if (runs.isNotEmpty) {
        run = await api.showRun(payrollInt(runs.first['id']));
        summary = run['summary'] is Map ? Map<String, dynamic>.from(run['summary'] as Map) : runs.first;
      }
      if (!mounted) return;
      setState(() {
        _attendance = attendance;
        _run = run;
        _summary = summary;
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

  Future<void> _act(Future<void> Function(PayrollApi api) action, String success) async {
    setState(() => _working = true);
    try {
      final api = await PayrollApi.create();
      await action(api);
      if (mounted) payrollToast(context, success);
    } catch (error) {
      if (mounted) payrollToast(context, PayrollApi.errorMessage(error), error: true);
    } finally {
      if (mounted) setState(() => _working = false);
    }
    await _load();
  }

  Future<void> _calculate() => _act(
        (api) => api.generate(_centerId!, _month, _year),
        'Salary calculated and saved as a draft.',
      );

  Future<void> _submit() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Submit salary sheet'),
        content: const Text('After submission the salary sheet cannot be edited. It goes to the Center Coordinator or Project Manager, then the Director. Continue?'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Submit')),
        ],
      ),
    );
    if (ok != true) return;
    await _act((api) => api.submitRun(payrollInt(_run['id'])), 'Salary sheet submitted for approval.');
  }

  Future<void> _adjust(Map<String, dynamic> line) async {
    final fields = {
      'incentive': TextEditingController(text: '${line['incentive'] ?? 0}'),
      'bonus': TextEditingController(text: '${line['bonus'] ?? 0}'),
      'additional': TextEditingController(text: '${line['additional_earnings'] ?? 0}'),
      'other_deduction': TextEditingController(text: '${line['other_deductions'] ?? 0}'),
      'reason': TextEditingController(text: '${line['adjustment_reason'] ?? ''}'),
    };
    final save = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text('Adjust ${line['employee_name']}'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              for (final entry in const [('incentive', 'Incentive'), ('bonus', 'Bonus'), ('additional', 'Additional earnings'), ('other_deduction', 'Other deduction')])
                TextField(
                  controller: fields[entry.$1],
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: InputDecoration(labelText: entry.$2),
                ),
              TextField(controller: fields['reason'], decoration: const InputDecoration(labelText: 'Reason (required for any amount)')),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Save')),
        ],
      ),
    );
    final body = {for (final entry in fields.entries) entry.key: entry.value.text.trim()};
    for (final controller in fields.values) {
      controller.dispose();
    }
    if (save != true) return;
    await _act((api) => api.adjustLine(payrollInt(line['id']), body), 'Adjustment saved to the draft.');
  }

  @override
  Widget build(BuildContext context) {
    final status = '${_summary?['status'] ?? ''}';
    final lines = (_run['lines'] as List?)?.whereType<Map>().map((l) => Map<String, dynamic>.from(l)).toList() ?? const [];
    final adjustable = _adjustableStatuses.contains(status);
    final canSubmit = _calculatedStatuses.contains(status) && lines.isNotEmpty;
    final submitted = _summary != null && !adjustable && !_calculatedStatuses.contains(status) && _summary?['submitted_at'] != null;
    final missing = lines.where((l) => (l['snapshot'] is Map) && (l['snapshot'] as Map)['missing_salary'] == true).length;
    final pendingCorrections = _attendance.fold<int>(0, (sum, row) => sum + payrollInt(row['corrections']));

    return PgPageScaffold(
      title: 'Generate Salary',
      showBack: true,
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(AppSpacing.screenPadding),
          children: [
            PayrollPeriodBar(
              month: _month,
              year: _year,
              centers: _centers,
              centerId: _centerId,
              allowAllCenters: false,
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
            if (_loading)
              const PgLoadingState(height: 220)
            else if (_error != null)
              PgErrorState(message: _error!, onRetry: _load)
            else ...[
              _StepHeader(number: 1, title: 'Salary sheet status'),
              if (_summary == null)
                const PgCard(
                  padding: EdgeInsets.all(12),
                  child: Text('No salary draft exists for this month yet. Verify attendance below, then calculate the salary.'),
                )
              else
                PayrollRunSummaryCard(summary: _summary!),
              const SizedBox(height: AppSpacing.md),
              _StepHeader(number: 2, title: 'Attendance verification (${_attendance.length} eligible employees)'),
              if (pendingCorrections > 0)
                Padding(
                  padding: const EdgeInsets.only(bottom: 6),
                  child: Text(
                    '$pendingCorrections attendance correction request(s) exist for this month. Pending corrections must be decided before submission.',
                    style: const TextStyle(color: AppColors.warning, fontSize: 12, fontWeight: FontWeight.w600),
                  ),
                ),
              if (_attendance.isEmpty)
                const PgEmptyState(message: 'No eligible employees for this month.')
              else
                _AttendanceTable(rows: _attendance),
              const SizedBox(height: AppSpacing.md),
              _StepHeader(number: 3, title: 'Calculate, review and submit'),
              if (submitted)
                PgCard(
                  padding: const EdgeInsets.all(12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    children: [
                      const Text('This salary sheet has been submitted and can no longer be edited.'),
                      const SizedBox(height: 8),
                      OutlinedButton(
                        onPressed: () => context.push('/payroll/runs/${_summary!['id']}'),
                        child: const Text('View sheet and approval timeline'),
                      ),
                    ],
                  ),
                )
              else ...[
                if (status == 'returned' || status == 'rejected')
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: Text(
                      'This sheet was ${status == 'returned' ? 'returned for revision' : 'rejected'}. Make the changes, recalculate and submit again.',
                      style: const TextStyle(color: AppColors.error, fontWeight: FontWeight.w600, fontSize: 12),
                    ),
                  ),
                FilledButton.icon(
                  onPressed: _working || _attendance.isEmpty ? null : _calculate,
                  icon: const Icon(Icons.calculate_outlined),
                  label: Text(_summary == null ? 'Calculate salary & save draft' : 'Recalculate & save draft'),
                ),
                if (missing > 0)
                  Padding(
                    padding: const EdgeInsets.only(top: 6),
                    child: Text('$missing employee(s) have no salary structure. Ask the Director/Admin to configure salary before submitting.', style: const TextStyle(color: AppColors.error, fontSize: 12)),
                  ),
                const SizedBox(height: 8),
                FilledButton.tonalIcon(
                  onPressed: _working || !canSubmit ? null : _submit,
                  icon: const Icon(Icons.send_rounded),
                  label: const Text('Submit for approval'),
                ),
              ],
              if (lines.isNotEmpty) ...[
                const SizedBox(height: AppSpacing.md),
                Text('Employee-wise preview (${lines.length})', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                const SizedBox(height: 6),
                for (final line in lines) ...[
                  PayrollLineTile(line: line, onAdjust: adjustable && !_working ? () => _adjust(line) : null),
                  const SizedBox(height: 6),
                ],
              ],
              if (_summary != null) ...[
                const SizedBox(height: AppSpacing.sm),
                PgCard(
                  padding: const EdgeInsets.all(12),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Approval & payment tracking', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
                      const SizedBox(height: 8),
                      PayrollTimeline(row: _summary!),
                    ],
                  ),
                ),
              ],
            ],
          ],
        ),
      ),
    );
  }
}

class _StepHeader extends StatelessWidget {
  const _StepHeader({required this.number, required this.title});
  final int number;
  final String title;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 6),
      child: Row(
        children: [
          CircleAvatar(radius: 11, backgroundColor: AppColors.primary, child: Text('$number', style: const TextStyle(fontSize: 12, color: Colors.white))),
          const SizedBox(width: 8),
          Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700))),
        ],
      ),
    );
  }
}

class _AttendanceTable extends StatelessWidget {
  const _AttendanceTable({required this.rows});
  final List<Map<String, dynamic>> rows;

  @override
  Widget build(BuildContext context) {
    const header = TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: AppColors.textSecondary);
    const cell = TextStyle(fontSize: 12);
    Widget num(dynamic value, {TextStyle style = cell}) => SizedBox(width: 34, child: Text('${value ?? 0}', textAlign: TextAlign.center, style: style));
    return PgCard(
      padding: const EdgeInsets.all(10),
      child: Column(
        children: [
          Row(
            children: [
              const Expanded(child: Text('Employee', style: header)),
              num('Wd', style: header),
              num('P', style: header),
              num('H', style: header),
              num('A', style: header),
              num('L', style: header),
            ],
          ),
          const Divider(height: 10),
          for (final row in rows)
            Padding(
              padding: const EdgeInsets.symmetric(vertical: 3),
              child: Row(
                children: [
                  Expanded(child: Text('${row['name'] ?? ''}', style: cell, overflow: TextOverflow.ellipsis)),
                  num(row['working']),
                  num(row['present']),
                  num(row['half']),
                  num(row['absent']),
                  num(row['leave']),
                ],
              ),
            ),
          const Divider(height: 10),
          const Text('Wd working days · P present · H half day · A absent · L leave', style: TextStyle(fontSize: 10, color: AppColors.textSecondary)),
        ],
      ),
    );
  }
}
