/// Datos de apoyo que se descargan una vez para llenar los selects
/// (metodos de pago, conceptos y formas de pago).
class Catalogo {
  const Catalogo({
    this.tiposConceptoAbono = const [],
    this.conceptos = const [],
    this.formasPago = const [],
    this.abonoFlags = const AbonoFlags(),
    this.yapeOpciones = const [],
    this.tiposDocumento = const [],
    this.tiposConceptoEntrega = const [],
    this.ordenesCobro = const [],
  });

  /// Opciones del select "Tipo de concepto" del formulario de abonos.
  final List<String> tiposConceptoAbono;
  final List<ConceptoCatalogo> conceptos;
  final List<FormaPago> formasPago;

  /// Visibilidad de los switches/opciones del formulario (igual que el web).
  final AbonoFlags abonoFlags;

  /// Cuentas Yape del dia con su monto y lo yapeado (para el selector Yape).
  final List<YapeOpcion> yapeOpciones;

  /// Tipos de documento (DNI, RUC, ...) para el formulario de clientes.
  final List<TipoDocumentoCatalogo> tiposDocumento;

  /// Formas de entrega del desglose del credito (Efectivo, Yape, Caja, ...).
  final List<String> tiposConceptoEntrega;

  /// Ordenes de cobro para el formulario de creditos.
  final List<OrdenCobroCatalogo> ordenesCobro;

  static const Catalogo vacio = Catalogo(
    tiposConceptoAbono: ['Efectivo', 'Yape'],
    tiposConceptoEntrega: ['Efectivo', 'Yape'],
  );

  factory Catalogo.fromJson(Map<dynamic, dynamic> json) {
    final tipos = json['tipos_concepto_abono'];
    final conceptos = json['conceptos'];
    final formas = json['formas_pago'];
    final flags = json['abono_flags'];
    final yape = json['yape_opciones'];
    final tiposDoc = json['tipos_documento'];
    final tiposEntrega = json['tipos_concepto_entrega'];
    final ordenes = json['ordenes_cobro'];

    return Catalogo(
      tiposConceptoAbono: tipos is List
          ? tipos.map((e) => e.toString()).toList()
          : const ['Efectivo', 'Yape'],
      conceptos: conceptos is List
          ? conceptos.whereType<Map>().map((e) => ConceptoCatalogo.fromJson(e)).toList()
          : const [],
      formasPago: formas is List
          ? formas.whereType<Map>().map((e) => FormaPago.fromJson(e)).toList()
          : const [],
      abonoFlags: flags is Map ? AbonoFlags.fromJson(flags) : const AbonoFlags(),
      yapeOpciones: yape is List
          ? yape.whereType<Map>().map((e) => YapeOpcion.fromJson(e)).toList()
          : const [],
      tiposDocumento: tiposDoc is List
          ? tiposDoc.whereType<Map>().map((e) => TipoDocumentoCatalogo.fromJson(e)).toList()
          : const [],
      tiposConceptoEntrega: tiposEntrega is List
          ? tiposEntrega.map((e) => e.toString()).toList()
          : const ['Efectivo', 'Yape'],
      ordenesCobro: ordenes is List
          ? ordenes.whereType<Map>().map((e) => OrdenCobroCatalogo.fromJson(e)).toList()
          : const [],
    );
  }

  Map<String, dynamic> toJson() => {
        'tipos_concepto_abono': tiposConceptoAbono,
        'conceptos': conceptos.map((e) => e.toJson()).toList(),
        'formas_pago': formasPago.map((e) => e.toJson()).toList(),
        'abono_flags': abonoFlags.toJson(),
        'yape_opciones': yapeOpciones.map((e) => e.toJson()).toList(),
        'tipos_documento': tiposDocumento.map((e) => e.toJson()).toList(),
        'tipos_concepto_entrega': tiposConceptoEntrega,
        'ordenes_cobro': ordenesCobro.map((e) => e.toJson()).toList(),
      };
}

/// Orden de cobro (Diario, Semanal, ...) para el formulario de creditos.
class OrdenCobroCatalogo {
  const OrdenCobroCatalogo({required this.id, required this.nombre});

  final int id;
  final String nombre;

  factory OrdenCobroCatalogo.fromJson(Map<dynamic, dynamic> json) => OrdenCobroCatalogo(
        id: (json['id_orden_cobro'] as num).toInt(),
        nombre: (json['nombre'] ?? '') as String,
      );

  Map<String, dynamic> toJson() => {'id_orden_cobro': id, 'nombre': nombre};
}

