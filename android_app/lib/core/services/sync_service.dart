import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';

import '../../models/abono.dart';
import '../../models/comprobante_abono.dart';
import '../../models/outbox_item.dart';
import '../../repositories/abono_repository.dart';
import '../../repositories/cliente_repository.dart';
import '../../repositories/comprobante_abono_repository.dart';
import '../../repositories/concepto_caja_repository.dart';
import '../../repositories/credito_repository.dart';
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
    this.avisos = const [],
  });

  final int enviados;
  final int conError;
  final int recibidos;

  /// Motivos que el usuario debe conocer aunque la operacion se haya dado por
  /// resuelta (por ejemplo, un abono que el servidor no dejo eliminar porque
  /// el cliente ya tiene otro credito activo).
  final List<String> avisos;

  bool get huboMovimiento =>
      enviados > 0 || conError > 0 || recibidos > 0 || avisos.isNotEmpty;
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
    required ClienteRepository clientes,
    required CreditoRepository creditos,
    required ConceptoCajaRepository conceptos,
    required ComprobanteAbonoRepository comprobantes,
    required RutaRepository rutas,
    required Preferences prefs,
  })  : _api = api,
        _abonos = abonos,
        _clientes = clientes,
        _creditos = creditos,
        _conceptos = conceptos,
        _comprobantes = comprobantes,
        _rutas = rutas,
        _prefs = prefs;

  final ApiClient _api;
  final AbonoRepository _abonos;
  final ClienteRepository _clientes;
  final CreditoRepository _creditos;
  final ConceptoCajaRepository _conceptos;
  final ComprobanteAbonoRepository _comprobantes;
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
      avisos: envio.$3,
    );
  }

  // ---------------------------------------------------------------------------
  // Envio de la cola (outbox)
  // ---------------------------------------------------------------------------

  /// Devuelve (enviados, conError, avisos).
  Future<(int, int, List<String>)> _empujar() async {
    final pendientes = await _abonos.outboxPendientes();
    if (pendientes.isEmpty) return (0, 0, const <String>[]);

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
    final avisos = <String>[];

    for (final fila in resultados.whereType<Map>()) {
      final indice = (fila['indice'] as num?)?.toInt();
      if (indice == null || indice < 0 || indice >= pendientes.length) continue;

      final item = pendientes[indice];

      if (fila['status'] == 'ok') {
        await _confirmar(item, fila['data']);
        enviados++;
        continue;
      }

      final mensaje = (fila['message'] ?? 'El servidor rechazo la operación.').toString();

      // Borrado idempotente: si el abono ya no existe en el servidor (lo
      // eliminaron desde el web, por ejemplo) no hay nada que borrar. Se da
      // por hecho y se quita de local; antes quedaba marcado en error y se
      // reintentaba en CADA sincronizacion, dejando el aviso pegado.
      if (item.tipo == OutboxItem.eliminar && _yaNoExisteEnServidor(mensaje)) {
        await _confirmar(item, null);
        enviados++;
        continue;
      }

      // Borrado que el servidor no permite (regla de negocio: el cliente ya
      // tiene otro credito activo). Reintentar no cambia nada, asi que se
      // deshace el borrado en local (el servidor conserva el abono) y se le
      // avisa al usuario con el mismo mensaje del web.
      if (item.tipo == OutboxItem.eliminar && _eliminacionBloqueada(mensaje)) {
        await _abonos.restaurarTrasRechazoEliminacion(item.clave);
        avisos.add(mensaje);
        continue;
      }

      await _marcarError(item, mensaje);
      conError++;
    }

    return (enviados, conError, avisos);
  }

  /// `findOrFail` del servidor contesta con este texto cuando el registro ya no
  /// existe (por ejemplo, un abono eliminado antes desde el web).
  bool _yaNoExisteEnServidor(String mensaje) {
    final texto = mensaje.toLowerCase();
    return texto.contains('no query results for model') ||
        texto.contains('no se encontr');
  }

  /// El servidor tampoco deja borrar el abono porque el cliente del credito ya
  /// tiene OTRO credito activo: devolver el importe descuadraria ese saldo. Es
  /// un rechazo definitivo (no depende del tiempo), asi que no se reintenta.
  bool _eliminacionBloqueada(String mensaje) {
    return mensaje.toLowerCase().contains('otro credito activo');
  }

  /// Confirma en local una operacion aceptada por el servidor. Cada tipo de
  /// operacion tiene su repositorio: el id real devuelto sustituye al temporal
  /// que se uso al guardar sin conexion.
  Future<void> _confirmar(OutboxItem item, dynamic data) async {
    final tempId = (item.datos['temp_id'] as num?)?.toInt();

    switch (item.tipo) {
      // ---- Clientes ----
      case OutboxItem.clienteCrear:
      case OutboxItem.clienteActualizar:
        if (data is Map) {
          await _clientes.guardarConfirmado(item.clave, data, tempId: tempId);
        }
        return;

      case OutboxItem.clienteEliminar:
        await _clientes.eliminarTrasSync(item.clave);
        return;

      // ---- Creditos ----
      case OutboxItem.creditoCrear:
        if (data is Map) {
          await _creditos.guardarConfirmado(item.clave, data, tempId: tempId);
        }
        return;

      // Renovar y bajo cuenta crean un credito nuevo y dejan pagado el
      // original: se guarda el nuevo y se marca el original como pagado.
      case OutboxItem.creditoRenovar:
      case OutboxItem.creditoBajoCuenta:
        final idOriginal = (item.datos['id_credito'] as num?)?.toInt();
        if (data is Map) {
          final credito = (data['credito'] ?? data) as Map;
          await _creditos.guardarConfirmado(item.clave, credito, tempId: tempId);
        }
        if (idOriginal != null && idOriginal > 0) {
          await _creditos.marcarPagado(idOriginal);
        }
        return;

      case OutboxItem.creditoCancelar:
        final idCredito = (item.datos['id_credito'] as num?)?.toInt();
        if (idCredito != null && idCredito > 0) {
          await _creditos.marcarPagado(idCredito);
        }
        await _creditos.eliminarOutbox(item.clave);
        return;

      case OutboxItem.creditoEliminar:
        await _creditos.eliminarTrasSync(item.clave);
        return;

      // ---- Conceptos de caja ----
      case OutboxItem.concepto:
        if (data is Map) {
          await _abonos.guardarConceptoConfirmado(item.clave, data);
        }
        await _abonos.eliminarTrasSync(item.clave);
        return;

      case OutboxItem.conceptoActualizar:
        if (data is Map) {
          await _conceptos.guardarConfirmado(item.clave, data);
        }
        return;

      case OutboxItem.conceptoEliminar:
        await _conceptos.eliminarTrasSync(item.clave);
        return;

      // ---- Comprobantes de abonos ----
      case OutboxItem.comprobanteCrear:
      case OutboxItem.comprobanteActualizar:
        if (data is Map) {
          await _comprobantes.guardarConfirmado(item.clave, data);
        }
        return;

      case OutboxItem.comprobanteEliminar:
        await _comprobantes.eliminarTrasSync(item.clave);
        return;

      // ---- Abonos ----
      case OutboxItem.eliminar:
        await _abonos.eliminarTrasSync(item.clave);
        return;
    }

    if (data is! Map) {
      await _abonos.eliminarTrasSync(item.clave);
      return;
    }

    final confirmado = Abono.desdeApi(data).copyWith(clave: item.clave);
    await _abonos.confirmarSync(confirmado);
  }

  /// Marca la operacion rechazada en el repositorio que le corresponde, para
  /// que el registro afectado (cliente, credito, concepto o abono) quede en
  /// estado de error y el aviso de pendientes sea exacto.
  Future<void> _marcarError(OutboxItem item, String mensaje) async {
    switch (item.tipo) {
      case OutboxItem.clienteCrear:
      case OutboxItem.clienteActualizar:
      case OutboxItem.clienteEliminar:
        await _clientes.marcarError(item.clave, mensaje);
        return;
      case OutboxItem.creditoCrear:
      case OutboxItem.creditoEliminar:
      case OutboxItem.creditoCancelar:
      case OutboxItem.creditoRenovar:
      case OutboxItem.creditoBajoCuenta:
        await _creditos.marcarError(item.clave, mensaje);
        return;
      case OutboxItem.concepto:
      case OutboxItem.conceptoActualizar:
      case OutboxItem.conceptoEliminar:
        await _conceptos.marcarError(item.clave, mensaje);
        return;
      case OutboxItem.comprobanteCrear:
      case OutboxItem.comprobanteActualizar:
      case OutboxItem.comprobanteEliminar:
        await _comprobantes.marcarError(item.clave, mensaje);
        return;
    }
    await _abonos.marcarError(item.clave, mensaje);
  }

  /// Convierte el payload guardado en el outbox al formato que espera la API,
  /// leyendo la foto local y adjuntandola como base64.
  Future<Map<String, dynamic>> _datosParaEnviar(OutboxItem item) async {
    final datos = Map<String, dynamic>.from(item.datos);
    if (item.tipo == OutboxItem.eliminar) return datos;

    // El comprobante de abono (imagen PNG o PDF) viaja como `archivo_base64`.
    if (item.tipo == OutboxItem.comprobanteCrear ||
        item.tipo == OutboxItem.comprobanteActualizar) {
      final rutaArchivo = datos.remove('archivo_local_path') as String?;
      if (rutaArchivo != null && rutaArchivo.isNotEmpty) {
        final esPdf = (datos['formato'] ?? 'imagen') == 'pdf';
        final base64 = await _leerBase64(
          rutaArchivo,
          mime: esPdf ? 'application/pdf' : 'image/png',
        );
        if (base64 != null) datos['archivo_base64'] = base64;
      }
    }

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

  /// Lee el archivo y devuelve `data:<mime>;base64,...`.
  ///
  /// La lectura y la codificacion base64 se hacen en un isolate aparte
  /// (`compute`): un archivo grande (PNG/PDF del comprobante o foto del abono)
  /// no debe bloquear el hilo de la interfaz durante la sincronizacion, que es
  /// lo que hacia saltar el aviso "System UI isn't responding" del celular.
  Future<String?> _leerBase64(String ruta, {String mime = 'image/jpeg'}) {
    return compute(_archivoBase64, <String>[ruta, mime]);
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
    // reconciliar a medias ni dejar la ruta incompleta. Con marca se usa un
    // margen de seguridad (ver `sincePullDeRuta`) para no saltar un abono que
    // se confirmo justo despues de la pasada anterior.
    final since = reconciliar ? null : _prefs.sincePullDeRuta(idRuta);

    var pagina = 1;
    var ultimaPagina = 1;
    String? serverTime;
    final todos = <Abono>[];
    // Ids de abonos que el servidor dice que SI existen en la ruta. Con ellos
    // se detectan los eliminados desde el web sin bajar todo el historial.
    List<int>? idsVigentes;
    // Igual que los abonos: ids de creditos que SI existen en la ruta, para
    // borrar los eliminados desde el web.
    List<int>? idsCreditosVigentes;
    // Los comprobantes de abonos viajan completos en la primera pagina.
    List<ComprobanteAbono>? comprobantesDescargados;
    // Ids de comprobantes que el servidor dice que SI existen en la ruta. Con
    // ellos se podan los eliminados desde el web sin borrar todo lo local.
    List<int>? comprobantesVigentes;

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

      final vigentesCreditos = mapa['creditos_vigentes'];
      if (idsCreditosVigentes == null && vigentesCreditos is List) {
        idsCreditosVigentes = vigentesCreditos
            .whereType<num>()
            .map((valor) => valor.toInt())
            .toList();
      }

      // Los comprobantes solo vienen en la primera pagina: se guardan una vez.
      if (comprobantesDescargados == null) {
        final comprobantes = mapa['comprobantes'];
        if (comprobantes is List) {
          comprobantesDescargados = comprobantes
              .whereType<Map>()
              .map((item) {
                try {
                  return ComprobanteAbono.fromJson(item);
                } catch (_) {
                  return null;
                }
              })
              .whereType<ComprobanteAbono>()
              .toList();
        }
      }

      // Igual que los abonos y creditos: ids de comprobantes que SI existen en
      // la ruta, para podar los eliminados desde el web.
      final vigentesComprobantes = mapa['comprobantes_vigentes'];
      if (comprobantesVigentes == null && vigentesComprobantes is List) {
        comprobantesVigentes = vigentesComprobantes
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

    // Se borran los creditos que ya no existen en el servidor (eliminados
    // desde el web): el servidor manda la lista de ids vigentes en la primera
    // pagina, igual que hace con los abonos.
    var creditosBorrados = 0;
    if (idsCreditosVigentes != null) {
      creditosBorrados =
          await _rutas.podarCreditosNoVigentes(idRuta, idsCreditosVigentes);
    }

    if (serverTime != null && serverTime.isNotEmpty) {
      await _prefs.setUltimoPullDeRuta(idRuta, serverTime);
    }

    // Se aplican los comprobantes del servidor SIN borrar los locales: el pull
    // solo manda los cambiados desde la ultima vez, asi que los eliminados se
    // podan con los ids vigentes (igual que los abonos y los creditos).
    if (comprobantesDescargados != null) {
      await _comprobantes.guardarDesdePull(
        idRuta,
        comprobantesDescargados,
        idsVigentes: comprobantesVigentes,
      );
    }

    return nuevos + creditosBorrados;
  }
}

/// Lee un archivo del telefono y lo devuelve como `data:<mime>;base64,...`.
///
/// Es una funcion de NIVEL SUPERIOR (no un metodo) para poder ejecutarse en un
/// isolate aparte con `compute`. Devuelve `null` si el archivo no existe o
/// falla la lectura.
String? _archivoBase64(List<String> peticion) {
  try {
    final archivo = File(peticion[0]);
    if (!archivo.existsSync()) return null;
    final bytes = archivo.readAsBytesSync();
    return 'data:${peticion[1]};base64,${base64Encode(bytes)}';
  } catch (_) {
    return null;
  }
}
