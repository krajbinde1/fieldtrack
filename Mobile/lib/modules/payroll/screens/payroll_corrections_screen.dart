import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

const _approverTabs = [('pending', 'Pending'), ('approved', 'Approved'), ('rejected', 'Rejected'), ('all', 'All')];

class PayrollCorrectionsScreen extends StatefulWidget {
  const PayrollCorrectionsScreen({super.key});

  @override
  State<PayrollCorrectionsScreen> createState() => _PayrollCorrectionsScreenState();
}

class _PayrollCorrectionsScreenState extends State<PayrollCorrectionsScreen> {
  UserRole? _role;
  int _selfEmployeeId = 0;
  Map<String, dynamic> _dashboard = {};
  String? _error;

  @override
  void initState() {
    super.initState();
    _init();
  }

  Future<void> _init() async {
    final session = await SessionStore().read();
    try {
      final api = await PayrollApi.create();
      final dashboard = await api.dashboard();
      if (!mounted) return;
      setState(() {
        _role = UserRole.fromValue(session?.user.role);
        _selfEmployeeId = session?.user.employeeId ?? 0;
        _dashboard = dashboard;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _role = UserRole.fromValue(session?.user.role);
        _error = PayrollApi.errorMessage(error);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final role = _role;
    if (role == null) {
      return const PgPageScaffold(title: 'Attendance Corrections', showBack: true, body: PgLoadingState());
    }
    if (_error != null) {
      return PgPageScaffold(
        title: 'Attendance Corrections',
        showBack: true,
        body: PgErrorState(message: _error!, onRetry: _init),
      );
    }
    final centers = (_dashboard['centers'] as List?) ?? const [];
    final employees = (_dashboard['employees'] as List?) ?? const [];

    if (role.isCenterManager) {
      return DefaultTabController(
        length: 2,
        child: PgPageScaffold(
          title: 'Attendance Corrections',
          showBack: true,
          bottom: const TabBar(tabs: [Tab(text: 'New Request'), Tab(text: 'My Requests')]),
          body: Builder(
            builder: (context) => TabBarView(
              children: [
                ListView(
                  padding: const EdgeInsets.all(AppSpacing.screenPadding),
                  children: [
                    PayrollCorrectionForm(
                      employees: employees,
                      role: role,
                      selfEmployeeId: _selfEmployeeId,
                      onSubmitted: () => DefaultTabController.of(context).animateTo(1),
                    ),
                  ],
                ),
                const _CorrectionList(tab: 'all', centers: [], mine: true),
              ],
            ),
          ),
        ),
      );
    }

    return DefaultTabController(
      length: _approverTabs.length,
      child: PgPageScaffold(
        title: 'Attendance Corrections',
        showBack: true,
        bottom: TabBar(
          isScrollable: true,
          tabAlignment: TabAlignment.start,
          tabs: [for (final tab in _approverTabs) Tab(text: tab.$2)],
        ),
        floatingActionButton: role.isCenterCoordinator || role.isProjectHead
            ? FloatingActionButton.extended(
                onPressed: () => _openManagerCorrection(context, employees, role),
                icon: const Icon(Icons.add),
                label: const Text('Manager correction'),
              )
            : null,
        body: TabBarView(
          children: [
            for (final tab in _approverTabs) _CorrectionList(tab: tab.$1, centers: centers),
          ],
        ),
      ),
    );
  }

  Future<void> _openManagerCorrection(BuildContext context, List<dynamic> employees, UserRole role) {
    return showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (sheetContext) => Padding(
        padding: EdgeInsets.only(bottom: MediaQuery.of(sheetContext).viewInsets.bottom),
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
          child: PayrollCorrectionForm(
            employees: employees,
            role: role,
            selfEmployeeId: _selfEmployeeId,
            onSubmitted: () => Navigator.of(sheetContext).pop(),
          ),
        ),
      ),
    );
  }
}

class _CorrectionList extends StatefulWidget {
  const _CorrectionList({required this.tab, required this.centers, this.mine = false});
  final String tab;
  final List<dynamic> centers;
  final bool mine;

