import 'dart:io';

import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

/// Base de datos local (SQLite).
///
/// Es la fuente de verdad mientras el dispositivo trabaja sin senal: la app
/// lee y escribe aqui, y luego [SyncService] reconcilia con el servidor.
///
/// Hay UNA base por usuario (`cabsisem_<id>.db`). Asi, al cambiar de usuario
/// en el mismo celular no se borra nada: cada uno conserva sus datos y solo
/// descarga los suyos la primera vez; las siguientes entra al instante.
class AppDatabase {
  AppDatabase._();

  static const int _version = 15;

  /// Bases abiertas por usuario activo (se reutilizan entre cambios).
  static final Map<int, Database> _bases = {};

  /// Usuario cuyos datos se estan leyendo/escribiendo ahora mismo.
  static int _usuarioActivo = 0;

  static String _nombre(int usuarioId) => 'cabsisem_$usuarioId.db';

  /// Fija el usuario activo y abre (o crea) su base local.
  ///
  /// No borra nada: cada usuario conserva lo ya descargado. Si existe la base
  /// unica de versiones anteriores se reutiliza para no perder los datos.
  static Future<void> abrirPara(int usuarioId) async {
    _usuarioActivo = usuarioId;
    await _reutilizarBaseAntigua(usuarioId);
    await instancia;
  }

  /// Renombra la base unica de versiones anteriores a la del usuario que la
  /// estaba usando, para conservar lo ya descargado al actualizar la app.
  static Future<void> _reutilizarBaseAntigua(int usuarioId) async {
    if (usuarioId <= 0) return;
    final dir = await getDatabasesPath();
    final destino = File(p.join(dir, _nombre(usuarioId)));
    if (await destino.exists()) return;
    final antigua = File(p.join(dir, 'cabsisem.db'));
    if (!await antigua.exists()) return;
    await antigua.rename(destino.path);
    for (final sufijo in const ['-journal', '-wal', '-shm']) {
      final archivo = File(p.join(dir, 'cabsisem.db$sufijo'));
      if (await archivo.exists()) {
        await archivo.rename('${destino.path}$sufijo');
      }
    }
  }

  static Future<Database> get instancia async {
    final usuarioId = _usuarioActivo;
    final abierta = _bases[usuarioId];
    if (abierta != null) return abierta;
    final ruta = p.join(await getDatabasesPath(), _nombre(usuarioId));
    final db = await openDatabase(
      ruta,
      version: _version,
      onCreate: _crearEsquema,
      onUpgrade: _migrar,
    );
    _bases[usuarioId] = db;
    return db;
  }

