import 'dart:convert';

import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../models/abono.dart';
import '../models/comprobante_abono.dart';
import '../models/outbox_item.dart';

/// Datos para registrar un comprobante de abono recien generado.
class DatosComprobante {
  const DatosComprobante({
    required this.idRuta,
    required this.monto,
    required this.formato,
    this.idAbono,
    this.abonoClientUuid,
    this.idCliente,
    this.clienteNombre,
    this.clienteCelular,
    this.fechaAbono,
    this.archivoLocal,
    this.enviado = false,
    this.fechaEnvio,
    this.canal,
    this.observaciones,
  });

  final int idRuta;
  final double monto;

  /// `imagen` o `pdf`.
  final String formato;
  final int? idAbono;
  final String? abonoClientUuid;
  final int? idCliente;
  final String? clienteNombre;
  final String? clienteCelular;
  final DateTime? fechaAbono;
  final String? archivoLocal;
  final bool enviado;
  final DateTime? fechaEnvio;
  final String? canal;
  final String? observaciones;
}

/// CRUD de "Comprobantes de Abonos" sin conexion.
///
/// Igual que los abonos, clientes, creditos y conceptos: el comprobante se
/// guarda al instante en local (con un `client_uuid` propio) y la operacion
/// queda en la cola. Al recuperar la senal se empuja al servidor, que aplica
/// los permisos del rol (`ComprobanteAbonoPolicy`) y es idempotente por
/// `client_uuid` (reintentar no duplica).
class ComprobanteAbonoRepository {
  ComprobanteAbonoRepository(this._api);

  final ApiClient _api;
  static const Uuid _uuid = Uuid();

  /// Descarga los comprobantes de la ruta desde la API y los guarda en local.
  ///
  /// Sin [since] se reemplaza la lista completa de la ruta. Con [since] solo se
  /// aplican los cambios y los eliminados desde el web se podan con la lista
  /// `vigentes` del servidor (igual que el pull incremental). Devuelve la hora
  /// del servidor, para fijar desde ahi el siguiente pull.
  Future<String?> descargarDeRuta(int idRuta, {String? since}) async {
    final respuesta = await _api.get(
      Endpoints.comprobantesAbonos,
      query: {
        'ruta_id': idRuta,
        if (since != null && since.isNotEmpty) 'since': since,
      },
    );
    final mapa = respuesta as Map;
    final lista = (mapa['data'] as List?) ?? const [];
    final serverTime = mapa['generado_en'] as String?;
    final vigentesRaw = mapa['vigentes'];
    final vigentes = vigentesRaw is List
        ? vigentesRaw.whereType<num>().map((valor) => valor.toInt()).toList()
        : null;

    final comprobantes = <ComprobanteAbono>[];
    for (final item in lista.whereType<Map>()) {
      try {
        comprobantes.add(ComprobanteAbono.fromJson(item));
      } catch (_) {
        // Un registro invalido no debe cortar la descarga.
      }
    }

    if (since == null) {
      await reemplazarDeRuta(idRuta, comprobantes);
    } else {
      // Pull incremental: no se borra todo; los ausentes se podan con los ids
      // que el servidor manda como vigentes.
      await guardarDesdePull(idRuta, comprobantes, idsVigentes: vigentes);
    }

    return serverTime;
  }

