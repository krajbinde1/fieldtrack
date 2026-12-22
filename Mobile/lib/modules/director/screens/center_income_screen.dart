import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class CenterIncomeScreen extends StatefulWidget {
  const CenterIncomeScreen({
    super.key,
    required this.auth,
    required this.centerId,
  });

  final AuthController auth;
  final int centerId;

  @override
  State<CenterIncomeScreen> createState() => _CenterIncomeScreenState();
}

class _CenterIncomeScreenState extends State<CenterIncomeScreen> {
  final _amount = TextEditingController();
  final _category = TextEditingController();
  final _reference = TextEditingController();
  final _description = TextEditingController();
  DateTime _date = DateTime.now();
  bool _saving = false;
  late Future<List<Map<String, dynamic>>> _listFuture;

  @override
  void initState() {
    super.initState();
    _listFuture = _loadList();
  }

  Future<List<Map<String, dynamic>>> _loadList() async {
    final dio = ApiClient(
      SessionStore(),
      onUnauthorized: widget.auth.sessionExpired,
    ).dio;
    final response = await dio.get(
      '/director/centers/${widget.centerId}/incomes',
    );
    final rows = (response.data as Map)['data'];
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
  }

  Future<void> _save() async {
    final amount = double.tryParse(_amount.text.trim());
    if (amount == null || amount <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Enter a valid amount')),
      );
      return;
    }
    if (_category.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Category is required')),
      );
      return;
    }
    setState(() => _saving = true);
    try {
      final dio = ApiClient(
        SessionStore(),
        onUnauthorized: widget.auth.sessionExpired,
      ).dio;
      await dio.post(
        '/director/centers/${widget.centerId}/incomes',
        data: {
          'amount': amount,
          'income_date': DateFormat('yyyy-MM-dd').format(_date),
          'category': _category.text.trim(),
          'reference': _reference.text.trim().isEmpty
              ? null
              : _reference.text.trim(),
          'description': _description.text.trim().isEmpty
              ? null
              : _description.text.trim(),
          'status': 'verified',
        },
      );
      _amount.clear();
      _reference.clear();
      _description.clear();
      setState(() => _listFuture = _loadList());
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Income saved')),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Could not save: $error')),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  void dispose() {
    _amount.dispose();
    _category.dispose();
    _reference.dispose();
    _description.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Center income',
      showBack: true,
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          TextField(
            controller: _amount,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Amount'),
          ),
          const SizedBox(height: 12),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Income date'),
            subtitle: Text(DateFormat('d MMM yyyy').format(_date)),
            trailing: const Icon(Icons.calendar_month_outlined),
            onTap: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: _date,
                firstDate: DateTime(2020),
                lastDate: DateTime.now().add(const Duration(days: 365)),
              );
              if (picked != null) setState(() => _date = picked);
            },
          ),
          TextField(
            controller: _category,
            decoration: const InputDecoration(labelText: 'Category'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _reference,
            decoration: const InputDecoration(labelText: 'Reference (optional)'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _description,
            decoration: const InputDecoration(labelText: 'Description'),
            maxLines: 2,
          ),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _saving ? null : _save,
            child: _saving
                ? const SizedBox(
                    width: 22,
                    height: 22,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Text('Save verified income'),
          ),
          const SizedBox(height: 24),
          Text(
            'Recent entries',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          const SizedBox(height: 8),
          FutureBuilder<List<Map<String, dynamic>>>(
            future: _listFuture,
            builder: (context, snapshot) {
              final rows = snapshot.data ?? const [];
              if (rows.isEmpty) {
                return const Text('No income recorded yet.');
              }
              return Column(
                children: [
                  for (final row in rows)
                    ListTile(
                      title: Text('${row['category']}'),
                      subtitle: Text('${row['income_date']} · ${row['status']}'),
                      trailing: Text('₹${row['amount']}'),
                    ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }
}