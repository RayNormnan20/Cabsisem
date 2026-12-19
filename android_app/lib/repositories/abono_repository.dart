import 'dart:convert';
import 'dart:math' as math;

import 'package:sqflite/sqflite.dart';
import 'package:uuid/uuid.dart';

import '../core/config/app_config.dart';
import '../core/db/app_database.dart';
import '../core/network/api_client.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/concepto_abono.dart';
import '../models/concepto_caja.dart';
import '../models/outbox_item.dart';

/// Datos de entrada para registrar/editar un abono desde el telefono.
class DatosAbono {
  const DatosAbono({
    required this.idCredito,
    required this.idCliente,
    required this.idRuta,
    required this.monto,
    required this.fechaPago,
    required this.tipoConcepto,
    this.referencia,
    this.fotoLocalPath,
    this.observaciones,
    this.esDevolucion = false,
    this.segundaFecha,
    this.idYapeCliente,
    this.clienteNombre,
    this.usuarioNombre,
  });

  final int idCredito;
  final int idCliente;
  final int idRuta;
  final double monto;
  final DateTime fechaPago;
  final String tipoConcepto;
  final String? referencia;
  final String? fotoLocalPath;
  final String? observaciones;
  final bool esDevolucion;

  /// Segunda fecha ("Y-m-d") cuando se activa esa opcion, igual que el web.
  final String? segundaFecha;

  /// Cuenta Yape asociada (solo cuando el tipo es "Yape").
  final int? idYapeCliente;
  final String? clienteNombre;

  /// Nombre del usuario de la sesion: queda ya guardado en el abono para que
  /// el listado lo muestre al instante, sin esperar a que sincronice.
  final String? usuarioNombre;
}

/// Datos para registrar un concepto de caja SIN cliente ni credito.
///
/// Son los tipos que el web guarda como `ConceptoAbono` suelto ("Otros
/// egresos", "Otros ingresos", "Sueldo cobrador", "Entrega E.", etc.). No se
/// asocian a un abono ni a un credito: solo a la ruta.
class DatosConceptoCaja {
  const DatosConceptoCaja({
    required this.idRuta,
    required this.tipoConcepto,
    required this.monto,
    this.referencia,
    this.fechaConcepto,
    this.idUsuario,
    this.usuarioNombre,
  });

  final int idRuta;
  final String tipoConcepto;
  final double monto;
  final String? referencia;
  final DateTime? fechaConcepto;
  final int? idUsuario;

  /// Nombre del usuario de la sesion: se guarda en el concepto local para que
  /// el listado lo muestre al instante, sin esperar a sincronizar.
  final String? usuarioNombre;
}

/// Todo lo relacionado con abonos: descarga, lectura local y CRUD sin conexion.
class AbonoRepository {
  AbonoRepository(this._api);

  final ApiClient _api;
  static const Uuid _uuid = Uuid();

  /// Tamano de pagina que se le pide a la API de abonos (tope del backend).
  static const int _abonosPorPagina = 1000;

  /// Cada cuantas filas se cede el hilo durante el guardado del historial.
  ///
  /// El guardado de miles de abonos corre en el hilo de la interfaz; si se
  /// hace de un tiron, Android lo da por "no responde" (ANR). Ceder el hilo
  /// cada cierto numero de filas reparte ese trabajo sin cambiar el resultado.
  static const int _filasPorRespiro = 500;

  // ---------------------------------------------------------------------------
  // Descarga desde el servidor
  // ---------------------------------------------------------------------------

