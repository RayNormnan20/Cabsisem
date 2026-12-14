import 'package:sqflite/sqflite.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../models/cliente.dart';

/// Datos del formulario de crear/editar cliente (los mismos campos del web).
class DatosCliente {
  const DatosCliente({
    required this.idTipoDocumento,
    required this.numeroDocumento,
    required this.nombre,
    required this.apellido,
    this.celular,
    this.telefono,
    required this.direccion,
    this.direccion2,
    this.ciudad,
    this.nombreNegocio,
    this.activo = true,
    this.foto1Base64,
    this.foto2Base64,
  });

  final int idTipoDocumento;
  final String numeroDocumento;
  final String nombre;
  final String apellido;
  final String? celular;
  final String? telefono;
  final String direccion;
  final String? direccion2;
  final String? ciudad;
  final String? nombreNegocio;
  final bool activo;

  /// Fotos nuevas en base64 (data URI). null o vacio = no se cambia.
  final String? foto1Base64;
  final String? foto2Base64;

  Map<String, dynamic> toJson() => {
        'id_tipo_documento': idTipoDocumento,
        'numero_documento': numeroDocumento,
        'nombre': nombre,
        'apellido': apellido,
        'celular': _oNulo(celular),
        'telefono': _oNulo(telefono),
        'direccion': direccion,
        'direccion2': _oNulo(direccion2),
        'ciudad': _oNulo(ciudad),
        'nombre_negocio': _oNulo(nombreNegocio),
        'activo': activo ? 1 : 0,
        if (foto1Base64 != null && foto1Base64!.isNotEmpty) 'foto1_base64': foto1Base64,
        if (foto2Base64 != null && foto2Base64!.isNotEmpty) 'foto2_base64': foto2Base64,
      };

  static String? _oNulo(String? valor) {
    final texto = valor?.trim();
    return (texto == null || texto.isEmpty) ? null : texto;
  }
}

/// CRUD de clientes contra la API v1.
///
/// El servidor es quien aplica los permisos del rol y las reglas del web
/// (por ejemplo, no se puede eliminar un cliente con creditos asignados).
/// Al guardar, el cliente devuelto se deja en la base local para que el
/// listado lo muestre al instante.
class ClienteRepository {
  ClienteRepository(this._api);

  final ApiClient _api;

  /// Crea un cliente en la ruta indicada. Devuelve el cliente guardado.
  Future<Cliente> crear({required int idRuta, required DatosCliente datos}) async {
    final respuesta = await _api.post(
      Endpoints.clientes,
      body: {...datos.toJson(), 'id_ruta': idRuta},
    );
    final cliente = Cliente.fromJson((respuesta as Map)['data'] as Map);
    await _guardarLocal(cliente);
    return cliente;
  }

  /// Actualiza un cliente existente. Devuelve el cliente guardado.
  Future<Cliente> actualizar(int idCliente, DatosCliente datos) async {
    final respuesta = await _api.put(Endpoints.cliente(idCliente), body: datos.toJson());
    final cliente = Cliente.fromJson((respuesta as Map)['data'] as Map);
    await _guardarLocal(cliente);
    return cliente;
  }

  /// Elimina un cliente. El servidor aplica la regla del web: no lo permite si
  /// tiene creditos asignados (responde 422 con el motivo).
  Future<void> eliminar(int idCliente) async {
    await _api.delete(Endpoints.cliente(idCliente));
    final db = await AppDatabase.instancia;
    await db.delete('clientes', where: 'id_cliente = ?', whereArgs: [idCliente]);
  }

  Future<void> _guardarLocal(Cliente cliente) async {
    final db = await AppDatabase.instancia;
    await db.insert(
      'clientes',
      cliente.toDb(),
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }
}
