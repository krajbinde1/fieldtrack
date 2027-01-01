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
    if (_sending || !_claim.canSendReminder || _claim.reminderCoolingDown) return;
    setState(() => _sending = true);
    try {
      final result = await (await ExpenseApi.create()).remind(widget.apiPrefix, _claim.id);
      if (!mounted) return;
      setState(() => _claim = result.claim);
      widget.onUpdated?.call(result.claim);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(result.message)));
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!_claim.reminderVisible) return const SizedBox.shrink();

    final pendingWith = [
      if (_claim.reminderPendingWithRole.isNotEmpty) _claim.reminderPendingWithRole,
      if (_claim.reminderPendingWithUser.isNotEmpty) _claim.reminderPendingWithUser,
    ].join(' · ');
    final canTap = _claim.canSendReminder && !_claim.reminderCoolingDown && !_sending;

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
