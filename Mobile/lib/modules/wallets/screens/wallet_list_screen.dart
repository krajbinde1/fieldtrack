import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/design/app_colors.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/wallet_api.dart';
import '../wallet_money.dart';
import '../widgets/wallet_dashboard_widgets.dart';

class WalletListScreen extends StatefulWidget {
  const WalletListScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<WalletListScreen> createState() => _WalletListScreenState();
}

class _WalletListScreenState extends State<WalletListScreen> {
  late Future<({Map<String, dynamic> summary, List<Map<String, dynamic>> wallets})> _future;
  final _search = TextEditingController();
  String? _from;
  String? _to;
  bool _autoOpenedSingleWallet = false;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<({Map<String, dynamic> summary, List<Map<String, dynamic>> wallets})> _load() {
    return WalletApi.create().then((api) => api.list(from: _from, to: _to));
  }

  Future<void> _reload() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  Future<void> _download(int centerId, String extension) async {
    try {
      final bytes = await (await WalletApi.create()).download(centerId, extension, from: _from, to: _to);
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/center-wallet-$centerId.$extension');
      await file.writeAsBytes(Uint8List.fromList(bytes), flush: true);
      await OpenFilex.open(file.path);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  void _open(int centerId) {
    final role = widget.auth.userRole;
    final path = role.isCenterManager
        ? '/manager/wallet?center_id=$centerId'
        : role.isFinanceTeam
            ? '/finance/wallets/$centerId'
            : '/director/wallets/$centerId';
    context.push(path);
  }

  @override
  Widget build(BuildContext context) {
    final admin = widget.auth.userRole.isAdmin;
    final manager = widget.auth.userRole.isCenterManager;
    final finance = widget.auth.userRole.isFinanceTeam;
    final title = manager ? 'My Wallet' : 'Center Wallets';
    return Scaffold(
      backgroundColor: const Color(0xFFF5F7FA),
      appBar: AppBar(
        title: Text(title),
        actions: [
          if (admin)
            IconButton(
              tooltip: 'Fund returns',
              onPressed: () => context.push('/director/wallets/returns'),
              icon: const Icon(Icons.undo_rounded),
            ),
          if (admin)
            IconButton(
              tooltip: 'Add funds',
              onPressed: () => context.push('/director/wallets/add-funds'),
              icon: const Icon(Icons.add_card_rounded),
            ),
        ],
      ),
      body: FutureBuilder(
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
                  FilledButton(onPressed: _reload, child: const Text('Retry')),
                ],
              ),
            );
          }
          final summary = snapshot.data!.summary;
          final query = _search.text.trim().toLowerCase();
          final wallets = snapshot.data!.wallets.where((row) {
            if (query.isEmpty) return true;
            final haystack = '${row['project_name'] ?? ''} ${row['center_name'] ?? ''} ${row['center_manager_name'] ?? ''}'.toLowerCase();
            return haystack.contains(query);
          }).toList();
          if ((manager || finance) &&
              !_autoOpenedSingleWallet &&
              wallets.length == 1 &&
              query.isEmpty &&
              _from == null &&
              _to == null) {
            final centerId = int.tryParse('${wallets.first['center_id'] ?? ''}') ?? 0;
            if (centerId > 0) {
              _autoOpenedSingleWallet = true;
              WidgetsBinding.instance.addPostFrameCallback((_) {
                if (mounted) _open(centerId);
              });
              return const Center(child: CircularProgressIndicator(color: AppColors.primary));
            }
          }
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView(
              physics: const AlwaysScrollableScrollPhysics(),
              padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
              children: [
                _consolidatedHero(wallets, manager),
                const SizedBox(height: 12),
                _totals(summary),
                const SizedBox(height: 12),
                TextField(
                  controller: _search,
                  decoration: const InputDecoration(labelText: 'Project, center, or manager', isDense: true),
                  onChanged: (_) => setState(() {}),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    Expanded(child: OutlinedButton(onPressed: () => _pickDate(true), child: Text(_from ?? 'From date'))),
                    const SizedBox(width: 8),
                    Expanded(child: OutlinedButton(onPressed: () => _pickDate(false), child: Text(_to ?? 'To date'))),
                  ],
                ),
                const SizedBox(height: 12),
                if (wallets.isEmpty)
                  const Padding(padding: EdgeInsets.all(24), child: Center(child: Text('No center wallets match these filters.')))
                else
                  for (final row in wallets) _center(row, admin),
              ],
            ),
          );
        },
      ),
    );
  }

  Future<void> _pickDate(bool start) async {
    final picked = await showDatePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: DateTime(DateTime.now().year + 1, 3, 31),
      initialDate: DateTime.now(),
    );
    if (picked == null) return;
    final value = picked.toIso8601String().substring(0, 10);
    setState(() {
      if (start) {
        _from = value;
      } else {
        _to = value;
      }
      _future = _load();
    });
  }

  Widget _consolidatedHero(List<Map<String, dynamic>> wallets, bool manager) {
    if (wallets.isEmpty) return const SizedBox.shrink();
    final available = wallets.fold<double>(
      0,
      (sum, row) => sum + (double.tryParse('${row['available_balance'] ?? row['current_balance'] ?? 0}') ?? 0),
    );
    final pending = wallets.fold<double>(
      0,
      (sum, row) => sum + (double.tryParse('${row['pending_expenses'] ?? 0}') ?? 0),
    );
    final label = wallets.length == 1
        ? '${wallets.first['center_name'] ?? 'Center'}'
        : manager
            ? 'My assigned centers'
            : 'Assigned center wallets';

    return WalletBalanceHeroCard(
      centerName: label,
      available: available,
      total: available + pending,
      pending: pending,
    );
  }

  Widget _totals(Map<String, dynamic> summary) {
  return LayoutBuilder(
      builder: (context, constraints) {
        final width = (constraints.maxWidth - 12) / 2;
        return Wrap(
          spacing: 12,
          runSpacing: 12,
          children: [
            SizedBox(width: width, child: WalletMetricCard(label: 'Opening Balance', value: formatInr(summary['opening_balance']), icon: Icons.account_balance_outlined, color: AppColors.primary)),
            SizedBox(width: width, child: WalletMetricCard(label: 'Total Credit', value: formatInr(summary['total_credit']), icon: Icons.south_west_rounded, color: const Color(0xFF059669))),
            SizedBox(width: width, child: WalletMetricCard(label: 'Total Debit', value: formatInr(summary['total_debit']), icon: Icons.north_east_rounded, color: const Color(0xFFB91C1C))),
            SizedBox(width: width, child: WalletMetricCard(label: 'Available Balance', value: formatInr(summary['available_balance']), icon: Icons.account_balance_wallet_outlined, color: const Color(0xFF047857))),
            SizedBox(width: width, child: WalletMetricCard(label: 'Funds Received', value: formatInr(summary['total_funds_received']), icon: Icons.south_west_rounded, color: const Color(0xFF059669))),
            SizedBox(width: width, child: WalletMetricCard(label: 'Approved Expenses', value: formatInr(summary['total_approved_expenses']), icon: Icons.receipt_long_rounded, color: AppColors.primary)),
            SizedBox(width: width, child: WalletMetricCard(label: 'Pending Expenses', value: formatInr(summary['pending_expenses']), icon: Icons.hourglass_top_rounded, color: const Color(0xFFD97706))),
            SizedBox(width: width, child: WalletMetricCard(label: 'Funds Returned', value: formatInr(summary['total_funds_returned']), icon: Icons.undo_rounded, color: AppColors.textSecondary)),
          ],
        );
      },
    );
  }

  Widget _center(Map<String, dynamic> row, bool admin) {
    final centerId = int.tryParse('${row['center_id'] ?? ''}') ?? 0;
    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16), side: BorderSide(color: AppColors.border.withValues(alpha: 0.6))),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(formatInr(row['current_balance']), style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 18, color: Color(0xFF059669))),
            const SizedBox(height: 4),
            Text('${row['center_name'] ?? 'Center'}', style: const TextStyle(fontWeight: FontWeight.w800)),
            Text('${row['project_name'] ?? '—'} · ${row['center_manager_name'] ?? 'No manager'}', style: const TextStyle(color: AppColors.textSecondary, fontSize: 12)),
            const SizedBox(height: 8),
            Text('Opening ${formatInr(row['opening_balance'])} · Available ${formatInr(row['available_balance'] ?? row['current_balance'])}'),
            Text('Balance ${formatInr(row['current_balance'])} · Pending ${formatInr(row['pending_expenses'])}'),
            Text('Total Credit ${formatInr(row['total_credit'])} · Total Debit ${formatInr(row['total_debit'])}', style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
            Text('Last transaction ${row['last_transaction_date'] ?? '—'}', style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
            const SizedBox(height: 8),
            Wrap(
              spacing: 8,
              children: [
                TextButton(onPressed: () => _open(centerId), child: const Text('View')),
                if (admin) TextButton(onPressed: () => context.push('/director/wallets/add-funds?center_id=$centerId'), child: const Text('Add Funds')),
                TextButton(onPressed: () => _download(centerId, 'pdf'), child: const Text('PDF')),
                TextButton(onPressed: () => _download(centerId, 'xlsx'), child: const Text('Excel')),
              ],
            ),
          ],
        ),
      ),
    );
  }

}
