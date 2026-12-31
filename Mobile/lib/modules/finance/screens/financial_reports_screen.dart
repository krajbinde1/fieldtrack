import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:share_plus/share_plus.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../auth/providers/auth_controller.dart';

class FinancialReportsScreen extends StatefulWidget {
  const FinancialReportsScreen({
    super.key,
    required this.auth,
    this.centerId,
    this.period,
    this.from,
    this.to,
    this.tab = 'overview',
  });

  final AuthController auth;
  final int? centerId;
  final String? period;
  final String? from;
  final String? to;
  final String tab;

  @override
  State<FinancialReportsScreen> createState() => _FinancialReportsScreenState();
}

class _FinancialReportsScreenState extends State<FinancialReportsScreen> {
  Map<String, dynamic> _board = const {};
  String? _error;
  bool _loading = true;
  int? _centerId;
  String _period = 'financial_year';
  String? _from;
  String? _to;
  String _tab = 'overview';

  @override
  void initState() {
    super.initState();
    _centerId = widget.centerId;
    _period = widget.period ?? 'financial_year';
    _from = widget.from;
    _to = widget.to;
    _tab = widget.tab;
    _load();
  }

  Dio get _dio => ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;

  Map<String, dynamic> get _query => {
        if (_centerId != null) 'center_id': _centerId,
        'period': _period,
        if (_from != null && _from!.isNotEmpty) 'from': _from,
        if (_to != null && _to!.isNotEmpty) 'to': _to,
      };

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await _dio.get('/financial-reports', queryParameters: _query);
      final data = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      _centerId ??= data['selected_center_id'] as int?;
      setState(() {
        _board = data;
        _loading = false;
      });
    } catch (error) {
      setState(() {
        _error = error.toString();
        _loading = false;
      });
    }
  }

  String _inr(dynamic value) => formatInr(value);

  Future<File> _pdfFile(String report) async {
    final response = await _dio.get<List<int>>(
      '/financial-reports/pdf',
      queryParameters: {..._query, 'report': report, 'download': 1},
      options: Options(responseType: ResponseType.bytes),
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/financial-report-$report.pdf');
    await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
    return file;
  }

  Future<void> _pdf(String action) async {
    try {
      final file = await _pdfFile(_tab);
      if (action == 'share') {
        await SharePlus.instance.share(ShareParams(files: [XFile(file.path)]));
      } else if (action == 'download') {
        final dir = await getApplicationDocumentsDirectory();
        final saved = await file.copy('${dir.path}/financial-report-$_tab.pdf');
        if (!mounted) return;
        ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('Saved ${saved.path}')));
      } else {
        await OpenFilex.open(file.path);
      }
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  void _open(Widget page) {
    Navigator.of(context).push(MaterialPageRoute(builder: (_) => page));
  }

  @override
  Widget build(BuildContext context) {
    final summary = Map<String, dynamic>.from((_board['summary'] as Map?) ?? const {});
    final centers = (_board['centers'] as List? ?? const []).whereType<Map>().toList();
    final loss = summary['is_loss'] == true;
    return Scaffold(
      backgroundColor: const Color(0xFFF5F7FA),
      appBar: AppBar(
        title: const Text('Financial Reports'),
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
              ? Center(child: Text(_error!))
              : ListView(
                  padding: const EdgeInsets.all(16),
                  children: [
                    Container(
                      padding: const EdgeInsets.all(16),
                      decoration: BoxDecoration(
                        borderRadius: BorderRadius.circular(16),
                        gradient: const LinearGradient(colors: [Color(0xFF0B2D6B), Color(0xFF0D6EFD), Color(0xFF00C2A8)]),
                      ),
                      child: Text(
                        '${summary['center_name'] ?? 'All Centers'}\n${_board['from'] ?? 'Start'} to ${_board['to'] ?? _board['as_of'] ?? ''}',
                        style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w700),
                      ),
                    ),
                    const SizedBox(height: 12),
                    if (!(_board['auto_selected'] == true) || centers.length > 1)
                      DropdownButtonFormField<int?>(
                        key: ValueKey('financial-center-$_centerId'),
                        initialValue: _centerId,
                        decoration: const InputDecoration(labelText: 'Center'),
                        items: [
                          if (_board['auto_selected'] != true) const DropdownMenuItem<int?>(value: null, child: Text('All Centers')),
                          ...centers.map((center) => DropdownMenuItem<int?>(
                                value: center['id'] as int,
                                child: Text('${center['name']}'),
                              )),
                        ],
                        onChanged: (value) {
                          setState(() => _centerId = value);
                          _load();
                        },
                      ),
                    DropdownButtonFormField<String>(
                      key: ValueKey('financial-period-$_period'),
                      initialValue: _period,
                      decoration: const InputDecoration(labelText: 'Reporting Period'),
                      items: const [
                        DropdownMenuItem(value: 'this_month', child: Text('This Month')),
                        DropdownMenuItem(value: 'last_month', child: Text('Last Month')),
                        DropdownMenuItem(value: 'financial_year', child: Text('Financial Year')),
                        DropdownMenuItem(value: 'all_time', child: Text('All')),
                        DropdownMenuItem(value: 'custom', child: Text('Custom Date Range')),
                      ],
                      onChanged: (value) {
                        setState(() => _period = value ?? 'financial_year');
                        _load();
                      },
                    ),
                    const SizedBox(height: 12),
                    Wrap(
                      spacing: 8,
                      children: [
                        for (final tab in const ['overview', 'budget', 'interest'])
                          ChoiceChip(
                            label: Text(tab[0].toUpperCase() + tab.substring(1)),
                            selected: _tab == tab,
                            onSelected: (_) => setState(() => _tab = tab),
                          ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    if (_tab == 'overview') ...[
                      Row(children: [
                        Expanded(child: _card('Total Income', summary['total_income'], const Color(0xFF047857), () => _open(FinancialIncomeScreen(auth: widget.auth, query: _query)))),
                        const SizedBox(width: 8),
                        Expanded(child: _card('Total Expenses', summary['total_expenses'], const Color(0xFFB91C1C), () => _open(FinancialLedgerScreen(auth: widget.auth, query: _query)), subtitle: 'Including accrued interest')),
                      ]),
                      _card('Net Profit / Loss', summary['net_profit_loss'], loss ? const Color(0xFFB91C1C) : const Color(0xFF047857), null, subtitle: 'Including accrued interest'),
                      _card('Total Paid Expenses', summary['total_paid_expenses'], const Color(0xFF0F172A), () => _open(PaidExpensesScreen(auth: widget.auth, query: _query))),
                    ] else if (_tab == 'budget') ...[
                      _card('Available Budget', summary['available_budget'], const Color(0xFF047857), () => _open(FinancialLedgerScreen(auth: widget.auth, query: _query, budget: true)), subtitle: '${_board['balance_label'] ?? 'Current Balance'}'),
                      Card(
                        child: Column(children: [
                          _row('Company Fund Received', summary['company_fund_received'], onTap: () => _open(FinancialIncomeScreen(auth: widget.auth, query: _query, credits: true))),
                          _row('Income Received', summary['income_received'], onTap: () => _open(FinancialIncomeScreen(auth: widget.auth, query: _query))),
                          _row('Paid Expenses', summary['paid_expenses'], onTap: () => _open(PaidExpensesScreen(auth: widget.auth, query: _query))),
                          _row('Fund Returned', summary['fund_returned'], onTap: () => _open(FinancialIncomeScreen(auth: widget.auth, query: _query, withdrawals: true))),
                        ]),
                      ),
                      _card('Outstanding Company Fund', summary['outstanding_company_fund'], const Color(0xFF1E3A8A), () => _open(PrincipalScreen(auth: widget.auth, centerId: _centerId)), subtitle: '${_board['balance_label'] ?? 'Current Balance'}'),
                      ListTile(title: const Text('Budget Ledger'), trailing: const Icon(Icons.chevron_right), onTap: () => _open(FinancialLedgerScreen(auth: widget.auth, query: _query, budget: true))),
                    ] else ...[
                      _card('Total Accrued Interest', summary['total_accrued_interest'], const Color(0xFFB45309), () => _open(InterestStatementScreen(auth: widget.auth, query: _query))),
                      Card(
                        child: Column(children: [
                          _row('Outstanding Company Fund', summary['outstanding_company_fund']),
                          _row('Monthly Interest', summary['monthly_interest'], onTap: () => _open(InterestStatementScreen(auth: widget.auth, query: _query))),
                        ]),
                      ),
                      ListTile(title: const Text('Interest Statement'), trailing: const Icon(Icons.chevron_right), onTap: () => _open(InterestStatementScreen(auth: widget.auth, query: _query))),
                    ],
                  ],
                ),
    );
  }

  Widget _card(String label, dynamic value, Color color, VoidCallback? onTap, {String? subtitle}) {
    return Card(
      child: ListTile(
        title: Text(label, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(_inr(value), style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800, color: color)),
            if (subtitle != null) Text(subtitle, style: const TextStyle(fontSize: 12)),
          ],
        ),
        onTap: onTap,
      ),
    );
  }

  Widget _row(String label, dynamic value, {VoidCallback? onTap}) {
    return ListTile(title: Text(label), trailing: Text(_inr(value)), onTap: onTap);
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
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/financial-reports/paid', queryParameters: widget.query);
    setState(() => _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
  }

  @override
  Widget build(BuildContext context) {
    final asset = Map<String, dynamic>.from((_data['asset'] as Map?) ?? const {});
    final operating = Map<String, dynamic>.from((_data['operating'] as Map?) ?? const {});
    return Scaffold(
      appBar: AppBar(title: const Text('Total Paid Expenses')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Card(child: ListTile(title: const Text('Asset Expenses'),                     subtitle: Text('${formatInr(asset['amount'])} · ${asset['count'] ?? 0} paid transactions'), trailing: const Icon(Icons.chevron_right), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => PaidExpenseListScreen(auth: widget.auth, query: widget.query, classification: 'asset'))))),
          Card(child: ListTile(title: const Text('Operating Expenses'), subtitle: Text('${formatInr(operating['amount'])} · ${operating['count'] ?? 0} paid transactions'), trailing: const Icon(Icons.chevron_right), onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => PaidExpenseListScreen(auth: widget.auth, query: widget.query, classification: 'operating'))))),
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
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/financial-reports/paid', queryParameters: {...widget.query, 'classification': widget.classification});
    final rows = (((response.data as Map)['data'] as Map)['rows'] as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
    setState(() => _rows = rows);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.classification == 'asset' ? 'Paid Asset Expenses' : 'Paid Operating Expenses')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: _rows
            .map((row) => Card(
                  child: ListTile(
                    title: Text('${row['title']}'),
                    subtitle: Text('${row['claim_number']} · ${row['classification']}\n${row['party']}\n${row['paid_on'] ?? '—'} · ${row['payment_mode']} · ${row['reference']}\nView Expense Details'),
                    trailing: Text(formatInr(row['paid_amount'])),
                  ),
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
  String _status = '';
  String _sort = 'latest';
  String _dateBasis = 'expense_date';
  String _category = '';
  String _from = '';
  String _to = '';
  String _party = '';
  String _paymentMode = '';
  String _expenseId = '';
  String _reference = '';
  final _search = TextEditingController();
  @override
  void initState() {
    super.initState();
    final initialType = '${widget.query['expense_type'] ?? 'all'}';
    _type = initialType.isEmpty ? 'all' : initialType;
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
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    if (widget.budget) {
      final response = await dio.get('/center-budget/ledger', queryParameters: widget.query);
      setState(() => _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
      return;
    }
    final response = await dio.get('/financial-reports/ledger', queryParameters: {
      ...widget.query,
      'expense_type': _type,
      if (_from.isNotEmpty) 'from': _from,
      if (_to.isNotEmpty) 'to': _to,
      if (_status.isNotEmpty) 'payment_status': _status,
      if (_category.isNotEmpty) 'category': _category,
      if (_search.text.trim().isNotEmpty) 'search': _search.text.trim(),
      if (_party.isNotEmpty) 'party': _party,
      if (_paymentMode.isNotEmpty) 'payment_mode': _paymentMode,
      if (_expenseId.isNotEmpty) 'expense_id': _expenseId,
      if (_reference.isNotEmpty) 'reference': _reference,
      'date_basis': _dateBasis,
      'sort': _sort,
    });
    setState(() => _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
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
    final breakdown = Map<String, dynamic>.from((_data['breakdown'] as Map?) ?? const {});
    final rows = (_data['rows'] as List? ?? _data['entries'] as List? ?? const []).whereType<Map>().toList();
    final categories = (_data['categories'] as Map? ?? const {}).map((key, value) => MapEntry('$key', '$value'));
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
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (!widget.budget) ...[
            Text('Asset Expenses ${formatInr(breakdown['asset_expenses'])}'),
            Text('Operating Expenses ${formatInr(breakdown['operating_expenses'])}'),
            Text('Accrued Interest ${formatInr(breakdown['accrued_interest'])}'),
            Text('Total Expenses ${formatInr(breakdown['total_expenses'])}'),
            TextFormField(
              initialValue: _from,
              decoration: const InputDecoration(labelText: 'From Date'),
              onChanged: (value) => _from = value,
            ),
            TextFormField(
              initialValue: _to,
              decoration: const InputDecoration(labelText: 'To Date'),
              onChanged: (value) => _to = value,
            ),
            DropdownButton<String>(value: _type, items: const [
              DropdownMenuItem(value: 'all', child: Text('All')),
              DropdownMenuItem(value: 'asset', child: Text('Asset')),
              DropdownMenuItem(value: 'operating', child: Text('Operating')),
              DropdownMenuItem(value: 'interest', child: Text('Interest')),
            ], onChanged: (value) { setState(() => _type = value ?? 'all'); _load(); }),
            DropdownButton<String>(value: _status, items: const [
              DropdownMenuItem(value: '', child: Text('All')),
              DropdownMenuItem(value: 'paid', child: Text('Paid')),
              DropdownMenuItem(value: 'unpaid', child: Text('Unpaid')),
              DropdownMenuItem(value: 'partially_paid', child: Text('Partially Paid')),
            ], onChanged: (value) { setState(() => _status = value ?? ''); _load(); }),
            DropdownButton<String>(
              value: _category,
              items: [
                const DropdownMenuItem(value: '', child: Text('All categories')),
                ...categories.entries.map((entry) => DropdownMenuItem(value: entry.key, child: Text(entry.value))),
              ],
              onChanged: (value) { setState(() => _category = value ?? ''); _load(); },
            ),
            DropdownButton<String>(value: _dateBasis, items: const [
              DropdownMenuItem(value: 'expense_date', child: Text('Expense Date')),
              DropdownMenuItem(value: 'payment_date', child: Text('Payment Date')),
            ], onChanged: (value) { setState(() => _dateBasis = value ?? 'expense_date'); _load(); }),
            DropdownButton<String>(value: _sort, items: const [
              DropdownMenuItem(value: 'latest', child: Text('Latest Date')),
              DropdownMenuItem(value: 'oldest', child: Text('Oldest Date')),
              DropdownMenuItem(value: 'highest', child: Text('Highest Amount')),
              DropdownMenuItem(value: 'lowest', child: Text('Lowest Amount')),
            ], onChanged: (value) { setState(() => _sort = value ?? 'latest'); _load(); }),
            ExpansionTile(
              title: const Text('Advanced Filters'),
              children: [
                TextFormField(decoration: const InputDecoration(labelText: 'Vendor / Employee'), onChanged: (value) => _party = value),
                TextFormField(decoration: const InputDecoration(labelText: 'Payment Mode'), onChanged: (value) => _paymentMode = value),
                TextFormField(decoration: const InputDecoration(labelText: 'Expense ID'), onChanged: (value) => _expenseId = value),
                TextFormField(decoration: const InputDecoration(labelText: 'Transaction Reference'), onChanged: (value) => _reference = value),
                TextField(
                  controller: _search,
                  decoration: const InputDecoration(labelText: 'Search by Expense Title'),
                  onSubmitted: (_) => _load(),
                ),
              ],
            ),
            Row(
              children: [
                TextButton(onPressed: _load, child: const Text('Apply Filters')),
                TextButton(
                  onPressed: () {
                    setState(() {
                      _type = 'all';
                      _status = '';
                      _sort = 'latest';
                      _dateBasis = 'expense_date';
                      _category = '';
                      _from = '${widget.query['from'] ?? ''}';
                      _to = '${widget.query['to'] ?? ''}';
                      _party = '';
                      _paymentMode = '';
                      _expenseId = '';
                      _reference = '';
                      _search.clear();
                    });
                    _load();
                  },
                  child: const Text('Reset Filters'),
                ),
              ],
            ),
          ],
          ...rows.map((row) => Card(
                child: ListTile(
                  title: Text('${row['title'] ?? row['description'] ?? row['expense_id'] ?? ''}'),
                  subtitle: Text('${row['expense_id'] ?? row['reference'] ?? ''} · ${row['expense_type'] ?? ''} · ${row['category'] ?? ''}\n${row['party'] ?? ''} · ${row['payment_status'] ?? row['transaction_type'] ?? ''}\nPaid ${formatInr(row['paid_amount'] ?? row['debit'])} · Outstanding ${formatInr(row['outstanding_amount'])}\n${row['payment_date'] ?? row['date'] ?? '—'} · ${row['payment_mode'] ?? '—'} · ${row['reference'] ?? '—'}\nView Expense Details'),
                  trailing: Text(formatInr(row['original_amount'] ?? row['credit'])),
                ),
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
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final centerId = widget.query['center_id'];
    if (centerId == null) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/center-budget/interest', queryParameters: {
      'center_id': centerId,
      if (widget.query['from'] != null) 'from': widget.query['from'],
      if (widget.query['to'] != null) 'to': widget.query['to'],
    });
    setState(() => _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
  }

  @override
  Widget build(BuildContext context) {
    final statement = Map<String, dynamic>.from((_data['statement'] as Map?) ?? const {});
    final rows = (_data['principal_ledger'] as List? ?? const []).whereType<Map>().toList();
    return Scaffold(
      appBar: AppBar(title: const Text('Interest Statement')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text('Outstanding Company Fund ${formatInr(statement['closing_principal'])}'),
          Text('Monthly Interest Rate ${statement['interest_rate'] ?? '2.00'}%'),
          Text('Interest Accrued ${formatInr(statement['interest_accrued'])}'),
          Text('Total Accrued Interest ${formatInr(statement['total_accrued_interest'])}'),
          const SizedBox(height: 12),
          ...rows.map((row) => Card(
                child: ListTile(
                  title: Text('${row['transaction_type'] ?? ''}'),
                  subtitle: Text('${row['fund_credit_date'] ?? row['principal_repayment_date'] ?? '—'} · Rate ${row['interest_rate'] ?? ''}%'),
                  trailing: Text(formatInr(row['accrued_interest'])),
                ),
              )),
        ],
      ),
    );
  }
}

class PrincipalScreen extends StatefulWidget {
  const PrincipalScreen({super.key, required this.auth, required this.centerId});
  final AuthController auth;
  final int? centerId;
  @override
  State<PrincipalScreen> createState() => _PrincipalScreenState();
}

class _PrincipalScreenState extends State<PrincipalScreen> {
  Map<String, dynamic> _data = const {};
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    if (widget.centerId == null) return;
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final response = await dio.get('/financial-reports/principal', queryParameters: {'center_id': widget.centerId});
    setState(() => _data = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
  }

  @override
  Widget build(BuildContext context) {
    final missing = (_data['missing_records'] as List? ?? const []).join('\n');
    return Scaffold(
      appBar: AppBar(title: const Text('Outstanding Company Fund')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text('Outstanding Company Fund ${formatInr(_data['outstanding_company_fund'])}'),
          Text('Opening Principal ${formatInr(_data['opening_principal'])}'),
          Text('Company Fund Credits ${formatInr(_data['company_fund_credits'])}'),
          Text('Fund Returned ${formatInr(_data['fund_returned'])}'),
          if (missing.isNotEmpty) Text(missing),
        ],
      ),
    );
  }
}

class FinancialIncomeScreen extends StatefulWidget {
  const FinancialIncomeScreen({super.key, required this.auth, required this.query, this.credits = false, this.withdrawals = false});
  final AuthController auth;
  final Map<String, dynamic> query;
  final bool credits;
  final bool withdrawals;
  @override
  State<FinancialIncomeScreen> createState() => _FinancialIncomeScreenState();
}

class _FinancialIncomeScreenState extends State<FinancialIncomeScreen> {
  List<Map<String, dynamic>> _rows = [];
  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final path = widget.credits ? '/center-budget/credits' : (widget.withdrawals ? '/center-budget/withdrawals' : '/center-budget/incomes');
    final response = await dio.get(path, queryParameters: widget.query);
    final data = (response.data as Map)['data'];
    final list = data is List ? data : (data is Map ? (data['rows'] ?? data['entries'] ?? data['credits'] ?? data['incomes'] ?? data['withdrawals'] ?? const []) : const []);
    setState(() => _rows = (list as List).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList());
  }

  @override
  Widget build(BuildContext context) {
    final title = widget.credits ? 'Fund Credits' : (widget.withdrawals ? 'Fund Returned' : 'Income Received');
    return Scaffold(
      appBar: AppBar(title: Text(title)),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: _rows
            .map((row) => Card(
                  child: ListTile(
                    title: Text('${row['reference'] ?? row['source'] ?? row['reason'] ?? title}'),
                    subtitle: Text('${row['credited_on'] ?? row['income_date'] ?? row['withdrawn_on'] ?? row['created_at'] ?? '—'} · ${row['payment_mode'] ?? '—'} · ${row['utr_display'] ?? row['utr'] ?? row['reference'] ?? '-'}'),
                    trailing: Text(formatInr(row['amount'])),
                  ),
                ))
            .toList(),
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
