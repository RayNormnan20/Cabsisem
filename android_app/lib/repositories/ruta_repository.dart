import 'package:sqflite/sqflite.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../models/credito_vencido.dart';
import '../models/ruta.dart';
import '../models/yape_cliente.dart';

/// Rutas, clientes y creditos: descarga desde la API y consulta local.
class RutaRepository {
  RutaRepository(this._api);

  final ApiClient _api;

  /// Descarga las rutas asignadas al usuario.
  Future<List<Ruta>> descargarRutas() async {
    final respuesta = await _api.get(Endpoints.rutas);
    final lista = (respuesta as Map)['data'] as List;

    final rutas = lista.whereType<Map>().map((e) => Ruta.fromJson(e)).toList();
    await guardarRutas(rutas);
    return rutas;
  }

  /// Guarda localmente las rutas recibidas (login o descarga).
  Future<void> guardarRutas(List<Ruta> rutas) async {
    final db = await AppDatabase.instancia;
    final lote = db.batch();
    for (final ruta in rutas) {
      lote.insert('rutas', ruta.toDb(), conflictAlgorithm: ConflictAlgorithm.replace);
    }
    await lote.commit(noResult: true);
  }

  /// Aplica los creditos llegados por la sincronizacion incremental.
  /// Devuelve los ids afectados para recalcular su saldo con los pendientes.
  Future<List<int>> guardarDesdePull(List<dynamic> creditosJson) async {
    final db = await AppDatabase.instancia;
    // Registros con cambios locales sin sincronizar (creados/editados sin
    // conexion): no se pisan con la version del servidor hasta que se empujen.
    final creditosPendientes = await _idsPendientes(db, 'creditos', 'id_credito');
    final clientesPendientes = await _idsPendientes(db, 'clientes', 'id_cliente');

    final afectados = <int>[];
    final lote = db.batch();

    for (final item in creditosJson.whereType<Map>()) {
      final credito = _creditoSeguro(item);
      if (credito == null) continue;
      final clienteJson = item['cliente'];
      if (clienteJson is Map) {
        final cliente = _clienteSeguro(clienteJson);
        if (cliente != null && !clientesPendientes.contains(cliente.idCliente)) {
          lote.insert(
            'clientes',
            // La ruta la manda el credito: asi el cliente nunca se guarda sin
            // `id_ruta` (que lo dejaba invisible al filtrar por ruta).
            {...cliente.toDb(), 'id_ruta': credito.idRuta},
            conflictAlgorithm: ConflictAlgorithm.replace,
          );
        }
      }
      if (creditosPendientes.contains(credito.idCredito)) continue;
      lote.insert(
        'creditos',
        credito.toDb(),
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
      afectados.add(credito.idCredito);
    }

    await lote.commit(noResult: true);
    return afectados;
  }

  /// Borra los creditos de la ruta que el servidor ya no tiene (eliminados
  /// desde el web). [vigentes] son los ids que SI existen alla; se conservan
  /// los creditos con cambios locales sin sincronizar (pendientes o con error)
  /// para no perder lo registrado sin conexion. Devuelve cuantos se borraron.
  Future<int> podarCreditosNoVigentes(int idRuta, List<int> vigentes) async {
    final db = await AppDatabase.instancia;
    var borrados = 0;
    await db.transaction((txn) async {
      borrados = await _podarNoVigentes(
        txn,
        tabla: 'creditos',
        columnaId: 'id_credito',
        tablaTemporal: 'tmp_creditos_vigentes',
        idRuta: idRuta,
        vigentes: vigentes,
      );
    });
    return borrados;
  }

  /// Descarga los creditos activos de la ruta junto con sus clientes.
  ///
  /// Es la "descarga previa" que permite registrar abonos sin conexion.
  ///
  /// Importante: aqui NO se borran los clientes de la ruta. El endpoint de
  /// creditos solo devuelve los que tienen saldo activo, asi que borrar la
  /// tabla de clientes dejaba la lista reducida a esos pocos. Los clientes que
  /// vienen embebidos en cada credito solo se insertan/actualizan (replace),
  /// y la lista completa se baja aparte con [descargarClientes].
  ///
  /// Sin [since] se reemplaza el listado completo de la ruta (los creditos que
  /// ya no vengan dejaron de existir). Con [since] solo se aplican los cambios
  /// y los eliminados se podan con la lista `vigentes` del servidor. Devuelve
  /// la hora del servidor, para fijar desde ahi el siguiente pull incremental.
  Future<String?> descargarCreditos(int idRuta, {String? since}) async {
    final respuesta = await _api.get(
      Endpoints.creditosDeRuta(idRuta),
      query: {if (since != null && since.isNotEmpty) 'since': since},
    );

    final mapa = respuesta as Map;
    final lista = mapa['data'] as List? ?? const [];
    final serverTime = mapa['generado_en'] as String?;
    final vigentes = _ids(mapa['vigentes']);

    final db = await AppDatabase.instancia;
    // Los creditos con cambios locales sin sincronizar se conservan: no se
    // borran ni se pisan hasta que se empujen al servidor.
    final pendientes = await _idsPendientes(db, 'creditos', 'id_credito');

    await db.transaction((txn) async {
      final lote = txn.batch();
      // Descarga completa: se puede vaciar el listado de la ruta. En el pull
      // incremental NO se borra aqui; los ausentes se podan con `vigentes`.
      if (since == null) {
        lote.delete(
          'creditos',
          where: 'id_ruta = ? AND estado_sync = ?',
          whereArgs: [idRuta, EstadoSync.sincronizado],
        );
      }

      for (final item in lista.whereType<Map>()) {
        final credito = _creditoSeguro(item);
        if (credito == null) continue;
        final clienteJson = item['cliente'];
        if (clienteJson is Map) {
          final cliente = _clienteSeguro(clienteJson);
          if (cliente != null) {
            lote.insert(
              'clientes',
              // La ruta la manda quien descarga: asi el cliente nunca se guarda
              // sin `id_ruta` (que lo dejaba invisible al filtrar por ruta).
              {...cliente.toDb(), 'id_ruta': idRuta},
              conflictAlgorithm: ConflictAlgorithm.replace,
            );
          }
        }
        if (pendientes.contains(credito.idCredito)) continue;
        lote.insert(
          'creditos',
          credito.toDb(),
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }

      await lote.commit(noResult: true);

      if (vigentes != null) {
        await _podarNoVigentes(
          txn,
          tabla: 'creditos',
          columnaId: 'id_credito',
          tablaTemporal: 'tmp_creditos_vigentes',
          idRuta: idRuta,
          vigentes: vigentes,
        );
      }
    });

    return serverTime;
  }

  /// Descarga todos los clientes de la ruta (seccion Clientes).
  ///
  /// Es la unica operacion que reemplaza la lista completa. Se parsea cada
  /// cliente por separado para que un registro invalido no aborte el lote y
  /// deje la lista a medias (que era lo que provocaba que solo se viera uno).
  ///
  /// Con [since] solo se aplican los cambios y los eliminados se podan con la
  /// lista `vigentes` del servidor (sin volver a bajar el listado completo).
  /// Devuelve la hora del servidor, para el siguiente pull incremental.
  Future<String?> descargarClientes(int idRuta, {String? since}) async {
    final respuesta = await _api.get(
      Endpoints.clientesDeRuta(idRuta),
      query: {if (since != null && since.isNotEmpty) 'since': since},
    );

    final mapa = respuesta as Map;
    final lista = mapa['data'] as List? ?? const [];
    final serverTime = mapa['generado_en'] as String?;
    final vigentes = _ids(mapa['vigentes']);

    final clientes = <Cliente>[];
    for (final item in lista.whereType<Map>()) {
      final cliente = _clienteSeguro(item);
      if (cliente != null) clientes.add(cliente);
    }

    final db = await AppDatabase.instancia;
    // Los clientes con cambios locales sin sincronizar se conservan: no se
    // borran ni se pisan hasta que se empujen al servidor.
    final pendientes = await _idsPendientes(db, 'clientes', 'id_cliente');
    await db.transaction((txn) async {
      final lote = txn.batch();
      if (since == null) {
        // Si el servidor no devolvio ningun cliente valido se conserva lo que
        // ya hay: es preferible una lista algo desactualizada a una vacia por
        // un fallo puntual de la respuesta.
        if (clientes.isEmpty) return;
        // Se reemplaza la lista de la ruta y se limpian ademas los registros
        // huerfanos (sin `id_ruta`), que quedaban invisibles en el listado.
        // Los que tienen cambios pendientes se respetan.
        lote.delete(
          'clientes',
          where: '(id_ruta = ? OR id_ruta IS NULL) AND estado_sync = ?',
          whereArgs: [idRuta, EstadoSync.sincronizado],
        );
      }
      for (final cliente in clientes) {
        if (pendientes.contains(cliente.idCliente)) continue;
        lote.insert(
          'clientes',
          // La ruta la manda la descarga, no el cliente: asi ningun registro
          // queda sin `id_ruta` (que lo hacia desaparecer del listado).
          {...cliente.toDb(), 'id_ruta': idRuta},
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }
      await lote.commit(noResult: true);

      // Poda de los eliminados desde el web. En el pull incremental `clientes`
      // puede venir vacio (sin cambios) y aun asi hay que podar: los borrados
      // no llegan en la lista, solo en `vigentes`.
      if (vigentes != null) {
        await _podarNoVigentes(
          txn,
          tabla: 'clientes',
          columnaId: 'id_cliente',
          tablaTemporal: 'tmp_clientes_vigentes',
          idRuta: idRuta,
          vigentes: vigentes,
        );
      }
    });

    return serverTime;
  }

  /// Descarga los "yapes del día" de la ruta (seccion Movimientos).
  ///
  /// El servidor los entrega por cliente de la ruta; se guardan con su ruta
  /// para poder consultarlos sin conexion. Con [since] solo se aplican los
  /// cambios y los eliminados se podan con la lista `vigentes`. Devuelve la
  /// hora del servidor, para el siguiente pull incremental.
  Future<String?> descargarYapes(int idRuta, {String? since}) async {
    final respuesta = await _api.get(
      Endpoints.yapesDeRuta(idRuta),
      query: {if (since != null && since.isNotEmpty) 'since': since},
    );

    final mapa = respuesta as Map;
    final lista = mapa['data'] as List? ?? const [];
    final serverTime = mapa['generado_en'] as String?;
    final vigentes = _ids(mapa['vigentes']);

    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      final lote = txn.batch();
      // Descarga completa: se vacia el listado de la ruta. En el pull
      // incremental NO se borra aqui; los ausentes se podan con `vigentes`.
      if (since == null) {
        lote.delete('yape_clientes', where: 'id_ruta = ?', whereArgs: [idRuta]);
      }

      for (final item in lista.whereType<Map>()) {
        final yape = YapeCliente.fromJson(item);
        lote.insert(
          'yape_clientes',
          {...yape.toDb(), 'id_ruta': idRuta},
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
      }

      await lote.commit(noResult: true);

      if (vigentes != null) {
        // Los yapes no se editan sin conexion: no tienen `estado_sync`.
        await _podarNoVigentes(
          txn,
          tabla: 'yape_clientes',
          columnaId: 'id',
          tablaTemporal: 'tmp_yapes_vigentes',
          idRuta: idRuta,
          vigentes: vigentes,
          conEstadoSync: false,
        );
      }
    });

    return serverTime;
  }

  Future<List<YapeCliente>> yapesDeRuta(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'yape_clientes',
      where: 'id_ruta = ?',
      whereArgs: [idRuta],
      orderBy: 'created_at DESC',
    );
    return filas.map(YapeCliente.fromDb).toList();
  }

  Future<List<Ruta>> rutasLocales() async {
    final db = await AppDatabase.instancia;
    final filas = await db.query('rutas', orderBy: 'nombre');
    return filas.map(Ruta.fromDb).toList();
  }

  Future<Ruta?> rutaLocal(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query('rutas', where: 'id_ruta = ?', whereArgs: [idRuta], limit: 1);
    return filas.isEmpty ? null : Ruta.fromDb(filas.first);
  }

  Future<List<Credito>> creditosDeRuta(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'creditos',
      where: 'id_ruta = ?',
      whereArgs: [idRuta],
      orderBy: 'cliente_nombre COLLATE NOCASE',
    );
    return filas.map(Credito.fromDb).toList();
  }

