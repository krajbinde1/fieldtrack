import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/api/api_client.dart';
import '../../../core/navigation/navigation_guard.dart';
import '../../../core/storage/session_store.dart';
import '../../auth/providers/auth_controller.dart';
import '../../expenses/screens/expense_detail_screen.dart';

class FinancialReportsScreen extends StatefulWidget {
  const FinancialReportsScreen({
    super.key,
    required this.auth,
    this.centerId,
    this.period,
    this.from,
    this.to,
    this.tab = 'overview',
    this.creditId,
    this.returnId,
    this.fromList = false,
  });

  final AuthController auth;
  final int? centerId;
  final String? period;
  final String? from;
  final String? to;
  final String tab;
  final int? creditId;
  final int? returnId;
  final bool fromList;

  @override
  State<FinancialReportsScreen> createState() => _FinancialReportsScreenState();
}

class _FinancialReportsScreenState extends State<FinancialReportsScreen> {
  Map<String, dynamic> _board = const {};
  Map<String, dynamic> _dashboard = const {};
  Map<String, dynamic> _interest = const {};
  Map<String, dynamic> _expenseLedger = const {};
  Map<String, dynamic> _budgetLedgerBoard = const {};
  Map<String, dynamic> _preview = const {};
  List<Map<String, dynamic>> _budgetLedger = [];
  List<Map<String, dynamic>> _incomes = [];
  String? _error;
  bool _loading = true;
  int _loadSeq = 0;
  int? _centerId;
  String _period = 'financial_year';
  String? _from;
  String? _to;
  String _tab = 'overview';
  String _reviewStatus = '';
  String _ledgerType = '';
  String _expenseType = 'all';
  String _category = '';
  String _sort = 'latest';
  String _expenseFrom = '';
  String _expenseTo = '';
  int _expensePage = 1;
  int _expensePages = 1;
  bool _expenseLoadingMore = false;
  final _search = TextEditingController();
  final _amount = TextEditingController();
  final _reason = TextEditingController();
  final _utr = TextEditingController();
  final _source = TextEditingController();
  final _returnDate = TextEditingController(text: DateTime.now().toIso8601String().substring(0, 10));
  final _creditDate = TextEditingController(text: DateTime.now().toIso8601String().substring(0, 10));
  final _disagreeReason = TextEditingController();
  String _paymentMode = 'bank_transfer';
  String? _selectedFundId;
  bool _openedCredit = false;
  bool _openedReturn = false;

  @override
  void initState() {
    super.initState();
    _centerId = widget.centerId;
    _period = widget.period ?? 'financial_year';
    _from = widget.from;
    _to = widget.to;
    _tab = widget.tab == 'ledger' || widget.tab == 'budget'
        ? 'ledger'
        : (widget.tab == 'expenses' || widget.tab == 'expense' ? 'expenses' : 'overview');
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    _amount.dispose();
    _reason.dispose();
    _utr.dispose();
    _source.dispose();
    _returnDate.dispose();
    _creditDate.dispose();
    _disagreeReason.dispose();
    super.dispose();
  }

  Dio get _dio => ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;

  Map<String, dynamic> get _query => {
        if (_centerId != null) 'center_id': _centerId,
        'period': _period,
        if (_from != null && _from!.isNotEmpty) 'from': _from,
        if (_to != null && _to!.isNotEmpty) 'to': _to,
      };

  bool get _individualCenter => _centerId != null;

  Future<void> _load() async {
    final seq = ++_loadSeq;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final reportResponse = await _dio.get('/financial-reports', queryParameters: _query);
      final board = Map<String, dynamic>.from((reportResponse.data as Map)['data'] as Map);
      if (_centerId == null && board['auto_selected'] == true) {
        _centerId = board['selected_center_id'] as int?;
      }
      Map<String, dynamic> dashboard = const {};
      Map<String, dynamic> interest = const {};
      Map<String, dynamic> expenseLedger = const {};
      List<Map<String, dynamic>> budgetLedger = [];
      Map<String, dynamic> budgetLedgerBoard = const {};
      List<Map<String, dynamic>> incomes = [];
      if (_centerId != null) {
        final dash = await _dio.get('/center-budget/dashboard', queryParameters: {'center_id': _centerId});
        dashboard = Map<String, dynamic>.from((dash.data as Map)['data'] as Map);
        final ledgerResponse = await _dio.get('/center-budget/ledger', queryParameters: {
          'center_id': _centerId,
          'unified': 1,
          if (board['from'] != null) 'from': board['from'],
          if (board['to'] != null) 'to': board['to'],
          if (_ledgerType.isNotEmpty) 'transaction_type': _ledgerType,
          if (_reviewStatus.isNotEmpty) 'review_status': _reviewStatus,
        });
        budgetLedgerBoard = Map<String, dynamic>.from((ledgerResponse.data as Map)['data'] as Map);
        budgetLedger = ((budgetLedgerBoard['entries'] as List?) ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
        final interestResponse = await _dio.get('/center-budget/interest', queryParameters: {
          'center_id': _centerId,
          if (board['from'] != null) 'from': board['from'],
          if (board['as_of'] != null) 'as_of': board['as_of'],
        });
        interest = Map<String, dynamic>.from((interestResponse.data as Map)['data'] as Map);
        final incomeResponse = await _dio.get('/center-budget/incomes', queryParameters: {'center_id': _centerId});
        incomes = _maps((incomeResponse.data as Map)['data']);
        expenseLedger = await _fetchExpenseLedger();
      }
      if (!mounted || seq != _loadSeq) return;
      setState(() {
        _board = board;
        _dashboard = dashboard;
        _interest = interest;
        _budgetLedger = budgetLedger;
        _budgetLedgerBoard = budgetLedgerBoard;
        _incomes = incomes;
        _storeExpenseLedger(expenseLedger);
        _expenseFrom = '${board['from'] ?? _expenseFrom}';
        _expenseTo = '${board['to'] ?? _expenseTo}';
        _loading = false;
      });
      if (!_openedCredit && widget.creditId != null) {
        _openedCredit = true;
        await _openCreditDetails(widget.creditId!);
      }
      if (!_openedReturn && widget.returnId != null) {
        _openedReturn = true;
        await _openReturnDetails(widget.returnId!);
      }
    } catch (_) {
      if (!mounted || seq != _loadSeq) return;
      setState(() {
        _error = 'Connection Error';
        _loading = false;
      });
    }
  }

