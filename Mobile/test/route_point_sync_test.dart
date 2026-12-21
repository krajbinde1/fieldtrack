import 'package:fieldtrack/modules/attendance/route_tracking/models/route_point.dart';
import 'package:fieldtrack/modules/attendance/route_tracking/route_batch_upload_result.dart';
import 'package:fieldtrack/modules/attendance/route_tracking/route_point_api.dart';
import 'package:fieldtrack/modules/attendance/route_tracking/route_point_store.dart';
import 'package:fieldtrack/modules/attendance/route_tracking/route_point_sync.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

RoutePoint _point({
  required String uuid,
  required int attendanceId,
}) {
  return RoutePoint(
    localUuid: uuid,
    attendanceId: attendanceId,
    latitude: 18.52,
    longitude: 73.85,
    recordedAt: '2026-12-21T10:00:00+05:30',
    source: 'test',
  );
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  setUp(() async {
    SharedPreferences.setMockInitialValues({});
  });

  test('retains other attendance queues when syncing active session', () async {
    final prefs = await SharedPreferences.getInstance();
    final store = RoutePointStore(prefs);
    await store.enqueue(_point(uuid: 'old-1', attendanceId: 100));
    await store.enqueue(_point(uuid: 'new-1', attendanceId: 200));

    final sync = RoutePointSync(
      store,
      debugUploader: ({
        required attendanceId,
        activeAttendanceId,
        required points,
        presenceEvents = const [],
      }) async {
        expect(attendanceId, 200);
        return RouteBatchUploadResult(
          inserted: points.length,
          skipped: 0,
          rejected: 0,
          acceptedLocalUuids: points.map((p) => p.localUuid).toList(),
          rejectedLocalUuids: const [],
        );
      },
    );

    await sync.syncPending(activeAttendanceId: 200);

    expect(store.pendingPoints().map((p) => p.localUuid), ['old-1']);
    expect(store.pendingPoints().single.attendanceId, 100);
  });

  test('uploads closed attendance batches when allowClosedAttendance is true', () async {
    final prefs = await SharedPreferences.getInstance();
    final store = RoutePointStore(prefs);
    await store.enqueue(_point(uuid: 'closed-1', attendanceId: 50));

    final sync = RoutePointSync(
      store,
      debugUploader: ({
        required attendanceId,
        activeAttendanceId,
        required points,
        presenceEvents = const [],
      }) async {
        return RouteBatchUploadResult(
          inserted: 1,
          skipped: 0,
          rejected: 0,
          acceptedLocalUuids: ['closed-1'],
          rejectedLocalUuids: const [],
        );
      },
    );

    await sync.syncPending(activeAttendanceId: 999, allowClosedAttendance: true);
    expect(store.pendingPoints(), isEmpty);
  });

  test('one failed batch does not block another attendance upload', () async {
    final prefs = await SharedPreferences.getInstance();
    final store = RoutePointStore(prefs);
    await store.enqueue(_point(uuid: 'a-fail', attendanceId: 1));
    await store.enqueue(_point(uuid: 'b-ok', attendanceId: 2));

    final sync = RoutePointSync(
      store,
      debugUploader: ({
        required attendanceId,
        activeAttendanceId,
        required points,
        presenceEvents = const [],
      }) async {
        if (attendanceId == 1) {
          throw const RoutePointApiException('offline');
        }
        return RouteBatchUploadResult(
          inserted: 1,
          skipped: 0,
          rejected: 0,
          acceptedLocalUuids: ['b-ok'],
          rejectedLocalUuids: const [],
        );
      },
    );

    await sync.syncPending(allowClosedAttendance: true);

    expect(
      store.allPoints().singleWhere((p) => p.localUuid == 'a-fail').syncStatus,
      RoutePoint.syncFailed,
    );
    expect(store.pendingPoints(), isEmpty);
  });

  test('duplicate uploads remove local points when server accepts uuid', () async {
    final prefs = await SharedPreferences.getInstance();
    final store = RoutePointStore(prefs);
    await store.enqueue(_point(uuid: 'dup-1', attendanceId: 7));

    final sync = RoutePointSync(
      store,
      debugUploader: ({
        required attendanceId,
        activeAttendanceId,
        required points,
        presenceEvents = const [],
      }) async {
        return const RouteBatchUploadResult(
          inserted: 0,
          skipped: 1,
          rejected: 0,
          acceptedLocalUuids: ['dup-1'],
          rejectedLocalUuids: [],
        );
      },
    );

    await sync.syncPending(allowClosedAttendance: true);
    expect(store.allPoints(), isEmpty);
  });

  test('enqueue merges without dropping existing queue entries', () async {
    final prefs = await SharedPreferences.getInstance();
    final store = RoutePointStore(prefs);
    await store.enqueue(_point(uuid: 'keep', attendanceId: 3));
    await store.enqueue(_point(uuid: 'add', attendanceId: 3));

    expect(store.pendingPoints(), hasLength(2));
  });
}