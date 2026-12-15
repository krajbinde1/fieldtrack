import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:uuid/uuid.dart';

import '../../../core/design/app_colors.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/wallet_api.dart';
import '../wallet_money.dart';

class AddFundsScreen extends StatefulWidget {
  const AddFundsScreen({super.key, required this.auth, this.centerId});

  final AuthController auth;
  final int? centerId;

  @override
  State<AddFundsScreen> createState() => _AddFundsScreenState();
}

class _AddFundsScreenState extends State<AddFundsScreen> {
  final _amount = TextEditingController();
  final _reference = TextEditingController();
  final _remarks = TextEditingController();
  final _idempotencyKey = const Uuid().v4();
  List<Map<String, dynamic>> _wallets = const [];
  int? _centerId;
  String _mode = 'bank_transfer';
  DateTime _date = DateTime.now();
  String? _attachment;
  String? _error;
  bool _loading = true;
  bool _saving = false;
  Map<String, dynamic>? _selected;

  @override
  void initState() {
    super.initState();
    _centerId = widget.centerId;
    _load();
  }

  @override
  void dispose() {
    _amount.dispose();
    _reference.dispose();
    _remarks.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    try {
      final result = await (await WalletApi.create()).list();
      if (!mounted) return;
      setState(() {
        _wallets = result.wallets;
        _loading = false;
        _selected = _match(_centerId);
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = '$error';
      });
    }
  }

  Map<String, dynamic>? _match(int? id) {
    for (final row in _wallets) {
      if (int.tryParse('${row['center_id']}') == id) return row;
    }
    return null;
  }

  Future<void> _save() async {
    final centerId = _centerId;
    if (centerId == null) {
      setState(() => _error = 'Select a center.');
      return;
    }
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await (await WalletApi.create()).addFunds(
        centerId: centerId,
        amount: _amount.text.trim(),
        paymentDate: _date.toIso8601String().substring(0, 10),
        paymentMode: _mode,
        idempotencyKey: _idempotencyKey,
        paymentReference: _reference.text.trim(),
        remarks: _remarks.text.trim(),
        attachmentPath: _attachment,
      );
      if (!mounted) return;
      context.pop();
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _saving = false;
        _error = '$error';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.auth.userRole.isAdmin) {
      return const Scaffold(body: Center(child: Text('Only Finance can add funds to a center wallet.')));
    }
    return Scaffold(
      appBar: AppBar(title: const Text('Add Funds')),
      body: _loading
          ? const Center(child: CircularProgressIndicator(color: AppColors.primary))
          : ListView(
              padding: const EdgeInsets.all(16),
              children: [
                DropdownButtonFormField<int>(
                  key: ValueKey(_centerId),
                  initialValue: _wallets.any((row) => int.tryParse('${row['center_id']}') == _centerId) ? _centerId : null,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Center'),
                  items: [
                    for (final row in _wallets)
                      DropdownMenuItem(
                        value: int.tryParse('${row['center_id']}'),
                        child: Text('${row['project_name'] ?? ''} · ${row['center_name'] ?? 'Center'}'),
                      ),
                  ],
                  onChanged: (value) => setState(() {
                    _centerId = value;
                    _selected = _match(value);
                  }),
                ),
                const SizedBox(height: 12),
                InputDecorator(
                  decoration: const InputDecoration(labelText: 'Center Manager'),
                  child: Text('${_selected?['center_manager_name'] ?? '—'}'),
                ),
                const SizedBox(height: 12),
                InputDecorator(
                  decoration: const InputDecoration(labelText: 'Current wallet balance'),
                  child: Text(formatInr(_selected?['current_balance'])),
                ),
                const SizedBox(height: 12),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  title: const Text('Payment date'),
                  subtitle: Text(_date.toIso8601String().substring(0, 10)),
                  trailing: const Icon(Icons.calendar_today_outlined),
                  onTap: () async {
                    final picked = await showDatePicker(
                      context: context,
                      firstDate: DateTime(2020),
                      lastDate: DateTime.now(),
                      initialDate: _date,
                    );
                    if (picked != null) setState(() => _date = picked);
                  },
                ),
                TextField(controller: _amount, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Payment amount')),
                const SizedBox(height: 12),
                DropdownButtonFormField<String>(
                  initialValue: _mode,
                  decoration: const InputDecoration(labelText: 'Payment mode'),
                  items: const [
                    DropdownMenuItem(value: 'cash', child: Text('Cash')),
                    DropdownMenuItem(value: 'bank_transfer', child: Text('Bank Transfer')),
                    DropdownMenuItem(value: 'upi', child: Text('UPI')),
                    DropdownMenuItem(value: 'cheque', child: Text('Cheque')),
                    DropdownMenuItem(value: 'other', child: Text('Other')),
                  ],
                  onChanged: (value) => setState(() => _mode = value ?? 'bank_transfer'),
                ),
                TextField(controller: _reference, decoration: const InputDecoration(labelText: 'Transaction reference / UTR')),
                TextField(controller: _remarks, decoration: const InputDecoration(labelText: 'Remarks')),
                const SizedBox(height: 12),
                OutlinedButton.icon(
                  onPressed: () async {
                    final files = await FilePicker.pickFiles(
                      type: FileType.custom,
                      allowedExtensions: const ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
                    );
                    if (files.isEmpty) return;
                    final path = files.first.path;
                    if (path != null) setState(() => _attachment = path);
                  },
                  icon: const Icon(Icons.attach_file),
                  label: Text(_attachment == null ? 'Payment receipt' : _attachment!.split(RegExp(r'[\\/]')).last),
                ),
                if (_error != null) ...[
                  const SizedBox(height: 12),
                  Text(_error!, style: const TextStyle(color: AppColors.error)),
                ],
                const SizedBox(height: 16),
                FilledButton(
                  onPressed: _saving ? null : _save,
                  child: Text(_saving ? 'Saving…' : 'Confirm funds received'),
                ),
              ],
            ),
    );
  }
}