  Future<Map<String, dynamic>> _fetchExpenseLedger({int page = 1}) async {
    final response = await _dio.get('/financial-reports/ledger', queryParameters: {
      ..._query,
      'expense_type': _expenseType,
      if (_expenseFrom.isNotEmpty) 'from': _expenseFrom,
      if (_expenseTo.isNotEmpty) 'to': _expenseTo,
      if (_category.isNotEmpty) 'category': _category,
      if (_search.text.trim().isNotEmpty) 'search': _search.text.trim(),
      'sort': _sort,
      'page': page,
      'per_page': 25,
    });
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  void _storeExpenseLedger(Map<String, dynamic> data, {bool append = false}) {
    final incoming = _maps(data['rows']);
    final existing = append ? _maps(_expenseLedger['rows']) : <Map<String, dynamic>>[];
    _expenseLedger = {
      ...data,
      'rows': [...existing, ...incoming],
    };
    _expensePage = int.tryParse('${data['page'] ?? 1}') ?? 1;
    _expensePages = int.tryParse('${data['pages'] ?? 1}') ?? 1;
  }

  Future<void> _reloadExpenseLedger() async {
    final data = await _fetchExpenseLedger();
    if (!mounted) return;
    setState(() => _storeExpenseLedger(data));
  }

  Future<void> _loadMoreExpenses() async {
    if (_expenseLoadingMore || _expensePage >= _expensePages) return;
    setState(() => _expenseLoadingMore = true);
    try {
      final data = await _fetchExpenseLedger(page: _expensePage + 1);
      if (!mounted) return;
      setState(() {
        _storeExpenseLedger(data, append: true);
        _expenseLoadingMore = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() => _expenseLoadingMore = false);
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Connection Error')));
    }
  }

  List<Map<String, dynamic>> _maps(dynamic value) {
    return (value as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
  }

  List<Map<String, dynamic>> get _periodIncomes {
    final from = '${_board['from'] ?? ''}';
    final to = '${_board['to'] ?? ''}';
    return _incomes.where((row) {
      final date = '${row['income_date'] ?? row['received_on'] ?? ''}';
      if (date.isEmpty) return true;
      if (from.isNotEmpty && date.compareTo(from) < 0) return false;
      if (to.isNotEmpty && date.compareTo(to) > 0) return false;
      return true;
    }).toList();
  }

  bool get _onCenterList =>
      widget.centerId == null && _centerId == null && !widget.fromList;

  void _handleBack() {
    if (widget.fromList && context.canPop()) {
      context.pop();
      return;
    }
    smartBack(context);
  }

  void _selectCenter(int? value) {
    if (value == _centerId) return;

    if (value != null && _onCenterList) {
      final params = <String, String>{
        'period': _period,
        'from_list': '1',
        if (_from != null && _from!.isNotEmpty) 'from': _from!,
        if (_to != null && _to!.isNotEmpty) 'to': _to!,
      };
      context.push(
        Uri(
          path: '/financial-reports/center/$value',
          queryParameters: params,
        ).toString(),
      );
      return;
    }

    if (value == null && widget.fromList) {
      _handleBack();
      return;
    }

    setState(() {
      _centerId = value;
      _tab = 'overview';
      _dashboard = const {};
      _interest = const {};
      _budgetLedger = [];
      _budgetLedgerBoard = const {};
      _incomes = [];
      _expenseLedger = const {};
    });
    _load();
  }

  Future<void> _pdf(String report) async {
    try {
      final response = await _dio.get<List<int>>(
        '/financial-reports/pdf',
        queryParameters: {
          ..._query,
          'report': report,
          'download': 1,
          if (report == 'ledger' || report == 'asset' || report == 'operating') ...{
            'expense_type': _expenseType,
            if (_expenseFrom.isNotEmpty) 'from': _expenseFrom,
            if (_expenseTo.isNotEmpty) 'to': _expenseTo,
            if (_category.isNotEmpty) 'category': _category,
            if (_search.text.trim().isNotEmpty) 'search': _search.text.trim(),
            'sort': _sort,
          },
        },
        options: Options(responseType: ResponseType.bytes),
      );
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/financial-report-$report.pdf');
      await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
      await OpenFilex.open(file.path);
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Connection Error')));
    }
  }

  Future<void> _downloadBudgetPdf({String? transactionType}) async {
    if (_centerId == null) return;
    try {
      final response = await _dio.get<List<int>>(
        '/center-budget/ledger.pdf',
        queryParameters: {
          'center_id': _centerId,
          'unified': 1,
          if ((transactionType ?? _ledgerType).isNotEmpty) 'transaction_type': transactionType ?? _ledgerType,
          if (_reviewStatus.isNotEmpty) 'review_status': _reviewStatus,
          if (_board['from'] != null) 'from': _board['from'],
          if (_board['to'] != null) 'to': _board['to'],
        },
        options: Options(responseType: ResponseType.bytes),
      );
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/center-budget-ledger.pdf');
      await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
      await OpenFilex.open(file.path);
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Connection Error')));
    }
  }

  void _open(Widget page) {
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => page));
  }

  void _sheet(String title, List<Widget> children) {
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Padding(
          padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
          child: ConstrainedBox(
            constraints: BoxConstraints(maxHeight: MediaQuery.of(context).size.height * 0.85),
            child: ListView(
              padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
              children: [
                Text(title, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                const SizedBox(height: 8),
                ...children,
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _detailRow(String label, dynamic value, {bool money = true}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 6),
      child: Row(
        children: [
          Expanded(child: Text(label, style: const TextStyle(fontSize: 13))),
          const SizedBox(width: 8),
          Flexible(child: Text(money ? formatInr(value) : '${value ?? '—'}', textAlign: TextAlign.right, style: const TextStyle(fontWeight: FontWeight.w700))),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final summary = Map<String, dynamic>.from((_board['summary'] as Map?) ?? const {});
    final budget = Map<String, dynamic>.from((_dashboard['summary'] as Map?) ?? const {});
    final actions = Map<String, dynamic>.from((_dashboard['actions'] as Map?) ?? const {});
    final centers = (_board['centers'] as List? ?? const []).whereType<Map>().toList();
    final available = budget['actual_available_budget'] ?? budget['available_budget'] ?? summary['available_budget'];
    final balance = budget['balance_outstanding'] ?? summary['balance_outstanding'] ?? budget['outstanding_company_principal'];
    final availableNegative = (double.tryParse('${available ?? 0}') ?? 0) < 0;
    final loss = summary['is_loss'] == true || (double.tryParse('${summary['net_profit_loss'] ?? 0}') ?? 0) < 0;
    final role = widget.auth.userRole;
    final reportActions = role.isCenterCoordinator
        ? <String, dynamic>{
            ...actions,
            'credit_approved_fund': false,
            'add_income': false,
            'execute_withdrawal': false,
            'acknowledge_fund_credit': false,
            'acknowledge_fund_return': false,
          }
        : actions;
    final canTransact = _individualCenter &&
        (reportActions['credit_approved_fund'] == true || reportActions['add_income'] == true || reportActions['execute_withdrawal'] == true);
    final allCentersLabel = role.isCenterCoordinator ? 'All Assigned Centers' : 'All Centers';

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        _handleBack();
      },
      child: Scaffold(
      backgroundColor: const Color(0xFFF5F7FA),
      appBar: AppBar(
        title: const Text('Financial Reports'),
        leading: IconButton(
          icon: const Icon(Icons.arrow_back),
          onPressed: _handleBack,
        ),
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      const Text('Connection Error'),
                      const SizedBox(height: 8),
                      FilledButton(onPressed: _load, child: const Text('Retry')),
                    ],
                  ),
                )
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    key: PageStorageKey('financial-reports-${_centerId ?? 'all'}-$_tab'),
                    padding: const EdgeInsets.fromLTRB(12, 8, 12, 16),
                    children: [
                      Row(
                        children: [
                          if (centers.length > 1)
                            Expanded(
                              child: DropdownButtonFormField<int?>(
                                key: ValueKey('financial-center-$_centerId'),
                                initialValue: _centerId,
                                isExpanded: true,
                                decoration: const InputDecoration(labelText: 'Center', isDense: true, contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8)),
                                items: [
                                  DropdownMenuItem<int?>(value: null, child: Text(allCentersLabel, overflow: TextOverflow.ellipsis)),
                                  ...centers.map((center) => DropdownMenuItem<int?>(
                                        value: (center['id'] as num).toInt(),
                                        child: Text('${center['name']}', overflow: TextOverflow.ellipsis),
                                      )),
                                ],
                                onChanged: _selectCenter,
                              ),
                            )
                          else
                            Expanded(child: Text('${summary['center_name'] ?? (centers.isNotEmpty ? centers.first['name'] : 'Center')}', overflow: TextOverflow.ellipsis, style: const TextStyle(fontWeight: FontWeight.w700))),
                          const SizedBox(width: 8),
                          Expanded(
                            child: DropdownButtonFormField<String>(
                              key: ValueKey('financial-period-$_period'),
                              initialValue: _period,
                              isExpanded: true,
                              decoration: const InputDecoration(labelText: 'Period', isDense: true, contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8)),
                              items: const [
                                DropdownMenuItem(value: 'financial_year', child: Text('Financial Year')),
                                DropdownMenuItem(value: 'this_month', child: Text('This Month')),
                                DropdownMenuItem(value: 'last_month', child: Text('Last Month')),
                                DropdownMenuItem(value: 'all_time', child: Text('All')),
                                DropdownMenuItem(value: 'custom', child: Text('Custom')),
                              ],
                              onChanged: (value) {
                                setState(() => _period = value ?? 'financial_year');
                                _load();
                              },
                            ),
                          ),
                        ],
                      ),
                      if (_period == 'custom') ...[
                        const SizedBox(height: 8),
                        Row(
                          children: [
                            Expanded(child: TextFormField(initialValue: _from, decoration: const InputDecoration(labelText: 'From', isDense: true), onChanged: (value) => _from = value)),
                            const SizedBox(width: 8),
                            Expanded(child: TextFormField(initialValue: _to, decoration: const InputDecoration(labelText: 'To', isDense: true), onChanged: (value) => _to = value)),
                            TextButton(onPressed: _load, child: const Text('Apply')),
                          ],
                        ),
                      ],
                      const SizedBox(height: 8),
                      if (!_individualCenter) ...[
                        _summaryCard('Total Income', summary['total_income'], const Color(0xFF047857)),
                        _summaryCard('Total Expenses', summary['total_expenses'], const Color(0xFFB91C1C)),
                        _summaryCard('Total Interest', summary['total_interest'] ?? summary['accrued_interest'], const Color(0xFFB45309)),
                        _summaryCard('Net Profit / Loss (Including Interest)', summary['net_profit_loss'], loss ? const Color(0xFFB91C1C) : const Color(0xFF047857)),
                        const Padding(
                          padding: EdgeInsets.only(top: 8),
                          child: Text('Select an individual center to view detailed financial reports.', style: TextStyle(fontSize: 12, color: Color(0xFF64748B))),
                        ),
                      ] else ...[
                        if (canTransact)
                          Align(
                            alignment: Alignment.centerRight,
                            child: TextButton(onPressed: () => _openTransaction(reportActions), child: const Text('New Transaction')),
                          ),
                        Wrap(
                          spacing: 6,
                          children: [
                            for (final item in const [
                              ['overview', 'Overview'],
                              ['ledger', 'Budget Ledger'],
                              ['expenses', 'Expense Ledger'],
                            ])
                              ChoiceChip(
                                label: Text(item[1], style: const TextStyle(fontSize: 12)),
                                selected: _tab == item[0],
                                visualDensity: VisualDensity.compact,
                                onSelected: (_) => setState(() => _tab = item[0]),
                              ),
                          ],
                        ),
                        const SizedBox(height: 8),
                        if (_tab == 'overview') ..._overview(summary, budget, available, balance, availableNegative, loss),
                        if (_tab == 'ledger') ..._budgetLedgerTab(),
                        if (_tab == 'expenses') ..._expenseLedgerTab(),
                      ],
                    ],
                  ),
                ),
      ),
    );
  }

