/// Ruta (zona de cobranza) asignada al usuario.
class Ruta {
  const Ruta({
    required this.idRuta,
    required this.nombre,
    this.codigo,
    this.nombreCompleto,
    this.activa = true,
    this.cerrada = false,
    this.idOficina,
  });

  final int idRuta;
  final String nombre;
  final String? codigo;
  final String? nombreCompleto;
  final bool activa;

  /// true cuando la ruta esta cerrada y no admite abonos nuevos.
  final bool cerrada;
  final int? idOficina;

  String get etiqueta {
    final compuesto = nombreCompleto?.trim();
    if (compuesto != null && compuesto.isNotEmpty) return compuesto;
    return nombre;
  }

  factory Ruta.fromJson(Map<dynamic, dynamic> json) => Ruta(
        idRuta: (json['id_ruta'] as num).toInt(),
        nombre: (json['nombre'] ?? '') as String,
        codigo: json['codigo'] as String?,
        nombreCompleto: json['nombre_completo'] as String?,
        activa: json['activa'] == true || json['activa'] == 1,
        cerrada: json['cerrada'] == true || json['cerrada'] == 1,
        idOficina: (json['id_oficina'] as num?)?.toInt(),
      );

  factory Ruta.fromDb(Map<String, Object?> map) => Ruta(
        idRuta: (map['id_ruta'] as num).toInt(),
        nombre: (map['nombre'] ?? '') as String,
        codigo: map['codigo'] as String?,
        nombreCompleto: map['nombre_completo'] as String?,
        activa: (map['activa'] as num?)?.toInt() == 1,
        cerrada: (map['cerrada'] as num?)?.toInt() == 1,
        idOficina: (map['id_oficina'] as num?)?.toInt(),
      );

  Map<String, Object?> toDb() => {
        'id_ruta': idRuta,
        'nombre': nombre,
        'codigo': codigo,
        'nombre_completo': nombreCompleto,
        'activa': activa ? 1 : 0,
        'cerrada': cerrada ? 1 : 0,
        'id_oficina': idOficina,
      };
}
