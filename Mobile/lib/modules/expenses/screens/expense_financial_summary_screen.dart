import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);

class ExpenseFinancialSummaryScreen extends StatefulWidget {
  const ExpenseFinancialSummaryScreen({
    super.key,
    required this.auth,
    this.centerId,
    this.schemeId,
    this.from,
    this.to,
    this.asOf,
  });

  final AuthController auth;
  final int? centerId;
  final int? schemeId;
  final String? from;
  final String? to;
  final String? asOf;

  @override
  State<ExpenseFinancialSummaryScreen> createState() =>
      _ExpenseFinancialSummaryScreenState();
}

class _ExpenseFinancialSummaryScreenState
    extends State<ExpenseFinancialSummaryScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    final dio = ApiClient(
      SessionStore(),
      onUnauthorized: widget.auth.sessionExpired,
    ).dio;
    final response = await dio.get(
      '/expense-financial-summary',
      queryParameters: {
        if (widget.centerId != null) 'center_id': widget.centerId,
        if (widget.schemeId != null) 'scheme_id': widget.schemeId,
        if (widget.from != null && widget.from!.isNotEmpty) 'from': widget.from,
        if (widget.to != null && widget.to!.isNotEmpty) 'to': widget.to,
        if (widget.asOf != null && widget.asOf!.isNotEmpty) 'as_of': widget.asOf,
      },
    );
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    return const {};
  }

  String _money(dynamic value) {
    if (value is String && value.contains('₹')) return value;
    return _inr.format(double.tryParse('$value'.replaceAll(RegExp(r'[^0-9.\-]'), '')) ?? 0);
  }

  String _detailPath(int claimId) {
    if (widget.auth.userRole.isFinanceTeam) {
      return '/finance/expenses/$claimId';
    }
    return '/director/expenses/$claimId';
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      auth: widget.auth,
      title: 'Total Expenses',
      showBack: true,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(child: Text('${snapshot.error}'));
          }
          final data = snapshot.data ?? const <String, dynamic>{};
          final summary = Map<String, dynamic>.from(
            data['summary'] as Map? ?? const {},
          );
          final rows = (data['rows'] as List? ?? const [])
              .whereType<Map>()
              .map((row) => Map<String, dynamic>.from(row))
              .toList();
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Text(
                'Calculation as-of date: ${summary['as_of'] ?? data['as_of'] ?? ''}',
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  _metric('Total Original Expenses', summary['total_original_expenses'] ?? summary['total_expenses']),
                  _metric('Paid Expenses', summary['paid_amount']),
                  _metric('Pending Expense Payments', summary['pending_payment']),
                  _metric('Total Accrued Interest', summary['total_accrued_interest']),
                  _metric('Total Expenses Including Interest', summary['total_expenses_including_interest']),
                  _metric('Total Income Received', summary['total_income_received']),
                  _metric('Adjusted Principal', summary['adjusted_principal']),
                  _metric('Remaining Active Principal', summary['remaining_active_principal']),
                  _metric('Net Outstanding Including Interest', summary['net_outstanding_including_interest']),
                  _metric('Paid Date Verification Pending Amount', summary['paid_date_verification_pending_amount']),
                ],
              ),
              const SizedBox(height: 16),
              const Text('Expense records', style: TextStyle(fontWeight: FontWeight.w800)),
              const SizedBox(height: 8),
              for (final row in rows)
                Card(
                  child: ListTile(
                    title: Text('${row['claim_number'] ?? ''} · ${row['center'] ?? ''}'),
                    subtitle: Text(
                      'Expense ${row['expense_date'] ?? '—'} · Paid ${row['actual_paid_date'] ?? '—'}\n'
                      'Original ${_money(row['original_amount'])} · Interest ${_money(row['accrued_interest'])} · Total ${_money(row['total_including_interest'])}\n'
                      '${row['interest_status'] ?? ''} · ${row['payment_status'] ?? ''}',
                    ),
                    isThreeLine: true,
                    trailing: TextButton(
                      onPressed: () {
                        final id = int.tryParse('${row['expense_claim_id'] ?? 0}') ?? 0;
                        if (id > 0) context.push(_detailPath(id));
                      },
                      child: const Text('View Expense'),
                    ),
                  ),
                ),
            ],
          );
        },
      ),
    );
  }

  Widget _metric(String label, dynamic value) {
    return SizedBox(
      width: 170,
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: const TextStyle(fontSize: 12)),
              const SizedBox(height: 4),
              Text(_money(value), style: const TextStyle(fontWeight: FontWeight.w800)),
            ],
          ),
        ),
      ),
    );
  }
}