/// Tipo de documento del cliente (DNI, RUC, Carnet de extranjeria, ...).
class TipoDocumentoCatalogo {
  const TipoDocumentoCatalogo({required this.id, required this.nombre});

  final int id;
  final String nombre;

  factory TipoDocumentoCatalogo.fromJson(Map<dynamic, dynamic> json) => TipoDocumentoCatalogo(
        id: (json['id_tipo_documento'] as num).toInt(),
        nombre: (json['nombre'] ?? '') as String,
      );

  Map<String, dynamic> toJson() => {'id_tipo_documento': id, 'nombre': nombre};
}

/// Flags de configuracion que deciden que opciones se ven en el formulario de
/// abonos. Los valores por defecto replican los del web: Yape visible por
/// defecto, devolucion y segundo recorrido ocultos salvo que se activen.
class AbonoFlags {
  const AbonoFlags({
    this.enableYapeFilter = true,
    this.enableDevolucionFilter = false,
    this.enableSegundoRecorridoFilter = false,
    this.preguntarComprobanteEfectivo = true,
  });

  final bool enableYapeFilter;
  final bool enableDevolucionFilter;
  final bool enableSegundoRecorridoFilter;

  /// Si al abonar en Efectivo se ofrece enviar el comprobante al cliente.
  ///
  /// Lo define el administrador en "Administrar la configuración general" del
  /// panel web; la app solo lo refleja (no lo cambia).
  final bool preguntarComprobanteEfectivo;

  factory AbonoFlags.fromJson(Map<dynamic, dynamic> json) => AbonoFlags(
        enableYapeFilter: json['enable_yape_filter'] != false,
        enableDevolucionFilter: json['enable_devolucion_filter'] == true,
        enableSegundoRecorridoFilter: json['enable_segundo_recorrido_filter'] == true,
        preguntarComprobanteEfectivo: json['preguntar_comprobante_efectivo'] != false,
      );

  Map<String, dynamic> toJson() => {
        'enable_yape_filter': enableYapeFilter,
        'enable_devolucion_filter': enableDevolucionFilter,
        'enable_segundo_recorrido_filter': enableSegundoRecorridoFilter,
        'preguntar_comprobante_efectivo': preguntarComprobanteEfectivo,
      };
}

/// Cuenta Yape disponible para asociar a un abono.
class YapeOpcion {
  const YapeOpcion({
    required this.id,
    required this.nombre,
    this.monto = 0,
    this.yapeadoReal = 0,
  });

  final int id;
  final String nombre;
  final double monto;
  final double yapeadoReal;

  /// `getMobileYapeOptions()` del web.
  ///
  /// - En devolucion: solo las cuentas que aun NO llegan al monto.
  /// - Con "solo completados": solo las que ya lo alcanzaron o superaron.
  /// - En caso normal: solo las que aun estan por debajo.
  bool visible({required bool esDevolucion, required bool soloCompletados}) {
    if (esDevolucion) return yapeadoReal < monto - 0.0001;
    if (soloCompletados) return yapeadoReal >= monto;
    return yapeadoReal < monto;
  }

  factory YapeOpcion.fromJson(Map<dynamic, dynamic> json) => YapeOpcion(
        id: (json['id'] as num).toInt(),
        nombre: (json['nombre'] ?? '') as String,
        monto: (json['monto'] as num?)?.toDouble() ?? 0,
        yapeadoReal: (json['yapeado_real'] as num?)?.toDouble() ?? 0,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'nombre': nombre,
        'monto': monto,
        'yapeado_real': yapeadoReal,
      };
}

class ConceptoCatalogo {
  const ConceptoCatalogo({required this.id, required this.nombre, this.tipo});

  final int id;
  final String nombre;
  final String? tipo;

  factory ConceptoCatalogo.fromJson(Map<dynamic, dynamic> json) => ConceptoCatalogo(
        id: (json['id'] as num).toInt(),
        nombre: (json['nombre'] ?? '') as String,
        tipo: json['tipo'] as String?,
      );

  Map<String, dynamic> toJson() => {'id': id, 'nombre': nombre, 'tipo': tipo};
}

class FormaPago {
  const FormaPago({required this.id, required this.nombre});

  final int id;
  final String nombre;

  factory FormaPago.fromJson(Map<dynamic, dynamic> json) => FormaPago(
        id: (json['id_forma_pago'] as num).toInt(),
        nombre: (json['nombre'] ?? '') as String,
      );

  Map<String, dynamic> toJson() => {'id_forma_pago': id, 'nombre': nombre};
}
