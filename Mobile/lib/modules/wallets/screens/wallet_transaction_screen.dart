import 'package:flutter/material.dart';

import '../../../core/design/app_colors.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/wallet_api.dart';
import '../wallet_money.dart';

class WalletTransactionScreen extends StatefulWidget {
  const WalletTransactionScreen({
    super.key,
    required this.auth,
    required this.centerId,
    required this.transactionId,
  });

  final AuthController auth;
  final int centerId;
  final int transactionId;

  @override
  State<WalletTransactionScreen> createState() => _WalletTransactionScreenState();
}

class _WalletTransactionScreenState extends State<WalletTransactionScreen> {
  late Future<Map<String, dynamic>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<Map<String, dynamic>> _load() async {
    return (await WalletApi.create()).transaction(widget.centerId, widget.transactionId);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Transaction')),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator(color: AppColors.primary));
          }
          if (snapshot.hasError) {
            return Center(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Padding(padding: const EdgeInsets.all(24), child: Text('${snapshot.error}', textAlign: TextAlign.center)),
                  FilledButton(onPressed: () => setState(() => _future = _load()), child: const Text('Retry')),
                ],
              ),
            );
          }
          final row = snapshot.data!;
          final expense = row['expense'] is Map ? Map<String, dynamic>.from(row['expense'] as Map) : null;
          final approvals = (expense?['approvals'] as List? ?? const []).whereType<Map>().toList();
          final credit = '${row['credit'] ?? ''}'.isNotEmpty;
          return ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Text('${row['particulars'] ?? 'Transaction'}', style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18)),
              const SizedBox(height: 8),
              _line('Date', '${row['date'] ?? '—'}'),
              _line('Reference', '${row['transaction_number'] ?? row['reference'] ?? '—'}'),
              _line('Type', '${row['transaction_type_label'] ?? '—'}'),
              _line('Amount', '${credit ? '+' : '-'}${formatInr(credit ? row['credit'] : row['debit'])}', color: credit ? AppColors.success : AppColors.error),
              _line('Balance before', formatInr(row['balance_before'])),
              _line('Running balance', formatInr(row['balance_after'] ?? row['running_balance'])),
              if ('${row['remarks'] ?? ''}'.isNotEmpty) _line('Remarks', '${row['remarks']}'),
              if ('${row['created_by'] ?? ''}'.isNotEmpty) _line('Recorded by', '${row['created_by']}'),
              if ('${row['approved_by'] ?? ''}'.isNotEmpty) _line('Approved by', '${row['approved_by']}'),
              if (expense != null) ...[
                const SizedBox(height: 16),
                const Text('Linked expense', style: TextStyle(fontWeight: FontWeight.w800)),
                _line('Claim', '${expense['claim_number'] ?? expense['id']}'),
                _line('Status', '${expense['status_label'] ?? expense['status'] ?? '—'}'),
                _line('Amount', formatInr(expense['total_amount'])),
                for (final approval in approvals)
                  _line(
                    'Level ${approval['level']}',
                    '${approval['action'] ?? ''} · ${approval['approver_name'] ?? ''} ${approval['remarks'] ?? ''}',
                  ),
              ],
            ],
          );
        },
      ),
    );
  }

  Widget _line(String label, String value, {Color? color}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 130, child: Text(label, style: const TextStyle(color: AppColors.textSecondary))),
          Expanded(child: Text(value, style: TextStyle(fontWeight: FontWeight.w700, color: color))),
        ],
      ),
    );
  }
}
