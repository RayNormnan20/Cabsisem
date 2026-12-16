import 'dart:convert';
import 'dart:math' as math;

import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../core/network/api_exception.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/credito.dart';
import '../models/outbox_item.dart';

/// Un item del desglose de entrega del credito ("Forma de entrega" + monto).
class ConceptoEntrega {
  const ConceptoEntrega({
    required this.tipoConcepto,
    required this.monto,
    this.fotoBase64,
  });

  final String tipoConcepto;
  final double monto;

  /// Comprobante nuevo en base64 (data URI). null o vacio = sin comprobante.
  final String? fotoBase64;

  Map<String, dynamic> toJson() => {
        'tipo_concepto': tipoConcepto,
        'monto': monto,
        if (fotoBase64 != null && fotoBase64!.isNotEmpty)
          'foto_comprobante_base64': fotoBase64,
      };
}

/// Datos del formulario "Crear Crédito" (mismos campos del web).
class DatosCredito {
  const DatosCredito({
    required this.idRuta,
    required this.idCliente,
    required this.esAdicional,
    required this.fechaCredito,
    required this.valorCredito,
    required this.porcentajeInteres,
    this.formaPago,
    this.formaPagoNombre,
    this.diasPlazo,
    required this.ordenCobro,
    this.nombresYape = const [],
    this.distribucionYape = const {},
    required this.conceptos,
  });

  final int idRuta;
  final int idCliente;
  final bool esAdicional;
  final DateTime fechaCredito;
  final double valorCredito;

  /// % de interes (normal) o cuota diaria (adicional).
  final double porcentajeInteres;
  final int? formaPago;

  /// Nombre de la forma de pago ("Diario", "Semanal"...). Solo se usa para
  /// calcular localmente las cuotas mientras el credito no ha sincronizado;
  /// no viaja al servidor (que recalcula con su propio catalogo).
  final String? formaPagoNombre;
  final int? diasPlazo;
  final int ordenCobro;
  final List<String> nombresYape;
  final Map<String, double> distribucionYape;
  final List<ConceptoEntrega> conceptos;

  Map<String, dynamic> toJson() => {
        'id_ruta': idRuta,
        'id_cliente': idCliente,
        'es_adicional': esAdicional,
        'fecha_credito': Fechas.paraApiFecha(fechaCredito),
        'valor_credito': valorCredito,
        'porcentaje_interes': porcentajeInteres,
        'forma_pago': formaPago,
        'dias_plazo': diasPlazo,
        'orden_cobro': ordenCobro,
        if (esAdicional)
          'nombre_yape_adicional': nombresYape
        else
          'nombre_yape': nombresYape,
        if (distribucionYape.isNotEmpty) 'distribucion_yape': distribucionYape,
        'conceptos': conceptos.map((e) => e.toJson()).toList(),
      };
}

/// Comprobante (foto) de un concepto del crédito ("Ver Comprobantes").
class ComprobanteCredito {
  const ComprobanteCredito({
    required this.id,
    required this.tipoConcepto,
    required this.monto,
    required this.fotoUrl,
  });

  final int id;
  final String tipoConcepto;
  final double monto;
  final String fotoUrl;

  factory ComprobanteCredito.fromJson(Map<dynamic, dynamic> json) => ComprobanteCredito(
        id: (json['id'] as num?)?.toInt() ?? 0,
        tipoConcepto: (json['tipo_concepto'] ?? '') as String,
        monto: (json['monto'] as num?)?.toDouble() ?? 0,
        fotoUrl: (json['foto_url'] ?? '') as String,
      );
}

/// CRUD de créditos "sin conexión", igual que los abonos, clientes y conceptos.
///
/// El crédito (o su acción) se guarda al instante en local y la operación queda
/// en la cola. Al recuperar la señal se empuja al servidor, que aplica los
/// permisos del rol y las mismas reglas y fórmulas del web (suma del desglose,
/// bloqueo por saldo pendiente, distribución Yape, etc.); el id real devuelto
/// sustituye al temporal. Las fórmulas del web NO se tocan: se replican tal
/// cual en el servidor; aquí solo se calcula una vista previa local (saldo con
/// interés y cuotas por forma de pago) que se corrige al confirmar.
class CreditoRepository {
  CreditoRepository(this._api);

  final ApiClient _api;
  static const Uuid _uuid = Uuid();

