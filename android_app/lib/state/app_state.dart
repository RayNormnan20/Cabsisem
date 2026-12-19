import 'dart:async';
import 'dart:convert';

import 'package:flutter/widgets.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../core/network/api_exception.dart';
import '../core/realtime/realtime_service.dart';
import '../core/services/connectivity_service.dart';
import '../core/services/sync_service.dart';
import '../core/storage/preferences.dart';
import '../core/storage/token_store.dart';
import '../models/abono.dart';
import '../models/catalogo.dart';
import '../models/cliente.dart';
import '../models/comprobante_abono.dart';
import '../models/concepto_caja.dart';
import '../models/credito.dart';
import '../models/credito_vencido.dart';
import '../models/dashboard.dart';
import '../models/ruta.dart';
import '../models/usuario.dart';
import '../models/yape_cliente.dart';
import '../repositories/abono_repository.dart';
import '../repositories/auth_repository.dart';
import '../repositories/catalogo_repository.dart';
import '../repositories/cliente_repository.dart';
import '../repositories/comprobante_abono_repository.dart';
import '../repositories/concepto_caja_repository.dart';
import '../repositories/credito_repository.dart';
import '../repositories/dashboard_repository.dart';
import '../repositories/ruta_repository.dart';

/// Estado global de la app: sesion, ruta seleccionada, catalogos y la
/// sincronizacion con el servidor. Las pantallas solo leen de aqui.
class AppState extends ChangeNotifier with WidgetsBindingObserver {
  AppState();

  late Preferences prefs;
  late ApiClient api;
  late AuthRepository _auth;
  late RutaRepository _rutas;
  late AbonoRepository _abonos;
  late ClienteRepository _clientesRepo;
  late CreditoRepository _creditosRepo;
  late ConceptoCajaRepository _conceptosCaja;
  late ComprobanteAbonoRepository _comprobantes;
  late CatalogoRepository _catalogos;
  late DashboardRepository _dashboard;
  late SyncService _sync;

  Usuario? usuario;
  List<Ruta> rutas = const [];
  Ruta? ruta;
  Catalogo catalogo = Catalogo.vacio;
  Dashboard? dashboard;

  /// Version del formato de los datos locales. Se sube cuando la app agrega
  /// campos nuevos (forma de pago y usuario del abono) para forzar una unica
  /// descarga completa que los traiga; el pull incremental no los refresca.
  ///
  /// v3: corrige la lista de clientes (antes solo quedaban los que tenian un
  /// credito activo porque la descarga de creditos borraba la tabla). El salto
  /// de version fuerza UNA descarga completa que deja la lista bien.
  ///
  /// v4: "Conceptos de Abonos". Sube para forzar UNA descarga completa que (1)
  /// vuelve a bajar TODOS los clientes de la ruta (repara equipos que quedaron
  /// con la lista reducida) y (2) llena la tabla local `conceptos_caja` que se
  /// acaba de crear.
  ///
  /// v6: el listado por cliente de "Abonos" (pestana Creditos) ahora muestra
  /// tambien los creditos CANCELADOS. Sube para forzar UNA descarga completa
  /// que traiga esos creditos, que antes se filtraban en el endpoint.
  ///
  /// v7: clientes, creditos y conceptos de caja se pueden crear/editar/eliminar
  /// sin conexion (igual que los abonos). Sube para forzar UNA descarga
  /// completa que deje esas tablas con sus columnas de sincronizacion
  /// (`estado_sync`, `client_uuid`) bien llenas.
  ///
  /// v8: el interruptor "Enviar comprobante" deja de ser una preferencia local
  /// y pasa a depender de la configuracion general del web (`abono_flags`
  /// -> `preguntar_comprobante_efectivo`). Sube para forzar UNA descarga
  /// completa que refresque el catalogo cacheado con el nuevo flag.
  static const int _datosVersionActual = 8;

  bool iniciando = true;
  bool descargando = false;
  bool sincronizando = false;
  bool cargandoDashboard = false;
  int pendientes = 0;
  String? avisoSync;

  /// Modo oscuro activo (se recuerda en las preferencias). Igual que el
  /// "dark mode" del panel web, aplica a todas las vistas de la app.
  bool modoOscuro = false;

  /// Segundos que el usuario puede estar FUERA de la app antes de que se
  /// bloquee la sesion y se le vuelva a pedir la contraseña al regresar.
  static const int _segundosBloqueo = 60;

  /// Cada cuanto se refresca la marca de actividad mientras la app esta al
  /// frente (para medir bien el tiempo de salida y detectar el cambio de dia).
  static const Duration _intervaloLatido = Duration(seconds: 15);

  /// Respaldo de la sincronizacion automatica: solo actua cuando el canal en
  /// vivo (Pusher) no esta conectado. Con el socket arriba, lo que se registra
  /// en el web llega al instante y este sondeo no corre.
  static const Duration _intervaloAutoSync = Duration(seconds: 60);

  /// Cada cuanto se vuelven a pedir los catalogos (con ellos, la configuracion
  /// general del web: "abono_flags") durante una misma sesion. Asi un cambio
  /// que el admin haga en el web (por ejemplo desactivar la pregunta del
  /// comprobante en efectivo) llega solo al telefono, sin reiniciar sesion.
  /// Se alinea con la sincronizacion automatica; el intervalo evita repetir la
  /// consulta en cada sincronizacion.
  static const Duration _intervaloRefrescoCatalogos = Duration(seconds: 45);

  /// `true` cuando la sesion esta bloqueada y se debe pedir la contraseña para
  /// continuar. La navegacion (donde estaba el usuario) NO se pierde: se cubre
  /// con la pantalla de desbloqueo y al ingresar se vuelve tal cual estaba.
  bool bloqueado = false;

  /// `true` si el desbloqueo exige celular + contraseña (cierre diario a las 12
  /// de la noche); `false` si basta la contraseña (bloqueo por inactividad).
  bool _bloqueoPideLogin = false;

  /// Mensaje que explica por que se bloqueo la sesion (se muestra al ingresar).
  String? avisoBloqueo;

  bool _enPrimerPlano = true;
  Timer? _latido;
  Timer? _autosync;

  // Canal en vivo (Pusher): refleja al instante lo registrado en el web.
  RealtimeService? _realtime;
  String? _canalRuta;
  Timer? _syncVivo;

  /// Canal publico global donde el web avisa que guardo la configuracion
  /// general (ajustes). El telefono lo escucha para aplicar los cambios al
  /// instante, sin esperar al refresco periodico.
  static const String _canalConfiguracion = 'configuracion';

  bool _activo = true;
  Timer? _timerAviso;

  // Si llega una peticion de sincronizar mientras hay otra en curso, se
  // recuerda para repetirla al terminar (no se solapan dos pasadas).
  bool _resyncPendiente = false;
  bool _resyncReconciliar = false;
  bool _resyncVisible = false;

  // Evita que se solapen dos descargas completas (incluida la fase pesada del
  // historial de abonos, que corre en segundo plano).
  bool _descargaEnCurso = false;

  // Rutas cuya lista completa de clientes ya se bajo en esta sesion. Evita
  // repetir la misma descarga en cada arranque, cambio de ruta o recuperacion
  // de senal (eran consultas redundantes).
  final Set<int> _clientesAlDia = <int>{};

  // Igual que los clientes, pero para los "Conceptos de Abonos" (conceptos de
  // caja) de cada ruta.
  final Set<int> _conceptosAlDia = <int>{};

  // Igual que los anteriores, pero para los "Comprobantes de Abonos" de cada
  // ruta (imagen/PDF enviado al cliente).
  final Set<int> _comprobantesAlDia = <int>{};

  // Momento en que se pidieron por ultima vez los catalogos (y con ellos los
  // "abono_flags" de configuracion general, que el admin cambia en el web).
  // Mientras haya conexion se vuelven a pedir cada `_intervaloRefrescoCatalogos`
  // para que un cambio de "Administrar la configuracion general" llegue a TODOS
  // los usuarios sin reiniciar sesion.
  DateTime? _catalogosRefrescadosEn;

