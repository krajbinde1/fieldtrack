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
import '../widgets/expense_reminder_bar.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);

class ExpenseDetailScreen extends StatefulWidget {
  const ExpenseDetailScreen({
    super.key,
    required this.claimId,
    this.apiPrefix = '/expenses',
    this.canDecide = false,
    this.canPay = false,
    this.readOnly = false,
    this.openPayment = false,
    this.auth,
  });

  final int claimId;
  final String apiPrefix;
  final bool canDecide;
  final bool canPay;
  final bool readOnly;
  final bool openPayment;
  final AuthController? auth;

  @override
  State<ExpenseDetailScreen> createState() => _ExpenseDetailScreenState();
}

class _ExpenseDetailScreenState extends State<ExpenseDetailScreen> {
  late Future<ExpenseRecord> _future;
  ExpenseRecord? _claim;
  final _remarks = TextEditingController();
  final _reference = TextEditingController();
  String _paymentMode = 'upi';
  String _completionMethod = '';
  String _paidOn = DateFormat('yyyy-MM-dd').format(DateTime.now());
  bool _confirmWallet = false;
  bool _acting = false;
  final _paymentFormKey = GlobalKey();
  bool _paymentFocusRequested = false;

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
    final claim = await (await ExpenseApi.create()).show(widget.apiPrefix, widget.claimId);
    _claim = claim;
    if (_completionMethod.isEmpty) {
      _completionMethod = claim.suggestedCompletionMethod();
    }
    return claim;
  }

  Future<void> _refreshClaim() async {
    final claim = await _load();
    if (!mounted) return;
    setState(() => _future = Future.value(claim));
  }

  Future<void> _act(Future<ExpenseRecord> Function(ExpenseApi api) action) async {
    if (_acting) return;
    setState(() => _acting = true);
    try {
      final updated = await action(await ExpenseApi.create());
      if (!mounted) return;
      _remarks.clear();
      setState(() {
        _claim = updated;
        _future = Future.value(updated);
      });
      try {
        await _refreshClaim();
      } catch (_) {
        // Keep the confirmed approval payload if the follow-up refresh fails.
      }
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    } finally {
      if (mounted) setState(() => _acting = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final page = dark ? const Color(0xFF0B1220) : const Color(0xFFF5F7FA);
    final auth = widget.auth;
    return Scaffold(
      backgroundColor: page,
      resizeToAvoidBottomInset: true,
      appBar: auth == null
          ? AppBar(title: const Text('Expense Details'))
          : RoleAppBar(
              title: 'Expense Details',
              auth: auth,
              showBack: true,
              onBack: () {
                if (Navigator.of(context).canPop()) {
                  Navigator.of(context).pop();
                } else {
                  context.pop();
                }
              },
            ),
      body: FutureBuilder<ExpenseRecord>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done && _claim == null) {
            return const Center(child: CircularProgressIndicator(color: AppColors.primary));
          }
          if (snapshot.hasError && _claim == null) {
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
          final claim = _claim ?? snapshot.data!;
          if (widget.openPayment && claim.canPay && !_paymentFocusRequested) {
            _paymentFocusRequested = true;
            WidgetsBinding.instance.addPostFrameCallback((_) {
              final target = _paymentFormKey.currentContext;
              if (target != null) {
                Scrollable.ensureVisible(
                  target,
                  duration: const Duration(milliseconds: 250),
                  alignment: 0.05,
                );
              }
            });
          }
          return ExpenseDetailView(
            claim: claim,
            apiPrefix: widget.apiPrefix,
            onReminderUpdated: (updated) {
              setState(() {
                _claim = updated;
                _future = Future.value(updated);
              });
            },
            canPay: widget.readOnly ? false : claim.canPay,
            readOnly: widget.readOnly,
            paymentFormKey: _paymentFormKey,
            acting: _acting,
            remarks: _remarks,
            reference: _reference,
            paymentMode: _paymentMode,
            completionMethod: _completionMethod.isEmpty ? claim.suggestedCompletionMethod() : _completionMethod,
            confirmWallet: _confirmWallet,
            onConfirmWallet: (value) => setState(() => _confirmWallet = value),
            onPaymentMode: (value) => setState(() => _paymentMode = value),
            onCompletionMethod: (value) => setState(() => _completionMethod = value),
            onOpenReceipt: _openReceipt,
            onOpenAttachment: _openAttachment,
            onEdit: !widget.readOnly && widget.apiPrefix == '/expenses' && claim.editable
                ? () => context.push('/expenses/${widget.claimId}/edit')
                : null,
            onApprove: () {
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
            onReject: () => _act((api) => api.decide(widget.apiPrefix, claim.id, 'reject', remarks: _remarks.text)),
            onFinanceReject: () => _confirmFinanceReject(claim),
            paidOn: _paidOn,
            onPickPaidOn: _pickPaidOn,
            onPay: () async {
              final method = _completionMethod.isEmpty ? claim.suggestedCompletionMethod() : _completionMethod;
              final wallet = method == 'wallet';
              final needsReference = !wallet && (_paymentMode == 'upi' || _paymentMode == 'bank_transfer' || _paymentMode == 'cheque');
              if (needsReference && _reference.text.trim().isEmpty) {
                ScaffoldMessenger.of(context).showSnackBar(
                  const SnackBar(content: Text('Enter the UTR or reference number.')),
                );
                return;
              }
              final confirmed = await showDialog<bool>(
                context: context,
                builder: (dialogContext) {
                  final walletInfo = claim.wallet;
                  return AlertDialog(
                    title: Text(wallet ? 'Confirm center wallet settlement' : 'Confirm vendor payment'),
                    content: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(wallet ? 'Settle with Center Wallet' : 'Direct Payment to Vendor'),
                        Text('Center: ${claim.centerName}'),
                        Text(wallet ? claim.walletDisplayName : 'Vendor: ${claim.vendorDisplayName}'),
                        Text('Expense: ${claim.number}'),
                        Text('Amount: ${_inr.format(double.tryParse(claim.amount) ?? 0)}'),
                        if (wallet && walletInfo != null) ...[
                          Text('Available wallet balance: ${formatInr(walletInfo['available_balance'] ?? walletInfo['current_balance'])}'),
                          Text('Settlement amount: ${formatInr(walletInfo['settlement_amount'] ?? claim.amount)}'),
                          Text('Remaining balance: ${formatInr(walletInfo['balance_after_settlement'] ?? walletInfo['expected_balance_after_approval'])}'),
                        ],
                        Text(wallet ? 'Settlement date: $_paidOn' : 'Payment date: $_paidOn'),
                        if (!wallet) Text('Payment mode: $_paymentMode'),
                        if (!wallet && _reference.text.trim().isNotEmpty) Text('Reference: ${_reference.text.trim()}'),
                        if (_remarks.text.trim().isNotEmpty) Text('Remarks: ${_remarks.text.trim()}'),
                      ],
                    ),
                    actions: [
                      TextButton(onPressed: () => Navigator.pop(dialogContext, false), child: const Text('Cancel')),
                      FilledButton(onPressed: () => Navigator.pop(dialogContext, true), child: const Text('Complete Payment')),
                    ],
                  );
                },
              );
              if (confirmed != true || !mounted) return;
              _act((api) => api.pay(widget.apiPrefix, claim.id, {
                    'completion_method': method,
                    'amount': claim.amount,
                    'payment_mode': wallet ? 'cash' : _paymentMode,
                    'reference_number': _reference.text.trim(),
                    'paid_on': _paidOn,
                    'remarks': _remarks.text.trim(),
                    if (wallet) 'confirm_settlement': true,
                  }));
            },
          );
        },
      ),
    );
  }

  Future<void> _confirmFinanceReject(ExpenseRecord claim) async {
    final remarks = await showDialog<String>(
      context: context,
      builder: (dialogContext) => _FinanceRejectDialog(claimNumber: claim.number),
    );
    if (remarks == null || remarks.isEmpty || !mounted) return;
    await _act((api) => api.decide(widget.apiPrefix, claim.id, 'reject', remarks: remarks));
  }
}