  static Future<void> _migrar(Database db, int anterior, int nueva) async {
    // v2: estado y fotos del cliente (seccion Clientes de la app).
    if (anterior < 2) {
      await db.execute('ALTER TABLE clientes ADD COLUMN activo INTEGER NOT NULL DEFAULT 1');
      await db.execute('ALTER TABLE clientes ADD COLUMN foto1_url TEXT');
      await db.execute('ALTER TABLE clientes ADD COLUMN foto2_url TEXT');
    }

    // v3: replica de la logica de saldos del web. El credito necesita el
    // descuento aplicado (para calcular el saldo anterior) y el abono guarda
    // su segunda fecha y la cuenta Yape asociada.
    if (anterior < 3) {
      await db.execute('ALTER TABLE creditos ADD COLUMN descuento_aplicado REAL NOT NULL DEFAULT 0');
      await db.execute('ALTER TABLE abonos ADD COLUMN segunda_fecha TEXT');
      await db.execute('ALTER TABLE abonos ADD COLUMN id_yape_cliente INTEGER');
    }

    // v4: datos extra del credito que muestra el resumen movil del web
    // (Tipo "N días", Usuario creador y Entrega).
    if (anterior < 4) {
      await db.execute('ALTER TABLE creditos ADD COLUMN dias_plazo INTEGER');
      await db.execute('ALTER TABLE creditos ADD COLUMN usuario_creador TEXT');
      await db.execute('ALTER TABLE creditos ADD COLUMN entrega TEXT');
    }

    // v5: "Yapes del día" (seccion Movimientos).
    if (anterior < 5) {
      await db.execute('''
        CREATE TABLE yape_clientes (
          id INTEGER PRIMARY KEY,
          id_cliente INTEGER,
          id_credito INTEGER,
          id_ruta INTEGER,
          cliente_nombre TEXT,
          nombre TEXT,
          cobrador TEXT,
          valor REAL NOT NULL DEFAULT 0,
          monto REAL NOT NULL DEFAULT 0,
          entregar REAL NOT NULL DEFAULT 0,
          created_at TEXT
        )
      ''');
      await db.execute('CREATE INDEX idx_yapes_ruta ON yape_clientes (id_ruta)');
    }

    // v6: textos que el web muestra en el listado de abonos: el nombre de la
    // forma de pago del credito y el nombre del usuario que registro el abono.
    if (anterior < 6) {
      await db.execute('ALTER TABLE creditos ADD COLUMN forma_pago_nombre TEXT');
      await db.execute('ALTER TABLE abonos ADD COLUMN usuario_nombre TEXT');
    }

    // v7: datos que faltaban del cliente para replicar el formulario del web
    // (tipo de documento, segunda direccion y ciudad).
    if (anterior < 7) {
      await db.execute('ALTER TABLE clientes ADD COLUMN id_tipo_documento INTEGER');
      await db.execute('ALTER TABLE clientes ADD COLUMN direccion2 TEXT');
      await db.execute('ALTER TABLE clientes ADD COLUMN ciudad TEXT');
    }

    // v8: "Conceptos de Abonos" (conceptos de caja sin cliente ni credito:
    // "Otros egresos", "Sueldo cobrador", "Entrega E.", etc.) para poder
    // listarlos, editarlos y eliminarlos desde el telefono.
    if (anterior < 8) {
      await db.execute('''
        CREATE TABLE conceptos_caja (
          id_concepto_abono INTEGER PRIMARY KEY,
          id_ruta INTEGER,
          id_usuario INTEGER,
          usuario_nombre TEXT,
          tipo_concepto TEXT,
          monto REAL NOT NULL DEFAULT 0,
          referencia TEXT,
          fecha_concepto TEXT,
          foto_url TEXT
        )
      ''');
      await db.execute('CREATE INDEX idx_conceptos_caja_ruta ON conceptos_caja (id_ruta)');
    }

    // v9: indice por `id_abono`. La descarga compara los abonos del servidor
    // contra los locales por `id_abono`; sin indice cada busqueda recorria toda
    // la tabla y hacia muy lenta la primera sincronizacion.
    if (anterior < 9) {
      await db.execute(
        'CREATE INDEX IF NOT EXISTS idx_abonos_id_abono ON abonos (id_abono)',
      );
    }

    // v10: `client_uuid` en "Conceptos de Abonos". Los conceptos de caja creados
    // sin senal se guardan al instante en local con un id temporal; al
    // confirmarse el push se reemplazan por el id real del servidor usando este
    // uuid. Sin esta columna el concepto recien creado no aparecia en el
    // listado hasta volver a descargar la ruta entera.
    if (anterior < 10) {
      await db.execute('ALTER TABLE conceptos_caja ADD COLUMN client_uuid TEXT');
    }

    // v11: configuracion de credito de la ruta (si el interes es editable y el
    // % por defecto de la oficina). Se usa en el formulario de crear credito.
    if (anterior < 11) {
      await db.execute('ALTER TABLE rutas ADD COLUMN editar_interes_credito INTEGER NOT NULL DEFAULT 0');
      await db.execute('ALTER TABLE rutas ADD COLUMN porcentaje_interes_default REAL');
    }

    // v12: si el credito tiene comprobantes (fotos). El boton "Ver Comprobantes"
    // del listado solo se muestra cuando es true, igual que el web.
    if (anterior < 12) {
      await db.execute('ALTER TABLE creditos ADD COLUMN tiene_comprobantes INTEGER');
    }

    // v13: clientes y creditos pasan a trabajar "sin conexion" como los abonos.
    // `estado_sync` marca los registros creados/editados/eliminados en el
    // telefono que aun no se han sincronizado, y `client_uuid` es su identidad
    // local para reemplazar el id temporal por el id real al confirmar el push.
    if (anterior < 13) {
      await db.execute("ALTER TABLE clientes ADD COLUMN estado_sync TEXT NOT NULL DEFAULT 'sincronizado'");
      await db.execute('ALTER TABLE clientes ADD COLUMN client_uuid TEXT');
      await db.execute("ALTER TABLE creditos ADD COLUMN estado_sync TEXT NOT NULL DEFAULT 'sincronizado'");
      await db.execute('ALTER TABLE creditos ADD COLUMN client_uuid TEXT');
      await db.execute('CREATE INDEX IF NOT EXISTS idx_clientes_uuid ON clientes (client_uuid)');
      await db.execute('CREATE INDEX IF NOT EXISTS idx_creditos_uuid ON creditos (client_uuid)');
    }

    // v14: los "Conceptos de Abonos" (conceptos de caja) tambien trabajan sin
    // conexion como los abonos, clientes y creditos. `estado_sync` marca los
    // conceptos creados/editados/eliminados en el telefono que aun no se han
    // sincronizado, para no perder el cambio ni resucitar los eliminados.
    if (anterior < 14) {
      await db.execute(
        "ALTER TABLE conceptos_caja ADD COLUMN estado_sync TEXT NOT NULL DEFAULT 'sincronizado'",
      );
    }

    // v15: "Comprobantes de Abonos". Cada vez que se registra un abono en
    // Efectivo se puede generar un comprobante (imagen o PDF) y compartirlo por
    // WhatsApp. Aqui se guarda ese comprobante (con su archivo local) y si se
    // llego a enviar o no, para poder subirlo y listarlo despues desde el web.
    if (anterior < 15) {
      await db.execute('''
        CREATE TABLE comprobantes_abono (
          client_uuid TEXT PRIMARY KEY,
          id_comprobante_abono INTEGER,
          id_abono INTEGER,
          abono_client_uuid TEXT,
          id_cliente INTEGER,
          id_ruta INTEGER,
          id_usuario INTEGER,
          usuario_nombre TEXT,
          cliente_nombre TEXT,
          cliente_celular TEXT,
          monto REAL NOT NULL DEFAULT 0,
          fecha_abono TEXT,
          formato TEXT NOT NULL DEFAULT 'imagen',
          archivo_local TEXT,
          archivo_url TEXT,
          enviado INTEGER NOT NULL DEFAULT 0,
          fecha_envio TEXT,
          canal TEXT,
          observaciones TEXT,
          estado_sync TEXT NOT NULL DEFAULT 'sincronizado',
          error_sync TEXT,
          created_at TEXT,
          updated_at TEXT
        )
      ''');
      await db.execute('CREATE INDEX idx_comprobantes_ruta ON comprobantes_abono (id_ruta)');
      await db.execute('CREATE INDEX idx_comprobantes_abono ON comprobantes_abono (id_abono)');
      await db.execute('CREATE INDEX idx_comprobantes_estado ON comprobantes_abono (estado_sync)');
    }
  }

