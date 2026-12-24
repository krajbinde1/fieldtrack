import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../../inspection/inspection_theme.dart';

class AssetScanScreen extends StatefulWidget {
  const AssetScanScreen({super.key, required this.auth, this.initialToken});

  final AuthController auth;
  final String? initialToken;

  @override
  State<AssetScanScreen> createState() => _AssetScanScreenState();
}

class _AssetScanScreenState extends State<AssetScanScreen> {
  late final TextEditingController _token;
  Map<String, dynamic>? _asset;
  String? _error;

  @override
  void initState() {
    super.initState();
    _token = TextEditingController(text: widget.initialToken ?? '');
    if ((widget.initialToken ?? '').isNotEmpty) {
      _lookup();
    }
  }

  @override
  void dispose() {
    _token.dispose();
    super.dispose();
  }

  Future<void> _lookup() async {
    setState(() => _error = null);
    final dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    try {
      final response = await dio.get('/assets/scan', queryParameters: {'token': _token.text.trim()});
      setState(() => _asset = Map<String, dynamic>.from((response.data as Map)['data'] as Map));
    } catch (error) {
      setState(() => _error = 'Authenticated and authorised access is required to view this asset.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Scan Asset QR Code',
      showBack: true,
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          children: [
            const Text('Enter or scan the stable Asset QR identifier. Public unauthenticated QR links are not used.', style: TextStyle(color: InspectionTheme.slate, height: 1.4)),
            const SizedBox(height: 12),
            TextField(
              controller: _token,
              decoration: const InputDecoration(labelText: 'Asset QR / Unique Asset ID', border: OutlineInputBorder()),
            ),
            const SizedBox(height: 12),
            FilledButton(onPressed: _lookup, child: const Text('View Asset')),
            if (_error != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text(_error!, style: const TextStyle(color: Color(0xFFA63E3E)))),
            if (_asset != null) ...[
              const SizedBox(height: 16),
              Text('${(_asset!['asset'] as Map?)?['name'] ?? ''}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: InspectionTheme.navy, height: 1.35)),
              Text('Unique Asset ID: ${(_asset!['asset'] as Map?)?['unique_asset_id'] ?? ''}'),
              Text('Centre: ${(_asset!['asset'] as Map?)?['centre'] ?? ''}'),
              Text('Location: ${(_asset!['asset'] as Map?)?['location'] ?? '—'}'),
              Text('Condition: ${(_asset!['asset'] as Map?)?['condition'] ?? ''}'),
              Text('Allocation: ${(_asset!['asset'] as Map?)?['allocation_status'] ?? ''}'),
              if ((_asset!['asset'] as Map?)?['purchase_amount'] != null)
                Text('Purchase: ${(_asset!['asset'] as Map?)?['purchased_on'] ?? '—'} · ₹${(_asset!['asset'] as Map?)?['purchase_amount']} · ${(_asset!['asset'] as Map?)?['supplier'] ?? '—'}'),
              Text('Warranty: ${(_asset!['asset'] as Map?)?['warranty_expires_on'] ?? '—'}'),
              Text('Allocation details: ${((_asset!['history'] as Map?)?['allocations'] as List?)?.length ?? 0}'),
              Text('Repair history: ${((_asset!['history'] as Map?)?['repairs'] as List?)?.length ?? 0}'),
              Text('Transfer history: ${((_asset!['history'] as Map?)?['transfers'] as List?)?.length ?? 0}'),
            ],
          ],
        ),
      ),
    );
  }
}
