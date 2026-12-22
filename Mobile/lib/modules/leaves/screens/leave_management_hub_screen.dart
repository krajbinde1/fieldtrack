import 'package:flutter/material.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/leave_api.dart';
import 'supervisor_leave_list_screen.dart';

class LeaveManagementHubScreen extends StatefulWidget {
  const LeaveManagementHubScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<LeaveManagementHubScreen> createState() =>
      _LeaveManagementHubScreenState();
}

class _LeaveManagementHubScreenState extends State<LeaveManagementHubScreen> {
  late Future<Map<String, int>> _summaryFuture;
  String _tab = 'all';

  @override
  void initState() {
    super.initState();
    _summaryFuture = _loadSummary();
  }

  String get _apiPrefix {
    final role = widget.auth.userRole;
    if (role.isProjectHead) return 'project-manager';
    if (role.isCenterManager) return 'manager';
    return 'director';
  }

  Future<Map<String, int>> _loadSummary() async {
    final api = await LeaveApi.create();
    return api.supervisorSummary(_apiPrefix);
  }

  String? get _statusFilter => switch (_tab) {
        'pending' => 'pending',
        'approved' => 'approved',
        'rejected' => 'rejected',
        _ => null,
      };

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Leave Management',
      showBack: true,
      body: Column(
        children: [
          FutureBuilder<Map<String, int>>(
            future: _summaryFuture,
            builder: (context, snapshot) {
              final data = snapshot.data ?? const {};
              return Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 16, 8),
                child: Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    _chip('Total', data['total'] ?? 0),
                    _chip('Pending', data['pending'] ?? 0, selected: _tab == 'pending'),
                    _chip('Approved', data['approved'] ?? 0, selected: _tab == 'approved'),
                    _chip('Rejected', data['rejected'] ?? 0, selected: _tab == 'rejected'),
                    _chip('On leave today', data['on_leave_today'] ?? 0),
                  ],
                ),
              );
            },
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Row(
              children: [
                for (final entry in const [
                  ('all', 'All'),
                  ('pending', 'Pending'),
                  ('approved', 'Approved'),
                  ('rejected', 'Rejected'),
                ])
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: ChoiceChip(
                      label: Text(entry.$2),
                      selected: _tab == entry.$1,
                      onSelected: (_) => setState(() => _tab = entry.$1),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          Expanded(
            child: SupervisorLeaveListScreen(
              key: ValueKey('$_tab-$_apiPrefix'),
              auth: widget.auth,
              apiPrefix: _apiPrefix,
              title: 'Leave requests',
              statusFilter: _statusFilter,
              embedded: true,
            ),
          ),
        ],
      ),
    );
  }

  Widget _chip(String label, int value, {bool selected = false}) {
    return Chip(
      label: Text('$label: $value'),
      backgroundColor: selected ? const Color(0xFFFFF6E5) : null,
    );
  }
}