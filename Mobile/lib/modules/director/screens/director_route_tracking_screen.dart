import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import '../../../core/api/api_client.dart';
import '../../../core/api/api_errors.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/navigation/navigation_guard.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_card.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/role_shell_widgets.dart';
import '../../attendance/models/attendance_format.dart';
import '../../auth/providers/auth_controller.dart';
import '../../manager/screens/manager_team_attendance_screen.dart';
import '../api/director_api.dart';

typedef RouteTrackingListLoader = Future<DirectorRouteTrackingListResult>
    Function({
  required String filter,
  String? status,
  String? date,
  String? dateFrom,
  String? dateTo,
  int? centerId,
  int? employeeId,
  String? search,
});

typedef RouteTrackingDetailLoader = Future<Map<String, dynamic>> Function(
  int attendanceId,
);

/// Shared view-only route tracking list (Director + Manager reuse).
class DirectorRouteTrackingScreen extends StatefulWidget {
  const DirectorRouteTrackingScreen({
    super.key,
    required this.auth,
    this.title = 'Employee Routes',
    this.detailPathPrefix = '/director/route-tracking',
    this.listLoader,
    this.centerId,
    this.filter = 'today',
    this.lockSingleCenter = false,
  });

  final AuthController auth;
  final String title;
  final String detailPathPrefix;
  final RouteTrackingListLoader? listLoader;
  final int? centerId;
  final String filter;
  final bool lockSingleCenter;

  @override
  State<DirectorRouteTrackingScreen> createState() =>
      _DirectorRouteTrackingScreenState();
}

