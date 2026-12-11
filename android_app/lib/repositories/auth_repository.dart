import '../core/config/app_config.dart';
import '../core/network/api_client.dart';
import '../core/storage/token_store.dart';
import '../models/ruta.dart';
import '../models/usuario.dart';

/// Resultado de un inicio de sesion correcto.
class SesionIniciada {
  const SesionIniciada({
    required this.usuario,
    required this.rutas,
  });

  final Usuario usuario;
  final List<Ruta> rutas;
}

/// Inicio de sesion y consulta del usuario actual.
class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  Future<SesionIniciada> login({
    required String login,
    required String password,
    String deviceName = 'app-movil',
  }) async {
    final respuesta = await _api.post(
      Endpoints.login,
      body: {
        'login': login,
        'password': password,
        'device_name': deviceName,
      },
    );

    final mapa = respuesta as Map;
    await TokenStore.guardar(mapa['token'] as String);

    return SesionIniciada(
      usuario: Usuario.fromJson(mapa['user'] as Map),
      rutas: _leerRutas(mapa['rutas']),
    );
  }

  /// Comprueba si un celular o correo existe (paso 1 del login calculadora).
  Future<bool> existeLogin(String login) async {
    final respuesta = await _api.post(
      Endpoints.loginCheck,
      body: {'login': login},
    );
    final mapa = respuesta as Map;
    return mapa['exists'] == true;
  }

  /// Comprueba que el token guardado sigue siendo valido.
  Future<SesionIniciada> me() async {
    final respuesta = await _api.get(Endpoints.me);
    final mapa = respuesta as Map;

    return SesionIniciada(
      usuario: Usuario.fromJson(mapa['user'] as Map),
      rutas: _leerRutas(mapa['rutas']),
    );
  }

  Future<void> logout() async {
    try {
      await _api.post(Endpoints.logout);
    } finally {
      await TokenStore.borrar();
    }
  }

  List<Ruta> _leerRutas(dynamic datos) {
    if (datos is! List) return const [];
    return datos.whereType<Map>().map((e) => Ruta.fromJson(e)).toList();
  }
}
