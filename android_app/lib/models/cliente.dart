/// Cliente de una ruta.
class Cliente {
  const Cliente({
    required this.idCliente,
    this.idRuta,
    this.numeroDocumento,
    this.nombre,
    this.apellido,
    this.nombreCompleto,
    this.celular,
    this.telefono,
    this.direccion,
    this.nombreNegocio,
  });

  final int idCliente;
  final int? idRuta;
  final String? numeroDocumento;
  final String? nombre;
  final String? apellido;
  final String? nombreCompleto;
  final String? celular;
  final String? telefono;
  final String? direccion;
  final String? nombreNegocio;

  String get etiqueta {
    final completo = nombreCompleto?.trim();
    if (completo != null && completo.isNotEmpty) return completo;
    final armado = '${nombre ?? ''} ${apellido ?? ''}'.trim();
    return armado.isEmpty ? 'Cliente #$idCliente' : armado;
  }

  factory Cliente.fromJson(Map<dynamic, dynamic> json) => Cliente(
        idCliente: (json['id_cliente'] as num).toInt(),
        idRuta: (json['id_ruta'] as num?)?.toInt(),
        numeroDocumento: json['numero_documento'] as String?,
        nombre: json['nombre'] as String?,
        apellido: json['apellido'] as String?,
        nombreCompleto: json['nombre_completo'] as String?,
        celular: json['celular'] as String?,
        telefono: json['telefono'] as String?,
        direccion: json['direccion'] as String?,
        nombreNegocio: json['nombre_negocio'] as String?,
      );

  factory Cliente.fromDb(Map<String, Object?> map) => Cliente(
        idCliente: (map['id_cliente'] as num).toInt(),
        idRuta: (map['id_ruta'] as num?)?.toInt(),
        numeroDocumento: map['numero_documento'] as String?,
        nombre: map['nombre'] as String?,
        apellido: map['apellido'] as String?,
        nombreCompleto: map['nombre_completo'] as String?,
        celular: map['celular'] as String?,
        telefono: map['telefono'] as String?,
        direccion: map['direccion'] as String?,
        nombreNegocio: map['nombre_negocio'] as String?,
      );

  Map<String, Object?> toDb() => {
        'id_cliente': idCliente,
        'id_ruta': idRuta,
        'numero_documento': numeroDocumento,
        'nombre': nombre,
        'apellido': apellido,
        'nombre_completo': nombreCompleto,
        'celular': celular,
        'telefono': telefono,
        'direccion': direccion,
        'nombre_negocio': nombreNegocio,
      };
}
