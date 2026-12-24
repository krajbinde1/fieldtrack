import 'package:dio/dio.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../../core/api/api_dio.dart';
import '../../../core/api/api_errors.dart';

class TaskItem {
  const TaskItem({
    required this.id,
    required this.title,
    required this.description,
    required this.centerName,
    required this.assigneeName,
    required this.assignedByName,
    required this.dueDateLabel,
    required this.priorityLabel,
    required this.status,
    required this.statusLabel,
    required this.completedAtLabel,
    required this.overdue,
    required this.canComplete,
    required this.highPriority,
    this.referenceNumber = '',
    this.centerId = 0,
    this.assigneeDesignation = '',
    this.assignedByDesignation = '',
    this.assigneeInitials = '',
    this.assignedByInitials = '',
    this.assigneePhotoUrl,
    this.assignedByPhotoUrl,
    this.assignedDateLabel = '',
    this.assignedAtLabel = '',
    this.completionRemarks = '',
    this.completedByName = '',
    this.completionTimingLabel = '',
    this.daysOverdue = 0,
    this.statusBucket = '',
    this.canEdit = false,
    this.events = const [],
    this.canManageSteps = false,
    this.hasSteps = false,
    this.stepsTotal = 0,
    this.stepsCompleted = 0,
    this.stepsInProgress = 0,
    this.stepsPending = 0,
    this.progressPercent = 0,
    this.progressLabel = '',
    this.steps = const [],
  });

  final int id;
  final String title;
  final String description;
  final String centerName;
  final String assigneeName;
  final String assignedByName;
  final String dueDateLabel;
  final String priorityLabel;
  final String status;
  final String statusLabel;
  final String completedAtLabel;
  final bool overdue;
  final bool canComplete;
  final bool highPriority;
  final String referenceNumber;
  final int centerId;
  final String assigneeDesignation;
  final String assignedByDesignation;
  final String assigneeInitials;
  final String assignedByInitials;
  final String? assigneePhotoUrl;
  final String? assignedByPhotoUrl;
  final String assignedDateLabel;
  final String assignedAtLabel;
  final String completionRemarks;
  final String completedByName;
  final String completionTimingLabel;
  final int daysOverdue;
  final String statusBucket;
  final bool canEdit;
  final List<TaskEventItem> events;
  final bool canManageSteps;
  final bool hasSteps;
  final int stepsTotal;
  final int stepsCompleted;
  final int stepsInProgress;
  final int stepsPending;
  final int progressPercent;
  final String progressLabel;
  final List<TaskStepItem> steps;

  bool get completed => status == 'completed';
  bool get stepsReady => !hasSteps || stepsCompleted >= stepsTotal;

