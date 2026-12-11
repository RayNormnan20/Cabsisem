import 'dart:async';
import 'dart:convert';

import 'package:flutter/foundation.dart';

import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../core/network/api_exception.dart';
import '../core/services/connectivity_service.dart';
import '../core/services/sync_service.dart';
import '../core/storage/preferences.dart';
import '../core/storage/token_store.dart';
import '../models/abono.dart';
import '../models/catalogo.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../models/dashboard.dart';
import '../models/ruta.dart';
import '../models/usuario.dart';
import '../repositories/abono_repository.dart';
import '../repositories/auth_repository.dart';
import '../repositories/catalogo_repository.dart';
import '../repositories/dashboard_repository.dart';
import '../repositories/ruta_repository.dart';

/// Estado global de la app: sesion, ruta seleccionada, catalogos y la
/// sincronizacion con el servidor. Las pantallas solo leen de aqui.
class AppState extends ChangeNotifier {
  AppState();

  late Preferences prefs;
  late ApiClient api;
  late AuthRepository _auth;
  late RutaRepository _rutas;
  late AbonoRepository _abonos;
  late CatalogoRepository _catalogos;
  late DashboardRepository _dashboard;
  late SyncService _sync;

  Usuario? usuario;
  List<Ruta> rutas = const [];
  Ruta? ruta;
  Catalogo catalogo = Catalogo.vacio;
  Dashboard? dashboard;

  bool iniciando = true;
  bool descargando = false;
  bool sincronizando = false;
  bool cargandoDashboard = false;
  int pendientes = 0;
  String? avisoSync;

  bool _activo = true;

  bool get autenticado => usuario != null;
  bool get enLinea => ConnectivityService.instancia.enLinea;

  // ---------------------------------------------------------------------------
  // Arranque y sesion
  // ---------------------------------------------------------------------------

  Future<void> iniciar() async {
    prefs = await Preferences.crear();
    api = ApiClient(prefs);
    _auth = AuthRepository(api);
    _rutas = RutaRepository(api);
    _abonos = AbonoRepository(api);
    _catalogos = CatalogoRepository(api, prefs);
    _dashboard = DashboardRepository(api);
    _sync = SyncService(api: api, abonos: _abonos, rutas: _rutas, prefs: prefs);

    catalogo = _catalogos.local();
    await ConnectivityService.instancia.iniciar();

    // Al recuperar la senal se sube lo pendiente y se vuelven a pedir los
    // datos del escritorio de la ruta seleccionada (esto cubre el arranque en
    // el que la red aun no estaba lista al abrir la app).
    ConnectivityService.instancia.cambios.listen((enLinea) {
      if (!enLinea || !autenticado) return;
      unawaited(sincronizar());
      if (ruta != null) unawaited(cargarDashboard());
    });

    final token = await TokenStore.leer();
    if (token != null && token.isNotEmpty) {
      try {
        final sesion = await _auth.me();
        usuario = sesion.usuario;
        rutas = sesion.rutas;
        await _rutas.guardarRutas(sesion.rutas);
        await prefs.setUsuarioJson(jsonEncode(sesion.usuario.toJson()));
      } on ApiException catch (error) {
        if (error.noAutorizado) {
          await TokenStore.borrar();
        } else {
          usuario = _usuarioGuardado();
          rutas = await _rutas.rutasLocales();
        }
      }
    }

    final idRuta = prefs.idRuta;
    if (idRuta != null) {
      ruta = await _rutas.rutaLocal(idRuta) ??
          Ruta(idRuta: idRuta, nombre: prefs.rutaNombre);
    }

    pendientes = await _abonos.contarPendientes();
    iniciando = false;
    _notificar();

    // Al arrancar, con sesion y ruta, se piden los datos del escritorio. No se
    // condiciona a enLinea porque ese estado puede venir aun sin resolver: la
    // llamada falla de forma controlada y, al recuperar senal, se reintenta.
    if (autenticado && ruta != null) {
      unawaited(cargarDashboard());
      if (enLinea) unawaited(sincronizar());
    }
  }

