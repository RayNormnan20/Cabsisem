import 'abono.dart';
import 'cliente.dart';

/// Estado del crédito activo de un cliente para el listado de Clientes:
/// el saldo pendiente y las cuotas atrasadas (mismo calculo que el web).
class CreditoActivoCliente {
  const CreditoActivoCliente({
    required this.idCredito,
    required this.saldo,
    required this.atrasadas,
  });

  final int idCredito;
  final double saldo;
  final int atrasadas;
}

/// Credito del cliente. Se guarda localmente para poder calcular los abonos
/// sin conexion (saldo anterior, saldo posterior, etc.).
class Credito {
  const Credito({
    required this.idCredito,
    required this.idCliente,
    required this.idRuta,
    this.valorCredito = 0,
    this.porcentajeInteres = 0,
    this.saldoActual = 0,
    this.descuentoAplicado = 0,
    this.valorCuota = 0,
    this.numeroCuotas,
    this.formaPago,
    this.formaPagoNombre,
    this.fechaCredito,
    this.fechaVencimiento,
    this.fechaProximoPago,
    this.segundoRecorrido = false,
    this.esAdicional = false,
    this.diasPlazo,
    this.usuarioCreador,
    this.entrega,
    this.tieneComprobantes,
    this.clienteNombre,
    this.estadoSync = EstadoSync.sincronizado,
    this.clientUuid,
  });

  final int idCredito;
  final int idCliente;
  final int idRuta;
  final double valorCredito;
  final double porcentajeInteres;
  final double saldoActual;
  final double descuentoAplicado;
  final double valorCuota;
  final int? numeroCuotas;
  final String? formaPago;

  /// Nombre de la forma de pago ("Diario", "Semanal", ...). Es lo que muestra
  /// el listado de abonos en la fila "Forma de Pago", igual que el web.
  final String? formaPagoNombre;
  final String? fechaCredito;
  final String? fechaVencimiento;
  final String? fechaProximoPago;
  final bool segundoRecorrido;
  final bool esAdicional;

  /// Dias de plazo del credito (fila "Tipo" del resumen movil: "N días").
  final int? diasPlazo;

  /// Nombre del usuario que creo el credito (fila "Usuario").
  final String? usuarioCreador;

  /// Detalle de lo entregado ("Efectivo: S/ 20,000.00", ...). Fila "Entrega".
  final String? entrega;

  /// Si el credito tiene al menos un concepto con foto de comprobante. En el
  /// web solo entonces aparece el boton "Ver Comprobantes". `null` significa que
  /// el servidor no envio el dato (se muestra el boton por compatibilidad).
  final bool? tieneComprobantes;

  /// Nombre del cliente repetido aqui para listar sin hacer join.
  final String? clienteNombre;

  /// Estado respecto a la sincronizacion (igual que los abonos).
  final String estadoSync;

  /// Identidad local del credito creado en el telefono.
  final String? clientUuid;

  bool get activo => saldoActual > 0;
  bool get vencido {
    final vencimiento = fechaVencimiento;
    if (vencimiento == null) return false;
    final fecha = DateTime.tryParse(vencimiento);
    if (fecha == null) return false;
    return fecha.isBefore(DateTime.now());
  }

  int get diasVencidos {
    final fecha = DateTime.tryParse(fechaVencimiento ?? '');
    if (fecha == null) return 0;
    final hoy = DateTime.now();
    final dias = DateTime(hoy.year, hoy.month, hoy.day)
        .difference(DateTime(fecha.year, fecha.month, fecha.day))
        .inDays;
    return dias > 0 ? dias : 0;
  }

