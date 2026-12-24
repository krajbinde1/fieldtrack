import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/wallet_api.dart';
import '../wallet_money.dart';
import '../widgets/wallet_dashboard_widgets.dart';

class WalletScreen extends StatefulWidget {
  const WalletScreen({
    super.key,
    required this.auth,
    required this.centerId,
    this.download,
  });

  final AuthController auth;
  final int centerId;
  final String? download;

  @override
  State<WalletScreen> createState() => _WalletScreenState();
}

class _WalletScreenState extends State<WalletScreen> {
  Map<String, dynamic>? _wallet;
  final List<Map<String, dynamic>> _rows = [];
  String? _error;
  bool _loading = true;
  bool _loadingMore = false;
  int _page = 1;
  int _lastPage = 1;
  String _filter = 'all';
  String? _from;
  String? _to;
  bool _downloaded = false;

  @override
  void initState() {
    super.initState();
    _reload();
  }

  Future<void> _reload() async {
    setState(() {
      _loading = true;
      _error = null;
      _page = 1;
      _rows.clear();
    });
    try {
      final api = await WalletApi.create();
      final wallet = await api.show(widget.centerId);
      final filter = _filterQuery();
      final ledger = await api.transactions(
        widget.centerId,
        page: 1,
        from: _from,
        to: _to,
        entryType: filter['entryType'],
        transactionType: filter['transactionType'],
      );
      if (!mounted) return;
      setState(() {
        _wallet = wallet;
        _rows.addAll(_rowsOf(ledger));
        _lastPage = int.tryParse('${(ledger['meta'] as Map?)?['last_page'] ?? 1}') ?? 1;
        _loading = false;
      });
      if (!_downloaded && (widget.download == 'pdf' || widget.download == 'xlsx')) {
        _downloaded = true;
        await _download(widget.download!);
      }
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = '$error';
      });
    }
  }

  Map<String, String> _filterQuery() {
    return switch (_filter) {
      'credit' => {'entryType': 'credit'},
      'debit' => {'entryType': 'debit'},
      'return' => {'transactionType': 'fund_return'},
      _ => <String, String>{},
    };
  }

  List<Map<String, dynamic>> _rowsOf(Map<String, dynamic> ledger) {
    return (ledger['rows'] as List? ?? const [])
        .whereType<Map>()
        .map((row) => Map<String, dynamic>.from(row))
        .toList();
  }

  Future<void> _loadMore() async {
    if (_loadingMore || _page >= _lastPage) return;
    setState(() => _loadingMore = true);
    try {
      final ledger = await (await WalletApi.create()).transactions(
        widget.centerId,
        page: _page + 1,
        from: _from,
        to: _to,
        entryType: _filterQuery()['entryType'],
        transactionType: _filterQuery()['transactionType'],
      );
      if (!mounted) return;
      setState(() {
        _page += 1;
        _rows.addAll(_rowsOf(ledger));
        _lastPage = int.tryParse('${(ledger['meta'] as Map?)?['last_page'] ?? _lastPage}') ?? _lastPage;
        _loadingMore = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() => _loadingMore = false);
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  Future<void> _pickDate(bool start) async {
    final now = DateTime.now();
    final picked = await showDatePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: DateTime(now.year + 1, 3, 31),
      initialDate: now,
    );
    if (picked == null) return;
    final value = picked.toIso8601String().substring(0, 10);
    setState(() {
      if (start) {
        _from = value;
      } else {
        _to = value;
      }
    });
    await _reload();
  }

  Future<void> _download(String extension) async {
    try {
      final bytes = await (await WalletApi.create()).download(widget.centerId, extension, from: _from, to: _to);
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/center-wallet-${widget.centerId}.$extension');
      await file.writeAsBytes(Uint8List.fromList(bytes), flush: true);
      await OpenFilex.open(file.path);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  void _openTransaction(Map<String, dynamic> row) {
    final id = int.tryParse('${row['id'] ?? ''}');
    if (id == null) return;
    final role = widget.auth.userRole;
    final path = role.isCenterManager
        ? '/manager/wallet/transactions/$id?center_id=${widget.centerId}'
        : role.isFinanceTeam
            ? '/finance/wallets/${widget.centerId}/transactions/$id'
            : '/director/wallets/${widget.centerId}/transactions/$id';
    context.push(path);
  }

  @override
  Widget build(BuildContext context) {
    final role = widget.auth.userRole;
    final wallet = _wallet;
    return Scaffold(
      backgroundColor: const Color(0xFFF5F7FA),
      appBar: AppBar(
        title: Text(role.isCenterManager ? 'My Wallet' : 'Center Wallet'),
        actions: [
          IconButton(tooltip: 'PDF', onPressed: wallet == null ? null : () => _download('pdf'), icon: const Icon(Icons.picture_as_pdf_outlined)),
          IconButton(tooltip: 'Excel', onPressed: wallet == null ? null : () => _download('xlsx'), icon: const Icon(Icons.table_chart_outlined)),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: AppColors.primary))
          : _error != null
              ? _message(_error!, 'Retry', _reload)
              : RefreshIndicator(
                  onRefresh: _reload,
                  child: NotificationListener<ScrollNotification>(
                    onNotification: (notification) {
                      if (notification.metrics.pixels > notification.metrics.maxScrollExtent - 240) {
                        _loadMore();
                      }
                      return false;
                    },
                    child: ListView(
                      physics: const AlwaysScrollableScrollPhysics(),
                      padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
                      children: [
                        if (wallet != null) _header(wallet, role),
                        const SizedBox(height: 12),
                        if (wallet != null) _summary(wallet),
                        const SizedBox(height: 12),
                        _filters(),
                        const SizedBox(height: 12),
                        if (_rows.isEmpty)
                          const Padding(
                            padding: EdgeInsets.symmetric(vertical: 32),
                            child: Center(child: Text('No transactions in this period.')),
                          )
                        else
                          for (final row in _rows) _transaction(row),
                        if (_loadingMore)
                          const Padding(
                            padding: EdgeInsets.all(16),
                            child: Center(child: CircularProgressIndicator(color: AppColors.primary)),
                          ),
                      ],
                    ),
                  ),
                ),
    );
  }

  Widget _header(Map<String, dynamic> wallet, UserRole role) {
    final available = parseMoney(wallet['available_balance'] ?? wallet['current_balance']);
    final pending = parseMoney(wallet['pending_expenses']);
    final total = parseMoney(wallet['current_balance']);
    return WalletBalanceHeroCard(
      centerName: '${wallet['center_name'] ?? 'Center'}',
      available: available,
      total: total,
      pending: pending,
      warnLow: available < 0,
    );
  }

  Widget _summary(Map<String, dynamic> wallet) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text('Financial summary', style: TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
        const SizedBox(height: 8),
        SizedBox(
          height: 110,
          child: Row(
            children: [
              Expanded(
                child: WalletMetricCard(
                  label: 'Opening Balance',
                  value: formatInr(wallet['opening_balance']),
                  icon: Icons.account_balance_outlined,
                  color: AppColors.primary,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: WalletMetricCard(
                  label: 'Total Credit',
                  value: formatInr(wallet['total_credit']),
                  icon: Icons.south_west_rounded,
                  color: AppColors.success,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 8),
        SizedBox(
          height: 110,
          child: Row(
            children: [
              Expanded(
                child: WalletMetricCard(
                  label: 'Total Debit',
                  value: formatInr(wallet['total_debit']),
                  icon: Icons.north_east_rounded,
                  color: AppColors.warning,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: WalletMetricCard(
                  label: 'Available Balance',
                  value: formatInr(wallet['available_balance'] ?? wallet['current_balance']),
                  icon: Icons.account_balance_wallet_outlined,
                  color: AppColors.success,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 8),
        SizedBox(
          height: 110,
          child: Row(
            children: [
              Expanded(
                child: WalletMetricCard(
                  label: 'Funds Received',
                  value: formatInr(wallet['total_funds_received']),
                  icon: Icons.south_west_rounded,
                  color: AppColors.success,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: WalletMetricCard(
                  label: 'Approved Expenses',
                  value: formatInr(wallet['total_approved_expenses']),
                  icon: Icons.fact_check_outlined,
                  color: AppColors.info,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 8),
        SizedBox(
          height: 110,
          child: Row(
            children: [
              Expanded(
                child: WalletMetricCard(
                  label: 'Pending Expenses',
                  value: formatInr(wallet['pending_expenses']),
                  icon: Icons.schedule_rounded,
                  color: AppColors.warning,
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: WalletMetricCard(
                  label: 'Funds Returned',
                  value: formatInr(wallet['total_funds_returned'] ?? 0),
                  icon: Icons.reply_rounded,
                  color: AppColors.textSecondary,
                ),
              ),
            ],
          ),
        ),
      ],
    );
  }

  Widget _filters() {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Wrap(
          spacing: 8,
          children: [
            for (final item in const [('all', 'All'), ('credit', 'Credit'), ('debit', 'Debit'), ('return', 'Fund Returns')])
              ChoiceChip(
                label: Text(item.$2),
                selected: _filter == item.$1,
                onSelected: (_) {
                  setState(() => _filter = item.$1);
                  _reload();
                },
              ),
          ],
        ),
        const SizedBox(height: 8),
        Row(
          children: [
            Expanded(child: OutlinedButton(onPressed: () => _pickDate(true), child: Text(_from ?? 'From date'))),
            const SizedBox(width: 8),
            Expanded(child: OutlinedButton(onPressed: () => _pickDate(false), child: Text(_to ?? 'To date'))),
          ],
        ),
      ],
    );
  }

  Widget _transaction(Map<String, dynamic> row) {
    final credit = '${row['credit'] ?? ''}'.isNotEmpty;
    final amount = credit ? row['credit'] : row['debit'];
    final opening = row['id'] == null;
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      elevation: 0,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12), side: const BorderSide(color: AppColors.border)),
      child: ListTile(
        onTap: opening ? null : () => _openTransaction(row),
        title: Text('${row['particulars'] ?? row['transaction_type_label'] ?? 'Transaction'}', style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Text('${row['date'] ?? ''}  ${row['transaction_number'] ?? ''}\n${row['transaction_type_label'] ?? ''}'),
        isThreeLine: true,
        trailing: Column(
          mainAxisAlignment: MainAxisAlignment.center,
          crossAxisAlignment: CrossAxisAlignment.end,
          children: [
            Text(
              opening ? '' : '${credit ? '+' : '-'}${formatInr(amount)}',
              style: TextStyle(color: credit ? AppColors.success : AppColors.error, fontWeight: FontWeight.w800),
            ),
            Text(formatInr(row['running_balance']), style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
          ],
        ),
      ),
    );
  }

  Widget _message(String message, String action, VoidCallback onPressed) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(message, textAlign: TextAlign.center),
            const SizedBox(height: 12),
            FilledButton(onPressed: onPressed, child: Text(action)),
          ],
        ),
      ),
    );
  }
}
