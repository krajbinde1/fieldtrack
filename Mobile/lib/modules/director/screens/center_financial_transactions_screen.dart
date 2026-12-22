import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

final _inr = NumberFormat.currency(locale: 'en_IN', symbol: '₹', decimalDigits: 2);
final _day = DateFormat('d MMM yyyy');

class CenterFinancialTransactionsScreen extends StatefulWidget {
  const CenterFinancialTransactionsScreen({
    super.key,
    required this.auth,
    required this.centerId,
    required this.type,
    this.period = 'financial_year',
    this.from,
    this.to,
    this.title,
    this.apiPrefix = 'director',
  });

  final AuthController auth;
  final int centerId;
  final String type;
  final String period;
  final String? from;
  final String? to;
  final String? title;
  final String apiPrefix;

  @override
  State<CenterFinancialTransactionsScreen> createState() =>
      _CenterFinancialTransactionsScreenState();
}

class _CenterFinancialTransactionsScreenState
    extends State<CenterFinancialTransactionsScreen> {
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    final dio = ApiClient(
      SessionStore(),
      onUnauthorized: widget.auth.sessionExpired,
    ).dio;
    final response = await dio.get(
      '/${widget.apiPrefix}/centers/${widget.centerId}/financial-transactions',
      queryParameters: {
        'type': widget.type,
        'period': widget.period,
        if (widget.from != null) 'from': widget.from,
        if (widget.to != null) 'to': widget.to,
      },
    );
    final body = response.data;
    final rows = body is Map ? body['data'] : null;
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
  }

  String _money(dynamic value) =>
      _inr.format(double.tryParse('$value') ?? 0);

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: widget.title ?? 'Transactions',
      showBack: true,
      body: FutureBuilder<List<Map<String, dynamic>>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          final rows = snapshot.data ?? const [];
          if (rows.isEmpty) {
            return const Center(child: Text('No transactions in this period.'));
          }
          return ListView.separated(
            padding: const EdgeInsets.all(16),
            itemCount: rows.length,
            separatorBuilder: (_, index) => const SizedBox(height: 8),
            itemBuilder: (context, index) {
              final row = rows[index];
              final date = row['date'];
              final parsed = date != null ? DateTime.tryParse('$date') : null;
              final subtitle = [
                if (row['category'] != null) '${row['category']}',
                if (row['claim_number'] != null) '${row['claim_number']}',
                if (row['reference'] != null) '${row['reference']}',
                if (row['description'] != null && '${row['description']}'.isNotEmpty)
                  '${row['description']}',
              ].join(' · ');
              return Card(
                child: ListTile(
                  title: Text(_money(row['amount'])),
                  subtitle: Text(subtitle),
                  trailing: parsed != null ? Text(_day.format(parsed)) : null,
                ),
              );
            },
          );
        },
      ),
    );
  }
}