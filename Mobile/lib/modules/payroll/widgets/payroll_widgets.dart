import 'dart:io';

import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_status_badge.dart';
import '../api/payroll_api.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);
final _dateTime = DateFormat('d MMM yyyy, h:mm a');
final _date = DateFormat('d MMM yyyy');

String payrollMoney(dynamic value) => _inr.format(double.tryParse('${value ?? 0}') ?? 0);

String payrollDateTime(dynamic value) {
  final parsed = DateTime.tryParse('${value ?? ''}');
  return parsed == null ? '—' : _dateTime.format(parsed.toLocal());
}

String payrollDate(dynamic value) {
  final parsed = DateTime.tryParse('${value ?? ''}');
  return parsed == null ? '—' : _date.format(parsed);
}

String payrollMonthLabel(int month, int year) => DateFormat('MMMM yyyy').format(DateTime(year, month));

String payrollIsoDate(DateTime date) =>
    '${date.year.toString().padLeft(4, '0')}-${date.month.toString().padLeft(2, '0')}-${date.day.toString().padLeft(2, '0')}';

int payrollInt(dynamic value) => int.tryParse('${value ?? ''}') ?? 0;

PgStatusTone payrollTone(String? group, [String? status]) {
  final value = (status ?? '').toLowerCase();
  if (value == 'paid' || value == 'advance_paid' || value == 'fully_recovered') return PgStatusTone.paid;
  return switch (group) {
    'pending' => PgStatusTone.pending,
    'approved' => PgStatusTone.approved,
    'rejected' => PgStatusTone.rejected,
    _ => PgStatusTone.neutral,
  };
}

class PayrollStatusBadge extends StatelessWidget {
  const PayrollStatusBadge({super.key, required this.row});
  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    return PgStatusBadge(
      label: '${row['status_label'] ?? row['status'] ?? ''}',
      tone: payrollTone('${row['status_group'] ?? ''}', '${row['status'] ?? ''}'),
    );
  }
}

/// Month, year and (when the user has several) center selection.
class PayrollPeriodBar extends StatelessWidget {
  const PayrollPeriodBar({
    super.key,
    required this.month,
    required this.year,
    required this.onPeriod,
    this.centers = const [],
    this.centerId,
    this.onCenter,
    this.allowAllCenters = true,
  });

  final int month;
  final int year;
  final void Function(int month, int year) onPeriod;
  final List<dynamic> centers;
  final int? centerId;
  final ValueChanged<int?>? onCenter;
  final bool allowAllCenters;

  @override
  Widget build(BuildContext context) {
    final now = DateTime.now();
    final years = [for (var y = now.year - 2; y <= now.year; y++) y];
    final centerRows = centers.whereType<Map>().toList();
    return PgCard(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      child: Column(
        children: [
          Row(
            children: [
              Expanded(
                flex: 3,
                child: DropdownButtonFormField<int>(
                  key: const ValueKey('payroll-month'),
                  initialValue: month,
                  isDense: true,
                  decoration: const InputDecoration(labelText: 'Month', isDense: true),
                  items: [
                    for (var m = 1; m <= 12; m++)
                      DropdownMenuItem(value: m, child: Text(DateFormat('MMMM').format(DateTime(2000, m)))),
                  ],
                  onChanged: (value) => onPeriod(value ?? month, year),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                flex: 2,
                child: DropdownButtonFormField<int>(
                  key: const ValueKey('payroll-year'),
                  initialValue: years.contains(year) ? year : now.year,
                  isDense: true,
                  decoration: const InputDecoration(labelText: 'Year', isDense: true),
                  items: [for (final y in years) DropdownMenuItem(value: y, child: Text('$y'))],
                  onChanged: (value) => onPeriod(month, value ?? year),
                ),
              ),
            ],
          ),
          if (onCenter != null && centerRows.length > 1) ...[
            const SizedBox(height: 8),
            PayrollCenterDropdown(
              centers: centerRows,
              centerId: centerId,
              onChanged: onCenter!,
              allowAll: allowAllCenters,
            ),
          ],
        ],
      ),
    );
  }
}

class PayrollCenterDropdown extends StatelessWidget {
  const PayrollCenterDropdown({
    super.key,
    required this.centers,
    required this.centerId,
    required this.onChanged,
    this.allowAll = true,
  });

