import 'dart:io';
import 'dart:typed_data';

import 'package:cached_network_image/cached_network_image.dart';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_errors.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/design/app_spacing.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../auth/providers/auth_controller.dart';
import '../models/attendance_format.dart';

class AttendanceRegisterPanel extends StatefulWidget {
  const AttendanceRegisterPanel({
    super.key,
    required this.auth,
    required this.apiPrefix,
    this.centerId,
  });

  final AuthController auth;
  final String apiPrefix;
  final int? centerId;

  @override
  State<AttendanceRegisterPanel> createState() => _AttendanceRegisterPanelState();
}

class _AttendanceRegisterPanelState extends State<AttendanceRegisterPanel> {
  late final Dio _dio;
  String _filter = 'today';
  late DateTime _focus;
  DateTime? _rangeFrom;
  DateTime? _rangeTo;
  late DateTime _month;
  int? _centerId;
  int? _employeeId;
  String _status = 'all';
  bool _loading = true;
  String? _error;
  List<Map<String, dynamic>> _rows = const [];
  List<Map<String, dynamic>> _centers = const [];
  List<Map<String, dynamic>> _employees = const [];
  Map<String, dynamic> _summary = const {};
  bool _autoSelectedCenter = false;

  @override
  void initState() {
    super.initState();
    _dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    final now = AttendanceFormat.istNow();
    _focus = DateTime(now.year, now.month, now.day);
    _month = DateTime(now.year, now.month);
    _centerId = widget.centerId;
    _load();
  }

  String _ymd(DateTime value) => DateFormat('yyyy-MM-dd').format(value);

