import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Guarda el token de acceso de Sanctum cifrado por el sistema operativo.
class TokenStore {
  TokenStore._();

  static const FlutterSecureStorage _storage = FlutterSecureStorage();
  static const String _kToken = 'cabsisem_api_token';

  static Future<String?> leer() => _storage.read(key: _kToken);

  static Future<void> guardar(String token) =>
      _storage.write(key: _kToken, value: token);

  static Future<void> borrar() => _storage.delete(key: _kToken);
}
