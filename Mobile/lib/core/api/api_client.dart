import 'package:dio/dio.dart';

import '../storage/device_id_store.dart';
import '../storage/session_store.dart';
import 'api_dio.dart';
import 'api_errors.dart';

class ApiClient {
  ApiClient(
    this._store, {
    this.onUnauthorized,
    this.onSessionReplaced,
    this.clearSessionOnUnauthorized = true,
  }) {
    dio = ApiDio.create(logTag: 'API');
    dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await _store.token();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          try {
            options.headers.addAll(await DeviceIdStore().identity().then((identity) => identity.headers));
          } catch (_) {}
          handler.next(options);
        },
        onError: (error, handler) async {
          if (error.response?.statusCode == 401 &&
              clearSessionOnUnauthorized) {
            final requestToken = _bearerToken(
              error.requestOptions.headers['Authorization'],
            );
            final currentToken = await _store.token();
            final stale = requestToken != null &&
                currentToken != null &&
                requestToken != currentToken;
            if (!stale) {
              final replaced = isSessionReplacedResponse(error.response?.data);
              if (replaced) {
                onSessionReplaced?.call();
              } else {
                onUnauthorized?.call();
              }
            }
          }
          handler.next(error);
        },
      ),
    );
  }

  final SessionStore _store;
  final void Function()? onUnauthorized;
  final void Function()? onSessionReplaced;

  /// When false, 401 responses do not clear the saved session (e.g. FCM register).
  final bool clearSessionOnUnauthorized;
  late final Dio dio;
}

String? _bearerToken(Object? header) {
  final value = header?.toString().trim() ?? '';
  if (value.toLowerCase().startsWith('bearer ')) {
    return value.substring(7).trim();
  }
  return value.isEmpty ? null : value;
}
