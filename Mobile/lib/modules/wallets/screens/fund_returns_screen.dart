import 'package:flutter/material.dart';

import '../../../core/design/app_colors.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/wallet_api.dart';
import '../wallet_money.dart';

class FundReturnsScreen extends StatefulWidget {
  const FundReturnsScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<FundReturnsScreen> createState() => _FundReturnsScreenState();
}

class _FundReturnsScreenState extends State<FundReturnsScreen> {
  late Future<List<Map<String, dynamic>>> _future;

  @override
  void initState() {
    super.initState();
    _future = _load();
  }

  Future<List<Map<String, dynamic>>> _load() async {
    return (await WalletApi.create()).returns();
  }

  Future<void> _reload() async {
    final next = _load();
    setState(() => _future = next);
    await next;
  }

  Future<void> _confirm(int id) async {
    try {
      await (await WalletApi.create()).confirmReturn(id);
      await _reload();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  Future<void> _reject(int id) async {
    final remarks = TextEditingController();
    final accepted = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Reject fund return'),
        content: TextField(controller: remarks, decoration: const InputDecoration(labelText: 'Reason')),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Reject')),
        ],
      ),
    );
    if (accepted != true || remarks.text.trim().isEmpty) return;
    try {
      await (await WalletApi.create()).rejectReturn(id, remarks.text.trim());
      await _reload();
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text('$error')));
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!widget.auth.userRole.isAdmin) {
      return const Scaffold(body: Center(child: Text('Only Finance can confirm fund returns.')));
    }
    return Scaffold(
      appBar: AppBar(title: const Text('Fund Returns')),
      body: FutureBuilder<List<Map<String, dynamic>>>(
        future: _future,
        builder: (context, snapshot) {
          if (snapshot.connectionState != ConnectionState.done) {
            return const Center(child: CircularProgressIndicator(color: AppColors.primary));
          }
          if (snapshot.hasError) {
            return Center(child: Text('${snapshot.error}'));
          }
          final rows = snapshot.data ?? const [];
          if (rows.isEmpty) return const Center(child: Text('No fund returns have been submitted.'));
          return RefreshIndicator(
            onRefresh: _reload,
            child: ListView.builder(
              physics: const AlwaysScrollableScrollPhysics(),
              itemCount: rows.length,
              itemBuilder: (context, index) {
                final row = rows[index];
                final pending = row['status'] == 'pending';
                final id = int.tryParse('${row['id']}') ?? 0;
                return Card(
                  margin: const EdgeInsets.fromLTRB(16, 12, 16, 0),
                  child: ListTile(
                    title: Text('${row['center_name'] ?? 'Center'} · ${formatInr(row['amount'])}'),
                    subtitle: Text('${row['status'] ?? ''} · ${row['return_date'] ?? ''}\n${row['requested_by'] ?? ''}'),
                    isThreeLine: true,
                    trailing: pending
                        ? Column(
                            children: [
                              TextButton(onPressed: () => _confirm(id), child: const Text('Confirm')),
                              TextButton(onPressed: () => _reject(id), child: const Text('Reject')),
                            ],
                          )
                        : null,
                  ),
                );
              },
            ),
          );
        },
      ),
    );
  }
}
