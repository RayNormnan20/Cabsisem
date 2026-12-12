/// Metricas del escritorio (dashboard) tal como las calcula la web en
/// FinancialStatsWidget, filtradas por la ruta seleccionada.
class Dashboard {
  const Dashboard({
    this.porCobrar = 0,
    this.pagosHoy = 0,
    this.cuotasHoy = 0,
    this.pagadasHoy = 0,
    this.clientesRegistrados = 0,
    this.abonosRegistrados = 0,
    this.abonosAbonados = 0,
    this.creditosActivos = 0,
    this.creditosOtorgados = 0,
    this.yapeCount = 0,
    this.yapeSum = 0,
    this.efectivoCount = 0,
    this.efectivoSum = 0,
  });

  final double porCobrar;
  final double pagosHoy;
  final int cuotasHoy;
  final int pagadasHoy;
  final int clientesRegistrados;
  final int abonosRegistrados;
  final double abonosAbonados;
  final int creditosActivos;
  final double creditosOtorgados;
  final int yapeCount;
  final double yapeSum;
  final int efectivoCount;
  final double efectivoSum;

  double get pagosTotal => yapeSum + efectivoSum;

  static double _decimal(dynamic valor) =>
      valor is num ? valor.toDouble() : double.tryParse('$valor') ?? 0;

  static int _entero(dynamic valor) => valor is num ? valor.toInt() : 0;

  factory Dashboard.fromJson(Map<dynamic, dynamic> json) => Dashboard(
        porCobrar: _decimal(json['por_cobrar']),
        pagosHoy: _decimal(json['pagos_hoy']),
        cuotasHoy: _entero(json['cuotas_hoy']),
        pagadasHoy: _entero(json['pagadas_hoy']),
        clientesRegistrados: _entero(json['clientes_registrados']),
        abonosRegistrados: _entero(json['abonos_registrados']),
        abonosAbonados: _decimal(json['abonos_abonados']),
        creditosActivos: _entero(json['creditos_activos']),
        creditosOtorgados: _decimal(json['creditos_otorgados']),
        yapeCount: _entero(json['yape_count']),
        yapeSum: _decimal(json['yape_sum']),
        efectivoCount: _entero(json['efectivo_count']),
        efectivoSum: _decimal(json['efectivo_sum']),
      );

  /// Serializa las metricas para guardarlas en el almacenamiento local y
  /// poder pintar el escritorio al instante, sin esperar a la red.
  Map<String, dynamic> toJson() => {
        'por_cobrar': porCobrar,
        'pagos_hoy': pagosHoy,
        'cuotas_hoy': cuotasHoy,
        'pagadas_hoy': pagadasHoy,
        'clientes_registrados': clientesRegistrados,
        'abonos_registrados': abonosRegistrados,
        'abonos_abonados': abonosAbonados,
        'creditos_activos': creditosActivos,
        'creditos_otorgados': creditosOtorgados,
        'yape_count': yapeCount,
        'yape_sum': yapeSum,
        'efectivo_count': efectivoCount,
        'efectivo_sum': efectivoSum,
      };
}