  /// Descarga los abonos de la ruta recorriendo todas las paginas de la API.
  ///
  /// La API entrega el historial por paginas para no agotar su memoria; aqui
  /// se recorren todas. Sin [since] se reemplaza el historico local (borrando
  /// los abonos que ya no existen en el servidor); con [since] solo se aplican
  /// los cambios.
  ///
  /// Devuelve la hora del servidor de la ultima pagina, para fijar desde ahi
  /// el siguiente pull incremental.
  Future<String?> descargarDeRuta(int idRuta, {String? since}) async {
    final primera = await _paginaAbonos(idRuta, 1, since: since);
    final abonos = <Abono>[...primera.abonos];
    final ultimaPagina = primera.ultimaPagina;
    final serverTime = primera.serverTime;

    // El historial llega paginado (tope 1000 por pagina): con ~28.000 abonos
    // son ~28 peticiones. Se piden VARIAS paginas a la vez en lugar de una
    // detras de otra: encadenar la espera de la red era lo que hacia que la
    // primera sincronizacion tardara decenas de segundos.
    const enParalelo = 5;
    for (var inicio = 2; inicio <= ultimaPagina; inicio += enParalelo) {
      final fin = math.min(inicio + enParalelo - 1, ultimaPagina);
      final pedidos = <Future<_PaginaAbonos>>[];
      for (var pagina = inicio; pagina <= fin; pagina++) {
        pedidos.add(_paginaAbonos(idRuta, pagina, since: since));
      }
      for (final resultado in await Future.wait(pedidos)) {
        abonos.addAll(resultado.abonos);
      }
    }

    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await _aplicarLote(
        txn,
        idRuta,
        abonos,
        // Sin `since` es un historico completo: se pueden borrar los abonos
        // que ya no existen en el servidor.
        idsVigentes: since == null
            ? abonos.map((e) => e.idAbono).whereType<int>().toList()
            : null,
      );
    });

    return serverTime;
  }

  /// Pide una pagina del historial de abonos de la ruta.
  Future<_PaginaAbonos> _paginaAbonos(
    int idRuta,
    int pagina, {
    String? since,
  }) async {
    final respuesta = await _api.get(
      Endpoints.abonosDeRuta(idRuta),
      query: {
        if (since != null && since.isNotEmpty) 'since': since,
        'page': pagina,
        'per_page': _abonosPorPagina,
      },
    );

    final mapa = respuesta as Map;
    final lista = mapa['data'] as List? ?? const [];
    return _PaginaAbonos(
      abonos: lista.whereType<Map>().map(Abono.desdeApi).toList(),
      serverTime: mapa['generado_en'] as String?,
      ultimaPagina: (mapa['last_page'] as num?)?.toInt() ?? 1,
    );
  }

  /// Guarda los abonos llegados por la sincronizacion y borra los que ya no
  /// existen en el servidor (por ejemplo, los eliminados desde el web).
  ///
  /// [idsVigentes] es la lista de ids que SI existen ahora mismo en la ruta
  /// (la manda el servidor en cada pull). Es lo que permite detectar ausencias
  /// tambien en un pull incremental, sin descargar el historial completo. Si
  /// viene `null` (servidor antiguo) se usa la lista recibida solo cuando el
  /// pull fue completo. Los abonos locales aun pendientes se conservan siempre.
  ///
  /// Devuelve cuantos abonos eran nuevos (no estaban antes en el telefono),
  /// para poder informar al usuario.
  Future<int> reemplazarDeRuta(
    int idRuta,
    List<Abono> abonos, {
    List<int>? idsVigentes,
  }) async {
    final db = await AppDatabase.instancia;
    var nuevos = 0;
    await db.transaction((txn) async {
      nuevos = await _aplicarLote(txn, idRuta, abonos, idsVigentes: idsVigentes);
    });
    return nuevos;
  }

  /// Aplica en un solo lote los abonos descargados del servidor.
  ///
  /// Antes se consultaba la base por CADA abono (dos `SELECT` mas un
  /// `INSERT`/`UPDATE`), lo que con miles de abonos volvia la primera
  /// sincronizacion lentisima; ademas, la busqueda por `id_abono` no tenia
  /// indice y hacia un recorrido completo de la tabla (coste cuadratico).
  /// Ahora se averigua de una vez que abonos del lote ya existen y todo se
  /// guarda con un unico `batch`.
  ///
  /// [idsVigentes] es la lista de ids que SI existen ahora en el servidor: los
  /// abonos locales que no esten en ella (y no sean pendientes) se borran. Si
  /// viene `null` no se borra nada.
  Future<int> _aplicarLote(
    DatabaseExecutor txn,
    int idRuta,
    List<Abono> abonos, {
    List<int>? idsVigentes,
  }) async {
    final existentes = await _existentesDeLote(txn, abonos);
    final estadoPorClave = existentes.$1;
    final clavePorIdAbono = existentes.$2;

    // Si hay que borrar los ausentes, sus ids se dejan en una tabla temporal
    // para no armar un `NOT IN (...)` con miles de valores (SQLite limita el
    // numero de parametros).
    if (idsVigentes != null) {
      await txn.execute(
        'CREATE TEMP TABLE IF NOT EXISTS tmp_abonos_vigentes (id INTEGER PRIMARY KEY)',
      );
      await txn.delete('tmp_abonos_vigentes');
      final temporal = txn.batch();
      var filasTemp = 0;
      for (final id in idsVigentes) {
        temporal.insert(
          'tmp_abonos_vigentes',
          {'id': id},
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
        // Cede el hilo cada cierto numero de filas: sin esto, una ruta con
        // miles de abonos mantiene ocupado el hilo de la interfaz varios
        // segundos y Android muestra "System UI isn't responding".
        if (++filasTemp % _filasPorRespiro == 0) {
          await Future<void>.delayed(Duration.zero);
        }
      }
      await temporal.commit(noResult: true);
    }

    final lote = txn.batch();
    var nuevos = 0;
    var procesadas = 0;
    for (final abono in abonos) {
      final claveExistente = estadoPorClave.containsKey(abono.clave)
          ? abono.clave
          : (abono.idAbono != null ? clavePorIdAbono[abono.idAbono] : null);

      if (claveExistente == null) {
        lote.insert(
          'abonos',
          abono.aDb(),
          conflictAlgorithm: ConflictAlgorithm.replace,
        );
        nuevos++;
      } else if (estadoPorClave[claveExistente] == EstadoSync.eliminando) {
        // Nunca resucitar un abono que el usuario elimino en el telefono.
      } else {
        lote.update(
          'abonos',
          abono.aDb(),
          where: 'clave = ?',
          whereArgs: [claveExistente],
        );
      }

      // Igual que con la tabla temporal: se reparte el trabajo para que la
      // interfaz siga respondiendo mientras se guarda el historial completo.
      if (++procesadas % _filasPorRespiro == 0) {
        await Future<void>.delayed(Duration.zero);
      }
    }

    if (idsVigentes != null) {
      lote.delete(
        'abonos',
        where: 'id_ruta = ? AND estado_sync = ? AND id_abono IS NOT NULL '
            'AND id_abono NOT IN (SELECT id FROM tmp_abonos_vigentes)',
        whereArgs: [idRuta, EstadoSync.sincronizado],
      );
    }

    await lote.commit(noResult: true);
    return nuevos;
  }

  /// Averigua, en pocas consultas, que abonos del lote ya existen en local.
  ///
  /// Devuelve (clave -> estado_sync, id_abono -> clave). Se consulta por
  /// trozos de claves e ids para respetar el limite de parametros de SQLite.
  Future<(Map<String, String>, Map<int, String>)> _existentesDeLote(
    DatabaseExecutor txn,
    List<Abono> abonos,
  ) async {
    final estadoPorClave = <String, String>{};
    final clavePorIdAbono = <int, String>{};
    if (abonos.isEmpty) return (estadoPorClave, clavePorIdAbono);

    const trozo = 400;
    final claves = abonos.map((e) => e.clave).toSet().toList();
    final ids = abonos.map((e) => e.idAbono).whereType<int>().toSet().toList();

    for (var i = 0; i < claves.length; i += trozo) {
      final parte = claves.sublist(i, math.min(i + trozo, claves.length));
      final marcas = List.filled(parte.length, '?').join(',');
      final filas = await txn.query(
        'abonos',
        columns: ['clave', 'id_abono', 'estado_sync'],
        where: 'clave IN ($marcas)',
        whereArgs: parte,
      );
      _absorberExistentes(filas, estadoPorClave, clavePorIdAbono);
    }

    for (var i = 0; i < ids.length; i += trozo) {
      final parte = ids.sublist(i, math.min(i + trozo, ids.length));
      final marcas = List.filled(parte.length, '?').join(',');
      final filas = await txn.query(
        'abonos',
        columns: ['clave', 'id_abono', 'estado_sync'],
        where: 'id_abono IN ($marcas)',
        whereArgs: parte,
      );
      _absorberExistentes(filas, estadoPorClave, clavePorIdAbono);
    }

    return (estadoPorClave, clavePorIdAbono);
  }

  void _absorberExistentes(
    List<Map<String, Object?>> filas,
    Map<String, String> estadoPorClave,
    Map<int, String> clavePorIdAbono,
  ) {
    for (final fila in filas) {
      final clave = fila['clave'] as String;
      estadoPorClave.putIfAbsent(
        clave,
        () => (fila['estado_sync'] as String?) ?? EstadoSync.sincronizado,
      );
      final idAbono = (fila['id_abono'] as num?)?.toInt();
      if (idAbono != null) clavePorIdAbono[idAbono] = clave;
    }
  }

  // ---------------------------------------------------------------------------
  // Lectura local
  // ---------------------------------------------------------------------------

  Future<List<Abono>> listar({
    required int idRuta,
    int? idCredito,
    String? texto,
  }) async {
    final db = await AppDatabase.instancia;

    final condiciones = <String>['id_ruta = ?', "estado_sync <> ?"];
    final argumentos = <Object?>[idRuta, EstadoSync.eliminando];

    if (idCredito != null) {
      condiciones.add('id_credito = ?');
      argumentos.add(idCredito);
    }

    if (texto != null && texto.trim().isNotEmpty) {
      final patron = '%${texto.trim()}%';
      condiciones.add('(cliente_nombre LIKE ? OR observaciones LIKE ?)');
      argumentos..add(patron)..add(patron);
    }

    final filas = await db.query(
      'abonos',
      where: condiciones.join(' AND '),
      whereArgs: argumentos,
      orderBy: 'datetime(fecha_pago) DESC, id_abono DESC',
    );

    return filas.map(Abono.desdeDb).toList();
  }

  Future<Abono?> porClave(String clave) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query('abonos', where: 'clave = ?', whereArgs: [clave], limit: 1);
    return filas.isEmpty ? null : Abono.desdeDb(filas.first);
  }

  Future<int> contarPendientes() async {
    final db = await AppDatabase.instancia;
    final resultado = await db.rawQuery(
      'SELECT COUNT(*) AS total FROM abonos WHERE estado_sync IN (?, ?, ?)',
      [EstadoSync.pendiente, EstadoSync.error, EstadoSync.eliminando],
    );
    // Los conceptos de caja, clientes y creditos no tienen fila en `abonos`:
    // se cuentan por su operacion en la cola para que el aviso de pendientes
    // sea exacto (los abonos ya se cuentan por su `estado_sync`).
    final otros = await db.rawQuery(
      'SELECT COUNT(*) AS total FROM outbox WHERE tipo NOT IN (?, ?, ?)',
      [OutboxItem.crear, OutboxItem.actualizar, OutboxItem.eliminar],
    );
    return ((resultado.first['total'] as num?)?.toInt() ?? 0) +
        ((otros.first['total'] as num?)?.toInt() ?? 0);
  }

  /// Monto total de abonos pendientes (no devoluciones) de un credito.
  Future<double> sumaPendientesDeCredito(int idCredito) async {
    final db = await AppDatabase.instancia;
    final resultado = await db.rawQuery(
      "SELECT COALESCE(SUM(monto_abono), 0) AS total FROM abonos "
      "WHERE id_credito = ? AND es_devolucion = 0 AND estado_sync IN (?, ?)",
      [idCredito, EstadoSync.pendiente, EstadoSync.error],
    );
    return (resultado.first['total'] as num?)?.toDouble() ?? 0;
  }

  // ---------------------------------------------------------------------------
  // CRUD sin conexion
  // ---------------------------------------------------------------------------

  /// Registra un abono en el telefono y lo deja en cola para sincronizar.
  ///
  /// El saldo anterior se calcula con la MISMA formula del web
  /// (`AbonoService::calcularSaldoAnterior`), no con el saldo guardado, para
  /// que el abono no descuadre el credito aunque el saldo local este algo
  /// desfasado.
  Future<Abono> crearOffline(DatosAbono datos) async {
    final db = await AppDatabase.instancia;
    final uuid = _uuid.v4();

    final saldoAnterior = await _saldoAnteriorWeb(datos.idCredito);
    final saldoPosterior = datos.esDevolucion
        ? saldoAnterior
        : math.max(0.0, saldoAnterior - datos.monto);

    final concepto = ConceptoAbono(
      tipoConcepto: datos.tipoConcepto,
      monto: datos.monto,
      referencia: datos.referencia,
      fotoLocalPath: datos.fotoLocalPath,
    );

    final abono = Abono(
      clave: uuid,
      clientUuid: uuid,
      idCredito: datos.idCredito,
      idCliente: datos.idCliente,
      idRuta: datos.idRuta,
      fechaPago: datos.fechaPago,
      segundaFecha: datos.segundaFecha,
      idYapeCliente: datos.idYapeCliente,
      montoAbono: datos.monto,
      saldoAnterior: saldoAnterior,
      saldoPosterior: saldoPosterior,
      observaciones: datos.observaciones,
      esDevolucion: datos.esDevolucion,
      conceptos: [concepto],
      estadoSync: EstadoSync.pendiente,
      clienteNombre: datos.clienteNombre,
      usuarioNombre: datos.usuarioNombre,
      createdAt: DateTime.now().toIso8601String(),
    );

    await db.transaction((txn) async {
      await txn.insert('abonos', abono.aDb(), conflictAlgorithm: ConflictAlgorithm.replace);
      if (!datos.esDevolucion) {
        await _actualizarSaldo(txn, datos.idCredito, saldoPosterior);
      }
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: OutboxItem.crear,
        payload: jsonEncode(_payloadCrear(abono)),
      ));
    });

    return abono;
  }

  /// Registra un concepto de caja sin cliente ni credito ("Otros egresos",
  /// sueldo, entrega...), igual que el web. No toca ningun credito: solo deja
  /// la operacion en la cola para que el servidor cree el `ConceptoAbono`.
  ///
  /// Ademas lo guarda YA en la tabla local `conceptos_caja` (con un id temporal
  /// negativo) para que aparezca al instante en "Conceptos de Abonos". Cuando
  /// el servidor lo confirma, [guardarConceptoConfirmado] reemplaza esa fila
  /// temporal por el registro real.
  Future<String> crearConceptoOffline(DatosConceptoCaja datos) async {
    final db = await AppDatabase.instancia;
    final uuid = _uuid.v4();
    final fecha = datos.fechaConcepto ?? DateTime.now();

    await db.transaction((txn) async {
      await txn.insert(
        'conceptos_caja',
        {
          // Id temporal negativo: nunca choca con los ids positivos del
          // servidor. Se sustituye al confirmarse el push.
          'id_concepto_abono': -fecha.microsecondsSinceEpoch,
          'client_uuid': uuid,
          'id_ruta': datos.idRuta,
          'id_usuario': datos.idUsuario,
          'usuario_nombre': datos.usuarioNombre,
          'tipo_concepto': datos.tipoConcepto,
          'monto': datos.monto,
          'referencia': datos.referencia,
          'fecha_concepto': fecha.toIso8601String(),
          'foto_url': null,
          'estado_sync': EstadoSync.pendiente,
        },
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
      await _encolar(txn, OutboxItem(
        clave: uuid,
        tipo: OutboxItem.concepto,
        payload: jsonEncode({
          'client_uuid': uuid,
          'id_ruta': datos.idRuta,
          'tipo_concepto': datos.tipoConcepto,
          'referencia': datos.referencia,
          'monto': datos.monto,
          'fecha_concepto': fecha.toIso8601String(),
        }),
      ));
    });

    return uuid;
  }

  /// Guarda en local el concepto de caja que el servidor acaba de confirmar,
  /// reemplazando la fila temporal creada al registrarlo sin conexion.
  Future<void> guardarConceptoConfirmado(String clave, Map data) async {
    final db = await AppDatabase.instancia;
    final concepto = ConceptoCaja.fromJson(data);
    await db.transaction((txn) async {
      await txn.delete('conceptos_caja', where: 'client_uuid = ?', whereArgs: [clave]);
      await txn.insert(
        'conceptos_caja',
        {...concepto.toDb(), 'client_uuid': clave},
        conflictAlgorithm: ConflictAlgorithm.replace,
      );
    });
  }

  /// Edita un abono. Si aun no se ha sincronizado, se reescribe la operacion
  /// de creacion en lugar de encolar una actualizacion.
  Future<Abono> actualizarOffline(Abono original, DatosAbono datos) async {
    final db = await AppDatabase.instancia;

    final saldoActual = await _saldoCredito(db, original.idCredito);

    // Misma logica que `AbonoService::actualizar`: se deshace el efecto del
    // abono original (oldImpact) y se aplica el nuevo (newImpact).
    final oldImpact = original.esDevolucion ? 0.0 : original.montoAbono;
    final newImpact = datos.esDevolucion ? 0.0 : datos.monto;
    final diff = _round2(newImpact - oldImpact);

    double saldo = saldoActual;
    if (diff > 0.0001) {
      saldo = _round2(saldo - diff);
    } else if (diff < -0.0001) {
      saldo = _round2(saldo + diff.abs());
    }

    final saldoPosterior = saldo;
    final saldoAnterior =
        datos.esDevolucion ? saldoPosterior : _round2(saldoPosterior + newImpact);

    final concepto = ConceptoAbono(
      tipoConcepto: datos.tipoConcepto,
      monto: datos.monto,
      referencia: datos.referencia,
      fotoLocalPath: datos.fotoLocalPath ?? original.primerConcepto?.fotoLocalPath,
      fotoComprobante: original.primerConcepto?.fotoComprobante,
      fotoUrl: original.primerConcepto?.fotoUrl,
    );

    final actualizado = Abono(
      clave: original.clave,
      clientUuid: original.clientUuid,
      idAbono: original.idAbono,
      idCredito: original.idCredito,
      idCliente: original.idCliente,
      idRuta: original.idRuta,
      idUsuario: original.idUsuario,
      fechaPago: datos.fechaPago,
      segundaFecha: datos.segundaFecha,
      idYapeCliente: datos.idYapeCliente,
      montoAbono: datos.monto,
      saldoAnterior: saldoAnterior,
      saldoPosterior: saldoPosterior,
      observaciones: datos.observaciones,
      esDevolucion: datos.esDevolucion,
      conceptos: [concepto],
      estadoSync: EstadoSync.pendiente,
      clienteNombre: original.clienteNombre,
      usuarioNombre: original.usuarioNombre ?? datos.usuarioNombre,
      createdAt: original.createdAt,
      updatedAt: DateTime.now().toIso8601String(),
    );

    await db.transaction((txn) async {
      await txn.update('abonos', actualizado.aDb(), where: 'clave = ?', whereArgs: [original.clave]);
      if (diff.abs() > 0.0001) {
        await _actualizarSaldo(txn, original.idCredito, saldoPosterior);
      }
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [original.clave]);

      // Si nunca llego al servidor, seguimos con una sola operacion de creacion.
      final esPrimeraVez = original.idAbono == null;
      await _encolar(txn, OutboxItem(
        clave: original.clave,
        tipo: esPrimeraVez ? OutboxItem.crear : OutboxItem.actualizar,
        payload: jsonEncode(esPrimeraVez ? _payloadCrear(actualizado) : _payloadActualizar(actualizado)),
      ));
    });

    return actualizado;
  }

  /// Elimina un abono. Si nunca se sincronizo, se descarta la operacion pendiente.
  Future<void> eliminarOffline(Abono abono) async {
    final db = await AppDatabase.instancia;

    await db.transaction((txn) async {
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [abono.clave]);

      if (abono.idAbono == null) {
        // Solo existia en el telefono: se borra y se revierte el saldo.
        await txn.delete('abonos', where: 'clave = ?', whereArgs: [abono.clave]);
        if (!abono.esDevolucion) {
          final saldo = await _saldoCredito(txn, abono.idCredito);
          await _actualizarSaldo(txn, abono.idCredito, saldo + abono.montoAbono);
        }
        return;
      }

      // Ya existe en el servidor: se marca para eliminar al sincronizar.
      await txn.update(
        'abonos',
        {'estado_sync': EstadoSync.eliminando},
        where: 'clave = ?',
        whereArgs: [abono.clave],
      );
      if (!abono.esDevolucion) {
        final saldo = await _saldoCredito(txn, abono.idCredito);
        await _actualizarSaldo(txn, abono.idCredito, saldo + abono.montoAbono);
      }
      await _encolar(txn, OutboxItem(
        clave: abono.clave,
        tipo: OutboxItem.eliminar,
        payload: jsonEncode({'id_abono': abono.idAbono}),
      ));
    });
  }

  /// Confirma en local un abono ya aceptado por el servidor.
  Future<void> confirmarSync(Abono confirmado) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.update(
        'abonos',
        confirmado.aDb(),
        where: 'clave = ?',
        whereArgs: [confirmado.clave],
      );
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [confirmado.clave]);
    });
  }

  /// Marca un abono y su operacion como fallidos (el servidor los rechazo).
  Future<void> marcarError(String clave, String mensaje) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.update(
        'abonos',
        {'estado_sync': EstadoSync.error, 'error_sync': mensaje},
        where: 'clave = ?',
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

  Future<void> eliminarTrasSync(String clave) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      await txn.delete('abonos', where: 'clave = ?', whereArgs: [clave]);
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Deshace un borrado que el servidor rechazo.
  ///
  /// Cuando el servidor no deja eliminar el abono (por ejemplo, el cliente ya
  /// tiene otro credito activo) el abono SIGUE existiendo en el servidor. En
  /// local se deja otra vez como sincronizado, se le devuelve su efecto al
  /// saldo del credito y se descarta la operacion de la cola. Asi el telefono
  /// vuelve a coincidir con el servidor en lugar de reintentar el borrado en
  /// cada sincronizacion.
  Future<void> restaurarTrasRechazoEliminacion(String clave) async {
    final db = await AppDatabase.instancia;
    await db.transaction((txn) async {
      final filas = await txn.query('abonos', where: 'clave = ?', whereArgs: [clave], limit: 1);
      if (filas.isEmpty) {
        await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
        return;
      }

      final abono = Abono.desdeDb(filas.first);
      await txn.update(
        'abonos',
        {'estado_sync': EstadoSync.sincronizado, 'error_sync': null},
        where: 'clave = ?',
        whereArgs: [clave],
      );
      if (!abono.esDevolucion) {
        final saldo = await _saldoCredito(txn, abono.idCredito);
        await _actualizarSaldo(txn, abono.idCredito, saldo - abono.montoAbono);
      }
      await txn.delete('outbox', where: 'clave = ?', whereArgs: [clave]);
    });
  }

  /// Reaplica el efecto de los abonos pendientes sobre el saldo descargado.
  Future<void> reaplicarPendientesEnSaldo(int idCredito) async {
    final pendiente = await sumaPendientesDeCredito(idCredito);
    if (pendiente == 0) return;

    final db = await AppDatabase.instancia;
    final saldo = await _saldoCredito(db, idCredito);
    await _actualizarSaldo(db, idCredito, math.max(0, saldo - pendiente));
  }

  // ---------------------------------------------------------------------------
  // Cola de salida (outbox)
  // ---------------------------------------------------------------------------

  Future<List<OutboxItem>> outboxPendientes() async {
    final db = await AppDatabase.instancia;
    final filas = await db.query('outbox', orderBy: 'id ASC');
    return filas.map(OutboxItem.fromDb).toList();
  }

  Future<int> contarOutbox() async {
    final db = await AppDatabase.instancia;
    final resultado = await db.rawQuery('SELECT COUNT(*) AS total FROM outbox');
    return (resultado.first['total'] as num?)?.toInt() ?? 0;
  }

  Future<void> eliminarOutbox(int id) async {
    final db = await AppDatabase.instancia;
    await db.delete('outbox', where: 'id = ?', whereArgs: [id]);
  }

  Future<void> marcarOutboxError(int id, String mensaje) async {
    final db = await AppDatabase.instancia;
    await db.rawUpdate(
      'UPDATE outbox SET intentos = intentos + 1, error_mensaje = ? WHERE id = ?',
      [mensaje, id],
    );
  }

  // ---------------------------------------------------------------------------
  // Auxiliares
  // ---------------------------------------------------------------------------

  Map<String, dynamic> _payloadCrear(Abono abono) => {
        'client_uuid': abono.clientUuid,
        'id_credito': abono.idCredito,
        'id_yape_cliente': abono.idYapeCliente,
        'fecha_pago': Fechas.paraApi(abono.fechaPago ?? DateTime.now()),
        'segunda_fecha': abono.segundaFecha,
        'monto_abono': abono.montoAbono,
        'observaciones': abono.observaciones,
        'es_devolucion': abono.esDevolucion,
        'conceptos': abono.conceptos.map((c) => _conceptoPayload(c)).toList(),
      };

  Map<String, dynamic> _payloadActualizar(Abono abono) => {
        'id_abono': abono.idAbono,
        'id_yape_cliente': abono.idYapeCliente,
        'fecha_pago': Fechas.paraApi(abono.fechaPago ?? DateTime.now()),
        'segunda_fecha': abono.segundaFecha,
        'monto_abono': abono.montoAbono,
        'observaciones': abono.observaciones,
        'es_devolucion': abono.esDevolucion,
        'conceptos': abono.conceptos.map((c) => _conceptoPayload(c)).toList(),
      };

  Map<String, dynamic> _conceptoPayload(ConceptoAbono concepto) => {
        'tipo_concepto': concepto.tipoConcepto,
        'monto': concepto.monto,
        'referencia': concepto.referencia,
        'foto_local_path': concepto.fotoLocalPath,
      };

  Future<void> _encolar(DatabaseExecutor txn, OutboxItem item) async {
    await txn.insert('outbox', item.toDb(), conflictAlgorithm: ConflictAlgorithm.replace);
  }

  Future<void> _actualizarSaldo(
    DatabaseExecutor txn,
    int idCredito,
    double saldo,
  ) async {
    await txn.update(
      'creditos',
      {'saldo_actual': saldo},
      where: 'id_credito = ?',
      whereArgs: [idCredito],
    );
  }

  /// Lee el saldo de un credito usando el ejecutor recibido.
  ///
  /// Se pasa el `txn` cuando se llama DENTRO de una transaccion: usar otra vez
  /// `AppDatabase.instancia` alli provocaria un deadlock (la consulta espera a
  /// que cierre la transaccion y la transaccion espera a la consulta), que
  /// ademas bloquea toda la cola de la base de datos.
  Future<double> _saldoCredito(DatabaseExecutor db, int idCredito) async {
    final filas = await db.query(
      'creditos',
      columns: ['saldo_actual'],
      where: 'id_credito = ?',
      whereArgs: [idCredito],
      limit: 1,
    );
    return (filas.first['saldo_actual'] as num?)?.toDouble() ?? 0;
  }

  /// Copia de `AbonoService::calcularSaldoAnterior()` del web.
  ///
  /// Para creditos normales recalcula el saldo a partir del capital con
  /// intereses, el descuento aplicado y todo lo abonado (sin contar
  /// devoluciones); para los adicionales usa su propio saldo.
  Future<double> _saldoAnteriorWeb(int idCredito) async {
    final db = await AppDatabase.instancia;
    final filas = await db.query(
      'creditos',
      columns: ['valor_credito', 'porcentaje_interes', 'es_adicional', 'descuento_aplicado', 'saldo_actual'],
      where: 'id_credito = ?',
      whereArgs: [idCredito],
      limit: 1,
    );
    if (filas.isEmpty) return 0;

    final row = filas.first;
    if ((row['es_adicional'] as num?)?.toInt() == 1) {
      return _round2((row['saldo_actual'] as num?)?.toDouble() ?? 0);
    }

    final valor = (row['valor_credito'] as num?)?.toDouble() ?? 0;
    final porcentaje = (row['porcentaje_interes'] as num?)?.toDouble() ?? 0;
    final descuento = (row['descuento_aplicado'] as num?)?.toDouble() ?? 0;
    final totalAbonos = await _sumaAbonosNoDevolucion(idCredito, db);

    return _round2(valor * (1 + (porcentaje / 100)) - descuento - totalAbonos);
  }

  /// Suma de abonos NO devolucion del credito (los pendientes cuentan porque
  /// tambien descontaran el saldo al subirse).
  Future<double> _sumaAbonosNoDevolucion(int idCredito, DatabaseExecutor db) async {
    final resultado = await db.rawQuery(
      "SELECT COALESCE(SUM(monto_abono), 0) AS total FROM abonos "
      "WHERE id_credito = ? AND es_devolucion = 0 AND estado_sync <> ?",
      [idCredito, EstadoSync.eliminando],
    );
    return (resultado.first['total'] as num?)?.toDouble() ?? 0;
  }

  static double _round2(double valor) => double.parse(valor.toStringAsFixed(2));
}

/// Una pagina del historial de abonos devuelta por la API.
class _PaginaAbonos {
  const _PaginaAbonos({
    required this.abonos,
    required this.serverTime,
    required this.ultimaPagina,
  });

  final List<Abono> abonos;
  final String? serverTime;
  final int ultimaPagina;
}
