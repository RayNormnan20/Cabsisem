import 'package:shared_preferences/shared_preferences.dart';

/// Preferencias simples que sobreviven al cierre de la app
/// (ruta seleccionada y datos ligeros en formato JSON).
class Preferences {
  Preferences._(this._prefs);

  final SharedPreferences _prefs;

  static const String _kIdRuta = 'id_ruta_seleccionada';
  static const String _kRutaNombre = 'ruta_nombre_seleccionada';
  static const String _kUltimaDescarga = 'ultima_descarga';
  static const String _kUltimoPull = 'ultimo_pull';
  static const String _kUsuarioJson = 'usuario_json';
  static const String _kUsuarioId = 'usuario_id';
  static const String _kCatalogosJson = 'catalogos_json';
  static const String _kDashboardJson = 'dashboard_json';
  static const String _kDashboardRuta = 'dashboard_id_ruta';
  static const String _kDatosVersion = 'datos_version';
  static const String _kModoOscuro = 'modo_oscuro';

  static Future<Preferences> crear() async =>
      Preferences._(await SharedPreferences.getInstance());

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

  /// Fecha del ultimo pull incremental de una ruta.
  ///
  /// Es por ruta a proposito: cada una tiene su propio historial y usar una
  /// sola fecha global haria que al cambiar de ruta se saltaran abonos
  /// antiguos (o se volviera a bajar todo el historial en cada pasada).
  String? ultimoPullDeRuta(int idRuta) =>
      _prefs.getString('$_kUltimoPull:$idRuta');

  Future<void> setUltimoPullDeRuta(int idRuta, String iso) =>
      _prefs.setString('$_kUltimoPull:$idRuta', iso);

  /// Borra las marcas de pull de todas las rutas (al cambiar de usuario).
  Future<void> limpiarPulls() async {
    final claves = _prefs
        .getKeys()
        .where((clave) => clave.startsWith(_kUltimoPull))
        .toList();
    for (final clave in claves) {
      await _prefs.remove(clave);
    }
  }

  String? get usuarioJson => _prefs.getString(_kUsuarioJson);
  Future<void> setUsuarioJson(String json) =>
      _prefs.setString(_kUsuarioJson, json);

  /// Identificador del ultimo usuario que uso el dispositivo.
  ///
  /// Sirve para conservar los datos locales al cerrar sesion: si vuelve a
  /// entrar el mismo usuario, la app arranca al instante con lo ya descargado
  /// y solo pide los cambios; si entra otro, se limpia la base local.
  int? get usuarioId => _prefs.getInt(_kUsuarioId);
  Future<void> setUsuarioId(int id) => _prefs.setInt(_kUsuarioId, id);

  String? get catalogosJson => _prefs.getString(_kCatalogosJson);
  Future<void> setCatalogosJson(String json) =>
      _prefs.setString(_kCatalogosJson, json);

  /// Ultimas metricas del escritorio y la ruta a la que pertenecen.
  String? get dashboardJson => _prefs.getString(_kDashboardJson);
  String? get dashboardRuta => _prefs.getString(_kDashboardRuta);
  Future<void> setDashboard(String idRuta, String json) async {
    await _prefs.setString(_kDashboardRuta, idRuta);
    await _prefs.setString(_kDashboardJson, json);
  }

  Future<void> limpiarDashboard() async {
    await _prefs.remove(_kDashboardJson);
    await _prefs.remove(_kDashboardRuta);
  }

  /// Version del formato de los datos locales ("datos_version").
  ///
  /// Cuando la app agrega campos nuevos a los datos que guarda (por ejemplo la
  /// forma de pago o el usuario de un abono), sube esta version. Con ella se
  /// fuerza UNA descarga completa: el pull incremental (por fecha) nunca
  /// refrescaria los registros viejos y esos campos se quedarian vacios.
  int get datosVersion => _prefs.getInt(_kDatosVersion) ?? 0;
  Future<void> setDatosVersion(int version) =>
      _prefs.setInt(_kDatosVersion, version);

  /// Modo oscuro (igual que el "dark mode" del panel web). Se recuerda entre
  /// sesiones.
  bool get modoOscuro => _prefs.getBool(_kModoOscuro) ?? false;
  Future<void> setModoOscuro(bool valor) => _prefs.setBool(_kModoOscuro, valor);

  /// Borra los datos del usuario actual (se usa al cerrar sesion).
  ///
  /// La ruta seleccionada se conserva a proposito: al volver a iniciar sesion
  /// la app la restaura (si sigue perteneciendo al usuario), igual que la web.
  Future<void> limpiarSesion() async {
    await _prefs.remove(_kUsuarioJson);
  }
}