  final List<dynamic> centers;
  final int? centerId;
  final ValueChanged<int?> onChanged;
  final bool allowAll;

  @override
  Widget build(BuildContext context) {
    final rows = centers.whereType<Map>().toList();
    return DropdownButtonFormField<int?>(
      key: ValueKey('payroll-center-$centerId'),
      initialValue: centerId,
      isExpanded: true,
      isDense: true,
      decoration: const InputDecoration(labelText: 'Center', isDense: true),
      items: [
        if (allowAll) const DropdownMenuItem<int?>(value: null, child: Text('All assigned centers')),
        for (final center in rows)
          DropdownMenuItem<int?>(
            value: payrollInt(center['id']),
            child: Text('${center['name']}', overflow: TextOverflow.ellipsis),
          ),
      ],
      onChanged: onChanged,
    );
  }
}

/// Compact summary tile used on the payroll home and list headers.
class PayrollStatTile extends StatelessWidget {
  const PayrollStatTile({super.key, required this.label, required this.value, this.color});
  final String label;
  final String value;
  final Color? color;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(AppSpacing.radiusSm),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(label, maxLines: 1, overflow: TextOverflow.ellipsis, style: const TextStyle(color: AppColors.textSecondary, fontSize: 11)),
          const SizedBox(height: 2),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(value, style: TextStyle(fontWeight: FontWeight.w700, fontSize: 14, color: color ?? AppColors.textPrimary)),
          ),
        ],
      ),
    );
  }
}

class PayrollInfoRow extends StatelessWidget {
  const PayrollInfoRow(this.label, this.value, {super.key});
  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    final text = (value == null || value!.trim().isEmpty || value == 'null') ? '—' : value!;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 130,
            child: Text(label, style: const TextStyle(color: AppColors.textSecondary, fontSize: 13)),
          ),
          Expanded(child: Text(text, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w500))),
        ],
      ),
    );
  }
}

/// Shows who is holding the request now, or a configuration problem.
class PayrollPendingWith extends StatelessWidget {
  const PayrollPendingWith({super.key, required this.row});
  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    final pending = row['pending_with'];
    if (pending is! Map) return const SizedBox.shrink();
    final error = pending['configuration_error'];
    if (error != null && '$error'.isNotEmpty) {
      return Padding(
        padding: const EdgeInsets.only(top: 6),
        child: Text('$error', style: const TextStyle(color: AppColors.error, fontSize: 12, fontWeight: FontWeight.w600)),
      );
    }
    final names = '${pending['names'] ?? ''}';
    return Padding(
      padding: const EdgeInsets.only(top: 6),
      child: Text(
        'Waiting for: ${pending['label']}${names.isEmpty ? '' : ' — $names'}',
        style: const TextStyle(color: AppColors.pendingFg, fontSize: 12, fontWeight: FontWeight.w600),
      ),
    );
  }
}