  @override
  State<_CorrectionList> createState() => _CorrectionListState();
}

class _CorrectionListState extends State<_CorrectionList> with AutomaticKeepAliveClientMixin {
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
      final rows = widget.mine
          ? await api.tracking(type: 'correction')
          : await api.corrections(tab: widget.tab, centerId: _centerId);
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

  Future<void> _decide(Map<String, dynamic> row, String decision, String? reason) async {
    try {
      final api = await PayrollApi.create();
      await api.decideCorrection(payrollInt(row['id']), decision, reason: reason);
      if (!mounted) return;
      Navigator.of(context).maybePop();
      payrollToast(context, decision == 'approve' ? 'Correction approved.' : 'Correction rejected.');
    } catch (error) {
      if (mounted) payrollToast(context, PayrollApi.errorMessage(error), error: true);
    }
    await _load();
  }

  void _details(Map<String, dynamic> row) {
    payrollShowDetails(
      context,
      title: '${row['employee_name'] ?? 'Employee'}',
      row: row,
      details: [
        PayrollInfoRow('Center', '${row['center_name'] ?? ''}'),
        PayrollInfoRow('Attendance date', payrollDate(row['attendance_date'])),
        PayrollInfoRow('Original', _attendanceText(row['original_status'], row['original_punch_in'], row['original_punch_out'], empty: 'No attendance record')),
        PayrollInfoRow('Requested', _attendanceText(row['requested_status'], row['requested_punch_in'], row['requested_punch_out'])),
        PayrollInfoRow('Reason', '${row['reason'] ?? ''}'),
        PayrollInfoRow('Submitted by', [row['submitted_by'], row['submitted_by_role']].whereType<Object>().join(' · ')),
        PayrollInfoRow('Submitted on', payrollDateTime(row['submitted_at'])),
        PayrollInfoRow('Current stage', '${row['status_label'] ?? ''}'),
        if (row['rejection_reason'] != null) PayrollInfoRow('Rejection reason', '${row['rejection_reason']}'),
        if (row['has_evidence'] == true)
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              onPressed: () => payrollOpenAttachment(context, '/payroll/corrections/${row['id']}/evidence', 'correction-${row['id']}-evidence'),
              icon: const Icon(Icons.attach_file_rounded, size: 18),
              label: const Text('View attachment'),
            ),
          ),
      ],
      actions: row['can_decide'] == true
          ? PayrollDecisionBar(onDecide: (decision, reason) => _decide(row, decision, reason))
          : null,
    );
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
        'pending' => 'No attendance corrections are waiting for approval.',
        'approved' => 'No approved attendance corrections yet.',
        'rejected' => 'No rejected attendance corrections.',
        _ => widget.mine ? 'You have not submitted any attendance corrections yet.' : 'No attendance corrections found.',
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
      itemBuilder: (context, row) => _CorrectionCard(row: row, onTap: () => _details(row)),
    );
  }
}

String _attendanceText(dynamic status, dynamic punchIn, dynamic punchOut, {String empty = '—'}) {
  if (status == null || '$status'.isEmpty) return empty;
  final times = [punchIn, punchOut].where((t) => t != null && '$t'.isNotEmpty).join(' – ');
  return times.isEmpty ? '$status' : '$status ($times)';
}

