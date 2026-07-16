import 'package:dio/dio.dart';

import 'api_exception.dart';
import '../storage/token_storage.dart';

/// Thin wrapper around Dio that handles the three cross-cutting concerns of
/// the TransitX API: bearer-token auth, envelope unwrapping and error
/// normalisation.
///
/// Successful responses arrive as `{"success": true, "data": ..., "message"}`;
/// every method returns the unwrapped `data` value. Failures — both the
/// controller envelope and Laravel's raw 422 validation shape — are thrown
/// as [ApiException].
class ApiClient {
  ApiClient({
    required String baseUrl,
    required TokenStorage tokenStorage,
    Dio? dio,
  })  : _tokenStorage = tokenStorage,
        _dio = dio ?? Dio() {
    _dio.options
      ..baseUrl = baseUrl
      ..connectTimeout = const Duration(seconds: 15)
      ..receiveTimeout = const Duration(seconds: 30)
      ..headers = {'Accept': 'application/json'};
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await _tokenStorage.read();
          if (token != null) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
      ),
    );
  }

  final Dio _dio;
  final TokenStorage _tokenStorage;

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) =>
      _run(() => _dio.get<dynamic>(path, queryParameters: query));

  Future<dynamic> post(String path, {Object? body}) =>
      _run(() => _dio.post<dynamic>(path, data: body));

  Future<dynamic> delete(String path, {Object? body}) =>
      _run(() => _dio.delete<dynamic>(path, data: body));

  Future<dynamic> _run(Future<Response<dynamic>> Function() request) async {
    try {
      final response = await request();
      return _unwrap(response.data);
    } on DioException catch (e) {
      throw _toApiException(e);
    }
  }

  dynamic _unwrap(dynamic body) {
    if (body is Map<String, dynamic> && body['success'] == true) {
      return body['data'];
    }
    return body;
  }

  ApiException _toApiException(DioException e) {
    final status = e.response?.statusCode;
    final body = e.response?.data;
    if (body is Map<String, dynamic>) {
      final fieldErrors = <String, List<String>>{};
      final errors = body['errors'];
      if (errors is Map<String, dynamic>) {
        errors.forEach((field, messages) {
          if (messages is List) {
            fieldErrors[field] = messages.map((m) => m.toString()).toList();
          }
        });
      }
      final message = body['message'];
      if (message is String && message.isNotEmpty) {
        return ApiException(message,
            statusCode: status, fieldErrors: fieldErrors);
      }
    }
    return ApiException(
      status == null ? 'Could not reach the server.' : 'Request failed.',
      statusCode: status,
    );
  }
}
