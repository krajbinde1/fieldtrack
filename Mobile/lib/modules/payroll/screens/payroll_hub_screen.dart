import 'dart:io';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';

class PayrollHubScreen extends StatefulWidget {
  const PayrollHubScreen({super.key});

  @override
  State<PayrollHubScreen> createState() => _PayrollHubScreenState();
}

class _PayrollHubScreenState extends State<PayrollHubScreen> {
  UserRole _role = UserRole.employee;
  Map<String, dynamic> _summary = {};
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final session = await SessionStore().read();
    final role = UserRole.fromValue(session?.user.role);
    try {
      final api = await PayrollApi.create();
      final summary = await api.dashboard();
      if (!mounted) return;
      setState(() {
        _role = role;
        _summary = summary;
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _role = role;
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final links = _links(_role);
    return PgPageScaffold(
      title: _role.isEmployee ? 'My Salary' : 'Payroll Management',
      showBack: true,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(AppSpacing.screenPadding),
              children: [
                if (!_role.isEmployee) ...[
                  Text(
                    '${_summary['month'] ?? ''} / ${_summary['year'] ?? ''}',
                    style: Theme.of(context).textTheme.titleMedium,
                  ),
                  const SizedBox(height: 8),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      _Stat('Net payable', '${_summary['total_net_payable'] ?? '0.00'}'),
                      _Stat('Missing salary', '${_summary['missing_salary_configuration'] ?? 0}'),
                      _Stat('Pending corrections', '${_summary['pending_attendance_corrections'] ?? 0}'),
                      _Stat('Pending payments', '${_summary['pending_salary_payments'] ?? 0}'),
                    ],
                  ),
                  const SizedBox(height: 16),
                ],
                for (final link in links) ...[
                  _Tile(
                    title: link.$1,
                    subtitle: link.$2,
                    onTap: () => context.push(link.$3),
                  ),
                  const SizedBox(height: AppSpacing.md),
                ],
              ],
            ),
    );
  }

  List<(String, String, String)> _links(UserRole role) {
    if (role.isEmployee) {
      return const [
        ('My Salary Slips', 'Paid salary slips', '/payroll/slips'),
        ('Request Advance', 'Ask for a salary advance', '/payroll/advance-request'),
        ('My Advance', 'Request status and ledger', '/payroll/advances'),
      ];
    }
    if (role.isCenterManager) {
      return const [
        ('Attendance Correction', 'Request a correction', '/payroll/corrections'),
        ('Generate Salary', 'Calculate the monthly draft', '/payroll/generate'),
        ('Salary Advance Approvals', 'Review team requests', '/payroll/advances'),
        ('Full & Final Settlement', 'Start an exit settlement', '/payroll/settlements'),
      ];
    }
    return const [
      ('Attendance Corrections', 'Review correction requests', '/payroll/corrections'),
      ('Salary Approvals', 'Verify or approve salary sheets', '/payroll/approvals'),
      ('Salary Advances', 'Review advance requests', '/payroll/advances'),
      ('Full & Final', 'Verify or approve settlements', '/payroll/settlements'),
    ];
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
        _error = '$error';
        _loading = false;
      });
    }
  }

  Future<void> _open(Map<String, dynamic> row) async {
    final api = await PayrollApi.create();
    final bytes = await api.slipPdf(int.parse('${row['id']}'));
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/${row['slip_number'] ?? 'salary-slip'}.pdf');
    await file.writeAsBytes(bytes, flush: true);
    await OpenFilex.open(file.path);
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'My Salary Slips',
      showBack: true,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Text(_error!))
              : _rows.isEmpty
                  ? const Center(child: Text('No paid salary slips yet.'))
                  : ListView.separated(
                      padding: const EdgeInsets.all(AppSpacing.screenPadding),
                      itemCount: _rows.length,
                      separatorBuilder: (_, _) => const SizedBox(height: 8),
                      itemBuilder: (context, index) {
                        final row = _rows[index];
                        return PgCard(
                          child: ListTile(
                            title: Text('${row['month']}/${row['year']}'),
                            subtitle: Text('Net ${row['net_payable']} · ${row['payment_status']}'),
                            trailing: const Icon(Icons.picture_as_pdf_outlined),
                            onTap: () => _open(row),
                          ),
                        );
                      },
                    ),
    );
  }
}