class _CorrectionCard extends StatelessWidget {
  const _CorrectionCard({required this.row, required this.onTap});
  final Map<String, dynamic> row;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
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
                  '${row['employee_name'] ?? 'Employee'}',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                  overflow: TextOverflow.ellipsis,
                ),
              ),
              PayrollStatusBadge(row: row),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            '${row['center_name'] ?? ''} · ${payrollDate(row['attendance_date'])}',
            style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
          ),
          const SizedBox(height: 4),
          Text(
            '${_attendanceText(row['original_status'], null, null, empty: 'No record')} → ${_attendanceText(row['requested_status'], row['requested_punch_in'], row['requested_punch_out'])}',
            style: const TextStyle(fontSize: 13),
          ),
          Text(
            'By ${row['submitted_by'] ?? '—'} · ${payrollDateTime(row['submitted_at'])}',
            style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
          ),
          if (row['rejection_reason'] != null)
            Text('Reason: ${row['rejection_reason']}', style: const TextStyle(color: AppColors.error, fontSize: 12)),
          if (row['can_decide'] == true)
            const Padding(
              padding: EdgeInsets.only(top: 6),
              child: Text('Awaiting your decision · tap to review', style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600, fontSize: 12)),
            )
          else
            PayrollPendingWith(row: row),
        ],
      ),
    );
  }
}

class PayrollCorrectionForm extends StatefulWidget {
  const PayrollCorrectionForm({
    super.key,
    required this.employees,
    required this.role,
    required this.selfEmployeeId,
    required this.onSubmitted,
  });

  final List<dynamic> employees;
  final UserRole role;
  final int selfEmployeeId;
  final VoidCallback onSubmitted;

  @override
  State<PayrollCorrectionForm> createState() => _PayrollCorrectionFormState();
}

