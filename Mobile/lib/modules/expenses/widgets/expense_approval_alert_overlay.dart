import 'dart:async';

import 'package:flutter/material.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/push/expense_approval_alert_controller.dart';

class ExpenseApprovalAlertOverlay extends StatelessWidget {
  const ExpenseApprovalAlertOverlay({super.key});

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: ExpenseApprovalAlertController.instance,
      builder: (context, _) {
        final controller = ExpenseApprovalAlertController.instance;
        final alert = controller.activeAlert;
        final visible = alert != null || controller.loading;
        if (!visible) {
          return const IgnorePointer(child: SizedBox.shrink());
        }

        return Material(
          color: AppColors.primary,
          child: SafeArea(
            child: alert == null
                ? const Center(
                    child: CircularProgressIndicator(color: Colors.white),
                  )
                : _AlertBody(alert: alert),
          ),
        );
      },
    );
  }
}

class _AlertBody extends StatelessWidget {
  const _AlertBody({required this.alert});

  final ExpenseApprovalAlertData alert;

  @override
  Widget build(BuildContext context) {
    final textTheme = Theme.of(context).textTheme;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            AppSpacing.md,
            AppSpacing.lg,
            AppSpacing.sm,
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'New Expense Approval',
                style: textTheme.headlineSmall?.copyWith(
                  color: Colors.white,
                  fontWeight: FontWeight.w700,
                ),
              ),
              const SizedBox(height: AppSpacing.xs),
              Text(
                'A new expense request needs your decision.',
                style: textTheme.bodyMedium?.copyWith(
                  color: Colors.white.withValues(alpha: 0.88),
                ),
              ),
            ],
          ),
        ),
        Expanded(
          child: Container(
            width: double.infinity,
            decoration: const BoxDecoration(
              color: AppColors.background,
              borderRadius: BorderRadius.vertical(top: Radius.circular(28)),
            ),
            child: SingleChildScrollView(
              padding: const EdgeInsets.all(AppSpacing.lg),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _SummaryCard(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Expense Request ID',
                          style: _labelStyle(textTheme),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          alert.claimNumber,
                          style: _valueStyle(textTheme, large: true),
                        ),
                        const SizedBox(height: AppSpacing.md),
                        Text(
                          'Total Expense Amount',
                          style: _labelStyle(textTheme),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          '₹ ${alert.totalAmount}',
                          style: _valueStyle(textTheme, large: true),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(height: AppSpacing.md),
                  _SummaryCard(
                    child: Column(
                      children: [
                        _InfoRow(
                          label: 'Requested By',
                          value: alert.requestedBy,
                        ),
                        _InfoRow(
                          label: 'Employee Designation',
                          value: alert.employeeDesignation,
                        ),
                        _InfoRow(
                          label: 'Center Name',
                          value: alert.centerName,
                        ),
                        _InfoRow(
                          label: 'Expense Category',
                          value: alert.expenseCategory,
                        ),
                        _InfoRow(
                          label: 'Payment Type',
                          value: alert.paymentType,
                        ),
                        _InfoRow(
                          label: 'Submission Date and Time',
                          value: alert.submittedAt,
                        ),
                        _InfoRow(
                          label: 'Current Approval Stage',
                          value: alert.approvalStage,
                          highlight: true,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
        Container(
          color: AppColors.background,
          padding: const EdgeInsets.fromLTRB(
            AppSpacing.lg,
            0,
            AppSpacing.lg,
            AppSpacing.lg,
          ),
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton(
                  onPressed: () =>
                      unawaited(ExpenseApprovalAlertController.instance.ignoreActive()),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: AppColors.textSecondary,
                    side: const BorderSide(color: AppColors.border),
                    padding: const EdgeInsets.symmetric(vertical: 14),
                  ),
                  child: const Text('Ignore'),
                ),
              ),
              const SizedBox(width: AppSpacing.md),
              Expanded(
                flex: 2,
                child: FilledButton(
                  onPressed: () =>
                      unawaited(ExpenseApprovalAlertController.instance.viewActive()),
                  style: FilledButton.styleFrom(
                    backgroundColor: AppColors.secondary,
                    padding: const EdgeInsets.symmetric(vertical: 14),
                  ),
                  child: const Text('View Expense'),
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  TextStyle? _labelStyle(TextTheme textTheme) => textTheme.labelMedium?.copyWith(
        color: AppColors.textSecondary,
        fontWeight: FontWeight.w600,
      );

  TextStyle? _valueStyle(TextTheme textTheme, {bool large = false}) =>
      (large ? textTheme.titleLarge : textTheme.bodyLarge)?.copyWith(
        color: AppColors.textPrimary,
        fontWeight: FontWeight.w600,
      );
}

class _SummaryCard extends StatelessWidget {
  const _SummaryCard({required this.child});

  final Widget child;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(AppSpacing.lg),
        child: child,
      ),
    );
  }
}

class _InfoRow extends StatelessWidget {
  const _InfoRow({
    required this.label,
    required this.value,
    this.highlight = false,
  });

  final String label;
  final String value;
  final bool highlight;

  @override
  Widget build(BuildContext context) {
    final textTheme = Theme.of(context).textTheme;
    final display = value.trim().isEmpty ? '—' : value.trim();

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            flex: 5,
            child: Text(
              label,
              style: textTheme.bodyMedium?.copyWith(
                color: AppColors.textSecondary,
              ),
            ),
          ),
          Expanded(
            flex: 6,
            child: Text(
              display,
              textAlign: TextAlign.end,
              style: textTheme.bodyMedium?.copyWith(
                color: highlight ? AppColors.warning : AppColors.textPrimary,
                fontWeight: highlight ? FontWeight.w700 : FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }
}