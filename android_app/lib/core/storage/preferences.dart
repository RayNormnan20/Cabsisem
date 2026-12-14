import 'package:shared_preferences/shared_preferences.dart';

/// Preferencias simples que sobreviven al cierre de la app
/// (ruta seleccionada y datos ligeros en formato JSON).
///
/// Las claves que dependen del usuario (ruta elegida, dashboard, marcas de
/// pull, version de datos) se guardan por usuario. Asi, al cambiar de usuario
/// en el mismo celular, cada uno conserva lo suyo y no se vuelve a descargar
/// lo que ya tenia. Las claves globales (usuario actual, catalogos, tema) no
/// cambian con el usuario.
class Preferences {
  Preferences._(this._prefs, this._usuarioActual);

  final SharedPreferences _prefs;

  /// Usuario cuyos datos dependientes del usuario se leen/escriben ahora.
  int _usuarioActual;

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

  /// Clave dependiente del usuario actual.
  String _de(String clave) => 'u$_usuarioActual:$clave';

  static Future<Preferences> crear() async {
    final prefs = await SharedPreferences.getInstance();
    final usuarioId = prefs.getInt(_kUsuarioId) ?? 0;
    final instancia = Preferences._(prefs, usuarioId);
    await instancia._migrarClavesAntiguas(usuarioId);
    return instancia;
  }

  /// Pasa las claves globales de versiones anteriores (una base unica, un solo
  /// usuario) al espacio del usuario que las estaba usando, para no perder la
  /// ruta elegida, el dashboard ni las marcas de pull al actualizar la app.
  Future<void> _migrarClavesAntiguas(int usuarioId) async {
    if (usuarioId <= 0) return;
    const simples = [
      _kIdRuta,
      _kRutaNombre,
      _kUltimaDescarga,
      _kDashboardJson,
      _kDashboardRuta,
      _kDatosVersion,
    ];
    for (final clave in simples) {
      final valor = _prefs.get(clave);
      if (valor == null) continue;
      await _copiar(_de(clave), valor);
      await _prefs.remove(clave);
    }
    for (final clave in _prefs.getKeys().toList()) {
      if (!clave.startsWith(_kUltimoPull)) continue;
      final valor = _prefs.get(clave);
      if (valor == null) continue;
      await _copiar(_de(clave), valor);
      await _prefs.remove(clave);
    }
  }

  Future<void> _copiar(String destino, Object valor) async {
    if (_prefs.containsKey(destino)) return;
    if (valor is int) {
      await _prefs.setInt(destino, valor);
    } else if (valor is bool) {
      await _prefs.setBool(destino, valor);
    } else if (valor is double) {
      await _prefs.setDouble(destino, valor);
    } else if (valor is List<String>) {
      await _prefs.setStringList(destino, valor);
    } else {
      await _prefs.setString(destino, valor.toString());
    }
  }

  int? get idRuta => _prefs.getInt(_de(_kIdRuta));
  String get rutaNombre => _prefs.getString(_de(_kRutaNombre)) ?? '';
  Future<void> setRuta(int id, String nombre) async {
    await _prefs.setInt(_de(_kIdRuta), id);
    await _prefs.setString(_de(_kRutaNombre), nombre);
  }

  Future<void> limpiarRuta() async {
    await _prefs.remove(_de(_kIdRuta));
    await _prefs.remove(_de(_kRutaNombre));
  }

  String? get ultimaDescarga => _prefs.getString(_de(_kUltimaDescarga));
  Future<void> setUltimaDescarga(String iso) =>
      _prefs.setString(_de(_kUltimaDescarga), iso);

  /// Fecha del ultimo pull incremental de una ruta.
  ///
  /// Es por ruta a proposito: cada una tiene su propio historial y usar una
  /// sola fecha global haria que al cambiar de ruta se saltaran abonos
  /// antiguos (o se volviera a bajar todo el historial en cada pasada).
  String? ultimoPullDeRuta(int idRuta) =>
      _prefs.getString(_de('$_kUltimoPull:$idRuta'));

  Future<void> setUltimoPullDeRuta(int idRuta, String iso) =>
      _prefs.setString(_de('$_kUltimoPull:$idRuta'), iso);

  /// Borra las marcas de pull de todas las rutas del usuario actual.
  Future<void> limpiarPulls() async {
    final prefijo = _de(_kUltimoPull);
    final claves =
        _prefs.getKeys().where((clave) => clave.startsWith(prefijo)).toList();
    for (final clave in claves) {
      await _prefs.remove(clave);
    }
  }

  String? get usuarioJson => _prefs.getString(_kUsuarioJson);
  Future<void> setUsuarioJson(String json) =>
      _prefs.setString(_kUsuarioJson, json);

  /// Identificador del ultimo usuario que uso el dispositivo.
  ///
  /// Es global: sirve para saber de quien son los datos locales al arrancar y
  /// para que la app abra la base correcta sin volver a descargar.
  int? get usuarioId => _prefs.getInt(_kUsuarioId);

  /// Cambia el usuario actual (mueve tambien las claves por usuario).
  Future<void> setUsuarioId(int id) async {
    _usuarioActual = id;
    await _prefs.setInt(_kUsuarioId, id);
  }

  String? get catalogosJson => _prefs.getString(_kCatalogosJson);
  Future<void> setCatalogosJson(String json) =>
      _prefs.setString(_kCatalogosJson, json);

  /// Ultimas metricas del escritorio y la ruta a la que pertenecen.
  String? get dashboardJson => _prefs.getString(_de(_kDashboardJson));
  String? get dashboardRuta => _prefs.getString(_de(_kDashboardRuta));
  Future<void> setDashboard(String idRuta, String json) async {
    await _prefs.setString(_de(_kDashboardRuta), idRuta);
    await _prefs.setString(_de(_kDashboardJson), json);
  }

  Future<void> limpiarDashboard() async {
    await _prefs.remove(_de(_kDashboardJson));
    await _prefs.remove(_de(_kDashboardRuta));
  }

  /// Version del formato de los datos locales ("datos_version").
  ///
  /// Cuando la app agrega campos nuevos a los datos que guarda (por ejemplo la
  /// forma de pago o el usuario de un abono), sube esta version. Con ella se
  /// fuerza UNA descarga completa: el pull incremental (por fecha) nunca
  /// refrescaria los registros viejos y esos campos se quedarian vacios.
  int get datosVersion => _prefs.getInt(_de(_kDatosVersion)) ?? 0;
  Future<void> setDatosVersion(int version) =>
      _prefs.setInt(_de(_kDatosVersion), version);

  /// Modo oscuro (igual que el "dark mode" del panel web). Se recuerda entre
  /// sesiones.
  bool get modoOscuro => _prefs.getBool(_kModoOscuro) ?? false;
  Future<void> setModoOscuro(bool valor) => _prefs.setBool(_kModoOscuro, valor);

  /// Borra los datos del usuario actual (se usa al cerrar sesion).
  ///
  /// La base local, la ruta y las preferencias del usuario se conservan a
  /// proposito: al volver a iniciar sesion la app arranca de inmediato con lo
  /// ya descargado, sin volver a bajar nada.
  Future<void> limpiarSesion() async {
    await _prefs.remove(_kUsuarioJson);
  }
}