  factory TaskItem.fromJson(Map<String, dynamic> json) {
    final events = json['events'];
    final steps = json['steps'];
    return TaskItem(
      id: int.tryParse('${json['id']}') ?? 0,
      title: '${json['title'] ?? ''}',
      description: '${json['description'] ?? ''}',
      centerName: '${json['center_name'] ?? ''}',
      assigneeName: '${json['assignee_name'] ?? ''}',
      assignedByName: '${json['assigned_by_name'] ?? ''}',
      dueDateLabel: '${json['due_date_label'] ?? json['due_date'] ?? ''}',
      priorityLabel: '${json['priority_label'] ?? ''}',
      status: '${json['status'] ?? ''}',
      statusLabel: '${json['status_label'] ?? ''}',
      completedAtLabel: '${json['completed_at_label'] ?? ''}',
      overdue: json['is_overdue'] == true,
      canComplete: json['can_complete'] == true,
      highPriority: json['priority'] == 'high',
      referenceNumber: '${json['reference_number'] ?? ''}',
      centerId: int.tryParse('${json['center_id'] ?? 0}') ?? 0,
      assigneeDesignation: '${json['assignee_designation'] ?? ''}',
      assignedByDesignation: '${json['assigned_by_designation'] ?? ''}',
      assigneeInitials: '${json['assignee_initials'] ?? ''}',
      assignedByInitials: '${json['assigned_by_initials'] ?? ''}',
      assigneePhotoUrl: json['assignee_photo_url']?.toString(),
      assignedByPhotoUrl: json['assigned_by_photo_url']?.toString(),
      assignedDateLabel: '${json['assigned_date_label'] ?? ''}',
      assignedAtLabel: '${json['assigned_at_label'] ?? json['assigned_date_label'] ?? ''}',
      completionRemarks: '${json['completion_remarks'] ?? ''}',
      completedByName: '${json['completed_by_name'] ?? ''}',
      completionTimingLabel: '${json['completion_timing_label'] ?? ''}',
      daysOverdue: int.tryParse('${json['days_overdue'] ?? 0}') ?? 0,
      statusBucket: '${json['status_bucket'] ?? ''}',
      canEdit: json['can_edit'] == true,
      events: events is List
          ? events
              .whereType<Map>()
              .map((row) => TaskEventItem.fromJson(Map<String, dynamic>.from(row)))
              .toList()
          : const [],
      canManageSteps: json['can_manage_steps'] == true,
      hasSteps: json['has_steps'] == true || (int.tryParse('${json['steps_total'] ?? 0}') ?? 0) > 0,
      stepsTotal: int.tryParse('${json['steps_total'] ?? 0}') ?? 0,
      stepsCompleted: int.tryParse('${json['steps_completed'] ?? 0}') ?? 0,
      stepsInProgress: int.tryParse('${json['steps_in_progress'] ?? 0}') ?? 0,
      stepsPending: int.tryParse('${json['steps_pending'] ?? 0}') ?? 0,
      progressPercent: int.tryParse('${json['progress_percent'] ?? 0}') ?? 0,
      progressLabel: '${json['progress_label'] ?? ''}',
      steps: steps is List
          ? steps
              .whereType<Map>()
              .map((row) => TaskStepItem.fromJson(Map<String, dynamic>.from(row)))
              .toList()
          : const [],
    );
  }
}

class TaskStepItem {
  const TaskStepItem({
    required this.id,
    required this.title,
    required this.status,
    required this.statusLabel,
    this.sortOrder = 0,
    this.completed = false,
    this.completedAtLabel = '',
    this.completedByName = '',
  });

  final int id;
  final String title;
  final String status;
  final String statusLabel;
  final int sortOrder;
  final bool completed;
  final String completedAtLabel;
  final String completedByName;

  factory TaskStepItem.fromJson(Map<String, dynamic> json) {
    return TaskStepItem(
      id: int.tryParse('${json['id']}') ?? 0,
      title: '${json['title'] ?? ''}',
      status: '${json['status'] ?? 'pending'}',
      statusLabel: '${json['status_label'] ?? ''}',
      sortOrder: int.tryParse('${json['sort_order'] ?? 0}') ?? 0,
      completed: json['completed'] == true || json['status'] == 'completed',
      completedAtLabel: '${json['completed_at_label'] ?? ''}',
      completedByName: '${json['completed_by_name'] ?? ''}',
    );
  }
}

class TaskEventItem {
  const TaskEventItem({
    required this.label,
    required this.actorName,
    required this.createdAtLabel,
  });

  final String label;
  final String actorName;
  final String createdAtLabel;

  factory TaskEventItem.fromJson(Map<String, dynamic> json) {
    return TaskEventItem(
      label: '${json['label'] ?? ''}',
      actorName: '${json['actor_name'] ?? ''}',
      createdAtLabel: '${json['created_at_label'] ?? ''}',
    );
  }
}

class TaskPerson {
  const TaskPerson({
    required this.id,
    required this.name,
    this.designation = '',
    this.role = '',
    this.photoUrl,
    this.initials = '',
    this.centerLabel = '',
    this.total = 0,
    this.pending = 0,
    this.completed = 0,
    this.overdue = 0,
  });

  final int id;
  final String name;
  final String designation;
  final String role;
  final String? photoUrl;
  final String initials;
  final String centerLabel;
  final int total;
  final int pending;
  final int completed;
  final int overdue;

