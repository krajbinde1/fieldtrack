import 'package:flutter/material.dart';

import '../../../core/design/app_colors.dart';
import '../../../core/routing/center_scope.dart';
import '../wallet_money.dart';

class CenterWalletCard extends StatelessWidget {
  const CenterWalletCard({
    super.key,
    required this.wallet,
    required this.onOpen,
    this.centerId,
  });

  final Map<String, dynamic> wallet;
  final ValueChanged<String> onOpen;
  final int? centerId;

  Map<String, dynamic> get _center {
    final center = wallet['center'];
    if (center is Map) return Map<String, dynamic>.from(center);
    return wallet;
  }

  int? get _centerId {
    return centerId ?? int.tryParse('${_center['center_id'] ?? ''}');
  }

  @override
  Widget build(BuildContext context) {
    final center = _center;
    final id = _centerId;
    final recent = (wallet['recent_transactions'] as List? ?? const [])
        .whereType<Map>()
        .take(3)
        .map((row) => Map<String, dynamic>.from(row))
        .toList();

    return Container(
      width: double.infinity,
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 12),
      decoration: BoxDecoration(
        gradient: const LinearGradient(
          colors: [Color(0xFF064E3B), Color(0xFF0F766E)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
        borderRadius: BorderRadius.circular(18),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${center['center_name'] ?? 'Center Wallet'}',
            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 16),
          ),
          const SizedBox(height: 4),
          const Text('Available wallet balance', style: TextStyle(color: Color(0xFFD1FAE5), fontSize: 12)),
          Text(
            formatInr(center['available_balance'] ?? wallet['available_balance']),
            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w800, fontSize: 28),
          ),
          const SizedBox(height: 10),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              _chip('Credit', formatInr(center['total_credit'] ?? wallet['total_credit'])),
              _chip('Debit', formatInr(center['total_debit'] ?? wallet['total_debit'])),
              _chip('Pending', formatInr(center['pending_expenses'] ?? wallet['pending_expenses'])),
              _chip('After pending', formatInr(center['available_balance'] ?? wallet['available_balance'])),
            ],
          ),
          const SizedBox(height: 8),
          Text(
            'Last fund received: ${center['last_fund_received_date'] ?? wallet['last_fund_received_date'] ?? '—'}',
            style: const TextStyle(color: Color(0xFFD1FAE5), fontSize: 12),
          ),
          if (recent.isNotEmpty) ...[
            const SizedBox(height: 8),
            for (final row in recent)
              Padding(
                padding: const EdgeInsets.only(bottom: 4),
                child: Text(
                  '${row['particulars'] ?? 'Transaction'} · ${'${row['credit'] ?? ''}'.isNotEmpty ? formatInr(row['credit']) : formatInr(row['debit'])}',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(color: Colors.white, fontSize: 12),
                ),
              ),
          ],
          const SizedBox(height: 8),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: [
              _action('View Wallet', () => onOpen(withCenterId('/manager/wallet', id))),
              _action('Add Expense', () => onOpen(withCenterId('/expenses/new', id))),
              _action('View Ledger', () => onOpen(withCenterId('/manager/wallet', id))),
              _action('Download Ledger', () => onOpen('${withCenterId('/manager/wallet', id)}${id == null ? '?' : '&'}download=pdf')),
            ],
          ),
        ],
      ),
    );
  }

  Widget _chip(String label, String value) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
      decoration: BoxDecoration(
        color: Colors.white.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Text('$label  $value', style: const TextStyle(color: Colors.white, fontSize: 12, fontWeight: FontWeight.w600)),
    );
  }

  Widget _action(String label, VoidCallback onTap) {
    return TextButton(
      onPressed: onTap,
      style: TextButton.styleFrom(
        foregroundColor: Colors.white,
        backgroundColor: Colors.white.withValues(alpha: 0.16),
        visualDensity: VisualDensity.compact,
      ),
      child: Text(label, style: const TextStyle(fontWeight: FontWeight.w700)),
    );
  }
}

class WalletSummaryStrip extends StatelessWidget {
  const WalletSummaryStrip({super.key, required this.wallet, required this.onOpen});

  final Map<String, dynamic> wallet;
  final VoidCallback onOpen;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onOpen,
        borderRadius: BorderRadius.circular(16),
        child: Container(
          width: double.infinity,
          padding: const EdgeInsets.all(14),
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(16),
            border: Border.all(color: AppColors.border),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              const Text('Center Wallets', style: TextStyle(fontWeight: FontWeight.w800)),
              const SizedBox(height: 8),
              _line('Funds provided', wallet['total_funds_received']),
              _line('Approved expenses', wallet['total_approved_expenses']),
              _line('Pending expenses', wallet['pending_expenses']),
              _line('Remaining balance', wallet['current_balance']),
              if ('${wallet['low_balance_centers'] ?? '0'}' != '0')
                Padding(
                  padding: const EdgeInsets.only(top: 4),
                  child: Text(
                    '${wallet['low_balance_centers']} centers with a low balance',
                    style: const TextStyle(color: AppColors.error, fontWeight: FontWeight.w700, fontSize: 12),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _line(String label, Object? value) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Row(
        children: [
          Expanded(child: Text(label, style: const TextStyle(color: AppColors.textSecondary, fontSize: 13))),
          Text(formatInr(value), style: const TextStyle(fontWeight: FontWeight.w700)),
        ],
      ),
    );
  }
}