  /// Crea un crédito en el teléfono y lo deja en cola para sincronizar.
  Future<Credito> crear(DatosCredito datos, {String? usuarioCreador}) async {
    final db = await AppDatabase.instancia;
    final uuid = _uuid.v4();
    final temporal = -DateTime.now().microsecondsSinceEpoch;
    final clienteNombre = await _nombreCliente(db, datos.idCliente);

    final credito = _armarLocal(
      idCredito: temporal,
      datos: datos,
      clienteNombre: clienteNombre,
      usuarioCreador: usuarioCreador,
      clientUuid: uuid,
    );

    await db.transaction((txn) async {
      await txn.insert('creditos', credito.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: OutboxItem.creditoCrear,
        payload: jsonEncode({
          ...datos.toJson(),
          'temp_id': temporal,
        }),
      ));
    });

    return credito;
  }

  /// Elimina el crédito (regla del web: no se puede si tiene abonos). Si aún
  /// no se sincronizó, se descarta su alta; si no, se marca para eliminar.
  Future<void> eliminar(int idCredito) async {
    final db = await AppDatabase.instancia;
    final clave = await _claveCredito(db, idCredito);

    await db.transaction((txn) async {
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      if (idCredito < 0) {
        // Solo existía en el teléfono: se borra sin tocar el servidor.
        await txn.delete('creditos', where: 'id_credito = ?', whereArgs: [idCredito]);
        return;
      }

      // Ya existe en el servidor: se marca para eliminar al sincronizar.
      await txn.update(
        'creditos',
        {'estado_sync': EstadoSync.eliminando, 'client_uuid': clave},
        where: 'id_credito = ?',
        whereArgs: [idCredito],
      );
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: OutboxItem.creditoEliminar,
        payload: jsonEncode({'id_credito': idCredito}),
      ));
    });
  }

  /// Cancela el crédito (crea el abono "Cancelado" y deja el saldo en cero).
  Future<void> cancelar(int idCredito) async {
    final db = await AppDatabase.instancia;
    final claveCredito = await _claveCredito(db, idCredito);

    // Si el crédito aún no se sincronizó, su alta sigue en la cola: la
    // cancelación usa una clave propia para no reemplazarla (el servidor creará
    // el crédito y lo cancelará en el mismo lote). Si ya existe en el servidor,
    // la cancelación reemplaza cualquier operación anterior del crédito.
    final claveOutbox =
        idCredito < 0 ? '$claveCredito#cancelar' : claveCredito;

    await db.transaction((txn) async {
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [claveOutbox]);

      await txn.update(
        'creditos',
        {'saldo_actual': 0, 'estado_sync': EstadoSync.pendiente},
        where: 'id_credito = ?',
        whereArgs: [idCredito],
      );
      await _encolar(txn, OutboxItem(
        clave: claveOutbox,
        tipo: OutboxItem.creditoCancelar,
        payload: jsonEncode({
          'id_credito': idCredito,
          'client_uuid': claveCredito,
        }),
      ));
    });
  }

  /// Renueva el crédito: paga el saldo del original y crea uno nuevo.
  Future<Credito> renovar(int idCredito, Map<String, dynamic> datos) =>
      _accionCredito(idCredito, datos, esBajoCuenta: false);

  /// Bajo cuenta: paga el saldo del original y crea uno nuevo.
  Future<Credito> bajoCuenta(int idCredito, Map<String, dynamic> datos) =>
      _accionCredito(idCredito, datos, esBajoCuenta: true);

  /// Comprobantes (fotos) del crédito, igual que el modal del web.
  ///
  /// Requiere conexión: las fotos las sirve el servidor.
  Future<List<ComprobanteCredito>> comprobantes(int idCredito) async {
    final respuesta = await _api.get(Endpoints.comprobantesCredito(idCredito));
    final lista = (respuesta as Map)['data'] as List;
    return lista
        .whereType<Map>()
        .map((e) => ComprobanteCredito.fromJson(e))
        .toList();
  }

  /// Confirma en local el crédito que el servidor aceptó (alta, renovación o
  /// bajo cuenta), reemplazando la fila temporal por el registro real.
  Future<void> guardarConfirmado(String clave, Map data, {int? tempId}) async {
    final credito = Credito.fromJson(data);
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      if (tempId != null && tempId < 0) {
        // Los abonos creados sin conexión apuntando al id temporal del crédito
        // se reapuntan al id real.
        await txn.update(
          'abonos',
          {'id_credito': credito.idCredito},
          where: 'id_credito = ?',
          whereArgs: [tempId],
        );
        await txn.delete('creditos', where: 'id_credito = ?', whereArgs: [tempId]);
      }
      await txn.delete('creditos', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.insert(
        'creditos',
        {
          ...credito.toDb(),
          'client_uuid': clave,
          'estado_sync': EstadoSync.sincronizado,
        },
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Marca un crédito como pagado (saldo cero) y sincronizado tras confirmar
  /// una cancelación, renovación o bajo cuenta.
  Future<void> marcarPagado(int idCredito) async {
    final db = await AppDatabase.instancia;
    await db.update(
      'creditos',
      {'saldo_actual': 0, 'estado_sync': EstadoSync.sincronizado},
      where: 'id_credito = ?',
      whereArgs: [idCredito],
    );
  }

  /// Quita de local el crédito ya eliminado en el servidor.
  Future<void> eliminarTrasSync(String clave) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.delete('creditos', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Quita una operación concreta de la cola (sin tocar el crédito).
  Future<void> eliminarOutbox(String clave) async {
    final db = await AppDatabase.instancia;
    await db.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
  }

  /// Marca el crédito y su operación como fallidos (el servidor los rechazó).
  Future<void> marcarError(String clave, String mensaje) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.update(
        'creditos',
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

  // ---------------------------------------------------------------------------
  // Auxiliares
  // ---------------------------------------------------------------------------

  /// Renovar y bajo cuenta comparten forma: se paga el original (saldo cero) y
  /// se crea un crédito nuevo, que viaja en la cola para sincronizar.
  Future<Credito> _accionCredito(
    int idCredito,
    Map<String, dynamic> datos, {
    required bool esBajoCuenta,
  }) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'creditos',
      where: 'id_credito = ?',
      whereArgs: [idCredito],
      limit: 1,
    );
    if (filas.isEmpty) {
      throw ApiException('No se encontró el crédito a procesar.');
    }
    final original = Credito.fromDb(filas.first);

    final uuid = _uuid.v4();
    final temporal = -DateTime.now().microsecondsSinceEpoch;
    final nuevo = _armarAccion(
      idCredito: temporal,
      clientUuid: uuid,
      original: original,
      datos: datos,
      esBajoCuenta: esBajoCuenta,
    );

    await db.transaction((txn) async {
      // El original queda pagado (saldo cero) y marcado como pendiente para que
      // la descarga no lo resucite antes de confirmarse el cambio.
      await txn.update(
        'creditos',
        {'saldo_actual': 0, 'estado_sync': EstadoSync.pendiente},
        where: 'id_credito = ?',
        whereArgs: [idCredito],
      );
      await txn.insert('creditos', nuevo.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: esBajoCuenta
            ? OutboxItem.creditoBajoCuenta
            : OutboxItem.creditoRenovar,
        payload: jsonEncode({
          ...datos,
          'id_credito': idCredito,
          'temp_id': temporal,
          'client_uuid': uuid,
        }),
      ));
    });

    return nuevo;
  }

  /// Arma la vista previa local de un crédito recién creado.
  Credito _armarLocal({
    required int idCredito,
    required DatosCredito datos,
    required String? clienteNombre,
    required String? usuarioCreador,
    required String clientUuid,
  }) {
    final valor = datos.valorCredito;
    final pct = datos.porcentajeInteres;
    final dias = datos.diasPlazo ?? 0;

    double saldo;
    int numeroCuotas;
    String vencimiento;
    String proximo;

    if (datos.esAdicional) {
      saldo = valor;
      numeroCuotas = 0;
      vencimiento = '2099-12-31';
      proximo = Fechas.paraApiFecha(datos.fechaCredito.add(const Duration(days: 1)));
    } else {
      saldo = valor * (1 + (pct / 100));
      numeroCuotas = _numeroCuotas(datos.formaPagoNombre, dias);
      vencimiento = Fechas.paraApiFecha(datos.fechaCredito.add(Duration(days: dias)));
      proximo = Fechas.paraApiFecha(_siguientePago(datos.formaPagoNombre, datos.fechaCredito));
    }

    return Credito(
      idCredito: idCredito,
      idCliente: datos.idCliente,
      idRuta: datos.idRuta,
      valorCredito: valor,
      porcentajeInteres: pct,
      saldoActual: _round2(saldo),
      valorCuota: numeroCuotas > 0 ? _round2(saldo / numeroCuotas) : 0,
      numeroCuotas: numeroCuotas,
      formaPago: datos.formaPago?.toString(),
      formaPagoNombre: datos.formaPagoNombre,
      fechaCredito: Fechas.paraApiFecha(datos.fechaCredito),
      fechaVencimiento: vencimiento,
      fechaProximoPago: proximo,
      esAdicional: datos.esAdicional,
      diasPlazo: datos.diasPlazo,
      usuarioCreador: usuarioCreador,
      clienteNombre: clienteNombre,
      estadoSync: EstadoSync.pendiente,
      clientUuid: clientUuid,
    );
  }

  /// Arma la vista previa local del crédito nuevo de renovación / bajo cuenta.
  Credito _armarAccion({
    required int idCredito,
    required String clientUuid,
    required Credito original,
    required Map<String, dynamic> datos,
    required bool esBajoCuenta,
  }) {
    final valor = esBajoCuenta
        ? _num(datos['nueva_cuenta'])
        : _num(datos['valor_credito']);
    final pct = esBajoCuenta
        ? _num(datos['nuevo_interes'])
        : _num(datos['porcentaje_interes']);
    final dias = esBajoCuenta ? _int(datos['forma_pago']) : _int(datos['dias_plazo']);
    final descuento = _num(datos['descuento']);

    var saldo = valor * (1 + (pct / 100));
    if (descuento > 0) saldo -= descuento;

    final fechaCredito = esBajoCuenta
        ? DateTime.now()
        : (DateTime.tryParse('${datos['fecha_credito'] ?? ''}') ?? DateTime.now());

    final numeroCuotas = _numeroCuotas(original.formaPagoNombre, dias);
    final vencimiento = '${datos['fecha_vencimiento'] ?? ''}';

    return Credito(
      idCredito: idCredito,
      idCliente: original.idCliente,
      idRuta: original.idRuta,
      valorCredito: valor,
      porcentajeInteres: pct,
      saldoActual: _round2(saldo),
      valorCuota: numeroCuotas > 0 ? _round2(saldo / numeroCuotas) : 0,
      numeroCuotas: numeroCuotas,
      formaPago: original.formaPago,
      formaPagoNombre: original.formaPagoNombre,
      fechaCredito: Fechas.paraApiFecha(fechaCredito),
      fechaVencimiento: vencimiento.isEmpty
          ? Fechas.paraApiFecha(fechaCredito.add(Duration(days: dias)))
          : vencimiento,
      fechaProximoPago: Fechas.paraApiFecha(fechaCredito.add(Duration(days: dias))),
      diasPlazo: dias,
      usuarioCreador: original.usuarioCreador,
      clienteNombre: original.clienteNombre,
      estadoSync: EstadoSync.pendiente,
      clientUuid: clientUuid,
    );
  }

  /// Identidad local del crédito (su uuid) o una clave estable por id servidor.
  Future<String> _claveCredito(DatabaseExecutor db, int idCredito) async {
    final filas = await db.query(
      'creditos',
      columns: ['client_uuid'],
      where: 'id_credito = ?',
      whereArgs: [idCredito],
      limit: 1,
    );
    final uuid = filas.isEmpty ? null : filas.first['client_uuid'] as String?;
    return (uuid != null && uuid.isNotEmpty) ? uuid : 'srv_credito_$idCredito';
  }

  Future<String?> _nombreCliente(DatabaseExecutor db, int idCliente) async {
    final filas = await db.query(
      'clientes',
      columns: ['nombre_completo', 'nombre', 'apellido'],
      where: 'id_cliente = ?',
      whereArgs: [idCliente],
      limit: 1,
    );
    if (filas.isEmpty) return null;
    final completo = (filas.first['nombre_completo'] as String?)?.trim();
    if (completo != null && completo.isNotEmpty) return completo;
    final nombre = '${filas.first['nombre'] ?? ''} ${filas.first['apellido'] ?? ''}'.trim();
    return nombre.isEmpty ? null : nombre;
  }

  /// Copia de `CreditoApiController::calcularAtributos()` (solo la parte de
  /// número de cuotas) para mostrar la vista previa local.
  static int _numeroCuotas(String? formaPagoNombre, int dias) {
    switch ((formaPagoNombre ?? 'Diario').toLowerCase()) {
      case 'semanal':
        return math.max(1, (dias / 7).ceil());
      case 'quincenal':
        return math.max(1, (dias / 15).ceil());
      case 'mensual':
        return math.max(1, (dias / 30).ceil());
      default:
        return math.max(1, dias);
    }
  }

  static DateTime _siguientePago(String? formaPagoNombre, DateTime fecha) {
    switch ((formaPagoNombre ?? 'Diario').toLowerCase()) {
      case 'semanal':
        return fecha.add(const Duration(days: 7));
      case 'quincenal':
        return fecha.add(const Duration(days: 15));
      case 'mensual':
        return DateTime(fecha.year, fecha.month + 1, fecha.day);
      default:
        return fecha.add(const Duration(days: 1));
    }
  }

  static double _num(Object? valor) {
    if (valor is num) return valor.toDouble();
    return double.tryParse('$valor') ?? 0;
  }

  static int _int(Object? valor) {
    if (valor is num) return valor.toInt();
    return int.tryParse('$valor') ?? 0;
  }

  static double _round2(double valor) => double.parse(valor.toStringAsFixed(2));

  Future<void> _encolar(DatabaseExecutor txn, OutboxItem item) async {
    await txn.insert('outbox', item.toDb(),
        conflictAlgorithm: ConflictAlgorithm.replace);
  }
}
