import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

/// Base de datos local (SQLite).
///
/// Es la fuente de verdad mientras el dispositivo trabaja sin senal: la app
/// lee y escribe aqui, y luego [SyncService] reconcilia con el servidor.
class AppDatabase {
  AppDatabase._();

  static Database? _db;

  static Future<Database> get instancia async {
    if (_db != null) return _db!;
    final ruta = p.join(await getDatabasesPath(), 'cabsisem.db');
    _db = await openDatabase(
      ruta,
      version: 8,
      onCreate: _crearEsquema,
      onUpgrade: _migrar,
    );
    return _db!;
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
        id_oficina INTEGER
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
        foto2_url TEXT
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
        cliente_nombre TEXT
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
    await db.execute('CREATE INDEX idx_creditos_ruta ON creditos (id_ruta)');
    await db.execute('CREATE INDEX idx_clientes_ruta ON clientes (id_ruta)');
    await db.execute('CREATE INDEX idx_yapes_ruta ON yape_clientes (id_ruta)');
    await db.execute('CREATE INDEX idx_conceptos_caja_ruta ON conceptos_caja (id_ruta)');
    await db.execute('CREATE INDEX idx_outbox_clave ON outbox (clave)');
  }

  /// Elimina todos los datos locales (se usa al cerrar sesion).
  static Future<void> vaciar() async {
    final db = await instancia;
    await db.delete('abonos');
    await db.delete('creditos');
    await db.delete('yape_clientes');
    await db.delete('conceptos_caja');
    await db.delete('clientes');
    await db.delete('rutas');
    await db.delete('outbox');
    await db.delete('app_meta');
  }
}