class PayrollSectionScreen extends StatefulWidget {
  const PayrollSectionScreen({super.key, required this.section});
  final String section;

  @override
  State<PayrollSectionScreen> createState() => _PayrollSectionScreenState();
}

class _PayrollSectionScreenState extends State<PayrollSectionScreen> {
  PayrollApi? _api;
  Map<String, dynamic> _dashboard = {};
  List<Map<String, dynamic>> _rows = [];
  bool _loading = true;
  String? _message;
  final _reason = TextEditingController();
  final _amount = TextEditingController();
  int? _centerId;
  int? _employeeId;

  @override
  void initState() {
    super.initState();
    _load();
  }

  @override
  void dispose() {
    _reason.dispose();
    _amount.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final api = await PayrollApi.create();
      final dashboard = await api.dashboard();
      final rows = switch (widget.section) {
        'corrections' => await api.corrections(),
        'advances' => await api.advances(),
        'settlements' => await api.settlements(),
        'approvals' || 'generate' => await api.runs(),
        'ledger' => [await api.ledger()],
        _ => <Map<String, dynamic>>[],
      };
      if (!mounted) return;
      setState(() {
        _api = api;
        _dashboard = dashboard;
        _rows = rows;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _message = '$error';
        _loading = false;
      });
    }
  }

  Future<void> _act(Future<void> Function() action) async {
    try {
      await action();
      if (!mounted) return;
      setState(() => _message = 'Saved.');
      await _load();
    } catch (error) {
      if (!mounted) return;
      setState(() => _message = '$error');
    }
  }

  @override
  Widget build(BuildContext context) {
    final centers = (_dashboard['centers'] as List?) ?? const [];
    final employees = (_dashboard['employees'] as List?) ?? const [];
    return PgPageScaffold(
      title: switch (widget.section) {
        'generate' => 'Generate Salary',
        'corrections' => 'Attendance Correction',
        'approvals' => 'Salary Approvals',
        'advances' => 'Salary Advance',
        'advance-request' => 'Request Advance',
        'settlements' => 'Full & Final',
        _ => 'Payroll',
      },
      showBack: true,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : ListView(
              padding: const EdgeInsets.all(AppSpacing.screenPadding),
              children: [
                if (_message != null) Text(_message!),
                if (widget.section == 'generate') ...[
                  DropdownButtonFormField<int>(
                    initialValue: _centerId,
                    decoration: const InputDecoration(labelText: 'Center'),
                    items: [
                      for (final center in centers.whereType<Map>())
                        DropdownMenuItem(value: int.tryParse('${center['id']}'), child: Text('${center['name']}')),
                    ],
                    onChanged: (value) => setState(() => _centerId = value),
                  ),
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: _centerId == null
                        ? null
                        : () {
                            final now = DateTime.now();
                            final period = DateTime(now.year, now.month - 1, 1);
                            _act(() => _api!.generate(_centerId!, period.month, period.year));
                          },
                    child: const Text('Calculate last month draft'),
                  ),
                ],
                if (widget.section == 'advance-request') ...[
                  TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Amount'), keyboardType: TextInputType.number),
                  TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Reason')),
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: () => _act(() => _api!.requestAdvance({
                      'amount': _amount.text,
                      'reason': _reason.text,
                      'recovery_method': 'full',
                      'recovery_start': '${DateTime.now().year}-${DateTime.now().month.toString().padLeft(2, '0')}-01',
                    })),
                    child: const Text('Submit request'),
                  ),
                ],
                if (widget.section == 'corrections' || widget.section == 'settlements') ...[
                  DropdownButtonFormField<int>(
                    initialValue: _employeeId,
                    decoration: const InputDecoration(labelText: 'Employee'),
                    items: [
                      for (final employee in employees.whereType<Map>())
                        DropdownMenuItem(value: int.tryParse('${employee['id']}'), child: Text('${employee['name']}')),
                    ],
                    onChanged: (value) => setState(() => _employeeId = value),
                  ),
                  TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Reason')),
                  const SizedBox(height: 12),
                  if (widget.section == 'corrections')
                    FilledButton(
                      onPressed: _employeeId == null
                          ? null
                          : () => _act(() => _api!.submitCorrection({
                                'employee_id': _employeeId,
                                'attendance_date': DateTime.now().subtract(const Duration(days: 1)).toIso8601String().split('T').first,
                                'requested_status': 'Present',
                                'requested_punch_in': '09:00',
                                'requested_punch_out': '18:00',
                                'reason': _reason.text,
                              })),
                      child: const Text('Submit yesterday as present'),
                    ),
                  if (widget.section == 'settlements')
                    FilledButton(
                      onPressed: _employeeId == null
                          ? null
                          : () => _act(() => _api!.startSettlement({
                                'employee_id': _employeeId,
                                'last_working_date': DateTime.now().toIso8601String().split('T').first,
                                'exit_reason': _reason.text,
                              })),
                      child: const Text('Start settlement'),
                    ),
                ],
                const SizedBox(height: 16),
                for (final row in _rows)
                  Padding(
                    padding: const EdgeInsets.only(bottom: 8),
                    child: PgCard(
                      child: ListTile(
                        title: Text('${row['employee']?['full_name'] ?? row['status'] ?? row['outstanding'] ?? 'Record'}'),
                        subtitle: Text('${row['status'] ?? row['requested_status'] ?? row['net_payable'] ?? ''}'),
                        trailing: widget.section == 'ledger'
                            ? null
                            : Wrap(
                                spacing: 4,
                                children: [
                                  IconButton(
                                    icon: const Icon(Icons.check_circle_outline),
                                    onPressed: () => _decide(row, 'approve'),
                                  ),
                                  IconButton(
                                    icon: const Icon(Icons.cancel_outlined),
                                    onPressed: () => _decide(row, 'reject'),
                                  ),
                                ],
                              ),
                      ),
                    ),
                  ),
              ],
            ),
    );
  }

  Future<void> _decide(Map<String, dynamic> row, String decision) async {
    final id = int.tryParse('${row['id']}') ?? 0;
    if (id == 0) return;
    await _act(() async {
      if (widget.section == 'corrections') {
        await _api!.decideCorrection(id, decision, reason: _reason.text);
      } else if (widget.section == 'advances') {
        await _api!.decideAdvance(id, decision, reason: _reason.text);
      } else if (widget.section == 'settlements') {
        await _api!.decideSettlement(id, decision, reason: _reason.text);
      } else if (widget.section == 'generate' && decision == 'approve') {
        await _api!.submitRun(id);
      } else if (widget.section == 'approvals') {
        await _api!.decideRun(id, decision, reason: _reason.text);
      }
    });
  }
}

class _Stat extends StatelessWidget {
  const _Stat(this.label, this.value);
  final String label;
  final String value;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 150,
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(color: AppColors.textSecondary, fontSize: 12)),
          const SizedBox(height: 4),
          Text(value, style: const TextStyle(fontWeight: FontWeight.w700)),
        ],
      ),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.title, required this.subtitle, required this.onTap});
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return PgCard(
      child: ListTile(
        title: Text(title),
        subtitle: Text(subtitle),
        trailing: const Icon(Icons.chevron_right_rounded),
        onTap: onTap,
      ),
    );
  }
}
