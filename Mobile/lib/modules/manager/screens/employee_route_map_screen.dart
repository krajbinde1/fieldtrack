import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:google_maps_flutter/google_maps_flutter.dart';
import 'package:intl/intl.dart';
import 'package:webview_flutter/webview_flutter.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_errors.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/maps/google_maps_availability.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/role_shell_widgets.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/manager_api.dart';
import '../route_place_lookup.dart';

enum _RouteViewMode { preview, playback }

enum _RouteMapType { normal, satellite, hybrid }

class ManagerTeamRouteMapScreen extends StatefulWidget {
  const ManagerTeamRouteMapScreen({
    super.key,
    required this.auth,
    required this.attendanceId,
    this.loadRoute,
  });

  final AuthController auth;
  final int attendanceId;
  final Future<Map<String, dynamic>> Function(int attendanceId)? loadRoute;

  @override
  State<ManagerTeamRouteMapScreen> createState() => _ManagerTeamRouteMapScreenState();
}

class _RoutePoint {
  const _RoutePoint({
    required this.lat,
    required this.lng,
    required this.at,
    required this.gapBefore,
    required this.distanceKm,
  });

  final double lat;
  final double lng;
  final DateTime at;
  final bool gapBefore;
  final double distanceKm;
}

class _ManagerTeamRouteMapScreenState extends State<ManagerTeamRouteMapScreen> {
  static const _speeds = [1, 2, 5, 10, 20, 50, 100];
  static const _followZoom = 16.5;

  late Future<Map<String, dynamic>> _future;
  WebViewController? _osmController;
  GoogleMapController? _googleController;
  Timer? _refreshTimer;
  Timer? _playTimer;
  Timer? _clockTimer;
  Map<String, dynamic>? _latestData;
  List<_RoutePoint> _points = const [];
  List<Map<String, dynamic>> _stops = const [];
  final RoutePlaceLookup _places = RoutePlaceLookup();
  final Map<int, RoutePlace?> _stopPlaces = {};
  RoutePlace? _currentPlace;
  int? _geocodedIndex;
  bool _geocodeBusy = false;
  int _rawPointCount = 0;
  bool _mapReady = false;
  bool _googleConfigured = false;
  bool _mapsResolved = false;
  bool _playing = false;
  bool _follow = true;
  bool _showRemaining = false;
  bool _fullscreen = false;
  _RouteViewMode _mode = _RouteViewMode.preview;
  _RouteMapType _mapType = _RouteMapType.normal;
  int _speed = 10;
  int _playheadMs = 0;
  int? _selectedStop;
  DateTime _wallNow = DateTime.now();
  DateTime? _lastTick;
  CameraPosition? _savedCamera;
  double _currentZoom = _followZoom;
  bool _programmaticCamera = false;

  ManagerApi get _api => ManagerApi(
        ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio,
      );

  bool get _useGoogleMaps => _googleConfigured;

  @override
  void initState() {
    super.initState();
    SystemChrome.setPreferredOrientations(DeviceOrientation.values);
    _future = _bootstrap();
    _clockTimer = Timer.periodic(const Duration(seconds: 1), (_) {
      if (!mounted) return;
      setState(() => _wallNow = DateTime.now());
    });
  }

  @override
  void dispose() {
    _refreshTimer?.cancel();
    _playTimer?.cancel();
    _clockTimer?.cancel();
    _googleController?.dispose();
    SystemChrome.setPreferredOrientations(const []);
    super.dispose();
  }

  Future<Map<String, dynamic>> _bootstrap() async {
    _googleConfigured = await GoogleMapsAvailability.isConfigured();
    _mapsResolved = true;
    return _load();
  }

  Future<Map<String, dynamic>> _load({bool silent = false}) async {
    final data = widget.loadRoute != null
        ? await widget.loadRoute!(widget.attendanceId)
        : await _api.getTeamAttendance(widget.attendanceId);
    if (!mounted) return data;
    _latestData = data;
    final rawCount = ((data['route_points'] as List?) ?? const []).length;
    final points = _parsePoints(data);
    final stops = ((data['stops'] as List?) ?? const [])
        .whereType<Map>()
        .map((item) => Map<String, dynamic>.from(item))
        .toList();
    final rebuild = (!_useGoogleMaps && _osmController == null) ||
        rawCount != _rawPointCount ||
        points.length != _points.length;
    _points = points;
    _stops = stops;
    _rawPointCount = rawCount;
    if (rebuild && !_useGoogleMaps) {
      _setupOsmController(data);
    } else if (silent && !_useGoogleMaps) {
      await _pushLive(data);
      if (mounted) setState(() {});
    } else if (mounted) {
      setState(() {});
      if (_mapReady) await _syncMap(fitPreview: _mode == _RouteViewMode.preview);
    }
    _syncRefresh(data);
    unawaited(_resolveStopPlaces());
    unawaited(_resolveCurrentPlace());
    return data;
  }

  List<_RoutePoint> _parsePoints(Map<String, dynamic> data) {
    final source = ((data['map_points'] as List?) ?? (data['route_points'] as List?) ?? const []);
    final points = <_RoutePoint>[];
    for (final item in source.whereType<Map>()) {
      final lat = double.tryParse('${item['latitude']}');
      final lng = double.tryParse('${item['longitude']}');
      final at = DateTime.tryParse('${item['recorded_at'] ?? ''}');
      if (lat == null || lng == null || at == null) continue;
      points.add(_RoutePoint(
        lat: lat,
        lng: lng,
        at: at.toUtc(),
        gapBefore: item['gap_before'] == true,
        distanceKm: double.tryParse('${item['distance_km'] ?? ''}') ?? 0,
      ));
    }
    points.sort((a, b) => a.at.compareTo(b.at));
    return points;
  }