  Map<String, dynamic> get _query => {
        'filter': _filter,
        'focus_date': _ymd(_focus),
        if (_filter == 'date') 'date': _ymd(_focus),
        if (_filter == 'range') ...{
          'date_from': _ymd(_rangeFrom ?? _focus),
          'date_to': _ymd(_rangeTo ?? _focus),
        },
        if (_filter == 'month') 'month': DateFormat('yyyy-MM').format(_month),
        if (_centerId != null) 'center_id': _centerId,
        if (_employeeId != null) 'employee_id': _employeeId,
        if (_status != 'all') 'status': _status,
      };

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final response = await _dio.get(
        '/${widget.apiPrefix}/attendance-register',
        queryParameters: _query,
      );
      final body = Map<String, dynamic>.from(response.data as Map);
      final meta = Map<String, dynamic>.from(body['meta'] as Map? ?? {});
      final centers = (meta['centers'] as List?)
              ?.whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList() ??
          const <Map<String, dynamic>>[];
      final employees = (meta['employees'] as List?)
              ?.whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList() ??
          const <Map<String, dynamic>>[];
      final rows = (body['data'] as List?)
              ?.whereType<Map>()
              .map((item) => Map<String, dynamic>.from(item))
              .toList() ??
          const <Map<String, dynamic>>[];
      if (!mounted) return;
      final selectOnlyCenter = !_autoSelectedCenter && _centerId == null && centers.length == 1;
      setState(() {
        _centers = centers;
        _employees = employees;
        _rows = rows;
        _summary = Map<String, dynamic>.from(meta['summary'] as Map? ?? {});
        _loading = false;
        if (selectOnlyCenter) {
          _autoSelectedCenter = true;
          _centerId = int.tryParse('${centers.first['id']}');
        }
      });
      if (selectOnlyCenter && _centerId != null) {
        await _load();
      }
    } on DioException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = mapApiError(error).toString();
      });
    } catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = '$error';
      });
    }
  }

  Future<void> _setFilter(String filter) async {
    final now = AttendanceFormat.istNow();
    final today = DateTime(now.year, now.month, now.day);
    setState(() {
      _filter = filter;
      if (filter == 'today') _focus = today;
      if (filter == 'yesterday') _focus = today.subtract(const Duration(days: 1));
      if (filter == 'month') {
        _month = DateTime(_focus.year, _focus.month);
      }
      if (filter == 'range') {
        _rangeFrom ??= _focus;
        _rangeTo ??= _focus;
      }
    });
    if (filter == 'date') {
      await _pickDate();
      return;
    }
    if (filter == 'range') {
      await _pickRange();
      return;
    }
    if (filter == 'month') {
      await _pickMonth();
      return;
    }
    await _load();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _focus,
      firstDate: DateTime(2020),
      lastDate: AttendanceFormat.istNow(),
    );
    if (picked == null) return;
    setState(() {
      _filter = 'date';
      _focus = DateTime(picked.year, picked.month, picked.day);
    });
    await _load();
  }

  Future<void> _pickRange() async {
    final picked = await showDateRangePicker(
      context: context,
      firstDate: DateTime(2020),
      lastDate: AttendanceFormat.istNow(),
      initialDateRange: DateTimeRange(
        start: _rangeFrom ?? _focus,
        end: _rangeTo ?? _focus,
      ),
    );
    if (picked == null) return;
    setState(() {
      _filter = 'range';
      _rangeFrom = DateTime(picked.start.year, picked.start.month, picked.start.day);
      _rangeTo = DateTime(picked.end.year, picked.end.month, picked.end.day);
      _focus = _rangeTo!;
    });
    await _load();
  }

  Future<void> _pickMonth() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _focus,
      firstDate: DateTime(2020),
      lastDate: AttendanceFormat.istNow(),
      helpText: 'Select month',
    );
    if (picked == null) return;
    setState(() {
      _filter = 'month';
      _month = DateTime(picked.year, picked.month);
      _focus = DateTime(picked.year, picked.month, picked.day);
    });
    await _load();
  }

  Future<void> _shift(int days) async {
    final next = _focus.add(Duration(days: days));
    final now = AttendanceFormat.istNow();
    final today = DateTime(now.year, now.month, now.day);
    if (next.isAfter(today)) return;
    if (_filter == 'range') {
      final from = _rangeFrom ?? _focus;
      final to = _rangeTo ?? _focus;
      if (next.isBefore(from) || next.isAfter(to)) return;
    }
    if (_filter == 'month' && (next.month != _month.month || next.year != _month.year)) {
      return;
    }
    setState(() {
      _focus = next;
      if (_filter == 'today' || _filter == 'yesterday') _filter = 'date';
    });
    await _load();
  }

  Future<void> _export(String format) async {
    try {
      final response = await _dio.get<List<int>>(
        '/${widget.apiPrefix}/attendance-register/export',
        queryParameters: {..._query, 'format': format, 'download': 1},
        options: Options(responseType: ResponseType.bytes),
      );
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/attendance-register.$format');
      await file.writeAsBytes(Uint8List.fromList(response.data ?? const []), flush: true);
      await OpenFilex.open(file.path);
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Unable to download the attendance register.')),
      );
    }
  }

  String _time(Object? value) {
    if (value == null || '$value'.trim().isEmpty) return '—';
    final parsed = AttendanceFormat.parseIstDateTime(_focus, value);
    return AttendanceFormat.time(parsed);
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: _load,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 16),
        children: [
          Wrap(
            spacing: 6,
            runSpacing: 6,
            children: [
              _chip('Today', 'today'),
              _chip('Yesterday', 'yesterday'),
              _chip('Select Date', 'date'),
              _chip('Date Range', 'range'),
              _chip('Monthly', 'month'),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              IconButton(
                visualDensity: VisualDensity.compact,
                onPressed: () => _shift(-1),
                icon: const Icon(Icons.chevron_left_rounded),
              ),
              Expanded(
                child: Text(
                  AttendanceFormat.date(_focus),
                  textAlign: TextAlign.center,
                  style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
                ),
              ),
              IconButton(
                visualDensity: VisualDensity.compact,
                onPressed: () => _shift(1),
                icon: const Icon(Icons.chevron_right_rounded),
              ),
            ],
          ),
          if (_centers.length > 1)
            DropdownButtonFormField<int?>(
              key: ValueKey('center-$_centerId'),
              initialValue: _centerId,
              decoration: const InputDecoration(labelText: 'Center', isDense: true),
              items: [
                const DropdownMenuItem<int?>(value: null, child: Text('All Centers')),
                for (final center in _centers)
                  DropdownMenuItem<int?>(
                    value: int.tryParse('${center['id']}'),
                    child: Text('${center['name']}'),
                  ),
              ],
              onChanged: (value) async {
                setState(() {
                  _centerId = value;
                  _employeeId = null;
                });
                await _load();
              },
            ),
          const SizedBox(height: 6),
          DropdownButtonFormField<int?>(
            key: ValueKey('employee-$_employeeId-$_centerId'),
            initialValue: _employeeId,
            decoration: const InputDecoration(labelText: 'Employee', isDense: true),
            items: [
              const DropdownMenuItem<int?>(value: null, child: Text('All Employees')),
              for (final employee in _employees)
                DropdownMenuItem<int?>(
                  value: int.tryParse('${employee['id']}'),
                  child: Text('${employee['name']}'),
                ),
            ],
            onChanged: (value) async {
              setState(() => _employeeId = value);
              await _load();
            },
          ),
          const SizedBox(height: 6),
          DropdownButtonFormField<String>(
            key: ValueKey('status-$_status'),
            initialValue: _status,
            decoration: const InputDecoration(labelText: 'Attendance Status', isDense: true),
            items: const [
              DropdownMenuItem(value: 'all', child: Text('All Statuses')),
              DropdownMenuItem(value: 'present', child: Text('Present')),
              DropdownMenuItem(value: 'absent', child: Text('Absent')),
              DropdownMenuItem(value: 'not_punched_out', child: Text('Not Punched Out')),
              DropdownMenuItem(value: 'leave', child: Text('On Leave')),
              DropdownMenuItem(value: 'weekly_off', child: Text('Weekly Off / Holiday')),
            ],
            onChanged: (value) async {
              setState(() => _status = value ?? 'all');
              await _load();
            },
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              TextButton.icon(
                onPressed: () => _export('pdf'),
                icon: const Icon(Icons.picture_as_pdf_outlined, size: 18),
                label: const Text('PDF'),
              ),
              TextButton.icon(
                onPressed: () => _export('xlsx'),
                icon: const Icon(Icons.table_view_outlined, size: 18),
                label: const Text('Excel'),
              ),
            ],
          ),
          _SummaryStrip(summary: _summary),
          const SizedBox(height: 8),
          if (_loading)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 24),
              child: PgLoadingState(),
            )
          else if (_error != null)
            PgErrorState(message: _error!, onRetry: _load)
          else if (_rows.isEmpty)
            const PgEmptyState(message: 'No attendance records for this selection.')
          else
            for (final row in _rows)
              _RegisterRow(
                row: row,
                employeeView: _employeeId != null,
                punchIn: _time(row['punch_in_time']),
                punchOut: _time(row['punch_out_time']),
                onTap: () => Navigator.of(context).push(
                  MaterialPageRoute(
                    builder: (_) => AttendanceRegisterDetailScreen(
                      auth: widget.auth,
                      apiPrefix: widget.apiPrefix,
                      row: row,
                    ),
                  ),
                ),
              ),
        ],
      ),
    );
  }

  Widget _chip(String label, String value) {
    final selected = _filter == value;
    return ChoiceChip(
      label: Text(label),
      selected: selected,
      visualDensity: VisualDensity.compact,
      onSelected: (_) => _setFilter(value),
    );
  }
}

