import 'package:flutter/material.dart';

import '../../../core/design/app_spacing.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

class PayrollReportsScreen extends StatefulWidget {
  const PayrollReportsScreen({super.key});

  @override
  State<PayrollReportsScreen> createState() => _PayrollReportsScreenState();
}

class _PayrollReportsScreenState extends State<PayrollReportsScreen> {
  Map<String, dynamic> _summary = {};
  bool _loading = true;
  String? _error;
  late int _month;
  late int _year;
  int? _centerId;

  @override
  void initState() {
    super.initState();
    final now = DateTime.now();
    _month = now.month;
    _year = now.year;
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = await PayrollApi.create();
      final summary = await api.dashboard(month: _month, year: _year, centerId: _centerId);
      if (!mounted) return;
      setState(() {
        _summary = summary;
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
      title: 'Payroll Reports',
      showBack: true,
      body: RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          padding: const EdgeInsets.all(AppSpacing.screenPadding),
          children: [
            PayrollPeriodBar(
              month: _month,
              year: _year,
              centers: (_summary['centers'] as List?) ?? const [],
              centerId: _centerId,
              onPeriod: (month, year) {
                _month = month;
                _year = year;
                _load();
              },
              onCenter: (value) {
                _centerId = value;
                _load();
              },
            ),
            const SizedBox(height: AppSpacing.md),
            if (_loading)
              const PgLoadingState(height: 160)
            else if (_error != null)
              PgErrorState(message: _error!, onRetry: _load)
            else
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  PayrollStatTile(label: 'Employees', value: '${_summary['total_employees'] ?? 0}'),
                  PayrollStatTile(label: 'Gross salary', value: payrollMoney(_summary['total_gross_salary'])),
                  PayrollStatTile(label: 'Net payable', value: payrollMoney(_summary['total_net_payable'])),
                  PayrollStatTile(label: 'Missing salary', value: '${_summary['missing_salary_configuration'] ?? 0}'),
                ],
              ),
          ],
        ),
      ),
    );
  }
}