class _DirectorRouteTrackingScreenState
    extends State<DirectorRouteTrackingScreen> {
  late Future<DirectorRouteTrackingListResult> _future;
  late String _filter;
  late String _status;
  late DateTime _date;
  bool _loading = false;
  DateTime? _rangeFrom;
  DateTime? _rangeTo;
  int? _centerId;
  int? _employeeId;
  bool _didAutoSelectCenter = false;
  List<Map<String, dynamic>> _centers = const [];
  List<Map<String, dynamic>> _employees = const [];

  DirectorApi get _directorApi => DirectorApi(
    ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio,
  );

  DateTime get _istToday {
    final now = AttendanceFormat.istNow();
    return DateTime(now.year, now.month, now.day);
  }

  @override
  void initState() {
    super.initState();
    _filter = widget.filter == 'active' || widget.filter == 'completed' || widget.filter == 'completed_today'
        ? 'today'
        : widget.filter;
    _status = widget.filter == 'active'
        ? 'active'
        : (widget.filter == 'completed' || widget.filter == 'completed_today' ? 'completed' : 'all');
    _date = _istToday;
    _centerId = widget.centerId;
    _future = _load();
  }

  String _ymd(DateTime value) => DateFormat('yyyy-MM-dd').format(value);

  String? get _periodDate {
    if (_filter == 'date' || _filter == 'yesterday') return _ymd(_date);
    return null;
  }

  Future<DirectorRouteTrackingListResult> _load() async {
    final loader = widget.listLoader;
    final result = loader != null
        ? await loader(
            filter: _filter,
            status: _status,
            date: _periodDate,
            dateFrom: _filter == 'range' && _rangeFrom != null
                ? _ymd(_rangeFrom!)
                : null,
            dateTo:
                _filter == 'range' && _rangeTo != null ? _ymd(_rangeTo!) : null,
            centerId: _centerId,
            employeeId: _employeeId,
          )
        : await _directorApi.listRouteTracking(
            filter: _filter,
            status: _status,
            date: _periodDate,
            dateFrom: _filter == 'range' && _rangeFrom != null
                ? _ymd(_rangeFrom!)
                : null,
            dateTo:
                _filter == 'range' && _rangeTo != null ? _ymd(_rangeTo!) : null,
            centerId: _centerId,
            employeeId: _employeeId,
          );

    final centers = ((result.meta['centers'] as List?) ?? const [])
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList();
    final employees = ((result.meta['employees'] as List?) ?? const [])
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList();

    if (!_didAutoSelectCenter &&
        _centerId == null &&
        centers.length == 1 &&
        (widget.lockSingleCenter || centers.length == 1)) {
      final onlyId = int.tryParse('${centers.first['id'] ?? ''}');
      if (onlyId != null) {
        _didAutoSelectCenter = true;
        _centerId = onlyId;
        if (mounted) {
          setState(() {
            _centers = centers;
            _employees = employees;
          });
        }
        return _load();
      }
    }

    if (mounted) {
      setState(() {
        _centers = centers;
        _employees = employees;
      });
    }
    return result;
  }

  Future<void> _reload() async {
    setState(() {
      _loading = true;
      _future = _load();
    });
    try {
      await _future;
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _applyFilter(String filter) async {
    setState(() {
      _filter = filter;
      if (filter == 'today') {
        _date = _istToday;
      }
      if (filter == 'yesterday') {
        _date = _istToday.subtract(const Duration(days: 1));
      }
    });
    await _reload();
  }

  Future<void> _applyStatus(String status) async {
    setState(() => _status = status);
    await _reload();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime(2020),
      lastDate: _istToday.add(const Duration(days: 1)),
    );
    if (picked == null) return;
    setState(() {
      _date = DateTime(picked.year, picked.month, picked.day);
      _filter = 'date';
    });
    await _reload();
  }

  Future<void> _pickRange() async {
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: _istToday.add(const Duration(days: 1)),
      initialDateRange: DateTimeRange(
        start: _rangeFrom ?? _istToday.subtract(const Duration(days: 6)),
        end: _rangeTo ?? _istToday,
      ),
    );
    if (picked == null) return;
    setState(() {
      _rangeFrom = DateTime(picked.start.year, picked.start.month, picked.start.day);
      _rangeTo = DateTime(picked.end.year, picked.end.month, picked.end.day);
      _filter = 'range';
    });
    await _reload();
  }

  String _formatTime(Object? value) {
    if (value == null || value.toString().trim().isEmpty) return '—';
    final parsed = DateTime.tryParse(value.toString());
    if (parsed == null) return value.toString();
    return DateFormat('hh:mm a').format(
      AttendanceFormat.toIstWallClock(parsed.toUtc()),
    );
  }

  String _distance(Map<String, dynamic> row) {
    final value = double.tryParse('${row['total_route_distance_km'] ?? ''}');
    if (value == null) return '—';
    return '${value.toStringAsFixed(1)} km';
  }

  String _duration(Map<String, dynamic> row) {
    final label = row['duration_label']?.toString();
    if (label != null && label.trim().isNotEmpty) return label;
    final hours = row['working_hours']?.toString();
    if (hours != null && hours.trim().isNotEmpty) return hours;
    final minutes = int.tryParse('${row['total_working_minutes'] ?? ''}');
    if (minutes == null) return '—';
    return '${minutes ~/ 60}h ${minutes % 60}m';
  }

  String _heading() {
    final period = switch (_filter) {
      'yesterday' => 'Yesterday · ${DateFormat('d MMM yyyy').format(_date)}',
      'date' => DateFormat('EEE, d MMM yyyy').format(_date),
      'range' =>
        '${DateFormat('d MMM').format(_rangeFrom ?? _date)} – ${DateFormat('d MMM yyyy').format(_rangeTo ?? _date)}',
      _ => 'Today · ${DateFormat('d MMM yyyy').format(_istToday)}',
    };
    return switch (_status) {
      'active' => 'Active · $period',
      'completed' => 'Completed · $period',
      _ => period,
    };
  }

  String _emptyMessage() {
    if (_status == 'active') return 'No active employee routes';
    if (_status == 'completed') return 'No completed routes for the selected period';
    return switch (_filter) {
      'yesterday' => 'No routes recorded yesterday',
      'date' || 'range' => 'No routes recorded for the selected dates',
      _ => 'No routes recorded today',
    };
  }

  Future<void> _openRoute(int attendanceId) async {
    await context.push('${widget.detailPathPrefix}/$attendanceId');
  }

  Widget _summaryCard({
    required String label,
    required String value,
    required String status,
    required Color color,
  }) {
    final selected = _status == status;
    return Expanded(
      child: Material(
        color: selected ? color.withValues(alpha: 0.14) : Colors.white,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () => _applyStatus(status),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 10),
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: selected ? color : AppColors.border.withValues(alpha: 0.7),
              ),
            ),
            child: Column(
              children: [
                Text(
                  value,
                  style: TextStyle(
                    fontSize: 18,
                    fontWeight: FontWeight.w800,
                    color: color,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  label,
                  textAlign: TextAlign.center,
                  style: const TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                    color: AppColors.textSecondary,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _chip(String label, bool selected, VoidCallback onTap) {
    return Padding(
      padding: const EdgeInsets.only(right: 8),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        onSelected: (_) => onTap(),
        visualDensity: VisualDensity.compact,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final canPop = context.canPop();
    return PopScope(
      canPop: canPop,
      onPopInvokedWithResult: (didPop, _) {
        if (didPop) return;
        smartBack(context);
      },
      child: Scaffold(
        appBar: RoleAppBar(
          title: widget.title,
          auth: widget.auth,
          showBack: true,
          onBack: () => smartBack(context),
        ),
        body: RefreshIndicator(
          color: AppColors.primary,
          onRefresh: _reload,
          child: FutureBuilder<DirectorRouteTrackingListResult>(
            future: _future,
            builder: (context, snapshot) {
              if (_loading ||
                  (snapshot.connectionState == ConnectionState.waiting &&
                      !snapshot.hasData)) {
                return const PgLoadingState();
              }
              if (snapshot.hasError) {
                return ListView(
                  physics: const AlwaysScrollableScrollPhysics(),
                  padding: const EdgeInsets.all(AppSpacing.screenPadding),
                  children: [
                    PgErrorState(
                      message: 'Unable to load route tracking',
                      onRetry: _reload,
                    ),
                    const SizedBox(height: 8),
                    Text(
                      errorMessage(snapshot.error),
                      textAlign: TextAlign.center,
                      style: Theme.of(context).textTheme.bodySmall?.copyWith(
                            color: AppColors.textSecondary,
                          ),
                    ),
                  ],
                );
              }

              final meta = snapshot.data?.meta ?? const <String, dynamic>{};
              final rows = snapshot.data?.rows ?? const [];
              final showCenterFilter = _centers.length > 1;

              return ListView(
                physics: const AlwaysScrollableScrollPhysics(),
                padding: const EdgeInsets.all(AppSpacing.screenPadding),
                children: [
                  Row(
                    children: [
                      _summaryCard(
                        label: 'Active Routes',
                        value: '${meta['active_routes'] ?? 0}',
                        status: 'active',
                        color: const Color(0xFF7C3AED),
                      ),
                      const SizedBox(width: 8),
                      _summaryCard(
                        label: 'Total Routes',
                        value: '${meta['total_routes'] ?? 0}',
                        status: 'all',
                        color: AppColors.primary,
                      ),
                      const SizedBox(width: 8),
                      _summaryCard(
                        label: 'Completed Routes',
                        value: '${meta['completed_routes'] ?? meta['completed_today'] ?? 0}',
                        status: 'completed',
                        color: const Color(0xFF0F766E),
                      ),
                    ],
                  ),
                  const SizedBox(height: 12),
                  SingleChildScrollView(
                    scrollDirection: Axis.horizontal,
                    child: Row(
                      children: [
                        _chip('Today', _filter == 'today', () => _applyFilter('today')),
                        _chip(
                          'Yesterday',
                          _filter == 'yesterday',
                          () => _applyFilter('yesterday'),
                        ),
                        _chip('Select Date', _filter == 'date', _pickDate),
                        _chip('Date Range', _filter == 'range', _pickRange),
                      ],
                    ),
                  ),
                  const SizedBox(height: 8),
                  if (showCenterFilter)
                    DropdownButtonFormField<int?>(
                      key: ValueKey('route-center-$_centerId-${_centers.length}'),
                      initialValue: _centers.any(
                              (center) =>
                                  int.tryParse('${center['id'] ?? ''}') ==
                                  _centerId,
                            )
                          ? _centerId
                          : null,
                      isExpanded: true,
                      decoration: const InputDecoration(
                        labelText: 'Center',
                        isDense: true,
                      ),
                      items: [
                        const DropdownMenuItem<int?>(
                          value: null,
                          child: Text('All centers'),
                        ),
                        ..._centers.map(
                          (center) => DropdownMenuItem<int?>(
                            value: int.tryParse('${center['id'] ?? ''}'),
                            child: Text(center['name']?.toString() ?? 'Center'),
                          ),
                        ),
                      ],
                      onChanged: (value) async {
                        setState(() {
                          _centerId = value;
                          _employeeId = null;
                        });
                        await _reload();
                      },
                    ),
                  if (showCenterFilter) const SizedBox(height: 8),
                  DropdownButtonFormField<int?>(
                    key: ValueKey('route-employee-$_employeeId-${_employees.length}'),
                    initialValue: _employees.any(
                            (employee) =>
                                int.tryParse('${employee['id'] ?? ''}') ==
                                _employeeId,
                          )
                        ? _employeeId
                        : null,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'Employee',
                      isDense: true,
                    ),
                    items: [
                      const DropdownMenuItem<int?>(
                        value: null,
                        child: Text('All employees'),
                      ),
                      ..._employees.map(
                        (employee) => DropdownMenuItem<int?>(
                          value: int.tryParse('${employee['id'] ?? ''}'),
                          child: Text(employee['name']?.toString() ?? 'Employee'),
                        ),
                      ),
                    ],
                    onChanged: (value) async {
                      setState(() => _employeeId = value);
                      await _reload();
                    },
                  ),
                  const SizedBox(height: 12),
                  Text(
                    _heading(),
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(
                          fontWeight: FontWeight.w800,
                        ),
                  ),
                  const SizedBox(height: 8),
                  if (rows.isEmpty)
                    Padding(
                      padding: const EdgeInsets.only(top: 48),
                      child: PgEmptyState(message: _emptyMessage()),
                    )
                  else
                    ...rows.map(_routeRow),
                ],
              );
            },
          ),
        ),
      ),
    );
  }

  Widget _routeRow(Map<String, dynamic> row) {
    final attendanceId = int.tryParse('${row['id'] ?? ''}') ?? 0;
    final active = row['tracking_active'] == true ||
        (row['route_status']?.toString() ?? row['display_status']?.toString()) ==
            'Active';
    final status = active ? 'Active' : 'Completed';
    final endTime = row['route_end_time'] ?? row['punch_out_time'];

    return PgCard(
      margin: const EdgeInsets.only(bottom: AppSpacing.sm),
      padding: const EdgeInsets.fromLTRB(12, 10, 12, 10),
      onTap: attendanceId > 0 ? () => _openRoute(attendanceId) : null,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  row['employee_name']?.toString() ?? '-',
                  style: Theme.of(context).textTheme.titleSmall?.copyWith(
                        fontWeight: FontWeight.w800,
                      ),
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 3),
                decoration: BoxDecoration(
                  color: (active ? const Color(0xFF7C3AED) : const Color(0xFF0F766E))
                      .withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  status,
                  style: TextStyle(
                    fontSize: 11,
                    fontWeight: FontWeight.w800,
                    color: active
                        ? const Color(0xFF7C3AED)
                        : const Color(0xFF0F766E),
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 4),
          Text(
            row['designation']?.toString() ??
                row['role_label']?.toString() ??
                'Employee',
            style: Theme.of(context).textTheme.bodySmall?.copyWith(
                  color: AppColors.textSecondary,
                ),
          ),
          const SizedBox(height: 6),
          Text(
            'Start ${_formatTime(row['route_start_time'] ?? row['punch_in_time'])}'
            '${active ? '' : ' · End ${_formatTime(endTime)}'}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
          Text(
            '${_distance(row)} · ${_duration(row)} · Last GPS ${_formatTime(row['last_location_update'])}',
            style: Theme.of(context).textTheme.bodySmall,
          ),
        ],
      ),
    );
  }
}

class DirectorRouteMapScreen extends StatelessWidget {
  const DirectorRouteMapScreen({
    super.key,
    required this.auth,
    required this.attendanceId,
    this.loadRoute,
  });

  final AuthController auth;
  final int attendanceId;
  final RouteTrackingDetailLoader? loadRoute;

  @override
  Widget build(BuildContext context) {
    final api = DirectorApi(
      ApiClient(SessionStore(), onUnauthorized: auth.sessionExpired).dio,
    );

    return ManagerTeamRouteMapScreen(
      auth: auth,
      attendanceId: attendanceId,
      loadRoute: loadRoute ?? api.getRouteTracking,
    );
  }
}
