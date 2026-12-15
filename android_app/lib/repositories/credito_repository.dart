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

  Future<void> _guardarLocal(Credito credito) async {
    final db = await AppDatabase.instancia;
    await db.insert(
      'creditos',
      credito.toDb(),
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }
}
