import 'package:flutter/services.dart';

/// Detects whether a Google Maps SDK key is present in the native app config.
class GoogleMapsAvailability {
  GoogleMapsAvailability._();

  static const _channel = MethodChannel('skillnexus/maps');
  static bool? _cached;

  static Future<bool> isConfigured() async {
    if (_cached != null) return _cached!;
    try {
      final value = await _channel.invokeMethod<bool>('isGoogleMapsConfigured');
      _cached = value == true;
    } catch (_) {
      _cached = false;
    }
    return _cached!;
  }
}
