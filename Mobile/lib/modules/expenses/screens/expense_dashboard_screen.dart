import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/expense_api.dart';
import '../widgets/expense_list_widgets.dart';

class ExpenseDashboardScreen extends StatefulWidget {
  const ExpenseDashboardScreen({super.key, this.centerId, this.embedded = false});

  final int? centerId;
  final bool embedded;

  @override
  State<ExpenseDashboardScreen> createState() => _ExpenseDashboardScreenState();
}

class _ExpenseDashboardScreenState extends State<ExpenseDashboardScreen> {
  late Future<({ExpenseSummary summary, List<ExpenseRecord> claims})> _future;
  String _filter = 'all';

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<({ExpenseSummary summary, List<ExpenseRecord> claims})> _load() async {
    return (await ExpenseApi.create()).mine();
  }

  Future<void> _refresh() async {
    setState(() => _future = _load());
    await _future;
  }

  bool _matches(ExpenseRecord claim) => _matchesFilter(_filter, claim);

  bool _matchesFilter(String filter, ExpenseRecord claim) {
    final pending = claim.status.startsWith('pending') || claim.status == 'needs_resolution';
    final awaitingPayment = claim.status == 'approved' && claim.paymentStatus != 'paid';
    return switch (filter) {
      'pending' => pending,
      'approved' => awaitingPayment,
      'pending_payment' => awaitingPayment,
      'rejected' => claim.status == 'rejected',
      'paid' => claim.paymentStatus == 'paid',
      _ => true,
    };
  }

  Map<String, int> _counts(List<ExpenseRecord> claims) {
    int count(String key) => claims.where((claim) => _matchesFilter(key, claim)).length;
    return {
      'pending': count('pending'),
      'approved': count('approved'),
      'pending_payment': count('pending_payment'),
      'paid': count('paid'),
      'rejected': count('rejected'),
    };
  }

  String _rejectedAmount(List<ExpenseRecord> claims) {
    final total = claims
        .where((claim) => claim.status == 'rejected')
        .fold<double>(0, (sum, claim) => sum + (double.tryParse(claim.amount) ?? 0));
    return total.toStringAsFixed(2);
  }

  @override
  Widget build(BuildContext context) {
    final content = RefreshIndicator(
        onRefresh: _refresh,
        child: FutureBuilder(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return const PgLoadingState();
            }
            if (snapshot.hasError) {
              return PgErrorState(message: '${snapshot.error}', onRetry: _refresh);
            }
            final data = snapshot.data!;
            final money = NumberFormat.currency(locale: 'en_IN', symbol: '₹');
            String amount(String value) =>
                money.format(double.tryParse(value) ?? 0);
            return ListView(
              padding: const EdgeInsets.all(AppSpacing.screenPadding),
              children: [
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _Amount(
                      label: 'Total Submitted',
                      value: amount(data.summary.totalSubmitted),
                      onTap: () => setState(() => _filter = 'all'),
                    ),
                    _Amount(
                      label: 'Pending Approval',
                      value: amount(data.summary.pendingApproval),
                      onTap: () => setState(() => _filter = 'pending'),
                    ),
                    _Amount(
                      label: 'Approved',
                      value: amount(data.summary.approved),
                      onTap: () => setState(() => _filter = 'approved'),
                    ),
                    _Amount(
                      label: 'Rejected',
                      value: amount(_rejectedAmount(data.claims)),
                      onTap: () => setState(() => _filter = 'rejected'),
                    ),
                    _Amount(
                      label: 'Paid',
                      value: amount(data.summary.paid),
                      onTap: () => setState(() => _filter = 'paid'),
                    ),
                  ],
                ),
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed: () async {
                    final center = widget.centerId;
                    await context.push(center == null ? '/expenses/new' : '/expenses/new?center_id=$center');
                    if (mounted) await _refresh();
                  },
                  icon: const Icon(Icons.add_rounded),
                  label: const Text('Add Expense'),
                ),
                const SizedBox(height: 16),
                ExpenseFilterBar(
                  selected: _filter,
                  counts: _counts(data.claims),
                  onSelected: (value) => setState(() => _filter = value),
                  options: const [
                    ExpenseFilterOption('pending', 'Pending Approval', ExpenseTone.pending),
                    ExpenseFilterOption('approved', 'Approved', ExpenseTone.approved),
                    ExpenseFilterOption('pending_payment', 'Pending Payment', ExpenseTone.payment),
                    ExpenseFilterOption('paid', 'Paid', ExpenseTone.paid),
                    ExpenseFilterOption('rejected', 'Rejected', ExpenseTone.rejected),
                  ],
                ),
                const SizedBox(height: 12),
                Text('History', style: Theme.of(context).textTheme.titleMedium),
                const SizedBox(height: 8),
                if (data.claims.where(_matches).isEmpty)
                  const PgEmptyState(message: 'No expenses in this list.')
                else
                  ...data.claims.where(_matches).map(
                    (claim) => ExpenseClaimCard(
                      claim: claim,
                      onView: () async {
                        await context.push('/expenses/${claim.id}');
                        if (mounted) await _refresh();
                      },
                    ),
                  ),
              ],
            );
          },
        ),
    );
    if (widget.embedded) return content;
    return PgPageScaffold(
      title: 'My Expenses',
      showBack: true,
      body: content,
    );
  }
}

class _Amount extends StatelessWidget {
  const _Amount({required this.label, required this.value, this.onTap});
  final String label;
  final String value;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: 160,
      child: PgCard(
        onTap: onTap,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: const TextStyle(color: AppColors.textSecondary, fontSize: 12)),
            const SizedBox(height: 4),
            Text(value, style: const TextStyle(fontWeight: FontWeight.w700)),
          ],
        ),
      ),
    );
  }
}