/// Vertical approval timeline built from the backend audit trail.
class PayrollTimeline extends StatelessWidget {
  const PayrollTimeline({super.key, required this.row});
  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    final entries = (row['timeline'] as List?)?.whereType<Map>().toList() ?? const [];
    final pending = row['pending_with'];
    final payment = row['payment_status'];
    if (entries.isEmpty && pending is! Map && payment == null) {
      return const Text('No approval history yet.', style: TextStyle(color: AppColors.textSecondary));
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final entry in entries)
          _TimelineStep(
            color: switch ('${entry['outcome']}') {
              'approved' => AppColors.success,
              'rejected' => AppColors.error,
              'returned' => AppColors.warning,
              'paid' => AppColors.paidFg,
              _ => AppColors.info,
            },
            icon: switch ('${entry['outcome']}') {
              'approved' => Icons.check_circle_rounded,
              'rejected' => Icons.cancel_rounded,
              'returned' => Icons.undo_rounded,
              'paid' => Icons.payments_rounded,
              _ => Icons.send_rounded,
            },
            title: '${entry['label']}',
            lines: [
              [entry['actor_name'], entry['actor_role']].where((v) => v != null && '$v'.isNotEmpty).join(' · '),
              payrollDateTime(entry['at']),
              if (entry['reason'] != null && '${entry['reason']}'.trim().isNotEmpty)
                '${entry['outcome'] == 'rejected' || entry['outcome'] == 'returned' ? 'Reason' : 'Remarks'}: ${entry['reason']}',
            ],
          ),
        if (pending is Map)
          _TimelineStep(
            color: pending['configuration_error'] != null ? AppColors.error : AppColors.pendingFg,
            icon: Icons.hourglass_top_rounded,
            title: 'Pending with ${pending['label']}',
            lines: [
              if ('${pending['names'] ?? ''}'.isNotEmpty) '${pending['names']}',
              if (pending['configuration_error'] != null) '${pending['configuration_error']}',
            ],
            last: true,
          ),
        if (pending is! Map && payment != null)
          _TimelineStep(
            color: payment == 'paid' ? AppColors.paidFg : AppColors.pendingFg,
            icon: payment == 'paid' ? Icons.payments_rounded : Icons.account_balance_wallet_outlined,
            title: switch ('$payment') {
              'paid' => 'Paid by finance',
              'partially_paid' => 'Partially paid by finance',
              _ => 'Pending payment by finance',
            },
            lines: const [],
            last: true,
          ),
      ],
    );
  }
}

class _TimelineStep extends StatelessWidget {
  const _TimelineStep({
    required this.color,
    required this.icon,
    required this.title,
    required this.lines,
    this.last = false,
  });

  final Color color;
  final IconData icon;
  final String title;
  final List<String> lines;
  final bool last;

  @override
  Widget build(BuildContext context) {
    return IntrinsicHeight(
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Column(
            children: [
              Icon(icon, size: 18, color: color),
              if (!last) Expanded(child: Container(width: 2, color: AppColors.border)),
            ],
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: TextStyle(fontWeight: FontWeight.w700, color: color, fontSize: 13)),
                  for (final line in lines.where((l) => l.trim().isNotEmpty))
                    Text(line, style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Approve/reject (and optionally return) buttons. Rejection always asks for a reason.
class PayrollDecisionBar extends StatefulWidget {
  const PayrollDecisionBar({
    super.key,
    required this.onDecide,
    this.allowReturn = false,
    this.approveLabel = 'Approve',
  });

  final Future<void> Function(String decision, String? reason) onDecide;
  final bool allowReturn;
  final String approveLabel;

  @override
  State<PayrollDecisionBar> createState() => _PayrollDecisionBarState();
}

class _PayrollDecisionBarState extends State<PayrollDecisionBar> {
  bool _busy = false;

  Future<void> _run(String decision) async {
    String? reason;
    if (decision == 'approve') {
      final ok = await showDialog<bool>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Confirm approval'),
          content: const Text('Approve this request and send it to the next stage?'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
            FilledButton(onPressed: () => Navigator.pop(context, true), child: Text(widget.approveLabel)),
          ],
        ),
      );
      if (ok != true) return;
    } else {
      reason = await payrollAskReason(context, decision == 'return' ? 'Return for revision' : 'Reject request');
      if (reason == null) return;
    }
    setState(() => _busy = true);
    try {
      await widget.onDecide(decision, reason);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_busy) {
      return const Padding(
        padding: EdgeInsets.all(8),
        child: Center(child: SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2))),
      );
    }
    return Row(
      children: [
        Expanded(
          child: OutlinedButton.icon(
            style: OutlinedButton.styleFrom(foregroundColor: AppColors.error),
            onPressed: () => _run('reject'),
            icon: const Icon(Icons.close_rounded, size: 18),
            label: const Text('Reject'),
          ),
        ),
        if (widget.allowReturn) ...[
          const SizedBox(width: 8),
          Expanded(
            child: OutlinedButton(
              onPressed: () => _run('return'),
              child: const Text('Return'),
            ),
          ),
        ],
        const SizedBox(width: 8),
        Expanded(
          child: FilledButton.icon(
            onPressed: () => _run('approve'),
            icon: const Icon(Icons.check_rounded, size: 18),
            label: Text(widget.approveLabel),
          ),
        ),
      ],
    );
  }
}