  List<Widget> _overview(Map<String, dynamic> summary, Map<String, dynamic> budget, dynamic available, dynamic balance, bool availableNegative, bool loss) {
    return [
      if (budget['activated'] != true)
        const Padding(
          padding: EdgeInsets.only(bottom: 8),
          child: Text('Opening balances are unverified. Opening amounts stay excluded until verification and activation.', style: TextStyle(fontSize: 12, color: Color(0xFF92400E))),
        ),
      Row(
        children: [
          Expanded(child: _positionCard('Available Fund', available, availableNegative ? const Color(0xFFB91C1C) : const Color(0xFF047857), availableNegative ? const Color(0xFFFEE2E2) : const Color(0xFFD1FAE5), () => _availableSheet(budget, available))),
          const SizedBox(width: 8),
          Expanded(child: _positionCard('Total Debt', balance, Colors.white, const Color(0xFF0F2744), () => _balanceSheet(budget, balance))),
        ],
      ),
      const SizedBox(height: 8),
      _section('Financial Summary', [
        _amountRow('Total Income', summary['total_income'], const Color(0xFF047857), _incomeSheet),
        _amountRow('Total Expenses', summary['total_expenses'], const Color(0xFFB91C1C), () => setState(() => _tab = 'expenses')),
        _amountRow('Net Profit / Loss', summary['net_profit_loss'], loss ? const Color(0xFFB91C1C) : const Color(0xFF047857), () => _profitSheet(summary)),
      ]),
      _section('Expense Breakdown', [
        _amountRow('Asset Expenses', summary['asset_expenses'], const Color(0xFF0F172A), () => _openExpenseLedger('asset')),
        _amountRow('Operating Expenses', summary['operating_expenses'], const Color(0xFF0F172A), () => _openExpenseLedger('operating')),
        _amountRow('Total Expenses', summary['total_expenses'], const Color(0xFF0F172A), () => _openExpenseLedger('all')),
      ]),
      const SizedBox(height: 8),
      OutlinedButton(onPressed: () => _pdf('overview'), child: const Text('Financial Report PDF')),
    ];
  }

  List<Widget> _budgetLedgerTab() {
    final periodTotals = Map<String, dynamic>.from((_budgetLedgerBoard['period_totals'] as Map?) ?? const {});
    final current = Map<String, dynamic>.from((_budgetLedgerBoard['current'] as Map?) ?? const {});
    final asOn = _asOnDate(_budgetLedgerBoard['as_of'] ?? _board['as_of']);
    final available = current['available_budget'] ?? '0.00';
    final debt = current['balance_outstanding'] ?? '0.00';
    final availableNegative = (double.tryParse('$available') ?? 0) < 0;
    return [
      Wrap(
        spacing: 6,
        runSpacing: 6,
        children: [
          _ledgerMiniCard('Total Debt Received', periodTotals['fund_received']),
          _ledgerMiniCard('Total Income Received', periodTotals['income_received']),
          _ledgerMiniCard('Total Interest Paid', periodTotals['interest_returned']),
          _ledgerMiniCard('Total Principal Repaid', periodTotals['principal_returned']),
        ],
      ),
      const SizedBox(height: 6),
      Row(
        children: [
          Expanded(child: _ledgerBalanceCard('Available Fund', available, asOn, availableNegative ? const Color(0xFFB91C1C) : const Color(0xFF047857), availableNegative ? const Color(0xFFFEE2E2) : const Color(0xFFD1FAE5))),
          const SizedBox(width: 8),
          Expanded(child: _ledgerBalanceCard('Total Debt (Including Interest)', debt, asOn, const Color(0xFFB91C1C), const Color(0xFFFEE2E2))),
        ],
      ),
      const SizedBox(height: 6),
      Wrap(
        spacing: 8,
        children: [
          DropdownButton<String>(
            value: _ledgerType,
            items: const [
              DropdownMenuItem(value: '', child: Text('All types')),
              DropdownMenuItem(value: 'company_fund_credit', child: Text('Fund Credit')),
              DropdownMenuItem(value: 'income_credit', child: Text('Income Received')),
              DropdownMenuItem(value: 'expense_payment', child: Text('Paid Expense')),
              DropdownMenuItem(value: 'interest_payment', child: Text('Interest Payment')),
              DropdownMenuItem(value: 'principal_return', child: Text('Principal Return')),
              DropdownMenuItem(value: 'authorized_reversal', child: Text('Adjustments')),
            ],
            onChanged: (value) {
              setState(() => _ledgerType = value ?? '');
              _load();
            },
          ),
          DropdownButton<String>(
            value: _reviewStatus,
            items: const [
              DropdownMenuItem(value: '', child: Text('All statuses')),
              DropdownMenuItem(value: 'pending_review', child: Text('Pending Review')),
              DropdownMenuItem(value: 'acknowledged', child: Text('Acknowledged')),
              DropdownMenuItem(value: 'disputed', child: Text('Disputed')),
            ],
            onChanged: (value) {
              setState(() => _reviewStatus = value ?? '');
              _load();
            },
          ),
          TextButton(onPressed: _downloadBudgetPdf, child: const Text('PDF')),
        ],
      ),
      ..._budgetLedger.map((row) {
        final debit = double.tryParse('${row['debit'] ?? 0}') ?? 0;
        final amount = debit > 0 ? row['debit'] : row['credit'];
        final side = debit > 0 ? 'Debit' : 'Credit';
        return Card(
          margin: const EdgeInsets.only(bottom: 6),
          child: ListTile(
            dense: true,
            title: Text('${row['date'] ?? '—'} · ${row['fund_reference'] ?? _typeLabel('${row['display_type'] ?? row['transaction_type'] ?? ''}')}', overflow: TextOverflow.ellipsis),
            subtitle: Text('${row['particulars'] ?? row['description'] ?? ''} · $side ${formatInr(amount)} · Interest ${formatInr(row['interest_outstanding'])}', overflow: TextOverflow.ellipsis),
            trailing: (row['transaction_type'] == 'company_fund_credit' && row['credit_id'] != null)
                ? TextButton(onPressed: () => _openCreditDetails((row['credit_id'] as num).toInt()), child: Text('${row['review_status_label'] ?? row['row_status'] ?? 'Pending Review'}', style: const TextStyle(fontSize: 11)))
                : (row['return_id'] != null
                    ? TextButton(onPressed: () => _openReturnDetails((row['return_id'] as num).toInt()), child: Text('${row['review_status_label'] ?? 'Pending Review'}', style: const TextStyle(fontSize: 11)))
                    : const Icon(Icons.chevron_right, size: 18)),
            onTap: () => _sheet('${row['particulars'] ?? row['description'] ?? row['transaction_type']}', [
              _detailRow('Date', row['date'], money: false),
              _detailRow('Fund Reference', row['fund_reference'], money: false),
              _detailRow('Particulars', row['particulars'] ?? row['description'], money: false),
              _detailRow('Reference', row['transaction_reference'] ?? row['reference'], money: false),
              _detailRow('Debit', row['debit']),
              _detailRow('Credit', row['credit']),
              _detailRow('Duration', row['duration'], money: false),
              _detailRow('Interest Outstanding', row['interest_outstanding']),
              _detailRow('Status', row['row_status'], money: false),
            ]),
          ),
        );
      }),
    ];
  }

