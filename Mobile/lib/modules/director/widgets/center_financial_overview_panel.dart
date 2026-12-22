import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../auth/providers/auth_controller.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);

class CenterFinancialOverviewPanel extends StatefulWidget {
  const CenterFinancialOverviewPanel({
    super.key,
    required this.auth,
    required this.centerId,
    this.refreshSignal = 0,
    this.apiPrefix = 'director',
  });

  final AuthController auth;
  final int centerId;
  final int refreshSignal;
  final String apiPrefix;

  @override
  State<CenterFinancialOverviewPanel> createState() =>
      _CenterFinancialOverviewPanelState();
}

class _CenterFinancialOverviewPanelState
    extends State<CenterFinancialOverviewPanel> {
  String _period = 'financial_year';
  String? _from;
  String? _to;
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void didUpdateWidget(covariant CenterFinancialOverviewPanel oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (oldWidget.refreshSignal != widget.refreshSignal ||
        oldWidget.centerId != widget.centerId) {
      setState(() => _future = _load());
    }
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(
      SessionStore(),
      onUnauthorized: widget.auth.sessionExpired,
    ).dio;
    try {
      final response = await dio.get(
        '/${widget.apiPrefix}/centers/${widget.centerId}/financial-overview',
        queryParameters: {
          'period': _period,
          if (_period == 'custom' && _from != null) 'from': _from,
          if (_period == 'custom' && _to != null) 'to': _to,
        },
      );
      final body = response.data;
      if (body is Map && body['data'] is Map) {
        return Map<String, dynamic>.from(body['data'] as Map);
      }
    } catch (_) {}
    return const {};
  }

  Future<void> _reload() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  String _money(dynamic value) =>
      _inr.format(double.tryParse('$value') ?? 0);

  Future<void> _pickCustomRange() async {
    final now = DateTime.now();
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(now.year - 10),
      lastDate: now,
    );
    if (picked == null || !mounted) return;
    setState(() {
      _period = 'custom';
      _from = DateFormat('yyyy-MM-dd').format(picked.start);
      _to = DateFormat('yyyy-MM-dd').format(picked.end);
      _future = _load();
    });
    await _future;
  }

  void _openTransactions(String type, String title) {
    context.push(
      '/${widget.apiPrefix}/centers/${widget.centerId}/financial/$type'
      '?period=$_period'
      '${_from != null ? '&from=$_from' : ''}'
      '${_to != null ? '&to=$_to' : ''}',
      extra: title,
    );
  }

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<Map<String, dynamic>>(
      future: _future,
      builder: (context, snapshot) {
        final data = snapshot.data ?? const <String, dynamic>{};
        final net = double.tryParse('${data['net_profit_loss'] ?? 0}') ?? 0;
        final breakEven = data['is_break_even'] == true;
        final profit = !breakEven && net > 0;
        final loss = !breakEven && net < 0;
        final margin = data['profit_loss_margin'];

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Financial overview',
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w800,
                        ),
                  ),
                ),
                TextButton.icon(
                  onPressed: () => context.push(
                    '/${widget.apiPrefix}/centers/${widget.centerId}/incomes',
                  ),
                  icon: const Icon(Icons.add_circle_outline, size: 18),
                  label: const Text('Income'),
                ),
              ],
            ),
            const SizedBox(height: 8),
            SingleChildScrollView(
              scrollDirection: Axis.horizontal,
              child: Row(
                children: [
                  for (final entry in const [
                    ('this_month', 'This month'),
                    ('last_month', 'Last month'),
                    ('financial_year', 'Financial year'),
                    ('all_time', 'All time'),
                  ])
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                        label: Text(entry.$2),
                        selected: _period == entry.$1,
                        onSelected: (_) {
                          setState(() {
                            _period = entry.$1;
                            _from = null;
                            _to = null;
                            _future = _load();
                          });
                        },
                      ),
                    ),
                  ChoiceChip(
                    label: const Text('Custom'),
                    selected: _period == 'custom',
                    onSelected: (_) => _pickCustomRange(),
                  ),
                ],
              ),
            ),
            if (data['from'] != null && data['to'] != null) ...[
              const SizedBox(height: 4),
              Text(
                '${data['from']} – ${data['to']}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ],
            const SizedBox(height: 12),
            if (snapshot.connectionState == ConnectionState.waiting &&
                data.isEmpty)
              const Center(child: Padding(
                padding: EdgeInsets.all(24),
                child: CircularProgressIndicator(),
              ))
            else ...[
              _MetricCard(
                title: 'Total Income',
                amount: _money(data['total_income']),
                colors: const [Color(0xFF064E3B), Color(0xFF10B981)],
                onTap: () => _openTransactions('income', 'Income'),
              ),
              const SizedBox(height: 10),
              _MetricCard(
                title: 'Total Expenses',
                amount: _money(data['total_expenses']),
                colors: const [Color(0xFF7F1D1D), Color(0xFFEF4444)],
                onTap: () => _openTransactions('operating', 'Expenses'),
              ),
              const SizedBox(height: 10),
              Row(
                children: [
                  Expanded(
                    child: _SmallCard(
                      title: 'Asset expenses',
                      amount: _money(data['asset_expenses']),
                      onTap: () => _openTransactions('asset', 'Asset expenses'),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: _SmallCard(
                      title: 'Operating',
                      amount: _money(data['operating_expenses']),
                      onTap: () =>
                          _openTransactions('operating', 'Operating expenses'),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              _NetCard(
                profit: profit,
                loss: loss,
                breakEven: breakEven,
                amount: _money(net.abs()),
                marginLabel: margin == null
                    ? '—'
                    : '${double.tryParse('$margin')?.toStringAsFixed(2) ?? margin}%',
              ),
              if ((double.tryParse(
                      '${data['outstanding_payments'] ?? 0}') ??
                  0) >
                  0) ...[
                const SizedBox(height: 10),
                Text(
                  'Outstanding payments: ${_money(data['outstanding_payments'])}',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        color: const Color(0xFFB45309),
                        fontWeight: FontWeight.w600,
                      ),
                ),
              ],
            ],
            const SizedBox(height: 8),
            Align(
              alignment: Alignment.centerRight,
              child: IconButton(
                tooltip: 'Refresh finances',
                onPressed: _reload,
                icon: const Icon(Icons.refresh_rounded),
              ),
            ),
          ],
        );
      },
    );
  }
}