  factory TaskPerson.fromJson(Map<String, dynamic> json) {
    return TaskPerson(
      id: int.tryParse('${json['id']}') ?? 0,
      name: '${json['name'] ?? ''}',
      designation: '${json['designation'] ?? json['role_label'] ?? ''}',
      role: '${json['role'] ?? json['value'] ?? ''}',
      photoUrl: json['photo_url']?.toString(),
      initials: '${json['initials'] ?? ''}',
      centerLabel: '${json['center_label'] ?? ''}',
      total: int.tryParse('${json['total'] ?? 0}') ?? 0,
      pending: int.tryParse('${json['pending'] ?? 0}') ?? 0,
      completed: int.tryParse('${json['completed'] ?? 0}') ?? 0,
      overdue: int.tryParse('${json['overdue'] ?? 0}') ?? 0,
    );
  }
}

class TaskCounts {
  const TaskCounts({
    this.total = 0,
    this.pending = 0,
    this.completed = 0,
    this.overdue = 0,
  });

  final int total;
  final int pending;
  final int completed;
  final int overdue;

  factory TaskCounts.fromJson(Map<String, dynamic>? json) {
    json ??= const {};
    return TaskCounts(
      total: int.tryParse('${json['total'] ?? 0}') ?? 0,
      pending: int.tryParse('${json['pending'] ?? 0}') ?? 0,
      completed: int.tryParse('${json['completed'] ?? 0}') ?? 0,
      overdue: int.tryParse('${json['overdue'] ?? 0}') ?? 0,
    );
  }
}

class TaskApi {
  TaskApi(this._dio);
  final Dio _dio;