  List<Widget> _expenseLedgerTab() {
    final rows = _maps(_expenseLedger['rows']);
    final breakdown = Map<String, dynamic>.from((_expenseLedger['breakdown'] as Map?) ?? const {});
    final filtersActive = _expenseType != 'all' || _category.isNotEmpty || _sort != 'latest';
    return [
      _compactExpenseSummary(breakdown),
      const SizedBox(height: 6),
      Row(
        children: [
          Expanded(
            child: SizedBox(
              height: 38,
              child: TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                style: const TextStyle(fontSize: 13),
                decoration: const InputDecoration(
                  hintText: 'Search Expenses',
                  isDense: true,
                  prefixIcon: Icon(Icons.search, size: 18),
                  contentPadding: EdgeInsets.symmetric(horizontal: 8, vertical: 8),
                ),
                onSubmitted: (_) => _reloadExpenseLedger(),
              ),
            ),
          ),
          IconButton(
            visualDensity: VisualDensity.compact,
            tooltip: 'Filter',
            onPressed: _openExpenseFilters,
            icon: Icon(Icons.tune, color: filtersActive ? const Color(0xFF0F2744) : const Color(0xFF64748B)),
          ),
          IconButton(
            visualDensity: VisualDensity.compact,
            tooltip: 'PDF',
            onPressed: () => _pdf(_expenseType == 'asset' ? 'asset' : (_expenseType == 'operating' ? 'operating' : 'ledger')),
            icon: const Icon(Icons.picture_as_pdf_outlined),
          ),
        ],
      ),
      if (rows.isEmpty)
        const Padding(
          padding: EdgeInsets.symmetric(vertical: 16),
          child: Text('No paid expenses for the selected filters.', style: TextStyle(fontSize: 12, color: Color(0xFF64748B))),
        )
      else
        ...rows.map((row) => _expenseRow(row)),
      if (_expensePage < _expensePages)
        TextButton(
          onPressed: _expenseLoadingMore ? null : _loadMoreExpenses,
          child: Text(_expenseLoadingMore ? 'Loading…' : 'Load more'),
        ),
    ];
  }

  Widget _compactExpenseSummary(Map<String, dynamic> breakdown) {
    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Total Expenses', style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Color(0xFF64748B))),
            Text(formatInr(breakdown['total_expenses']), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: Color(0xFFB91C1C))),
            const SizedBox(height: 6),
            Row(
              children: [
                Expanded(child: _splitAmount('Asset Expenses', breakdown['asset_expenses'])),
                const SizedBox(width: 8),
                Expanded(child: _splitAmount('Operating Expenses', breakdown['operating_expenses'])),
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _splitAmount(String label, dynamic value) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(label, style: const TextStyle(fontSize: 11, color: Color(0xFF64748B))),
        Text(formatInr(value), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800)),
      ],
    );
  }

  Widget _expenseRow(Map<String, dynamic> row) {
    final title = '${row['title'] ?? row['description'] ?? 'Expense'}';
    final paymentId = '${row['payment_reference'] ?? '—'}';
    final category = '${row['category_label'] ?? _categoryLabel('${row['category']}')}';
    return InkWell(
      onTap: () => _openExpenseDetails(row),
      child: Container(
        decoration: const BoxDecoration(border: Border(bottom: BorderSide(color: Color(0xFFE2E8F0)))),
        padding: const EdgeInsets.symmetric(vertical: 8),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Padding(
              padding: const EdgeInsets.only(top: 2, right: 8),
              child: Icon(_expenseIcon('${row['category']}'), size: 18, color: const Color(0xFF475569)),
            ),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(title, style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800, height: 1.25)),
                  const SizedBox(height: 2),
                  Text(paymentId, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Color(0xFF0F2744))),
                  Text('${_displayDate(row['payment_date'] ?? row['expense_date'])} · $category', style: const TextStyle(fontSize: 11, color: Color(0xFF64748B))),
                ],
              ),
            ),
            const SizedBox(width: 8),
            Text(formatInr(row['paid_amount'] ?? row['amount']), style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w800)),
            const Icon(Icons.chevron_right, size: 18, color: Color(0xFF94A3B8)),
          ],
        ),
      ),
    );
  }

  void _openExpenseFilters() {
    var type = _expenseType;
    var category = _category;
    var sort = _sort;
    var from = _expenseFrom;
    var to = _expenseTo;
    final categories = (_expenseLedger['categories'] as Map? ?? const {}).map((key, value) => MapEntry('$key', '$value'));
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (context) => StatefulBuilder(
        builder: (context, setSheet) => SafeArea(
          child: Padding(
            padding: EdgeInsets.fromLTRB(16, 0, 16, 12 + MediaQuery.viewInsetsOf(context).bottom),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                ListTile(
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  title: const Text('From Date'),
                  trailing: Text(_displayDate(from)),
                  onTap: () async {
                    final picked = await _pickExpenseDate(from);
                    if (picked != null) setSheet(() => from = picked);
                  },
                ),
                ListTile(
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  title: const Text('To Date'),
                  trailing: Text(_displayDate(to)),
                  onTap: () async {
                    final picked = await _pickExpenseDate(to);
                    if (picked != null) setSheet(() => to = picked);
                  },
                ),
                DropdownButtonFormField<String>(
                  initialValue: type,
                  decoration: const InputDecoration(labelText: 'Expense Type', isDense: true),
                  items: const [
                    DropdownMenuItem(value: 'all', child: Text('All')),
                    DropdownMenuItem(value: 'asset', child: Text('Asset')),
                    DropdownMenuItem(value: 'operating', child: Text('Operating')),
                  ],
                  onChanged: (value) => setSheet(() => type = value ?? 'all'),
                ),
                DropdownButtonFormField<String>(
                  initialValue: categories.containsKey(category) || category.isEmpty ? category : '',
                  decoration: const InputDecoration(labelText: 'Expense Category', isDense: true),
                  items: [
                    const DropdownMenuItem(value: '', child: Text('All categories')),
                    ...categories.entries.map((entry) => DropdownMenuItem(value: entry.key, child: Text(entry.value))),
                  ],
                  onChanged: (value) => setSheet(() => category = value ?? ''),
                ),
                DropdownButtonFormField<String>(
                  initialValue: sort,
                  decoration: const InputDecoration(labelText: 'Sort', isDense: true),
                  items: const [
                    DropdownMenuItem(value: 'latest', child: Text('Latest Date')),
                    DropdownMenuItem(value: 'oldest', child: Text('Oldest Date')),
                    DropdownMenuItem(value: 'highest', child: Text('Highest Amount')),
                    DropdownMenuItem(value: 'lowest', child: Text('Lowest Amount')),
                  ],
                  onChanged: (value) => setSheet(() => sort = value ?? 'latest'),
                ),
                const SizedBox(height: 8),
                Row(
                  children: [
                    TextButton(
                      onPressed: () {
                        Navigator.pop(context);
                        setState(() {
                          _expenseType = 'all';
                          _category = '';
                          _sort = 'latest';
                          _expenseFrom = '${_board['from'] ?? ''}';
                          _expenseTo = '${_board['to'] ?? ''}';
                          _search.clear();
                        });
                        _reloadExpenseLedger();
                      },
                      child: const Text('Reset Filters'),
                    ),
                    const Spacer(),
                    FilledButton(
                      onPressed: () {
                        Navigator.pop(context);
                        setState(() {
                          _expenseType = type;
                          _category = category;
                          _sort = sort;
                          _expenseFrom = from;
                          _expenseTo = to;
                        });
                        _reloadExpenseLedger();
                      },
                      child: const Text('Apply Filters'),
                    ),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Future<String?> _pickExpenseDate(String current) {
    final initial = DateTime.tryParse(current) ?? DateTime.now();
    return showDatePicker(context: context, initialDate: initial, firstDate: DateTime(2020), lastDate: DateTime(2100)).then((picked) => picked == null ? null : DateFormat('yyyy-MM-dd').format(picked));
  }

  void _openExpenseDetails(Map<String, dynamic> row) {
    final claimId = int.tryParse('${row['claim_id'] ?? ''}');
    if (claimId == null || claimId <= 0) return;
    _open(ExpenseDetailScreen(
      auth: widget.auth,
      claimId: claimId,
      apiPrefix: _expenseApiPrefix(),
      canDecide: false,
      canPay: false,
      readOnly: true,
    ));
  }

  String _expenseApiPrefix() {
    final role = widget.auth.userRole;
    if (role.isFinanceTeam) return '/finance/expenses';
    if (role.isCenterManager) return '/manager/expenses';
    if (role.isAdmin || role.isDirector || role.isCenterCoordinator) return '/director/expenses';
    return '/expenses';
  }

  String _expenseTypeLabel(String value) {
    return switch (value) {
      'asset' => 'Asset',
      'operating' => 'Operating',
      _ => value.isEmpty ? 'Expense' : value,
    };
  }

  String _categoryLabel(String value) {
    final categories = (_expenseLedger['categories'] as Map? ?? const {});
    final label = categories[value];
    if (label != null && '$label'.isNotEmpty) return '$label';
    if (value.isEmpty) return 'Expense';
    return value.replaceAll('_', ' ');
  }

  IconData _expenseIcon(String category) {
    final value = category.toLowerCase();
    if (value.contains('travel') || value.contains('fuel')) return Icons.directions_car_outlined;
    if (value.contains('food') || value.contains('mess')) return Icons.restaurant_outlined;
    if (value.contains('rent') || value.contains('office')) return Icons.apartment_outlined;
    if (value.contains('salary') || value.contains('staff')) return Icons.badge_outlined;
    if (value.contains('asset') || value.contains('equipment')) return Icons.inventory_2_outlined;
    if (value.contains('electric') || value.contains('utility')) return Icons.bolt_outlined;
    return Icons.receipt_long_outlined;
  }

  String _displayDate(dynamic value) {
    final text = '$value'.split(' ').first;
    final parsed = DateTime.tryParse(text);
    if (parsed == null) return text.isEmpty || text == 'null' ? '—' : text;
    return DateFormat('dd MMM yyyy').format(parsed);
  }

  Widget _summaryCard(String label, dynamic value, Color color, {String? subtitle}) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
            if (subtitle != null) Text(subtitle, style: const TextStyle(fontSize: 11, color: Color(0xFF64748B))),
            Text(formatInr(value), style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: color)),
          ],
        ),
      ),
    );
  }

  Widget _ledgerMiniCard(String label, dynamic value) {
    return SizedBox(
      width: 156,
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
        decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(8), border: Border.all(color: const Color(0xFFE2E8F0))),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: const TextStyle(fontSize: 10, fontWeight: FontWeight.w700, color: Color(0xFF64748B))),
            Text(formatInr(value), style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800)),
          ],
        ),
      ),
    );
  }

  Widget _ledgerBalanceCard(String label, dynamic value, String asOn, Color textColor, Color background) {
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(12)),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(label, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: textColor)),
          const SizedBox(height: 4),
          Text(formatInr(value), style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: textColor)),
          if (asOn.isNotEmpty) Text('As on $asOn', style: TextStyle(fontSize: 10, fontWeight: FontWeight.w600, color: textColor)),
        ],
      ),
    );
  }

  String _asOnDate(dynamic value) {
    final text = '$value'.split(' ').first;
    final parsed = DateTime.tryParse(text);
    if (parsed == null) return '';
    return DateFormat('dd-MM-yyyy').format(parsed);
  }

  Widget _positionCard(String label, dynamic value, Color textColor, Color background, VoidCallback onTap) {
    return Material(
      color: background,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.all(10),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(label, style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: textColor)),
              const SizedBox(height: 4),
              Text(formatInr(value), style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: textColor)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _section(String title, List<Widget> rows) {
    return Card(
      margin: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 10, 12, 4),
            child: Text(title, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800)),
          ),
          ...rows,
        ],
      ),
    );
  }

  Widget _amountRow(String label, dynamic value, Color color, VoidCallback onTap, {String? subtitle}) {
    return ListTile(
      dense: true,
      title: Text(label, style: const TextStyle(fontSize: 13)),
      subtitle: subtitle == null ? null : Text(subtitle, style: const TextStyle(fontSize: 11)),
      trailing: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(formatInr(value), style: TextStyle(fontWeight: FontWeight.w700, color: color)),
          const Icon(Icons.chevron_right, size: 18),
        ],
      ),
      onTap: onTap,
    );
  }

  void _availableSheet(Map<String, dynamic> budget, dynamic available) {
    _sheet('Available Fund', [
      if (budget['activated'] == true) _detailRow('Verified Opening Budget', budget['opening_available_budget']),
      _detailRow('Fund Received', budget['total_company_fund_credited']),
      _detailRow('Income Received', budget['total_income_received']),
      _detailRow('Paid Expenses', budget['total_paid_expenses']),
      _detailRow('Interest Paid', budget['interest_paid'] ?? budget['interest_settled']),
      _detailRow('Principal Returned', budget['principal_returned']),
      if (budget['authorized_adjustments'] != null) _detailRow('Authorized Adjustments', budget['authorized_adjustments']),
      _detailRow('Available Fund', available),
    ]);
  }

  void _balanceSheet(Map<String, dynamic> budget, dynamic balance) {
    final lots = _maps(_interest['lots']);
    _sheet('Total Debt', [
      _detailRow('Fund Received', budget['total_company_fund_credited']),
      _detailRow('Principal Returned', budget['principal_returned']),
      _detailRow('Principal Outstanding', budget['outstanding_company_principal']),
      _detailRow('Current Interest Rate', '${budget['monthly_rate'] ?? '—'}%', money: false),
      _detailRow('Monthly Interest Amount', budget['current_monthly_interest']),
      _detailRow('Total Accrued Interest', budget['total_accrued_interest']),
      _detailRow('Interest Recovered', budget['interest_paid'] ?? budget['interest_settled']),
      _detailRow('Interest Outstanding', budget['outstanding_accrued_interest']),
      _detailRow('Total Debt', balance),
      TextButton(
        onPressed: () {
          Navigator.pop(context);
          _sheet('Fund-wise Details', [
            ...lots.map((row) => Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${row['original_credit_date'] ?? '—'} · ${row['reference'] ?? ''}', style: const TextStyle(fontWeight: FontWeight.w700)),
                      Text('Original ${formatInr(row['original_amount'])} · Returned ${formatInr(row['principal_returned'])} · Remaining ${formatInr(row['principal_outstanding'])}'),
                      Text('Accrued ${formatInr(row['interest_accrued'])} · Recovered ${formatInr(row['interest_paid'])} · Outstanding ${formatInr(row['interest_outstanding'])}'),
                    ],
                  ),
                )),
          ]);
        },
        child: const Text('View Fund-wise Details'),
      ),
    ]);
  }

  void _incomeSheet() {
    _sheet('Income History', [
      _detailRow('Total Income', (_board['summary'] as Map?)?['total_income']),
      ..._periodIncomes.map((row) => ListTile(
            dense: true,
            contentPadding: EdgeInsets.zero,
            title: Text('${row['income_date'] ?? ''} · ${row['category'] ?? row['source'] ?? ''}', overflow: TextOverflow.ellipsis),
            trailing: Text(formatInr(row['amount'])),
          )),
      TextButton(onPressed: () => _downloadBudgetPdf(transactionType: 'income_credit'), child: const Text('Export PDF')),
    ]);
  }

  void _profitSheet(Map<String, dynamic> summary) {
    _sheet('Net Profit / Loss', [
      _detailRow('Total Income', summary['total_income']),
      _detailRow('Asset Expenses', summary['asset_expenses']),
      _detailRow('Operating Expenses', summary['operating_expenses']),
      _detailRow('Total Expenses', summary['total_expenses']),
      _detailRow('Net Profit / Loss', summary['net_profit_loss']),
    ]);
  }

  void _openExpenseLedger(String type) {
    setState(() {
      _tab = 'expenses';
      _expenseType = type;
    });
    () async {
      try {
        final data = await _fetchExpenseLedger();
        if (!mounted) return;
        setState(() => _storeExpenseLedger(data));
      } catch (_) {
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Connection Error')));
      }
    }();
  }

  String _typeLabel(String type) {
    return switch (type) {
      'company_fund_credit' => 'Fund Credit',
      'income_credit' => 'Income Received',
      'expense_payment' => 'Paid Expense',
      'interest_payment' => 'Interest Payment',
      'principal_return' => 'Principal Return',
      'withdrawal_to_company' => 'Fund Return',
      'authorized_reversal' => 'Adjustment',
      'opening_balance' => 'Opening Balance',
      _ => type,
    };
  }

  void _openTransaction(Map<String, dynamic> actions) {
    showModalBottomSheet<void>(
      context: context,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (actions['credit_approved_fund'] == true) ListTile(title: const Text('Credit Fund'), onTap: () { Navigator.pop(context); _creditDialog(); }),
            if (actions['add_income'] == true) ListTile(title: const Text('Add Income'), onTap: () { Navigator.pop(context); _incomeDialog(); }),
            if (actions['execute_withdrawal'] == true) ListTile(title: const Text('Return Fund'), onTap: () { Navigator.pop(context); _returnDialog(actions); }),
          ],
        ),
      ),
    );
  }

  Future<void> _post(String path, Map<String, dynamic> body) async {
    try {
      await _dio.post(path, data: body);
      _amount.clear();
      _reason.clear();
      _utr.clear();
      await _load();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  void _creditDialog() {
    final summary = Map<String, dynamic>.from((_dashboard['summary'] as Map?) ?? const {});
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Credit Fund'),
        content: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Fund Amount')),
            TextField(controller: _creditDate, decoration: const InputDecoration(labelText: 'Actual Credit Date (YYYY-MM-DD)')),
            Text('Applicable Interest Rate ${summary['monthly_rate'] ?? '—'}%'),
            DropdownButtonFormField<String>(
              initialValue: _paymentMode,
              items: const [
                DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                DropdownMenuItem(value: 'cash', child: Text('Cash')),
              ],
              onChanged: (value) => setState(() { _paymentMode = value ?? 'bank_transfer'; _utr.clear(); }),
            ),
            if (_paymentMode != 'cash') TextField(controller: _utr, decoration: const InputDecoration(labelText: 'Bank Transaction Reference')),
            TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
          ]),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            onPressed: () {
              Navigator.pop(context);
              _post('/center-budget/credits', {
                'center_id': _centerId,
                'amount': _amount.text,
                'credited_on': _creditDate.text.trim().isEmpty ? DateTime.now().toIso8601String().substring(0, 10) : _creditDate.text.trim(),
                'payment_mode': _paymentMode,
                if (_paymentMode != 'cash') 'utr': _utr.text,
                'remarks': _reason.text,
                'idempotency_key': DateTime.now().microsecondsSinceEpoch.toString(),
              });
            },
            child: const Text('Credit Fund'),
          ),
        ],
      ),
    );
  }

  void _incomeDialog() {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Add Income'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Income amount')),
          TextField(controller: _source, decoration: const InputDecoration(labelText: 'Income source')),
          DropdownButtonFormField<String>(
            initialValue: _paymentMode,
            items: const [
              DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
              DropdownMenuItem(value: 'cash', child: Text('Cash')),
            ],
            onChanged: (value) => setState(() { _paymentMode = value ?? 'bank_transfer'; _utr.clear(); }),
          ),
          if (_paymentMode != 'cash') TextField(controller: _utr, decoration: const InputDecoration(labelText: 'UTR Number')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            onPressed: () {
              Navigator.pop(context);
              _post('/center-budget/incomes', {
                'center_id': _centerId,
                'amount': _amount.text,
                'income_date': DateTime.now().toIso8601String().substring(0, 10),
                'source': _source.text,
                'payment_mode': _paymentMode,
                if (_paymentMode != 'cash') 'reference': _utr.text,
              });
            },
            child: const Text('Add Income'),
          ),
        ],
      ),
    );
  }

  Future<void> _previewReturn({VoidCallback? refresh}) async {
    if (_centerId == null || _amount.text.trim().isEmpty || _selectedFundId == null) return;
    try {
      final response = await _dio.get('/center-budget/returns/preview', queryParameters: {
        'center_id': _centerId,
        'amount': _amount.text,
        'return_date': _returnDate.text.trim().isEmpty ? DateTime.now().toIso8601String().substring(0, 10) : _returnDate.text.trim(),
        'fund_id': _selectedFundId,
      });
      if (!mounted) return;
      setState(() => _preview = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
      refresh?.call();
    } catch (error) {
      if (!mounted) return;
      setState(() => _preview = {'error': error.toString()});
      refresh?.call();
    }
  }

  void _returnDialog(Map<String, dynamic> actions) {
    final summary = Map<String, dynamic>.from((_dashboard['summary'] as Map?) ?? const {});
    _selectedFundId = null;
    _preview = const {};
    showDialog<void>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
          title: const Text('Return Fund'),
          content: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              Text('Available Fund ${formatInr(summary['actual_available_budget'] ?? summary['available_budget'])}'),
              Text('Principal Outstanding ${formatInr(summary['outstanding_company_principal'])}'),
              Text('Interest Outstanding (All Funds) ${formatInr(summary['outstanding_accrued_interest'])}'),
              DropdownButtonFormField<String>(
                initialValue: _selectedFundId,
                decoration: const InputDecoration(labelText: 'Select Fund'),
                items: _maps(_dashboard['eligible_return_funds']).map((fund) => DropdownMenuItem(
                      value: '${fund['fund_id']}',
                      child: Text('${fund['original_credit_date']} · ${fund['reference']} · Remaining ${formatInr(fund['remaining_principal'])}', overflow: TextOverflow.ellipsis),
                    )).toList(),
                onChanged: (value) {
                  setDialogState(() => _selectedFundId = value);
                  _previewReturn(refresh: () => setDialogState(() {}));
                },
              ),
              TextField(controller: _returnDate, decoration: const InputDecoration(labelText: 'Return Date'), onChanged: (_) => _previewReturn(refresh: () => setDialogState(() {}))),
              TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Total Return Amount'), onChanged: (_) => _previewReturn(refresh: () => setDialogState(() {}))),
              DropdownButtonFormField<String>(
                initialValue: _paymentMode,
                items: const [
                  DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                  DropdownMenuItem(value: 'cash', child: Text('Cash')),
                ],
                onChanged: (value) => setDialogState(() { _paymentMode = value ?? 'bank_transfer'; _utr.clear(); }),
              ),
              if (_paymentMode != 'cash') TextField(controller: _utr, decoration: const InputDecoration(labelText: 'Bank Transaction Reference')),
              TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
              if (_preview['error'] != null) Text('${_preview['error']}'),
              if (_preview['interest_payment'] != null) ...[
                Text('Interest Payment (All Funds) ${formatInr(_preview['interest_payment'])}'),
                Text('Principal Return (Selected Fund) ${formatInr(_preview['principal_return'])}'),
                Text('Selected Fund Balance ${formatInr(_preview['selected_fund_balance'])}'),
              ],
            ]),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
            FilledButton(
              onPressed: () {
                Navigator.pop(context);
                if (actions['execute_withdrawal'] == true) {
                  _post('/center-budget/returns', {
                    'center_id': _centerId,
                    'fund_id': _selectedFundId,
                    'amount': _amount.text,
                    'withdrawn_on': _returnDate.text.trim().isEmpty ? DateTime.now().toIso8601String().substring(0, 10) : _returnDate.text.trim(),
                    'payment_mode': _paymentMode,
                    if (_paymentMode != 'cash') 'utr': _utr.text,
                    'remarks': _reason.text,
                    'idempotency_key': DateTime.now().microsecondsSinceEpoch.toString(),
                  });
                }
              },
              child: const Text('Confirm'),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openCreditDetails(int creditId) async {
    try {
      final response = await _dio.get('/center-budget/credits/$creditId');
      final detail = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      if (!mounted) return;
      final actions = Map<String, dynamic>.from((_dashboard['actions'] as Map?) ?? const {});
      final role = widget.auth.userRole;
      final already = role.isDirector
          ? (detail['director_response'] is Map && detail['director_response']['response'] != 'pending')
          : role.isCenterCoordinator
              ? (detail['coordinator_response'] is Map && detail['coordinator_response']['response'] != 'pending')
              : true;
      final canAcknowledge = !role.isCenterCoordinator && actions['acknowledge_fund_credit'] == true && !already;
      _disagreeReason.clear();
      await showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (context) => SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(16),
            shrinkWrap: true,
            children: [
              const Text('Fund Credit Details', style: TextStyle(fontWeight: FontWeight.w800)),
              _detailRow('Fund Amount', detail['amount']),
              _detailRow('Actual Credit Date', detail['actual_credit_date'] ?? detail['credited_on'], money: false),
              _detailRow('Review Status', detail['review_status_label'] ?? 'Pending Review', money: false),
              _detailRow('Director Response', detail['director_response'] is Map ? (detail['director_response']['response_label'] ?? 'Pending') : 'Pending', money: false),
              _detailRow('Coordinator Response', detail['coordinator_response'] is Map ? (detail['coordinator_response']['response_label'] ?? 'Pending') : 'Pending', money: false),
              if (canAcknowledge)
                TextField(controller: _disagreeReason, decoration: const InputDecoration(labelText: 'Disagreement Reason')),
              if (canAcknowledge)
                Row(children: [
                  TextButton(onPressed: () { Navigator.pop(context); _post('/center-budget/credits/$creditId/acknowledge', {'response': 'agree'}); }, child: const Text('Agree')),
                  TextButton(
                    onPressed: () {
                      if (_disagreeReason.text.trim().isEmpty) {
                        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Enter a disagreement reason.')));
                        return;
                      }
                      Navigator.pop(context);
                      _post('/center-budget/credits/$creditId/acknowledge', {'response': 'disagree', 'reason': _disagreeReason.text.trim()});
                    },
                    child: const Text('Disagree'),
                  ),
                ]),
            ],
          ),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Connection Error')));
    }
  }

  Future<void> _openReturnDetails(int returnId) async {
    try {
      final response = await _dio.get('/center-budget/returns/$returnId');
      final detail = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      if (!mounted) return;
      final actions = Map<String, dynamic>.from((_dashboard['actions'] as Map?) ?? const {});
      final role = widget.auth.userRole;
      final already = role.isDirector
          ? (detail['director_response'] is Map && detail['director_response']['response'] != 'pending')
          : role.isCenterCoordinator
              ? (detail['coordinator_response'] is Map && detail['coordinator_response']['response'] != 'pending')
              : true;
      final canAcknowledge = !role.isCenterCoordinator && actions['acknowledge_fund_return'] == true && !already;
      _disagreeReason.clear();
      await showModalBottomSheet<void>(
        context: context,
        isScrollControlled: true,
        showDragHandle: true,
        builder: (context) => SafeArea(
          child: ListView(
            padding: const EdgeInsets.all(16),
            shrinkWrap: true,
            children: [
              const Text('Fund Return Details', style: TextStyle(fontWeight: FontWeight.w800)),
              _detailRow('Return Amount', detail['amount']),
              _detailRow('Interest Payment', detail['interest_paid']),
              _detailRow('Principal Return', detail['principal_repaid']),
              _detailRow('Review Status', detail['review_status_label'] ?? 'Pending Review', money: false),
              if (canAcknowledge)
                TextField(controller: _disagreeReason, decoration: const InputDecoration(labelText: 'Disagreement Reason')),
              if (canAcknowledge)
                Row(children: [
                  TextButton(onPressed: () { Navigator.pop(context); _post('/center-budget/returns/$returnId/acknowledge', {'response': 'agree'}); }, child: const Text('Agree')),
                  TextButton(
                    onPressed: () {
                      if (_disagreeReason.text.trim().isEmpty) {
                        ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Enter a disagreement reason.')));
                        return;
                      }
                      Navigator.pop(context);
                      _post('/center-budget/returns/$returnId/acknowledge', {'response': 'disagree', 'reason': _disagreeReason.text.trim()});
                    },
                    child: const Text('Disagree'),
                  ),
                ]),
            ],
          ),
        ),
      );
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Connection Error')));
    }
  }
}