class _FinanceRejectDialog extends StatefulWidget {
  const _FinanceRejectDialog({required this.claimNumber});

  final String claimNumber;

  @override
  State<_FinanceRejectDialog> createState() => _FinanceRejectDialogState();
}

class _FinanceRejectDialogState extends State<_FinanceRejectDialog> {
  final _reason = TextEditingController();

  @override
  void dispose() {
    _reason.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final ready = _reason.text.trim().isNotEmpty;
    return AlertDialog(
      title: const Text('Reject expense'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text('Expense: ${widget.claimNumber}'),
          const SizedBox(height: 12),
          TextField(
            controller: _reason,
            maxLength: 1000,
            maxLines: 3,
            decoration: const InputDecoration(
              labelText: 'Rejection reason',
              hintText: 'Required',
            ),
            onChanged: (_) => setState(() {}),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
        FilledButton(
          onPressed: ready ? () => Navigator.pop(context, _reason.text.trim()) : null,
          style: FilledButton.styleFrom(backgroundColor: AppColors.error, foregroundColor: Colors.white),
          child: const Text('Reject'),
        ),
      ],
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

List<_AttachmentRow> _attachmentRows(ExpenseRecord claim, {Map<String, dynamic>? item}) {
  final rows = <_AttachmentRow>[];
  final items = item == null ? claim.items : [item];
  for (final current in items) {
    final itemId = int.tryParse('${current['id']}') ?? 0;
    final attachments = current['attachments'];
    if (attachments is List && attachments.isNotEmpty) {
      for (final raw in attachments.whereType<Map>()) {
        rows.add(_AttachmentRow(
          itemId: itemId,
          attachmentId: raw['id'],
          name: '${raw['name'] ?? current['type_label'] ?? 'Attachment'}',
          pdf: raw['is_pdf'] == true,
        ));
      }
      continue;
    }
    if (current['has_receipt'] == true) {
      rows.add(_AttachmentRow(itemId: itemId, name: '${current['type_label'] ?? 'Receipt'}'));
    }
  }
  return rows;
}

class ExpenseDetailView extends StatelessWidget {
  const ExpenseDetailView({
    super.key,
    required this.claim,
    this.apiPrefix = '/expenses',
    this.onReminderUpdated,
    required this.canPay,
    required this.remarks,
    required this.reference,
    required this.paymentMode,
    this.completionMethod = '',
    this.canDecide = false,
    this.readOnly = false,
    this.acting = false,
    this.confirmWallet = false,
    this.onConfirmWallet,
    this.paidOn = '',
    this.onPickPaidOn,
    required this.onPaymentMode,
    this.onCompletionMethod,
    required this.onOpenReceipt,
    this.onOpenAttachment,
    this.onEdit,
    required this.onApprove,
    required this.onReject,
    required this.onPay,
    this.onFinanceReject,
    this.paymentFormKey,
  });

  final ExpenseRecord claim;
  final String apiPrefix;
  final ValueChanged<ExpenseRecord>? onReminderUpdated;
  final bool canDecide;
  final bool canPay;
  final bool readOnly;
  final bool acting;
  final TextEditingController remarks;
  final TextEditingController reference;
  final String paymentMode;
  final String completionMethod;
  final String paidOn;
  final VoidCallback? onPickPaidOn;
  final bool confirmWallet;
  final ValueChanged<bool>? onConfirmWallet;
  final ValueChanged<String> onPaymentMode;
  final ValueChanged<String>? onCompletionMethod;
  final ValueChanged<int> onOpenReceipt;
  final void Function(int itemId, Object attachmentId, String name)? onOpenAttachment;
  final VoidCallback? onEdit;
  final VoidCallback onApprove;
  final VoidCallback onReject;
  final VoidCallback onPay;
  final VoidCallback? onFinanceReject;
  final Key? paymentFormKey;

  bool get _canApprove => !readOnly && claim.canApprove;
  bool get _canReject => !readOnly && claim.canReject;
  bool get _showActions => _canApprove || _canReject;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final surface = dark ? const Color(0xFF111827) : Colors.white;
    final title = Theme.of(context).colorScheme.onSurface;
    final muted = Theme.of(context).colorScheme.onSurfaceVariant;
    final payable = canPay &&
        claim.paymentStatus == 'unpaid' &&
        (claim.status == 'approved' || claim.status == 'pending_final');
    final amount = _inr.format(double.tryParse(claim.amount) ?? 0);
    final singleItem = claim.items.length == 1;
    final firstItem = claim.items.isEmpty ? null : claim.items.first;
    final category = firstItem == null ? '—' : '${firstItem['type_label'] ?? '—'}';
    final expenseDate = firstItem == null ? '—' : '${firstItem['expense_date'] ?? '—'}';
    final description = firstItem == null ? claim.rejection : '${firstItem['description'] ?? ''}';

    return Column(
      children: [
        Expanded(
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
            children: [
              _panel(
                surface,
                Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Expense Details', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800, color: title)),
                    const SizedBox(height: 10),
                    if ('${claim.json['payment_reference'] ?? ''}'.trim().isNotEmpty && '${claim.json['payment_reference']}' != '—')
                      _line('Payment ID', '${claim.json['payment_reference']}', title, muted),
                    _line('Original Expense ID', claim.number, title, muted),
                    _line('Status', claim.statusLabel, title, muted),
                    if (claim.pendingWith.isNotEmpty) _line('Current stage', claim.pendingWith, title, muted),
                    ExpenseReminderBar(
                      claim: claim,
                      apiPrefix: apiPrefix,
                      onUpdated: onReminderUpdated,
                    ),
                    _line('Original Expense Amount', amount, title, muted, emphasize: true),
                    _line('Employee', claim.employeeName.isEmpty ? '—' : claim.employeeName, title, muted),
                    if (claim.designation.isNotEmpty) _line('Designation', claim.designation, title, muted),
                    _line('Center', claim.centerName.isEmpty ? '—' : claim.centerName, title, muted),
                    if (singleItem) ...[
                      _line('Expense date', expenseDate, title, muted),
                      _line('Category', category, title, muted),
                    ],
                    if (claim.json['expense_classification_label'] != null)
                      _line('Expense type', '${claim.json['expense_classification_label']}', title, muted),
                    if (claim.json.containsKey('payment_type') || claim.json.containsKey('payment_type_label'))
                      _line(
                        claim.paymentStatus == 'unpaid' ? 'Suggested payment method' : 'Payment type',
                        claim.paymentTypeLabel.isEmpty ? 'Reimbursement' : claim.paymentTypeLabel,
                        title,
                        muted,
                      ),
                    if (claim.isWalletExpense || (claim.json['vendor_name'] != null && '${claim.json['vendor_name']}'.trim().isNotEmpty))
                      _line(claim.isWalletExpense ? 'Center Wallet' : 'Vendor', claim.vendorDisplayName, title, muted),
                    ..._bankLines(claim.json['vendor_bank'], 'Vendor', title, muted),
                    ..._bankLines(claim.json['employee_bank'], 'Employee', title, muted),
                    if (claim.wallet != null && claim.paymentStatus != 'unpaid') ...[
                      _line('Wallet balance', formatInr(claim.wallet!['current_balance']), title, muted),
                      _line('After settlement', formatInr(claim.wallet!['balance_after_settlement'] ?? claim.wallet!['expected_balance_after_approval']), title, muted),
                    ],
                    if (singleItem && description.trim().isNotEmpty) _line('Description', description.trim(), title, muted),
                    if (singleItem && firstItem != null) ..._itemExtras(firstItem, title, muted),
                  ],
                ),
              ),
              if (claim.items.length > 1) ...[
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
                              ..._itemExtras(item, title, muted),
                              ..._attachmentWidgets(claim, title, muted, item: item),
                            ],
                          );
                        }),
                      ],
                    ],
                  ),
                ),
              ],
              if (singleItem || claim.items.isEmpty) ...[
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
                        ..._attachmentWidgets(claim, title, muted),
                    ],
                  ),
                ),
              ],
              if (claim.editLockMessage.isNotEmpty || onEdit != null) ...[
                const SizedBox(height: 10),
                _panel(
                  surface,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      if (claim.editLockMessage.isNotEmpty)
                        Text(claim.editLockMessage, style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: title)),
                      if (onEdit != null) ...[
                        if (claim.editLockMessage.isNotEmpty) const SizedBox(height: 8),
                        FilledButton(onPressed: onEdit, child: const Text('Edit Expense')),
                      ],
                    ],
                  ),
                ),
              ],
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
              if (claim.alreadyApproved) ...[
                const SizedBox(height: 10),
                _panel(
                  surface,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('You have approved this expense.', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                      if (claim.remainingRequiredApprovals > 0) ...[
                        const SizedBox(height: 6),
                        Text('Waiting for remaining Director approval.', style: TextStyle(fontSize: 13, color: muted)),
                      ],
                    ],
                  ),
                ),
              ],
              if (claim.interest != null) ...[
                const SizedBox(height: 10),
                _panel(
                  surface,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Interest and income adjustment', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                      const SizedBox(height: 8),
                      _line('Original paid amount', '₹${claim.interest!['original_paid_amount'] ?? '0.00'}', title, muted),
                      _line('Actual paid date', '${claim.interest!['actual_paid_date'] ?? 'Paid Date Verification Pending'}', title, muted),
                      _line('Monthly interest rate', '${claim.interest!['monthly_interest_rate'] ?? '2.00'}%', title, muted),
                      _line('Accrued interest', '₹${claim.interest!['accrued_interest'] ?? '0.00'}', title, muted),
                      _line('Total including interest', '₹${claim.interest!['total_including_interest'] ?? '0.00'}', title, muted),
                      _line('Adjusted principal', '₹${claim.interest!['adjusted_principal'] ?? '0.00'}', title, muted),
                      _line('Remaining active principal', '₹${claim.interest!['active_principal'] ?? '0.00'}', title, muted),
                      _line('Interest status', '${claim.interest!['interest_status_label'] ?? '—'}', title, muted),
                      if ('${claim.interest!['closure_date'] ?? ''}'.isNotEmpty)
                        _line('Interest closure date', '${claim.interest!['closure_date']}', title, muted),
                      _line('Payment type', '${claim.interest!['payment_type_label'] ?? claim.paymentTypeLabel}', title, muted),
                    ],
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
                      Text('Payment History', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                      const SizedBox(height: 8),
                      if ('${claim.payment!['payment_reference'] ?? claim.json['payment_reference'] ?? ''}'.trim().isNotEmpty)
                        _line('Payment ID', '${claim.payment!['payment_reference'] ?? claim.json['payment_reference']}', title, muted),
                      _line('Actual Payment Amount', _inr.format(double.tryParse('${claim.payment!['amount'] ?? claim.amount}') ?? 0), title, muted),
                      _line('Payment Mode', '${claim.payment!['payment_mode_label'] ?? claim.payment!['payment_mode'] ?? '—'}', title, muted),
                      _line('Payment Date', '${claim.payment!['paid_on'] ?? '—'}', title, muted),
                      _line('Payment Status', claim.statusLabel, title, muted),
                      _line('Paid by', '${claim.payment!['paid_by_name'] ?? '—'}', title, muted),
                      if ('${claim.payment!['reference_number'] ?? ''}'.isNotEmpty)
                        _line('Bank UTR / Transaction Reference', '${claim.payment!['reference_number']}', title, muted),
                      if ('${claim.payment!['remarks'] ?? ''}'.isNotEmpty)
                        _line('Remarks', '${claim.payment!['remarks']}', title, muted),
                    ],
                  ),
                ),
              ] else if (claim.paymentStatus == 'paid' || claim.paymentStatus == 'settled_via_wallet') ...[
                const SizedBox(height: 10),
                _panel(
                  surface,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Payment History', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                      const SizedBox(height: 8),
                      if ('${claim.json['payment_reference'] ?? ''}'.trim().isNotEmpty && '${claim.json['payment_reference']}' != '—')
                        _line('Payment ID', '${claim.json['payment_reference']}', title, muted),
                      _line('Actual Payment Amount', amount, title, muted),
                      _line('Payment Mode', claim.paymentStatus == 'settled_via_wallet' ? 'Wallet' : (claim.paymentTypeLabel.isEmpty ? '—' : claim.paymentTypeLabel), title, muted),
                      _line('Payment Date', '${claim.json['actual_paid_date'] ?? claim.json['wallet_settled_at'] ?? '—'}', title, muted),
                      _line('Payment Status', claim.statusLabel, title, muted),
                    ],
                  ),
                ),
              ],
              if (_showActions && claim.status == 'pending_director' && claim.paymentType == 'wallet') ...[
                const SizedBox(height: 12),
                Text(
                  'After director approval, Finance will complete payment. The suggested method does not debit the wallet until Finance chooses Settle with Center Wallet.',
                  style: TextStyle(color: title, fontWeight: FontWeight.w700),
                ),
              ],
              if (_showActions && claim.walletConfirmationRequired) ...[
                CheckboxListTile(
                  contentPadding: EdgeInsets.zero,
                  value: confirmWallet,
                  onChanged: acting ? null : (value) => onConfirmWallet?.call(value ?? false),
                  title: const Text('This expense was paid from center petty cash.'),
                ),
              ],
              if (payable) ...[
                const SizedBox(height: 12),
                KeyedSubtree(
                  key: paymentFormKey,
                  child: _panel(
                  surface,
                  Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Complete Payment', style: TextStyle(fontWeight: FontWeight.w800, color: title)),
                      const SizedBox(height: 8),
                      Material(
                        type: MaterialType.transparency,
                        child: RadioGroup<String>(
                          groupValue: completionMethod.isEmpty ? claim.suggestedCompletionMethod() : completionMethod,
                          onChanged: acting ? (_) {} : (value) => onCompletionMethod?.call(value ?? 'vendor_payment'),
                          child: const Column(
                            children: [
                              RadioListTile<String>(
                                contentPadding: EdgeInsets.zero,
                                title: Text('Direct Payment to Vendor'),
                                value: 'vendor_payment',
                              ),
                              RadioListTile<String>(
                                contentPadding: EdgeInsets.zero,
                                title: Text('Settle with Center Wallet'),
                                value: 'wallet',
                              ),
                            ],
                          ),
                        ),
                      ),
                      if ((completionMethod.isEmpty ? claim.suggestedCompletionMethod() : completionMethod) == 'vendor_payment') ...[
                        _line('Vendor', claim.vendorDisplayName, title, muted),
                        _line('Approved amount', amount, title, muted, emphasize: true),
                        DropdownButtonFormField<String>(
                          initialValue: paymentMode,
                          decoration: const InputDecoration(labelText: 'Payment mode', isDense: true),
                          items: const [
                            DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                            DropdownMenuItem(value: 'upi', child: Text('UPI')),
                            DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                            DropdownMenuItem(value: 'cash', child: Text('Cash')),
                          ],
                          onChanged: (value) => onPaymentMode(value ?? 'upi'),
                        ),
                        const SizedBox(height: 8),
                        TextField(
                          controller: reference,
                          decoration: InputDecoration(
                            labelText: paymentMode == 'cash' ? 'UTR / reference number (optional)' : 'UTR / reference number',
                            isDense: true,
                          ),
                        ),
                      ] else ...[
                        _line('Center', claim.centerName.isEmpty ? '—' : claim.centerName, title, muted),
                        if (claim.wallet != null) ...[
                          _line('Available wallet balance', formatInr(claim.wallet!['available_balance'] ?? claim.wallet!['current_balance']), title, muted),
                          _line('Approved expense amount', amount, title, muted, emphasize: true),
                          _line('Remaining balance after settlement', formatInr(claim.wallet!['balance_after_settlement'] ?? claim.wallet!['expected_balance_after_approval']), title, muted),
                        ],
                      ],
                      OutlinedButton(
                        onPressed: onPickPaidOn,
                        child: Text(paidOn.isEmpty
                            ? ((completionMethod.isEmpty ? claim.suggestedCompletionMethod() : completionMethod) == 'wallet' ? 'Settlement date' : 'Payment date')
                            : '${(completionMethod.isEmpty ? claim.suggestedCompletionMethod() : completionMethod) == 'wallet' ? 'Settlement date' : 'Payment date'}: ${_paymentDateLabel(paidOn)}'),
                      ),
                      TextField(controller: remarks, decoration: const InputDecoration(labelText: 'Remarks', isDense: true)),
                      const SizedBox(height: 10),
                      Row(
                        children: [
                          Expanded(
                            child: FilledButton(
                              onPressed: acting ? null : onPay,
                              style: FilledButton.styleFrom(backgroundColor: AppColors.primary, foregroundColor: Colors.white, elevation: 0),
                              child: const Text('Complete Payment'),
                            ),
                          ),
                          if (claim.canRejectPayment) ...[
                            const SizedBox(width: 8),
                            Expanded(
                              child: OutlinedButton(
                                onPressed: acting ? null : onFinanceReject,
                                style: OutlinedButton.styleFrom(
                                  foregroundColor: AppColors.error,
                                  side: const BorderSide(color: AppColors.error),
                                ),
                                child: const Text('Reject'),
                              ),
                            ),
                          ],
                        ],
                      ),
                    ],
                  ),
                ),
                ),
              ],
            ],
          ),
        ),
        if (_showActions)
          Material(
            color: surface,
            elevation: 8,
            child: SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    TextField(
                      controller: remarks,
                      enabled: !acting,
                      decoration: const InputDecoration(labelText: 'Remarks', isDense: true),
                    ),
                    const SizedBox(height: 10),
                    Row(
                      children: [
                        Expanded(
                          child: SizedBox(
                            height: 48,
                            child: FilledButton(
                              onPressed: acting || !_canApprove ? null : onApprove,
                              style: FilledButton.styleFrom(
                                backgroundColor: AppColors.primary,
                                foregroundColor: Colors.white,
                                elevation: 0,
                                minimumSize: const Size.fromHeight(48),
                              ),
                              child: acting
                                  ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                                  : const Text('Approve'),
                            ),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Expanded(
                          child: SizedBox(
                            height: 48,
                            child: OutlinedButton(
                              onPressed: acting || !_canReject ? null : onReject,
                              style: OutlinedButton.styleFrom(
                                foregroundColor: AppColors.error,
                                side: const BorderSide(color: AppColors.error),
                                minimumSize: const Size.fromHeight(48),
                              ),
                              child: const Text('Reject'),
                            ),
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
      ],
    );
  }

  List<Widget> _itemExtras(Map<String, dynamic> item, Color title, Color muted) {
    final extras = <Widget>[];
    final from = '${item['travel_from'] ?? ''}'.trim();
    final to = '${item['travel_to'] ?? ''}'.trim();
    final km = '${item['travel_km'] ?? item['recorded_km'] ?? ''}'.trim();
    if (from.isNotEmpty) extras.add(_line('From', from, title, muted));
    if (to.isNotEmpty) extras.add(_line('To', to, title, muted));
    if (km.isNotEmpty && km != 'null') extras.add(_line('KM', km, title, muted));
    return extras;
  }

  List<Widget> _attachmentWidgets(ExpenseRecord claim, Color title, Color muted, {Map<String, dynamic>? item}) {
    final rows = _attachmentRows(claim, item: item);
    if (rows.isEmpty) {
      return [
        if (item != null) Text('No attachment uploaded.', style: TextStyle(fontSize: 12, color: muted)),
      ];
    }
    return [
      for (final row in rows)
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
    ];
  }

  List<Widget> _bankLines(Object? raw, String prefix, Color title, Color muted) {
    if (raw is! Map) return const [];
    final bank = Map<String, dynamic>.from(raw);
    final holder = '${bank['account_holder'] ?? ''}'.trim();
    final name = '${bank['bank_name'] ?? ''}'.trim();
    final account = '${bank['account_number'] ?? ''}'.trim();
    final ifsc = '${bank['ifsc'] ?? ''}'.trim();
    final branch = '${bank['branch'] ?? ''}'.trim();
    if (holder.isEmpty && name.isEmpty && account.isEmpty && ifsc.isEmpty) {
      return const [];
    }
    return [
      if (holder.isNotEmpty) _line('$prefix account holder', holder, title, muted),
      if (name.isNotEmpty) _line('$prefix bank', name, title, muted),
      if (account.isNotEmpty) _line('$prefix account number', account, title, muted),
      if (ifsc.isNotEmpty) _line('$prefix IFSC', ifsc, title, muted),
      if (branch.isNotEmpty) _line('$prefix branch', branch, title, muted),
    ];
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
