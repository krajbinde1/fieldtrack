import 'package:flutter/material.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../inspection_api.dart';

class InspectionCorrectiveScreen extends StatefulWidget {
  const InspectionCorrectiveScreen({super.key, required this.auth, this.centerId});

  final AuthController auth;
  final int? centerId;

  @override
  State<InspectionCorrectiveScreen> createState() => _InspectionCorrectiveScreenState();
}

class _InspectionCorrectiveScreenState extends State<InspectionCorrectiveScreen> {
  late Future<List<Map<String, dynamic>>> _future;
  final _remarks = TextEditingController();

  @override
  void initState() {
    super.initState();
    _future = InspectionApi(widget.auth).correctiveActions(centerId: widget.centerId);
  }

  @override
  void dispose() {
    _remarks.dispose();
    super.dispose();
  }

  Future<void> _reload() async {
    setState(() => _future = InspectionApi(widget.auth).correctiveActions(centerId: widget.centerId));
    await _future;
  }

  @override
  Widget build(BuildContext context) {
    final role = widget.auth.userRole;
    final canRectify = role.isCenterManager;
    final canReview = role.isDirector || role.isProjectHead || role.isCenterCoordinator;
    return PgPageScaffold(
      title: 'Corrective Actions',
      showBack: true,
      body: SafeArea(
        child: FutureBuilder<List<Map<String, dynamic>>>(
          future: _future,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) return const Center(child: CircularProgressIndicator());
            if (snapshot.hasError) {
              return Center(child: TextButton(onPressed: _reload, child: const Text('Retry')));
            }
            final rows = snapshot.data ?? const [];
            if (rows.isEmpty) return const Center(child: Text('No corrective actions.'));
            return ListView.builder(
              padding: const EdgeInsets.all(16),
              itemCount: rows.length,
              itemBuilder: (context, index) {
                final row = rows[index];
                return Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('${row['observation_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                        Text('${row['corrective_action_mr']}', style: const TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.4)),
                        Text('${row['status']} · ${row['assignee_name'] ?? ''} · ${row['due_date'] ?? ''}'),
                        if (canRectify && row['status'] != 'resolved')
                          TextButton(
                            onPressed: () async {
                              await InspectionApi(widget.auth).rectify(row['id'] as int, _remarks.text.isEmpty ? 'सुधारणा सादर केली.' : _remarks.text);
                              await _reload();
                            },
                            child: const Text('Submit Rectification Evidence'),
                          ),
                        if (canReview && row['status'] != 'resolved')
                          Wrap(spacing: 8, children: [
                            TextButton(
                              onPressed: () async {
                                await InspectionApi(widget.auth).review(row['id'] as int, 'resolved');
                                await _reload();
                              },
                              child: const Text('Resolve'),
                            ),
                            TextButton(
                              onPressed: () async {
                                await InspectionApi(widget.auth).review(row['id'] as int, 'reopened');
                                await _reload();
                              },
                              child: const Text('Reopen'),
                            ),
                          ]),
                      ],
                    ),
                  ),
                );
              },
            );
          },
        ),
      ),
    );
  }
}
