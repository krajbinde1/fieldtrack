import 'dart:io';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

/// Salary advances for every payroll role. Previously this route rendered an
/// untyped list that was blank whenever no rows matched; every state now has
/// explicit loading, error and empty handling.
class PayrollAdvancesScreen extends StatefulWidget {
  const PayrollAdvancesScreen({super.key, this.startWithRequest = false});
  final bool startWithRequest;

  @override
  State<PayrollAdvancesScreen> createState() => _PayrollAdvancesScreenState();
}

class _PayrollAdvancesScreenState extends State<PayrollAdvancesScreen> {
  UserRole? _role;
  int _selfEmployeeId = 0;
  Map<String, dynamic> _dashboard = {};
  String? _error;
  int _listVersion = 0;

  @override
  void initState() {
    super.initState();
    _init();
  }

  Future<void> _init() async {
    final session = await SessionStore().read();
    final role = UserRole.fromValue(session?.user.role);
    try {
      final api = await PayrollApi.create();
      final dashboard = await api.dashboard();
      if (!mounted) return;
      setState(() {
        _role = role;
        _selfEmployeeId = session?.user.employeeId ?? 0;
        _dashboard = dashboard;
        _error = null;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _role = role;
        _error = PayrollApi.errorMessage(error);
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final role = _role;
    if (role == null) {
      return const PgPageScaffold(title: 'Salary Advances', showBack: true, body: PgLoadingState());
    }
    if (_error != null) {
      return PgPageScaffold(title: 'Salary Advances', showBack: true, body: PgErrorState(message: _error!, onRetry: _init));
    }
    final centers = (_dashboard['centers'] as List?) ?? const [];

    if (role.isEmployee || role.isCenterManager) {
      final tabs = role.isCenterManager
          ? const [Tab(text: 'New Request'), Tab(text: 'Pending'), Tab(text: 'All')]
          : const [Tab(text: 'Request'), Tab(text: 'My Advances')];
      return DefaultTabController(
        length: tabs.length,
        initialIndex: widget.startWithRequest ? 0 : (role.isCenterManager ? 2 : 1),
        child: PgPageScaffold(
          title: role.isEmployee ? 'My Salary Advance' : 'Salary Advance',
          showBack: true,
          bottom: TabBar(tabs: tabs),
          body: Builder(
            builder: (context) => TabBarView(
              children: [
                ListView(
                  padding: const EdgeInsets.all(AppSpacing.screenPadding),
                  children: [
                    _AdvanceForm(
                      role: role,
                      employees: ((_dashboard['employees'] as List?) ?? const [])
                          .whereType<Map>()
                          .where((e) => payrollInt(e['id']) != _selfEmployeeId)
                          .toList(),
                      outstanding: _dashboard['outstanding_advance'],
                      onSubmitted: () {
                        setState(() => _listVersion++);
                        DefaultTabController.of(context).animateTo(tabs.length - 1);
                      },
                    ),
                  ],
                ),
                if (role.isCenterManager) _AdvanceList(key: ValueKey('pending-$_listVersion'), tab: 'pending', centers: centers),
                _AdvanceList(key: ValueKey('all-$_listVersion'), tab: 'all', centers: centers, mine: role.isEmployee),
              ],
            ),
          ),
        ),
      );
    }

    const approverTabs = [('pending', 'Pending'), ('approved', 'Approved'), ('rejected', 'Rejected'), ('all', 'All')];
    return DefaultTabController(
      length: approverTabs.length,
      child: PgPageScaffold(
        title: 'Salary Advances',
        showBack: true,
        bottom: TabBar(
          isScrollable: true,
          tabAlignment: TabAlignment.start,
          tabs: [for (final tab in approverTabs) Tab(text: tab.$2)],
        ),
        body: TabBarView(
          children: [for (final tab in approverTabs) _AdvanceList(tab: tab.$1, centers: centers)],
        ),
      ),
    );
  }
}

class _AdvanceList extends StatefulWidget {
  const _AdvanceList({super.key, required this.tab, required this.centers, this.mine = false});
  final String tab;
  final List<dynamic> centers;
  final bool mine;

  @override
  State<_AdvanceList> createState() => _AdvanceListState();
}

class _AdvanceListState extends State<_AdvanceList> with AutomaticKeepAliveClientMixin {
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
      final rows = await api.advances(tab: widget.tab, centerId: _centerId);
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
      await api.decideAdvance(payrollInt(row['id']), decision, reason: reason);
      if (!mounted) return;
      Navigator.of(context).maybePop();
      payrollToast(context, decision == 'approve' ? 'Salary advance approved.' : 'Salary advance rejected.');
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
        PayrollInfoRow('Requested amount', payrollMoney(row['requested_amount'])),
        if (row['approved_amount'] != null) PayrollInfoRow('Approved amount', payrollMoney(row['approved_amount'])),
        PayrollInfoRow('Reason', '${row['reason'] ?? ''}'),
        PayrollInfoRow('Recovery', row['recovery_method'] == 'installment' ? '${row['installments'] ?? 1} monthly installments' : 'Full, from next salary'),
        PayrollInfoRow('Request date', payrollDate(row['request_date'])),
        PayrollInfoRow('Submitted by', [row['submitted_by'], row['submitted_by_role']].whereType<Object>().join(' · ')),
        PayrollInfoRow('Current stage', '${row['status_label'] ?? ''}'),
        PayrollInfoRow('Payment status', switch ('${row['payment_status']}') {
          'paid' => 'Paid',
          'pending_payment' => 'Pending payment by finance',
          _ => 'Not payable yet',
        }),
        if (row['has_document'] == true)
          Align(
            alignment: Alignment.centerLeft,
            child: TextButton.icon(
              onPressed: () => payrollOpenAttachment(context, '/payroll/advances/${row['id']}/document', 'advance-${row['id']}-document'),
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
        'pending' => 'No salary advance requests are waiting for approval.',
        'approved' => 'No approved salary advances yet.',
        'rejected' => 'No rejected salary advances.',
        _ => widget.mine ? 'You have not requested a salary advance yet.' : 'No salary advance requests have been submitted yet.',
      },
      header: centers.length > 1 && !widget.mine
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
      itemBuilder: (context, row) => PgCard(
        onTap: () => _details(row),
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text('${row['employee_name'] ?? 'Employee'}', style: const TextStyle(fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis),
                ),
                PayrollStatusBadge(row: row),
              ],
            ),
            const SizedBox(height: 4),
            Row(
              children: [
                Text(payrollMoney(row['approved_amount'] ?? row['requested_amount']), style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                const SizedBox(width: 8),
                Expanded(
                  child: Text('${row['center_name'] ?? ''} · ${payrollDate(row['request_date'])}', style: const TextStyle(color: AppColors.textSecondary, fontSize: 12), overflow: TextOverflow.ellipsis),
                ),
              ],
            ),
            Text('${row['reason'] ?? ''}', maxLines: 2, overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 13)),
            if (row['can_decide'] == true)
              const Padding(
                padding: EdgeInsets.only(top: 4),
                child: Text('Awaiting your decision · tap to review', style: TextStyle(color: AppColors.primary, fontWeight: FontWeight.w600, fontSize: 12)),
              )
            else
              PayrollPendingWith(row: row),
          ],
        ),
      ),
    );
  }
}