class PaidExpensesScreen extends StatefulWidget {
  const PaidExpensesScreen({super.key, required this.auth, required this.query});
  final AuthController auth;
  final Map<String, dynamic> query;
  @override
  State<PaidExpensesScreen> createState() => _PaidExpensesScreenState();
}

class _PaidExpensesScreenState extends State<PaidExpensesScreen> {
  Map<String, dynamic> _data = const {};
  String? _error;
  bool _loading = true;
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() { _loading = true; _error = null; });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final response = await dio.get('/financial-reports/paid', queryParameters: widget.query);
      if (!mounted) return;
      setState(() {
        _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
        _loading = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() { _error = 'Connection Error'; _loading = false; });
    }
  }

  Future<void> _pdf() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get<List<int>>(
      '/financial-reports/pdf',
      queryParameters: {...widget.query, 'report': 'paid', 'download': 1},
      options: Options(responseType: ResponseType.bytes),
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/paid-expenses.pdf');
    await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
    await OpenFilex.open(file.path);
  }

  @override
  Widget build(BuildContext context) {
    final asset = Map<String, dynamic>.from((_data['asset'] as Map?) ?? const {});
    final operating = Map<String, dynamic>.from((_data['operating'] as Map?) ?? const {});
    return Scaffold(
      appBar: AppBar(title: const Text('Paid Expense Ledger'), actions: [IconButton(onPressed: _pdf, icon: const Icon(Icons.picture_as_pdf_outlined))]),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Column(mainAxisSize: MainAxisSize.min, children: [const Text('Connection Error'), FilledButton(onPressed: _load, child: const Text('Retry'))]))
              : ListView(
                  padding: const EdgeInsets.all(12),
                  children: [
                    ListTile(dense: true, title: const Text('Asset Expenses'), trailing: Text('${formatInr(asset['amount'])} · ${asset['count'] ?? 0}'), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => PaidExpenseListScreen(auth: widget.auth, query: widget.query, classification: 'asset')))),
                    ListTile(dense: true, title: const Text('Operating Expenses'), trailing: Text('${formatInr(operating['amount'])} · ${operating['count'] ?? 0}'), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => PaidExpenseListScreen(auth: widget.auth, query: widget.query, classification: 'operating')))),
                  ],
                ),
    );
  }
}

