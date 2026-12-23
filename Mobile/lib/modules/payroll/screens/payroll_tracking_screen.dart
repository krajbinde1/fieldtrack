import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../../core/auth/user_role.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../api/payroll_api.dart';
import '../widgets/payroll_widgets.dart';

const _tabs = [('all', 'All'), ('correction', 'Attendance Corrections'), ('run', 'Salary Sheets'), ('advance', 'Salary Advances')];

/// "My Requests" for the Center Manager and "Approval History" for approvers;
/// every entry shows the audit-backed approval timeline.
class PayrollTrackingScreen extends StatefulWidget {
  const PayrollTrackingScreen({super.key});

  @override
  State<PayrollTrackingScreen> createState() => _PayrollTrackingScreenState();
}

class _PayrollTrackingScreenState extends State<PayrollTrackingScreen> {
  UserRole? _role;

  @override
  void initState() {
    super.initState();
    SessionStore().read().then((session) {
      if (mounted) setState(() => _role = UserRole.fromValue(session?.user.role));
    });
  }

  @override
  Widget build(BuildContext context) {
    return DefaultTabController(
      length: _tabs.length,
      child: PgPageScaffold(
        title: _role?.isCenterManager == true ? 'Approval Tracking' : 'Approval History',
        showBack: true,
        bottom: TabBar(
          isScrollable: true,
          tabAlignment: TabAlignment.start,
          tabs: [for (final tab in _tabs) Tab(text: tab.$2)],
        ),
        body: TabBarView(children: [for (final tab in _tabs) _TrackingList(type: tab.$1)]),
      ),
    );
  }
}

class _TrackingList extends StatefulWidget {
  const _TrackingList({required this.type});
  final String type;

  @override
  State<_TrackingList> createState() => _TrackingListState();
}

class _TrackingListState extends State<_TrackingList> with AutomaticKeepAliveClientMixin {
  List<Map<String, dynamic>> _rows = [];
  bool _loading = true;
  String? _error;

  @override
  bool get wantKeepAlive => true;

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
      final rows = await api.tracking(type: widget.type);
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
    super.build(context);
    return PayrollAsyncList(
      loading: _loading,
      error: _error,
      rows: _rows,
      onRefresh: _load,
      emptyMessage: switch (widget.type) {
        'correction' => 'No attendance correction requests to track.',
        'run' => 'No submitted salary sheets to track.',
        'advance' => 'No salary advance requests to track.',
        _ => 'No payroll requests to track yet.',
      },
      itemBuilder: (context, row) => _TrackingCard(row: row),
    );
  }
}

class _TrackingCard extends StatelessWidget {
  const _TrackingCard({required this.row});
  final Map<String, dynamic> row;

  @override
  Widget build(BuildContext context) {
    final type = '${row['type']}';
    final title = switch (type) {
      'run' => 'Salary sheet · ${row['center_name'] ?? ''}',
      'advance' => 'Salary advance · ${row['employee_name'] ?? ''}',
      _ => 'Attendance correction · ${row['employee_name'] ?? ''}',
    };
    final subtitle = switch (type) {
      'run' => '${payrollMonthLabel(payrollInt(row['month']).clamp(1, 12), payrollInt(row['year']))} · Net ${payrollMoney(row['net_payable'])}',
      'advance' => '${payrollMoney(row['requested_amount'])} · ${row['center_name'] ?? ''}',
      _ => '${payrollDate(row['attendance_date'])} · ${row['original_status'] ?? 'No record'} → ${row['requested_status'] ?? ''}',
    };
    return PgCard(
      padding: const EdgeInsets.all(12),
      onTap: type == 'run' ? () => context.push('/payroll/runs/${row['id']}') : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(title, style: const TextStyle(fontWeight: FontWeight.w700), overflow: TextOverflow.ellipsis)),
              PayrollStatusBadge(row: row),
            ],
          ),
          Text(subtitle, style: const TextStyle(color: AppColors.textSecondary, fontSize: 12)),
          Text(
            'Submitted by ${row['submitted_by'] ?? '—'}${row['submitted_by_role'] == null ? '' : ' (${row['submitted_by_role']})'} · ${payrollDateTime(row['submitted_at'])}',
            style: const TextStyle(color: AppColors.textSecondary, fontSize: 12),
          ),
          const Divider(height: 16),
          PayrollTimeline(row: row),
        ],
      ),
    );
  }
}
