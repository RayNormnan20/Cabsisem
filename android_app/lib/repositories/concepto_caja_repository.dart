import 'dart:convert';

import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../models/abono.dart';
import '../models/concepto_caja.dart';
import '../models/outbox_item.dart';

/// Tipos de concepto que el web registra SIN cliente ni credito.
///
/// Coincide con `getMobileConceptoAbonoTipos()` del panel web y con
/// `TIPOS_CONCEPTO_SUELTO` del `SyncController`.
const List<String> tiposConceptoSuelto = [
  'Otros egresos',
  'Otros ingresos',
  'Abono sobrante cob',
  'Abono faltante cob',
  'Sueldo cobrador',
  'Efectivo CLi. No Regis.',
  'Entrega caja COBRADOR',
  'Abono de Descuento',
  'Entrega E.',
];

/// Datos del formulario de un concepto de caja.
class DatosConceptoCajaForm {
  const DatosConceptoCajaForm({
    required this.tipoConcepto,
    required this.monto,
    this.referencia,
    this.fechaConcepto,
  });

  final String tipoConcepto;
  final double monto;
  final String? referencia;
  final DateTime? fechaConcepto;
}

/// CRUD de "Conceptos de Abonos" (conceptos de caja) sin conexion.
///
/// Igual que los abonos, clientes y creditos: el concepto se guarda al instante
/// en local (con un id temporal negativo la primera vez) y la operacion queda
/// en la cola. Al recuperar la senal se empuja al servidor, que aplica los
/// permisos del rol (`ConceptoAbonoPolicy`); el id real devuelto sustituye al
/// temporal.
class ConceptoCajaRepository {
  ConceptoCajaRepository(this._api);

  final ApiClient _api;
  static const Uuid _uuid = Uuid();

  /// Descarga los conceptos de la ruta.
  ///
  /// No se borran los conceptos creados/editados/eliminados en el telefono que
  /// aun no se sincronizaron: se perderian o resucitarian.
  ///
  /// Sin [since] se reemplazan los ya sincronizados (listado completo). Con
  /// [since] solo se aplican los cambios y los eliminados desde el web se
  /// podan con la lista `vigentes` del servidor. Devuelve la hora del servidor,
  /// para fijar desde ahi el siguiente pull incremental.
  Future<String?> descargarDeRuta(int idRuta, {String? since}) async {
    final respuesta = await _api.get(
      Endpoints.conceptosAbonos,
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

    final conceptos = <ConceptoCaja>[];
    for (final item in lista.whereType<Map>()) {
      try {
        conceptos.add(ConceptoCaja.fromJson(item));
      } catch (_) {
        // Un registro invalido no debe cortar la descarga.
      }
    }

    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      // Ids locales con cambios pendientes: se conservan tal cual.
      final pendientes = await txn.query(
        'conceptos_caja',
        columns: ['id_concepto_abono'],
        where: 'id_ruta = ? AND estado_sync <> ?',
        whereArgs: [idRuta, EstadoSync.sincronizado],
      );
      final idsPendientes = pendientes
          .map((f) => (f['id_concepto_abono'] as num).toInt())
          .toSet();

      final lote = txn.batch();
      // Descarga completa: solo se reemplazan los conceptos ya sincronizados.
      // En el pull incremental NO se borra aqui; los ausentes se podan con
      // `vigentes`.
      if (since == null) {
        lote.delete(
          'conceptos_caja',
          where: 'id_ruta = ? AND estado_sync = ?',
          whereArgs: [idRuta, EstadoSync.sincronizado],
        );
      }

      for (final concepto in conceptos) {
        if (idsPendientes.contains(concepto.idConceptoAbono)) continue;
        lote.insert(
          'conceptos_caja',
          {
            ...concepto.toDb(),
            'id_ruta': idRuta,
            'estado_sync': EstadoSync.sincronizado,
          },
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await lote.commit(noResult: true);

      // Poda de los eliminados desde el web. Los pendientes se conservan.
      if (vigentes != null) {
        await txn.execute(
          'CREATE TEMP TABLE IF NOT EXISTS tmp_conceptos_vigentes (id INTEGER PRIMARY KEY)',
        );
        await txn.delete('tmp_conceptos_vigentes');
        final temporal = txn.batch();
        for (final id in vigentes) {
          temporal.insert(
            'tmp_conceptos_vigentes',
            {'id': id},
            conflictAlgorithm: ConflictAlgorithm.replace,
          );
        }
        await temporal.commit(noResult: true);
        await txn.delete(
          'conceptos_caja',
          where: 'id_ruta = ? AND estado_sync = ? '
              'AND id_concepto_abono NOT IN (SELECT id FROM tmp_conceptos_vigentes)',
          whereArgs: [idRuta, EstadoSync.sincronizado],
        );
      }
    });

    return serverTime;
  }

  /// Conceptos de la ruta guardados localmente (mas recientes primero).
  ///
  /// No se listan los que el usuario elimino en el telefono y aun no se han
  /// confirmado en el servidor.
  Future<List<ConceptoCaja>> listarLocal(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'conceptos_caja',
      where: 'id_ruta = ? AND estado_sync <> ?',
      whereArgs: [idRuta, EstadoSync.eliminando],
      orderBy: 'datetime(fecha_concepto) DESC, id_concepto_abono DESC',
    );
    return filas.map(ConceptoCaja.fromDb).toList();
  }