  bool get autenticado => usuario != null;
  bool get enLinea => ConnectivityService.instancia.enLinea;

  /// `true` cuando el desbloqueo debe pedir celular + contraseña.
  bool get bloqueoPideLogin => _bloqueoPideLogin;

  // ---------------------------------------------------------------------------
  // Arranque y sesion
  // ---------------------------------------------------------------------------

  Future<void> iniciar() async {
    prefs = await Preferences.crear();
    // Se observan los cambios de ciclo de vida (app al frente / en segundo
    // plano) para bloquear la sesion si el usuario se ausenta mas de 60 seg.
    WidgetsBinding.instance.addObserver(this);
    // Cada usuario tiene su propia base local: se abre la del ultimo usuario
    // que uso el equipo para arrancar al instante con sus datos, sin volver a
    // descargar lo que ya tenia.
    await AppDatabase.abrirPara(prefs.usuarioId ?? 0);
    api = ApiClient();
    _auth = AuthRepository(api);
    _rutas = RutaRepository(api);
    _abonos = AbonoRepository(api);
    _clientesRepo = ClienteRepository();
    _creditosRepo = CreditoRepository(api);
    _conceptosCaja = ConceptoCajaRepository(api);
    _comprobantes = ComprobanteAbonoRepository(api);
    _catalogos = CatalogoRepository(api, prefs);
    _dashboard = DashboardRepository(api);
    _sync = SyncService(
      api: api,
      abonos: _abonos,
      clientes: _clientesRepo,
      creditos: _creditosRepo,
      conceptos: _conceptosCaja,
      comprobantes: _comprobantes,
      rutas: _rutas,
      prefs: prefs,
    );

    catalogo = _catalogos.local();
    modoOscuro = prefs.modoOscuro;
    await ConnectivityService.instancia.iniciar();

    // Al recuperar la senal se sube lo pendiente y se piden los cambios en
    // segundo plano (cubre tambien el arranque en el que la red aun no estaba).
    ConnectivityService.instancia.cambios.listen((enLinea) {
      if (!enLinea || !autenticado) return;
      unawaited(_trasRecuperarSenal());
    });

    // 1) Sesion y ruta se restauran del almacenamiento local: la app queda
    //    usable al instante, sin esperar a la red (local-first).
    usuario = _usuarioGuardado();
    rutas = await _rutas.rutasLocales();
    final idRuta = prefs.idRuta;
    if (idRuta != null) {
      ruta = await _rutas.rutaLocal(idRuta) ??
          Ruta(idRuta: idRuta, nombre: prefs.rutaNombre);
    }
    pendientes = await _abonos.contarPendientes();

    final conRuta = autenticado && ruta != null;
    if (conRuta) {
      _cargarDashboardLocal(ruta!.idRuta);
      unawaited(_cargarDashboard(ruta!.idRuta));
    }

    // Si la sesion se restauro pero el usuario estuvo fuera mas de 60 seg, o ya
    // cambio el dia, se arranca bloqueado (pidiendo clave o celular+clave).
    _evaluarBloqueo();
    if (autenticado && !bloqueado) _iniciarLatido();

    iniciando = false;
    _notificar();

    // 2) En segundo plano, sin bloquear: se valida el token y se sincroniza.
    unawaited(_refrescarSesion());
    if (conRuta) unawaited(_sincronizarInicial(ruta!.idRuta));
  }

