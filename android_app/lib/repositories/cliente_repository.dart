import 'dart:convert';

import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../core/db/app_database.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/outbox_item.dart';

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

/// CRUD de clientes "sin conexion", igual que los abonos.
///
/// El cliente se guarda al instante en local (con un id temporal negativo la
/// primera vez) y la operacion queda en la cola. Al recuperar la senal se
/// empuja al servidor, que aplica los permisos del rol y las reglas del web
/// (por ejemplo, no se puede eliminar un cliente con creditos asignados); el
/// id real devuelto sustituye al temporal.
class ClienteRepository {
  ClienteRepository();

  static const Uuid _uuid = Uuid();

  /// Crea un cliente en la ruta indicada. Devuelve el cliente guardado en
  /// local (con id temporal hasta que sincronice).
  Future<Cliente> crear({required int idRuta, required DatosCliente datos}) async {
    final db = await AppDatabase.instancia;
    final uuid = _uuid.v4();
    final temporal = -DateTime.now().microsecondsSinceEpoch;

    final cliente = Cliente(
      idCliente: temporal,
      idRuta: idRuta,
      idTipoDocumento: datos.idTipoDocumento,
      numeroDocumento: datos.numeroDocumento,
      nombre: datos.nombre,
      apellido: datos.apellido,
      nombreCompleto: '${datos.nombre} ${datos.apellido}'.trim(),
      celular: datos.celular,
      telefono: datos.telefono,
      direccion: datos.direccion,
      direccion2: datos.direccion2,
      ciudad: datos.ciudad,
      nombreNegocio: datos.nombreNegocio,
      activo: datos.activo,
      estadoSync: EstadoSync.pendiente,
      clientUuid: uuid,
    );

    await db.transaction((txn) async {
      await txn.insert('clientes', cliente.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: OutboxItem.clienteCrear,
        payload: jsonEncode({
          ...datos.toJson(),
          'id_ruta': idRuta,
          'temp_id': temporal,
        }),
      ));
    });

    return cliente;
  }

  /// Actualiza un cliente existente (en local, para sincronizar despues).
  Future<Cliente> actualizar(int idCliente, DatosCliente datos) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'clientes',
      where: 'id_cliente = ?',
      whereArgs: [idCliente],
      limit: 1,
    );
    final existente = filas.isEmpty ? null : filas.first;
    final uuidExistente = existente?['client_uuid'] as String?;
    final clave = (uuidExistente != null && uuidExistente.isNotEmpty)
        ? uuidExistente
        : 'srv_$idCliente';

    final actualizado = Cliente(
      idCliente: idCliente,
      idRuta: (existente?['id_ruta'] as num?)?.toInt(),
      idTipoDocumento: datos.idTipoDocumento,
      numeroDocumento: datos.numeroDocumento,
      nombre: datos.nombre,
      apellido: datos.apellido,
      nombreCompleto: '${datos.nombre} ${datos.apellido}'.trim(),
      celular: datos.celular,
      telefono: datos.telefono,
      direccion: datos.direccion,
      direccion2: datos.direccion2,
      ciudad: datos.ciudad,
      nombreNegocio: datos.nombreNegocio,
      activo: datos.activo,
      foto1Url: existente?['foto1_url'] as String?,
      foto2Url: existente?['foto2_url'] as String?,
      estadoSync: EstadoSync.pendiente,
      clientUuid: clave,
    );

    await db.transaction((txn) async {
      await txn.insert('clientes', actualizado.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      // Si aun no llego al servidor, se sigue con una sola operacion de alta.
      final esPrimeraVez = idCliente < 0;
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: esPrimeraVez
            ? OutboxItem.clienteCrear
            : OutboxItem.clienteActualizar,
        payload: jsonEncode({
          ...datos.toJson(),
          'id_cliente': idCliente,
          if (esPrimeraVez) 'temp_id': idCliente,
          if (esPrimeraVez) 'id_ruta': actualizado.idRuta,
        }),
      ));
    });

    return actualizado;
  }

  /// Elimina un cliente. Si nunca se sincronizo, se descarta la operacion.
  Future<void> eliminar(int idCliente) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'clientes',
      where: 'id_cliente = ?',
      whereArgs: [idCliente],
      limit: 1,
    );
    final uuidExistente = filas.isEmpty ? null : filas.first['client_uuid'] as String?;
    final clave = (uuidExistente != null && uuidExistente.isNotEmpty)
        ? uuidExistente
        : 'srv_$idCliente';

    await db.transaction((txn) async {
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);

      if (idCliente < 0) {
        // Solo existia en el telefono: se borra sin tocar el servidor.
        await txn.delete('clientes', where: 'id_cliente = ?', whereArgs: [idCliente]);
        return;
      }

      // Ya existe en el servidor: se marca para eliminar al sincronizar.
      await txn.update(
        'clientes',
        {'estado_sync': EstadoSync.eliminando, 'client_uuid': clave},
        where: 'id_cliente = ?',
        whereArgs: [idCliente],
      );
      await _encolar(txn, OutboxItem(
        clave: clave,
        tipo: OutboxItem.clienteEliminar,
        payload: jsonEncode({'id_cliente': idCliente}),
      ));
    });
  }

  /// Confirma en local el cliente ya aceptado por el servidor.
  ///
  /// [tempId] es el id temporal del alta: los creditos creados sin conexion
  /// que apuntaban a ese id se reapuntan al id real.
  Future<void> guardarConfirmado(
    String clave,
    Map data, {
    int? tempId,
  }) async {
    final cliente = Cliente.fromJson(data);
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      if (tempId != null && tempId < 0) {
        await txn.update(
          'creditos',
          {'id_cliente': cliente.idCliente},
          where: 'id_cliente = ?',
          whereArgs: [tempId],
        );
      }
      await txn.delete('clientes', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.insert(
        'clientes',
        {
          ...cliente.toDb(),
          'client_uuid': clave,
          'estado_sync': EstadoSync.sincronizado,
        },
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Quita de local el cliente ya eliminado en el servidor.
  Future<void> eliminarTrasSync(String clave) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.delete('clientes', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Marca el cliente y su operacion como fallidos (el servidor los rechazo).
  Future<void> marcarError(String clave, String mensaje) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.update(
        'clientes',
        {'estado_sync': EstadoSync.error},
        where: 'client_uuid = ?',
        whereArgs: [clave],
      );
      await txn.update(
        'outbox',
        {'intentos': 1, 'error_mensaje': mensaje},
        where: 'clave = ?',
        whereArgs: [clave],
      );
    });
  }

  Future<void> _encolar(DatabaseExecutor txn, OutboxItem item) async {
    await txn.insert('outbox', item.toDb(),
        conflictAlgorithm: ConflictAlgorithm.replace);
  }
}