  /// Reemplaza en local los comprobantes YA sincronizados de la ruta por los
  /// que acaban de llegar del servidor. Los cambios pendientes (creados,
  /// editados o eliminados sin conexion) se conservan.
  ///
  /// Se conserva el `archivo_local` de los comprobantes que ya estaban: el
  /// servidor no devuelve la ruta del archivo en el telefono y, sin ella, el
  /// cobrador no podria volver a compartirlo.
  Future<int> reemplazarDeRuta(int idRuta, List<ComprobanteAbono> lista) async {
    final db = await AppDatabase.instancia;
    var nuevos = 0;

    await db.transaction((txn) async {
      // Archivos locales de los comprobantes ya sincronizados de la ruta.
      final locales = await txn.query(
        'comprobantes_abono',
        columns: ['client_uuid', 'archivo_local', 'cliente_celular'],
        where: 'id_ruta = ? AND estado_sync = ?',
        whereArgs: [idRuta, EstadoSync.sincronizado],
      );
      final archivosPorClave = <String, Map<String, Object?>>{};
      for (final fila in locales) {
        final clave = fila['client_uuid'] as String?;
        if (clave != null) archivosPorClave[clave] = fila;
      }

      await txn.delete(
        'comprobantes_abono',
        where: 'id_ruta = ? AND estado_sync = ?',
        whereArgs: [idRuta, EstadoSync.sincronizado],
      );

      final lote = txn.batch();
      for (final comprobante in lista) {
        final previo = archivosPorClave[comprobante.clientUuid];
        final datos = {
          ...comprobante.toDb(),
          'id_ruta': idRuta,
          'archivo_local': comprobante.archivoLocal ??
              (previo?['archivo_local'] as String?),
          'cliente_celular': comprobante.clienteCelular ??
              (previo?['cliente_celular'] as String?),
          'estado_sync': EstadoSync.sincronizado,
          'error_sync': null,
        };
        lote.insert(
          'comprobantes_abono',
          datos,
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
        nuevos++;
      }
      await lote.commit(noResult: true);
    });

    return nuevos;
  }

  /// Guarda los comprobantes que llegaron en el pull incremental.
  ///
  /// A diferencia de [reemplazarDeRuta] (que recibe TODOS los comprobantes de
  /// la ruta), el pull solo manda los que cambiaron desde la ultima vez, asi
  /// que aqui NO se borra nada: los que ya no existen en el servidor se quitan
  /// con [idsVigentes], la lista de ids que SI estan en la ruta (igual que los
  /// abonos y los creditos).
  Future<void> guardarDesdePull(
    int idRuta,
    List<ComprobanteAbono> lista, {
    List<int>? idsVigentes,
  }) async {
    final db = await AppDatabase.instancia;

    await db.transaction((txn) async {
      final filas = await txn.query(
        'comprobantes_abono',
        columns: [
          'client_uuid',
          'id_comprobante_abono',
          'estado_sync',
          'archivo_local',
          'cliente_celular',
        ],
      );

      final porClave = <String, Map<String, Object?>>{};
      final clavePorId = <int, String>{};
      for (final fila in filas) {
        final clave = fila['client_uuid'] as String?;
        if (clave == null) continue;
        porClave[clave] = fila;
        final id = (fila['id_comprobante_abono'] as num?)?.toInt();
        if (id != null && id > 0) clavePorId[id] = clave;
      }

      final lote = txn.batch();
      for (final comprobante in lista) {
        final clave = porClave.containsKey(comprobante.clientUuid)
            ? comprobante.clientUuid
            : (comprobante.idComprobanteAbono != null
                ? clavePorId[comprobante.idComprobanteAbono]
                : null);
        final previo = clave == null ? null : porClave[clave];
        final estado = previo?['estado_sync'] as String?;

        // El comprobante que el usuario elimino o edito en el telefono manda:
        // no se resucita ni se pisa con la version del servidor.
        if (estado != null && estado != EstadoSync.sincronizado) continue;

        final datos = {
          ...comprobante.toDb(),
          'client_uuid': clave ?? comprobante.clientUuid,
          'id_ruta': idRuta,
          'archivo_local':
              comprobante.archivoLocal ?? (previo?['archivo_local'] as String?),
          'cliente_celular': comprobante.clienteCelular ??
              (previo?['cliente_celular'] as String?),
          'estado_sync': EstadoSync.sincronizado,
          'error_sync': null,
        };

        if (clave == null) {
          lote.insert('comprobantes_abono', datos,
              conflictAlgorithm: ConflictAlgorithm.replace);
        } else {
          lote.update('comprobantes_abono', datos,
              where: 'client_uuid = ?', whereArgs: [clave]);
        }
      }
      await lote.commit(noResult: true);

      // Los comprobantes que el servidor ya no tiene (eliminados desde el web)
      // se quitan de local. Solo se tocan los ya sincronizados.
      if (idsVigentes != null) {
        final vigentes = idsVigentes.toSet();
        final sincronizados = await txn.query(
          'comprobantes_abono',
          columns: ['client_uuid', 'id_comprobante_abono'],
          where: 'id_ruta = ? AND estado_sync = ?',
          whereArgs: [idRuta, EstadoSync.sincronizado],
        );
        final vencidos = <String>[];
        for (final fila in sincronizados) {
          final id = (fila['id_comprobante_abono'] as num?)?.toInt();
          if (id == null || !vigentes.contains(id)) {
            final clave = fila['client_uuid'] as String?;
            if (clave != null) vencidos.add(clave);
          }
        }
        for (final clave in vencidos) {
          await txn.delete('comprobantes_abono',
              where: 'client_uuid = ?', whereArgs: [clave]);
        }
      }
    });
  }

  /// Comprobantes de la ruta guardados localmente (mas recientes primero).
  ///
  /// No se listan los que el usuario elimino en el telefono y aun no se han
  /// confirmado en el servidor.
  Future<List<ComprobanteAbono>> listarLocal(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'comprobantes_abono',
      where: 'id_ruta = ? AND estado_sync <> ?',
      whereArgs: [idRuta, EstadoSync.eliminando],
      orderBy: 'datetime(fecha_abono) DESC, id_comprobante_abono DESC',
    );
    return filas.map(ComprobanteAbono.fromDb).toList();
  }