  factory Credito.fromJson(Map<dynamic, dynamic> json) {
    final clienteJson = json['cliente'];
    Cliente? cliente;
    if (clienteJson is Map) cliente = Cliente.fromJson(clienteJson);

    return Credito(
      idCredito: (json['id_credito'] as num).toInt(),
      idCliente: (json['id_cliente'] as num).toInt(),
      idRuta: (json['id_ruta'] as num).toInt(),
      valorCredito: (json['valor_credito'] as num?)?.toDouble() ?? 0,
      porcentajeInteres: (json['porcentaje_interes'] as num?)?.toDouble() ?? 0,
      saldoActual: (json['saldo_actual'] as num?)?.toDouble() ?? 0,
      descuentoAplicado: (json['descuento_aplicado'] as num?)?.toDouble() ?? 0,
      valorCuota: (json['valor_cuota'] as num?)?.toDouble() ?? 0,
      numeroCuotas: (json['numero_cuotas'] as num?)?.toInt(),
      formaPago: json['forma_pago']?.toString(),
      formaPagoNombre: json['forma_pago_nombre']?.toString(),
      fechaCredito: json['fecha_credito'] as String?,
      fechaVencimiento: json['fecha_vencimiento'] as String?,
      fechaProximoPago: json['fecha_proximo_pago'] as String?,
      segundoRecorrido: json['segundo_recorrido'] == true || json['segundo_recorrido'] == 1,
      esAdicional: json['es_adicional'] == true || json['es_adicional'] == 1,
      diasPlazo: (json['dias_plazo'] as num?)?.toInt(),
      usuarioCreador: json['usuario_creador']?.toString(),
      entrega: json['entrega']?.toString(),
      tieneComprobantes: json.containsKey('tiene_comprobantes') &&
              json['tiene_comprobantes'] != null
          ? (json['tiene_comprobantes'] == true || json['tiene_comprobantes'] == 1)
          : null,
      clienteNombre: cliente?.etiqueta,
    );
  }

  factory Credito.fromDb(Map<String, Object?> map) => Credito(
        idCredito: (map['id_credito'] as num).toInt(),
        idCliente: (map['id_cliente'] as num).toInt(),
        idRuta: (map['id_ruta'] as num).toInt(),
        valorCredito: (map['valor_credito'] as num?)?.toDouble() ?? 0,
        porcentajeInteres: (map['porcentaje_interes'] as num?)?.toDouble() ?? 0,
        saldoActual: (map['saldo_actual'] as num?)?.toDouble() ?? 0,
        descuentoAplicado: (map['descuento_aplicado'] as num?)?.toDouble() ?? 0,
        valorCuota: (map['valor_cuota'] as num?)?.toDouble() ?? 0,
        numeroCuotas: (map['numero_cuotas'] as num?)?.toInt(),
        formaPago: map['forma_pago'] as String?,
        formaPagoNombre: map['forma_pago_nombre'] as String?,
        fechaCredito: map['fecha_credito'] as String?,
        fechaVencimiento: map['fecha_vencimiento'] as String?,
        fechaProximoPago: map['fecha_proximo_pago'] as String?,
        segundoRecorrido: (map['segundo_recorrido'] as num?)?.toInt() == 1,
        esAdicional: (map['es_adicional'] as num?)?.toInt() == 1,
        diasPlazo: (map['dias_plazo'] as num?)?.toInt(),
        usuarioCreador: map['usuario_creador'] as String?,
        entrega: map['entrega'] as String?,
        tieneComprobantes: map['tiene_comprobantes'] == null
            ? null
            : (map['tiene_comprobantes'] as num).toInt() == 1,
        clienteNombre: map['cliente_nombre'] as String?,
        estadoSync:
            (map['estado_sync'] as String?) ?? EstadoSync.sincronizado,
        clientUuid: map['client_uuid'] as String?,
      );

  Map<String, Object?> toDb() => {
        'id_credito': idCredito,
        'id_cliente': idCliente,
        'id_ruta': idRuta,
        'valor_credito': valorCredito,
        'porcentaje_interes': porcentajeInteres,
        'saldo_actual': saldoActual,
        'descuento_aplicado': descuentoAplicado,
        'valor_cuota': valorCuota,
        'numero_cuotas': numeroCuotas,
        'forma_pago': formaPago,
        'forma_pago_nombre': formaPagoNombre,
        'fecha_credito': fechaCredito,
        'fecha_vencimiento': fechaVencimiento,
        'fecha_proximo_pago': fechaProximoPago,
        'segundo_recorrido': segundoRecorrido ? 1 : 0,
        'es_adicional': esAdicional ? 1 : 0,
        'dias_plazo': diasPlazo,
        'usuario_creador': usuarioCreador,
        'entrega': entrega,
        'tiene_comprobantes':
            tieneComprobantes == null ? null : (tieneComprobantes! ? 1 : 0),
        'cliente_nombre': clienteNombre,
        'estado_sync': estadoSync,
        'client_uuid': clientUuid,
      };
}
