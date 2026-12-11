/// Usuario autenticado (respuesta de /login y /me).
class Usuario {
  const Usuario({
    required this.id,
    required this.name,
    this.nombres,
    this.apellidos,
    this.email,
    this.celular,
    this.isActive = true,
    this.idOficina,
  });

  final int id;
  final String name;
  final String? nombres;
  final String? apellidos;
  final String? email;
  final String? celular;
  final bool isActive;
  final int? idOficina;

  String get nombreVisible {
    final completo = '${nombres ?? ''} ${apellidos ?? ''}'.trim();
    if (completo.isNotEmpty) return completo;
    return name;
  }

  String get inicial {
    final texto = nombreVisible.trim();
    return texto.isEmpty ? '?' : texto[0].toUpperCase();
  }

  factory Usuario.fromJson(Map<dynamic, dynamic> json) => Usuario(
        id: (json['id'] as num).toInt(),
        name: (json['name'] ?? '') as String,
        nombres: json['nombres'] as String?,
        apellidos: json['apellidos'] as String?,
        email: json['email'] as String?,
        celular: json['celular'] as String?,
        isActive: json['is_active'] == true || json['is_active'] == 1,
        idOficina: (json['id_oficina'] as num?)?.toInt(),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'nombres': nombres,
        'apellidos': apellidos,
        'email': email,
        'celular': celular,
        'is_active': isActive,
        'id_oficina': idOficina,
      };
}
