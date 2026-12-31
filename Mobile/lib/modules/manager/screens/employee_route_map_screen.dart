import 'dart:async';
import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:intl/intl.dart';
import 'package:webview_flutter/webview_flutter.dart';

import '../../../core/api/api_client.dart';
import '../../../core/api/api_errors.dart';
import '../../../core/design/app_colors.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_empty_state.dart';
import '../../../core/widgets/role_shell_widgets.dart';
import '../../auth/providers/auth_controller.dart';
import '../api/manager_api.dart';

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

  late Future<Map<String, dynamic>> _future;
  WebViewController? _controller;
  Timer? _refreshTimer;
  Timer? _playTimer;
  Timer? _clockTimer;
  Map<String, dynamic>? _latestData;
  List<_RoutePoint> _points = const [];
  List<Map<String, dynamic>> _stops = const [];
  int _rawPointCount = 0;
  bool _mapReady = false;
  bool _playing = false;
  bool _follow = true;
  bool _showRemaining = false;
  bool _fullscreen = false;
  int _speed = 10;
  int _playheadMs = 0;
  int? _selectedStop;
  DateTime _wallNow = DateTime.now();
  DateTime? _lastTick;

  ManagerApi get _api => ManagerApi(
        ApiClient(SessionStore(), onUnauthorized: widget.auth.sessionExpired).dio,
      );

  @override
  void initState() {
    super.initState();
    SystemChrome.setPreferredOrientations(DeviceOrientation.values);
    _future = _load();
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
    SystemChrome.setPreferredOrientations(const []);
    super.dispose();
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
    final rebuild = _controller == null || rawCount != _rawPointCount || points.length != _points.length;
    _points = points;
    _stops = stops;
    _rawPointCount = rawCount;
    if (rebuild) {
      _setupController(data);
    } else if (silent) {
      await _pushLive(data);
      if (mounted) setState(() {});
    }
    _syncRefresh(data);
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

  void _setupController(Map<String, dynamic> data) {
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
            _syncMap();
          }
        },
      )
      ..setNavigationDelegate(NavigationDelegate(onPageFinished: (_) {
        _mapReady = true;
        _syncMap();
      }))
      ..loadHtmlString(html);
    setState(() {
      _controller = controller;
      _mapReady = false;
      _playheadMs = 0;
      _playing = false;
    });
    _playTimer?.cancel();
  }

  Future<void> _pushLive(Map<String, dynamic> data) async {
    final live = _asMap(data['live']);
    final lat = double.tryParse('${live['latitude'] ?? ''}');
    final lng = double.tryParse('${live['longitude'] ?? ''}');
    if (lat == null || lng == null || _controller == null) return;
    final isLive = live['is_live'] == true;
    await _controller!.runJavaScript('window.setLive && window.setLive($lat, $lng, ${isLive ? 'true' : 'false'});');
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

  Future<void> _syncMap() async {
    final controller = _controller;
    if (controller == null || !_mapReady || _points.isEmpty) return;
    final sample = _sample();
    final travelled = _playbackEnabled
        ? _segmentsThrough(sample.index, travelled: true, lat: sample.lat, lng: sample.lng)
        : <List<List<double>>>[];
    final remaining = _playbackEnabled && _showRemaining
        ? _segmentsThrough(sample.index, travelled: false)
        : <List<List<double>>>[];
    final payload = jsonEncode({
      'lat': sample.lat,
      'lng': sample.lng,
      'follow': _follow,
      'travelled': travelled,
      'remaining': remaining,
      'showMarker': _playbackEnabled,
      'stopIndex': _selectedStop,
    });
    await controller.runJavaScript('window.applyPlayback && window.applyPlayback($payload);');
  }

  void _play() {
    if (!_playbackEnabled) return;
    if (_playheadMs >= _durationMs) _playheadMs = 0;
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
      _playheadMs = 0;
      _selectedStop = null;
    });
    _syncMap();
  }

  void _seek(double value) {
    _pause();
    setState(() => _playheadMs = ((value / 1000) * _durationMs).round());
    _syncMap();
  }

  Future<void> _focusStop(int index) async {
    if (index < 0 || index >= _stops.length) return;
    final stop = _stops[index];
    final start = DateTime.tryParse('${stop['start_time'] ?? ''}');
    setState(() {
      _selectedStop = index;
      _follow = true;
      if (start != null && _points.isNotEmpty) {
        _playheadMs = start.toUtc().difference(_points.first.at).inMilliseconds.clamp(0, _durationMs);
      }
    });
    _pause();
    await _syncMap();
    final lat = double.tryParse('${stop['latitude'] ?? ''}');
    final lng = double.tryParse('${stop['longitude'] ?? ''}');
    if (lat != null && lng != null) {
      await _controller?.runJavaScript('window.focusStoppage && window.focusStoppage($index, $lat, $lng);');
    }
  }

  Future<void> _recenter() async {
    setState(() => _follow = true);
    await _controller?.runJavaScript('window.recenter && window.recenter();');
    await _syncMap();
  }

  Future<void> _toggleFullscreen() async {
    setState(() => _fullscreen = !_fullscreen);
    await Future<void>.delayed(const Duration(milliseconds: 50));
    await _controller?.runJavaScript('window.invalidateMap && window.invalidateMap();');
    await _syncMap();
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

  String _stopLocation(Map<String, dynamic> stop) {
    final location = stop['location']?.toString().trim() ?? '';
    if (location.isNotEmpty && location != 'Unknown location') return location;
    final lat = double.tryParse('${stop['latitude'] ?? ''}');
    final lng = double.tryParse('${stop['longitude'] ?? ''}');
    if (lat == null || lng == null) return 'Location unavailable';
    return '${lat.toStringAsFixed(5)}, ${lng.toStringAsFixed(5)}';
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
    final punchInLat = punchIn['latitude'];
    final punchInLng = punchIn['longitude'];
    final punchOutLat = punchOut['latitude'];
    final punchOutLng = punchOut['longitude'];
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
    const map = L.map('map', { zoomControl: true }).setView([${center[0]}, ${center[1]}], 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; OpenStreetMap'
    }).addTo(map);
    const fitPoints = $encodedPoints;
    if (fitPoints.length > 1) {
      map.fitBounds(L.latLngBounds(fitPoints), { padding: [28, 28] });
    } else if (fitPoints.length === 1) {
      map.setView(fitPoints[0], 15);
    }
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
        if (follow) map.setView([payload.lat, payload.lng], map.getZoom(), { animate: false });
      }
      stops.forEach(function(stop) {
        const marker = window.__stopMarkers[stop.index];
        if (marker) marker.setIcon(stopIcon(stop.label, payload.stopIndex === stop.index));
      });
    };
    window.focusStoppage = function(index, lat, lng) {
      follow = false;
      map.panTo([lat, lng], { animate: true });
      const marker = window.__stopMarkers[index];
      if (marker) marker.openPopup();
    };
    window.recenter = function() { follow = true; };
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
          if (snapshot.connectionState == ConnectionState.waiting && _latestData == null) {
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
          if (_controller == null) {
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

  Widget _mapStack(Map<String, dynamic> data) {
    final employee = _asMap(data['employee']);
    final attendance = _asMap(data['attendance']);
    return Stack(
      children: [
        Positioned.fill(child: WebViewWidget(controller: _controller!)),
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
            ],
          ),
        ),
        if (_fullscreen)
          Positioned(
            left: 8,
            right: 72,
            top: 8,
            child: Material(
              color: Colors.white.withValues(alpha: 0.94),
              borderRadius: BorderRadius.circular(10),
              child: Padding(
                padding: const EdgeInsets.all(8),
                child: Text(
                  '${employee['full_name'] ?? 'Employee'} · ${attendance['attendance_date'] ?? ''}\nPlayback ${_istTime(_playbackAt)} · Now ${_istTime(_wallNow.toUtc())}',
                  style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12),
                ),
              ),
            ),
          ),
        if (_fullscreen)
          Positioned(left: 0, right: 0, bottom: 0, child: _controls()),
      ],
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
              Icon(icon, size: 18),
              const SizedBox(width: 4),
              Text(label, style: const TextStyle(fontSize: 11, fontWeight: FontWeight.w700)),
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

  Widget _controls() {
    if (!_playbackEnabled) return const SizedBox.shrink();
    final sample = _sample();
    final total = _asMap(_latestData?['attendance'])['total_route_distance_km'] ??
        _asMap(_latestData?['summary'])['total_distance_km'] ??
        (_points.isEmpty ? 0 : _points.last.distanceKm);
    final elapsed = _points.isEmpty ? Duration.zero : _playbackAt.difference(_points.first.at);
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
              children: [
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: _playing ? _pause : _play,
                  icon: Icon(_playing ? Icons.pause_rounded : Icons.play_arrow_rounded),
                ),
                IconButton(
                  visualDensity: VisualDensity.compact,
                  onPressed: _restart,
                  icon: const Icon(Icons.replay_rounded),
                ),
                DropdownButton<int>(
                  value: _speed,
                  underline: const SizedBox.shrink(),
                  items: [
                    for (final speed in _speeds) DropdownMenuItem(value: speed, child: Text('${speed}x')),
                  ],
                  onChanged: (value) {
                    if (value == null) return;
                    setState(() => _speed = value);
                  },
                ),
                FilterChip(
                  label: const Text('Follow'),
                  selected: _follow,
                  visualDensity: VisualDensity.compact,
                  onSelected: (value) {
                    setState(() => _follow = value);
                    if (value) _recenter();
                  },
                ),
                FilterChip(
                  label: const Text('Remaining'),
                  selected: _showRemaining,
                  visualDensity: VisualDensity.compact,
                  onSelected: (value) {
                    setState(() => _showRemaining = value);
                    _syncMap();
                  },
                ),
              ],
            ),
            Slider(
              value: _durationMs == 0 ? 0 : (_playheadMs / _durationMs) * 1000,
              min: 0,
              max: 1000,
              onChanged: _seek,
            ),
            Align(
              alignment: Alignment.centerLeft,
              child: Text(
                'Playback ${_istTime(_playbackAt)} · Now ${_istTime(_wallNow.toUtc())}\n'
                'Route ${_points.isEmpty ? '—' : _istTime(_points.first.at)} – ${_points.isEmpty ? '—' : _istTime(_points.last.at)} · '
                '${sample.distanceKm.toStringAsFixed(2)} / $total km · Elapsed ${_durationLabel(elapsed)}',
                style: const TextStyle(fontSize: 11, height: 1.3),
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
                  Text(_stopLocation(stop), style: const TextStyle(fontSize: 12)),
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