class _AdvanceForm extends StatefulWidget {
  const _AdvanceForm({
    required this.role,
    required this.employees,
    required this.onSubmitted,
    this.outstanding,
  });

  final UserRole role;
  final List<Map<dynamic, dynamic>> employees;
  final VoidCallback onSubmitted;
  final dynamic outstanding;

  @override
  State<_AdvanceForm> createState() => _AdvanceFormState();
}

class _AdvanceFormState extends State<_AdvanceForm> {
  final _amount = TextEditingController();
  final _reason = TextEditingController();
  final _installments = TextEditingController(text: '3');
  int? _employeeId;
  String _method = 'full';
  late DateTime _recoveryStart;
  String? _documentPath;
  String? _message;
  bool _saving = false;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _recoveryStart = DateTime(now.year, now.month + 1);
  }

  @override
  void dispose() {
    _amount.dispose();
    _reason.dispose();
    _installments.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final amount = double.tryParse(_amount.text.trim()) ?? 0;
    if (widget.role.isCenterManager && _employeeId == null) {
      setState(() => _message = 'Choose the employee.');
      return;
    }
    if (amount <= 0 || _reason.text.trim().isEmpty) {
      setState(() => _message = 'Enter an amount greater than zero and a reason.');
      return;
    }
    setState(() {
      _saving = true;
      _message = null;
    });
    try {
      final api = await PayrollApi.create();
      await api.requestAdvance({
        'employee_id': ?_employeeId,
        'amount': _amount.text.trim(),
        'reason': _reason.text.trim(),
        'recovery_method': _method,
        if (_method == 'installment') 'installments': int.tryParse(_installments.text.trim()) ?? 1,
        'recovery_start': payrollIsoDate(_recoveryStart),
      }, documentPath: _documentPath);
      if (!mounted) return;
      payrollToast(context, 'Salary advance request submitted.');
      setState(() {
        _amount.clear();
        _reason.clear();
        _documentPath = null;
        _employeeId = null;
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
    final months = [for (var i = 1; i <= 6; i++) DateTime(DateTime.now().year, DateTime.now().month + i)];
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(
          widget.role.isCenterManager
              ? 'Request an advance for an employee. It goes to the Center Coordinator or Project Manager, then the Director. Approval does not pay the advance; finance records the payment.'
              : 'Your request goes to your Center Manager, then center-level approval and the Director. Finance pays approved advances.',
          style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
        ),
        if (widget.role.isEmployee && widget.outstanding != null) ...[
          const SizedBox(height: 8),
          PayrollStatTile(label: 'Outstanding advance', value: payrollMoney(widget.outstanding)),
        ],
        const SizedBox(height: 12),
        if (widget.role.isCenterManager) ...[
          if (widget.employees.isEmpty)
            const PgEmptyState(message: 'No employees are available for your assigned center.')
          else
            DropdownButtonFormField<int>(
              initialValue: _employeeId,
              isExpanded: true,
              decoration: const InputDecoration(labelText: 'Employee'),
              items: [
                for (final employee in widget.employees)
                  DropdownMenuItem(value: payrollInt(employee['id']), child: Text('${employee['name']}', overflow: TextOverflow.ellipsis)),
              ],
              onChanged: (value) => setState(() => _employeeId = value),
            ),
          const SizedBox(height: 8),
        ],
        TextField(
          controller: _amount,
          keyboardType: const TextInputType.numberWithOptions(decimal: true),
          decoration: const InputDecoration(labelText: 'Advance amount (₹)'),
        ),
        const SizedBox(height: 8),
        TextField(controller: _reason, maxLines: 2, decoration: const InputDecoration(labelText: 'Reason')),
        const SizedBox(height: 8),
        PayrollInfoRow('Request date', payrollDate(payrollIsoDate(DateTime.now()))),
        const SizedBox(height: 4),
        Row(
          children: [
            Expanded(
              child: DropdownButtonFormField<String>(
                initialValue: _method,
                decoration: const InputDecoration(labelText: 'Recovery'),
                items: const [
                  DropdownMenuItem(value: 'full', child: Text('Full')),
                  DropdownMenuItem(value: 'installment', child: Text('Installments')),
                ],
                onChanged: (value) => setState(() => _method = value ?? 'full'),
              ),
            ),
            if (_method == 'installment') ...[
              const SizedBox(width: 8),
              SizedBox(
                width: 90,
                child: TextField(
                  controller: _installments,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: 'Months'),
                ),
              ),
            ],
          ],
        ),
        const SizedBox(height: 8),
        DropdownButtonFormField<DateTime>(
          initialValue: months.firstWhere((m) => m.year == _recoveryStart.year && m.month == _recoveryStart.month, orElse: () => months.first),
          decoration: const InputDecoration(labelText: 'Recovery starts from'),
          items: [for (final m in months) DropdownMenuItem(value: m, child: Text(payrollMonthLabel(m.month, m.year)))],
          onChanged: (value) => setState(() => _recoveryStart = value ?? _recoveryStart),
        ),
        const SizedBox(height: 8),
        OutlinedButton.icon(
          onPressed: () async {
            final files = await FilePicker.pickFiles(type: FileType.custom, allowedExtensions: ['pdf', 'jpg', 'jpeg', 'png']);
            if (files.isEmpty) return;
            final path = files.first.path;
            if (path == null) return;
            setState(() => _documentPath = path);
          },
          icon: const Icon(Icons.attach_file_rounded, size: 18),
          label: Text(_documentPath == null ? 'Attach supporting document (optional)' : _documentPath!.split(Platform.pathSeparator).last),
        ),
        if (_message != null)
          Padding(
            padding: const EdgeInsets.only(top: 8),
            child: Text(_message!, style: const TextStyle(color: AppColors.error)),
          ),
        const SizedBox(height: 12),
        FilledButton(
          onPressed: _saving ? null : _submit,
          child: Text(_saving ? 'Submitting…' : 'Submit advance request'),
        ),
      ],
    );
  }
}
