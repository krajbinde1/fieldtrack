import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class CenterBudgetScreen extends StatefulWidget {
  const CenterBudgetScreen({super.key, required this.auth, this.centerId, this.creditId});

  final AuthController auth;
  final int? centerId;
  final int? creditId;

  @override
  State<CenterBudgetScreen> createState() => _CenterBudgetScreenState();
}

class _CenterBudgetScreenState extends State<CenterBudgetScreen> {
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _requests = [];
  List<Map<String, dynamic>> _incomes = [];
  List<Map<String, dynamic>> _withdrawals = [];
  List<Map<String, dynamic>> _ledger = [];
  List<Map<String, dynamic>> _lots = [];
  List<Map<String, dynamic>> _history = [];
  Map<String, dynamic> _paid = const {};
  Map<String, dynamic> _preview = const {};
  String _section = 'overview';
  String? _error;
  bool _loading = true;
  int? _centerId;
  final _amount = TextEditingController();
  final _reason = TextEditingController();
  final _utr = TextEditingController();
  final _source = TextEditingController();
  final _returnDate = TextEditingController(text: DateTime.now().toIso8601String().substring(0, 10));
  final _creditDate = TextEditingController(text: DateTime.now().toIso8601String().substring(0, 10));
  final _disagreeReason = TextEditingController();
  int? _requestId;
  String _paymentMode = 'bank_transfer';
  String _reviewStatus = '';
  bool _openedCredit = false;