  /// Revalida la sesion contra el servidor. Si falla por red se conserva la
  /// sesion local; si el token fue revocado se vuelve al login.
  Future<void> _refrescarSesion() async {
    final token = await TokenStore.leer();
    if (token == null || token.isEmpty) return;
    try {
      final sesion = await _auth.me();
      usuario = sesion.usuario;
      rutas = sesion.rutas;
      await _rutas.guardarRutas(sesion.rutas);
      await prefs.setUsuarioJson(jsonEncode(sesion.usuario.toJson()));
      await prefs.setUsuarioId(sesion.usuario.id);
      _notificar();
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await TokenStore.borrar();
        usuario = null;
        rutas = const [];
        ruta = null;
        // Se usa el aviso con temporizador: si no, el mensaje se queda pegado
        // y reaparece en el panel despues de volver a iniciar sesion.
        _mostrarAviso('La sesion expiro. Vuelve a iniciar sesion.');
        _notificar();
      }
    } catch (_) {
      // Sin red: se sigue trabajando con los datos locales.
    }
  }

  /// Sincroniza cuando vuelve la senal: refresca el escritorio y decide entre
  /// descarga completa (ruta nueva en el dispositivo) o pull incremental.
  Future<void> _trasRecuperarSenal() async {
    // Al volver la conexion se reengancha el canal en vivo.
    _iniciarRealtime();
    // Si se cerro sesion sin conexion y se volvio a entrar sin conexion, el
    // equipo tiene la sesion local pero NO el token; se recupera antes de
    // sincronizar (si no, la primera pasada daria "sesion expirada").
    await _asegurarToken();
    final actual = ruta;
    if (actual == null) {
      unawaited(sincronizar(silencioso: true));
      return;
    }
    unawaited(_cargarDashboard(actual.idRuta));
    unawaited(_sincronizarInicial(actual.idRuta));
  }

  /// Garantiza que haya un token de sesion antes de sincronizar.
  ///
  /// Al cerrar sesion se borra el token local; si eso ocurre SIN conexion, el
  /// servidor no llega a invalidarlo y luego se puede volver a entrar sin
  /// conexion (sesion local + credenciales guardadas) pero SIN token. Esa
  /// sesion debe poder subir sus registros en cuanto vuelva la senal, asi que
  /// aqui se recupera un token nuevo con las credenciales guardadas.
  Future<void> _asegurarToken() async {
    final token = await TokenStore.leer();
    if (token != null && token.isNotEmpty) return;

    final credenciales = await TokenStore.leerCredenciales();
    if (credenciales == null) return;

    try {
      final sesion = await _auth.login(
        login: credenciales.login,
        password: credenciales.password,
      );
      usuario = sesion.usuario;
      rutas = sesion.rutas;
      await _rutas.guardarRutas(sesion.rutas);
      await prefs.setUsuarioJson(jsonEncode(sesion.usuario.toJson()));
      _notificar();
    } catch (_) {
      // Si no se puede renovar (credenciales cambiadas o sin red real), la
      // sincronizacion lo resolvera pidiendo volver a iniciar sesion.
    }
  }

  /// Sincroniza la ruta activa reutilizando lo que ya hay en el telefono.
  ///
  /// Si la ruta nunca se ha descargado en este dispositivo (no hay marca del
  /// ultimo pull de esa ruta) se hace la descarga previa completa; si ya esta,
  /// solo se piden los cambios. Asi no se vuelve a bajar todo el historial de
  /// abonos en cada arranque o cambio de ruta.
  Future<void> _sincronizarInicial(int idRuta) async {
    if (!enLinea) return;

    // Si cambió el formato de los datos locales (campos nuevos como la forma
    // de pago o el usuario del abono), se rehace una descarga completa UNA sola
    // vez. Sin esto la descarga completa no vuelve a correr y esos campos se
    // quedan vacios en los datos ya guardados. Si falla por red, se reintenta
    // en el proximo intento de sincronizar.
    if (prefs.datosVersion != _datosVersionActual) {
      await descargar(forzarCompleto: true);
      if (prefs.datosVersion != _datosVersionActual) return;
    }

    if (prefs.ultimoPullDeRuta(idRuta) == null) {
      await descargar();
      return;
    }

    // Catalogos (incluidos los "abono_flags"): se refrescan con el intervalo
    // de refresco para que los cambios de configuracion general hechos en el
    // web lleguen sin reiniciar sesion (no solo una vez por sesion).
    await _refrescarCatalogosSiToca();

    // La ruta ya esta en el telefono. Los catalogos se piden de forma
    // incremental con la marca del ultimo pull: solo bajan los cambios hechos
    // en el web desde entonces (la marca la fija [descargar], no aqui).
    final catalogoSince = prefs.ultimoPullCatalogosDeRuta(idRuta);

    // La lista completa de clientes (seccion Clientes) se baja una sola vez por
    // ruta en la sesion: es pequena y asi se asegura que aparezcan TODOS los
    // clientes de la ruta, incluidos los que no tienen credito activo. El
    // control evita repetir la misma consulta en cada arranque o recuperacion
    // de senal.
    if (_clientesAlDia.add(idRuta)) {
      try {
        await _rutas.descargarClientes(idRuta, since: catalogoSince);
        _notificar();
      } catch (_) {
        // Si falla, se reintentara en el proximo intento de sincronizar.
        _clientesAlDia.remove(idRuta);
      }
    }

    // Igual que los clientes: si la ruta ya estaba en el equipo pero aun no
    // tiene los "yapes del día", se bajan aparte (lista pequena).
    final yapes = await _rutas.yapesDeRuta(idRuta);
    if (yapes.isEmpty) {
      try {
        await _rutas.descargarYapes(idRuta, since: catalogoSince);
        _notificar();
      } catch (_) {
        // Si falla, se continua con la sincronizacion incremental.
      }
    }

    // "Conceptos de Abonos" (conceptos de caja) de la ruta: se bajan una vez
    // por ruta en la sesion, como los clientes.
    if (_conceptosAlDia.add(idRuta)) {
      try {
        await _conceptosCaja.descargarDeRuta(idRuta, since: catalogoSince);
        _notificar();
      } catch (_) {
        _conceptosAlDia.remove(idRuta);
      }
    }

    // "Comprobantes de Abonos" de la ruta: se bajan una vez por ruta en la
    // sesion, como los conceptos de caja.
    if (_comprobantesAlDia.add(idRuta)) {
      try {
        await _comprobantes.descargarDeRuta(idRuta, since: catalogoSince);
        _notificar();
      } catch (_) {
        _comprobantesAlDia.remove(idRuta);
      }
    }

    await sincronizar(silencioso: true);
  }

  /// Vuelve a pedir los catalogos (y con ellos los "abono_flags" de
  /// configuracion general del web) si ya paso `_intervaloRefrescoCatalogos`.
  ///
  /// Con [forzar] se salta el intervalo: se usa cuando el web avisa en vivo
  /// (`configuracion.actualizada`) que los ajustes cambiaron, para aplicarlos al
  /// instante. El intervalo evita repetir la consulta en cada sincronizacion.
  Future<void> _refrescarCatalogosSiToca({bool forzar = false}) async {
    if (!enLinea) return;
    final ahora = DateTime.now();
    final ultimo = _catalogosRefrescadosEn;
    if (!forzar &&
        ultimo != null &&
        ahora.difference(ultimo) < _intervaloRefrescoCatalogos) {
      return;
    }
    try {
      await _catalogos.descargar();
      catalogo = _catalogos.local();
      _catalogosRefrescadosEn = ahora;
      _notificar();
    } catch (_) {
      // Sin red o error: se reintentara en la proxima sincronizacion.
    }
  }

  /// Verifica si un celular o correo existe (paso 1 del login calculadora).
  Future<bool> existeLogin(String login) => _auth.existeLogin(login);

  Future<void> login({required String login, required String password}) async {
    final sesion = await _auth.login(login: login, password: password);

    // Cada usuario tiene sus propios datos y preferencias en el celular: al
    // entrar otro usuario NO se borra nada. Solo se cambia a su base local y a
    // sus claves; si ya habia entrado antes, la app arranca al instante con lo
    // ya descargado (sin volver a bajar la ruta entera).
    await prefs.setUsuarioId(sesion.usuario.id);
    await AppDatabase.abrirPara(sesion.usuario.id);
    _clientesAlDia.clear();
    _conceptosAlDia.clear();
    _comprobantesAlDia.clear();
    _catalogosRefrescadosEn = null;

    usuario = sesion.usuario;
    rutas = sesion.rutas;
    await _rutas.guardarRutas(sesion.rutas);
    await prefs.setUsuarioJson(jsonEncode(sesion.usuario.toJson()));
    // Copia para poder volver a entrar SIN conexion incluso despues de cerrar
    // sesion (el paso 1 y la clave se validan localmente).
    await prefs.setUltimoUsuarioJson(jsonEncode(sesion.usuario.toJson()));

    // Se recuerda la ultima ruta usada (como la web) si sigue perteneciendo al
    // usuario. Si no, se deja sin ruta y se le pedira elegir una.
    final anterior = prefs.idRuta;
    Ruta? restaurada;
    if (anterior != null) {
      for (final candidata in sesion.rutas) {
        if (candidata.idRuta == anterior) {
          restaurada = candidata;
          break;
        }
      }
    }
    ruta = restaurada;
    if (restaurada != null) {
      await prefs.setRuta(restaurada.idRuta, restaurada.etiqueta);
      _cargarDashboardLocal(restaurada.idRuta);
    } else {
      await prefs.limpiarRuta();
      dashboard = null;
    }

    pendientes = await _abonos.contarPendientes();

    // Inicio de sesion correcto: se marca el dia (login diario, igual que la
    // web) y se guarda la copia local cifrada de las credenciales para poder
    // desbloquear sin conexion.
    bloqueado = false;
    avisoBloqueo = null;
    // Al volver a iniciar sesion se limpia cualquier aviso anterior (p. ej. el
    // de "la sesion expiro") para que no quede pegado en el panel.
    _mostrarAviso(null);
    await TokenStore.guardarCredenciales(login, password);
    await prefs.setLoginUsado(login);
    await prefs.setDiaLogin(_hoy());
    await prefs.setUltimaActividad(DateTime.now());
    _iniciarLatido();

    _notificar();

    // Los datos salen de local de inmediato; la red corre en segundo plano.
    if (ruta != null) {
      unawaited(_cargarDashboard(ruta!.idRuta));
      unawaited(_sincronizarInicial(ruta!.idRuta));
    }
  }

  Future<void> logout() async {
    _detenerLatido();
    bloqueado = false;
    avisoBloqueo = null;
    try {
      await _auth.logout();
    } catch (_) {
      // Aunque falle en el servidor, la sesion local se cierra igual.
    }
    // La base local y la ruta se conservan: si vuelve a entrar el mismo
    // usuario, la app arranca de inmediato con lo ya descargado.
    //
    // La copia cifrada de las credenciales y la ficha del ultimo usuario
    // TAMBIEN se conservan: tras cerrar sesion se sigue pidiendo usuario y
    // clave, pero si no hay conexion se pueden validar contra esta copia local
    // y volver a entrar (ya no hace falta internet). `limpiarSesion()` borra
    // solo la sesion ACTIVA, asi que al reabrir la app se vuelve a pedir login.
    await prefs.limpiarSesion();

    usuario = null;
    rutas = const [];
    ruta = null;
    dashboard = null;
    pendientes = 0;
    avisoSync = null;
    _notificar();
  }

  /// Desbloquea la sesion tras el cierre automatico (por inactividad o por el
  /// cambio de dia).
  ///
  /// La comprobacion es LOCAL (contra la copia cifrada de las credenciales),
  /// asi funciona tambien sin conexion. Devuelve `true` si la clave es correcta.
  Future<bool> desbloquear({
    required String password,
    String? login,
    required bool requiereLoginCompleto,
  }) async {
    final credenciales = await TokenStore.leerCredenciales();

    // Sin copia local (p.ej. primera vez tras actualizar): se intenta el login
    // real contra el servidor.
    if (credenciales == null) {
      if (login == null || login.isEmpty) return false;
      try {
        await this.login(login: login, password: password);
        return true;
      } on ApiException catch (error) {
        // Sin conexion y con una sesion ya abierta en el equipo: se permite
        // entrar igual (el dispositivo ya estaba autenticado). La copia cifrada
        // se volvera a guardar en el siguiente inicio de sesion con internet.
        if (error.esDeRed && usuario != null) {
          bloqueado = false;
          avisoBloqueo = null;
          await prefs.setDiaLogin(_hoy());
          await prefs.setUltimaActividad(DateTime.now());
          _iniciarLatido();
          _notificar();
          return true;
        }
        rethrow;
      }
    }

    final loginOk = !requiereLoginCompleto || login == credenciales.login;
    if (!loginOk || password != credenciales.password) return false;

    bloqueado = false;
    avisoBloqueo = null;
    await prefs.setDiaLogin(_hoy());
    await prefs.setUltimaActividad(DateTime.now());
    _iniciarLatido();
    _notificar();
    return true;
  }

  /// `true` si el equipo ya tiene guardado el acceso de [login] (sesion local +
  /// copia cifrada de las credenciales). Permite avanzar el login SIN conexion
  /// hasta el paso de la clave en lugar de quedarse pidiendo al servidor.
  Future<bool> esLoginGuardado(String login) async {
    if (_ultimoUsuarioGuardado() == null) return false;
    final credenciales = await TokenStore.leerCredenciales();
    return credenciales != null && credenciales.login == login;
  }

  /// Entra a la app SIN conexion reutilizando la sesion guardada en el equipo.
  ///
  /// Solo funciona si el dispositivo ya inicio sesion antes con [login] y
  /// [password]: se comparan contra la copia cifrada y, si coinciden, se
  /// reabre la sesion local (usuario, rutas y ruta) tal como estaba. Devuelve
  /// `true` si la sesion se reabrio.
  Future<bool> entrarSinConexion({
    required String login,
    required String password,
  }) async {
    final credenciales = await TokenStore.leerCredenciales();
    if (credenciales == null ||
        credenciales.login != login ||
        credenciales.password != password) {
      return false;
    }

    final guardado = _ultimoUsuarioGuardado() ?? _usuarioGuardado();
    if (guardado == null) return false;

    usuario = guardado;
    // Se reabre la sesion activa con esta ficha: la app queda usable y, si se
    // vuelve a abrir sin conexion, sigue recordando al usuario.
    await prefs.setUsuarioJson(jsonEncode(guardado.toJson()));
    rutas = await _rutas.rutasLocales();
    final idRuta = prefs.idRuta;
    if (idRuta != null) {
      ruta = await _rutas.rutaLocal(idRuta) ??
          Ruta(idRuta: idRuta, nombre: prefs.rutaNombre);
    }
    pendientes = await _abonos.contarPendientes();

    bloqueado = false;
    avisoBloqueo = null;
    await prefs.setDiaLogin(_hoy());
    await prefs.setUltimaActividad(DateTime.now());
    await prefs.setLoginUsado(login);
    _iniciarLatido();

    if (ruta != null) _cargarDashboardLocal(ruta!.idRuta);
    _notificar();
    return true;
  }

  // ---------------------------------------------------------------------------
  // Ruta y descarga previa
  // ---------------------------------------------------------------------------

  Future<void> seleccionarRuta(Ruta nueva, {bool descargarDatos = true}) async {
    ruta = nueva;
    dashboard = null;
    // Se pinta al instante lo ultimo guardado de esa ruta (si existe).
    _cargarDashboardLocal(nueva.idRuta);
    await prefs.setRuta(nueva.idRuta, nueva.etiqueta);

    // Local-first: se avisa enseguida a las pantallas para que recarguen del
    // sqlite local, sin esperar a la red.
    _notificar();

    // La descarga/sincronizacion de la ruta nueva y el escritorio corren en
    // segundo plano (avisaran por su cuenta al terminar).
    if (descargarDatos) unawaited(_sincronizarInicial(nueva.idRuta));
    unawaited(_cargarDashboard(nueva.idRuta));
    // El canal en vivo pasa a seguir la ruta recien elegida.
    _actualizarCanalRuta();
  }

  /// Pide al servidor las metricas del escritorio para la ruta actual.
  Future<void> cargarDashboard() async {
    final actual = ruta;
    if (actual == null || cargandoDashboard) return;
    await _cargarDashboard(actual.idRuta);
  }

  /// Pinta el escritorio con las ultimas metricas guardadas de esa ruta.
  void _cargarDashboardLocal(int idRuta) {
    final json = prefs.dashboardJson;
    if (json == null || json.isEmpty || prefs.dashboardRuta != '$idRuta') return;
    try {
      dashboard = Dashboard.fromJson(jsonDecode(json) as Map);
    } catch (_) {
      // Si el cache esta corrupto se ignora y se espera a la red.
    }
  }

  /// Carga del escritorio de una ruta concreta.
  ///
  /// Marca el progreso antes de avisar a la UI (de forma sincrona) para que la
  /// pantalla muestre el indicador de carga en vez del estado de error. Con
  /// [silencioso] no se muestra ese indicador: se usa en las pasadas de fondo
  /// (auto-sincronizacion) para refrescar los totales sin parpadear.
  Future<void> _cargarDashboard(int idRuta, {bool silencioso = false}) async {
    if (!silencioso) {
      cargandoDashboard = true;
      _notificar();
    }
    try {
      final data = await _dashboard.cargar(idRuta);
      dashboard = data;
      await prefs.setDashboard('$idRuta', jsonEncode(data.toJson()));
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
        return;
      }
      // Sin conexion se conserva el ultimo dashboard descargado.
    } catch (_) {
      // Se mantiene el dashboard anterior.
    } finally {
      if (!silencioso) cargandoDashboard = false;
      _notificar();
    }
  }

  /// Vuelve a pedir al servidor las rutas asignadas al usuario.
  Future<void> recargarRutas() async {
    if (!autenticado) return;
    try {
      rutas = await _rutas.descargarRutas();
      _mostrarAviso(null);
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
        return;
      }
      _mostrarAviso(error.message);
    }
    _notificar();
  }

  /// Descarga previa: catalogos, creditos de la ruta, clientes y su historial
  /// de abonos. Es lo que permite trabajar despues sin senal.
  ///
  /// Se hace en DOS FASES para que la app sea usable lo antes posible (al
  /// cambiar de usuario la base local se vacia y la descarga vuelve a correr):
  ///
  ///  1. Lo ligero (catalogos, rutas, creditos y clientes). Con esto el
  ///     selector de clientes y los listados ya funcionan.
  ///  2. El historial de abonos (pesado, miles de filas paginadas) en segundo
  ///     plano, sin dejar la app "colgada" mientras tanto.
  ///
  /// Con [forzarCompleto] se baja SIEMPRE todo el historial de abonos (primera
  /// vez de la ruta, migracion de datos o el boton "Descargar datos de la
  /// ruta"). Sin el, si la ruta ya tiene su marca de pull solo se piden los
  /// abonos que cambiaron: bajar 28.000 abonos en cada "desliza para
  /// actualizar" era lo que dejaba la sincronizacion pesada una y otra vez.
  Future<void> descargar({bool forzarCompleto = false}) async {
    final actual = ruta;
    if (actual == null || _descargaEnCurso) return;

    _descargaEnCurso = true;
    descargando = true;
    _mostrarAviso(null);
    _notificar();

    var baseOk = true;
    ApiException? errorCritico;

    // ---- Fase 1 (rapida): lo esencial para poder trabajar ya ----
    // Estas consultas son independientes entre si: se lanzan TODAS a la vez
    // para que la app quede usable en el tiempo de la mas lenta, en lugar de
    // sumar una espera de red detras de otra (catalogos + rutas + creditos +
    // clientes + yapes + conceptos). Las tres primeras son criticas: si fallan
    // no se pasa al historial de abonos. Las demas se reintentan con la
    // sincronizacion incremental.
    Future<void> intentar(Future<void> Function() tarea, {bool critico = false}) async {
      try {
        await tarea();
      } on ApiException catch (error) {
        if (critico) errorCritico ??= error;
      } catch (_) {
        // Sin conexion se conserva lo descargado previamente.
      }
    }

    // Los catalogos (clientes, creditos, yapes, conceptos y comprobantes) se
    // piden de forma incremental cuando la ruta ya tiene su marca de pull: asi
    // "deslizar para actualizar" solo baja los cambios hechos en el web desde
    // la ultima vez, en lugar del listado completo.
    final catalogoSince =
        forzarCompleto ? null : prefs.ultimoPullCatalogosDeRuta(actual.idRuta);

    // Hora del servidor que devuelve cada catalogo descargado. La marca del
    // pull se fija con la MAS ANTIGUA, para no saltar cambios hechos en el web
    // mientras se descargaba.
    final tiemposCatalogo = <String>[];

    // Igual que [intentar], pero recuerda la hora del servidor de la descarga
    // (los endpoints de catalogos devuelven su `generado_en`).
    Future<void> intentarCatalogo(
      Future<String?> Function() tarea, {
      bool critico = false,
    }) async {
      try {
        final hora = await tarea();
        if (hora != null && hora.isNotEmpty) tiemposCatalogo.add(hora);
      } on ApiException catch (error) {
        if (critico) errorCritico ??= error;
      } catch (_) {
        // Sin conexion se conserva lo descargado previamente.
      }
    }

    await Future.wait<void>([
      intentar(critico: true, () async {
        await _catalogos.descargar();
        catalogo = _catalogos.local();
        _catalogosRefrescadosEn = DateTime.now();
      }),
      intentar(critico: true, () async {
        rutas = await _rutas.descargarRutas();
      }),
      intentarCatalogo(critico: true, () async {
        return _rutas.descargarCreditos(actual.idRuta, since: catalogoSince);
      }),
      intentarCatalogo(() async {
        final hora =
            await _rutas.descargarClientes(actual.idRuta, since: catalogoSince);
        _clientesAlDia.add(actual.idRuta);
        return hora;
      }),
      intentarCatalogo(() async {
        return _rutas.descargarYapes(actual.idRuta, since: catalogoSince);
      }),
      intentarCatalogo(() async {
        final hora = await _conceptosCaja
            .descargarDeRuta(actual.idRuta, since: catalogoSince);
        _conceptosAlDia.add(actual.idRuta);
        return hora;
      }),
      intentarCatalogo(() async {
        final hora = await _comprobantes
            .descargarDeRuta(actual.idRuta, since: catalogoSince);
        _comprobantesAlDia.add(actual.idRuta);
        return hora;
      }),
    ]);

    // Se fija la marca del pull de catalogos con la hora MAS ANTIGUA recibida:
    // nunca queda por delante de ningun catalogo, asi que el siguiente pull no
    // se salta cambios. Solo se avanza si se descargaron LOS CINCO catalogos
    // (clientes, creditos, yapes, conceptos y comprobantes); si alguno fallo se
    // deja la marca como estaba, para que el siguiente intento lo reintente.
    if (tiemposCatalogo.length == 5) {
      final masAntigua =
          tiemposCatalogo.reduce((a, b) => a.compareTo(b) <= 0 ? a : b);
      await prefs.setUltimoPullCatalogosDeRuta(actual.idRuta, masAntigua);
    }

    if (errorCritico != null) {
      baseOk = false;
      if (errorCritico!.noAutorizado) {
        descargando = false;
        _descargaEnCurso = false;
        await _sesionExpirada();
        return;
      }
      _mostrarAviso(errorCritico!.message);
    }

    // Fase 1 terminada: se quita la barra de progreso y las pantallas recargan
    // del almacen local. Ya se ven clientes y creditos (la app es usable)
    // aunque el historial de abonos siga bajando.
    descargando = false;
    _notificar();

    if (baseOk) {
      // ---- Fase 2 (pesada): historial de abonos, en segundo plano ----
      // Se marca como "sincronizacion" para que al terminar las pantallas
      // vuelvan a recargar y muestren el historial completo.
      sincronizando = true;
      _notificar();
      try {
        // Sin marca de pull (o con [forzarCompleto]) se baja el historial
        // completo; si ya hay marca, solo los abonos que cambiaron desde
        // entonces (el pull incremental ligero), con el margen de seguridad de
        // `sincePullDeRuta` para no saltar un abono confirmado justo despues de
        // la pasada anterior.
        final since =
            forzarCompleto ? null : prefs.sincePullDeRuta(actual.idRuta);
        final serverTime =
            await _abonos.descargarDeRuta(actual.idRuta, since: since);
        await prefs.setUltimaDescarga(DateTime.now().toIso8601String());
        // La marca del pull incremental se toma de la hora del SERVIDOR (no del
        // telefono): con el reloj del equipo desfasado se saltarian abonos.
        if (serverTime != null && serverTime.isNotEmpty) {
          await prefs.setUltimoPullDeRuta(actual.idRuta, serverTime);
        }
        await _reaplicarSaldoPendiente(actual.idRuta);
        // La descarga completa ya trae los campos del formato actual.
        await prefs.setDatosVersion(_datosVersionActual);
      } on ApiException catch (error) {
        if (error.noAutorizado) {
          await _sesionExpirada();
        } else {
          _mostrarAviso(error.message);
        }
      } catch (_) {
        // Sin conexion se conserva lo descargado previamente.
      } finally {
        sincronizando = false;
        _notificar();
      }
    }

    _descargaEnCurso = false;
    pendientes = await _abonos.contarPendientes();
    _notificar();

    // La descarga completa no empuja la cola local: se hace una pasada rapida
    // (incremental) para subir lo pendiente. Solo si ya hay marca de pull, para
    // no disparar otro historial completo si la fase 2 no llego a terminar.
    if (prefs.ultimoPullDeRuta(actual.idRuta) != null) {
      unawaited(sincronizar(silencioso: true));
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

  /// Sincroniza la cola local con el servidor.
  ///
  /// [reconciliar] `true` pide el historial completo para detectar tambien los
  /// abonos eliminados desde el web (lo usa el boton de sincronizar a mano);
  /// en `false` solo se piden los cambios (rapido, en segundo plano).
  Future<void> sincronizar({
    bool silencioso = false,
    bool reconciliar = false,
  }) async {
    if (!autenticado) return;

    // Hay una descarga completa en curso (incluida su fase pesada del
    // historial de abonos): no se solapa otra pasada. Se deja apuntada para
    // repetirla al terminar, asi lo pedido a mano no se pierde.
    if (_descargaEnCurso) {
      _resyncPendiente = true;
      _resyncReconciliar = _resyncReconciliar || reconciliar;
      if (!silencioso) _resyncVisible = true;
      return;
    }

    // Ya hay una sincronizacion en curso: no se solapan dos pasadas. Se
    // recuerda la peticion para repetirla al terminar, asi al registrar varios
    // abonos seguidos no se queda ninguno sin subir.
    if (sincronizando) {
      _resyncPendiente = true;
      _resyncReconciliar = _resyncReconciliar || reconciliar;
      if (!silencioso) _resyncVisible = true;
      return;
    }

    if (!enLinea) {
      if (!silencioso) {
        _mostrarAviso('Sin conexion. Se sincronizara cuando vuelva la senal.');
      }
      return;
    }

    sincronizando = true;
    if (!silencioso) _mostrarAviso(null);
    _notificar();

    try {
      // Si la sesion se reabrio sin conexion (sin token), se recupera uno nuevo
      // con las credenciales guardadas antes de tocar la red: si no, la pasada
      // daria "sesion expirada" y sacaria al usuario teniendo registros en cola.
      await _asegurarToken();
      // Refresca la configuracion general del web (flags) aprovechando que hay
      // conexion, para que un cambio hecho en el web no requiera reiniciar
      // sesion en el aplicativo.
      await _refrescarCatalogosSiToca();
      final resultado = await _sync.sincronizar(
        idRuta: ruta?.idRuta,
        reconciliar: reconciliar,
      );
      // En segundo plano solo se avisa cuando de verdad hubo cambios.
      if (resultado.huboMovimiento || !silencioso) {
        _mostrarAviso(_mensaje(resultado));
      }
      // Si llego algo nuevo, se refresca el escritorio (contadores y totales)
      // en segundo plano para que refleje lo registrado en el web sin que el
      // cobrador tenga que recargar a mano.
      if (resultado.huboMovimiento && ruta != null) {
        unawaited(_cargarDashboard(ruta!.idRuta, silencioso: true));
      }
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
        return;
      }
      if (!silencioso) _mostrarAviso(error.message);
    } catch (_) {
      if (!silencioso) {
        _mostrarAviso('No se pudo sincronizar. Se intentara de nuevo.');
      }
    } finally {
      sincronizando = false;
      pendientes = await _abonos.contarPendientes();
      _notificar();

      // Si mientras sincronizaba se pidio otra pasada (por ejemplo, se
      // registraron mas abonos), se lanza ahora en segundo plano.
      if (_resyncPendiente) {
        final reconciliarPendiente = _resyncReconciliar;
        final visible = _resyncVisible;
        _resyncPendiente = false;
        _resyncReconciliar = false;
        _resyncVisible = false;
        unawaited(sincronizar(
          silencioso: !visible,
          reconciliar: reconciliarPendiente,
        ));
      }
    }
  }

  String _mensaje(ResultadoSync resultado) {
    final partes = <String>[];
    if (resultado.enviados > 0) partes.add('${resultado.enviados} subido(s) al servidor');
    if (resultado.conError > 0) partes.add('${resultado.conError} con error');
    if (resultado.recibidos > 0) partes.add('${resultado.recibidos} nuevo(s) desde el servidor');
    // Motivos que el servidor rechazo de forma definitiva (por ejemplo, un
    // abono que no se pudo borrar). Se muestran tal cual los da el web.
    partes.addAll(resultado.avisos);
    if (partes.isEmpty) return 'Todo sincronizado.';
    return partes.join(' · ');
  }

  /// Muestra el aviso de sincronizacion y lo borra solo tras unos segundos
  /// para que no se quede pegado en pantalla.
  void _mostrarAviso(String? mensaje) {
    avisoSync = mensaje;
    _timerAviso?.cancel();
    if (mensaje == null) return;
    _timerAviso = Timer(const Duration(seconds: 8), () {
      avisoSync = null;
      _notificar();
    });
  }

  Future<void> _sesionExpirada() async {
    _detenerLatido();
    bloqueado = false;
    avisoBloqueo = null;
    await TokenStore.borrar();
    await TokenStore.borrarCredenciales();
    await prefs.limpiarSesion();
    usuario = null;
    rutas = const [];
    ruta = null;
    _mostrarAviso('La sesion expiro. Vuelve a iniciar sesion.');
    _notificar();
  }

  // ---------------------------------------------------------------------------
  // Abonos (crear / editar / eliminar sin conexion)
  // ---------------------------------------------------------------------------

  Future<Abono> crearAbono(DatosAbono datos) async {
    final abono = await _abonos.crearOffline(datos);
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

  /// Motivo por el que el web tampoco deja eliminar un abono, o `null` si si
  /// se puede. Replica `AbonoService::asegurarSinOtroCreditoActivo` y la
  /// accion "Eliminar" de `AbonosResource`: un abono NO se puede borrar cuando
  /// el cliente del credito asociado ya tiene OTRO credito activo (con saldo
  /// pendiente), porque devolver el importe descuadraria ese saldo.
  ///
  /// El servidor sigue siendo la autoridad; esto solo evita que el usuario
  /// dispare un borrado que va a ser rechazado, mostrandole el mismo mensaje.
  Future<String?> motivoNoEliminarAbono(Abono abono) async {
    final creditos = await creditosDeRuta();

    Credito? encontrado;
    for (final c in creditos) {
      if (c.idCredito == abono.idCredito) {
        encontrado = c;
        break;
      }
    }
    if (encontrado == null) {
      return 'No se puede modificar este abono porque el credito asociado ya no esta activo.';
    }

    final credito = encontrado;
    final otros = creditos
        .where((c) =>
            c.idCliente == credito.idCliente &&
            c.idCredito != credito.idCredito &&
            c.saldoActual > 0)
        .toList()
      ..sort((a, b) => b.idCredito.compareTo(a.idCredito));

    if (otros.isEmpty) return null;

    return 'No se puede eliminar este abono porque el cliente ya tiene otro '
        'credito activo. Credito activo actual: #${otros.first.idCredito}.';
  }

  Future<void> eliminarAbono(Abono abono) async {
    await _abonos.eliminarOffline(abono);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  /// Registra un concepto de caja sin cliente ni credito ("Otros egresos",
  /// "Sueldo cobrador", "Entrega E.", etc.), igual que el panel web.
  ///
  /// No se asocia a un credito: queda en la cola y el servidor crea el
  /// `ConceptoAbono` suelto al sincronizar.
  Future<void> crearConceptoAbono(DatosConceptoCaja datos) async {
    await _abonos.crearConceptoOffline(datos);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  /// Activa o desactiva el segundo recorrido de un credito.
  ///
  /// Igual que el web: el cambio se guarda en el servidor al confirmar. Se
  /// actualiza primero el local para que la vista responda al instante y, si
  /// hay red, se empuja el cambio al servidor.
  Future<void> cambiarSegundoRecorrido(int idCredito, bool valor) async {
    await _rutas.actualizarSegundoRecorridoLocal(idCredito, valor);
    _notificar();
    if (!enLinea) return;
    try {
      await api.patch(Endpoints.segundoRecorrido(idCredito));
    } on ApiException catch (error) {
      if (error.noAutorizado) {
        await _sesionExpirada();
      }
    } catch (_) {
      // Sin red: el cambio local queda y se reflejara al sincronizar.
    }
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

  /// Créditos vencidos de la ruta actual (pantalla "Créditos vencidos").
  Future<List<CreditoVencido>> creditosVencidosDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _rutas.creditosVencidosDeRuta(actual.idRuta);
  }

  Future<Cliente?> clientePorId(int idCliente) => _rutas.clientePorId(idCliente);

  /// Clientes de la ruta actual (seccion Clientes).
  Future<List<Cliente>> clientesDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _rutas.clientesDeRuta(actual.idRuta);
  }

  /// Vuelve a pedir al servidor los clientes de la ruta actual.
  ///
  /// Es incremental: si la ruta ya tiene su marca de pull solo bajan los
  /// cambios. No se actualiza la marca (la fija [descargar], que baja todos los
  /// catalogos juntos) para no saltar cambios de los demas catalogos.
  Future<void> recargarClientes() async {
    final actual = ruta;
    if (actual == null) return;
    await _rutas.descargarClientes(
      actual.idRuta,
      since: prefs.ultimoPullCatalogosDeRuta(actual.idRuta),
    );
    _clientesAlDia.add(actual.idRuta);
    _notificar();
  }

  /// "Conceptos de Abonos" (conceptos de caja) de la ruta actual.
  Future<List<ConceptoCaja>> conceptosDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _conceptosCaja.listarLocal(actual.idRuta);
  }

  /// Vuelve a pedir al servidor los conceptos de la ruta actual.
  ///
  /// Es incremental (solo los cambios); no actualiza la marca de pull.
  Future<void> recargarConceptos() async {
    final actual = ruta;
    if (actual == null) return;
    await _conceptosCaja.descargarDeRuta(
      actual.idRuta,
      since: prefs.ultimoPullCatalogosDeRuta(actual.idRuta),
    );
    _conceptosAlDia.add(actual.idRuta);
    _notificar();
  }

  /// Registra un concepto de caja directamente en el servidor (igual que el
  /// formulario del web) y lo guarda en local para verlo al instante.
  Future<ConceptoCaja> crearConceptoCaja(DatosConceptoCajaForm datos) async {
    final actual = ruta;
    if (actual == null) {
      throw ApiException('Selecciona una ruta antes de registrar un concepto.');
    }
    final concepto = await _conceptosCaja.crear(
      idRuta: actual.idRuta,
      datos: datos,
      usuarioNombre: usuario?.nombreVisible,
    );
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return concepto;
  }

  /// Edita un concepto de caja existente.
  Future<ConceptoCaja> actualizarConceptoCaja(
    int idConcepto,
    DatosConceptoCajaForm datos,
  ) async {
    final actual = ruta;
    if (actual == null) {
      throw ApiException('Selecciona una ruta antes de editar un concepto.');
    }
    final concepto = await _conceptosCaja.actualizar(
      idConcepto: idConcepto,
      idRuta: actual.idRuta,
      datos: datos,
    );
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return concepto;
  }

  /// Elimina un concepto de caja.
  Future<void> eliminarConceptoCaja(int idConcepto) async {
    await _conceptosCaja.eliminar(idConcepto);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  // ---------------------------------------------------------------------------
  // Comprobantes de abonos (imagen/PDF enviado al cliente por WhatsApp)
  // ---------------------------------------------------------------------------

  /// Permiso que da acceso a la vista "Comprobantes de Abonos" (menu + listado).
  static const String permisoComprobantes = 'Listar Comprobantes Abonos';

  /// `true` cuando el usuario puede ver y gestionar los comprobantes.
  ///
  /// El acceso a la seccion depende solo de "Listar Comprobantes Abonos", igual
  /// que la opcion del web. El resto de permisos (Ver, Enviar, Actualizar,
  /// Eliminar) controlan las acciones dentro de la vista.
  bool get puedeVerComprobantes {
    final actual = usuario;
    if (actual == null) return false;
    // Sin permisos cargados se asume que puede (mismo criterio que el menu).
    if (actual.permisos.isEmpty) return true;
    return actual.puede(permisoComprobantes);
  }

  /// Comprobantes de la ruta actual guardados en el telefono.
  Future<List<ComprobanteAbono>> comprobantesDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _comprobantes.listarLocal(actual.idRuta);
  }

  /// Vuelve a pedir al servidor los comprobantes de la ruta actual.
  ///
  /// Es incremental (solo los cambios); no actualiza la marca de pull.
  Future<void> recargarComprobantes() async {
    final actual = ruta;
    if (actual == null) return;
    await _comprobantes.descargarDeRuta(
      actual.idRuta,
      since: prefs.ultimoPullCatalogosDeRuta(actual.idRuta),
    );
    _comprobantesAlDia.add(actual.idRuta);
    _notificar();
  }

  /// Registra un comprobante de abono recien generado en el telefono.
  Future<ComprobanteAbono> registrarComprobante(DatosComprobante datos) async {
    final actual = ruta;
    if (actual == null) {
      throw ApiException('Selecciona una ruta antes de registrar un comprobante.');
    }
    final comprobante = await _comprobantes.crear(
      datos: datos,
      idUsuario: usuario?.id,
      usuarioNombre: usuario?.nombreVisible,
    );
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return comprobante;
  }

  /// Guarda los cambios de un comprobante (marca enviado/no enviado, notas) y
  /// los deja en cola para sincronizar.
  Future<ComprobanteAbono> actualizarComprobante(
    ComprobanteAbono comprobante,
  ) async {
    final actualizado = await _comprobantes.actualizar(comprobante);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return actualizado;
  }

  /// Elimina un comprobante.
  Future<void> eliminarComprobante(ComprobanteAbono comprobante) async {
    await _comprobantes.eliminar(comprobante);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  /// Marca (o desmarca) un comprobante como enviado al cliente.
  Future<ComprobanteAbono> marcarComprobanteEnviado(
    ComprobanteAbono comprobante, {
    required bool enviado,
    String? canal,
  }) {
    return actualizarComprobante(
      comprobante.copyWith(
        enviado: enviado,
        fechaEnvio: enviado
            ? (comprobante.fechaEnvio ?? DateTime.now().toIso8601String())
            : null,
        canal: enviado ? (canal ?? comprobante.canal ?? 'whatsapp') : null,
      ),
    );
  }

  /// Estado del crédito activo (saldo y atrasadas) de cada cliente de la ruta.
  Future<Map<int, CreditoActivoCliente>> creditosActivosPorCliente() async {
    final actual = ruta;
    if (actual == null) return const {};
    return _rutas.creditosActivosPorCliente(actual.idRuta);
  }

  /// Crea un cliente en la ruta actual (replica el formulario del web).
  Future<Cliente> crearCliente(DatosCliente datos) async {
    final actual = ruta;
    if (actual == null) {
      throw ApiException('Selecciona una ruta antes de crear un cliente.');
    }
    final cliente = await _clientesRepo.crear(idRuta: actual.idRuta, datos: datos);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return cliente;
  }

  /// Crea un crédito en la ruta actual (replica el formulario del web).
  Future<Credito> crearCredito(DatosCredito datos) async {
    final actual = ruta;
    if (actual == null) {
      throw ApiException('Selecciona una ruta antes de crear un crédito.');
    }
    final credito = await _creditosRepo.crear(
      datos,
      usuarioCreador: usuario?.nombreVisible,
    );
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return credito;
  }

  /// Elimina un crédito (regla del web: no se puede si tiene abonos).
  Future<void> eliminarCredito(int idCredito) async {
    await _creditosRepo.eliminar(idCredito);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  /// Cancela un crédito (deja el saldo en cero).
  Future<void> cancelarCredito(int idCredito) async {
    await _creditosRepo.cancelar(idCredito);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  /// Renueva un crédito (paga el original y crea uno nuevo).
  Future<Credito> renovarCredito(int idCredito, Map<String, dynamic> datos) async {
    final credito = await _creditosRepo.renovar(idCredito, datos);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return credito;
  }

  /// Bajo cuenta: paga el saldo del original y crea uno nuevo.
  Future<Credito> bajoCuentaCredito(int idCredito, Map<String, dynamic> datos) async {
    final credito = await _creditosRepo.bajoCuenta(idCredito, datos);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return credito;
  }

  /// Comprobantes (fotos) de un crédito.
  Future<List<ComprobanteCredito>> comprobantesCredito(int idCredito) =>
      _creditosRepo.comprobantes(idCredito);

  /// Actualiza los datos de un cliente existente.
  Future<Cliente> actualizarCliente(int idCliente, DatosCliente datos) async {
    final cliente = await _clientesRepo.actualizar(idCliente, datos);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
    return cliente;
  }

  /// Elimina un cliente. El servidor respeta la regla del web (no borra si
  /// tiene créditos asignados) y devuelve el motivo si lo impide.
  Future<void> eliminarCliente(int idCliente) async {
    await _clientesRepo.eliminar(idCliente);
    pendientes = await _abonos.contarPendientes();
    _notificar();
    unawaited(sincronizar());
  }

  /// "Yapes del día" de la ruta actual (seccion Movimientos).
  Future<List<YapeCliente>> yapesDeRuta() async {
    final actual = ruta;
    if (actual == null) return const [];
    return _rutas.yapesDeRuta(actual.idRuta);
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

  /// Ficha del ultimo usuario que inicio sesion en el equipo (se conserva tras
  /// cerrar sesion para poder volver a entrar sin conexion).
  Usuario? _ultimoUsuarioGuardado() {
    final json = prefs.ultimoUsuarioJson;
    if (json == null || json.isEmpty) return null;
    try {
      return Usuario.fromJson(jsonDecode(json) as Map);
    } catch (_) {
      return null;
    }
  }

  /// Cambia entre modo claro y oscuro y lo recuerda entre sesiones.
  Future<void> cambiarModoOscuro(bool valor) async {
    if (modoOscuro == valor) return;
    modoOscuro = valor;
    _notificar();
    await prefs.setModoOscuro(valor);
  }

  /// Si al registrar un abono en Efectivo se ofrece enviar el comprobante.
  ///
  /// El valor lo define el administrador en "Administrar la configuración
  /// general" del web y llega con el catálogo (`abono_flags`). La app solo lo
  /// refleja: no se cambia desde el celular.
  bool get preguntarComprobanteEfectivo =>
      catalogo.abonoFlags.preguntarComprobanteEfectivo;

  void _notificar() {
    if (_activo) notifyListeners();
  }

  // ---------------------------------------------------------------------------
  // Bloqueo de sesion (inactividad de 60 seg / cierre diario a las 12)
  // ---------------------------------------------------------------------------

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    switch (state) {
      case AppLifecycleState.resumed:
        // Solo al volver desde segundo plano se evalua el bloqueo (la primera
        // vez ya estamos al frente).
        if (!_enPrimerPlano) {
          _enPrimerPlano = true;
          unawaited(_alVolverAlFrente());
        }
        break;
      case AppLifecycleState.inactive:
      case AppLifecycleState.hidden:
      case AppLifecycleState.paused:
        // El usuario salio del aplicativo (o perdio el foco). La marca de
        // tiempo se toma UNA sola vez, al salir: `hidden`/`inactive` se emiten
        // TAMBIEN al volver, por lo que si se guardara cada vez se borraria el
        // tiempo que el usuario estuvo fuera y nunca bloquearia.
        if (_enPrimerPlano) {
          _enPrimerPlano = false;
          _detenerLatido();
          unawaited(prefs.setUltimaActividad(DateTime.now()));
        }
        break;
      case AppLifecycleState.detached:
        break;
    }
  }

  /// Al volver al frente: si el usuario estuvo fuera 60 seg o mas, o cambio el
  /// dia, se bloquea la sesion y se pide la clave (o celular + clave).
  Future<void> _alVolverAlFrente() async {
    if (!autenticado || bloqueado) return;

    _evaluarBloqueo();
    if (bloqueado) return;

    await prefs.setUltimaActividad(DateTime.now());
    _iniciarLatido();
    // Al volver al frente se aprovecha para traer lo mas reciente del servidor
    // (registros hechos en el web mientras la app estaba en segundo plano).
    unawaited(sincronizar(silencioso: true));
  }

  /// Decide si corresponde bloquear la sesion segun el dia y el tiempo fuera.
  void _evaluarBloqueo() {
    if (!autenticado || bloqueado) return;

    // Cambio de dia: a las 12 de la noche la sesion del dia termina y se pide
    // celular + contraseña otra vez (replica el login diario de la web).
    if (prefs.diaLogin != _hoy()) {
      _bloquear(
        pideLogin: true,
        aviso: 'Inicio de sesion del dia. Ingresa tu numero y tu contraseña.',
      );
      return;
    }

    // Inactividad: mas de 60 segundos fuera del aplicativo.
    final referencia = prefs.ultimaActividad;
    if (referencia == null ||
        DateTime.now().difference(referencia).inSeconds >= _segundosBloqueo) {
      _bloquear(
        pideLogin: false,
        aviso: 'Sesion bloqueada por inactividad. Ingresa tu contraseña.',
      );
    }
  }

  void _bloquear({required bool pideLogin, String? aviso}) {
    if (!autenticado || bloqueado) return;
    bloqueado = true;
    _bloqueoPideLogin = pideLogin;
    avisoBloqueo = aviso;
    _detenerLatido();
    _notificar();
  }

  /// Refresca la marca de actividad mientras la app esta al frente y bloquea
  /// en cuanto cambia el dia (aunque el usuario nunca haya salido de la app).
  /// Ademas arranca la sincronizacion automatica (misma ventana de actividad).
  void _iniciarLatido() {
    _latido?.cancel();
    _latido = Timer.periodic(_intervaloLatido, (_) {
      if (!_enPrimerPlano || !autenticado || bloqueado) return;
      if (prefs.diaLogin != _hoy()) {
        _bloquear(
          pideLogin: true,
          aviso: 'La sesion del dia termino. Ingresa tu numero y tu contraseña.',
        );
        return;
      }
      unawaited(prefs.setUltimaActividad(DateTime.now()));
      // Aprovecha el latido para refrescar la configuracion general del web
      // (con su propio intervalo, `_refrescarCatalogosSiToca`): asi un cambio
      // hecho en el web tambien llega cuando el canal en vivo esta conectado,
      // que es justo cuando la sincronizacion automatica se salta la pasada.
      unawaited(_refrescarCatalogosSiToca());
    });
    _iniciarAutoSync();
    _iniciarRealtime();
  }

  void _detenerLatido() {
    _latido?.cancel();
    _latido = null;
    _detenerAutoSync();
    _detenerRealtime();
  }

  /// Sincronizacion automatica de respaldo: sube lo pendiente y trae lo que se
  /// haya registrado en el web. Solo corre con la app al frente, la sesion
  /// activa y conexion; y SOLO si el canal en vivo no esta conectado (con el
  /// socket arriba los cambios ya llegan al instante). Si hay una descarga o
  /// sincronizacion en curso se salta la pasada (no se solapan).
  void _iniciarAutoSync() {
    _autosync?.cancel();
    _autosync = Timer.periodic(_intervaloAutoSync, (_) {
      if (!_enPrimerPlano || !autenticado || bloqueado) return;
      if (!enLinea || descargando || sincronizando || _descargaEnCurso) return;
      if (_realtime?.conectado ?? false) return;
      unawaited(sincronizar(silencioso: true));
    });
  }

  void _detenerAutoSync() {
    _autosync?.cancel();
    _autosync = null;
  }

  // ---------------------------------------------------------------------------
  // Tiempo real (Pusher): refleja al instante lo registrado en el web
  // ---------------------------------------------------------------------------

  /// Conecta el canal en vivo (si hace falta) y se suscribe a la ruta actual.
  void _iniciarRealtime() {
    if (_realtime == null) {
      _canalRuta = null;
      _realtime = RealtimeService(
        key: AppConfig.pusherKey,
        cluster: AppConfig.pusherCluster,
        onEvento: _alRecibirEvento,
      );
      // Canal global de configuracion: el web publica aqui al guardar los
      // ajustes generales, para aplicarlos al instante (por ejemplo, desactivar
      // la pregunta del comprobante en efectivo).
      _realtime!.suscribir(_canalConfiguracion);
    }
    _actualizarCanalRuta();
    if (_enPrimerPlano && autenticado && !bloqueado && enLinea) {
      unawaited(_realtime!.conectar());
    }
  }

  void _detenerRealtime() {
    _syncVivo?.cancel();
    _syncVivo = null;
    final rt = _realtime;
    _realtime = null;
    _canalRuta = null;
    if (rt != null) unawaited(rt.cerrar());
  }

  /// Mantiene la suscripcion al canal de la ruta seleccionada (`ruta.{id}`).
  void _actualizarCanalRuta() {
    final rt = _realtime;
    if (rt == null) return;
    final id = ruta?.idRuta;
    final nuevo = id == null ? null : 'ruta.$id';
    if (nuevo == _canalRuta) return;
    final anterior = _canalRuta;
    _canalRuta = nuevo;
    if (anterior != null) rt.desuscribir(anterior);
    if (nuevo != null) rt.suscribir(nuevo);
  }

  /// Evento recibido por el canal en vivo.
  ///
  /// Los de la ruta activa (abono/credito/cliente/yape) implican cambios: se
  /// hace UNA sincronizacion inmediata. Los eventos seguidos se agrupan
  /// (debounce) y, si ya hay una pasada en curso, `sincronizar` la encola para
  /// repetirla al terminar, asi no se pierde ningun cambio.
  ///
  /// El evento de configuracion general refresca los catalogos al instante para
  /// aplicar de inmediato los ajustes guardados en el web.
  void _alRecibirEvento(String evento, Map<String, dynamic> data) {
    if (!autenticado || bloqueado) return;

    if (evento == 'configuracion.actualizada') {
      unawaited(_refrescarCatalogosSiToca(forzar: true));
      return;
    }

    _syncVivo?.cancel();
    _syncVivo = Timer(const Duration(milliseconds: 350), () {
      if (!autenticado || bloqueado) return;
      unawaited(sincronizar(silencioso: true));
    });
  }

  /// Dia local en formato yyyy-MM-dd (misma "fecha" que el login diario web).
  String _hoy() {
    final ahora = DateTime.now();
    final mes = ahora.month.toString().padLeft(2, '0');
    final dia = ahora.day.toString().padLeft(2, '0');
    return '${ahora.year.toString().padLeft(4, '0')}-$mes-$dia';
  }

  @override
  void dispose() {
    _activo = false;
    _timerAviso?.cancel();
    _latido?.cancel();
    _autosync?.cancel();
    _syncVivo?.cancel();
    unawaited(_realtime?.cerrar());
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }
}