  void _syncRefresh(Map<String, dynamic> data) {
    final live = _asMap(data['live']);
    final attendance = _asMap(data['attendance']);
    final active = live['tracking_active'] == true ||
        attendance['display_status']?.toString() == 'Active';
    if (active) {
      _refreshTimer ??= Timer.periodic(const Duration(seconds: 15), (_) async {
        try {
          await _load(silent: true);
        } catch (_) {}
      });
    } else {
      _refreshTimer?.cancel();
      _refreshTimer = null;
    }
  }

  void _setupOsmController(Map<String, dynamic> data) {
    final attendance = _asMap(data['attendance']);
    final live = _asMap(data['live']);
    final html = _buildLeafletHtml(
      points: _points,
      stops: _stops,
      punchIn: _asMap(attendance['punch_in']),
      punchOut: _asMap(attendance['punch_out']),
      live: live,
    );
    final controller = WebViewController()
      ..setJavaScriptMode(JavaScriptMode.unrestricted)
      ..addJavaScriptChannel(
        'RouteMap',
        onMessageReceived: (message) {
          if (message.message == 'userpan' && mounted) {
            setState(() => _follow = false);
          }
          if (message.message == 'ready') {
            _mapReady = true;
            _syncMap(fitPreview: true);
          }
        },
      )
      ..setNavigationDelegate(NavigationDelegate(onPageFinished: (_) {
        _mapReady = true;
        _syncMap(fitPreview: true);
      }))
      ..loadHtmlString(html);
    setState(() {
      _osmController = controller;
      _mapReady = false;
    });
  }

  Future<void> _pushLive(Map<String, dynamic> data) async {
    final live = _asMap(data['live']);
    final lat = double.tryParse('${live['latitude'] ?? ''}');
    final lng = double.tryParse('${live['longitude'] ?? ''}');
    if (lat == null || lng == null) return;
    final isLive = live['is_live'] == true;
    if (_useGoogleMaps) {
      if (mounted) setState(() {});
      return;
    }
    if (_osmController == null) return;
    await _osmController!.runJavaScript(
      'window.setLive && window.setLive($lat, $lng, ${isLive ? 'true' : 'false'});',
    );
  }

  Map<String, dynamic> _asMap(Object? value) {
    if (value is Map) return Map<String, dynamic>.from(value);
    return const {};
  }

  bool get _playbackEnabled {
    final data = _latestData;
    if (data == null || _points.length < 2) return false;
    final live = _asMap(data['live']);
    final attendance = _asMap(data['attendance']);
    final active = live['tracking_active'] == true ||
        attendance['display_status']?.toString() == 'Active';
    return !active;
  }

  bool get _inPlayback => _playbackEnabled && _mode == _RouteViewMode.playback;

  int get _durationMs {
    if (_points.length < 2) return 1;
    return _points.last.at.difference(_points.first.at).inMilliseconds.clamp(1, 1 << 30);
  }

  DateTime get _playbackAt {
    if (_points.isEmpty) return DateTime.now().toUtc();
    return _points.first.at.add(Duration(milliseconds: _playheadMs));
  }

  int _indexAt(DateTime at) {
    var index = 0;
    for (var i = 0; i < _points.length; i++) {
      if (!_points[i].at.isAfter(at)) {
        index = i;
      } else {
        break;
      }
    }
    return index;
  }

  ({double lat, double lng, double distanceKm, int index}) _sample() {
    if (_points.isEmpty) {
      return (lat: 0, lng: 0, distanceKm: 0, index: 0);
    }
    if (!_inPlayback) {
      final last = _points.last;
      return (lat: last.lat, lng: last.lng, distanceKm: last.distanceKm, index: _points.length - 1);
    }
    final at = _playbackAt;
    final index = _indexAt(at);
    final current = _points[index];
    if (index >= _points.length - 1) {
      return (lat: current.lat, lng: current.lng, distanceKm: current.distanceKm, index: index);
    }
    final next = _points[index + 1];
    if (next.gapBefore) {
      return (lat: current.lat, lng: current.lng, distanceKm: current.distanceKm, index: index);
    }
    final span = next.at.difference(current.at).inMilliseconds;
    if (span <= 0) {
      return (lat: current.lat, lng: current.lng, distanceKm: current.distanceKm, index: index);
    }
    final ratio = (at.difference(current.at).inMilliseconds / span).clamp(0.0, 1.0);
    return (
      lat: current.lat + (next.lat - current.lat) * ratio,
      lng: current.lng + (next.lng - current.lng) * ratio,
      distanceKm: current.distanceKm + (next.distanceKm - current.distanceKm) * ratio,
      index: index,
    );
  }

  List<List<List<double>>> _segmentsThrough(int index, {required bool travelled, double? lat, double? lng}) {
    final segments = <List<List<double>>>[];
    var current = <List<double>>[];
    final end = travelled ? index : _points.length - 1;
    final start = travelled ? 0 : index;
    for (var i = start; i <= end && i < _points.length; i++) {
      if (i > start && _points[i].gapBefore && current.isNotEmpty) {
        segments.add(current);
        current = <List<double>>[];
      }
      current.add([_points[i].lat, _points[i].lng]);
    }
    if (travelled && lat != null && lng != null && current.isNotEmpty) {
      final last = current.last;
      if (last[0] != lat || last[1] != lng) current.add([lat, lng]);
    }
    if (current.length > 1) segments.add(current);
    return segments;
  }

  List<List<List<double>>> _previewSegments() =>
      _segmentsThrough(_points.isEmpty ? 0 : _points.length - 1, travelled: true);