  static Future<TaskApi> create() async {
    final prefs = await SharedPreferences.getInstance();
    final dio = ApiDio.create(logTag: 'Task API');
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final token =
              prefs.getString('login_token') ??
              prefs.getString('token') ??
              const String.fromEnvironment('ATTENDANCE_API_TOKEN');
          if (token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
      ),
    );
    return TaskApi(dio);
  }

  Future<List<TaskItem>> mine({String filter = 'all'}) {
    return _list('/tasks', {'filter': filter});
  }

  Future<List<TaskItem>> assigned({String filter = 'all'}) {
    return team(assignment: 'assigned_by_me', status: filter);
  }

  Future<List<TaskItem>> team({
    String assignment = 'all',
    String status = 'all',
    int? centerId,
    int? assignedByUserId,
    int? assigneeUserId,
    String? search,
    String? priority,
    String? role,
    String? from,
    String? to,
  }) {
    return _list('/tasks/team', {
      'assignment': assignment,
      'status': status,
      'center_id': ?centerId,
      'assigned_by_user_id': ?assignedByUserId,
      'assignee_user_id': ?assigneeUserId,
      if (search != null && search.isNotEmpty) 'search': search,
      if (priority != null && priority.isNotEmpty) 'priority': priority,
      if (role != null && role.isNotEmpty) 'role': role,
      if (from != null && from.isNotEmpty) 'from': from,
      if (to != null && to.isNotEmpty) 'to': to,
    });
  }

  Future<Map<String, dynamic>> scope() async {
    final response = await _dio.get('/tasks/scope');
    return Map<String, dynamic>.from(response.data['data'] as Map);
  }

  Future<TaskCounts> dashboard() async {
    final response = await _dio.get('/tasks/dashboard');
    final data = response.data is Map ? response.data['data'] : null;
    final counts = data is Map ? data['counts'] : null;
    return TaskCounts.fromJson(
      counts is Map ? Map<String, dynamic>.from(counts) : null,
    );
  }

  Future<List<TaskPerson>> centerSummaries({Map<String, dynamic>? filters}) async {
    return _people('/tasks/centers', filters);
  }

  Future<Map<String, dynamic>> centerDetail(int centerId, {Map<String, dynamic>? filters}) async {
    final response = await _dio.get('/tasks/centers/$centerId', queryParameters: filters);
    return Map<String, dynamic>.from(response.data['data'] as Map);
  }

  Future<List<TaskPerson>> teamSummaries({int? centerId, Map<String, dynamic>? filters}) async {
    return _people('/tasks/people', {
      'center_id': ?centerId,
      ...?filters,
    });
  }

  Future<Map<String, dynamic>> personDetail(int userId, {Map<String, dynamic>? filters}) async {
    final response = await _dio.get('/tasks/people/$userId', queryParameters: filters);
    return Map<String, dynamic>.from(response.data['data'] as Map);
  }

  Future<TaskItem> show(int id) async {
    final response = await _dio.get('/tasks/$id');
    return TaskItem.fromJson(Map<String, dynamic>.from(response.data['data'] as Map));
  }

  Future<Map<String, dynamic>> form() async {
    final response = await _dio.get('/tasks/form');
    return Map<String, dynamic>.from(response.data['data'] as Map);
  }

  Future<List<TaskPerson>> centers() async {
    final data = await form();
    final rows = data['centers'];
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  Future<List<TaskPerson>> roles(int centerId) async {
    final response = await _dio.get(
      '/tasks/roles',
      queryParameters: {'center_id': centerId},
    );
    final rows = response.data is Map ? response.data['data'] : null;
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((row) => TaskPerson.fromJson({
              'id': 0,
              'name': row['label'],
              'role': row['value'],
              'designation': row['label'],
            }))
        .toList();
  }

  Future<List<TaskPerson>> assignees(int centerId, {String? role}) async {
    final response = await _dio.get(
      '/tasks/assignees',
      queryParameters: {
        'center_id': centerId,
        if (role != null && role.isNotEmpty) 'role': role,
      },
    );
    final rows = response.data is Map ? response.data['data'] : null;
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  Future<TaskItem> assign({
    required int centerId,
    required int assigneeId,
    required String title,
    required String description,
    required String dueDate,
    required String priority,
  }) async {
    try {
      final response = await _dio.post('/tasks', data: {
        'center_id': centerId,
        'assignee_user_id': assigneeId,
        'title': title,
        'description': description,
        'due_date': dueDate,
        'priority': priority,
      });
      return TaskItem.fromJson(Map<String, dynamic>.from(response.data['data'] as Map));
    } on DioException catch (error) {
      throw mapApiError(error);
    }
  }

  Future<TaskItem> complete(int id, {String remarks = ''}) {
    return _post('/tasks/$id/complete', {'remarks': remarks});
  }

  Future<TaskItem> reopen(int id) => _post('/tasks/$id/reopen');

  Future<TaskItem> addStep(int taskId, String title) {
    return _post('/tasks/$taskId/steps', {'title': title});
  }

  Future<TaskItem> updateStep(int taskId, int stepId, {String? title, String? status}) {
    return _send(
      'PATCH',
      '/tasks/$taskId/steps/$stepId',
      {
        'title': ?title,
        'status': ?status,
      },
    );
  }

  Future<TaskItem> deleteStep(int taskId, int stepId) {
    return _send('DELETE', '/tasks/$taskId/steps/$stepId');
  }

  Future<TaskItem> reorderSteps(int taskId, List<int> stepIds) {
    return _post('/tasks/$taskId/steps/reorder', {'step_ids': stepIds});
  }

  Future<TaskItem> _post(String path, [Map<String, dynamic>? data]) {
    return _send('POST', path, data);
  }

  Future<TaskItem> _send(String method, String path, [Map<String, dynamic>? data]) async {
    try {
      final response = await _dio.request(
        path,
        data: data,
        options: Options(method: method),
      );
      return TaskItem.fromJson(Map<String, dynamic>.from(response.data['data'] as Map));
    } on DioException catch (error) {
      throw mapApiError(error);
    }
  }

  Future<List<TaskItem>> _list(String path, Map<String, dynamic> query) async {
    try {
      final response = await _dio.get(path, queryParameters: query);
      final rows = response.data is Map ? response.data['data'] : null;
      if (rows is! List) return const [];
      return rows
          .whereType<Map>()
          .map((row) => TaskItem.fromJson(Map<String, dynamic>.from(row)))
          .toList();
    } on DioException catch (error) {
      throw mapApiError(error);
    }
  }

  Future<List<TaskPerson>> _people(String path, [Map<String, dynamic>? query]) async {
    try {
      final response = await _dio.get(path, queryParameters: query);
      final rows = response.data is Map ? response.data['data'] : null;
      if (rows is! List) return const [];
      return rows
          .whereType<Map>()
          .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
          .toList();
    } on DioException catch (error) {
      throw mapApiError(error);
    }
  }
}
