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
    this.permisos = const [],
  });

  final int id;
  final String name;
  final String? nombres;
  final String? apellidos;
  final String? email;
  final String? celular;
  final bool isActive;
  final int? idOficina;

  /// Nombres de permiso (Spatie) que la web usa con role_has_permission.
  final List<String> permisos;

  String get nombreVisible {
    final completo = '${nombres ?? ''} ${apellidos ?? ''}'.trim();
    if (completo.isNotEmpty) return completo;
    return name;
  }

  String get inicial {
    final texto = nombreVisible.trim();
    return texto.isEmpty ? '?' : texto[0].toUpperCase();
  }

  /// true si el usuario tiene el permiso indicado.
  bool puede(String permiso) => permisos.contains(permiso);

  /// true si tiene al menos uno de los permisos indicados.
  bool puedeAlguno(List<String> lista) => lista.any(permisos.contains);

  factory Usuario.fromJson(Map<dynamic, dynamic> json) => Usuario(
        id: (json['id'] as num).toInt(),
        name: (json['name'] ?? '') as String,
        nombres: json['nombres'] as String?,
        apellidos: json['apellidos'] as String?,
        email: json['email'] as String?,
        celular: json['celular'] as String?,
        isActive: json['is_active'] == true || json['is_active'] == 1,
        idOficina: (json['id_oficina'] as num?)?.toInt(),
        permisos: ((json['permissions'] as List?) ?? const [])
            .whereType<String>()
            .toList(growable: false),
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
        'permissions': permisos,
      };
}
