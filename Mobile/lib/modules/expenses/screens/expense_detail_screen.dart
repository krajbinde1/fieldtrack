import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/widgets/role_shell_widgets.dart';
import '../../auth/providers/auth_controller.dart';
import '../../wallets/wallet_money.dart';
import '../api/expense_api.dart';
import '../widgets/expense_approval_timeline.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);

class ExpenseDetailScreen extends StatefulWidget {
  const ExpenseDetailScreen({
    super.key,
    required this.claimId,
    this.apiPrefix = '/expenses',
    this.canDecide = false,
    this.canPay = false,
    this.auth,
  });

  final int claimId;
  final String apiPrefix;
  final bool canDecide;
  final bool canPay;
  final AuthController? auth;

  @override
  State<ExpenseDetailScreen> createState() => _ExpenseDetailScreenState();
}

class _ExpenseDetailScreenState extends State<ExpenseDetailScreen> {
  late Future<ExpenseRecord> _future;
  final _remarks = TextEditingController();
  final _reference = TextEditingController();
  String _paymentMode = 'upi';
  String _paidOn = DateFormat('yyyy-MM-dd').format(DateTime.now());
  bool _confirmWallet = false;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _remarks.dispose();
    _reference.dispose();
    super.dispose();
  }

  Future<void> _pickPaidOn() async {
    final initial = DateTime.tryParse(_paidOn) ?? DateTime.now();
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2020),
      lastDate: DateTime.now(),
    );
    if (picked == null || !mounted) return;
    setState(() => _paidOn = DateFormat('yyyy-MM-dd').format(picked));
  }

  Future<void> _openReceipt(int itemId) async {
    await _openBytes(
      () async => (await ExpenseApi.create()).downloadReceipt(widget.apiPrefix, widget.claimId, itemId),
      'expense-receipt-$itemId',
    );
  }

  Future<void> _openAttachment(int itemId, Object attachmentId, String name) async {
    final numericId = int.tryParse('$attachmentId');
    if (numericId == null) {
      await _openReceipt(itemId);
      return;
    }
    final safeName = name.replaceAll(RegExp(r'[\\/]'), '-');
    await _openBytes(
      () async => (await ExpenseApi.create()).downloadAttachment(widget.apiPrefix, widget.claimId, itemId, numericId),
      'expense-$itemId-$safeName',
    );
  }

  Future<void> _openBytes(Future<List<int>> Function() load, String filename) async {
    try {
      final bytes = await load();
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/$filename');
      await file.writeAsBytes(Uint8List.fromList(bytes), flush: true);
      await OpenFilex.open(file.path);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  Future<ExpenseRecord> _load() async {
    return (await ExpenseApi.create()).show(widget.apiPrefix, widget.claimId);
  }

  Future<void> _act(Future<ExpenseRecord> Function(ExpenseApi api) action) async {
    try {
      await action(await ExpenseApi.create());
      if (!mounted) return;
      setState(() => _future = _load());
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final page = dark ? const Color(0xFF0B1220) : const Color(0xFFF5F7FA);
    final auth = widget.auth;
    return Scaffold(
      backgroundColor: page,
      appBar: auth == null
          ? AppBar(title: const Text('Expense Details'))
          : RoleAppBar(
              title: 'Expense Details',
              auth: auth,
              showBack: true,
              onBack: () => context.pop(),
            ),
      body: FutureBuilder<ExpenseRecord>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator(color: AppColors.primary));
          }
          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('${snapshot.error}', textAlign: TextAlign.center),
                    const SizedBox(height: 12),
                    FilledButton(
                      onPressed: () => setState(() => _future = _load()),
                      child: const Text('Retry'),
                    ),
                  ],
                ),
              ),
            );
          }
          final claim = snapshot.data!;
          return ExpenseDetailView(
            claim: claim,
            canDecide: claim.canDecide || widget.canDecide,
            canPay: claim.canPay || widget.canPay,
            remarks: _remarks,
            reference: _reference,
            paymentMode: _paymentMode,
            confirmWallet: _confirmWallet,
            onConfirmWallet: (value) => setState(() => _confirmWallet = value),
            onPaymentMode: (value) => setState(() => _paymentMode = value),
            onOpenReceipt: _openReceipt,
            onOpenAttachment: _openAttachment,
            onEdit: widget.apiPrefix == '/expenses' && snapshot.data!.editable
                ? () => context.push('/expenses/${widget.claimId}/edit')
                : null,
            onApprove: () {
              final claim = snapshot.data!;
              if (claim.walletConfirmationRequired && !_confirmWallet) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Confirm that this expense was paid from center petty cash.')),
                );
                return;
              }
              _act((api) => api.decide(
                    widget.apiPrefix,
                    claim.id,
                    'approve',
                    remarks: _remarks.text,
                    confirmWalletPayment: _confirmWallet,
                    contentRevision: claim.contentRevision,
                  ));
            },
            onReject: () => _act((api) => api.decide(widget.apiPrefix, snapshot.data!.id, 'reject', remarks: _remarks.text)),
            paidOn: _paidOn,
            onPickPaidOn: _pickPaidOn,
            onPay: () {
              final needsReference = _paymentMode == 'upi' || _paymentMode == 'bank_transfer' || _paymentMode == 'cheque';
              if (needsReference && _reference.text.trim().isEmpty) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Enter the UTR or reference number.')),
                );
                return;
              }
              _act((api) => api.pay(widget.apiPrefix, snapshot.data!.id, {
                    'amount': snapshot.data!.amount,
                    'payment_mode': _paymentMode,
                    'reference_number': _reference.text.trim(),
                    'paid_on': _paidOn,
                    'remarks': _remarks.text.trim(),
                  }));
            },
          );
        },
      ),
    );
  }
}