  static Future<void> _crearEsquema(Database db, int version) async {
    // Rutas asignadas al usuario.
    await db.execute('''
      CREATE TABLE rutas (
        id_ruta INTEGER PRIMARY KEY,
        nombre TEXT,
        codigo TEXT,
        nombre_completo TEXT,
        activa INTEGER NOT NULL DEFAULT 1,
        cerrada INTEGER NOT NULL DEFAULT 0,
        id_oficina INTEGER,
        editar_interes_credito INTEGER NOT NULL DEFAULT 0,
        porcentaje_interes_default REAL
      )
    ''');

    // Clientes de la ruta (para el listado y para poder abonar sin conexion).
    await db.execute('''
      CREATE TABLE clientes (
        id_cliente INTEGER PRIMARY KEY,
        id_ruta INTEGER,
        id_tipo_documento INTEGER,
        numero_documento TEXT,
        nombre TEXT,
        apellido TEXT,
        nombre_completo TEXT,
        celular TEXT,
        telefono TEXT,
        direccion TEXT,
        direccion2 TEXT,
        ciudad TEXT,
        nombre_negocio TEXT,
        activo INTEGER NOT NULL DEFAULT 1,
        foto1_url TEXT,
        foto2_url TEXT,
        estado_sync TEXT NOT NULL DEFAULT 'sincronizado',
        client_uuid TEXT
      )
    ''');

    // Creditos activos con su saldo para poder abonar sin conexion.
    await db.execute('''
      CREATE TABLE creditos (
        id_credito INTEGER PRIMARY KEY,
        id_cliente INTEGER,
        id_ruta INTEGER,
        valor_credito REAL NOT NULL DEFAULT 0,
        porcentaje_interes REAL NOT NULL DEFAULT 0,
        saldo_actual REAL NOT NULL DEFAULT 0,
        descuento_aplicado REAL NOT NULL DEFAULT 0,
        valor_cuota REAL NOT NULL DEFAULT 0,
        numero_cuotas INTEGER,
        forma_pago TEXT,
        forma_pago_nombre TEXT,
        fecha_credito TEXT,
        fecha_vencimiento TEXT,
        fecha_proximo_pago TEXT,
        segundo_recorrido INTEGER NOT NULL DEFAULT 0,
        es_adicional INTEGER NOT NULL DEFAULT 0,
        dias_plazo INTEGER,
        usuario_creador TEXT,
        entrega TEXT,
        tiene_comprobantes INTEGER,
        cliente_nombre TEXT,
        estado_sync TEXT NOT NULL DEFAULT 'sincronizado',
        client_uuid TEXT
      )
    ''');

    // Abonos: mezcla de los descargados del servidor y los creados sin senal.
    await db.execute('''
      CREATE TABLE abonos (
        clave TEXT PRIMARY KEY,
        client_uuid TEXT,
        id_abono INTEGER,
        id_credito INTEGER NOT NULL,
        id_cliente INTEGER NOT NULL,
        id_ruta INTEGER NOT NULL,
        id_usuario INTEGER,
        fecha_pago TEXT,
        segunda_fecha TEXT,
        id_yape_cliente INTEGER,
        monto_abono REAL NOT NULL DEFAULT 0,
        saldo_anterior REAL NOT NULL DEFAULT 0,
        saldo_posterior REAL NOT NULL DEFAULT 0,
        observaciones TEXT,
        es_devolucion INTEGER NOT NULL DEFAULT 0,
        conceptos_json TEXT,
        estado_sync TEXT NOT NULL DEFAULT 'sincronizado',
        error_sync TEXT,
        cliente_nombre TEXT,
        usuario_nombre TEXT,
        created_at TEXT,
        updated_at TEXT
      )
    ''');

    // "Yapes del día" descargados de la ruta (seccion Movimientos).
    await db.execute('''
      CREATE TABLE yape_clientes (
        id INTEGER PRIMARY KEY,
        id_cliente INTEGER,
        id_credito INTEGER,
        id_ruta INTEGER,
        cliente_nombre TEXT,
        nombre TEXT,
        cobrador TEXT,
        valor REAL NOT NULL DEFAULT 0,
        monto REAL NOT NULL DEFAULT 0,
        entregar REAL NOT NULL DEFAULT 0,
        created_at TEXT
      )
    ''');

    // "Conceptos de Abonos": conceptos de caja sin cliente ni credito.
    await db.execute('''
      CREATE TABLE conceptos_caja (
        id_concepto_abono INTEGER PRIMARY KEY,
        client_uuid TEXT,
        id_ruta INTEGER,
        id_usuario INTEGER,
        usuario_nombre TEXT,
        tipo_concepto TEXT,
        monto REAL NOT NULL DEFAULT 0,
        referencia TEXT,
        fecha_concepto TEXT,
        foto_url TEXT,
        estado_sync TEXT NOT NULL DEFAULT 'sincronizado'
      )
    ''');

    // "Comprobantes de Abonos": comprobante (imagen/PDF) generado al registrar
    // un abono en Efectivo y enviado al cliente por WhatsApp. Guarda el archivo
    // local y si se envio o no, para poder subirlo al servidor.
    await db.execute('''
      CREATE TABLE comprobantes_abono (
        client_uuid TEXT PRIMARY KEY,
        id_comprobante_abono INTEGER,
        id_abono INTEGER,
        abono_client_uuid TEXT,
        id_cliente INTEGER,
        id_ruta INTEGER,
        id_usuario INTEGER,
        usuario_nombre TEXT,
        cliente_nombre TEXT,
        cliente_celular TEXT,
        monto REAL NOT NULL DEFAULT 0,
        fecha_abono TEXT,
        formato TEXT NOT NULL DEFAULT 'imagen',
        archivo_local TEXT,
        archivo_url TEXT,
        enviado INTEGER NOT NULL DEFAULT 0,
        fecha_envio TEXT,
        canal TEXT,
        observaciones TEXT,
        estado_sync TEXT NOT NULL DEFAULT 'sincronizado',
        error_sync TEXT,
        created_at TEXT,
        updated_at TEXT
      )
    ''');

    // Cola de operaciones pendientes de enviar al servidor.
    await db.execute('''
      CREATE TABLE outbox (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        clave TEXT NOT NULL,
        tipo TEXT NOT NULL,
        payload TEXT NOT NULL,
        intentos INTEGER NOT NULL DEFAULT 0,
        error_mensaje TEXT,
        created_at TEXT
      )
    ''');

    // Valores auxiliares (ultima sincronizacion, etc.).
    await db.execute('''
      CREATE TABLE app_meta (
        clave TEXT PRIMARY KEY,
        valor TEXT
      )
    ''');

    await db.execute('CREATE INDEX idx_abonos_ruta ON abonos (id_ruta, fecha_pago)');
    await db.execute('CREATE INDEX idx_abonos_credito ON abonos (id_credito)');
    await db.execute('CREATE INDEX idx_abonos_estado ON abonos (estado_sync)');
    await db.execute('CREATE INDEX idx_abonos_id_abono ON abonos (id_abono)');
    await db.execute('CREATE INDEX idx_creditos_ruta ON creditos (id_ruta)');
    await db.execute('CREATE INDEX idx_clientes_ruta ON clientes (id_ruta)');
    await db.execute('CREATE INDEX idx_clientes_uuid ON clientes (client_uuid)');
    await db.execute('CREATE INDEX idx_creditos_uuid ON creditos (client_uuid)');
    await db.execute('CREATE INDEX idx_yapes_ruta ON yape_clientes (id_ruta)');
    await db.execute('CREATE INDEX idx_conceptos_caja_ruta ON conceptos_caja (id_ruta)');
    await db.execute('CREATE INDEX idx_comprobantes_ruta ON comprobantes_abono (id_ruta)');
    await db.execute('CREATE INDEX idx_comprobantes_abono ON comprobantes_abono (id_abono)');
    await db.execute('CREATE INDEX idx_comprobantes_estado ON comprobantes_abono (estado_sync)');
    await db.execute('CREATE INDEX idx_outbox_clave ON outbox (clave)');
  }
}