  /// Verifica si un celular o correo existe (paso 1 del login calculadora).
  Future<bool> existeLogin(String login) => _auth.existeLogin(login);

  Future<void> login({required String login, required String password}) async {
    final sesion = await _auth.login(login: login, password: password);
    usuario = sesion.usuario;
    rutas = sesion.rutas;
    await _rutas.guardarRutas(sesion.rutas);
    await prefs.setUsuarioJson(jsonEncode(sesion.usuario.toJson()));
    ruta = null;
    dashboard = null;
    await prefs.limpiarRuta();
    pendientes = await _abonos.contarPendientes();
    _notificar();
  }

  Future<void> logout() async {
    try {
      await _auth.logout();
    } catch (_) {
      // Aunque falle en el servidor, la sesion local se cierra igual.
    }
    await AppDatabase.vaciar();
    await prefs.limpiarSesion();
    await prefs.setUltimoPull('');
    await prefs.setUltimaDescarga('');

    usuario = null;
    rutas = const [];
    ruta = null;
    dashboard = null;
    pendientes = 0;
    avisoSync = null;
    _notificar();
  }

  Future<void> guardarBaseUrl(String url) async {
    var limpio = url.trim();
    if (limpio.endsWith('/')) {
      limpio = limpio.substring(0, limpio.length - 1);
    }
    await prefs.setBaseUrl(limpio);
    _notificar();
  }

  String get baseUrl => api.baseUrl;

  // ---------------------------------------------------------------------------
  // Ruta y descarga previa
  // ---------------------------------------------------------------------------

  Future<void> seleccionarRuta(Ruta nueva, {bool descargarDatos = true}) async {
    ruta = nueva;
    dashboard = null;
    await prefs.setRuta(nueva.idRuta, nueva.etiqueta);
    _notificar();
    if (descargarDatos) await descargar();
    unawaited(cargarDashboard());
  }

