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
    this.activo = true,
    this.foto1Url,
    this.foto2Url,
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

  /// Estado del cliente (Activo / Inactivo), como en el listado del web.
  final bool activo;

  /// URLs de las fotos del cliente (si las tiene).
  final String? foto1Url;
  final String? foto2Url;

  String get etiqueta {
    final completo = nombreCompleto?.trim();
    if (completo != null && completo.isNotEmpty) return completo;
    final armado = '${nombre ?? ''} ${apellido ?? ''}'.trim();
    return armado.isEmpty ? 'Cliente #$idCliente' : armado;
  }

  factory Cliente.fromJson(Map<dynamic, dynamic> json) => Cliente(
        idCliente: (json['id_cliente'] as num).toInt(),
        idRuta: (json['id_ruta'] as num?)?.toInt(),
        numeroDocumento: json['numero_documento']?.toString(),
        nombre: json['nombre'] as String?,
        apellido: json['apellido'] as String?,
        nombreCompleto: json['nombre_completo'] as String?,
        celular: json['celular']?.toString(),
        telefono: json['telefono']?.toString(),
        direccion: json['direccion'] as String?,
        nombreNegocio: json['nombre_negocio'] as String?,
        activo: json['activo'] == null ? true : (json['activo'] == true || json['activo'] == 1),
        foto1Url: json['foto1_url'] as String?,
        foto2Url: json['foto2_url'] as String?,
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
        activo: (map['activo'] as num?)?.toInt() != 0,
        foto1Url: map['foto1_url'] as String?,
        foto2Url: map['foto2_url'] as String?,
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
        'activo': activo ? 1 : 0,
        'foto1_url': foto1Url,
        'foto2_url': foto2Url,
      };
}
