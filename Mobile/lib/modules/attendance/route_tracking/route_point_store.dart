import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import 'models/route_point.dart';

class RouteQueueDiagnostics {
  const RouteQueueDiagnostics({
    required this.pending,
    required this.rejected,
    required this.failed,
    required this.pendingByAttendance,
    required this.rejectedByAttendance,
    required this.failedByAttendance,
  });

  final int pending;
  final int rejected;
  final int failed;
  final Map<int, int> pendingByAttendance;
  final Map<int, int> rejectedByAttendance;
  final Map<int, int> failedByAttendance;

  @override
  String toString() =>
      'pending=$pending rejected=$rejected failed=$failed '
      'pendingByAttendance=$pendingByAttendance';
}

class RoutePointStore {
  RoutePointStore(this._prefs);

  static const _queueKey = 'route_points_pending_queue';
  static const _sessionKey = 'route_tracking_session';

  final SharedPreferences _prefs;

  SharedPreferences get preferences => _prefs;

  RouteTrackingSession? get session {
    final raw = _prefs.getString(_sessionKey);
    if (raw == null) return null;
    return RouteTrackingSession.fromJson(
      Map<String, dynamic>.from(jsonDecode(raw) as Map),
    );
  }

  Future<void> saveSession(RouteTrackingSession? value) async {
    if (value == null) {
      await _prefs.remove(_sessionKey);
      return;
    }
    await _prefs.setString(_sessionKey, jsonEncode(value.toJson()));
  }

  List<RoutePoint> pendingPoints() {
    return allPoints()
        .where((point) => point.syncStatus == RoutePoint.syncPending)
        .toList();
  }

  /// Pending and previously failed batches eligible for upload retry.
  List<RoutePoint> pointsEligibleForUpload() {
    return allPoints()
        .where(
          (point) =>
              point.syncStatus == RoutePoint.syncPending ||
              point.syncStatus == RoutePoint.syncFailed,
        )
        .toList();
  }

  List<RoutePoint> allPoints() {
    final raw = _prefs.getString(_queueKey);
    if (raw == null) return const [];
    return (jsonDecode(raw) as List)
        .map(
          (item) => RoutePoint.fromJson(Map<String, dynamic>.from(item as Map)),
        )
        .toList();
  }

  RouteQueueDiagnostics diagnostics() {
    final points = allPoints();
    int pending = 0;
    int rejected = 0;
    int failed = 0;
    final pendingByAttendance = <int, int>{};
    final rejectedByAttendance = <int, int>{};
    final failedByAttendance = <int, int>{};

    for (final point in points) {
      final id = point.attendanceId;
      switch (point.syncStatus) {
        case RoutePoint.syncRejected:
          rejected++;
          rejectedByAttendance[id] = (rejectedByAttendance[id] ?? 0) + 1;
        case RoutePoint.syncFailed:
          failed++;
          failedByAttendance[id] = (failedByAttendance[id] ?? 0) + 1;
        case RoutePoint.syncPending:
          pending++;
          pendingByAttendance[id] = (pendingByAttendance[id] ?? 0) + 1;
      }
    }

    return RouteQueueDiagnostics(
      pending: pending,
      rejected: rejected,
      failed: failed,
      pendingByAttendance: pendingByAttendance,
      rejectedByAttendance: rejectedByAttendance,
      failedByAttendance: failedByAttendance,
    );
  }

  Future<void> enqueue(RoutePoint point) async {
    await _mutateQueue((points) {
      if (points.any((existing) => existing.localUuid == point.localUuid)) {
        return points;
      }
      return [...points, point];
    });
  }

  Future<void> markSynced(Iterable<String> localUuids) async {
    final synced = localUuids.toSet();
    if (synced.isEmpty) return;
    await _mutateQueue(
      (points) => points
          .where((point) => !synced.contains(point.localUuid))
          .toList(),
    );
  }

  Future<void> markRejected(Iterable<String> localUuids) async {
    final rejected = localUuids.toSet();
    if (rejected.isEmpty) return;
    await _mutateQueue((points) {
      return points.map((point) {
        if (!rejected.contains(point.localUuid)) return point;
        return point.copyWith(syncStatus: RoutePoint.syncRejected);
      }).toList();
    });
  }

  Future<void> markFailed(Iterable<String> localUuids) async {
    final failed = localUuids.toSet();
    if (failed.isEmpty) return;
    await _mutateQueue((points) {
      return points.map((point) {
        if (!failed.contains(point.localUuid)) return point;
        return point.copyWith(syncStatus: RoutePoint.syncFailed);
      }).toList();
    });
  }

  Future<void> markAttendanceRejected(int attendanceId) async {
    await _mutateQueue((points) {
      return points.map((point) {
        if (point.attendanceId != attendanceId ||
            point.syncStatus != RoutePoint.syncPending) {
          return point;
        }
        return point.copyWith(syncStatus: RoutePoint.syncRejected);
      }).toList();
    });
  }

  /// TEST ONLY — removes queued points for one attendance.
  Future<void> clearPointsForAttendance(int attendanceId) async {
    await _mutateQueue(
      (points) =>
          points.where((point) => point.attendanceId != attendanceId).toList(),
    );
  }

  Future<void> clearSession() async {
    await _prefs.remove(_sessionKey);
  }

  Future<void> _mutateQueue(
    List<RoutePoint> Function(List<RoutePoint> current) transform,
  ) async {
    try {
      await _prefs.reload();
    } catch (_) {}
    final updated = transform(allPoints());
    await _persistQueue(updated);
  }

  Future<void> _persistQueue(List<RoutePoint> points) async {
    await _prefs.setString(
      _queueKey,
      jsonEncode(points.map((point) => point.toJson()).toList()),
    );
  }
}