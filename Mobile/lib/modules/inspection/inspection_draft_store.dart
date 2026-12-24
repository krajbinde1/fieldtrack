import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

class InspectionDraftStore {
  static String key(int userId, int inspectionId) => 'inspection_draft_${userId}_$inspectionId';

  static Future<void> save(int userId, int inspectionId, Map<String, dynamic> payload) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.setString(key(userId, inspectionId), jsonEncode(payload));
  }

  static Future<Map<String, dynamic>?> load(int userId, int inspectionId) async {
    final prefs = await SharedPreferences.getInstance();
    final raw = prefs.getString(key(userId, inspectionId));
    if (raw == null || raw.isEmpty) return null;
    final decoded = jsonDecode(raw);
    return decoded is Map ? Map<String, dynamic>.from(decoded) : null;
  }

  static Future<void> clear(int userId, int inspectionId) async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove(key(userId, inspectionId));
  }
}
