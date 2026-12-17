import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';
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
  UserRole _role = UserRole.employee;
  int _selfEmployeeId = 0;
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
      final session = await SessionStore().read();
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
        _role = UserRole.fromValue(session?.user.role);
        _selfEmployeeId = session?.user.employeeId ?? 0;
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
                if (widget.section == 'corrections' && _api != null)
                  _CorrectionForm(
                    api: _api!,
                    employees: employees,
                    role: _role,
                    selfEmployeeId: _selfEmployeeId,
                    onSubmitted: _load,
                  ),
                if (widget.section == 'settlements') ...[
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
                        subtitle: Text(widget.section == 'corrections'
                            ? '${row['attendance_date'] ?? ''} · ${row['original_status'] ?? 'No punch'} → ${row['requested_status'] ?? ''} · ${row['status'] ?? ''}${row['rejection_reason'] == null ? '' : ' · ${row['rejection_reason']}'}'
                            : '${row['status'] ?? row['requested_status'] ?? row['net_payable'] ?? ''}'),
                        trailing: widget.section == 'ledger' || !_canDecide(row)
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

  bool _canDecide(Map<String, dynamic> row) {
    if (widget.section == 'ledger') return false;
    if (widget.section != 'corrections') return true;
    final status = '${row['status'] ?? ''}';
    if (status == 'pending_coordinator') return _role.isCenterCoordinator;
    if (status == 'pending_director') return _role.isDirector;
    return false;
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

class _CorrectionForm extends StatefulWidget {
  const _CorrectionForm({
    required this.api,
    required this.employees,
    required this.role,
    required this.selfEmployeeId,
    required this.onSubmitted,
  });

  final PayrollApi api;
  final List<dynamic> employees;
  final UserRole role;
  final int selfEmployeeId;
  final Future<void> Function() onSubmitted;

  @override
  State<_CorrectionForm> createState() => _CorrectionFormState();
}

class _CorrectionFormState extends State<_CorrectionForm> {
  static const _statuses = ['Present', 'Half Day', 'Absent', 'Leave', 'Weekly Off'];
  int? _employeeId;
  DateTime? _date;
  String _status = 'Present';
  final _in = TextEditingController(text: '09:00');
  final _out = TextEditingController(text: '18:00');
  final _reason = TextEditingController();
  String? _evidencePath;
  Map<String, dynamic>? _original;
  String? _message;
  bool _saving = false;

  @override
  void dispose() {
    _in.dispose();
    _out.dispose();
    _reason.dispose();
    super.dispose();
  }

  List<Map<dynamic, dynamic>> get _choices {
    final rows = widget.employees.whereType<Map>();
    if (widget.role.isCenterManager) {
      return rows.where((row) => int.tryParse('${row['id']}') != widget.selfEmployeeId).toList();
    }
    return rows.toList();
  }

  Future<void> _loadOriginal() async {
    if (_employeeId == null || _date == null) return;
    try {
      final day = await widget.api.attendanceDay(_employeeId!, _iso(_date!));
      if (!mounted) return;
      setState(() => _original = day);
    } catch (error) {
      if (!mounted) return;
      setState(() => _message = '$error');
    }
  }

  Future<void> _pickDate() async {
    final yesterday = DateTime.now().subtract(const Duration(days: 1));
    final picked = await showDatePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: yesterday,
      initialDate: _date ?? yesterday,
    );
    if (picked == null) return;
    setState(() => _date = picked);
    await _loadOriginal();
  }

  Future<void> _pickTime(TextEditingController controller) async {
    final initial = _parseTime(controller.text);
    final picked = await showTimePicker(context: context, initialTime: initial);
    if (picked == null) return;
    controller.text = '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
    setState(() {});
  }

  TimeOfDay _parseTime(String value) {
    final parts = value.split(':');
    return TimeOfDay(hour: int.tryParse(parts.first) ?? 9, minute: parts.length > 1 ? int.tryParse(parts[1]) ?? 0 : 0);
  }

  Future<void> _submit() async {
    if (_employeeId == null || _date == null || _reason.text.trim().isEmpty) {
      setState(() => _message = 'Choose an employee, a completed date, and a reason.');
      return;
    }
    setState(() {
      _saving = true;
      _message = null;
    });
    try {
      await widget.api.submitCorrection({
        'employee_id': _employeeId,
        'attendance_date': _iso(_date!),
        'requested_status': _status,
        'requested_punch_in': _needsPunch ? _in.text : null,
        'requested_punch_out': _needsPunch ? _out.text : null,
        'reason': _reason.text.trim(),
      }, evidencePath: _evidencePath);
      if (!mounted) return;
      setState(() => _message = 'Correction submitted.');
      await widget.onSubmitted();
    } catch (error) {
      if (!mounted) return;
      setState(() => _message = '$error');
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  bool get _needsPunch => _status == 'Present' || _status == 'Half Day';

  String _iso(DateTime date) => '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

  @override
  Widget build(BuildContext context) {
    final originalIn = _original?['original_punch_in'] ?? '—';
    final originalOut = _original?['original_punch_out'] ?? '—';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (widget.role.isCenterManager)
          const Text('Your own attendance correction is started by the Center Coordinator and approved by the Director.'),
        if (widget.role.isCenterCoordinator)
          const Text('Start a correction only for the Center Manager\'s own attendance. Team corrections are submitted by the Center Manager.'),
        const SizedBox(height: 8),
        DropdownButtonFormField<int>(
          initialValue: _employeeId,
          decoration: const InputDecoration(labelText: 'Employee'),
          items: [
            for (final employee in _choices)
              DropdownMenuItem(value: int.tryParse('${employee['id']}'), child: Text('${employee['name']}')),
          ],
          onChanged: (value) async {
            setState(() => _employeeId = value);
            await _loadOriginal();
          },
        ),
        const SizedBox(height: 8),
        OutlinedButton(onPressed: _pickDate, child: Text(_date == null ? 'Attendance date' : _iso(_date!))),
        const SizedBox(height: 8),
        Text('Original status: ${_original?['original_status'] ?? 'No attendance record'}'),
        Text('Original Punch In: $originalIn'),
        Text('Original Punch Out: $originalOut'),
        const SizedBox(height: 8),
        DropdownButtonFormField<String>(
          initialValue: _status,
          decoration: const InputDecoration(labelText: 'Requested attendance status'),
          items: [for (final status in _statuses) DropdownMenuItem(value: status, child: Text(status))],
          onChanged: (value) => setState(() => _status = value ?? 'Present'),
        ),
        if (_needsPunch) ...[
          const SizedBox(height: 8),
          OutlinedButton(onPressed: () => _pickTime(_in), child: Text('Corrected Punch In ${_in.text}')),
          OutlinedButton(onPressed: () => _pickTime(_out), child: Text('Corrected Punch Out ${_out.text}')),
        ],
        TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Correction reason')),
        const SizedBox(height: 8),
        Wrap(
          spacing: 8,
          children: [
            OutlinedButton(
              onPressed: () async {
                final image = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 70);
                if (image == null) return;
                setState(() => _evidencePath = image.path);
              },
              child: const Text('Photo'),
            ),
            OutlinedButton(
              onPressed: () async {
                final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png']);
                if (files.isEmpty) return;
                final path = files.first.path;
                if (path == null) return;
                setState(() => _evidencePath = path);
              },
              child: const Text('Document'),
            ),
          ],
        ),
        if (_evidencePath != null) Text('Evidence: ${_evidencePath!.split(Platform.pathSeparator).last}'),
        if (_message != null) Text(_message!),
        const SizedBox(height: 8),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: Text(_saving ? 'Submitting' : 'Submit correction'),
        ),
        const SizedBox(height: 16),
        const Text('Request history'),
      ],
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