class _SummaryStrip extends StatelessWidget {
  const _SummaryStrip({required this.summary});

  final Map<String, dynamic> summary;

  @override
  Widget build(BuildContext context) {
    Widget cell(String label, Object? value, Color color) {
      return Expanded(
        child: Column(
          children: [
            Text(
              '${value ?? 0}',
              style: Theme.of(context).textTheme.titleMedium?.copyWith(
                    fontWeight: FontWeight.w800,
                    color: color,
                  ),
            ),
            Text(label, textAlign: TextAlign.center, style: Theme.of(context).textTheme.labelSmall),
          ],
        ),
      );
    }

    return Container(
      padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 4),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(10),
        border: Border.all(color: const Color(0xFFE6EBF1)),
      ),
      child: Row(
        children: [
          cell('Total', summary['total_employees'], AppColors.textPrimary),
          cell('Present', summary['present'], const Color(0xFF047857)),
          cell('Absent', summary['absent'], const Color(0xFFB91C1C)),
          cell('Not Out', summary['not_punched_out'], const Color(0xFFB45309)),
        ],
      ),
    );
  }
}

class _RegisterRow extends StatelessWidget {
  const _RegisterRow({
    required this.row,
    required this.employeeView,
    required this.punchIn,
    required this.punchOut,
    required this.onTap,
  });

