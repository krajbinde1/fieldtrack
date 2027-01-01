import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../modules/auth/models/auth_session.dart';

class MultiAccountVault {
  const MultiAccountVault({
    this.primaryUserId,
    this.additionalUserId,
    this.activeUserId,
    this.sessions = const {},
    this.expiredUserIds = const {},
  });

  final int? primaryUserId;
  final int? additionalUserId;
  final int? activeUserId;
  final Map<int, AuthSession> sessions;
  final Set<int> expiredUserIds;

  AuthSession? sessionFor(int? userId) =>
      userId == null ? null : sessions[userId];

  AuthSession? get primary => sessionFor(primaryUserId);
  AuthSession? get additional => sessionFor(additionalUserId);
  AuthSession? get active => sessionFor(activeUserId);

  bool get hasAdditional => additionalUserId != null;

  bool isExpired(int? userId) =>
      userId != null && expiredUserIds.contains(userId);

  MultiAccountVault copyWith({
    int? primaryUserId,
    int? additionalUserId,
    int? activeUserId,
    Map<int, AuthSession>? sessions,
    Set<int>? expiredUserIds,
    bool clearAdditional = false,
  }) {
    return MultiAccountVault(
      primaryUserId: primaryUserId ?? this.primaryUserId,
      additionalUserId:
          clearAdditional ? null : (additionalUserId ?? this.additionalUserId),
      activeUserId: activeUserId ?? this.activeUserId,
      sessions: sessions ?? this.sessions,
      expiredUserIds: expiredUserIds ?? this.expiredUserIds,
    );
  }

  Map<String, dynamic> toJson() => {
        'primary_user_id': primaryUserId,
        'additional_user_id': additionalUserId,
        'active_user_id': activeUserId,
        'sessions': sessions.map(
          (id, session) => MapEntry('$id', session.toJson()),
        ),
        'expired_user_ids': expiredUserIds.toList(),
      };

  factory MultiAccountVault.fromJson(Map<String, dynamic> json) {
    final rawSessions = json['sessions'];
    final sessions = <int, AuthSession>{};
    if (rawSessions is Map) {
      rawSessions.forEach((key, value) {
        final id = int.tryParse('$key');
        if (id == null || value is! Map) return;
        try {
          sessions[id] = AuthSession.fromJson(Map<String, dynamic>.from(value));
        } catch (_) {}
      });
    }
    final expired = <int>{};
    final rawExpired = json['expired_user_ids'];
    if (rawExpired is List) {
      for (final value in rawExpired) {
        final id = _asInt(value);
        if (id != null) expired.add(id);
      }
    }
    return MultiAccountVault(
      primaryUserId: _asInt(json['primary_user_id']),
      additionalUserId: _asInt(json['additional_user_id']),
      activeUserId: _asInt(json['active_user_id']),
      sessions: sessions,
      expiredUserIds: expired,
    );
  }
}

class MultiAccountStore {
  MultiAccountStore([FlutterSecureStorage? storage])
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(resetOnError: true),
            );

  static const _vaultKey = 'employee_multi_account_vault';
  static const _prefsVaultKey = 'employee_multi_account_vault_prefs';
  static const _storageTimeout = Duration(seconds: 4);

  final FlutterSecureStorage _storage;

  Future<MultiAccountVault> read() async {
    try {
      final raw = await _storage.read(key: _vaultKey).timeout(_storageTimeout);
      final vault = _decode(raw);
      if (vault != null) return vault;
    } catch (error) {
      debugPrint('Secure multi-account read failed: $error');
    }

    try {
      final preferences =
          await SharedPreferences.getInstance().timeout(_storageTimeout);
      return _decode(preferences.getString(_prefsVaultKey)) ??
          const MultiAccountVault();
    } catch (error) {
      debugPrint('Prefs multi-account read failed: $error');
      return const MultiAccountVault();
    }
  }

  Future<void> write(MultiAccountVault vault) async {
    final encoded = jsonEncode(vault.toJson());
    try {
      await _storage.write(key: _vaultKey, value: encoded).timeout(_storageTimeout);
    } catch (error) {
      debugPrint('Secure multi-account write failed: $error');
    }
    final preferences = await SharedPreferences.getInstance();
    await preferences.setString(_prefsVaultKey, encoded);
  }

  Future<void> clear() async {
    try {
      await _storage.delete(key: _vaultKey).timeout(_storageTimeout);
    } catch (error) {
      debugPrint('Secure multi-account clear failed: $error');
    }
    final preferences = await SharedPreferences.getInstance();
    await preferences.remove(_prefsVaultKey);
  }

  MultiAccountVault? _decode(String? raw) {
    if (raw == null || raw.isEmpty) return null;
    try {
      return MultiAccountVault.fromJson(
        Map<String, dynamic>.from(jsonDecode(raw) as Map),
      );
    } catch (_) {
      return null;
    }
  }
}

int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse('$value');
}
