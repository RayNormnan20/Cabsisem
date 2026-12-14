import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Usuario y clave que el dispositivo recordo del ultimo inicio de sesion.
///
/// Se guardan cifrados por el sistema operativo (Keystore) para poder
/// desbloquear la app SIN conexion: cuando la sesion se cierra sola por
/// inactividad (60 segundos fuera) o por el cambio de dia, la app comprueba la
/// clave contra esta copia local en lugar de esperar al servidor.
class CredencialesLocales {
  const CredencialesLocales({required this.login, required this.password});

  final String login;
  final String password;
}

/// Guarda el token de acceso de Sanctum cifrado por el sistema operativo.
class TokenStore {
  TokenStore._();

  static const FlutterSecureStorage _storage = FlutterSecureStorage();
  static const String _kToken = 'cabsisem_api_token';
  static const String _kLogin = 'cabsisem_login';
  static const String _kPassword = 'cabsisem_password';

  static Future<String?> leer() => _storage.read(key: _kToken);

  static Future<void> guardar(String token) =>
      _storage.write(key: _kToken, value: token);

  static Future<void> borrar() => _storage.delete(key: _kToken);

  /// Recuerda (cifrado) el usuario y la clave del ultimo inicio de sesion.
  static Future<void> guardarCredenciales(String login, String password) async {
    await _storage.write(key: _kLogin, value: login);
    await _storage.write(key: _kPassword, value: password);
  }

  static Future<CredencialesLocales?> leerCredenciales() async {
    final login = await _storage.read(key: _kLogin);
    final password = await _storage.read(key: _kPassword);
    if (login == null || password == null) return null;
    return CredencialesLocales(login: login, password: password);
  }

  static Future<void> borrarCredenciales() async {
    await _storage.delete(key: _kLogin);
    await _storage.delete(key: _kPassword);
  }
}
