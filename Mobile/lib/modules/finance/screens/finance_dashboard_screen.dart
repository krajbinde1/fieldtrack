import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/dashboard/dashboard_layout.dart';
import '../../../core/widgets/dashboard/executive_dashboard.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);
final _short = DateFormat('dd MMM yyyy');

class FinanceDashboardScreen extends StatefulWidget {
  const FinanceDashboardScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<FinanceDashboardScreen> createState() => _FinanceDashboardScreenState();
}

class _FinanceDashboardScreenState extends State<FinanceDashboardScreen> {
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
    final merged = <String, dynamic>{};
    try {
      final overview = await dio.get('/dashboard');
      final overviewBody = overview.data;
      if (overviewBody is Map && overviewBody['data'] is Map) {
        merged.addAll(Map<String, dynamic>.from(overviewBody['data'] as Map));
      }
    } catch (_) {}
    final response = await dio.get('/finance/dashboard');
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      merged.addAll(Map<String, dynamic>.from(body['data'] as Map));
    }
    return merged;
  }

  Future<void> _refresh() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  Future<void> _open(String path) async {
    await context.push(path);
    if (!mounted) return;
    await _refresh();
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      auth: widget.auth,
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator());
          }
          if (snapshot.hasError) {
            return Center(
              child: Padding(
                padding: const EdgeInsets.all(24),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text('${snapshot.error}', textAlign: TextAlign.center),
                    const SizedBox(height: 12),
                    FilledButton(onPressed: _refresh, child: const Text('Retry')),
                  ],
                ),
              ),
            );
          }
          final data = snapshot.data ?? const {};
          return RefreshIndicator(
            onRefresh: _refresh,
            child: ExecutiveDashboardBody(
              auth: widget.auth,
              data: data,
              onOpen: _open,
              padding: dashboardScrollPadding(context),
              footer: [
                const SizedBox(height: 16),
                const Text(
                  'Assigned centers',
                  style: TextStyle(
                    color: Color(0xFF163D70),
                    fontWeight: FontWeight.w800,
                    fontSize: 15,
                  ),
                ),
                const SizedBox(height: 8),
                ..._centers(data),
                const SizedBox(height: 16),
                const Text(
                  'Settlement history',
                  style: TextStyle(
                    color: Color(0xFF163D70),
                    fontWeight: FontWeight.w800,
                    fontSize: 15,
                  ),
                ),
                const SizedBox(height: 8),
                ..._payments(data),
              ],
            ),
          );
        },
      ),
    );
  }

  List<Widget> _centers(Map<String, dynamic> data) {
    final rows = data['centers'];
    if (rows is! List || rows.isEmpty) {
      return const [Text('No centers are assigned.', style: TextStyle(color: AppColors.textSecondary))];
    }
    return [
      for (final raw in rows.whereType<Map>())
        _centerCard(Map<String, dynamic>.from(raw)),
    ];
  }

  Widget _centerCard(Map<String, dynamic> row) {
    final centerId = int.tryParse('${row['center_id'] ?? ''}');
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      elevation: 0,
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: AppColors.border),
      ),
      child: ListTile(
        title: Text('${row['center_name'] ?? 'Center'}', style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Text('Wallet ${_money(row['wallet_balance'])}\nAwaiting ${row['pending_count'] ?? 0} · Paid ${row['payments'] ?? 0}'),
        isThreeLine: true,
        trailing: const Icon(Icons.chevron_right_rounded),
        onTap: centerId == null ? null : () => _open('/finance/wallets/$centerId'),
      ),
    );
  }

  List<Widget> _payments(Map<String, dynamic> data) {
    final rows = data['recent_payments'];
    if (rows is! List || rows.isEmpty) {
      return const [Text('No settlements recorded yet.', style: TextStyle(color: AppColors.textSecondary))];
    }
    return [
      for (final raw in rows.whereType<Map>())
        _paymentCard(Map<String, dynamic>.from(raw)),
    ];
  }

  Widget _paymentCard(Map<String, dynamic> row) {
    final claimId = int.tryParse('${row['expense_claim_id'] ?? ''}');
    final paidOn = DateTime.tryParse('${row['paid_on'] ?? ''}');
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      elevation: 0,
      color: AppColors.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: AppColors.border),
      ),
      child: ListTile(
        title: Text('${row['claim_number'] ?? 'Payment'} · ${_money(row['amount'])}', style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Text('${row['center_name'] ?? ''}\n${paidOn == null ? '' : _short.format(paidOn)} · ${_mode('${row['payment_mode']}')}${_reference(row)}'),
        isThreeLine: true,
        onTap: claimId == null ? null : () => _open('/finance/expenses/$claimId'),
      ),
    );
  }

  String _money(dynamic value) => _inr.format(double.tryParse('$value') ?? 0);

  String _mode(String value) => switch (value) {
        'upi' => 'UPI',
        'bank_transfer' => 'Bank transfer',
        'cheque' => 'Cheque',
        'cash' => 'Cash',
        'wallet' => 'Center wallet',
        'other' => 'Other',
        _ => value,
      };

  String _reference(Map<String, dynamic> row) {
    final reference = '${row['reference_number'] ?? ''}'.trim();
    if (reference.isEmpty) return '';
    return ' · $reference';
  }
}