class _AttachmentRow {
  const _AttachmentRow({required this.itemId, required this.name, this.attachmentId, this.pdf = false});

  final int itemId;
  final String name;
  final Object? attachmentId;
  final bool pdf;
}

String _paymentDateLabel(String value) {
  final parsed = DateTime.tryParse(value);
  if (parsed == null) return value;
  return DateFormat('dd MMM yyyy').format(parsed);
}

List<_AttachmentRow> _attachmentRows(ExpenseRecord claim) {
  final rows = <_AttachmentRow>[];
  for (final item in claim.items) {
    final itemId = int.tryParse('${item['id']}') ?? 0;
    final attachments = item['attachments'];
    if (attachments is List && attachments.isNotEmpty) {
      for (final raw in attachments.whereType<Map>()) {
        rows.add(_AttachmentRow(
          itemId: itemId,
          attachmentId: raw['id'],
          name: '${raw['name'] ?? item['type_label'] ?? 'Attachment'}',
          pdf: raw['is_pdf'] == true,
        ));
      }
      continue;
    }
    if (item['has_receipt'] == true) {
      rows.add(_AttachmentRow(itemId: itemId, name: '${item['type_label'] ?? 'Receipt'}'));
    }
  }
  return rows;
}

class ExpenseDetailView extends StatelessWidget {
  const ExpenseDetailView({
    super.key,
    required this.claim,
    required this.canDecide,
    required this.canPay,
    required this.remarks,
    required this.reference,
    required this.paymentMode,
    this.confirmWallet = false,
    this.onConfirmWallet,
    this.paidOn = '',
    this.onPickPaidOn,
    required this.onPaymentMode,
    required this.onOpenReceipt,
    this.onOpenAttachment,
    this.onEdit,
    required this.onApprove,
    required this.onReject,
    required this.onPay,
  });