  @override
  void initState() {
    super.initState();
    _centerId = widget.centerId;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final dash = await dio.get('/center-budget/dashboard', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      final data = Map<String, dynamic>.from((dash.data as Map)['data'] as Map);
      _centerId ??= data['selected_center_id'] as int?;
      final requests = await dio.get('/center-budget/requests', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      final incomes = await dio.get('/center-budget/incomes', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      final withdrawals = await dio.get('/center-budget/withdrawals', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      List<Map<String, dynamic>> ledger = [];
      List<Map<String, dynamic>> lots = [];
      List<Map<String, dynamic>> history = [];
      Map<String, dynamic> paid = const {};
      if (_centerId != null) {
        final ledgerResponse = await dio.get('/center-budget/ledger', queryParameters: {
          'center_id': _centerId,
          if (_reviewStatus.isNotEmpty) 'review_status': _reviewStatus,
        });
        ledger = (((ledgerResponse.data as Map)['data'] as Map)['entries'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
        final interestResponse = await dio.get('/center-budget/interest', queryParameters: {'center_id': _centerId});
        lots = (((interestResponse.data as Map)['data'] as Map)['lots'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
        history = (((interestResponse.data as Map)['data'] as Map)['history'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
        final paidResponse = await dio.get('/center-budget/paid-expenses', queryParameters: {'center_id': _centerId});
        paid = Map<String, dynamic>.from((paidResponse.data as Map)['data'] as Map? ?? const {});
      }
      if (!mounted) return;
      setState(() {
        _dashboard = data;
        _requests = _maps((requests.data as Map)['data']);
        _incomes = _maps((incomes.data as Map)['data']);
        _withdrawals = _maps((withdrawals.data as Map)['data']);
        _ledger = ledger;
        _lots = lots;
        _history = history;
        _paid = paid;
        _loading = false;
      });
      if (!_openedCredit && widget.creditId != null) {
        _openedCredit = true;
        await _openCreditDetails(widget.creditId!);
      }
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = error.toString();
        _loading = false;
      });
    }
  }

  List<Map<String, dynamic>> _maps(dynamic value) {
    return (value as List? ?? const []).whereType<Map>().map((row) => Map<String, dynamic>.from(row)).toList();
  }

  Future<void> _post(String path, Map<String, dynamic> body) async {
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      await dio.post(path, data: body);
      _amount.clear();
      _reason.clear();
      _utr.clear();
      await _load();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _previewReturn({VoidCallback? refresh}) async {
    if (_centerId == null || _amount.text.trim().isEmpty) return;
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final response = await dio.get('/center-budget/returns/preview', queryParameters: {
        'center_id': _centerId,
        'amount': _amount.text,
        'return_date': _returnDate.text.trim().isEmpty ? DateTime.now().toIso8601String().substring(0, 10) : _returnDate.text.trim(),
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

  Future<void> _downloadPdf(String path, String filename, {Map<String, dynamic>? query}) async {
    if (_centerId == null) return;
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final response = await dio.get<List<int>>(
        path,
        queryParameters: {'center_id': _centerId, ...?query},
        options: Options(responseType: ResponseType.bytes),
      );
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/$filename');
      await file.writeAsBytes(Uint8List.fromList(response.data ?? const <int>[]), flush: true);
      await OpenFilex.open(file.path);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  void _showDetail(String title, List<Widget> children) {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(title),
        content: SizedBox(width: 420, child: SingleChildScrollView(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: children))),
        actions: [TextButton(onPressed: () => Navigator.pop(context), child: const Text('Close'))],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final summary = Map<String, dynamic>.from(_dashboard['summary'] as Map? ?? const {});
    final actions = Map<String, dynamic>.from(_dashboard['actions'] as Map? ?? const {});
    final centers = (_dashboard['centers'] as List? ?? const []).whereType<Map>().toList();
    final available = summary['actual_available_budget'] ?? summary['available_budget'];
    final balance = summary['balance_outstanding'] ?? summary['outstanding_company_principal'];

    return PgPageScaffold(
      auth: widget.auth,
      title: 'Center Budget & Fund Management',
      showBack: true,
      body: _loading
          ? const Center(child: CircularProgressIndicator())
          : _error != null
              ? Center(child: Text(_error!))
              : RefreshIndicator(
                  onRefresh: _load,
                  child: ListView(
                    padding: const EdgeInsets.all(16),
                    children: [
                      if (centers.length > 1)
                        DropdownButton<int>(
                          value: _centerId,
                          hint: const Text('Select center'),
                          items: [
                            for (final center in centers)
                              DropdownMenuItem(
                                value: (center['id'] as num).toInt(),
                                child: Text('${center['name']}'),
                              ),
                          ],
                          onChanged: (value) {
                            setState(() => _centerId = value);
                            _load();
                          },
                        ),
                      Wrap(
                        spacing: 8,
                        children: [
                          for (final item in const [
                            ['overview', 'Overview'],
                            ['ledger', 'Ledger'],
                          ])
                            ChoiceChip(
                              label: Text(item[1]),
                              selected: _section == item[0],
                              onSelected: (_) => setState(() => _section = item[0]),
                            ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      if (_section == 'overview') ...[
                        if (summary['activated'] != true)
                          const Padding(
                            padding: EdgeInsets.only(bottom: 8),
                            child: Text('Opening balances are unverified. Opening amounts stay excluded until verification and activation.'),
                          ),
                        _card('Available Budget', available, highlight: true, onTap: () => _showDetail('Available Budget', [
                              Text('Verified Opening Budget ₹${summary['activated'] == true ? (summary['opening_available_budget'] ?? '0.00') : '0.00'}'),
                              Text('Fund Received ₹${summary['total_company_fund_credited'] ?? '0.00'}'),
                              Text('Income Received ₹${summary['total_income_received'] ?? '0.00'}'),
                              Text('Paid Expenses ₹${summary['total_paid_expenses'] ?? '0.00'}'),
                              Text('Interest Paid ₹${summary['interest_paid'] ?? '0.00'}'),
                              Text('Principal Returned ₹${summary['principal_returned'] ?? '0.00'}'),
                              Text('Authorized Adjustments ₹${summary['authorized_adjustments'] ?? '0.00'}'),
                              Text('Available Budget ₹${available ?? '0.00'}'),
                            ])),
                        _card('Balance Outstanding', balance, navy: true, onTap: () => _showDetail('Balance Outstanding', [
                              Text('Fund Received ₹${summary['total_company_fund_credited'] ?? '0.00'}'),
                              Text('Fund Returned (Principal) ₹${summary['principal_returned'] ?? '0.00'}'),
                              Text('Principal Outstanding ₹${summary['outstanding_company_principal'] ?? '0.00'}'),
                              Text('Current Interest Rate ${summary['monthly_rate'] ?? '—'}%'),
                              Text('Monthly Interest Amount ₹${summary['current_monthly_interest'] ?? '0.00'}'),
                              Text('Interest Outstanding ₹${summary['outstanding_accrued_interest'] ?? '0.00'}'),
                              Text('Balance Outstanding ₹${balance ?? '0.00'}'),
                              TextButton(
                                onPressed: () {
                                  Navigator.pop(context);
                                  _showDetail('Fund-wise Details', [
                                    ..._lots.map((row) => Text('${row['original_credit_date']} · Original ₹${row['original_amount']} · Returned ₹${row['principal_returned']} · Principal ₹${row['principal_outstanding']} · Accrued ₹${row['interest_accrued']} · Paid ₹${row['interest_paid']} · Interest ₹${row['interest_outstanding']} · Through ${row['interest_calculated_through']} · Next ${row['next_interest_calculation_date'] ?? '—'} · ${row['status']}')),
                                  ]);
                                },
                                child: const Text('View Fund-wise Details'),
                              ),
                              if (actions['withdraw_budget'] == true || actions['execute_withdrawal'] == true)
                                TextButton(
                                  onPressed: () {
                                    Navigator.pop(context);
                                    _returnDialog(actions);
                                  },
                                  child: const Text('Return Fund'),
                                ),
                            ])),
                        _card('Income Received', summary['total_income_received'], onTap: () => _showDetail('Income Received', [
                              Text('Total Income ₹${summary['total_income_received'] ?? '0.00'}'),
                              ..._incomes.map((row) => Text('${row['income_date'] ?? ''} · ${row['category'] ?? row['source'] ?? ''} · ₹${row['amount']}')),
                              TextButton(onPressed: () => _downloadPdf('/center-budget/ledger.pdf', 'center-budget-income.pdf', query: {'transaction_type': 'income_credit'}), child: const Text('Export PDF')),
                            ])),
                        _card('Paid Expenses', summary['total_paid_expenses'], onTap: () => _showDetail('Paid Expenses', [
                              Text('Total ₹${_paid['total_paid_expenses'] ?? summary['total_paid_expenses'] ?? '0.00'}'),
                              Text('Asset ₹${_paid['asset_expenses'] ?? '0.00'}'),
                              Text('Operating ₹${_paid['operating_expenses'] ?? '0.00'}'),
                              ..._maps(_paid['entries']).map((row) => Text('${row['date']} · ${row['reference']} · ₹${row['amount']}')),
                              TextButton(onPressed: () => _downloadPdf('/center-budget/ledger.pdf', 'center-budget-expenses.pdf', query: {'transaction_type': 'expense_payment'}), child: const Text('Export PDF')),
                            ])),
                        _card('Total Interest', summary['total_accrued_interest'], onTap: () => _showDetail('Total Interest', [
                              Text('Principal Outstanding ₹${summary['outstanding_company_principal'] ?? '0.00'}'),
                              Text('Rate ${summary['monthly_rate'] ?? '—'}%'),
                              Text('Monthly Interest ₹${summary['current_monthly_interest'] ?? '0.00'}'),
                              Text('Accrued ₹${summary['total_accrued_interest'] ?? '0.00'}'),
                              Text('Paid ₹${summary['interest_paid'] ?? '0.00'}'),
                              Text('Outstanding ₹${summary['outstanding_accrued_interest'] ?? '0.00'}'),
                              ..._lots.map((row) => Text('${row['original_credit_date']} · ${row['reference']} · Accrued ₹${row['interest_accrued']} · Paid ₹${row['interest_paid']} · ${row['status']}')),
                              ..._history.map((row) => Text('${row['date']} · ${row['reference']} · ₹${row['interest_accrued']}')),
                              TextButton(onPressed: () => _downloadPdf('/center-budget/interest.pdf', 'center-budget-interest.pdf'), child: const Text('Export PDF')),
                            ])),
                        if (actions['request_fund'] == true || actions['initiate_fund_raise_request'] == true || actions['credit_approved_fund'] == true || actions['add_income'] == true || actions['execute_withdrawal'] == true || actions['withdraw_budget'] == true)
                          FilledButton(
                            onPressed: () => _openTransaction(actions),
                            child: const Text('+ New Transaction'),
                          ),
                      ],
                      if (_section == 'ledger') ...[
                        Wrap(
                          spacing: 8,
                          children: [
                            TextButton(
                              onPressed: () => _downloadPdf('/center-budget/ledger.pdf', 'center-budget-ledger.pdf'),
                              child: const Text('Export PDF'),
                            ),
                            DropdownButton<String>(
                              value: _reviewStatus,
                              items: const [
                                DropdownMenuItem(value: '', child: Text('All review statuses')),
                                DropdownMenuItem(value: 'pending_review', child: Text('Pending Review')),
                                DropdownMenuItem(value: 'acknowledged', child: Text('Acknowledged')),
                                DropdownMenuItem(value: 'disputed', child: Text('Disputed')),
                              ],
                              onChanged: (value) {
                                setState(() => _reviewStatus = value ?? '');
                                _load();
                              },
                            ),
                          ],
                        ),
                        ..._ledger.map((row) => ListTile(
                              title: Text('${row['date']} · ${row['description'] ?? row['transaction_type']}'),
                              subtitle: Text('${row['reference']} · Dr ${row['debit']}  Cr ${row['credit']}'),
                              trailing: (row['transaction_type'] == 'company_fund_credit' && row['credit_id'] != null)
                                  ? TextButton(
                                      onPressed: () => _openCreditDetails((row['credit_id'] as num).toInt()),
                                      child: Text('${row['review_status_label'] ?? 'Pending Review'}'),
                                    )
                                  : Text('${row['running_balance']}'),
                            )),
                      ],
                    ],
                  ),
                ),
    );
  }

  void _openTransaction(Map<String, dynamic> actions) {
    showModalBottomSheet<void>(
      context: context,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            if (actions['credit_approved_fund'] == true)
              ListTile(title: const Text('Credit Fund'), onTap: () { Navigator.pop(context); _creditDialog(); }),
            if (actions['add_income'] == true)
              ListTile(title: const Text('Add Income'), onTap: () { Navigator.pop(context); _incomeDialog(); }),
            if (actions['withdraw_budget'] == true || actions['execute_withdrawal'] == true)
              ListTile(title: const Text('Return Fund'), onTap: () { Navigator.pop(context); _returnDialog(actions); }),
          ],
        ),
      ),
    );
  }

  void _requestDialog() {
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Fund Raise Request'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Amount')),
          TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
        ]),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
          FilledButton(
            onPressed: () {
              Navigator.pop(context);
              _post('/center-budget/requests', {
                'center_id': _centerId,
                'amount': _amount.text,
                'remarks': _reason.text,
                'reason': _reason.text,
              });
            },
            child: const Text('Submit'),
          ),
        ],
      ),
    );
  }

  Future<void> _openCreditDetails(int creditId) async {
    try {
      final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
      final response = await dio.get('/center-budget/credits/$creditId');
      final detail = Map<String, dynamic>.from((response.data as Map)['data'] as Map);
      if (!mounted) return;
      final actions = Map<String, dynamic>.from(_dashboard['actions'] as Map? ?? const {});
      final role = widget.auth.userRole;
      final already = role.isDirector
          ? (detail['director_response'] is Map && detail['director_response']['response'] != 'pending')
          : role.isCenterCoordinator
              ? (detail['coordinator_response'] is Map && detail['coordinator_response']['response'] != 'pending')
              : true;
      await showDialog<void>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Fund Credit Details'),
          content: SingleChildScrollView(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, mainAxisSize: MainAxisSize.min, children: [
              Text('Center ${detail['center_name'] ?? '—'}'),
              Text('Fund Amount ₹${detail['amount'] ?? '0.00'}'),
              Text('Actual Credit Date ${detail['actual_credit_date'] ?? detail['credited_on'] ?? '—'}'),
              Text('System Entry Date ${detail['system_entry_date'] ?? '—'}'),
              Text('Credited By ${detail['credited_by'] ?? '—'}'),
              Text('Interest Rate ${detail['monthly_rate'] ?? '—'}%'),
              Text('Monthly Interest Amount ₹${detail['monthly_interest_amount'] ?? '0.00'}'),
              Text('Payment Mode ${detail['payment_mode'] ?? '—'}'),
              Text('Transaction Reference ${detail['utr_display'] ?? detail['reference'] ?? '—'}'),
              Text('Remarks ${detail['remarks'] ?? '—'}'),
              Text('Review Status ${detail['review_status_label'] ?? 'Pending Review'}'),
              Text('Director Response ${detail['director_response'] is Map ? (detail['director_response']['response_label'] ?? 'Pending') : 'Pending'}'),
              Text('Coordinator Response ${detail['coordinator_response'] is Map ? (detail['coordinator_response']['response_label'] ?? 'Pending') : 'Pending'}'),
              if (detail['director_response'] is Map && (detail['director_response']['reason'] ?? '') != '')
                Text('Disagreement Reason ${detail['director_response']['reason']}'),
              if (detail['coordinator_response'] is Map && (detail['coordinator_response']['reason'] ?? '') != '')
                Text('Disagreement Reason ${detail['coordinator_response']['reason']}'),
              ..._maps(detail['acknowledgement_history']).map((event) => Text('${event['responded_at']} · ${event['responder_name']} · ${event['response_label']}${event['reason'] != null ? ' · ${event['reason']}' : ''}')),
              if (actions['acknowledge_fund_credit'] == true && !already)
                TextField(controller: _disagreeReason, decoration: const InputDecoration(labelText: 'Disagreement Reason')),
            ]),
          ),
          actions: [
            if (actions['acknowledge_fund_credit'] == true && !already) ...[
              TextButton(
                onPressed: () {
                  Navigator.pop(context);
                  _post('/center-budget/credits/$creditId/acknowledge', {'response': 'agree'});
                },
                child: const Text('Agree'),
              ),
              TextButton(
                onPressed: () {
                  if (_disagreeReason.text.trim().isEmpty) {
                    ScaffoldMessenger.of(context).showSnackBar(const SnackBar(content: Text('Enter a disagreement reason.')));
                    return;
                  }
                  Navigator.pop(context);
                  _post('/center-budget/credits/$creditId/acknowledge', {
                    'response': 'disagree',
                    'reason': _disagreeReason.text.trim(),
                  });
                },
                child: const Text('Disagree'),
              ),
            ],
            TextButton(onPressed: () => Navigator.pop(context), child: const Text('Close')),
          ],
        ),
      );
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  void _creditDialog() {
    final summary = Map<String, dynamic>.from(_dashboard['summary'] as Map? ?? const {});
    showDialog<void>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Credit Fund'),
        content: Column(mainAxisSize: MainAxisSize.min, children: [
          TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Fund Amount')),
          TextField(controller: _creditDate, decoration: const InputDecoration(labelText: 'Actual Credit Date (YYYY-MM-DD)')),
          Text('System Entry Date ${DateTime.now().toIso8601String().substring(0, 19).replaceFirst('T', ' ')}'),
          Text('Applicable Interest Rate ${summary['monthly_rate'] ?? '—'}%'),
          DropdownButtonFormField<String>(
            value: _paymentMode,
            items: const [
              DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
              DropdownMenuItem(value: 'cash', child: Text('Cash')),
            ],
            onChanged: (value) => setState(() { _paymentMode = value ?? 'bank_transfer'; _utr.clear(); }),
          ),
          if (_paymentMode != 'cash') TextField(controller: _utr, decoration: const InputDecoration(labelText: 'Bank Transaction Reference')),
          TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
        ]),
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
            value: _paymentMode,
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

  void _returnDialog(Map<String, dynamic> actions) {
    final summary = Map<String, dynamic>.from(_dashboard['summary'] as Map? ?? const {});
    showDialog<void>(
      context: context,
      builder: (context) => StatefulBuilder(
        builder: (context, setDialogState) => AlertDialog(
        title: const Text('Return Fund'),
        content: SingleChildScrollView(
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            Text('Available Budget ₹${summary['actual_available_budget'] ?? summary['available_budget'] ?? '0.00'}'),
            Text('Principal Outstanding ₹${summary['outstanding_company_principal'] ?? '0.00'}'),
            Text('Interest Outstanding ₹${summary['outstanding_accrued_interest'] ?? '0.00'}'),
            Text('Balance Outstanding ₹${summary['balance_outstanding'] ?? '0.00'}'),
            TextField(controller: _returnDate, decoration: const InputDecoration(labelText: 'Return Date'), onChanged: (_) => _previewReturn(refresh: () => setDialogState(() {}))),
            TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Total Return Amount'), onChanged: (_) => _previewReturn(refresh: () => setDialogState(() {}))),
            if (actions['execute_withdrawal'] == true) ...[
              DropdownButtonFormField<String>(
                value: _paymentMode,
                items: const [
                  DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                  DropdownMenuItem(value: 'cash', child: Text('Cash')),
                ],
                onChanged: (value) => setDialogState(() { _paymentMode = value ?? 'bank_transfer'; _utr.clear(); }),
              ),
              if (_paymentMode != 'cash') TextField(controller: _utr, decoration: const InputDecoration(labelText: 'UTR Number')),
            ],
            TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
            if (_preview['error'] != null) Text('${_preview['error']}'),
            if (_preview['interest_payment'] != null) ...[
              Text('Interest Payment ₹${_preview['interest_payment']}'),
              Text('Principal Return ₹${_preview['principal_return']}'),
              Text('Available After ₹${_preview['available_budget_after']}'),
              Text('Principal After ₹${_preview['principal_outstanding_after']}'),
              Text('Interest After ₹${_preview['interest_outstanding_after']}'),
              Text('Balance After ₹${_preview['balance_outstanding_after']}'),
              Text('New Monthly Interest ₹${_preview['monthly_interest_after']}'),
              Text('Next Interest Date ${_preview['next_interest_calculation_date'] ?? '—'}'),
              ..._maps(_preview['fifo']).map((lot) => Text('${lot['original_credit_date']} · ${lot['reference']} · Return ₹${lot['principal_return']} · Remaining ₹${lot['principal_outstanding_after']}')),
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
                  'amount': _amount.text,
                  'withdrawn_on': _returnDate.text.trim().isEmpty ? DateTime.now().toIso8601String().substring(0, 10) : _returnDate.text.trim(),
                  'payment_mode': _paymentMode,
                  if (_paymentMode != 'cash') 'utr': _utr.text,
                  'remarks': _reason.text,
                  'idempotency_key': DateTime.now().microsecondsSinceEpoch.toString(),
                });
              } else {
                _post('/center-budget/withdrawals', {
                  'center_id': _centerId,
                  'amount': _amount.text,
                  'reason': _reason.text.isEmpty ? 'Fund return' : _reason.text,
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

  Widget _card(String label, Object? value, {bool highlight = false, bool navy = false, VoidCallback? onTap}) {
    return Card(
      color: highlight ? const Color(0xFFD1FAE5) : (navy ? const Color(0xFF0F2744) : null),
      child: ListTile(
        onTap: onTap,
        title: Text(label, style: TextStyle(color: navy ? Colors.white : null)),
        trailing: Text('₹${value ?? '0.00'}', style: TextStyle(fontWeight: FontWeight.w700, color: navy ? Colors.white : null)),
      ),
    );
  }
}
