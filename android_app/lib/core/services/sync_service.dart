import 'dart:convert';
import 'dart:io';

import '../../models/abono.dart';
import '../../models/outbox_item.dart';
import '../../repositories/abono_repository.dart';
import '../../repositories/ruta_repository.dart';
import '../config/app_config.dart';
import '../network/api_client.dart';
import '../storage/preferences.dart';

/// Resumen de una pasada de sincronizacion.
class ResultadoSync {
  const ResultadoSync({
    this.enviados = 0,
    this.conError = 0,
    this.recibidos = 0,
  });

  final int enviados;
  final int conError;
  final int recibidos;

  bool get huboMovimiento => enviados > 0 || conError > 0 || recibidos > 0;
}

/// Sincroniza la cola local con el servidor.
///
/// 1. Empuja (`/sync/push`) los abonos creados, editados o eliminados sin
///    conexion, adjuntando las fotos como base64.
/// 2. Trae (`/sync/pull`) los abonos y creditos cambiados desde la ultima vez.
class SyncService {
  SyncService({
    required ApiClient api,
    required AbonoRepository abonos,
    required RutaRepository rutas,
    required Preferences prefs,
  })  : _api = api,
        _abonos = abonos,
        _rutas = rutas,
        _prefs = prefs;

  final ApiClient _api;
  final AbonoRepository _abonos;
  final RutaRepository _rutas;
  final Preferences _prefs;

  Future<ResultadoSync> sincronizar({
    int? idRuta,
    bool reconciliar = false,
  }) async {
    final envio = await _empujar();
    final recibidos = await _traer(idRuta, reconciliar: reconciliar);

    return ResultadoSync(
      enviados: envio.$1,
      conError: envio.$2,
      recibidos: recibidos,
    );
  }

  // ---------------------------------------------------------------------------
  // Envio de la cola (outbox)
  // ---------------------------------------------------------------------------

  /// Devuelve (enviados, conError).
  Future<(int, int)> _empujar() async {
    final pendientes = await _abonos.outboxPendientes();
    if (pendientes.isEmpty) return (0, 0);

    final operaciones = <Map<String, dynamic>>[];
    for (final item in pendientes) {
      operaciones.add({
        'tipo': item.tipo,
        'data': await _datosParaEnviar(item),
      });
    }

    final respuesta = await _api.post(
      Endpoints.syncPush,
      body: {'operaciones': operaciones},
    );

    final resultados = (respuesta as Map)['resultados'] as List? ?? const [];
    var enviados = 0;
    var conError = 0;

    for (final fila in resultados.whereType<Map>()) {
      final indice = (fila['indice'] as num?)?.toInt();
      if (indice == null || indice < 0 || indice >= pendientes.length) continue;

      final item = pendientes[indice];

      if (fila['status'] == 'ok') {
        await _confirmar(item, fila['data']);
        enviados++;
      } else {
        final mensaje = (fila['message'] ?? 'El servidor rechazo el abono.').toString();
        await _abonos.marcarError(item.clave, mensaje);
        conError++;
      }
    }

    return (enviados, conError);
  }

  Future<void> _confirmar(OutboxItem item, dynamic data) async {
    // Los conceptos de caja no tienen fila en `abonos`: se guardan en
    // `conceptos_caja` con el id del servidor (reemplazando la fila temporal
    // creada al registrarlo) para que el listado los muestre al instante.
    if (item.tipo == OutboxItem.concepto) {
      if (data is Map) {
        await _abonos.guardarConceptoConfirmado(item.clave, data);
      }
      await _abonos.eliminarTrasSync(item.clave);
      return;
    }

    if (item.tipo == OutboxItem.eliminar || data is! Map) {
      await _abonos.eliminarTrasSync(item.clave);
      return;
    }

    final confirmado = Abono.desdeApi(data).copyWith(clave: item.clave);
    await _abonos.confirmarSync(confirmado);
  }