  /// Registra un concepto de caja en el telefono y lo deja en cola.
  Future<ConceptoCaja> crear({
    required int idRuta,
    required DatosConceptoCajaForm datos,
    String? usuarioNombre,
  }) async {
    final db = await AppDatabase.instancia;
    final uuid = _uuid.v4();
    final fecha = datos.fechaConcepto ?? DateTime.now();

    final concepto = ConceptoCaja(
      // Id temporal negativo: nunca choca con los ids del servidor.
      idConceptoAbono: -fecha.microsecondsSinceEpoch,
      clientUuid: uuid,
      idRuta: idRuta,
      usuarioNombre: usuarioNombre,
      tipoConcepto: datos.tipoConcepto,
      monto: datos.monto,
      referencia: datos.referencia,
      fechaConcepto: fecha.toIso8601String(),
      estadoSync: EstadoSync.pendiente,
    );

    await db.transaction((txn) async {
      await txn.insert('conceptos_caja', concepto.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: OutboxItem.concepto,
        payload: jsonEncode({
          'client_uuid': uuid,
          'id_ruta': idRuta,
          'tipo_concepto': datos.tipoConcepto,
          'referencia': datos.referencia,
          'monto': datos.monto,
          'fecha_concepto': fecha.toIso8601String(),
        }),
      ));
    });

    return concepto;
  }

  /// Edita un concepto de caja (en local, para sincronizar despues).
  Future<ConceptoCaja> actualizar({
    required int idConcepto,
    required int idRuta,
    required DatosConceptoCajaForm datos,
  }) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'conceptos_caja',
      where: 'id_concepto_abono = ?',
      whereArgs: [idConcepto],
      limit: 1,
    );
    final existente = filas.isEmpty ? null : filas.first;
    final uuidExistente = existente?['client_uuid'] as String?;
    final clave = (uuidExistente != null && uuidExistente.isNotEmpty)
        ? uuidExistente
        : 'srv_concepto_$idConcepto';

    final fecha = datos.fechaConcepto ??
        DateTime.tryParse((existente?['fecha_concepto'] as String?) ?? '') ??
        DateTime.now();

    final actualizado = ConceptoCaja(
      idConceptoAbono: idConcepto,
      clientUuid: clave,
      idRuta: idRuta,
      idUsuario: (existente?['id_usuario'] as num?)?.toInt(),
      usuarioNombre: existente?['usuario_nombre'] as String?,
      tipoConcepto: datos.tipoConcepto,
      monto: datos.monto,
      referencia: datos.referencia,
      fechaConcepto: fecha.toIso8601String(),
      fotoUrl: existente?['foto_url'] as String?,
      estadoSync: EstadoSync.pendiente,
    );

    await db.transaction((txn) async {
      await txn.insert('conceptos_caja', actualizado.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      // Si aun no llego al servidor, se sigue con una sola operacion de alta.
      final esPrimeraVez = idConcepto < 0;
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: esPrimeraVez ? OutboxItem.concepto : OutboxItem.conceptoActualizar,
        payload: jsonEncode({
          'id_ruta': idRuta,
          'tipo_concepto': datos.tipoConcepto,
          'referencia': datos.referencia,
          'monto': datos.monto,
          'fecha_concepto': fecha.toIso8601String(),
          if (esPrimeraVez) 'client_uuid': clave,
          if (!esPrimeraVez) 'id_concepto_abono': idConcepto,
        }),
      ));
    });

    return actualizado;
  }

  /// Elimina un concepto de caja. Si nunca se sincronizo, se descarta.
  Future<void> eliminar(int idConcepto) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'conceptos_caja',
      where: 'id_concepto_abono = ?',
      whereArgs: [idConcepto],
      limit: 1,
    );
    final uuidExistente = filas.isEmpty ? null : filas.first['client_uuid'] as String?;
    final clave = (uuidExistente != null && uuidExistente.isNotEmpty)
        ? uuidExistente
        : 'srv_concepto_$idConcepto';

    await db.transaction((txn) async {
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      if (idConcepto < 0) {
        // Solo existia en el telefono: se borra sin tocar el servidor.
        await txn.delete('conceptos_caja',
            where: 'id_concepto_abono = ?', whereArgs: [idConcepto]);
        return;
      }

      // Ya existe en el servidor: se marca para eliminar al sincronizar.
      await txn.update(
        'conceptos_caja',
        {'estado_sync': EstadoSync.eliminando, 'client_uuid': clave},
        where: 'id_concepto_abono = ?',
        whereArgs: [idConcepto],
      );
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: OutboxItem.conceptoEliminar,
        payload: jsonEncode({'id_concepto_abono': idConcepto}),
      ));
    });
  }

  /// Guarda en local el concepto de caja que el servidor acaba de confirmar,
  /// reemplazando la fila temporal creada al registrarlo/editarlo sin conexion.
  Future<void> guardarConfirmado(String clave, Map data) async {
    final db = await AppDatabase.instancia;
    final concepto = ConceptoCaja.fromJson(data);
    await db.transaction((txn) async {
      await txn.delete('conceptos_caja', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.insert(
        'conceptos_caja',
        {
          ...concepto.toDb(),
          'client_uuid': clave,
          'estado_sync': EstadoSync.sincronizado,
        },
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Quita de local el concepto ya eliminado en el servidor.
  Future<void> eliminarTrasSync(String clave) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.delete('conceptos_caja', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Marca el concepto y su operacion como fallidos (el servidor los rechazo).
  Future<void> marcarError(String clave, String mensaje) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.update(
        'conceptos_caja',
        {'estado_sync': EstadoSync.error},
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

  Future<void> _encolar(DatabaseExecutor txn, OutboxItem item) async {
    await txn.insert('outbox', item.toDb(),
        conflictAlgorithm: ConflictAlgorithm.replace);
  }
}
