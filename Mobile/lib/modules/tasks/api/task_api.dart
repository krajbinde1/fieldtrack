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

  bool get completed => status == 'completed';

  factory TaskItem.fromJson(Map<String, dynamic> json) {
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
    );
  }
}

class TaskPerson {
  const TaskPerson({required this.id, required this.name});
  final int id;
  final String name;

  factory TaskPerson.fromJson(Map<String, dynamic> json) {
    return TaskPerson(
      id: int.tryParse('${json['id']}') ?? 0,
      name: '${json['name'] ?? ''}',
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

  Future<List<TaskItem>> mine({String filter = 'all'}) async {
    return _list('/tasks', {'filter': filter});
  }

  Future<List<TaskItem>> assigned({String filter = 'all'}) async {
    return _list('/tasks/assigned', {'filter': filter});
  }

  Future<List<TaskPerson>> centers() async {
    final response = await _dio.get('/tasks/form');
    final data = response.data;
    final centers = data is Map ? data['data'] : null;
    final rows = centers is Map ? centers['centers'] : null;
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((row) => TaskPerson.fromJson(Map<String, dynamic>.from(row)))
        .toList();
  }

  Future<List<TaskPerson>> assignees(int centerId) async {
    final response = await _dio.get(
      '/tasks/assignees',
      queryParameters: {'center_id': centerId},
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

  Future<TaskItem> complete(int id) => _post('/tasks/$id/complete');

  Future<TaskItem> reopen(int id) => _post('/tasks/$id/reopen');

  Future<TaskItem> _post(String path) async {
    try {
      final response = await _dio.post(path);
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
}