class PaidExpenseListScreen extends StatefulWidget {
  const PaidExpenseListScreen({super.key, required this.auth, required this.query, required this.classification});
  final AuthController auth;
  final Map<String, dynamic> query;
  final String classification;
  @override
  State<PaidExpenseListScreen> createState() => _PaidExpenseListScreenState();
}

class _PaidExpenseListScreenState extends State<PaidExpenseListScreen> {
  List<Map<String, dynamic>> _rows = [];
  String? _error;
  bool _loading = true;
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() { _loading = true; _error = null; });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final response = await dio.get('/financial-reports/paid', queryParameters: {...widget.query, 'classification': widget.classification});
      final rows = (((response.data as Map)['data'] as Map)['rows'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
      if (!mounted) return;
      setState(() { _rows = rows; _loading = false; });
    } catch (_) {
      if (!mounted) return;
      setState(() { _error = 'Connection Error'; _loading = false; });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.classification == 'asset' ? 'Paid Asset Expenses' : 'Paid Operating Expenses')),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Column(mainAxisSize: MainAxisSize.min, children: [const Text('Connection Error'), FilledButton(onPressed: _load, child: const Text('Retry'))]))
              : ListView(
                  padding: const EdgeInsets.all(12),
                  children: _rows
                      .map((row) => ListTile(
                            dense: true,
                            title: Text('${row['title']}', overflow: TextOverflow.ellipsis),
                            subtitle: Text('${row['paid_on'] ?? '—'} · ${row['claim_number'] ?? ''}', overflow: TextOverflow.ellipsis),
                            trailing: Text(formatInr(row['paid_amount'])),
                          ))
                      .toList(),
                ),
    );
  }
}