  /// Registra un comprobante de abono en el telefono y lo deja en cola.
  Future<ComprobanteAbono> crear({
    required DatosComprobante datos,
    int? idUsuario,
    String? usuarioNombre,
  }) async {
    final db = await AppDatabase.instancia;
    final uuid = _uuid.v4();
    final fecha = datos.fechaAbono ?? DateTime.now();

    final comprobante = ComprobanteAbono(
      // Id temporal negativo: nunca choca con los ids del servidor.
      idComprobanteAbono: -fecha.microsecondsSinceEpoch,
      clientUuid: uuid,
      idAbono: datos.idAbono,
      abonoClientUuid: datos.abonoClientUuid,
      idCliente: datos.idCliente,
      idRuta: datos.idRuta,
      idUsuario: idUsuario,
      usuarioNombre: usuarioNombre,
      clienteNombre: datos.clienteNombre,
      clienteCelular: datos.clienteCelular,
      monto: datos.monto,
      fechaAbono: fecha.toIso8601String(),
      formato: datos.formato,
      archivoLocal: datos.archivoLocal,
      enviado: datos.enviado,
      fechaEnvio: datos.fechaEnvio?.toIso8601String(),
      canal: datos.canal,
      observaciones: datos.observaciones,
      createdAt: DateTime.now().toIso8601String(),
      estadoSync: EstadoSync.pendiente,
    );

    await db.transaction((txn) async {
      await txn.insert('comprobantes_abono', comprobante.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: OutboxItem.comprobanteCrear,
        payload: jsonEncode(_payloadCrear(comprobante)),
      ));
    });

