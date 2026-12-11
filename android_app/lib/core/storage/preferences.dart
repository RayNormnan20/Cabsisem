import 'package:shared_preferences/shared_preferences.dart';

/// Preferencias simples que sobreviven al cierre de la app
/// (URL del servidor, ruta seleccionada y datos ligeros en formato JSON).
class Preferences {
  Preferences._(this._prefs);

  final SharedPreferences _prefs;

  static const String _kBaseUrl = 'base_url';
  static const String _kIdRuta = 'id_ruta_seleccionada';
  static const String _kRutaNombre = 'ruta_nombre_seleccionada';
  static const String _kUltimaDescarga = 'ultima_descarga';
  static const String _kUltimoPull = 'ultimo_pull';
  static const String _kUsuarioJson = 'usuario_json';
  static const String _kCatalogosJson = 'catalogos_json';

  static Future<Preferences> crear() async =>
      Preferences._(await SharedPreferences.getInstance());

  String get baseUrl => _prefs.getString(_kBaseUrl) ?? '';
  Future<void> setBaseUrl(String valor) => _prefs.setString(_kBaseUrl, valor);

  int? get idRuta => _prefs.getInt(_kIdRuta);
  String get rutaNombre => _prefs.getString(_kRutaNombre) ?? '';
  Future<void> setRuta(int id, String nombre) async {
    await _prefs.setInt(_kIdRuta, id);
    await _prefs.setString(_kRutaNombre, nombre);
  }

  Future<void> limpiarRuta() async {
    await _prefs.remove(_kIdRuta);
    await _prefs.remove(_kRutaNombre);
  }

  String? get ultimaDescarga => _prefs.getString(_kUltimaDescarga);
  Future<void> setUltimaDescarga(String iso) =>
      _prefs.setString(_kUltimaDescarga, iso);

  String? get ultimoPull => _prefs.getString(_kUltimoPull);
  Future<void> setUltimoPull(String iso) => _prefs.setString(_kUltimoPull, iso);

  String? get usuarioJson => _prefs.getString(_kUsuarioJson);
  Future<void> setUsuarioJson(String json) =>
      _prefs.setString(_kUsuarioJson, json);

  String? get catalogosJson => _prefs.getString(_kCatalogosJson);
  Future<void> setCatalogosJson(String json) =>
      _prefs.setString(_kCatalogosJson, json);

  /// Borra todo lo del usuario actual (se usa al cerrar sesion).
  Future<void> limpiarSesion() async {
    await _prefs.remove(_kUsuarioJson);
    await limpiarRuta();
  }
}
