import 'package:sqflite/sqflite.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../models/concepto_caja.dart';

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

/// CRUD de "Conceptos de Abonos" (conceptos de caja) contra la API v1.
///
/// El servidor aplica los permisos del rol (`ConceptoAbonoPolicy`). Cada
/// respuesta se guarda en la base local para que el listado aparezca al
/// instante y se pueda consultar sin conexion.
class ConceptoCajaRepository {
  ConceptoCajaRepository(this._api);

  final ApiClient _api;

  /// Descarga los conceptos de la ruta (opcionalmente por rango de fechas).
  Future<List<ConceptoCaja>> descargarDeRuta(int idRuta) async {
    final respuesta = await _api.get(
      Endpoints.conceptosAbonos,
      query: {'ruta_id': idRuta},
    );
    final lista = ((respuesta as Map)['data'] as List?) ?? const [];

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
      await txn.delete('conceptos_caja', where: 'id_ruta = ?', whereArgs: [idRuta]);
      final lote = txn.batch();
      for (final concepto in conceptos) {
        lote.insert(
          'conceptos_caja',
          {...concepto.toDb(), 'id_ruta': idRuta},
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await lote.commit(noResult: true);
    });

    return conceptos;
  }

  /// Conceptos de la ruta guardados localmente (mas recientes primero).
  Future<List<ConceptoCaja>> listarLocal(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'conceptos_caja',
      where: 'id_ruta = ?',
      whereArgs: [idRuta],
      orderBy: 'datetime(fecha_concepto) DESC, id_concepto_abono DESC',
    );
    return filas.map(ConceptoCaja.fromDb).toList();
  }

  Future<ConceptoCaja> crear({
    required int idRuta,
    required DatosConceptoCajaForm datos,
    String? usuarioNombre,
  }) async {
    final respuesta = await _api.post(Endpoints.conceptosAbonos, body: {
      'id_ruta': idRuta,
      'tipo_concepto': datos.tipoConcepto,
      'monto': datos.monto,
      'referencia': datos.referencia,
      'fecha_concepto': datos.fechaConcepto?.toIso8601String(),
    });
    final concepto = ConceptoCaja.fromJson(
      (respuesta as Map)['data'] as Map,
    );
    await _guardarLocal(
      idRuta,
      ConceptoCaja(
        idConceptoAbono: concepto.idConceptoAbono,
        idRuta: idRuta,
        idUsuario: concepto.idUsuario,
        usuarioNombre: concepto.usuarioNombre ?? usuarioNombre,
        tipoConcepto: concepto.tipoConcepto,
        monto: concepto.monto,
        referencia: concepto.referencia,
        fechaConcepto: concepto.fechaConcepto,
        fotoUrl: concepto.fotoUrl,
      ),
    );
    return concepto;
  }

  Future<ConceptoCaja> actualizar({
    required int idConcepto,
    required int idRuta,
    required DatosConceptoCajaForm datos,
  }) async {
    final respuesta = await _api.put(Endpoints.conceptoAbono(idConcepto), body: {
      'tipo_concepto': datos.tipoConcepto,
      'monto': datos.monto,
      'referencia': datos.referencia,
      'fecha_concepto': datos.fechaConcepto?.toIso8601String(),
    });
    final concepto = ConceptoCaja.fromJson(
      (respuesta as Map)['data'] as Map,
    );
    await _guardarLocal(idRuta, concepto);
    return concepto;
  }

  Future<void> eliminar(int idConcepto) async {
    await _api.delete(Endpoints.conceptoAbono(idConcepto));
    final db = await AppDatabase.instancia;
    await db.delete('conceptos_caja', where: 'id_concepto_abono = ?', whereArgs: [idConcepto]);
  }

  Future<void> _guardarLocal(int idRuta, ConceptoCaja concepto) async {
    final db = await AppDatabase.instancia;
    await db.insert(
      'conceptos_caja',
      {...concepto.toDb(), 'id_ruta': idRuta},
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }
}
