import 'dart:io';

import 'package:dio/dio.dart';
import 'package:path_provider/path_provider.dart';

import '../../core/api/api_client.dart';
import '../../core/storage/session_store.dart';
import '../auth/providers/auth_controller.dart';

class InspectionApi {
  InspectionApi(this.auth);

  final AuthController auth;

  Dio get _dio => ApiClient(SessionStore(), onUnauthorized: auth.sessionExpired).dio;

  Future<Map<String, dynamic>> dashboard({String? inspectionType}) async {
    final response = await _dio.get('/inspections/dashboard', queryParameters: {
      'inspection_type': ?inspectionType,
    });
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<Map<String, dynamic>> centre(int centerId) async {
    final response = await _dio.get('/inspections/centres/$centerId');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<List<Map<String, dynamic>>> history({int? centerId}) async {
    final response = await _dio.get('/inspections/history', queryParameters: {
      'center_id': ?centerId,
    });
    return ((response.data as Map)['data'] as List? ?? const [])
        .map((item) => Map<String, dynamic>.from(item as Map))
        .toList();
  }

  Future<List<Map<String, dynamic>>> correctiveActions({int? centerId}) async {
    final response = await _dio.get('/inspections/corrective-actions', queryParameters: {
      'center_id': ?centerId,
    });
    return ((response.data as Map)['data'] as List? ?? const [])
        .map((item) => Map<String, dynamic>.from(item as Map))
        .toList();
  }

  Future<Map<String, dynamic>> start({
    required int centerId,
    required String scope,
    List<int> batchIds = const [],
    String inspectionType = 'regular',
  }) async {
    final response = await _dio.post('/inspections', data: {
      'center_id': centerId,
      'checklist': inspectionType == 'pre_training' ? 'R' : 'B',
      'inspection_type': inspectionType,
      'scope': scope,
      'batch_ids': batchIds,
      'idempotency_key': 'mob-$inspectionType-$centerId-${DateTime.now().millisecondsSinceEpoch}',
    });
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<Map<String, dynamic>> qaVerify(int inspectionId) async {
    final response = await _dio.post('/inspections/$inspectionId/qa-verify');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<Map<String, dynamic>> returnInspection(int inspectionId, String reason) async {
    final response = await _dio.post('/inspections/$inspectionId/return', data: {'reason': reason});
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<Map<String, dynamic>> finalize(int inspectionId) async {
    final response = await _dio.post('/inspections/$inspectionId/finalize');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<Map<String, dynamic>> show(int inspectionId) async {
    final response = await _dio.get('/inspections/$inspectionId');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<Map<String, dynamic>> saveAnswer(int inspectionId, Map<String, dynamic> payload) async {
    final response = await _dio.post('/inspections/$inspectionId/answers', data: payload);
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map? ?? {});
  }

  Future<Map<String, dynamic>> submit(int inspectionId) async {
    final response = await _dio.post('/inspections/$inspectionId/submit');
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map);
  }

  Future<void> saveDocument(int inspectionId, Map<String, dynamic> payload) async {
    await _dio.post('/inspections/$inspectionId/documents', data: payload);
  }

  Future<void> uploadDocument(int inspectionId, int verificationId, String path) async {
    await _dio.post(
      '/inspections/$inspectionId/documents/$verificationId/upload',
      data: FormData.fromMap({
        'file': await MultipartFile.fromFile(path),
      }),
    );
  }

  Future<Map<String, dynamic>> uploadEvidence(
    int inspectionId,
    String path, {
    int? answerId,
    double? latitude,
    double? longitude,
    double? accuracy,
    String? capturedAt,
    String? clientUploadId,
  }) async {
    final response = await _dio.post(
      '/inspections/$inspectionId/evidence',
      data: FormData.fromMap({
        'file': await MultipartFile.fromFile(path),
        'answer_id': ?answerId,
        'latitude': ?latitude,
        'longitude': ?longitude,
        'location_accuracy': ?accuracy,
        'captured_at': ?capturedAt,
        'client_upload_id': ?clientUploadId,
      }),
    );
    return Map<String, dynamic>.from((response.data as Map)['data'] as Map? ?? {});
  }

  Future<void> deleteEvidence(int inspectionId, int evidenceId) async {
    await _dio.delete('/inspections/$inspectionId/evidence/$evidenceId');
  }

  Future<File> downloadEvidence(int inspectionId, int evidenceId) async {
    final response = await _dio.get<List<int>>(
      '/inspections/$inspectionId/evidence/$evidenceId',
      options: Options(responseType: ResponseType.bytes),
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/inspection-$inspectionId-evidence-$evidenceId.jpg');
    await file.writeAsBytes(response.data ?? <int>[], flush: true);
    return file;
  }

  Future<void> rectify(int actionId, String remarks) async {
    await _dio.post('/inspections/corrective-actions/$actionId/rectify', data: {'remarks_mr': remarks});
  }

  Future<void> review(int actionId, String result) async {
    await _dio.post('/inspections/corrective-actions/$actionId/review', data: {'result': result});
  }

  Future<File> downloadPdf(int inspectionId) async {
    final response = await _dio.get<List<int>>(
      '/inspections/$inspectionId/pdf',
      options: Options(responseType: ResponseType.bytes),
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/inspection-$inspectionId.pdf');
    await file.writeAsBytes(response.data ?? <int>[], flush: true);
    return file;
  }
}