class _MetricCard extends StatelessWidget {
  const _MetricCard({
    required this.title,
    required this.amount,
    required this.colors,
    this.onTap,
  });

  final String title;
  final String amount;
  final List<Color> colors;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.transparent,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(18),
        child: Ink(
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(18),
            gradient: LinearGradient(colors: colors),
          ),
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 14),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      title,
                      style: const TextStyle(
                        color: Colors.white70,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    const SizedBox(height: 4),
                    Text(
                      amount,
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 22,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ],
                ),
              ),
              const Icon(Icons.chevron_right_rounded, color: Colors.white70),
            ],
          ),
        ),
      ),
    );
  }
}

class _SmallCard extends StatelessWidget {
  const _SmallCard({
    required this.title,
    required this.amount,
    this.onTap,
  });

  final String title;
  final String amount;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                title,
                style: Theme.of(context).textTheme.labelLarge?.copyWith(
                      fontWeight: FontWeight.w700,
                    ),
              ),
              const SizedBox(height: 6),
              Text(
                amount,
                style: Theme.of(context).textTheme.titleMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                    ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _NetCard extends StatelessWidget {
  const _NetCard({
    required this.profit,
    required this.loss,
    required this.breakEven,
    required this.amount,
    required this.marginLabel,
  });

  final bool profit;
  final bool loss;
  final bool breakEven;
  final String amount;
  final String marginLabel;

  @override
  Widget build(BuildContext context) {
    final Color bg;
    final String label;
    if (profit) {
      bg = const Color(0xFFD1FAE5);
      label = 'Net profit';
    } else if (loss) {
      bg = const Color(0xFFFECACA);
      label = 'Net loss';
    } else {
      bg = const Color(0xFFE2E8F0);
      label = 'Break-even';
    }
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
      decoration: BoxDecoration(
        color: bg,
        borderRadius: BorderRadius.circular(18),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            label,
            style: Theme.of(context).textTheme.titleSmall?.copyWith(
                  fontWeight: FontWeight.w800,
                ),
          ),
          const SizedBox(height: 4),
          Text(
            amount,
            style: Theme.of(context).textTheme.headlineSmall?.copyWith(
                  fontWeight: FontWeight.w900,
                ),
          ),
          Text('Margin: $marginLabel'),
        ],
      ),
    );
  }
}