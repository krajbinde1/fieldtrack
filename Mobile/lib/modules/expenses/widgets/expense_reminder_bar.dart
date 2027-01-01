import 'package:flutter/material.dart';

import '../../../core/design/app_design_tokens.dart';
import '../api/expense_api.dart';

class ExpenseReminderBar extends StatefulWidget {
  const ExpenseReminderBar({
    super.key,
    required this.claim,
    required this.apiPrefix,
    this.compact = false,
    this.onUpdated,
  });

  final ExpenseRecord claim;
  final String apiPrefix;
  final bool compact;
  final ValueChanged<ExpenseRecord>? onUpdated;

  @override
  State<ExpenseReminderBar> createState() => _ExpenseReminderBarState();
}

class ExpenseReminderIconButton extends StatefulWidget {
  const ExpenseReminderIconButton({
    super.key,
    required this.claim,
    required this.apiPrefix,
    this.onUpdated,
  });

  final ExpenseRecord claim;
  final String apiPrefix;
  final ValueChanged<ExpenseRecord>? onUpdated;

  @override
  State<ExpenseReminderIconButton> createState() => _ExpenseReminderIconButtonState();
}

class _ExpenseReminderBarState extends State<ExpenseReminderBar> {
  bool _sending = false;
  late ExpenseRecord _claim;

  @override
  void initState() {
    super.initState();
    _claim = widget.claim;
  }

  @override
  void didUpdateWidget(covariant ExpenseReminderBar oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.claim.id != widget.claim.id || oldWidget.claim.json != widget.claim.json) {
      _claim = widget.claim;
    }
  }

  Future<void> _send() async {
    final updated = await sendExpenseReminder(
      context: context,
      claim: _claim,
      apiPrefix: widget.apiPrefix,
      sending: _sending,
      onSending: (value) {
        if (mounted) setState(() => _sending = value);
      },
    );
    if (updated == null || !mounted) return;
    setState(() => _claim = updated);
    widget.onUpdated?.call(updated);
  }

  @override
  Widget build(BuildContext context) {
    if (!_claim.reminderVisible) return const SizedBox.shrink();

    final pendingWith = [
      if (_claim.reminderPendingWithRole.isNotEmpty) _claim.reminderPendingWithRole,
      if (_claim.reminderPendingWithUser.isNotEmpty) _claim.reminderPendingWithUser,
    ].join(' · ');
    final canTap = _claim.canSendReminder && !_claim.reminderCoolingDown && !_sending;
    final history = _claim.reminderHistory;

    return Container(
      width: double.infinity,
      margin: EdgeInsets.only(top: widget.compact ? 8 : 12),
      padding: const EdgeInsets.fromLTRB(10, 8, 10, 8),
      decoration: BoxDecoration(
        color: AppDesignTokens.expenseCardBackground,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: AppDesignTokens.cardBorder),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (pendingWith.isNotEmpty)
            Text(
              'Pending With: $pendingWith',
              style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppDesignTokens.primaryText),
            ),
          if (_claim.reminderPendingSince.isNotEmpty)
            Text(
              'Pending Since: ${_claim.reminderPendingSince}',
              style: const TextStyle(fontSize: 12, color: AppDesignTokens.secondaryText),
            ),
          Text(
            _claim.reminderLastSent.isEmpty
                ? 'Last Reminder Sent: —'
                : 'Last Reminder Sent: ${_claim.reminderLastSent}',
            style: const TextStyle(fontSize: 12, color: AppDesignTokens.secondaryText),
          ),
          if (history.isNotEmpty) ...[
            const SizedBox(height: 6),
            const Text(
              'Reminder History',
              style: TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: AppDesignTokens.primaryText),
            ),
            for (final row in history)
              Text(
                row,
                style: const TextStyle(fontSize: 12, color: AppDesignTokens.secondaryText),
              ),
          ],
          if (_claim.canSendReminder) ...[
            const SizedBox(height: 8),
            Align(
              alignment: Alignment.centerLeft,
              child: FilledButton.icon(
                onPressed: canTap ? _send : null,
                icon: _sending
                    ? const SizedBox(
                        width: 14,
                        height: 14,
                        child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                      )
                    : const Icon(Icons.notifications_active_outlined, size: 16),
                label: Text(_claim.reminderCoolingDown ? 'Reminder Sent' : 'Send Reminder'),
                style: FilledButton.styleFrom(
                  backgroundColor: AppDesignTokens.brandRoyal,
                  foregroundColor: Colors.white,
                  disabledBackgroundColor: AppDesignTokens.brandTurquoise.withValues(alpha: 0.45),
                  disabledForegroundColor: Colors.white,
                  elevation: 0,
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
                  minimumSize: const Size(0, 34),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  textStyle: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _ExpenseReminderIconButtonState extends State<ExpenseReminderIconButton> {
  bool _sending = false;
  late ExpenseRecord _claim;

  @override
  void initState() {
    super.initState();
    _claim = widget.claim;
  }

  @override
  void didUpdateWidget(covariant ExpenseReminderIconButton oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.claim.id != widget.claim.id || oldWidget.claim.json != widget.claim.json) {
      _claim = widget.claim;
    }
  }

  Future<void> _send() async {
    final updated = await sendExpenseReminder(
      context: context,
      claim: _claim,
      apiPrefix: widget.apiPrefix,
      sending: _sending,
      onSending: (value) {
        if (mounted) setState(() => _sending = value);
      },
    );
    if (updated == null || !mounted) return;
    setState(() => _claim = updated);
    widget.onUpdated?.call(updated);
  }

  @override
  Widget build(BuildContext context) {
    if (!_claim.canSendReminder) return const SizedBox.shrink();

    return SizedBox(
      width: 34,
      height: 34,
      child: OutlinedButton(
        onPressed: _sending ? null : _send,
        style: OutlinedButton.styleFrom(
          foregroundColor: AppDesignTokens.brandRoyal,
          side: const BorderSide(color: AppDesignTokens.brandRoyal),
          padding: EdgeInsets.zero,
          minimumSize: const Size(34, 34),
          tapTargetSize: MaterialTapTargetSize.shrinkWrap,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(8)),
        ),
        child: _sending
            ? const SizedBox(
                width: 14,
                height: 14,
                child: CircularProgressIndicator(strokeWidth: 2),
              )
            : const Icon(Icons.notifications_none_outlined, size: 18),
      ),
    );
  }
}

Future<ExpenseRecord?> sendExpenseReminder({
  required BuildContext context,
  required ExpenseRecord claim,
  required String apiPrefix,
  required bool sending,
  required ValueChanged<bool> onSending,
}) async {
  if (sending || !claim.canSendReminder || claim.reminderCoolingDown) return null;

  final confirmed = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      title: const Text('Send Reminder'),
      content: const Text('Send a reminder for this pending expense?'),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: const Text('Cancel'),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, true),
          child: const Text('Send Reminder'),
        ),
      ],
    ),
  );
  if (confirmed != true || !context.mounted) return null;

  onSending(true);
  try {
    final result = await (await ExpenseApi.create()).remind(apiPrefix, claim.id);
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(result.message)));
    }
    return result.claim;
  } catch (error) {
    if (context.mounted) {
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
    return null;
  } finally {
    onSending(false);
  }
}
