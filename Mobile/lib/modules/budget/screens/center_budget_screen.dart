import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class CenterBudgetScreen extends StatefulWidget {
  const CenterBudgetScreen({super.key, required this.auth, this.centerId});

  final AuthController auth;
  final int? centerId;

  @override
  State<CenterBudgetScreen> createState() => _CenterBudgetScreenState();
}

class _CenterBudgetScreenState extends State<CenterBudgetScreen> {
  Map<String, dynamic> _dashboard = const {};
  List<Map<String, dynamic>> _requests = [];
  List<Map<String, dynamic>> _credits = [];
  List<Map<String, dynamic>> _withdrawals = [];
  List<Map<String, dynamic>> _ledger = [];
  List<Map<String, dynamic>> _interestRows = [];
  List<Map<String, dynamic>> _reportRows = [];
  String _section = 'dashboard';
  String? _error;
  bool _loading = true;
  int? _centerId;
  final _amount = TextEditingController();
  final _reason = TextEditingController();
  final _utr = TextEditingController();
  final _source = TextEditingController();
  int? _requestId;
  int? _withdrawalId;
  String _paymentMode = 'bank_transfer';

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
      final credits = await dio.get('/center-budget/credits', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      final withdrawals = await dio.get('/center-budget/withdrawals', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      List<Map<String, dynamic>> ledger = [];
      List<Map<String, dynamic>> interestRows = [];
      if (_centerId != null) {
        final ledgerResponse = await dio.get('/center-budget/ledger', queryParameters: {'center_id': _centerId});
        ledger = (((ledgerResponse.data as Map)['data'] as Map)['entries'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
        final interestResponse = await dio.get('/center-budget/interest', queryParameters: {'center_id': _centerId});
        interestRows = (((interestResponse.data as Map)['data'] as Map)['principal_ledger'] as List? ?? const [])
            .whereType<Map>()
            .map((row) => Map<String, dynamic>.from(row))
            .toList();
      }
      final reports = await dio.get('/center-budget/reports', queryParameters: {
        if (_centerId != null) 'center_id': _centerId,
      });
      if (!mounted) return;
      setState(() {
        _dashboard = data;
        _requests = _maps((requests.data as Map)['data']);
        _credits = _maps((credits.data as Map)['data']);
        _withdrawals = _maps((withdrawals.data as Map)['data']);
        _ledger = ledger;
        _interestRows = interestRows;
        _reportRows = _maps(((reports.data as Map)['data'] as Map?)?['rows']);
        _loading = false;
      });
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

  @override
  Widget build(BuildContext context) {
    final summary = Map<String, dynamic>.from(_dashboard['summary'] as Map? ?? const {});
    final actions = Map<String, dynamic>.from(_dashboard['actions'] as Map? ?? const {});
    final centers = (_dashboard['centers'] as List? ?? const []).whereType<Map>().toList();
    final selected = _requests.cast<Map<String, dynamic>?>().firstWhere(
          (row) => row?['id'] == _requestId,
          orElse: () => null,
        );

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
                            ['dashboard', 'Dashboard'],
                            ['requests', 'Requests'],
                            ['credits', 'Credits'],
                            ['income', 'Income'],
                            ['withdrawals', 'Withdrawal'],
                            ['ledger', 'Ledger'],
                            ['interest', 'Interest'],
                            ['reports', 'Reports'],
                          ])
                            ChoiceChip(
                              label: Text(item[1]),
                              selected: _section == item[0],
                              onSelected: (_) => setState(() => _section = item[0]),
                            ),
                        ],
                      ),
                      const SizedBox(height: 12),
                      if (_section == 'dashboard') ...[
                        _card('Available Budget', summary['available_budget'], highlight: true),
                        _card('Company Fund Credited', summary['total_company_fund_credited']),
                        _card('Income Received', summary['total_income_received']),
                        _card('Paid Expenses', summary['total_paid_expenses']),
                        _card('Reserved Budget', summary['reserved_budget']),
                        _card('Withdrawal to Company', summary['total_withdrawal_to_company']),
                        _card('Outstanding Company Fund', summary['outstanding_company_principal']),
                        _card('Current Monthly Interest', summary['current_monthly_interest']),
                        _card('Accrued Interest', summary['total_accrued_interest']),
                        _card('Pending Fund Requests', summary['pending_fund_raise_requests']),
                        if (actions['request_fund'] == true && actions['initiate_fund_raise_request'] != true) ...[
                          TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Required amount')),
                          TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Reason')),
                          FilledButton(
                            onPressed: () => _post('/center-budget/requests', {
                              'center_id': _centerId,
                              'amount': _amount.text,
                              'reason': _reason.text,
                            }),
                            child: const Text('Request Fund'),
                          ),
                        ],
                        if (actions['initiate_fund_raise_request'] == true) ...[
                          TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Amount')),
                          TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
                          FilledButton(
                            onPressed: () => _post('/center-budget/requests', {
                              'center_id': _centerId,
                              'amount': _amount.text,
                              'remarks': _reason.text,
                              'reason': _reason.text,
                            }),
                            child: const Text('+ Fund Raise Request'),
                          ),
                        ],
                      ],
                      if (_section == 'requests' && actions['initiate_fund_raise_request'] == true) ...[
                        TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Amount')),
                        TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
                        FilledButton(
                          onPressed: () => _post('/center-budget/requests', {
                            'center_id': _centerId,
                            'amount': _amount.text,
                            'remarks': _reason.text,
                            'reason': _reason.text,
                          }),
                          child: const Text('+ Fund Raise Request'),
                        ),
                      ],
                      if (_section == 'requests')
                        ..._requests.map((row) => ListTile(
                              title: Text('${row['reference']} · ${row['status_label']}'),
                              subtitle: Text('Requested ₹${row['requested_amount']} · Approved ₹${row['approved_amount'] ?? '—'} · Credited ₹${row['credited_amount']}'),
                              onTap: () => setState(() => _requestId = (row['id'] as num).toInt()),
                            )),
                      if (_section == 'requests' && _requestId != null) ...[
                        TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Recommended / approved amount')),
                        TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Remarks')),
                        if (actions['review_fund_request'] == true &&
                            (selected?['status'] == 'pending_center_coordinator' || selected?['status'] == 'returned_for_correction')) ...[
                          FilledButton(
                            onPressed: () => _post('/center-budget/requests/$_requestId/coordinator', {
                              'action': 'submit',
                              'recommended_amount': _amount.text.isEmpty ? null : _amount.text,
                              'remarks': _reason.text,
                            }),
                            child: const Text('Approve'),
                          ),
                          TextButton(
                            onPressed: () => _post('/center-budget/requests/$_requestId/coordinator', {
                              'action': 'return',
                              'remarks': _reason.text,
                            }),
                            child: const Text('Return for Correction'),
                          ),
                          TextButton(
                            onPressed: () => _post('/center-budget/requests/$_requestId/coordinator', {
                              'action': 'reject',
                              'remarks': _reason.text,
                            }),
                            child: const Text('Reject'),
                          ),
                        ],
                        if (actions['approve_fund_request'] == true && selected?['status'] == 'pending_director_approval') ...[
                          FilledButton(
                            onPressed: () => _post('/center-budget/requests/$_requestId/director', {
                              'action': 'approve',
                              'approved_amount': _amount.text.isEmpty ? null : _amount.text,
                              'remarks': _reason.text,
                            }),
                            child: const Text('Approve Fund Request'),
                          ),
                          TextButton(
                            onPressed: () => _post('/center-budget/requests/$_requestId/director', {
                              'action': 'reject',
                              'remarks': _reason.text,
                            }),
                            child: const Text('Reject Fund Request'),
                          ),
                        ],
                        if (selected != null)
                          ..._maps(selected['timeline']).map((event) => ListTile(
                                dense: true,
                                title: Text('${event['acted_at']} · ${event['action']}'),
                                subtitle: Text('${event['acted_by'] ?? ''} · ${event['remarks'] ?? ''}'),
                              )),
                      ],
                      if (_section == 'credits')
                        ..._credits.map((row) => ListTile(
                              title: Text('${row['reference']} · ₹${row['amount']}'),
                              subtitle: Text('${row['credited_on']} · ${row['utr_display'] ?? row['utr'] ?? '-'}'),
                            )),
                      if (_section == 'credits' && actions['credit_approved_fund'] == true) ...[
                        const Text('Add Fund', style: TextStyle(fontWeight: FontWeight.w700)),
                        TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Credit amount')),
                        DropdownButtonFormField<String>(
                          value: _paymentMode,
                          decoration: const InputDecoration(labelText: 'Payment Mode'),
                          items: const [
                            DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                            DropdownMenuItem(value: 'neft', child: Text('NEFT')),
                            DropdownMenuItem(value: 'rtgs', child: Text('RTGS')),
                            DropdownMenuItem(value: 'imps', child: Text('IMPS')),
                            DropdownMenuItem(value: 'upi', child: Text('UPI')),
                            DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                            DropdownMenuItem(value: 'cash', child: Text('Cash')),
                          ],
                          onChanged: (value) {
                            setState(() {
                              _paymentMode = value ?? 'bank_transfer';
                              _utr.clear();
                            });
                          },
                        ),
                        if (_paymentMode != 'cash')
                          TextField(
                            controller: _utr,
                            decoration: InputDecoration(labelText: _referenceLabel(_paymentMode)),
                          ),
                        FilledButton(
                          onPressed: () => _post('/center-budget/credits', {
                            'fund_raise_request_id': _requestId,
                            'amount': _amount.text,
                            'credited_on': DateTime.now().toIso8601String().substring(0, 10),
                            'payment_mode': _paymentMode,
                            if (_paymentMode != 'cash') 'utr': _utr.text,
                            'idempotency_key': DateTime.now().microsecondsSinceEpoch.toString(),
                          }),
                          child: const Text('+ Add Fund'),
                        ),
                      ],
                      if (_section == 'income' && actions['add_income'] == true) ...[
                        TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Income amount')),
                        TextField(controller: _source, decoration: const InputDecoration(labelText: 'Income source')),
                        DropdownButtonFormField<String>(
                          value: _paymentMode,
                          decoration: const InputDecoration(labelText: 'Payment Mode'),
                          items: const [
                            DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                            DropdownMenuItem(value: 'neft', child: Text('NEFT')),
                            DropdownMenuItem(value: 'rtgs', child: Text('RTGS')),
                            DropdownMenuItem(value: 'imps', child: Text('IMPS')),
                            DropdownMenuItem(value: 'upi', child: Text('UPI')),
                            DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                            DropdownMenuItem(value: 'cash', child: Text('Cash')),
                          ],
                          onChanged: (value) {
                            setState(() {
                              _paymentMode = value ?? 'bank_transfer';
                              _utr.clear();
                            });
                          },
                        ),
                        if (_paymentMode != 'cash')
                          TextField(
                            controller: _utr,
                            decoration: InputDecoration(labelText: _referenceLabel(_paymentMode)),
                          ),
                        FilledButton(
                          onPressed: () => _post('/center-budget/incomes', {
                            'center_id': _centerId,
                            'amount': _amount.text,
                            'income_date': DateTime.now().toIso8601String().substring(0, 10),
                            'source': _source.text,
                            'payment_mode': _paymentMode,
                            if (_paymentMode != 'cash') 'reference': _utr.text,
                          }),
                          child: const Text('Add Income'),
                        ),
                      ],
                      if (_section == 'withdrawals') ...[
                        ..._withdrawals.map((row) => ListTile(
                              title: Text('${row['reference']} · ${row['status']}'),
                              subtitle: Text('Requested ₹${row['requested_amount']}'),
                              onTap: () => setState(() => _withdrawalId = (row['id'] as num).toInt()),
                            )),
                        if (actions['withdraw_budget'] == true) ...[
                          TextField(controller: _amount, decoration: const InputDecoration(labelText: 'Withdrawal amount')),
                          TextField(controller: _reason, decoration: const InputDecoration(labelText: 'Reason')),
                          FilledButton(
                            onPressed: () => _post('/center-budget/withdrawals', {
                              'center_id': _centerId,
                              'amount': _amount.text,
                              'reason': _reason.text,
                            }),
                            child: const Text('Withdraw Budget to Company'),
                          ),
                        ],
                        if (actions['approve_fund_request'] == true && _withdrawalId != null)
                          FilledButton(
                            onPressed: () => _post('/center-budget/withdrawals/$_withdrawalId/approve', {
                              'action': 'approve',
                              'approved_amount': _amount.text.isEmpty ? null : _amount.text,
                            }),
                            child: const Text('Approve Withdrawal'),
                          ),
                        if (actions['execute_withdrawal'] == true) ...[
                          DropdownButtonFormField<String>(
                            value: _paymentMode,
                            decoration: const InputDecoration(labelText: 'Payment Mode'),
                            items: const [
                              DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                              DropdownMenuItem(value: 'neft', child: Text('NEFT')),
                              DropdownMenuItem(value: 'rtgs', child: Text('RTGS')),
                              DropdownMenuItem(value: 'imps', child: Text('IMPS')),
                              DropdownMenuItem(value: 'upi', child: Text('UPI')),
                              DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                              DropdownMenuItem(value: 'cash', child: Text('Cash')),
                            ],
                            onChanged: (value) {
                              setState(() {
                                _paymentMode = value ?? 'bank_transfer';
                                _utr.clear();
                              });
                            },
                          ),
                          if (_paymentMode != 'cash')
                            TextField(
                              controller: _utr,
                              decoration: InputDecoration(labelText: _referenceLabel(_paymentMode)),
                            ),
                          FilledButton(
                            onPressed: () => _post('/center-budget/withdrawals/execute', {
                              'budget_withdrawal_request_id': _withdrawalId,
                              'amount': _amount.text,
                              'withdrawn_on': DateTime.now().toIso8601String().substring(0, 10),
                              'payment_mode': _paymentMode,
                              if (_paymentMode != 'cash') 'utr': _utr.text,
                            }),
                            child: const Text('Execute Withdrawal'),
                          ),
                        ],
                      ],
                      if (_section == 'ledger')
                        ..._ledger.map((row) => ListTile(
                              title: Text('${row['date']} · ${row['description'] ?? row['transaction_type']}'),
                              subtitle: Text('Dr ${row['debit']}  Cr ${row['credit']}  · ${row['reference']}  · ${row['entered_by'] ?? ''}'),
                              trailing: Text('${row['running_balance']}'),
                            )),
                      if (_section == 'interest') ...[
                        _card('Outstanding Company Fund', summary['outstanding_company_principal']),
                        _card('Current Monthly Interest', summary['current_monthly_interest']),
                        _card('Accrued Interest', summary['total_accrued_interest']),
                        ..._interestRows.map((row) => ListTile(
                              title: Text('${row['transaction_type']} · Outstanding ₹${row['outstanding_principal']}'),
                              subtitle: Text('Credit ₹${row['fund_credit_amount'] ?? '0.00'} · Repayment ₹${row['principal_repayment_amount'] ?? '0.00'}'),
                            )),
                      ],
                      if (_section == 'reports')
                        ..._reportRows.map((row) => ListTile(
                              title: Text('${row['center_name']}'),
                              subtitle: Text(
                                'Closing ₹${row['closing_available_budget']} · Principal ₹${row['outstanding_principal']} · Period interest ₹${row['interest_accrued_period']}',
                              ),
                            )),
                    ],
                  ),
                ),
    );
  }

  String _referenceLabel(String mode) {
    return switch (mode) {
      'upi' => 'Transaction ID',
      'cheque' => 'Cheque Number',
      _ => 'UTR Number',
    };
  }

  Widget _card(String label, Object? value, {bool highlight = false}) {
    return Card(
      color: highlight ? const Color(0xFFD1FAE5) : null,
      child: ListTile(
        title: Text(label),
        trailing: Text(label == 'Pending Fund Requests' ? '${value ?? 0}' : '₹${value ?? '0.00'}', style: const TextStyle(fontWeight: FontWeight.w700)),
      ),
    );
  }
}