    return comprobante;
  }

  /// Actualiza la marca de enviado/no enviado (y opcionalmente el archivo) y
  /// deja el cambio en cola para el servidor.
  Future<ComprobanteAbono> actualizar(ComprobanteAbono comprobante) async {
    final db = await AppDatabase.instancia;
    final clave = comprobante.clientUuid;
    final esPrimeraVez = (comprobante.idComprobanteAbono ?? 0) < 0;

    final actualizado = comprobante.copyWith(
      estadoSync: EstadoSync.pendiente,
      errorSync: null,
      updatedAt: DateTime.now().toIso8601String(),
    );

    await db.transaction((txn) async {
      await txn.insert('comprobantes_abono', actualizado.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      // Si aun no llego al servidor se sigue con una sola operacion de alta.
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: esPrimeraVez
            ? OutboxItem.comprobanteCrear
            : OutboxItem.comprobanteActualizar,
        payload: jsonEncode(
          esPrimeraVez
              ? _payloadCrear(actualizado)
              : _payloadActualizar(actualizado),
        ),
      ));
    });

    return actualizado;
  }

  /// Elimina un comprobante. Si nunca se sincronizo, se descarta.
  Future<void> eliminar(ComprobanteAbono comprobante) async {
    final db = await AppDatabase.instancia;
    final clave = comprobante.clientUuid;
    final id = comprobante.idComprobanteAbono ?? 0;

    await db.transaction((txn) async {
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      if (id <= 0) {
        // Solo existia en el telefono: se borra sin tocar el servidor.
        await txn.delete('comprobantes_abono',
            where: 'client_uuid = ?', whereArgs: [clave]);
        return;
      }

      // Ya existe en el servidor: se marca para eliminar al sincronizar.
      await txn.update(
        'comprobantes_abono',
        {'estado_sync': EstadoSync.eliminando},
        where: 'client_uuid = ?',
        whereArgs: [clave],
      );
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: OutboxItem.comprobanteEliminar,
        payload: jsonEncode({
          'client_uuid': clave,
          'id_comprobante_abono': id,
        }),
      ));
    });
  }

  /// Guarda en local el comprobante que el servidor acaba de confirmar,
  /// reemplazando la fila temporal creada sin conexion.
  Future<void> guardarConfirmado(String clave, Map data) async {
    final db = await AppDatabase.instancia;
    final comprobante = ComprobanteAbono.fromJson(data);
    await db.transaction((txn) async {
      final previas = await txn.query(
        'comprobantes_abono',
        columns: ['archivo_local', 'cliente_celular'],
        where: 'client_uuid = ?',
        whereArgs: [clave],
        limit: 1,
      );
      final previa = previas.isEmpty ? null : previas.first;

      await txn.delete('comprobantes_abono', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.insert(
        'comprobantes_abono',
        {
          ...comprobante.toDb(),
          'client_uuid': clave,
          'archivo_local': comprobante.archivoLocal ?? (previa?['archivo_local'] as String?),
          'cliente_celular': comprobante.clienteCelular ?? (previa?['cliente_celular'] as String?),
          'estado_sync': EstadoSync.sincronizado,
          'error_sync': null,
        },
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Quita de local el comprobante ya eliminado en el servidor.
  Future<void> eliminarTrasSync(String clave) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.delete('comprobantes_abono', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Marca el comprobante y su operacion como fallidos (el servidor lo rechazo).
  Future<void> marcarError(String clave, String mensaje) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.update(
        'comprobantes_abono',
        {'estado_sync': EstadoSync.error, 'error_sync': mensaje},
        where: 'client_uuid = ?',
        whereArgs: [clave],
      );
      await txn.update(
        'outbox',
        {'intentos': 1, 'error_mensaje': mensaje},
        where: 'clave = ?',
        whereArgs: [clave],
      );
    });
  }

  Map<String, dynamic> _payloadCrear(ComprobanteAbono comprobante) => {
        'client_uuid': comprobante.clientUuid,
        if (comprobante.abonoClientUuid != null)
          'abono_client_uuid': comprobante.abonoClientUuid,
        if ((comprobante.idAbono ?? 0) > 0) 'id_abono': comprobante.idAbono,
        if (comprobante.idCliente != null) 'id_cliente': comprobante.idCliente,
        'id_ruta': comprobante.idRuta,
        'cliente_nombre': comprobante.clienteNombre,
        'monto': comprobante.monto,
        'fecha_abono': comprobante.fechaAbono,
        'formato': comprobante.formato,
        if (comprobante.archivoLocal != null && comprobante.archivoLocal!.isNotEmpty)
          'archivo_local_path': comprobante.archivoLocal,
        'enviado': comprobante.enviado,
        'fecha_envio': comprobante.fechaEnvio,
        'canal': comprobante.canal,
        'observaciones': comprobante.observaciones,
      };

  Map<String, dynamic> _payloadActualizar(ComprobanteAbono comprobante) => {
        'client_uuid': comprobante.clientUuid,
        'id_comprobante_abono': comprobante.idComprobanteAbono,
        'enviado': comprobante.enviado,
        'fecha_envio': comprobante.fechaEnvio,
        'observaciones': comprobante.observaciones,
        if (comprobante.archivoLocal != null && comprobante.archivoLocal!.isNotEmpty)
          'archivo_local_path': comprobante.archivoLocal,
      };

  Future<void> _encolar(DatabaseExecutor txn, OutboxItem item) async {
    await txn.insert('outbox', item.toDb(),
        conflictAlgorithm: ConflictAlgorithm.replace);
  }
}
