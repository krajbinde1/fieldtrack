import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/expense_api.dart';
import '../widgets/expense_list_widgets.dart';
import 'expense_dashboard_screen.dart';

enum ExpenseAudience { team, coordinator, director, admin }

class ExpenseQueueScreen extends StatefulWidget {
  const ExpenseQueueScreen({
    super.key,
    required this.apiPrefix,
    required this.detailPrefix,
    this.showMine = false,
    this.centerId,
    this.audience = ExpenseAudience.team,
  });

  final String apiPrefix;
  final String detailPrefix;
  final bool showMine;
  final int? centerId;
  final ExpenseAudience audience;

  @override
  State<ExpenseQueueScreen> createState() => _ExpenseQueueScreenState();
}

class _ExpenseQueueScreenState extends State<ExpenseQueueScreen> {
  late String _status;
  Map<String, int> _counts = const {};
  late Future<ExpenseQueueResult> _future;

  @override
  void initState() {
    super.initState();
    _status = _filters.first.key;
    _future = _load();
  }

  List<ExpenseFilterOption> get _filters => switch (widget.audience) {
        ExpenseAudience.admin => const [
            ExpenseFilterOption('pending', 'Pending Payment', ExpenseTone.payment),
            ExpenseFilterOption('paid', 'Paid', ExpenseTone.paid),
            ExpenseFilterOption('rejected', 'Rejected', ExpenseTone.rejected),
            ExpenseFilterOption('history', 'History', ExpenseTone.approved),
          ],
        ExpenseAudience.director => const [
            ExpenseFilterOption('pending', 'Pending Final Approval', ExpenseTone.pending),
            ExpenseFilterOption('approved', 'Approved', ExpenseTone.approved),
            ExpenseFilterOption('rejected', 'Rejected', ExpenseTone.rejected),
            ExpenseFilterOption('pending_payment', 'Pending Payment', ExpenseTone.payment),
            ExpenseFilterOption('paid', 'Paid', ExpenseTone.paid),
          ],
        _ => const [
            ExpenseFilterOption('pending', 'Pending Approval', ExpenseTone.pending),
            ExpenseFilterOption('approved', 'Approved', ExpenseTone.approved),
            ExpenseFilterOption('rejected', 'Rejected', ExpenseTone.rejected),
          ],
      };

  Future<ExpenseQueueResult> _load() async {
    final result = await (await ExpenseApi.create()).queue(widget.apiPrefix, status: _status);
    if (mounted) {
      setState(() => _counts = result.counts);
    }
    return result;
  }

  Widget _queue() {
    return Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 0),
          child: ExpenseFilterBar(
            options: _filters,
            selected: _status,
            counts: _counts,
            onSelected: (value) => setState(() {
              _status = value;
              _future = _load();
            }),
          ),
        ),
        Expanded(
          child: FutureBuilder<ExpenseQueueResult>(
            future: _future,
            builder: (context, snapshot) {
              if (snapshot.connectionState != ConnectionState.done) {
                return const PgLoadingState();
              }
              if (snapshot.hasError) {
                return PgErrorState(message: '${snapshot.error}', onRetry: () => setState(() => _future = _load()));
              }
              final items = snapshot.data?.claims ?? const <ExpenseRecord>[];
              if (items.isEmpty) {
                return const PgEmptyState(message: 'No expenses in this list.');
              }
              return ListView.builder(
                padding: const EdgeInsets.all(AppSpacing.screenPadding),
                itemCount: items.length,
                itemBuilder: (context, index) {
                  final claim = items[index];
                  return ExpenseClaimCard(
                    claim: claim,
                    showEmployee: true,
                    onView: () => context.push('${widget.detailPrefix}/${claim.id}'),
                  );
                },
              );
            },
          ),
        ),
      ],
    );
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.showMine) {
      return PgPageScaffold(
        title: 'Expenses',
        showBack: true,
        body: _queue(),
      );
    }

    return DefaultTabController(
      length: 2,
      child: PgPageScaffold(
        title: 'Expenses',
        showBack: true,
        bottom: TabBar(
          labelColor: Theme.of(context).colorScheme.onSurface,
          unselectedLabelColor: Theme.of(context).colorScheme.onSurfaceVariant,
          indicatorColor: Theme.of(context).colorScheme.primary,
          tabs: const [
            Tab(text: 'My Expenses'),
            Tab(text: 'Team Approvals'),
          ],
        ),
        body: TabBarView(
          children: [
            ExpenseDashboardScreen(centerId: widget.centerId, embedded: true),
            _queue(),
          ],
        ),
      ),
    );
  }
}