class _PayrollCorrectionFormState extends State<PayrollCorrectionForm> {
  static const _statuses = ['Present', 'Half Day', 'Absent', 'Leave', 'Weekly Off'];
  int? _employeeId;
  DateTime? _date;
  String _status = 'Present';
  final _in = TextEditingController(text: '09:00');
  final _out = TextEditingController(text: '18:00');
  final _reason = TextEditingController();
  String? _evidencePath;
  Map<String, dynamic>? _original;
  bool _loadingOriginal = false;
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
      return rows.where((row) => payrollInt(row['id']) != widget.selfEmployeeId).toList();
    }
    return rows.toList();
  }

  Future<void> _loadOriginal() async {
    if (_employeeId == null || _date == null) return;
    setState(() => _loadingOriginal = true);
    try {
      final api = await PayrollApi.create();
      final day = await api.attendanceDay(_employeeId!, payrollIsoDate(_date!));
      if (!mounted) return;
      setState(() => _original = day);
    } catch (error) {
      if (!mounted) return;
      setState(() => _message = PayrollApi.errorMessage(error));
    } finally {
      if (mounted) setState(() => _loadingOriginal = false);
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
    final parts = controller.text.split(':');
    final initial = TimeOfDay(hour: int.tryParse(parts.first) ?? 9, minute: parts.length > 1 ? int.tryParse(parts[1]) ?? 0 : 0);
    final picked = await showTimePicker(context: context, initialTime: initial);
    if (picked == null) return;
    controller.text = '${picked.hour.toString().padLeft(2, '0')}:${picked.minute.toString().padLeft(2, '0')}';
    setState(() {});
  }

  bool get _needsPunch => _status == 'Present' || _status == 'Half Day';

  Future<void> _submit() async {
    if (_employeeId == null || _date == null || _reason.text.trim().isEmpty) {
      setState(() => _message = 'Choose an employee, a completed date, and enter a reason.');
      return;
    }
    setState(() {
      _saving = true;
      _message = null;
    });
    try {
      final api = await PayrollApi.create();
      await api.submitCorrection({
        'employee_id': _employeeId,
        'attendance_date': payrollIsoDate(_date!),
        'requested_status': _status,
        'requested_punch_in': _needsPunch ? _in.text : null,
        'requested_punch_out': _needsPunch ? _out.text : null,
        'reason': _reason.text.trim(),
      }, evidencePath: _evidencePath);
      if (!mounted) return;
      payrollToast(context, 'Correction submitted for center approval.');
      setState(() {
        _employeeId = null;
        _date = null;
        _original = null;
        _evidencePath = null;
        _reason.clear();
      });
      widget.onSubmitted();
    } catch (error) {
      if (!mounted) return;
      setState(() => _message = PayrollApi.errorMessage(error));
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final choices = _choices;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          widget.role.isCenterManager
              ? 'Submit a correction for a team member. It goes to the Center Coordinator or Project Manager, then the Director. Attendance changes only after final approval.'
              : 'Start a correction only for the Center Manager\'s own attendance. It goes to the Director for the final decision.',
          style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
        ),
        const SizedBox(height: 12),
        if (choices.isEmpty)
          const PgEmptyState(message: 'No employees are available for your assigned center.')
        else ...[
          DropdownButtonFormField<int>(
            initialValue: _employeeId,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Employee'),
            items: [
              for (final employee in choices)
                DropdownMenuItem(value: payrollInt(employee['id']), child: Text('${employee['name']}', overflow: TextOverflow.ellipsis)),
            ],
            onChanged: (value) async {
              setState(() => _employeeId = value);
              await _loadOriginal();
            },
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: _pickDate,
            icon: const Icon(Icons.event_rounded, size: 18),
            label: Text(_date == null ? 'Select attendance date' : payrollDate(payrollIsoDate(_date!))),
          ),
          const SizedBox(height: 8),
          PgCard(
            padding: const EdgeInsets.all(12),
            child: _loadingOriginal
                ? const Center(child: SizedBox(width: 20, height: 20, child: CircularProgressIndicator(strokeWidth: 2)))
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      const Text('Existing attendance', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13)),
                      PayrollInfoRow('Status', '${_original?['original_status'] ?? (_date == null ? 'Select a date' : 'No attendance record')}'),
                      PayrollInfoRow('Punch in', '${_original?['original_punch_in'] ?? '—'}'),
                      PayrollInfoRow('Punch out', '${_original?['original_punch_out'] ?? '—'}'),
                    ],
                  ),
          ),
          const SizedBox(height: 8),
          DropdownButtonFormField<String>(
            initialValue: _status,
            decoration: const InputDecoration(labelText: 'Requested attendance'),
            items: [for (final status in _statuses) DropdownMenuItem(value: status, child: Text(status))],
            onChanged: (value) => setState(() => _status = value ?? 'Present'),
          ),
          if (_needsPunch) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(child: OutlinedButton(onPressed: () => _pickTime(_in), child: Text('In ${_in.text}'))),
                const SizedBox(width: 8),
                Expanded(child: OutlinedButton(onPressed: () => _pickTime(_out), child: Text('Out ${_out.text}'))),
              ],
            ),
          ],
          const SizedBox(height: 8),
          TextField(
            controller: _reason,
            maxLines: 2,
            decoration: const InputDecoration(labelText: 'Reason for correction'),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () async {
                    final image = await ImagePicker().pickImage(source: ImageSource.gallery, imageQuality: 70);
                    if (image == null) return;
                    setState(() => _evidencePath = image.path);
                  },
                  icon: const Icon(Icons.photo_outlined, size: 18),
                  label: const Text('Photo'),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: () async {
                    final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png']);
                    if (files.isEmpty) return;
                    final path = files.first.path;
                    if (path == null) return;
                    setState(() => _evidencePath = path);
                  },
                  icon: const Icon(Icons.attach_file_rounded, size: 18),
                  label: const Text('Document'),
                ),
              ),
            ],
          ),
          if (_evidencePath != null)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text('Attachment: ${_evidencePath!.split(Platform.pathSeparator).last}', style: const TextStyle(fontSize: 12)),
            ),
          if (_message != null)
            Padding(
              padding: const EdgeInsets.only(top: 8),
              child: Text(_message!, style: const TextStyle(color: AppColors.error)),
            ),
          const SizedBox(height: 12),
          FilledButton(
            onPressed: _saving ? null : _submit,
            child: Text(_saving ? 'Submitting…' : 'Submit correction'),
          ),
        ],
      ],
    );
  }
}
