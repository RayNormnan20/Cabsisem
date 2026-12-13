/// Fila de la lista "Créditos vencidos".
///
/// Replica lo que muestra la vista `vista_planillas_recaudador` que usa la
/// pantalla de Créditos vencidos del web: cliente, teléfono, días de atraso,
/// capital, total abonado, saldo, interés, días transcurridos, usuario que
/// creó el crédito y la fecha del crédito.
class CreditoVencido {
  const CreditoVencido({
    required this.idCredito,
    required this.idCliente,
    required this.clienteNombre,
    this.telefono,
    required this.diasAtraso,
    required this.valorCredito,
    required this.totalAbonos,
    required this.saldoActual,
    required this.porcentajeInteres,
    required this.diasTranscurridos,
    this.usuarioCreador,
    this.fechaCredito,
  });

  final int idCredito;
  final int idCliente;
  final String clienteNombre;
  final String? telefono;
  final int diasAtraso;
  final double valorCredito;
  final double totalAbonos;
  final double saldoActual;
  final double porcentajeInteres;
  final int diasTranscurridos;
  final String? usuarioCreador;
  final String? fechaCredito;
}

/// Categorías de días vencidos del web: `7_dias` (1-7), `15_dias` (8-15),
/// `30_dias` (16-30), `60_dias` (31-60) y `90_dias` (61 o más).
class CategoriaVencido {
  const CategoriaVencido(this.clave, this.etiqueta, this.desde, this.hasta);

  final String clave;
  final String etiqueta;

  /// Días de atraso mínimo (inclusive).
  final int desde;

  /// Días de atraso máximo (inclusive); `null` significa sin tope.
  final int? hasta;

  bool contiene(int dias) {
    if (dias < desde) return false;
    final tope = hasta;
    return tope == null || dias <= tope;
  }
}
