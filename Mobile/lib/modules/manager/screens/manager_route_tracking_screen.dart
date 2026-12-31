import 'package:flutter/material.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../auth/providers/auth_controller.dart';
import '../../director/api/director_api.dart';
import '../../director/screens/director_route_tracking_screen.dart';
import '../api/manager_api.dart';

/// Manager team-scoped route tracking — reuses Director route UI.
class ManagerRouteTrackingScreen extends StatelessWidget {
  const ManagerRouteTrackingScreen({
    super.key,
    required this.auth,
    this.centerId,
    this.filter = 'today',
    this.prefix = 'manager',
  });

  final AuthController auth;
  final int? centerId;
  final String filter;
  final String prefix;

  @override
  Widget build(BuildContext context) {
    final api = ManagerApi(
      ApiClient(SessionStore(), onUnauthorized: auth.sessionExpired).dio,
      prefix: prefix,
    );

    return DirectorRouteTrackingScreen(
      auth: auth,
      title: 'Employee Routes',
      detailPathPrefix: '/$prefix/route-tracking',
      centerId: centerId,
      filter: filter,
      lockSingleCenter: prefix == 'manager',
      listLoader: ({
        required String filter,
        String? status,
        String? date,
        String? dateFrom,
        String? dateTo,
        int? centerId,
        int? employeeId,
        String? search,
      }) async {
        final result = await api.listRouteTracking(
          filter: filter,
          status: status,
          date: date,
          dateFrom: dateFrom,
          dateTo: dateTo,
          centerId: centerId,
          employeeId: employeeId,
          search: search,
        );
        return DirectorRouteTrackingListResult(
          rows: result.rows,
          meta: result.meta,
        );
      },
    );
  }
}

class ManagerRouteMapScreen extends StatelessWidget {
  const ManagerRouteMapScreen({
    super.key,
    required this.auth,
    required this.attendanceId,
    this.prefix = 'manager',
  });

  final AuthController auth;
  final int attendanceId;
  final String prefix;

  @override
  Widget build(BuildContext context) {
    final api = ManagerApi(
      ApiClient(SessionStore(), onUnauthorized: auth.sessionExpired).dio,
      prefix: prefix,
    );

    return DirectorRouteMapScreen(
      auth: auth,
      attendanceId: attendanceId,
      loadRoute: api.getRouteTracking,
    );
  }
}