  Future<void> _syncMap({bool fitPreview = false}) async {
    if (_points.isEmpty) return;
    final sample = _sample();
    unawaited(_resolveCurrentPlace());
    if (_useGoogleMaps) {
      if (mounted) setState(() {});
      await _syncGoogleCamera(sample, fitPreview: fitPreview);
      return;
    }
    final controller = _osmController;
    if (controller == null || !_mapReady) return;
    final preview = !_inPlayback;
    final travelled = preview
        ? _previewSegments()
        : _segmentsThrough(sample.index, travelled: true, lat: sample.lat, lng: sample.lng);
    final remaining = _inPlayback && _showRemaining
        ? _segmentsThrough(sample.index, travelled: false)
        : <List<List<double>>>[];
    final payload = jsonEncode({
      'lat': sample.lat,
      'lng': sample.lng,
      'follow': _inPlayback && _follow,
      'travelled': travelled,
      'remaining': remaining,
      'showMarker': _inPlayback,
      'stopIndex': _selectedStop,
      'fitPreview': fitPreview && preview,
      'preview': preview,
    });
    await controller.runJavaScript('window.applyPlayback && window.applyPlayback($payload);');
  }

  Future<void> _syncGoogleCamera(
    ({double lat, double lng, double distanceKm, int index}) sample, {
    required bool fitPreview,
  }) async {
    final controller = _googleController;
    if (controller == null) return;
    if (fitPreview && !_inPlayback) {
      await _fitGoogleBounds();
      return;
    }
    if (_inPlayback && _follow) {
      final zoom = _currentZoom < 15 ? _followZoom : _currentZoom;
      _programmaticCamera = true;
      await controller.moveCamera(
        CameraUpdate.newLatLngZoom(LatLng(sample.lat, sample.lng), zoom),
      );
    }
  }

  Future<void> _fitGoogleBounds() async {
    final controller = _googleController;
    if (controller == null || _points.isEmpty) return;
    _programmaticCamera = true;
    if (_points.length == 1) {
      await controller.moveCamera(
        CameraUpdate.newLatLngZoom(LatLng(_points.first.lat, _points.first.lng), _followZoom),
      );
      return;
    }
    var minLat = _points.first.lat;
    var maxLat = _points.first.lat;
    var minLng = _points.first.lng;
    var maxLng = _points.first.lng;
    for (final point in _points) {
      if (point.lat < minLat) minLat = point.lat;
      if (point.lat > maxLat) maxLat = point.lat;
      if (point.lng < minLng) minLng = point.lng;
      if (point.lng > maxLng) maxLng = point.lng;
    }
    if ((maxLat - minLat).abs() < 0.0002 && (maxLng - minLng).abs() < 0.0002) {
      await controller.moveCamera(
        CameraUpdate.newLatLngZoom(LatLng(_points.first.lat, _points.first.lng), _followZoom),
      );
      return;
    }
    await controller.moveCamera(
      CameraUpdate.newLatLngBounds(
        LatLngBounds(
          southwest: LatLng(minLat, minLng),
          northeast: LatLng(maxLat, maxLng),
        ),
        56,
      ),
    );
  }

  void _play() {
    if (!_playbackEnabled) return;
    if (_mode == _RouteViewMode.preview) {
      _mode = _RouteViewMode.playback;
      _playheadMs = 0;
      _follow = true;
      _selectedStop = null;
    } else if (_playheadMs >= _durationMs) {
      _playheadMs = 0;
    }
    _playing = true;
    _lastTick = DateTime.now();
    _playTimer?.cancel();
    _playTimer = Timer.periodic(const Duration(milliseconds: 100), (_) {
      if (!_playing || !mounted) return;
      final now = DateTime.now();
      final elapsed = now.difference(_lastTick ?? now).inMilliseconds;
      _lastTick = now;
      setState(() {
        _playheadMs = (_playheadMs + elapsed * _speed).clamp(0, _durationMs);
        if (_playheadMs >= _durationMs) {
          _playing = false;
          _playTimer?.cancel();
        }
      });
      _syncMap();
    });
    setState(() {});
    _syncMap();
  }

  void _pause() {
    _playing = false;
    _playTimer?.cancel();
    setState(() {});
  }

  void _restart() {
    _pause();
    setState(() {
      _mode = _RouteViewMode.playback;
      _playheadMs = 0;
      _selectedStop = null;
      _follow = true;
    });
    _syncMap();
  }

  void _showFullRoute() {
    _pause();
    setState(() {
      _mode = _RouteViewMode.preview;
      _selectedStop = null;
    });
    _syncMap(fitPreview: true);
  }

  void _seek(double value) {
    _pause();
    setState(() {
      _mode = _RouteViewMode.playback;
      _playheadMs = ((value / 1000) * _durationMs).round();
    });
    _syncMap();
  }

  Future<void> _focusStop(int index) async {
    if (index < 0 || index >= _stops.length) return;
    final stop = _stops[index];
    final start = DateTime.tryParse('${stop['start_time'] ?? ''}');
    setState(() {
      _selectedStop = index;
      _follow = false;
      if (_playbackEnabled) {
        _mode = _RouteViewMode.playback;
      }
      if (start != null && _points.isNotEmpty) {
        _playheadMs = start.toUtc().difference(_points.first.at).inMilliseconds.clamp(0, _durationMs);
      }
    });
    _pause();
    await _syncMap();
    final lat = double.tryParse('${stop['latitude'] ?? ''}');
    final lng = double.tryParse('${stop['longitude'] ?? ''}');
    if (lat == null || lng == null) return;
    if (_useGoogleMaps) {
      _programmaticCamera = true;
      await _googleController?.animateCamera(
        CameraUpdate.newLatLngZoom(LatLng(lat, lng), 17),
      );
      return;
    }
    await _osmController?.runJavaScript('window.focusStoppage && window.focusStoppage($index, $lat, $lng);');
  }

  Future<void> _recenter() async {
    setState(() => _follow = true);
    if (_useGoogleMaps) {
      final sample = _sample();
      final target = _inPlayback
          ? LatLng(sample.lat, sample.lng)
          : (_points.isEmpty ? null : LatLng(_points.last.lat, _points.last.lng));
      if (!_inPlayback) {
        await _fitGoogleBounds();
        return;
      }
      if (target != null) {
        _programmaticCamera = true;
        await _googleController?.animateCamera(
          CameraUpdate.newLatLngZoom(target, _currentZoom < 15 ? _followZoom : _currentZoom),
        );
      }
      return;
    }
    await _osmController?.runJavaScript('window.recenter && window.recenter();');
    await _syncMap(fitPreview: !_inPlayback);
  }