class FinancialLedgerScreen extends StatefulWidget {
  const FinancialLedgerScreen({super.key, required this.auth, required this.query, this.budget = false});
  final AuthController auth;
  final Map<String, dynamic> query;
  final bool budget;
  @override
  State<FinancialLedgerScreen> createState() => _FinancialLedgerScreenState();
}

class _FinancialLedgerScreenState extends State<FinancialLedgerScreen> {
  Map<String, dynamic> _data = const {};
  String _type = 'all';
  String _sort = 'latest';
  String _category = '';
  String _from = '';
  String _to = '';
  String? _error;
  bool _loading = true;
  final _search = TextEditingController();
  @override
  void initState() {
    super.initState();
    final initialType = '${widget.query['expense_type'] ?? 'all'}';
    _type = initialType.isEmpty || initialType == 'interest' ? 'all' : initialType;
    _from = '${widget.query['from'] ?? ''}';
    _to = '${widget.query['to'] ?? ''}';
    _load();
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    setState(() { _loading = true; _error = null; });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      if (widget.budget) {
        final response = await dio.get('/center-budget/ledger', queryParameters: widget.query);
        if (!mounted) return;
        setState(() { _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map); _loading = false; });
        return;
      }
      final response = await dio.get('/financial-reports/ledger', queryParameters: {
        ...widget.query,
        'expense_type': _type,
        if (_from.isNotEmpty) 'from': _from,
        if (_to.isNotEmpty) 'to': _to,
        if (_category.isNotEmpty) 'category': _category,
        if (_search.text.trim().isNotEmpty) 'search': _search.text.trim(),
        'sort': _sort,
      });
      if (!mounted) return;
      setState(() { _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map); _loading = false; });
    } catch (_) {
      if (!mounted) return;
      setState(() { _error = 'Connection Error'; _loading = false; });
    }
  }

  Future<void> _pdf(String action) async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get<List<int>>(
      '/financial-reports/pdf',
      queryParameters: {...widget.query, 'report': widget.budget ? 'budget' : 'ledger', 'download': 1},
      options: Options(responseType: ResponseType.bytes),
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/expense-ledger.pdf');
    await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
    if (action == 'share') {
      await SharePlus.instance.share(ShareParams(files: [XFile(file.path)]));
    } else {
      await OpenFilex.open(file.path);
    }
  }

  @override
  Widget build(BuildContext context) {
    final rows = (_data['rows'] as List? ?? _data['entries'] as List? ?? const []).whereType<Map>().toList();
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.budget ? 'Budget Ledger' : 'Expense Ledger'),
        actions: [
          PopupMenuButton<String>(
            onSelected: _pdf,
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'view', child: Text('View PDF')),
              PopupMenuItem(value: 'download', child: Text('Download PDF')),
              PopupMenuItem(value: 'share', child: Text('Share PDF')),
            ],
          ),
        ],
      ),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Column(mainAxisSize: MainAxisSize.min, children: [const Text('Connection Error'), FilledButton(onPressed: _load, child: const Text('Retry'))]))
              : ListView(
                  padding: const EdgeInsets.all(12),
                  children: [
                    if (!widget.budget) ...[
                      TextFormField(initialValue: _from, decoration: const InputDecoration(labelText: 'From Date', isDense: true), onChanged: (value) => _from = value),
                      TextFormField(initialValue: _to, decoration: const InputDecoration(labelText: 'To Date', isDense: true), onChanged: (value) => _to = value),
                      DropdownButton<String>(value: _type, items: const [
                        DropdownMenuItem(value: 'all', child: Text('All')),
                        DropdownMenuItem(value: 'asset', child: Text('Asset')),
                        DropdownMenuItem(value: 'operating', child: Text('Operating')),
                      ], onChanged: (value) { setState(() => _type = value ?? 'all'); _load(); }),
                      TextButton(onPressed: _load, child: const Text('Apply Filters')),
                    ],
                    ...rows.map((row) => ListTile(
                          dense: true,
                          title: Text('${row['title'] ?? row['description'] ?? row['expense_id'] ?? ''}', overflow: TextOverflow.ellipsis),
                          subtitle: Text('${row['payment_date'] ?? row['date'] ?? '—'} · ${row['category'] ?? row['transaction_type'] ?? ''}', overflow: TextOverflow.ellipsis),
                          trailing: Text(formatInr(row['paid_amount'] ?? row['credit'] ?? row['debit'])),
                        )),
                  ],
                ),
    );
  }
}

