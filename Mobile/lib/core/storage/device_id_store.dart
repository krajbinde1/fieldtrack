import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:uuid/uuid.dart';

class DeviceIdentity {
  const DeviceIdentity({
    required this.primary,
    this.legacy,
    this.stable,
  });

  final String primary;
  final String? legacy;
  final String? stable;

  Map<String, String> get headers => {
        'X-Device-Id': primary,
        if (legacy != null && legacy!.isNotEmpty) 'X-Legacy-Device-Id': legacy!,
        if (stable != null && stable!.isNotEmpty) 'X-Stable-Device-Id': stable!,
      };

  Map<String, String> get loginFields => {
        'device_id': primary,
        if (legacy != null && legacy!.isNotEmpty) 'legacy_device_id': legacy!,
        if (stable != null && stable!.isNotEmpty) 'stable_device_id': stable!,
      };
}

/// Device identity for single-device session binding.
/// Android uses Settings.Secure.ANDROID_ID. The older installation UUID is kept
/// only so an already registered phone can prove it is the same installation.
class DeviceIdStore {
  DeviceIdStore({
    FlutterSecureStorage? storage,
    Future<String?> Function()? androidIdReader,
  })  : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(resetOnError: false),
            ),
        _androidIdReader = androidIdReader ?? _readAndroidId;

  static const _secureKey = 'paramgold_installation_id';
  static const _prefsKey = 'paramgold_installation_id_prefs';
  static const _channel = MethodChannel('skillnexus/device_identity');
  static const _buggyAndroidId = '9774d56d682e549c';

  final FlutterSecureStorage _storage;
  final Future<String?> Function() _androidIdReader;
  DeviceIdentity? _cached;

  Future<String> getOrCreate() async => (await identity()).primary;

  Future<DeviceIdentity> identity() async {
    if (_cached != null) return _cached!;

    final stable = _stableId(await _safeAndroidId());
    final legacy = await _readLegacyId();

    if (stable != null) {
      _cached = DeviceIdentity(
        primary: stable,
        legacy: legacy != null && legacy != stable ? legacy : null,
        stable: stable,
      );
      return _cached!;
    }

    final fallback = legacy ?? await _createLegacyId();
    _cached = DeviceIdentity(primary: fallback, legacy: fallback);
    return _cached!;
  }

  Future<String?> _safeAndroidId() async {
    try {
      return await _androidIdReader();
    } catch (error) {
      debugPrint('DeviceIdStore android id read failed: $error');
      return null;
    }
  }

  static Future<String?> _readAndroidId() async {
    if (kIsWeb) return null;
    try {
      final value = await _channel
          .invokeMethod<String>('androidId')
          .timeout(const Duration(seconds: 4));
      return value;
    } on MissingPluginException {
      return null;
    } on PlatformException {
      return null;
    }
  }

  String? _stableId(String? raw) {
    final value = raw?.trim().toLowerCase() ?? '';
    if (value.isEmpty || value == _buggyAndroidId) return null;
    if (!RegExp(r'^[0-9a-f]{8,32}$').hasMatch(value)) return null;
    return 'aid:$value';
  }

  Future<String?> _readLegacyId() async {
    try {
      final existing = await _storage
          .read(key: _secureKey)
          .timeout(const Duration(seconds: 4));
      if (existing != null && existing.trim().isNotEmpty) {
        final value = existing.trim();
        await _mirrorPrefs(value);
        return value;
      }
    } catch (error) {
      debugPrint('DeviceIdStore secure read failed: $error');
    }

    try {
      final prefs = await SharedPreferences.getInstance().timeout(
        const Duration(seconds: 4),
      );
      final existing = prefs.getString(_prefsKey);
      if (existing != null && existing.trim().isNotEmpty) {
        final value = existing.trim();
        try {
          await _storage.write(key: _secureKey, value: value);
        } catch (_) {}
        return value;
      }
    } catch (error) {
      debugPrint('DeviceIdStore prefs read failed: $error');
    }

    return null;
  }

  Future<String> _createLegacyId() async {
    final created = const Uuid().v4();
    try {
      await _storage.write(key: _secureKey, value: created);
    } catch (error) {
      debugPrint('DeviceIdStore secure write failed: $error');
    }
    await _mirrorPrefs(created);
    return created;
  }

  Future<void> _mirrorPrefs(String value) async {
    try {
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString(_prefsKey, value);
    } catch (_) {}
  }
}
