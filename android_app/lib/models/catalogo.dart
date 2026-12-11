/// Datos de apoyo que se descargan una vez para llenar los selects
/// (metodos de pago, conceptos y formas de pago).
class Catalogo {
  const Catalogo({
    this.tiposConceptoAbono = const [],
    this.conceptos = const [],
    this.formasPago = const [],
  });

  /// Opciones del select "Tipo de concepto" del formulario de abonos.
  final List<String> tiposConceptoAbono;
  final List<ConceptoCatalogo> conceptos;
  final List<FormaPago> formasPago;

  static const Catalogo vacio = Catalogo(
    tiposConceptoAbono: ['Efectivo', 'Yape'],
  );

  factory Catalogo.fromJson(Map<dynamic, dynamic> json) {
    final tipos = json['tipos_concepto_abono'];
    final conceptos = json['conceptos'];
    final formas = json['formas_pago'];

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
    );
  }

  Map<String, dynamic> toJson() => {
        'tipos_concepto_abono': tiposConceptoAbono,
        'conceptos': conceptos.map((e) => e.toJson()).toList(),
        'formas_pago': formasPago.map((e) => e.toJson()).toList(),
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