  /// Convierte el payload guardado en el outbox al formato que espera la API,
  /// leyendo la foto local y adjuntandola como base64.
  Future<Map<String, dynamic>> _datosParaEnviar(OutboxItem item) async {
    final datos = Map<String, dynamic>.from(item.datos);
    if (item.tipo == OutboxItem.eliminar) return datos;

    final conceptos = datos['conceptos'];
    if (conceptos is List) {
      final preparados = <Map<String, dynamic>>[];
      for (final concepto in conceptos.whereType<Map>()) {
        final mapa = Map<String, dynamic>.from(concepto);
        final rutaFoto = mapa.remove('foto_local_path') as String?;
        mapa.remove('foto_comprobante_url');

        if (rutaFoto != null && rutaFoto.isNotEmpty) {
          final base64 = await _leerBase64(rutaFoto);
          if (base64 != null) mapa['foto_comprobante_base64'] = base64;
        }
        preparados.add(mapa);
      }
      datos['conceptos'] = preparados;
    }

    return datos;
  }

  Future<String?> _leerBase64(String ruta) async {
    try {
      final archivo = File(ruta);
      if (!await archivo.exists()) return null;
      final bytes = await archivo.readAsBytes();
      return 'data:image/jpeg;base64,${base64Encode(bytes)}';
    } catch (_) {
      return null;
    }
  }

  // ---------------------------------------------------------------------------
  // Descarga incremental
  // ---------------------------------------------------------------------------

  /// Trae los cambios del servidor.
  ///
  /// Por defecto es un pull incremental: solo pide lo modificado desde el
  /// ultimo pull de ESA ruta (rapido, sin recargar todo el historial). Cuando
  /// [reconciliar] es `true` (sincronizacion manual) se pide el historial
  /// completo para detectar tambien los abonos eliminados desde el web.
  Future<int> _traer(int? idRuta, {required bool reconciliar}) async {
    if (idRuta == null) return 0;

    // Sin marca previa (primera vez) tambien se baja completo: no se puede
    // reconciliar a medias ni dejar la ruta incompleta.
    final since = reconciliar ? null : _prefs.ultimoPullDeRuta(idRuta);

    var pagina = 1;
    var ultimaPagina = 1;
    String? serverTime;
    final todos = <Abono>[];
    // Ids de abonos que el servidor dice que SI existen en la ruta. Con ellos
    // se detectan los eliminados desde el web sin bajar todo el historial.
    List<int>? idsVigentes;

    do {
      final respuesta = await _api.get(
        Endpoints.syncPull,
        query: {
          'ruta_id': idRuta,
          if (since != null && since.isNotEmpty) 'since': since,
          'page': pagina,
          'per_page': 1000,
        },
      );

      final mapa = respuesta as Map;
      final abonos = mapa['abonos'] as List? ?? const [];
      final creditos = mapa['creditos'] as List? ?? const [];

      todos.addAll(abonos.whereType<Map>().map(Abono.desdeApi));

      final vigentes = mapa['abonos_vigentes'];
      if (idsVigentes == null && vigentes is List) {
        idsVigentes = vigentes
            .whereType<num>()
            .map((valor) => valor.toInt())
            .toList();
      }

      final afectados = await _rutas.guardarDesdePull(creditos);
      for (final idCredito in afectados) {
        await _abonos.reaplicarPendientesEnSaldo(idCredito);
      }

      // Se recuerda la PRIMERA hora del servidor: asi lo que cambie durante
      // el recorrido de paginas se vuelve a pedir en el siguiente pull.
      serverTime ??= mapa['server_time'] as String?;
      ultimaPagina = (mapa['abonos_last_page'] as num?)?.toInt() ?? 1;
      pagina++;
    } while (pagina <= ultimaPagina);

    // Se borran los abonos que ya no estan en el servidor (por ejemplo, los
    // eliminados desde el web). Lo normal es usar la lista de ids vigentes, que
    // el servidor manda en cada pull (rapido). Si el servidor no la manda
    // (version antigua) solo se puede reconciliar cuando el pull fue completo.
    final idsParaLimpiar =
        idsVigentes ??
            (since == null
                ? todos.map((abono) => abono.idAbono).whereType<int>().toList()
                : null);

    final nuevos = await _abonos.reemplazarDeRuta(
      idRuta,
      todos,
      idsVigentes: idsParaLimpiar,
    );

    if (serverTime != null && serverTime.isNotEmpty) {
      await _prefs.setUltimoPullDeRuta(idRuta, serverTime);
    }

    return nuevos;
  }
}
