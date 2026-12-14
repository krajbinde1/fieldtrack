import 'package:flutter/material.dart';

import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../api/expense_api.dart';

enum ExpenseTone { pending, approved, payment, paid, rejected }

class ExpenseFilterOption {
  const ExpenseFilterOption(this.key, this.label, this.tone);

  final String key;
  final String label;
  final ExpenseTone tone;
}

ExpenseTone expenseToneFor(ExpenseRecord claim) {
  if (claim.paymentStatus == 'paid') return ExpenseTone.paid;
  if (claim.status == 'rejected') return ExpenseTone.rejected;
  if (claim.status == 'approved') return ExpenseTone.payment;
  return ExpenseTone.pending;
}

class ExpenseFilterBar extends StatelessWidget {
  const ExpenseFilterBar({
    super.key,
    required this.options,
    required this.selected,
    required this.onSelected,
    this.counts = const {},
  });

  final List<ExpenseFilterOption> options;
  final String selected;
  final ValueChanged<String> onSelected;
  final Map<String, int> counts;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: 8,
      runSpacing: 8,
      children: [
        for (final option in options)
          _ExpenseFilterChip(
            label: _label(option),
            tone: option.tone,
            selected: selected == option.key,
            onTap: () => onSelected(option.key),
          ),
      ],
    );
  }

  String _label(ExpenseFilterOption option) {
    final count = counts[option.key];
    if (count == null) return option.label;
    return '${option.label} ($count)';
  }
}

class _ExpenseFilterChip extends StatelessWidget {
  const _ExpenseFilterChip({
    required this.label,
    required this.tone,
    required this.selected,
    required this.onTap,
  });

  final String label;
  final ExpenseTone tone;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final dark = Theme.of(context).brightness == Brightness.dark;
    final colors = _ExpenseToneColors.of(tone, dark);
    return Material(
      color: selected ? colors.selectedBackground : colors.background,
      borderRadius: BorderRadius.circular(20),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(20),
        child: Container(
          constraints: const BoxConstraints(minHeight: 40),
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 8),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(20),
            border: Border.all(color: selected ? colors.selectedBackground : colors.border, width: 1.5),
          ),
          child: Text(
            label,
            style: TextStyle(
              color: selected ? colors.selectedForeground : colors.foreground,
              fontWeight: FontWeight.w700,
              fontSize: 13,
            ),
          ),
        ),
      ),
    );
  }
}

class ExpenseStageBadge extends StatelessWidget {
  const ExpenseStageBadge({super.key, required this.label, required this.tone});

  final String label;
  final ExpenseTone tone;

  @override
  Widget build(BuildContext context) {
    final colors = _ExpenseToneColors.of(tone, Theme.of(context).brightness == Brightness.dark);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: colors.background,
        borderRadius: BorderRadius.circular(8),
        border: Border.all(color: colors.border),
      ),
      child: Text(
        label,
        style: TextStyle(color: colors.foreground, fontSize: 12, fontWeight: FontWeight.w700),
      ),
    );
  }
}

class ExpenseClaimCard extends StatelessWidget {
  const ExpenseClaimCard({
    super.key,
    required this.claim,
    required this.onView,
    this.showEmployee = false,
  });

  final ExpenseRecord claim;
  final VoidCallback onView;
  final bool showEmployee;