  Future<void> _toggleFullscreen() async {
    setState(() => _fullscreen = !_fullscreen);
    await Future<void>.delayed(const Duration(milliseconds: 50));
    if (!_useGoogleMaps) {
      await _osmController?.runJavaScript('window.invalidateMap && window.invalidateMap();');
    }
    await _syncMap(fitPreview: !_inPlayback);
  }

  Future<void> _zoomBy(double delta) async {
    if (_useGoogleMaps) {
      final next = (_currentZoom + delta).clamp(3.0, 20.0);
      _currentZoom = next;
      _programmaticCamera = true;
      await _googleController?.animateCamera(CameraUpdate.zoomTo(next));
      return;
    }
    await _osmController?.runJavaScript(
      delta > 0 ? 'window.zoomIn && window.zoomIn();' : 'window.zoomOut && window.zoomOut();',
    );
  }

  Future<void> _setMapType(_RouteMapType type) async {
    if (!_useGoogleMaps && type != _RouteMapType.normal) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Satellite and Hybrid maps need Google Maps configuration.')),
      );
      return;
    }
    setState(() => _mapType = type);
    await _syncMap();
  }

  Future<void> _resolveStopPlaces() async {
    for (var i = 0; i < _stops.length; i++) {
      final lat = double.tryParse('${_stops[i]['latitude'] ?? ''}');
      final lng = double.tryParse('${_stops[i]['longitude'] ?? ''}');
      if (lat == null || lng == null) continue;
      final place = await _places.resolve(lat, lng);
      if (!mounted) return;
      setState(() => _stopPlaces[i] = place);
    }
  }

  Future<void> _resolveCurrentPlace() async {
    if (_points.isEmpty || _geocodeBusy) return;
    final sample = _sample();
    if (_geocodedIndex == sample.index) return;
    _geocodeBusy = true;
    _geocodedIndex = sample.index;
    final place = await _places.resolve(sample.lat, sample.lng);
    if (!mounted) return;
    setState(() {
      _currentPlace = place;
      _geocodeBusy = false;
    });
  }

  String _istTime(Object? value) {
    final parsed = value is DateTime ? value : DateTime.tryParse('${value ?? ''}');
    if (parsed == null) return '—';
    final ist = parsed.toUtc().add(const Duration(hours: 5, minutes: 30));
    return DateFormat('hh:mm a').format(DateTime(ist.year, ist.month, ist.day, ist.hour, ist.minute));
  }

  String _istDateTime(Object? value) {
    final parsed = value is DateTime ? value : DateTime.tryParse('${value ?? ''}');
    if (parsed == null) return '—';
    final ist = parsed.toUtc().add(const Duration(hours: 5, minutes: 30));
    return DateFormat('dd MMM yyyy, hh:mm a').format(
      DateTime(ist.year, ist.month, ist.day, ist.hour, ist.minute),
    );
  }

  String _durationLabel(Duration value) {
    final minutes = value.inMinutes;
    if (minutes < 60) return '${minutes}m';
    return '${minutes ~/ 60}h ${minutes % 60}m';
  }

  String _stopDuration(Map<String, dynamic> stop) {
    final start = DateTime.tryParse('${stop['start_time'] ?? ''}');
    final end = DateTime.tryParse('${stop['end_time'] ?? ''}');
    if (start != null && end != null) {
      return _durationLabel(end.difference(start));
    }
    return stop['duration_label']?.toString() ?? '${stop['duration_minutes'] ?? 0}m';
  }

  String _stopLocation(int index, Map<String, dynamic> stop) {
    final place = _stopPlaces[index];
    if (place?.hasAddress == true) return place!.address!;
    final location = stop['location']?.toString().trim() ?? '';
    final lat = double.tryParse('${stop['latitude'] ?? ''}');
    final lng = double.tryParse('${stop['longitude'] ?? ''}');
    if (location.isNotEmpty && location != 'Unknown location' && !_looksLikeCoordinates(location)) {
      return location;
    }
    return coordinateLabel(lat, lng);
  }

  bool _looksLikeCoordinates(String value) {
    return RegExp(r'^-?\d+(\.\d+)?,\s*-?\d+(\.\d+)?$').hasMatch(value);
  }

  String _currentLocationLabel() {
    if (_currentPlace?.hasAddress == true) return _currentPlace!.address!;
    final sample = _sample();
    if (_points.isEmpty) return 'Location unavailable';
    return coordinateLabel(sample.lat, sample.lng);
  }

  MapType get _googleMapType => switch (_mapType) {
        _RouteMapType.satellite => MapType.satellite,
        _RouteMapType.hybrid => MapType.hybrid,
        _RouteMapType.normal => MapType.normal,
      };

  Set<Polyline> _googlePolylines() {
    final sample = _sample();
    final preview = !_inPlayback;
    final travelled = preview
        ? _previewSegments()
        : _segmentsThrough(sample.index, travelled: true, lat: sample.lat, lng: sample.lng);
    final remaining = _inPlayback && _showRemaining
        ? _segmentsThrough(sample.index, travelled: false)
        : <List<List<double>>>[];
    final lines = <Polyline>{};
    for (var i = 0; i < travelled.length; i++) {
      lines.add(Polyline(
        polylineId: PolylineId('travelled-$i'),
        points: [for (final point in travelled[i]) LatLng(point[0], point[1])],
        color: const Color(0xFF15803D),
        width: 5,
      ));
    }
    for (var i = 0; i < remaining.length; i++) {
      lines.add(Polyline(
        polylineId: PolylineId('remaining-$i'),
        points: [for (final point in remaining[i]) LatLng(point[0], point[1])],
        color: const Color(0xFF94A3B8),
        width: 3,
        patterns: [PatternItem.dash(18), PatternItem.gap(12)],
      ));
    }
    return lines;
  }

  Set<Marker> _googleMarkers(Map<String, dynamic> data) {
    final attendance = _asMap(data['attendance']);
    final punchIn = _asMap(attendance['punch_in']);
    final punchOut = _asMap(attendance['punch_out']);
    final live = _asMap(data['live']);
    final markers = <Marker>{};
    final startLat = double.tryParse('${punchIn['latitude'] ?? ''}') ?? (_points.isEmpty ? null : _points.first.lat);
    final startLng = double.tryParse('${punchIn['longitude'] ?? ''}') ?? (_points.isEmpty ? null : _points.first.lng);
    final endLat = double.tryParse('${punchOut['latitude'] ?? ''}') ?? (_points.isEmpty ? null : _points.last.lat);
    final endLng = double.tryParse('${punchOut['longitude'] ?? ''}') ?? (_points.isEmpty ? null : _points.last.lng);
    if (startLat != null && startLng != null) {
      markers.add(Marker(
        markerId: const MarkerId('start'),
        position: LatLng(startLat, startLng),
        infoWindow: const InfoWindow(title: 'Start'),
        icon: BitmapDescriptor.defaultMarkerWithHue(BitmapDescriptor.hueGreen),
      ));
    }
    if (endLat != null && endLng != null && _points.length > 1) {
      markers.add(Marker(
        markerId: const MarkerId('end'),
        position: LatLng(endLat, endLng),
        infoWindow: const InfoWindow(title: 'End'),
        icon: BitmapDescriptor.defaultMarkerWithHue(BitmapDescriptor.hueRed),
      ));
    }
    for (var i = 0; i < _stops.length; i++) {
      final lat = double.tryParse('${_stops[i]['latitude'] ?? ''}');
      final lng = double.tryParse('${_stops[i]['longitude'] ?? ''}');
      if (lat == null || lng == null) continue;
      markers.add(Marker(
        markerId: MarkerId('stop-$i'),
        position: LatLng(lat, lng),
        infoWindow: InfoWindow(title: 'Stoppage S${i + 1}', snippet: _stopLocation(i, _stops[i])),
        icon: BitmapDescriptor.defaultMarkerWithHue(
          _selectedStop == i ? BitmapDescriptor.hueOrange : BitmapDescriptor.hueYellow,
        ),
        zIndexInt: _selectedStop == i ? 3 : 2,
      ));
    }
    if (_inPlayback) {
      final sample = _sample();
      markers.add(Marker(
        markerId: const MarkerId('playback'),
        position: LatLng(sample.lat, sample.lng),
        infoWindow: InfoWindow(title: 'Playback', snippet: _istTime(_playbackAt)),
        icon: BitmapDescriptor.defaultMarkerWithHue(BitmapDescriptor.hueAzure),
        zIndexInt: 4,
      ));
    } else {
      final liveLat = double.tryParse('${live['latitude'] ?? ''}');
      final liveLng = double.tryParse('${live['longitude'] ?? ''}');
      if (liveLat != null && liveLng != null) {
        markers.add(Marker(
          markerId: const MarkerId('live'),
          position: LatLng(liveLat, liveLng),
          infoWindow: InfoWindow(title: live['is_live'] == true ? 'Live' : 'Last GPS'),
          icon: BitmapDescriptor.defaultMarkerWithHue(
            live['is_live'] == true ? BitmapDescriptor.hueAzure : BitmapDescriptor.hueOrange,
          ),
        ));
      }
    }
    return markers;
  }

  String _buildLeafletHtml({
    required List<_RoutePoint> points,
    required List<Map<String, dynamic>> stops,
    required Map<String, dynamic> punchIn,
    required Map<String, dynamic> punchOut,
    required Map<String, dynamic> live,
  }) {
    final encodedPoints = jsonEncode([
      for (final point in points) [point.lat, point.lng],
    ]);
    final center = points.isNotEmpty ? [points.first.lat, points.first.lng] : [19.8762, 75.3433];
    final stopPayload = <Map<String, dynamic>>[];
    for (var i = 0; i < stops.length; i++) {
      final lat = double.tryParse('${stops[i]['latitude']}');
      final lng = double.tryParse('${stops[i]['longitude']}');
      if (lat == null || lng == null) continue;
      stopPayload.add({'index': i, 'label': 'S${i + 1}', 'lat': lat, 'lng': lng});
    }
    final punchInLat = punchIn['latitude'] ?? (points.isEmpty ? null : points.first.lat);
    final punchInLng = punchIn['longitude'] ?? (points.isEmpty ? null : points.first.lng);
    final punchOutLat = punchOut['latitude'] ?? (points.length < 2 ? null : points.last.lat);
    final punchOutLng = punchOut['longitude'] ?? (points.length < 2 ? null : points.last.lng);
    final latestLat = double.tryParse('${live['latitude'] ?? ''}');
    final latestLng = double.tryParse('${live['longitude'] ?? ''}');
    final isLive = live['is_live'] == true;

    return '''
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <style>
    html, body, #map { height: 100%; margin: 0; }
    .ep-pin { width: 22px; height: 22px; border-radius: 999px; color: #fff; font: 700 10px/22px sans-serif; text-align: center; border: 2px solid #fff; box-shadow: 0 1px 4px rgba(0,0,0,.35); }
    .ep-start { background: #16a34a; }
    .ep-end { background: #dc2626; }
    .ep-live { background: #2563eb; }
    .ep-stale { background: #b45309; }
    .ep-stop { background: #ea580c; width: 26px; height: 26px; line-height: 26px; }
    .ep-stop-on { background: #9a3412; box-shadow: 0 0 0 3px rgba(234,88,12,.35); }
  </style>
</head>
<body>
  <div id="map"></div>
  <script>
    const map = L.map('map', { zoomControl: true }).setView([${center[0]}, ${center[1]}], 16);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
    const fitPoints = $encodedPoints;
    function fitRoute() {
      if (fitPoints.length > 1) {
        map.fitBounds(L.latLngBounds(fitPoints), { padding: [28, 28], maxZoom: 17 });
      } else if (fitPoints.length === 1) {
        map.setView(fitPoints[0], 16);
      }
    }
    fitRoute();
    function endpointIcon(kind, label) {
      return L.divIcon({ className: '', html: '<div class="ep-pin ' + kind + '">' + label + '</div>', iconSize: [22, 22], iconAnchor: [11, 11] });
    }
    function stopIcon(label, selected) {
      return L.divIcon({ className: '', html: '<div class="ep-pin ep-stop' + (selected ? ' ep-stop-on' : '') + '">' + label + '</div>', iconSize: [26, 26], iconAnchor: [13, 13] });
    }
    ${punchInLat != null && punchInLng != null ? "L.marker([$punchInLat, $punchInLng], { icon: endpointIcon('ep-start', ''), zIndexOffset: 700 }).addTo(map).bindPopup('<strong>Start</strong>');" : ''}
    ${punchOutLat != null && punchOutLng != null ? "L.marker([$punchOutLat, $punchOutLng], { icon: endpointIcon('ep-end', ''), zIndexOffset: 700 }).addTo(map).bindPopup('<strong>End</strong>');" : ''}
    let liveMarker = null;
    window.setLive = function(lat, lng, isLive) {
      const icon = endpointIcon(isLive ? 'ep-live' : 'ep-stale', '');
      if (!liveMarker) liveMarker = L.marker([lat, lng], { icon: icon, zIndexOffset: 800 }).addTo(map);
      else { liveMarker.setLatLng([lat, lng]); liveMarker.setIcon(icon); }
    };
    ${latestLat != null && latestLng != null ? 'window.setLive($latestLat, $latestLng, ${isLive ? 'true' : 'false'});' : ''}
    window.__stopMarkers = [];
    const stops = ${jsonEncode(stopPayload)};
    stops.forEach(function(stop) {
      const marker = L.marker([stop.lat, stop.lng], { icon: stopIcon(stop.label, false), zIndexOffset: 500 }).addTo(map);
      marker.bindPopup('<strong>Stoppage ' + stop.label + '</strong>');
      window.__stopMarkers[stop.index] = marker;
    });
    let travelledLayers = [];
    let remainingLayers = [];
    let playbackMarker = null;
    let follow = true;
    function clearLayers(layers) { layers.forEach(function(layer) { map.removeLayer(layer); }); layers.length = 0; }
    function drawSegments(segments, style, bucket) {
      clearLayers(bucket);
      (segments || []).forEach(function(segment) {
        if (!segment || segment.length < 2) return;
        bucket.push(L.polyline(segment, style).addTo(map));
      });
    }
    window.applyPlayback = function(payload) {
      follow = !!payload.follow;
      drawSegments(payload.remaining, { color: '#94a3b8', weight: 3, dashArray: '6 8', opacity: 0.7 }, remainingLayers);
      drawSegments(payload.travelled, { color: '#15803d', weight: 5, opacity: 1 }, travelledLayers);
      if (payload.showMarker) {
        if (!playbackMarker) {
          playbackMarker = L.marker([payload.lat, payload.lng], { icon: endpointIcon('ep-live', ''), zIndexOffset: 900 }).addTo(map);
        } else {
          playbackMarker.setLatLng([payload.lat, payload.lng]);
        }
        if (follow) {
          const zoom = Math.max(map.getZoom(), 16);
          map.setView([payload.lat, payload.lng], zoom, { animate: false });
        }
      } else if (playbackMarker) {
        map.removeLayer(playbackMarker);
        playbackMarker = null;
      }
      if (payload.fitPreview) fitRoute();
      stops.forEach(function(stop) {
        const marker = window.__stopMarkers[stop.index];
        if (marker) marker.setIcon(stopIcon(stop.label, payload.stopIndex === stop.index));
      });
    };
    window.focusStoppage = function(index, lat, lng) {
      follow = false;
      map.setView([lat, lng], Math.max(map.getZoom(), 17), { animate: true });
      const marker = window.__stopMarkers[index];
      if (marker) marker.openPopup();
    };
    window.recenter = function() { follow = true; };
    window.zoomIn = function() { map.zoomIn(); };
    window.zoomOut = function() { map.zoomOut(); };
    window.invalidateMap = function() { map.invalidateSize(); };
    map.on('dragstart', function() {
      follow = false;
      if (window.RouteMap) RouteMap.postMessage('userpan');
    });
    if (window.RouteMap) RouteMap.postMessage('ready');
  </script>
</body>
</html>
''';
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: _fullscreen ? null : RoleAppBar(title: 'Employee Route', auth: widget.auth),
      body: FutureBuilder<Map<String, dynamic>>(
        future: _future,
        builder: (context, snapshot) {
          if ((snapshot.connectionState == ConnectionState.waiting && _latestData == null) || !_mapsResolved) {
            return const PgLoadingState();
          }
          if (snapshot.hasError) {
            return PgErrorState(
              message: errorMessage(snapshot.error),
              onRetry: () async {
                setState(() => _future = _load());
                await _future;
              },
            );
          }
          final data = _latestData ?? snapshot.data!;
          if (!_useGoogleMaps && _osmController == null) {
            return const PgEmptyState(
              message: 'No GPS points were recorded for this route session.',
              icon: Icon(Icons.map_outlined),
            );
          }
          return SafeArea(
            top: _fullscreen,
            child: LayoutBuilder(
              builder: (context, constraints) {
                final landscape = constraints.maxWidth > constraints.maxHeight;
                final map = _mapStack(data);
                if (_fullscreen) return map;
                if (landscape) {
                  return Row(
                    children: [
                      Expanded(flex: 3, child: Column(children: [Expanded(child: map), _controls()])),
                      Expanded(flex: 2, child: Column(children: [_summary(data), Expanded(child: _stoppageList())])),
                    ],
                  );
                }
                return Column(
                  children: [
                    _summary(data),
                    Expanded(flex: 5, child: map),
                    _controls(),
                    Expanded(flex: 3, child: _stoppageList()),
                  ],
                );
              },
            ),
          );
        },
      ),
    );
  }

  Widget _mapView(Map<String, dynamic> data) {
    if (_useGoogleMaps) {
      final initial = _points.isNotEmpty
          ? LatLng(_points.first.lat, _points.first.lng)
          : const LatLng(19.8762, 75.3433);
      return GoogleMap(
        initialCameraPosition: _savedCamera ?? CameraPosition(target: initial, zoom: _followZoom),
        mapType: _googleMapType,
        polylines: _googlePolylines(),
        markers: _googleMarkers(data),
        zoomControlsEnabled: true,
        myLocationButtonEnabled: false,
        compassEnabled: true,
        mapToolbarEnabled: false,
        onMapCreated: (controller) async {
          _googleController = controller;
          _mapReady = true;
          if (_savedCamera != null) {
            await controller.moveCamera(CameraUpdate.newCameraPosition(_savedCamera!));
          } else {
            await _syncMap(fitPreview: !_inPlayback);
          }
        },
        onCameraMove: (position) {
          _savedCamera = position;
          _currentZoom = position.zoom;
        },
        onCameraIdle: () {
          _programmaticCamera = false;
        },
        onCameraMoveStarted: () {
          if (_programmaticCamera) return;
          if (_follow && _inPlayback) {
            setState(() => _follow = false);
          }
        },
      );
    }
    return WebViewWidget(controller: _osmController!);
  }

  Widget _mapStack(Map<String, dynamic> data) {
    final employee = _asMap(data['employee']);
    final attendance = _asMap(data['attendance']);
    return Stack(
      children: [
        Positioned.fill(child: _mapView(data)),
        Positioned(
          top: 8,
          left: 8,
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              _mapTypeChip('Normal', _RouteMapType.normal),
              const SizedBox(height: 6),
              _mapTypeChip('Satellite', _RouteMapType.satellite),
              const SizedBox(height: 6),
              _mapTypeChip('Hybrid', _RouteMapType.hybrid),
            ],
          ),
        ),
        Positioned(
          top: 8,
          right: 8,
          child: Column(
            children: [
              _mapButton(
                icon: _fullscreen ? Icons.fullscreen_exit_rounded : Icons.fullscreen_rounded,
                label: _fullscreen ? 'Exit' : 'Full Screen',
                onTap: _toggleFullscreen,
              ),
              const SizedBox(height: 6),
              _mapButton(icon: Icons.my_location_rounded, label: 'Recenter', onTap: _recenter),
              const SizedBox(height: 6),
              _mapButton(icon: Icons.add_rounded, label: 'Zoom +', onTap: () => _zoomBy(1)),
              const SizedBox(height: 6),
              _mapButton(icon: Icons.remove_rounded, label: 'Zoom -', onTap: () => _zoomBy(-1)),
            ],
          ),
        ),
        if (_fullscreen)
          Positioned(
            left: 88,
            right: 88,
            top: 8,
            child: Material(
              color: Colors.white.withValues(alpha: 0.94),
              borderRadius: BorderRadius.circular(10),
              child: Padding(
                padding: const EdgeInsets.all(8),
                child: Text(
                  '${employee['full_name'] ?? 'Employee'} · ${attendance['attendance_date'] ?? ''}\nPlayback ${_istTime(_playbackAt)} · Now ${_istTime(_wallNow.toUtc())}',
                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12, color: AppColors.textPrimary),
                ),
              ),
            ),
          ),
        if (_fullscreen)
          Positioned(left: 0, right: 0, bottom: 0, child: _controls()),
      ],
    );
  }

  Widget _mapTypeChip(String label, _RouteMapType type) {
    final selected = _mapType == type;
    return Material(
      color: selected ? AppColors.primary : Colors.white,
      borderRadius: BorderRadius.circular(10),
      elevation: 2,
      child: InkWell(
        onTap: () => _setMapType(type),
        borderRadius: BorderRadius.circular(10),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 11,
              fontWeight: FontWeight.w800,
              color: selected ? Colors.white : AppColors.textPrimary,
            ),
          ),
        ),
      ),
    );
  }

  Widget _mapButton({required IconData icon, required String label, required VoidCallback onTap}) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(10),
      elevation: 2,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(10),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 6),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(icon, size: 18, color: AppColors.textPrimary),
              const SizedBox(width: 4),
              Text(label, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w800, color: AppColors.textPrimary)),
            ],
          ),
        ),
      ),
    );
  }

  Widget _summary(Map<String, dynamic> data) {
    final employee = _asMap(data['employee']);
    final attendance = _asMap(data['attendance']);
    final summary = _asMap(data['summary']);
    final diagnostics = _asMap(data['diagnostics']);
    final distance = attendance['total_route_distance_km'] ?? summary['total_distance_km'];
    final gaps = diagnostics['ignored_segment_count'] ?? summary['ignored_segment_count'] ?? 0;
    final rejected = diagnostics['rejected_point_count'] ?? summary['rejected_point_count'] ?? 0;
    return Padding(
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            '${employee['full_name'] ?? 'Employee'} · ${attendance['attendance_date'] ?? ''}',
            style: const TextStyle(fontWeight: FontWeight.w800),
          ),
          Text(
            'Start ${_istTime(_asMap(attendance['punch_in'])['time'])} · End ${_istTime(_asMap(attendance['punch_out'])['time'])} · ${distance ?? '—'} km · ${_stops.length} stoppages',
            style: const TextStyle(fontSize: 12, color: AppColors.textSecondary),
          ),
          if (!_useGoogleMaps)
            const Text('OpenStreetMap fallback is active until Google Maps is configured.', style: TextStyle(fontSize: 12, color: AppColors.textSecondary)),
          if (_points.isEmpty)
            const Text('GPS route unavailable. Recorded points did not pass the existing accuracy rules.', style: TextStyle(fontSize: 12, color: Color(0xFFB45309))),
          if (_points.isNotEmpty && (int.tryParse('$gaps') ?? 0) > 0)
            Text('GPS gaps: $gaps interval(s) are not connected.', style: const TextStyle(fontSize: 12, color: Color(0xFFB45309))),
          if ((int.tryParse('$rejected') ?? 0) > 0)
            Text('$rejected GPS point(s) were excluded by the existing accuracy rules.', style: const TextStyle(fontSize: 12, color: AppColors.textSecondary)),
        ],
      ),
    );
  }

  Widget _choiceButton({
    required String label,
    required bool selected,
    required VoidCallback onTap,
  }) {
    return Material(
      color: selected ? AppColors.primary : const Color(0xFFF1F5F9),
      borderRadius: BorderRadius.circular(16),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(16),
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
          child: Text(
            label,
            style: TextStyle(
              fontSize: 12,
              fontWeight: FontWeight.w800,
              color: selected ? Colors.white : AppColors.textPrimary,
            ),
          ),
        ),
      ),
    );
  }

  Widget _controls() {
    if (!_playbackEnabled) return const SizedBox.shrink();
    final sample = _sample();
    final total = _asMap(_latestData?['attendance'])['total_route_distance_km'] ??
        _asMap(_latestData?['summary'])['total_distance_km'] ??
        (_points.isEmpty ? 0 : _points.last.distanceKm);
    final elapsed = _points.isEmpty ? Duration.zero : _playbackAt.difference(_points.first.at);
    final preview = !_inPlayback;
    return Material(
      color: Colors.white,
      child: Padding(
        padding: const EdgeInsets.fromLTRB(8, 4, 8, 6),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Wrap(
              crossAxisAlignment: WrapCrossAlignment.center,
              spacing: 4,
              runSpacing: 4,
              children: [
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: _playing ? _pause : _play,
                  icon: Icon(_playing ? Icons.pause_rounded : Icons.play_arrow_rounded, color: AppColors.textPrimary),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: _restart,
                  icon: const Icon(Icons.replay_rounded, color: AppColors.textPrimary),
                ),
                DropdownButton<int>(
                  value: _speed,
                  underline: const SizedBox.shrink(),
                  style: const TextStyle(color: AppColors.textPrimary, fontWeight: FontWeight.w700),
                  items: [
                    for (final speed in _speeds) DropdownMenuItem(value: speed, child: Text('${speed}x')),
                  ],
                  onChanged: (value) {
                    if (value == null) return;
                    setState(() => _speed = value);
                  },
                ),
                _choiceButton(
                  label: 'Follow',
                  selected: _follow,
                  onTap: () {
                    setState(() => _follow = !_follow);
                    if (_follow) _recenter();
                  },
                ),
                _choiceButton(
                  label: 'Remaining',
                  selected: _showRemaining,
                  onTap: () {
                    setState(() => _showRemaining = !_showRemaining);
                    _syncMap();
                  },
                ),
                _choiceButton(
                  label: 'Show Full Route',
                  selected: preview,
                  onTap: _showFullRoute,
                ),
              ],
            ),
            Slider(
              value: preview ? 0 : (_durationMs == 0 ? 0 : (_playheadMs / _durationMs) * 1000),
              min: 0,
              max: 1000,
              onChanged: _seek,
            ),
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                preview
                    ? 'Complete recorded route · ${_points.isEmpty ? '—' : _istTime(_points.first.at)} – ${_points.isEmpty ? '—' : _istTime(_points.last.at)} · $total km'
                    : 'Playback ${_istTime(_playbackAt)} · Now ${_istTime(_wallNow.toUtc())}\n'
                        'Location ${_currentLocationLabel()}\n'
                        'Locality ${_currentPlace?.locality ?? '—'} · Road ${_currentPlace?.road ?? '—'}\n'
                        'Route ${_points.isEmpty ? '—' : _istTime(_points.first.at)} – ${_points.isEmpty ? '—' : _istTime(_points.last.at)} · '
                        '${sample.distanceKm.toStringAsFixed(2)} / $total km · Elapsed ${_durationLabel(elapsed)}',
                style: const TextStyle(fontSize: 11, height: 1.3, color: AppColors.textPrimary),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _stoppageList() {
    if (_stops.isEmpty) {
      return const Center(child: Text('No stoppages detected', style: TextStyle(fontWeight: FontWeight.w600, color: AppColors.textSecondary)));
    }
    return ListView.separated(
      padding: const EdgeInsets.fromLTRB(12, 4, 12, 16),
      itemCount: _stops.length + 1,
      separatorBuilder: (_, _) => const SizedBox(height: 6),
      itemBuilder: (context, index) {
        if (index == 0) {
          return const Text('Stoppage Details', style: TextStyle(fontWeight: FontWeight.w800));
        }
        final stopIndex = index - 1;
        final stop = _stops[stopIndex];
        final selected = _selectedStop == stopIndex;
        final sequence = int.tryParse('${stop['sequence'] ?? stopIndex + 1}') ?? (stopIndex + 1);
        return Material(
          color: selected ? const Color(0xFFFFF7ED) : Colors.white,
          borderRadius: BorderRadius.circular(10),
          child: InkWell(
            borderRadius: BorderRadius.circular(10),
            onTap: () => _focusStop(stopIndex),
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Stoppage ${sequence.toString().padLeft(2, '0')}', style: const TextStyle(fontWeight: FontWeight.w800, color: Color(0xFFEA580C))),
                  Text(_stopLocation(stopIndex, stop), style: const TextStyle(fontSize: 12)),
                  Text('Start: ${_istDateTime(stop['start_time'])}', style: const TextStyle(fontSize: 12)),
                  Text('End: ${_istDateTime(stop['end_time'])}', style: const TextStyle(fontSize: 12)),
                  Text('Duration: ${_stopDuration(stop)}', style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700)),
                ],
              ),
            ),
          ),
        );
      },
    );
  }
}