Future<String?> payrollAskReason(BuildContext context, String title) {
  final controller = TextEditingController();
  return showDialog<String>(
    context: context,
    builder: (context) {
      String? error;
      return StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: Text(title),
          content: TextField(
            controller: controller,
            autofocus: true,
            maxLines: 3,
            decoration: InputDecoration(labelText: 'Reason (required)', errorText: error),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
            FilledButton(
              onPressed: () {
                final text = controller.text.trim();
                if (text.isEmpty) {
                  setDialogState(() => error = 'Enter a reason.');
                  return;
                }
                Navigator.pop(context, text);
              },
              child: const Text('Submit'),
            ),
          ],
        ),
      );
    },
  );
}

void payrollToast(BuildContext context, String message, {bool error = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(
      content: Text(message),
      backgroundColor: error ? AppColors.error : null,
    ));
}

Future<void> payrollOpenAttachment(BuildContext context, String path, String name) async {
  try {
    final api = await PayrollApi.create();
    final bytes = await api.attachment(path);
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/$name');
    await file.writeAsBytes(bytes, flush: true);
    await OpenFilex.open(file.path);
  } catch (error) {
    if (context.mounted) payrollToast(context, PayrollApi.errorMessage(error), error: true);
  }
}

/// Loading, error and empty handling shared by every payroll list.
class PayrollAsyncList extends StatelessWidget {
  const PayrollAsyncList({
    super.key,
    required this.loading,
    required this.error,
    required this.rows,
    required this.emptyMessage,
    required this.itemBuilder,
    required this.onRefresh,
    this.header,
  });

  final bool loading;
  final String? error;
  final List<Map<String, dynamic>> rows;
  final String emptyMessage;
  final Widget Function(BuildContext, Map<String, dynamic>) itemBuilder;
  final Future<void> Function() onRefresh;
  final Widget? header;

  @override
  Widget build(BuildContext context) {
    final children = <Widget>[
      ?header,
      if (loading)
        const PgLoadingState(height: 220)
      else if (error != null)
        PgErrorState(message: error!, onRetry: onRefresh)
      else if (rows.isEmpty)
        PgEmptyState(message: emptyMessage)
      else
        for (final row in rows)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: itemBuilder(context, row),
          ),
    ];
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: ListView(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.all(AppSpacing.screenPadding),
        children: children,
      ),
    );
  }
}

/// Bottom sheet with full request details, timeline and optional actions.
Future<void> payrollShowDetails(
  BuildContext context, {
  required String title,
  required Map<String, dynamic> row,
  required List<Widget> details,
  Widget? actions,
}) {
  return showModalBottomSheet<void>(
    context: context,
    isScrollControlled: true,
    showDragHandle: true,
    builder: (context) => DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      maxChildSize: 0.95,
      builder: (context, controller) => ListView(
        controller: controller,
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        children: [
          Row(
            children: [
              Expanded(child: Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w700))),
              PayrollStatusBadge(row: row),
            ],
          ),
          const SizedBox(height: 12),
          ...details,
          const Divider(height: 24),
          Text('Approval history', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700)),
          const SizedBox(height: 8),
          PayrollTimeline(row: row),
          if (actions != null) ...[const SizedBox(height: 12), actions],
        ],
      ),
    ),
  );
}