  @override
  Widget build(BuildContext context) {
    final item = claim.items.isEmpty ? null : claim.items.first;
    final category = '${item?['type_label'] ?? claim.number}';
    final date = '${item?['expense_date'] ?? ''}'.trim();
    final tone = expenseToneFor(claim);
    final scheme = Theme.of(context).colorScheme;

    return Padding(
      padding: const EdgeInsets.only(bottom: AppSpacing.sm),
      child: PgCard(
        onTap: onView,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Expanded(
                  child: Text(
                    category,
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16, color: scheme.onSurface),
                  ),
                ),
                Text(
                  '₹${claim.amount}',
                  style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: scheme.onSurface),
                ),
              ],
            ),
            const SizedBox(height: 8),
            if (showEmployee && claim.employeeName.isNotEmpty)
              _line(context, 'Employee', claim.employeeName),
            if (claim.centerName.isNotEmpty) _line(context, 'Center', claim.centerName),
            if (date.isNotEmpty) _line(context, 'Date', date),
            const SizedBox(height: 8),
            ExpenseStageBadge(label: claim.statusLabel, tone: tone),
            Align(
              alignment: Alignment.centerRight,
              child: TextButton(
                onPressed: onView,
                child: const Text('View Details'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _line(BuildContext context, String label, String value) {
    final color = Theme.of(context).colorScheme.onSurface;
    return Padding(
      padding: const EdgeInsets.only(bottom: 2),
      child: Text('$label: $value', style: TextStyle(color: color, fontSize: 14)),
    );
  }
}

class _ExpenseToneColors {
  const _ExpenseToneColors({
    required this.background,
    required this.foreground,
    required this.border,
    required this.selectedBackground,
    required this.selectedForeground,
  });

  final Color background;
  final Color foreground;
  final Color border;
  final Color selectedBackground;
  final Color selectedForeground;

  static _ExpenseToneColors of(ExpenseTone tone, bool dark) {
    return switch (tone) {
      ExpenseTone.pending => dark
          ? const _ExpenseToneColors(
              background: Color(0xFF78350F),
              foreground: Color(0xFFFEF3C7),
              border: Color(0xFFF59E0B),
              selectedBackground: Color(0xFFF59E0B),
              selectedForeground: Color(0xFF1C1917),
            )
          : const _ExpenseToneColors(
              background: Color(0xFFFFF7ED),
              foreground: Color(0xFF9A3412),
              border: Color(0xFFFDBA74),
              selectedBackground: Color(0xFFF59E0B),
              selectedForeground: Color(0xFF1C1917),
            ),
      ExpenseTone.approved => dark
          ? const _ExpenseToneColors(
              background: Color(0xFF1E3A8A),
              foreground: Color(0xFFDBEAFE),
              border: Color(0xFF60A5FA),
              selectedBackground: Color(0xFF2563EB),
              selectedForeground: Color(0xFFF8FAFC),
            )
          : const _ExpenseToneColors(
              background: Color(0xFFEFF6FF),
              foreground: Color(0xFF1D4ED8),
              border: Color(0xFF93C5FD),
              selectedBackground: Color(0xFF2563EB),
              selectedForeground: Color(0xFFF8FAFC),
            ),
      ExpenseTone.payment => dark
          ? const _ExpenseToneColors(
              background: Color(0xFF4C1D95),
              foreground: Color(0xFFEDE9FE),
              border: Color(0xFFC4B5FD),
              selectedBackground: Color(0xFF7C3AED),
              selectedForeground: Color(0xFFF8FAFC),
            )
          : const _ExpenseToneColors(
              background: Color(0xFFF5F3FF),
              foreground: Color(0xFF6D28D9),
              border: Color(0xFFC4B5FD),
              selectedBackground: Color(0xFF7C3AED),
              selectedForeground: Color(0xFFF8FAFC),
            ),
      ExpenseTone.paid => dark
          ? const _ExpenseToneColors(
              background: Color(0xFF14532D),
              foreground: Color(0xFFDCFCE7),
              border: Color(0xFF4ADE80),
              selectedBackground: Color(0xFF16A34A),
              selectedForeground: Color(0xFFF8FAFC),
            )
          : const _ExpenseToneColors(
              background: Color(0xFFF0FDF4),
              foreground: Color(0xFF166534),
              border: Color(0xFF86EFAC),
              selectedBackground: Color(0xFF16A34A),
              selectedForeground: Color(0xFFF8FAFC),
            ),
      ExpenseTone.rejected => dark
          ? const _ExpenseToneColors(
              background: Color(0xFF7F1D1D),
              foreground: Color(0xFFFEE2E2),
              border: Color(0xFFF87171),
              selectedBackground: Color(0xFFDC2626),
              selectedForeground: Color(0xFFF8FAFC),
            )
          : const _ExpenseToneColors(
              background: Color(0xFFFEF2F2),
              foreground: Color(0xFFB91C1C),
              border: Color(0xFFFCA5A5),
              selectedBackground: Color(0xFFDC2626),
              selectedForeground: Color(0xFFF8FAFC),
            ),
    };
  }
}
