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

  String _signedMoney(double net) {
    if (net > 0) return '+${_inr.format(net)}';
    if (net < 0) return '-${_inr.format(net.abs())}';
    return _inr.format(0);
  }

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

        return Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Financial overview',
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                        ),
                  ),
                ),
                TextButton.icon(
                  style: TextButton.styleFrom(
                    visualDensity: VisualDensity.compact,
                    padding: const EdgeInsets.symmetric(horizontal: 8),
                    tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                  ),
                  onPressed: () => context.push(
                    '/${widget.apiPrefix}/centers/${widget.centerId}/incomes',
                  ),
                  icon: const Icon(Icons.add_circle_outline, size: 16),
                  label: const Text('Income', style: TextStyle(fontSize: 13)),
                ),
                IconButton(
                  tooltip: 'Refresh finances',
                  visualDensity: VisualDensity.compact,
                  padding: EdgeInsets.zero,
                  constraints: const BoxConstraints(
                    minWidth: 32,
                    minHeight: 32,
                  ),
                  onPressed: _reload,
                  icon: const Icon(Icons.refresh_rounded, size: 20),
                ),
              ],
            ),
            const SizedBox(height: 6),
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
                      padding: const EdgeInsets.only(right: 6),
                      child: ChoiceChip(
                        label: Text(
                          entry.$2,
                          style: const TextStyle(fontSize: 12),
                        ),
                        visualDensity: VisualDensity.compact,
                        materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                        labelPadding: const EdgeInsets.symmetric(horizontal: 6),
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
                    label: const Text('Custom', style: TextStyle(fontSize: 12)),
                    visualDensity: VisualDensity.compact,
                    materialTapTargetSize: MaterialTapTargetSize.shrinkWrap,
                    labelPadding: const EdgeInsets.symmetric(horizontal: 6),
                    selected: _period == 'custom',
                    onSelected: (_) => _pickCustomRange(),
                  ),
                ],
              ),
            ),
            if (data['from'] != null && data['to'] != null) ...[
              const SizedBox(height: 2),
              Text(
                '${data['from']} – ${data['to']}',
                style: Theme.of(context).textTheme.bodySmall?.copyWith(
                      fontSize: 11,
                    ),
              ),
            ],
            const SizedBox(height: 8),
            if (snapshot.connectionState == ConnectionState.waiting &&
                data.isEmpty)
              const Center(
                child: Padding(
                  padding: EdgeInsets.all(16),
                  child: SizedBox(
                    width: 24,
                    height: 24,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  ),
                ),
              )
            else ...[
              Row(
                children: [
                  Expanded(
                    child: _CompactAmountCard(
                      title: 'Total Income',
                      amount: _money(data['total_income']),
                      backgroundColor: const Color(0xFFECFDF5),
                      labelColor: const Color(0xFF047857),
                      amountColor: const Color(0xFF065F46),
                      onTap: () => _openTransactions('income', 'Income'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _CompactAmountCard(
                      title: 'Total Expenses',
                      amount: _money(
                        data['total_expenses_including_interest'] ??
                            data['total_expenses'],
                      ),
                      subtitle:
                          'Original Expenses: ${_money(data['original_expenses'] ?? data['total_expenses'])}\nAccrued Interest: ${_money(data['accrued_interest'] ?? 0)}\nAs of ${data['interest_as_of'] ?? ''}',
                      backgroundColor: const Color(0xFFFEF2F2),
                      labelColor: const Color(0xFFB91C1C),
                      amountColor: const Color(0xFF991B1B),
                      onTap: () => context.push(
                        '/expense-financial-summary'
                        '?center_id=${widget.centerId}'
                        '${data['from'] != null ? '&from=${data['from']}' : (_from != null ? '&from=$_from' : '')}'
                        '${data['to'] != null ? '&to=${data['to']}' : (_to != null ? '&to=$_to' : '')}',
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              Row(
                children: [
                  Expanded(
                    child: _CompactAmountCard(
                      title: 'Asset expenses',
                      amount: _money(data['asset_expenses']),
                      backgroundColor: const Color(0xFFF8FAFC),
                      labelColor: const Color(0xFF475569),
                      amountColor: const Color(0xFF0F172A),
                      onTap: () =>
                          _openTransactions('asset', 'Asset expenses'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: _CompactAmountCard(
                      title: 'Operating expenses',
                      amount: _money(data['operating_expenses']),
                      backgroundColor: const Color(0xFFF8FAFC),
                      labelColor: const Color(0xFF475569),
                      amountColor: const Color(0xFF0F172A),
                      onTap: () => _openTransactions(
                        'operating',
                        'Operating expenses',
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              _ProfitLossCard(amount: _signedMoney(net), net: net),
              if ((double.tryParse(
                      '${data['outstanding_payments'] ?? 0}') ??
                  0) >
                  0) ...[
                const SizedBox(height: 6),
                Text(
                  'Outstanding payments: ${_money(data['outstanding_payments'])}',
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(
                        fontSize: 11,
                        color: const Color(0xFFB45309),
                        fontWeight: FontWeight.w600,
                      ),
                ),
              ],
            ],
          ],
        );
      },
    );
  }
}

class _CompactAmountCard extends StatelessWidget {
  const _CompactAmountCard({
    required this.title,
    required this.amount,
    required this.backgroundColor,
    required this.labelColor,
    required this.amountColor,
    this.subtitle,
    this.onTap,
  });

  final String title;
  final String amount;
  final String? subtitle;
  final Color backgroundColor;
  final Color labelColor;
  final Color amountColor;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: backgroundColor,
      borderRadius: BorderRadius.circular(12),
      clipBehavior: Clip.antiAlias,
      child: InkWell(
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(10, 9, 8, 9),
          child: Row(
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(
                      title,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: TextStyle(
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                        color: labelColor,
                        height: 1.2,
                      ),
                    ),
                    const SizedBox(height: 3),
                    FittedBox(
                      fit: BoxFit.scaleDown,
                      alignment: Alignment.centerLeft,
                      child: Text(
                        amount,
                        maxLines: 1,
                        style: TextStyle(
                          fontSize: 19,
                          fontWeight: FontWeight.w800,
                          color: amountColor,
                          height: 1.1,
                        ),
                      ),
                    ),
                    if (subtitle != null) ...[
                      const SizedBox(height: 3),
                      Text(
                        subtitle!,
                        style: TextStyle(
                          fontSize: 10,
                          height: 1.2,
                          color: labelColor,
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              Icon(Icons.chevron_right_rounded, size: 18, color: labelColor),
            ],
          ),
        ),
      ),
    );
  }
}

class _ProfitLossCard extends StatelessWidget {
  const _ProfitLossCard({required this.amount, required this.net});

  final String amount;
  final double net;

  @override
  Widget build(BuildContext context) {
    final Color amountColor;
    final Color backgroundColor;
    if (net > 0) {
      amountColor = const Color(0xFF047857);
      backgroundColor = const Color(0xFFF0FDF4);
    } else if (net < 0) {
      amountColor = const Color(0xFFB91C1C);
      backgroundColor = const Color(0xFFFEF2F2);
    } else {
      amountColor = const Color(0xFF475569);
      backgroundColor = const Color(0xFFF1F5F9);
    }

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      decoration: BoxDecoration(
        color: backgroundColor,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(
            'Profit / Loss',
            style: Theme.of(context).textTheme.labelMedium?.copyWith(
                  fontSize: 12,
                  fontWeight: FontWeight.w700,
                  color: const Color(0xFF334155),
                ),
          ),
          const SizedBox(height: 3),
          FittedBox(
            fit: BoxFit.scaleDown,
            alignment: Alignment.centerLeft,
            child: Text(
              amount,
              maxLines: 1,
              style: TextStyle(
                fontSize: 20,
                fontWeight: FontWeight.w800,
                color: amountColor,
                height: 1.1,
              ),
            ),
          ),
        ],
      ),
    );
  }
}