  /// Créditos vencidos de la ruta (pantalla "Créditos vencidos").
  ///
  /// Replica la consulta del web sobre `vista_planillas_recaudador`: solo
  /// créditos con saldo pendiente y fecha de vencimiento ya pasada, con los
  /// días de atraso, el total abonado y los días transcurridos calculados
  /// igual que la web.
  Future<List<CreditoVencido>> creditosVencidosDeRuta(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.rawQuery(
      '''
      SELECT
        c.id_credito,
        c.id_cliente,
        COALESCE(NULLIF(c.cliente_nombre, ''), 'Cliente #' || c.id_credito) AS cliente_nombre,
        COALESCE(NULLIF(cl.celular, ''), cl.telefono, '') AS telefono,
        c.valor_credito,
        c.saldo_actual,
        c.porcentaje_interes,
        c.fecha_credito,
        c.fecha_vencimiento,
        c.usuario_creador,
        COALESCE((
          SELECT SUM(a.monto_abono)
          FROM abonos a
          WHERE a.id_credito = c.id_credito AND a.estado_sync <> ?
        ), 0) AS total_abonos
      FROM creditos c
      LEFT JOIN clientes cl ON cl.id_cliente = c.id_cliente
      WHERE c.id_ruta = ?
        AND c.saldo_actual > 0
        AND c.fecha_vencimiento IS NOT NULL
        AND date(c.fecha_vencimiento) < date('now', 'localtime')
      ''',
      [EstadoSync.eliminando, idRuta],
    );

    final hoy = _soloDia(DateTime.now());
    final vencidos = filas.map((fila) {
      final vencimiento = _fecha(fila['fecha_vencimiento']);
      final fechaCredito = _fecha(fila['fecha_credito']);
      final nombre = (fila['cliente_nombre'] as String?)?.trim() ?? '';
      return CreditoVencido(
        idCredito: (fila['id_credito'] as num).toInt(),
        idCliente: (fila['id_cliente'] as num?)?.toInt() ?? 0,
        clienteNombre: nombre.isEmpty ? 'Cliente #${fila['id_credito']}' : nombre,
        telefono: _textoONulo(fila['telefono']),
        diasAtraso: vencimiento == null ? 0 : hoy.difference(_soloDia(vencimiento)).inDays,
        valorCredito: (fila['valor_credito'] as num?)?.toDouble() ?? 0,
        totalAbonos: (fila['total_abonos'] as num?)?.toDouble() ?? 0,
        saldoActual: (fila['saldo_actual'] as num?)?.toDouble() ?? 0,
        porcentajeInteres: (fila['porcentaje_interes'] as num?)?.toDouble() ?? 0,
        diasTranscurridos: fechaCredito == null ? 0 : hoy.difference(_soloDia(fechaCredito)).inDays,
        usuarioCreador: _textoONulo(fila['usuario_creador']),
        fechaCredito: fila['fecha_credito'] as String?,
      );
    }).where((e) => e.diasAtraso >= 1).toList();

    // Mismo orden que la web: más días de atraso primero y, a igualdad, por
    // nombre de cliente.
    vencidos.sort((a, b) {
      final porDias = b.diasAtraso.compareTo(a.diasAtraso);
      if (porDias != 0) return porDias;
      return a.clienteNombre.toLowerCase().compareTo(b.clienteNombre.toLowerCase());
    });
    return vencidos;
  }

