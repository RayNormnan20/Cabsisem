import 'package:dio/dio.dart';

import '../config/app_config.dart';
import '../storage/token_store.dart';
import 'api_exception.dart';

/// Cliente HTTP unico hacia la API v1.
///
/// Adjunta el token de Sanctum y convierte cualquier fallo en [ApiException],
/// de modo que las pantallas no tengan que conocer a Dio.
class ApiClient {
  ApiClient();

  late final Dio _dio = Dio(
    BaseOptions(
      connectTimeout: AppConfig.timeout,
      receiveTimeout: AppConfig.timeout,
      sendTimeout: AppConfig.timeoutSubida,
      // `X-Client-App` delata el origen movil (API/APK) para que el log de
      // actividad de la web muestre "MOVIL APP: ..." en vez de confundirlo con
      // una accion hecha desde el panel web.
      headers: const {
        'Accept': 'application/json',
        'X-Client-App': 'movil',
      },
      responseType: ResponseType.json,
    ),
  );

  /// La app trabaja solo contra la API de produccion.
  String get baseUrl => AppConfig.defaultBaseUrl;

  Future<Options> _opciones() async {
    final token = await TokenStore.leer();
    return Options(
      headers: {
        if (token != null && token.isNotEmpty) 'Authorization': 'Bearer $token',
      },
    );
  }

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) async {
    final opciones = await _opciones();
    return _ejecutar(
      () => _dio.get('$baseUrl$path', queryParameters: query, options: opciones),
    );
  }

  Future<dynamic> post(String path, {Object? body}) async {
    final opciones = await _opciones();
    return _ejecutar(() => _dio.post('$baseUrl$path', data: body, options: opciones));
  }

  Future<dynamic> put(String path, {Object? body}) async {
    final opciones = await _opciones();
    return _ejecutar(() => _dio.put('$baseUrl$path', data: body, options: opciones));
  }

  Future<dynamic> patch(String path, {Object? body}) async {
    final opciones = await _opciones();
    return _ejecutar(() => _dio.patch('$baseUrl$path', data: body, options: opciones));
  }

  Future<dynamic> delete(String path) async {
    final opciones = await _opciones();
    return _ejecutar(() => _dio.delete('$baseUrl$path', options: opciones));
  }

  Future<dynamic> _ejecutar(Future<Response<dynamic>> Function() solicitud) async {
    try {
      final respuesta = await solicitud();
      return respuesta.data;
    } on DioException catch (error) {
      throw _traducir(error);
    }
  }

  ApiException _traducir(DioException error) {
    switch (error.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
      case DioExceptionType.transformTimeout:
        return ApiException(
          'La conexion tardo demasiado. Revisa tu senal.',
          esDeRed: true,
        );
      case DioExceptionType.connectionError:
        return ApiException('Sin conexion al servidor.', esDeRed: true);
      case DioExceptionType.badCertificate:
        return ApiException('Certificado del servidor no valido.', esDeRed: true);
      case DioExceptionType.cancel:
        return ApiException('Solicitud cancelada.', esDeRed: true);
      case DioExceptionType.badResponse:
        return _traducirRespuesta(error.response);
      case DioExceptionType.unknown:
        return ApiException(
          'No se pudo conectar. Verifica la URL y tu red.',
          esDeRed: true,
        );
    }
  }

  ApiException _traducirRespuesta(Response<dynamic>? respuesta) {
    final codigo = respuesta?.statusCode;
    final cuerpo = respuesta?.data;

    String mensaje = 'Ocurrio un error inesperado.';
    Map<String, List<String>> errores = const {};

    if (cuerpo is Map) {
      if (cuerpo['message'] is String && (cuerpo['message'] as String).isNotEmpty) {
        mensaje = cuerpo['message'] as String;
      }
      final mapaErrores = cuerpo['errors'];
      if (mapaErrores is Map) {
        errores = mapaErrores.map(
          (clave, valor) => MapEntry(
            clave.toString(),
            valor is List ? valor.map((e) => e.toString()).toList() : [valor.toString()],
          ),
        );
        if (errores.isNotEmpty && (cuerpo['message'] == null)) {
          mensaje = errores.values.first.first;
        }
      }
    }

    return ApiException(
      mensaje,
      statusCode: codigo,
      noAutorizado: codigo == 401,
      errores: errores,
    );
  }
}