  /// Pide al servidor las metricas del escritorio para la ruta actual.
  Future<void> cargarDashboard() async {
    final actual = ruta;
    if (actual == null || cargandoDashboard) return;

    cargandoDashboard = true;
    _notificar();
    try {
      dashboard = await _dashboard.cargar(actual.idRuta);
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
        return;
      }
      // Sin conexion se conserva el ultimo dashboard descargado.
    } catch (_) {
      // Se mantiene el dashboard anterior.
    } finally {
      cargandoDashboard = false;
      _notificar();
    }
  }

  /// Vuelve a pedir al servidor las rutas asignadas al usuario.
  Future<void> recargarRutas() async {
    if (!autenticado) return;
    try {
      rutas = await _rutas.descargarRutas();
      avisoSync = null;
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
        return;
      }
      avisoSync = error.message;
    }
    _notificar();
  }

  /// Descarga previa: catalogos, creditos de la ruta y su historial de abonos.
  /// Es lo que permite trabajar despues sin senal.
  Future<void> descargar() async {
    final actual = ruta;
    if (actual == null || descargando) return;

    descargando = true;
    avisoSync = null;
    _notificar();

    try {
      await _catalogos.descargar();
      catalogo = _catalogos.local();
      rutas = await _rutas.descargarRutas();
      await _rutas.descargarCreditos(actual.idRuta);
      try {
        await _rutas.descargarClientes(actual.idRuta);
      } catch (_) {
        // Los clientes no bloquean la descarga previa de creditos/abonos.
      }
      await _abonos.descargarDeRuta(actual.idRuta);
      final ahora = DateTime.now().toIso8601String();
      await prefs.setUltimaDescarga(ahora);
      await prefs.setUltimoPull(ahora);
      await _reaplicarSaldoPendiente(actual.idRuta);
    } on ApiException catch (error) {
      avisoSync = error.message;
    } finally {
      descargando = false;
      pendientes = await _abonos.contarPendientes();
      _notificar();
    }
  }

  Future<void> _reaplicarSaldoPendiente(int idRuta) async {
    final lista = await _rutas.creditosDeRuta(idRuta);
    for (final credito in lista) {
      await _abonos.reaplicarPendientesEnSaldo(credito.idCredito);
    }
  }

  // ---------------------------------------------------------------------------
  // Sincronizacion
  // ---------------------------------------------------------------------------

  Future<void> sincronizar() async {
    if (!autenticado || sincronizando) return;

    if (!enLinea) {
      avisoSync = 'Sin conexion. Se sincronizara cuando vuelva la senal.';
      _notificar();
      return;
    }

    sincronizando = true;
    avisoSync = null;
    _notificar();

    try {
      final resultado = await _sync.sincronizar(idRuta: ruta?.idRuta);
      avisoSync = _mensaje(resultado);
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
        return;
      }
      avisoSync = error.message;
    } catch (_) {
      avisoSync = 'No se pudo sincronizar. Se intentara de nuevo.';
    } finally {
      sincronizando = false;
      pendientes = await _abonos.contarPendientes();
      _notificar();
    }
  }

  String _mensaje(ResultadoSync resultado) {
    if (!resultado.huboMovimiento) return 'Todo sincronizado.';
    final partes = <String>[];
    if (resultado.enviados > 0) partes.add('${resultado.enviados} enviado(s)');
    if (resultado.conError > 0) partes.add('${resultado.conError} con error');
    if (resultado.recibidos > 0) partes.add('${resultado.recibidos} recibido(s)');
    return partes.join(', ');
  }

  Future<void> _sesionExpirada() async {
    await TokenStore.borrar();
    usuario = null;
    rutas = const [];
    ruta = null;
    avisoSync = 'La sesion expiro. Vuelve a iniciar sesion.';
    _notificar();
  }

  // ---------------------------------------------------------------------------
  // Abonos (crear / editar / eliminar sin conexion)
  // ---------------------------------------------------------------------------

  Future<Abono> crearAbono(DatosAbono datos, {required double saldoActual}) async {
    final abono = await _abonos.crearOffline(datos, saldoActual: saldoActual);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return abono;
  }

  Future<Abono> actualizarAbono(Abono original, DatosAbono datos) async {
    final abono = await _abonos.actualizarOffline(original, datos);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return abono;
  }

  Future<void> eliminarAbono(Abono abono) async {
    await _abonos.eliminarOffline(abono);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  // ---------------------------------------------------------------------------
  // Lecturas locales
  // ---------------------------------------------------------------------------

  Future<List<Credito>> creditosDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _rutas.creditosDeRuta(actual.idRuta);
  }

  Future<Credito?> creditoPorId(int idCredito) => _rutas.creditoPorId(idCredito);

  Future<Cliente?> clientePorId(int idCliente) => _rutas.clientePorId(idCliente);

  /// Clientes de la ruta actual (seccion Clientes).
  Future<List<Cliente>> clientesDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _rutas.clientesDeRuta(actual.idRuta);
  }

  /// Vuelve a pedir al servidor los clientes de la ruta actual.
  Future<void> recargarClientes() async {
    final actual = ruta;
    if (actual == null) return;
    await _rutas.descargarClientes(actual.idRuta);
    _notificar();
  }

  Future<List<Abono>> abonos({int? idCredito, String? texto}) async {
    final actual = ruta;
    if (actual == null) return const [];
    return _abonos.listar(idRuta: actual.idRuta, idCredito: idCredito, texto: texto);
  }

  Usuario? _usuarioGuardado() {
    final json = prefs.usuarioJson;
    if (json == null || json.isEmpty) return null;
    try {
      return Usuario.fromJson(jsonDecode(json) as Map);
    } catch (_) {
      return null;
    }
  }

  void _notificar() {
    if (_activo) notifyListeners();
  }

  @override
  void dispose() {
    _activo = false;
    super.dispose();
  }
}