  static String? _textoONulo(Object? valor) {
    final texto = valor?.toString().trim();
    return (texto == null || texto.isEmpty) ? null : texto;
  }

  static DateTime? _fecha(Object? valor) {
    final texto = valor?.toString();
    if (texto == null || texto.isEmpty) return null;
    return DateTime.tryParse(texto.split(' ').first) ?? DateTime.tryParse(texto);
  }

  static DateTime _soloDia(DateTime fecha) =>
      DateTime(fecha.year, fecha.month, fecha.day);

  /// Ids de los registros locales con cambios que aun no se sincronizaron
  /// (creados, editados o eliminados sin conexion). La descarga no debe
  /// borrarlos ni pisarlos antes de que se empujen al servidor.
  static Future<Set<int>> _idsPendientes(
    DatabaseExecutor db,
    String tabla,
    String columna,
  ) async {
    final filas = await db.query(
      tabla,
      columns: [columna],
      where: 'estado_sync <> ?',
      whereArgs: [EstadoSync.sincronizado],
    );
    return filas.map((fila) => (fila[columna] as num).toInt()).toSet();
  }

  /// Borra de [tabla] los registros de la ruta que ya no existen en el
  /// servidor, segun la lista [vigentes] de ids que SI existen alla.
  ///
  /// Los ids vigentes se guardan en una tabla temporal para no armar un
  /// `NOT IN (...)` con muchos valores (SQLite limita los parametros). Los
  /// registros con cambios locales sin sincronizar se conservan (salvo en las
  /// tablas que no se editan sin conexion, como los yapes).
  static Future<int> _podarNoVigentes(
    DatabaseExecutor txn, {
    required String tabla,
    required String columnaId,
    required String tablaTemporal,
    required int idRuta,
    required List<int> vigentes,
    bool conEstadoSync = true,
  }) async {
    await txn.execute(
      'CREATE TEMP TABLE IF NOT EXISTS $tablaTemporal (id INTEGER PRIMARY KEY)',
    );
    await txn.delete(tablaTemporal);
    final temporal = txn.batch();
    for (final id in vigentes) {
      temporal.insert(
        tablaTemporal,
        {'id': id},
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
    }
    await temporal.commit(noResult: true);

    final where = conEstadoSync
        ? 'id_ruta = ? AND estado_sync = ? '
            'AND $columnaId NOT IN (SELECT id FROM $tablaTemporal)'
        : 'id_ruta = ? AND $columnaId NOT IN (SELECT id FROM $tablaTemporal)';
    final args = conEstadoSync ? [idRuta, EstadoSync.sincronizado] : [idRuta];

    return txn.delete(tabla, where: where, whereArgs: args);
  }

  /// Lee una lista de ids (`vigentes`) de la respuesta del servidor.
  ///
  /// Devuelve `null` si no viene (servidor antiguo): en ese caso NO se poda
  /// nada. Una lista vacia es valida y significa que no queda ningun registro.
  static List<int>? _ids(Object? valor) {
    if (valor is! List) return null;
    return valor.whereType<num>().map((item) => item.toInt()).toList();
  }

  /// Parsea un cliente sin dejar que un registro invalido corte la descarga.
  static Cliente? _clienteSeguro(Map<dynamic, dynamic> json) {
    try {
      return Cliente.fromJson(json);
    } catch (_) {
      return null;
    }
  }

  /// Parsea un credito sin dejar que un registro invalido corte la descarga.
  static Credito? _creditoSeguro(Map<dynamic, dynamic> json) {
    try {
      return Credito.fromJson(json);
    } catch (_) {
      return null;
    }
  }

  Future<Credito?> creditoPorId(int idCredito) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'creditos',
      where: 'id_credito = ?',
      whereArgs: [idCredito],
      limit: 1,
    );
    return filas.isEmpty ? null : Credito.fromDb(filas.first);
  }

  Future<Cliente?> clientePorId(int idCliente) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'clientes',
      where: 'id_cliente = ?',
      whereArgs: [idCliente],
      limit: 1,
    );
    return filas.isEmpty ? null : Cliente.fromDb(filas.first);
  }

  /// Clientes de la ruta guardados localmente (seccion Clientes).
  Future<List<Cliente>> clientesDeRuta(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'clientes',
      where: 'id_ruta = ?',
      whereArgs: [idRuta],
      orderBy: 'nombre COLLATE NOCASE, apellido COLLATE NOCASE',
    );
    return filas.map(Cliente.fromDb).toList();
  }

  /// Estado del credito activo (saldo y atrasadas) de cada cliente de la ruta.
  ///
  /// Replica el resumen del formulario de abonos del web: las atrasadas son
  /// min(cuotas pendientes, dias desde la fecha de proximo pago). Solo se
  /// consideran los creditos con saldo pendiente (saldo_actual > 0).
  Future<Map<int, CreditoActivoCliente>> creditosActivosPorCliente(int idRuta) async {
    final db = await AppDatabase.instancia;
    final filas = await db.rawQuery(
      '''
      SELECT
        c.id_cliente,
        c.id_credito,
        c.saldo_actual,
        c.numero_cuotas,
        c.fecha_proximo_pago,
        COALESCE((
          SELECT COUNT(*)
          FROM abonos a
          WHERE a.id_credito = c.id_credito
            AND a.es_devolucion = 0
            AND a.estado_sync <> ?
        ), 0) AS pagadas
      FROM creditos c
      WHERE c.id_ruta = ? AND c.saldo_actual > 0
      ORDER BY c.id_credito ASC
      ''',
      [EstadoSync.eliminando, idRuta],
    );

    final hoy = _soloDia(DateTime.now());
    final resultado = <int, CreditoActivoCliente>{};

    for (final fila in filas) {
      final idCliente = (fila['id_cliente'] as num?)?.toInt();
      if (idCliente == null) continue;

      final cuotas = (fila['numero_cuotas'] as num?)?.toInt() ?? 0;
      final pagadas = (fila['pagadas'] as num?)?.toInt() ?? 0;
      final pendientes = cuotas - pagadas;
      final tope = pendientes < 0 ? 0 : pendientes;

      var atrasadas = 0;
      final proximo = _fecha(fila['fecha_proximo_pago']);
      if (proximo != null && _soloDia(proximo).isBefore(hoy)) {
        final dias = hoy.difference(_soloDia(proximo)).inDays;
        atrasadas = dias < tope ? dias : tope;
      }

      // Si el cliente tuviera mas de un credito activo se conserva el mas
      // reciente (la consulta va ordenada por id ascendente).
      resultado[idCliente] = CreditoActivoCliente(
        idCredito: (fila['id_credito'] as num).toInt(),
        saldo: (fila['saldo_actual'] as num?)?.toDouble() ?? 0,
        atrasadas: atrasadas,
      );
    }

    return resultado;
  }

  /// Actualiza el saldo local de un credito (lo usan los abonos offline).
  Future<void> guardarSaldo(DatabaseExecutor db, int idCredito, double saldo) async {
    await db.update(
      'creditos',
      {'saldo_actual': saldo},
      where: 'id_credito = ?',
      whereArgs: [idCredito],
    );
  }

  /// Guarda localmente el flag de segundo recorrido de un credito.
  Future<void> actualizarSegundoRecorridoLocal(int idCredito, bool valor) async {
    final db = await AppDatabase.instancia;
    await db.update(
      'creditos',
      {'segundo_recorrido': valor ? 1 : 0},
      where: 'id_credito = ?',
      whereArgs: [idCredito],
    );
  }
}
