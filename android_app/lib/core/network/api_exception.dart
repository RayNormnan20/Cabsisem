/// Error normalizado para toda la app.
///
/// Traduce cualquier fallo (de red o del servidor) a un unico tipo, para que
/// las pantallas solo tengan que mostrar [message].
class ApiException implements Exception {
  ApiException(
    this.message, {
    this.statusCode,
    this.esDeRed = false,
    this.noAutorizado = false,
    this.errores = const {},
  });

  /// Mensaje listo para mostrar al usuario.
  final String message;

  final int? statusCode;

  /// true cuando no hubo respuesta: sin senal, timeout o servidor inalcanzable.
  final bool esDeRed;

  /// true cuando el token no es valido o expiro (HTTP 401).
  final bool noAutorizado;

  /// Errores de validacion por campo (HTTP 422).
  final Map<String, List<String>> errores;

  @override
  String toString() => message;
}
