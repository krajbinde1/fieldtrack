import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

class PayrollHistoryScreen extends StatefulWidget {
  const PayrollHistoryScreen({super.key});

  @override
  State<PayrollHistoryScreen> createState() => _PayrollHistoryScreenState();
}

class _PayrollHistoryScreenState extends State<PayrollHistoryScreen> {
  List<Map<String, dynamic>> _rows = [];
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = await PayrollApi.create();
      final rows = await api.runs();
      if (!mounted) return;
      setState(() {
        _rows = rows;
        _loading = false;
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _error = PayrollApi.errorMessage(error);
        _loading = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Salary History',
      showBack: true,
      body: PayrollAsyncList(
        loading: _loading,
        error: _error,
        rows: _rows,
        emptyMessage: 'No salary sheets have been generated yet.',
        onRefresh: _load,
        itemBuilder: (context, row) => PgCard(
          padding: EdgeInsets.zero,
          child: ListTile(
            title: Text('${row['center_name'] ?? 'Center'} · ${payrollMonthLabel(payrollInt(row['month']).clamp(1, 12), payrollInt(row['year']))}'),
            subtitle: Text('${row['status_label'] ?? row['status'] ?? ''} · Net ${payrollMoney(row['net_payable'] ?? row['totals']?['net_payable'])}'),
            onTap: () => context.push('/payroll/runs/${row['id']}'),
          ),
        ),
      ),
    );
  }
}
