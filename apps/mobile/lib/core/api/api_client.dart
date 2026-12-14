import 'package:dio/dio.dart';
import 'package:uuid/uuid.dart';
import '../storage/secure_session_storage.dart';

class ApiClientException implements Exception {
  const ApiClientException({
    required this.code,
    required this.message,
    required this.requestId,
    required this.retryable,
    this.statusCode,
    this.fieldErrors = const {},
  });

  final String code;
  final String message;
  final String requestId;
  final bool retryable;
  final int? statusCode;
  final Map<String, List<String>> fieldErrors;

  @override
  String toString() => 'ApiClientException($code, status=$statusCode): $message';
}

class TrustedOriginConfig {
  const TrustedOriginConfig({
    required this.apiBaseUrl,
    required this.publicClientKey,
    this.allowInsecureLocalHttp = true,
  });

  final String apiBaseUrl;
  final String publicClientKey;
  final bool allowInsecureLocalHttp;

  factory TrustedOriginConfig.fromEnvironment() {
    const baseUrl = String.fromEnvironment(
      'CP_API_BASE_URL',
      defaultValue: 'http://127.0.0.1:8000/api/v1',
    );
    const clientKey = String.fromEnvironment(
      'CP_MOBILE_CLIENT_KEY',
      defaultValue: 'cp_pub_local_default_client',
    );
    return const TrustedOriginConfig(
      apiBaseUrl: baseUrl,
      publicClientKey: clientKey,
    );
  }

  void assertTrustedOrigin() {
    final uri = Uri.tryParse(apiBaseUrl);
    if (uri == null || !uri.hasAuthority || !uri.path.endsWith('/api/v1')) {
      throw const ApiClientException(
        code: 'INVALID_ORIGIN',
        message: 'Pinned mobile API origin must end with /api/v1.',
        requestId: 'local-origin-check',
        retryable: false,
      );
    }
    final isLocalHost = uri.host == '127.0.0.1' ||
        uri.host == 'localhost' ||
        uri.host == '10.0.2.2';
    if (uri.scheme != 'https' && !(allowInsecureLocalHttp && isLocalHost)) {
      throw const ApiClientException(
        code: 'INSECURE_ORIGIN_REJECTED',
        message: 'Production and staging mobile connections require HTTPS.',
        requestId: 'local-origin-check',
        retryable: false,
      );
    }
  }
}

class CreatorApiClient {
  CreatorApiClient({
    required this.originConfig,
    required this.sessionStorage,
    Dio? dio,
  }) : _dio = dio ??
            Dio(
              BaseOptions(
                baseUrl: originConfig.apiBaseUrl,
                connectTimeout: const Duration(seconds: 12),
                receiveTimeout: const Duration(seconds: 15),
                headers: {
                  'Accept': 'application/json',
                  'Content-Type': 'application/json',
                  'X-Mobile-Client-Key': originConfig.publicClientKey,
                },
              ),
            ) {
    originConfig.assertTrustedOrigin();
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          options.headers['X-Request-Id'] = _uuid.v4();
          options.headers['X-Mobile-Client-Key'] = originConfig.publicClientKey;
          final token = await sessionStorage.readAccessToken();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
      ),
    );
  }

  static const _uuid = Uuid();
  final TrustedOriginConfig originConfig;
  final SessionStorage sessionStorage;
  final Dio _dio;

  Future<Response<Map<String, dynamic>>> getJson(
    String path, {
    Map<String, dynamic>? queryParameters,
    Map<String, String>? extraHeaders,
    bool allowNotModified = false,
  }) async {
    try {
      return await _dio.get<Map<String, dynamic>>(
        path,
        queryParameters: queryParameters,
        options: Options(
          headers: extraHeaders,
          validateStatus: (status) =>
              status != null &&
              ((status >= 200 && status < 300) || (allowNotModified && status == 304)),
        ),
      );
    } on DioException catch (e) {
      throw _mapDioException(e);
    }
  }

  Future<Map<String, dynamic>> postJson(
    String path, {
    Map<String, dynamic>? data,
    String? idempotencyKey,
  }) async {
    try {
      final response = await _dio.post<Map<String, dynamic>>(
        path,
        data: data ?? const <String, dynamic>{},
        options: Options(
          headers: idempotencyKey != null ? {'Idempotency-Key': idempotencyKey} : null,
        ),
      );
      return response.data ?? const <String, dynamic>{};
    } on DioException catch (e) {
      throw _mapDioException(e);
    }
  }

  Future<Map<String, dynamic>> patchJson(
    String path, {
    Map<String, dynamic>? data,
    String? idempotencyKey,
  }) async {
    try {
      final response = await _dio.patch<Map<String, dynamic>>(
        path,
        data: data ?? const <String, dynamic>{},
        options: Options(
          headers: idempotencyKey != null ? {'Idempotency-Key': idempotencyKey} : null,
        ),
      );
      return response.data ?? const <String, dynamic>{};
    } on DioException catch (e) {
      throw _mapDioException(e);
    }
  }

  Future<Map<String, dynamic>> deleteJson(String path) async {
    try {
      final response = await _dio.delete<Map<String, dynamic>>(path);
      return response.data ?? const <String, dynamic>{};
    } on DioException catch (e) {
      throw _mapDioException(e);
    }
  }

  Future<Map<String, dynamic>> putBytes(
    String path,
    List<int> bytes, {
    String contentType = 'application/octet-stream',
    void Function(int sent, int total)? onSendProgress,
  }) async {
    try {
      final response = await _dio.put<Map<String, dynamic>>(
        path,
        data: Stream<List<int>>.fromIterable([bytes]),
        onSendProgress: onSendProgress,
        options: Options(
          headers: {
            'Content-Type': contentType,
            'Content-Length': bytes.length,
          },
        ),
      );
      return response.data ?? const <String, dynamic>{};
    } on DioException catch (e) {
      throw _mapDioException(e);
    }
  }

  ApiClientException _mapDioException(DioException e) {
    final status = e.response?.statusCode;
    final payload = e.response?.data;
    if (payload is Map<String, dynamic> && payload['error'] is Map<String, dynamic>) {
      final err = payload['error'] as Map<String, dynamic>;
      final rawFields = (err['fields'] as Map<String, dynamic>?) ?? const {};
      final mappedFields = <String, List<String>>{};
      for (final entry in rawFields.entries) {
        if (entry.value is List) {
          mappedFields[entry.key] =
              (entry.value as List).map((item) => item.toString()).toList();
        }
      }
      return ApiClientException(
        code: err['code']?.toString() ?? 'API_ERROR',
        message: err['message']?.toString() ?? 'Request failed.',
        requestId: err['request_id']?.toString() ?? 'unknown',
        retryable: err['retryable'] == true,
        statusCode: status,
        fieldErrors: mappedFields,
      );
    }

    return ApiClientException(
      code: 'NETWORK_UNAVAILABLE',
      message: 'Unable to reach server. Check your connection and try again.',
      requestId: 'client-network',
      retryable: true,
      statusCode: status,
    );
  }
}
