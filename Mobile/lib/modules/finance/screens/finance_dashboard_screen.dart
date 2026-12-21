import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/design/app_design_tokens.dart';
import '../../../core/widgets/dashboard/dashboard_module_card.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../../core/widgets/design/pg_welcome_card.dart';
import '../../auth/providers/auth_controller.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);
final _day = DateFormat('EEEE, d MMMM yyyy');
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
    final response = await dio.get('/finance/dashboard');
    final body = response.data;
    if (body is Map && body['data'] is Map) {
      return Map<String, dynamic>.from(body['data'] as Map);
    }
    return const {};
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
    final session = widget.auth.session;
    final displayName = session?.displayName.trim() ?? '';
    final name = displayName.isNotEmpty ? displayName : widget.auth.userRole.label;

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
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 28),
              children: [
                PgWelcomeCard(name: name, dateLabel: _day.format(DateTime.now()), role: 'Finance Team'),
                const SizedBox(height: AppSpacing.md),
                Row(
                  children: [
                    Expanded(child: _stat('Assigned centers', '${data['assigned_centers'] ?? 0}', AppColors.primary)),
                    const SizedBox(width: 10),
                    Expanded(child: _stat('Awaiting payment', '${data['pending_count'] ?? 0}', AppColors.warning)),
                  ],
                ),
                const SizedBox(height: 10),
                Row(
                  children: [
                    Expanded(child: _stat('Paid expenses', '${data['paid_count'] ?? 0}', AppColors.success)),
                    const SizedBox(width: 10),
                    Expanded(child: _stat('Wallet balance', _money(data['wallet_balance']), AppColors.secondary)),
                  ],
                ),
                const SizedBox(height: 8),
                Text('Pending ${_money(data['pending_amount'])} · Paid ${_money(data['paid_amount'])}', style: const TextStyle(color: AppColors.textSecondary)),
                const SizedBox(height: 16),
                Text(
                  'Modules',
                  style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: 10),
                GridView.count(
                  shrinkWrap: true,
                  physics: const NeverScrollableScrollPhysics(),
                  crossAxisCount: 2,
                  mainAxisSpacing: 12,
                  crossAxisSpacing: 12,
                  childAspectRatio: AppDesignTokens.dashboardGridAspectRatio,
                  children: [
                    DashboardModuleCard(
                      data: const DashboardModuleCardData(
                        icon: Icon(Icons.payments_outlined),
                        title: 'Payments',
                        subtitle: 'Mark expenses paid',
                        accent: AppColors.primary,
                        background: Color(0xFFE8F1FF),
                      ),
                      metric: '${data['pending_count'] ?? 0}',
                      onTap: () => _open('/finance/expenses'),
                    ),
                    DashboardModuleCard(
                      data: const DashboardModuleCardData(
                        icon: Icon(Icons.account_balance_wallet_outlined),
                        title: 'Wallets',
                        subtitle: 'Assigned center wallets',
                        accent: Color(0xFF059669),
                        background: Color(0xFFD1FAE5),
                      ),
                      metric: _money(data['wallet_balance']),
                      onTap: () => _open('/finance/wallets'),
                    ),
                  ],
                ),
                const SizedBox(height: 20),
                const Text('Assigned centers', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppColors.textPrimary)),
                const SizedBox(height: 8),
                ..._centers(data),
                const SizedBox(height: 20),
                const Text('Recent payments', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16, color: AppColors.textPrimary)),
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
      return const [Text('No payments recorded yet.', style: TextStyle(color: AppColors.textSecondary))];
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

  Widget _stat(String label, String value, Color color) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: AppColors.border),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: const TextStyle(color: AppColors.textSecondary, fontSize: 12, fontWeight: FontWeight.w600)),
          const SizedBox(height: 6),
          Text(value, style: TextStyle(color: color, fontSize: 18, fontWeight: FontWeight.w800)),
        ],
      ),
    );
  }

  String _money(dynamic value) => _inr.format(double.tryParse('$value') ?? 0);

  String _mode(String value) => switch (value) {
        'upi' => 'UPI',
        'bank_transfer' => 'Bank transfer',
        'cheque' => 'Cheque',
        'cash' => 'Cash',
        'other' => 'Other',
        _ => value,
      };

  String _reference(Map<String, dynamic> row) {
    final reference = '${row['reference_number'] ?? ''}'.trim();
    if (reference.isEmpty) return '';
    return ' · $reference';
  }
}