class InterestStatementScreen extends StatefulWidget {
  const InterestStatementScreen({super.key, required this.auth, required this.query});
  final AuthController auth;
  final Map<String, dynamic> query;
  @override
  State<InterestStatementScreen> createState() => _InterestStatementScreenState();
}

class _InterestStatementScreenState extends State<InterestStatementScreen> {
  Map<String, dynamic> _data = const {};
  String? _error;
  bool _loading = true;
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final centerId = widget.query['center_id'];
    if (centerId == null) return;
    setState(() { _loading = true; _error = null; });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final response = await dio.get('/center-budget/interest', queryParameters: {
        'center_id': centerId,
        if (widget.query['from'] != null) 'from': widget.query['from'],
        if (widget.query['as_of'] != null) 'as_of': widget.query['as_of'],
      });
      if (!mounted) return;
      setState(() { _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map); _loading = false; });
    } catch (_) {
      if (!mounted) return;
      setState(() { _error = 'Connection Error'; _loading = false; });
    }
  }

  Future<void> _pdf() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get<List<int>>(
      '/center-budget/interest.pdf',
      queryParameters: {'center_id': widget.query['center_id']},
      options: Options(responseType: ResponseType.bytes),
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/center-budget-interest.pdf');
    await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
    await OpenFilex.open(file.path);
  }

  @override
  Widget build(BuildContext context) {
    final statement = Map<String, dynamic>.from((_data['statement'] as Map?) ?? const {});
    final lots = (_data['lots'] as List? ?? const []).whereType<Map>().toList();
    return Scaffold(
      appBar: AppBar(title: const Text('Interest Statement'), actions: [IconButton(onPressed: _pdf, icon: const Icon(Icons.picture_as_pdf_outlined))]),
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Column(mainAxisSize: MainAxisSize.min, children: [const Text('Connection Error'), FilledButton(onPressed: _load, child: const Text('Retry'))]))
              : ListView(
                  padding: const EdgeInsets.all(12),
                  children: [
                    Text('Total Accrued Interest ${formatInr(statement['total_accrued_interest'])}'),
                    Text('Interest Recovered ${formatInr(statement['interest_paid'] ?? statement['interest_settled'])}'),
                    Text('Interest Outstanding ${formatInr(statement['outstanding_interest'] ?? statement['outstanding_accrued_interest'])}'),
                    const SizedBox(height: 8),
                    ...lots.map((row) => ListTile(
                          dense: true,
                          title: Text('${row['original_credit_date'] ?? ''} · ${row['reference'] ?? ''}', overflow: TextOverflow.ellipsis),
                          subtitle: Text('Accrued ${formatInr(row['interest_accrued'])} · Recovered ${formatInr(row['interest_paid'])} · Outstanding ${formatInr(row['interest_outstanding'])}'),
                        )),
                  ],
                ),
    );
  }
}

String formatInr(dynamic value) {
  final amount = double.tryParse('${value ?? 0}') ?? 0;
  final negative = amount < 0;
  final fixed = amount.abs().toStringAsFixed(2);
  final parts = fixed.split('.');
  final digits = parts[0];
  final buffer = StringBuffer();
  for (var i = 0; i < digits.length; i++) {
    final remaining = digits.length - i;
    buffer.write(digits[i]);
    if (remaining > 3 && (remaining == 4 || (remaining > 4 && (remaining - 3) % 2 == 1))) {
      buffer.write(',');
    }
  }
  return '${negative ? '-' : ''}₹${buffer.toString()}.${parts[1]}';
}
