import 'models/route_point.dart';
import 'presence_cycle.dart';
import 'presence_event_store.dart';
import 'route_batch_upload_result.dart';
import 'route_point_api.dart';
import 'route_point_store.dart';
import 'route_tracking_log.dart';

typedef InvalidAttendanceHandler =
    Future<void> Function(int attendanceId, String message);

typedef RouteBatchUploader = Future<RouteBatchUploadResult> Function({
  required int attendanceId,
  int? activeAttendanceId,
  required List<RoutePoint> points,
  List<Map<String, dynamic>> presenceEvents,
});

class RoutePointSync {
  RoutePointSync(
    this._store, {
    RoutePointApi? api,
    this.onInvalidAttendance,
    RouteBatchUploader? debugUploader,
  })  : _api = api,
        _debugUploader = debugUploader;

  static const batchSize = 50;
  static const invalidAttendanceMessage =
      'Route points can only be submitted for an active punch-in session';

  final RoutePointStore _store;
  final RoutePointApi? _api;
  final InvalidAttendanceHandler? onInvalidAttendance;
  final RouteBatchUploader? _debugUploader;
  Future<void>? _inFlight;

  Future<void> syncPending({
    int? activeAttendanceId,
    bool allowClosedAttendance = false,
  }) async {
    if (_inFlight != null) return _inFlight!;
    _inFlight = _syncPendingInternal(
      activeAttendanceId: activeAttendanceId,
      allowClosedAttendance: allowClosedAttendance,
    );
    try {
      await _inFlight;
    } finally {
      _inFlight = null;
    }
  }

  bool _isInvalidAttendanceError(String message) {
    final lower = message.toLowerCase();
    return lower.contains('active punch-in session') ||
        lower.contains('does not belong to you') ||
        lower.contains('not configured') ||
        lower.contains('outside the attendance session') ||
        lower.contains('no punch-in');
  }

  void _logQueueStats(String stage) {
    final stats = _store.diagnostics();
    routeTrackingLog(
      '$stage queue: pending=${stats.pending} rejected=${stats.rejected} '
      'failed=${stats.failed} byAttendance=${stats.pendingByAttendance}',
    );
  }