  final Map<String, dynamic> row;
  final bool employeeView;
  final String punchIn;
  final String punchOut;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return InkWell(
      onTap: onTap,
      child: Container(
        margin: const EdgeInsets.only(bottom: 6),
        padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
        decoration: BoxDecoration(
          color: Colors.white,
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: const Color(0xFFE6EBF1)),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Expanded(
                  child: Text(
                    employeeView
                        ? '${row['attendance_date']} · ${row['day_name'] ?? ''}'
                        : '${row['employee_name'] ?? 'Employee'}',
                    style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800),
                  ),
                ),
                Text(
                  '${row['status_label'] ?? row['attendance_status'] ?? '—'}',
                  style: Theme.of(context).textTheme.labelSmall?.copyWith(fontWeight: FontWeight.w700),
                ),
              ],
            ),
            if (!employeeView)
              Text(
                '${row['designation'] ?? 'Employee'} · ${row['attendance_date'] ?? ''}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            const SizedBox(height: 2),
            Row(
              children: [
                Text('In $punchIn', style: const TextStyle(color: Color(0xFF047857), fontWeight: FontWeight.w700, fontSize: 12)),
                const SizedBox(width: 10),
                Text('Out $punchOut', style: const TextStyle(color: Color(0xFFB91C1C), fontWeight: FontWeight.w700, fontSize: 12)),
                const Spacer(),
                Text('${row['working_hours'] ?? '—'}', style: Theme.of(context).textTheme.bodySmall),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class AttendanceRegisterDetailScreen extends StatefulWidget {
  const AttendanceRegisterDetailScreen({
    super.key,
    required this.auth,
    required this.apiPrefix,
    required this.row,
  });

  final AuthController auth;
  final String apiPrefix;
  final Map<String, dynamic> row;

  @override
  State<AttendanceRegisterDetailScreen> createState() => _AttendanceRegisterDetailScreenState();
}

class _AttendanceRegisterDetailScreenState extends State<AttendanceRegisterDetailScreen> {
  late final Dio _dio;
  bool _loading = true;
  String? _error;
  Map<String, dynamic>? _detail;

  @override
  void initState() {
    super.initState();
    _dio = ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio;
    _load();
  }

  Future<void> _load() async {
    final id = int.tryParse('${widget.row['id'] ?? ''}');
    if (id == null || id < 1) {
      setState(() {
        _loading = false;
        _detail = null;
      });
      return;
    }
    try {
      final response = await _dio.get('/${widget.apiPrefix}/attendance-register/$id');
      final body = Map<String, dynamic>.from(response.data as Map);
      if (!mounted) return;
      setState(() {
        _detail = Map<String, dynamic>.from(body['data'] as Map? ?? {});
        _loading = false;
      });
    } on DioException catch (error) {
      if (!mounted) return;
      setState(() {
        _loading = false;
        _error = mapApiError(error).toString();
      });
    }
  }

  String _time(Object? value) {
    if (value == null || '$value'.trim().isEmpty) return '—';
    final date = AttendanceFormat.parseDate(widget.row['attendance_date']);
    return AttendanceFormat.time(AttendanceFormat.parseIstDateTime(date, value));
  }

  @override
  Widget build(BuildContext context) {
    final row = widget.row;
    final attendance = Map<String, dynamic>.from(_detail?['attendance'] as Map? ?? row);
    final employee = Map<String, dynamic>.from(_detail?['employee'] as Map? ?? {});
    final events = (_detail?['events'] as List?)?.whereType<Map>().toList() ?? const [];
    final corrections = (_detail?['corrections'] as List?)?.whereType<Map>().toList() ?? const [];
    final remarks = (_detail?['remarks'] as List?) ?? const [];

    return Scaffold(
      appBar: AppBar(title: const Text('Attendance Details')),
      body: _loading
          ? const PgLoadingState()
          : _error != null
              ? PgErrorState(message: _error!, onRetry: _load)
              : ListView(
                  padding: const EdgeInsets.all(AppSpacing.screenPadding),
                  children: [
                    Text(
                      '${employee['full_name'] ?? row['employee_name'] ?? 'Employee'}',
                      style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w800),
                    ),
                    Text('${employee['center_name'] ?? row['center_name'] ?? '—'}'),
                    const SizedBox(height: 8),
                    _line('Attendance Date', '${row['attendance_date'] ?? '—'}'),
                    _line('First Punch In', _time(attendance['punch_in_time'] ?? row['punch_in_time'])),
                    _line('Last Punch Out', _time(attendance['punch_out_time'] ?? row['punch_out_time'])),
                    _line('Total Working Hours', '${attendance['working_hours'] ?? row['working_hours'] ?? '—'}'),
                    _line('Attendance Status', '${attendance['status_label'] ?? row['status_label'] ?? '—'}'),
                    _line('Attendance Source', '${_detail?['source'] ?? '—'}'),
                    if (_detail?['approval_status'] != null) _line('Approval', '${_detail!['approval_status']}'),
                    if (_detail?['rejection_reason'] != null) _line('Rejection', '${_detail!['rejection_reason']}'),
                    const SizedBox(height: 8),
                    Text('Punch Events', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800)),
                    if (events.isEmpty)
                      const Text('No punch events recorded.')
                    else
                      for (final event in events) ...[
                        const SizedBox(height: 6),
                        Text(
                          '${event['type']} · ${_time(event['time'])}',
                          style: TextStyle(
                            color: '${event['type']}' == 'Punch In' ? const Color(0xFF047857) : const Color(0xFFB91C1C),
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        Text('Location: ${event['location'] ?? '—'}'),
                        if (event['photo_url'] != null)
                          Padding(
                            padding: const EdgeInsets.only(top: 4),
                            child: CachedNetworkImage(
                              imageUrl: '${event['photo_url']}',
                              height: 120,
                              fit: BoxFit.cover,
                            ),
                          ),
                      ],
                    const SizedBox(height: 8),
                    Text('Remarks', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800)),
                    Text(remarks.isEmpty ? '—' : remarks.join('\n')),
                    const SizedBox(height: 8),
                    Text('Correction History', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w800)),
                    if (corrections.isEmpty)
                      const Text('No correction requests.')
                    else
                      for (final item in corrections)
                        Padding(
                          padding: const EdgeInsets.only(top: 4),
                          child: Text(
                            '${item['status'] ?? '—'} · ${item['original_status'] ?? '—'} → ${item['requested_status'] ?? '—'}\n${item['reason'] ?? ''}',
                          ),
                        ),
                  ],
                ),
    );
  }

  Widget _line(String label, String value) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 140, child: Text(label, style: const TextStyle(fontWeight: FontWeight.w600))),
          Expanded(child: Text(value)),
        ],
      ),
    );
  }
}
