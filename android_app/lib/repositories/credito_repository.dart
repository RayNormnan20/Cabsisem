import 'package:sqflite/sqflite.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../core/utils/formatters.dart';
import '../models/credito.dart';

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

/// Registro de créditos contra la API v1.
///
/// El servidor aplica los permisos del rol, las validaciones del web (suma del
/// desglose, bloqueo por saldo pendiente, distribución Yape) y las mismas
/// fórmulas de cálculo. El crédito devuelto se deja en la base local para que
/// el listado y el abono sin conexión lo vean al instante.
class CreditoRepository {
  CreditoRepository(this._api);

  final ApiClient _api;

  /// Crea un crédito y devuelve el registro guardado.
  Future<Credito> crear(DatosCredito datos) async {
    final respuesta = await _api.post(Endpoints.creditos, body: datos.toJson());
    final credito = Credito.fromJson((respuesta as Map)['data'] as Map);
    await _guardarLocal(credito);
    return credito;
  }

  /// Elimina el crédito (regla del web: no se puede si tiene abonos). El
  /// servidor valida; en local se quita para que desaparezca del listado.
  Future<void> eliminar(int idCredito) async {
    await _api.delete(Endpoints.eliminarCredito(idCredito));
    final db = await AppDatabase.instancia;
    await db.delete('creditos', where: 'id_credito = ?', whereArgs: [idCredito]);
  }

  /// Cancela el crédito (crea el abono "Cancelado" y deja el saldo en cero).
  Future<void> cancelar(int idCredito) async {
    await _api.post(Endpoints.cancelarCredito(idCredito));
    final db = await AppDatabase.instancia;
    await db.update(
      'creditos',
      {'saldo_actual': 0},
      where: 'id_credito = ?',
      whereArgs: [idCredito],
    );
  }

  /// Renueva el crédito: paga el saldo del original y crea uno nuevo. Se
  /// devuelve el crédito nuevo y se deja el original en cero en local.
  Future<Credito> renovar(int idCredito, Map<String, dynamic> datos) async =>
      _accionCredito(Endpoints.renovarCredito(idCredito), idCredito, datos);

  /// Bajo cuenta: paga el saldo del original y crea uno nuevo.
  Future<Credito> bajoCuenta(int idCredito, Map<String, dynamic> datos) async =>
      _accionCredito(Endpoints.bajoCuentaCredito(idCredito), idCredito, datos);

  /// Comprobantes (fotos) del crédito, igual que el modal del web.
  Future<List<ComprobanteCredito>> comprobantes(int idCredito) async {
    final respuesta = await _api.get(Endpoints.comprobantesCredito(idCredito));
    final lista = (respuesta as Map)['data'] as List;
    return lista
        .whereType<Map>()
        .map((e) => ComprobanteCredito.fromJson(e))
        .toList();
  }

  /// Renovar y bajo cuenta comparten forma de respuesta (crédito nuevo +
  /// original pagado).
  Future<Credito> _accionCredito(
    String endpoint,
    int idCreditoOriginal,
    Map<String, dynamic> datos,
  ) async {
    final respuesta = await _api.post(endpoint, body: datos);
    final data = (respuesta as Map)['data'] as Map;
    final credito = Credito.fromJson(data['credito'] as Map);
    await _guardarLocal(credito);

    final db = await AppDatabase.instancia;
    await db.update(
      'creditos',
      {'saldo_actual': 0},
      where: 'id_credito = ?',
      whereArgs: [idCreditoOriginal],
    );
    return credito;
  }

  Future<void> _guardarLocal(Credito credito) async {
    final db = await AppDatabase.instancia;
    await db.insert(
      'creditos',
      credito.toDb(),
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }
}