  Future<void> _syncPendingInternal({
    int? activeAttendanceId,
    bool allowClosedAttendance = false,
  }) async {
    try {
      await _prefsReload();
      await _tickPresence();
    } catch (error) {
      routeTrackingLog('Presence tick failed (route sync continues): $error');
    }

    var pending = _store.pointsEligibleForUpload();
    if (pending.isEmpty) {
      routeTrackingLog('Sync skipped: no pending route points');
      return;
    }

    routeTrackingLog(
      'Sync starting: ${pending.length} pending point(s), '
      'activeAttendanceId=$activeAttendanceId '
      'allowClosed=$allowClosedAttendance',
    );
    _logQueueStats('before');

    pending.sort((a, b) => a.recordedAt.compareTo(b.recordedAt));

    final grouped = <int, List<RoutePoint>>{};
    for (final point in pending) {
      grouped.putIfAbsent(point.attendanceId, () => []).add(point);
    }

    final attendanceIds = grouped.keys.toList()..sort();

    for (final uploadAttendanceId in attendanceIds) {
      final points = grouped[uploadAttendanceId]!;

      if (!allowClosedAttendance &&
          activeAttendanceId != null &&
          activeAttendanceId > 0 &&
          uploadAttendanceId != activeAttendanceId) {
        routeTrackingLog(
          'Deferring upload for attendance_id=$uploadAttendanceId '
          '(active=$activeAttendanceId); points kept locally',
        );
        continue;
      }

      routeTrackingLog(
        'Upload queue attendance_id=$uploadAttendanceId count=${points.length}',
      );

      var offset = 0;
      while (offset < points.length) {
        final batch = points.skip(offset).take(batchSize).toList();
        routeTrackingLog(
          'Uploading batch attendance_id=$uploadAttendanceId '
          'count=${batch.length} offset=$offset',
        );
        try {
          final presenceStore = SharedPrefsPresenceEventStore(
            _store.preferences,
          );
          final presenceEvents = presenceStore
              .pendingFor(uploadAttendanceId)
              .map((event) => event.toApi())
              .toList();
          final result = _debugUploader != null
              ? await _debugUploader!(
                  attendanceId: uploadAttendanceId,
                  activeAttendanceId: activeAttendanceId,
                  points: batch,
                  presenceEvents: presenceEvents,
                )
              : await (_api ?? (throw StateError('RoutePointApi missing')))
                  .uploadBatch(
                  attendanceId: uploadAttendanceId,
                  activeAttendanceId: activeAttendanceId,
                  points: batch,
                  presenceEvents: presenceEvents,
                );
          await _applyUploadResult(batch, result);
          await presenceStore.markSynced(
            presenceEvents.map((event) => '${event['local_uuid']}'),
          );
          routeTrackingLog(
            'Upload applied: inserted=${result.inserted} skipped=${result.skipped} '
            'rejected=${result.rejected} removed=${result.acceptedLocalUuids.length}',
          );
        } on RoutePointApiException catch (error) {
          if (_isInvalidAttendanceError(error.message)) {
            routeTrackingLog(
              'Invalid attendance upload rejected: attendanceId=$uploadAttendanceId '
              'message=${error.message}',
            );
            await _store.markAttendanceRejected(uploadAttendanceId);
            await onInvalidAttendance?.call(uploadAttendanceId, error.message);
            _logQueueStats('after-invalid');
            continue;
          }
          await _store.markFailed(batch.map((point) => point.localUuid));
          routeTrackingLog(
            'Upload failed — marked failed for retry: ${error.message}',
          );
          _logQueueStats('after-fail');
          break;
        } catch (error) {
          await _store.markFailed(batch.map((point) => point.localUuid));
          routeTrackingLog('Upload failed — marked failed for retry: $error');
          _logQueueStats('after-fail');
          break;
        }
        offset += batch.length;
      }
    }

    _logQueueStats('after');
  }

  Future<void> _applyUploadResult(
    List<RoutePoint> batch,
    RouteBatchUploadResult result,
  ) async {
    final accepted = result.acceptedLocalUuids.toSet();
    final rejected = result.rejectedLocalUuids.toSet();

    if (accepted.isEmpty && rejected.isEmpty) {
      await _store.markSynced(batch.map((point) => point.localUuid));
      return;
    }

    if (accepted.isNotEmpty) {
      await _store.markSynced(accepted);
    }
    if (rejected.isNotEmpty) {
      await _store.markRejected(rejected);
    }

    final unresolved = batch
        .map((point) => point.localUuid)
        .where((uuid) => !accepted.contains(uuid) && !rejected.contains(uuid))
        .toList();
    if (unresolved.isNotEmpty) {
      await _store.markSynced(unresolved);
    }
  }

  Future<void> _prefsReload() async {
    try {
      await _store.preferences.reload();
    } catch (_) {}
  }

  /// Heartbeat while punched in. After punch out, only flush events already stored.
  Future<void> _tickPresence() async {
    final session = _store.session;
    final presenceStore = SharedPrefsPresenceEventStore(_store.preferences);
    final cycle = PresenceCycle(
      store: presenceStore,
      upload: _api?.uploadHeartbeat ?? (_) async => false,
    );
    if (session != null && session.isActive && session.attendanceId > 0) {
      await cycle.tick(
        attendanceId: session.attendanceId,
        lastLatitude: session.lastLatitude,
        lastLongitude: session.lastLongitude,
      );
      return;
    }

    final attendanceIds = presenceStore
        .pending()
        .map((event) => event.attendanceId)
        .toSet();
    for (final attendanceId in attendanceIds) {
      await cycle.flush(attendanceId: attendanceId, heartbeat: false);
    }
  }
}