  final ExpenseRecord claim;
  final bool canDecide;
  final bool canPay;
  final TextEditingController remarks;
  final TextEditingController reference;
  final String paymentMode;
  final String paidOn;
  final VoidCallback? onPickPaidOn;
  final bool confirmWallet;
  final ValueChanged<bool>? onConfirmWallet;
  final ValueChanged<String> onPaymentMode;
  final ValueChanged<int> onOpenReceipt;
  final void Function(int itemId, Object attachmentId, String name)? onOpenAttachment;
  final VoidCallback? onEdit;
  final VoidCallback onApprove;
  final VoidCallback onReject;
  final VoidCallback onPay;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final surface = dark ? const Color(0xFF111827) : Colors.white;
    final title = Theme.of(context).colorScheme.onSurface;
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    final pending = claim.canDecide
        || claim.status.startsWith('pending')
        || claim.status == 'needs_resolution';
    final payable = canPay &&
        claim.paymentStatus == 'unpaid' &&
        (claim.status == 'approved' || claim.status == 'pending_final');
    final amount = _inr.format(double.tryParse(claim.amount) ?? 0);
    final category = claim.items.isEmpty ? '—' : '${claim.items.first['type_label'] ?? '—'}';
    final expenseDate = claim.items.isEmpty ? '—' : '${claim.items.first['expense_date'] ?? '—'}';
    final description = claim.items.isEmpty ? claim.rejection : '${claim.items.first['description'] ?? ''}';

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
      children: [
        _panel(
          surface,
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(claim.number, style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: title)),
              const SizedBox(height: 4),
              Text(claim.statusLabel, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: AppColors.primary)),
              if (claim.pendingWith.isNotEmpty)
                Text('Current stage: ${claim.pendingWith}', style: TextStyle(fontSize: 12, color: muted)),
              const SizedBox(height: 10),
              _line('Employee', claim.employeeName.isEmpty ? '—' : claim.employeeName, title, muted),
              if (claim.designation.isNotEmpty) _line('Designation', claim.designation, title, muted),
              _line('Center', claim.centerName.isEmpty ? '—' : claim.centerName, title, muted),
              _line('Category', category, title, muted),
              _line('Expense date', expenseDate, title, muted),
              _line('Amount', amount, title, muted, emphasize: true),
              if (claim.json['expense_classification_label'] != null)
                _line('Expense type', '${claim.json['expense_classification_label']}', title, muted),
              if (claim.json.containsKey('payment_type') || claim.json.containsKey('payment_type_label'))
                _line('Payment type', claim.paymentTypeLabel.isEmpty ? 'Reimbursement' : claim.paymentTypeLabel, title, muted),
              if (claim.json['vendor_name'] != null && '${claim.json['vendor_name']}'.trim().isNotEmpty)
                _line('Vendor', '${claim.json['vendor_name']}', title, muted),
              if (claim.wallet != null) ...[
                _line('Wallet balance', formatInr(claim.wallet!['current_balance']), title, muted),
                _line('After approval', formatInr(claim.wallet!['expected_balance_after_approval']), title, muted),
              ],
              if (description.trim().isNotEmpty) _line('Description', description.trim(), title, muted),
            ],
          ),
        ),
        if (claim.items.isNotEmpty) ...[
          const SizedBox(height: 10),
          _panel(
            surface,
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('Expense items (${claim.items.length})', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                const SizedBox(height: 8),
                for (var i = 0; i < claim.items.length; i++) ...[
                  if (i > 0) const Divider(height: 20),
                  Builder(builder: (context) {
                    final item = claim.items[i];
                    final itemAmount = double.tryParse('${item['amount'] ?? ''}') ?? 0;
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Item ${i + 1}', style: TextStyle(fontWeight: FontWeight.w700, color: title)),
                        if (item['expense_classification_label'] != null)
                          _line('Expense type', '${item['expense_classification_label']}', title, muted),
                        _line('Category', '${item['type_label'] ?? '—'}', title, muted),
                        _line('Date', '${item['expense_date'] ?? '—'}', title, muted),
                        _line('Amount', _inr.format(itemAmount), title, muted),
                        if ('${item['description'] ?? ''}'.trim().isNotEmpty)
                          _line('Description', '${item['description']}', title, muted),
                      ],
                    );
                  }),
                ],
                const Divider(height: 20),
                _line('Total', amount, title, muted, emphasize: true),
              ],
            ),
          ),
        ],
        const SizedBox(height: 10),
        _panel(
          surface,
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Attachments', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
              const SizedBox(height: 8),
              if (_attachmentRows(claim).isEmpty)
                Text('No attachment uploaded.', style: TextStyle(fontSize: 12, color: muted))
              else
                for (final row in _attachmentRows(claim))
                  GestureDetector(
                    onTap: () {
                      final opener = onOpenAttachment;
                      if (row.attachmentId != null && opener != null) {
                        opener(row.itemId, row.attachmentId!, row.name);
                      } else {
                        onOpenReceipt(row.itemId);
                      }
                    },
                    child: Padding(
                      padding: const EdgeInsets.symmetric(vertical: 6),
                      child: Row(
                        children: [
                          Icon(row.pdf ? Icons.picture_as_pdf_outlined : Icons.receipt_long, color: AppColors.primary),
                          const SizedBox(width: 10),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(row.name, style: TextStyle(fontSize: 13, fontWeight: FontWeight.w700, color: title)),
                                Text('Open attachment', style: TextStyle(fontSize: 12, color: muted)),
                              ],
                            ),
                          ),
                        ],
                      ),
                    ),
                  ),
              if (claim.editLockMessage.isNotEmpty) ...[
                const SizedBox(height: 8),
                Text(claim.editLockMessage, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: title)),
              ],
              if (onEdit != null) ...[
                const SizedBox(height: 8),
                FilledButton(onPressed: onEdit, child: const Text('Edit Expense')),
              ],
            ],
          ),
        ),
        if (claim.timelineVisible) ...[
          const SizedBox(height: 10),
          _panel(
            surface,
            ExpenseApprovalTimeline(
              stages: claim.timelineStages.map(ExpenseTimelineStage.fromJson).toList(),
              pendingText: claim.timelinePendingText,
            ),
          ),
        ],
        if (claim.payment != null) ...[
          const SizedBox(height: 10),
          _panel(
            surface,
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('Payment information', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                const SizedBox(height: 8),
                _line('Amount', _inr.format(double.tryParse('${claim.payment!['amount'] ?? claim.amount}') ?? 0), title, muted),
                _line('Mode', '${claim.payment!['payment_mode'] ?? '—'}', title, muted),
                _line('Paid on', '${claim.payment!['paid_on'] ?? '—'}', title, muted),
                _line('Paid by', '${claim.payment!['paid_by_name'] ?? '—'}', title, muted),
                if ('${claim.payment!['reference_number'] ?? ''}'.isNotEmpty)
                  _line('Reference', '${claim.payment!['reference_number']}', title, muted),
                if ('${claim.payment!['remarks'] ?? ''}'.isNotEmpty)
                  _line('Remarks', '${claim.payment!['remarks']}', title, muted),
              ],
            ),
          ),
        ],
        if (canDecide && !canPay && pending && claim.status == 'pending_director' && claim.paymentType == 'wallet') ...[
          const SizedBox(height: 12),
          Text(
            'After director approval, Finance will mark this wallet expense as paid and the center wallet will be debited once.',
            style: TextStyle(color: title, fontWeight: FontWeight.w700),
          ),
        ],
        if (canDecide && claim.walletConfirmationRequired) ...[
          CheckboxListTile(
            contentPadding: EdgeInsets.zero,
            value: confirmWallet,
            onChanged: (value) => onConfirmWallet?.call(value ?? false),
            title: const Text('This expense was paid from center petty cash.'),
          ),
        ],
        if (canDecide && !canPay && pending) ...[
          const SizedBox(height: 12),
          TextField(
            controller: remarks,
            decoration: const InputDecoration(labelText: 'Remarks', isDense: true),
          ),
          const SizedBox(height: 10),
          Row(
            children: [
              Expanded(
                child: FilledButton(
                  onPressed: onApprove,
                  style: FilledButton.styleFrom(backgroundColor: AppColors.primary, foregroundColor: Colors.white, elevation: 0),
                  child: const Text('Approve'),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: OutlinedButton(
                  onPressed: onReject,
                  style: OutlinedButton.styleFrom(foregroundColor: AppColors.error, side: const BorderSide(color: AppColors.error)),
                  child: const Text('Reject'),
                ),
              ),
            ],
          ),
        ],
        if (payable) ...[
          const SizedBox(height: 12),
          _panel(
            surface,
            Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text('Payment Done', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                const SizedBox(height: 8),
                DropdownButtonFormField<String>(
                  initialValue: paymentMode,
                  decoration: const InputDecoration(labelText: 'Payment mode', isDense: true),
                  items: const [
                    DropdownMenuItem(value: 'cash', child: Text('Cash')),
                    DropdownMenuItem(value: 'upi', child: Text('UPI')),
                    DropdownMenuItem(value: 'bank_transfer', child: Text('Bank transfer')),
                    DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                    DropdownMenuItem(value: 'other', child: Text('Other')),
                  ],
                  onChanged: (value) => onPaymentMode(value ?? 'upi'),
                ),
                const SizedBox(height: 8),
                OutlinedButton(
                  onPressed: onPickPaidOn,
                  child: Text(paidOn.isEmpty ? 'Payment date' : 'Payment date: ${_paymentDateLabel(paidOn)}'),
                ),
                TextField(controller: reference, decoration: const InputDecoration(labelText: 'UTR / reference number', isDense: true)),
                TextField(controller: remarks, decoration: const InputDecoration(labelText: 'Remarks', isDense: true)),
                const SizedBox(height: 10),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: onPay,
                    style: FilledButton.styleFrom(backgroundColor: AppColors.primary, foregroundColor: Colors.white, elevation: 0),
                    child: const Text('Payment Done'),
                  ),
                ),
              ],
            ),
          ),
        ],
      ],
    );
  }

  Widget _panel(Color surface, Widget child) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.border.withValues(alpha: 0.65)),
      ),
      child: child,
    );
  }

  Widget _line(String label, String value, Color title, Color muted, {bool emphasize = false}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 110, child: Text(label, style: TextStyle(fontSize: 12, color: muted))),
          Expanded(
            child: Text(
              value,
              style: TextStyle(fontSize: emphasize ? 16 : 13, fontWeight: emphasize ? FontWeight.w800 : FontWeight.w600, color: title),
            ),
          ),
        ],
      ),
    );
  }
}
