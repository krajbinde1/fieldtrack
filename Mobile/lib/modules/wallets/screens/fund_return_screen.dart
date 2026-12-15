import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/design/app_colors.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/wallet_api.dart';
import '../wallet_money.dart';

class FundReturnScreen extends StatefulWidget {
  const FundReturnScreen({super.key, required this.auth, required this.centerId});

  final AuthController auth;
  final int centerId;

  @override
  State<FundReturnScreen> createState() => _FundReturnScreenState();
}

class _FundReturnScreenState extends State<FundReturnScreen> {
  final _amount = TextEditingController();
  final _reference = TextEditingController();
  final _remarks = TextEditingController();
  String _mode = 'cash';
  DateTime _date = DateTime.now();
  String? _attachment;
  String? _error;
  bool _saving = false;
  Map<String, dynamic>? _wallet;

  @override
  void initState() {
    super.initState();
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
      final wallet = await (await WalletApi.create()).show(widget.centerId);
      if (mounted) setState(() => _wallet = wallet);
    } catch (error) {
      if (mounted) setState(() => _error = '$error');
    }
  }

  Future<void> _save() async {
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await (await WalletApi.create()).requestReturn(
        centerId: widget.centerId,
        amount: _amount.text.trim(),
        returnDate: _date.toIso8601String().substring(0, 10),
        paymentMode: _mode,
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
    return Scaffold(
      appBar: AppBar(title: const Text('Return Funds')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text('${_wallet?['center_name'] ?? 'Center'}', style: const TextStyle(fontWeight: FontWeight.w800)),
          const SizedBox(height: 4),
          Text('Available after pending expenses: ${formatInr(_wallet?['available_balance'])}'),
          const SizedBox(height: 12),
          TextField(controller: _amount, keyboardType: const TextInputType.numberWithOptions(decimal: true), decoration: const InputDecoration(labelText: 'Return amount')),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Return date'),
            subtitle: Text(_date.toIso8601String().substring(0, 10)),
            onTap: () async {
              final picked = await showDatePicker(context: context, firstDate: DateTime(2020), lastDate: DateTime.now(), initialDate: _date);
              if (picked != null) setState(() => _date = picked);
            },
          ),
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
            onChanged: (value) => setState(() => _mode = value ?? 'cash'),
          ),
          TextField(controller: _reference, decoration: const InputDecoration(labelText: 'Transaction reference')),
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
            label: Text(_attachment == null ? 'Attachment' : _attachment!.split(RegExp(r'[\\/]')).last),
          ),
          if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: AppColors.error))),
          const SizedBox(height: 16),
          FilledButton(onPressed: _saving ? null : _save, child: Text(_saving ? 'Submitting…' : 'Submit fund return')),
        ],
      ),
    );
  }
}
