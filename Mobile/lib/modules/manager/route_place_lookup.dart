import 'package:geocoding/geocoding.dart';

class RoutePlace {
  const RoutePlace({
    this.address,
    this.locality,
    this.road,
  });

  final String? address;
  final String? locality;
  final String? road;

  bool get hasAddress => address != null && address!.trim().isNotEmpty;
}

/// Reverse-geocodes recorded coordinates and caches results by rounded location.
class RoutePlaceLookup {
  final Map<String, RoutePlace?> _cache = {};
  final Map<String, Future<RoutePlace?>> _inflight = {};

  String keyFor(double lat, double lng) =>
      '${lat.toStringAsFixed(4)},${lng.toStringAsFixed(4)}';

  RoutePlace? cached(double lat, double lng) => _cache[keyFor(lat, lng)];

  Future<RoutePlace?> resolve(double lat, double lng) {
    final key = keyFor(lat, lng);
    if (_cache.containsKey(key)) {
      return Future<RoutePlace?>.value(_cache[key]);
    }
    return _inflight.putIfAbsent(key, () async {
      try {
        final marks = await placemarkFromCoordinates(lat, lng);
        final place = marks.isEmpty ? null : _fromPlacemark(marks.first);
        _cache[key] = place;
        return place;
      } catch (_) {
        _cache[key] = null;
        return null;
      } finally {
        _inflight.remove(key);
      }
    });
  }

  RoutePlace? _fromPlacemark(Placemark mark) {
    final road = _firstNonEmpty([mark.thoroughfare, mark.street]);
    final locality = _firstNonEmpty([
      mark.locality,
      mark.subLocality,
      mark.subAdministrativeArea,
    ]);
    final parts = <String>[];
    for (final value in [
      mark.name,
      mark.street,
      mark.thoroughfare,
      mark.subLocality,
      mark.locality,
      mark.subAdministrativeArea,
      mark.administrativeArea,
      mark.postalCode,
    ]) {
      final text = value?.trim() ?? '';
      if (text.isEmpty) continue;
      if (parts.any((existing) => existing.toLowerCase() == text.toLowerCase())) {
        continue;
      }
      parts.add(text);
    }
    if (parts.isEmpty && road == null && locality == null) return null;
    return RoutePlace(
      address: parts.isEmpty ? null : parts.join(', '),
      locality: locality,
      road: road,
    );
  }

  String? _firstNonEmpty(List<String?> values) {
    for (final value in values) {
      final text = value?.trim() ?? '';
      if (text.isNotEmpty) return text;
    }
    return null;
  }
}

String coordinateLabel(double? lat, double? lng) {
  if (lat == null || lng == null) return 'Location unavailable';
  return '${lat.toStringAsFixed(5)}, ${lng.toStringAsFixed(5)}';
}
