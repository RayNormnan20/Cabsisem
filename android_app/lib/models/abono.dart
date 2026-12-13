import 'dart:convert';

import 'concepto_abono.dart';

/// Estados posibles de un abono respecto a la sincronizacion.
class EstadoSync {
  EstadoSync._();

  /// Guardado solo en el telefono, esperando envio.
  static const String pendiente = 'pendiente';

  /// Confirmado por el servidor.
  static const String sincronizado = 'sincronizado';

  /// El servidor lo rechazo (por ejemplo, saldo insuficiente).
  static const String error = 'error';

  /// El usuario lo borro en el telefono; falta confirmarlo en el servidor.
  static const String eliminando = 'eliminando';
}

/// Abono de un credito.
///
/// La identidad local es [clave]: el `client_uuid` si lo creo el telefono, o
/// `srv_<id_abono>` si se descargo del servidor.
class Abono {
  const Abono({
    required this.clave,
    this.clientUuid,
    this.idAbono,
    required this.idCredito,
    required this.idCliente,
    required this.idRuta,
    this.idUsuario,
    this.fechaPago,
    this.segundaFecha,
    this.idYapeCliente,
    this.montoAbono = 0,
    this.saldoAnterior = 0,
    this.saldoPosterior = 0,
    this.observaciones,
    this.esDevolucion = false,
    this.conceptos = const [],
    this.estadoSync = EstadoSync.sincronizado,
    this.errorSync,
    this.clienteNombre,
    this.usuarioNombre,
    this.createdAt,
    this.updatedAt,
  });

  final String clave;
  final String? clientUuid;
  final int? idAbono;
  final int idCredito;
  final int idCliente;
  final int idRuta;
  final int? idUsuario;
  final DateTime? fechaPago;

  /// Segunda fecha del abono ("Y-m-d") cuando se activa la opcion del web.
  final String? segundaFecha;

  /// Cuenta Yape asociada (solo cuando el metodo es "Yape").
  final int? idYapeCliente;
  final double montoAbono;
  final double saldoAnterior;
  final double saldoPosterior;
  final String? observaciones;
  final bool esDevolucion;
  final List<ConceptoAbono> conceptos;
  final String estadoSync;
  final String? errorSync;
  final String? clienteNombre;

  /// Nombre del usuario que registro el abono (fila "Usuario" del listado,
  /// igual que el web).
  final String? usuarioNombre;
  final String? createdAt;
  final String? updatedAt;

  bool get pendiente => estadoSync == EstadoSync.pendiente;
  bool get conError => estadoSync == EstadoSync.error;
  bool get sincronizado => estadoSync == EstadoSync.sincronizado && idAbono != null;

  /// Metodo de pago del primer concepto (para mostrar en la lista).
  String get metodoPago =>
      conceptos.isNotEmpty ? conceptos.first.tipoConcepto : '—';

  ConceptoAbono? get primerConcepto =>
      conceptos.isNotEmpty ? conceptos.first : null;

  /// Identidad a usar cuando ya existe en el servidor.
  static String claveDesdeApi(int idAbono, String? clientUuid) =>
      (clientUuid != null && clientUuid.isNotEmpty) ? clientUuid : 'srv_$idAbono';

  factory Abono.desdeApi(Map<dynamic, dynamic> json) {
    final idAbono = (json['id_abono'] as num).toInt();
    final clientUuid = json['client_uuid'] as String?;
    final conceptosJson = json['conceptos'];

    return Abono(
      clave: claveDesdeApi(idAbono, clientUuid),
      clientUuid: clientUuid,
      idAbono: idAbono,
      idCredito: (json['id_credito'] as num).toInt(),
      idCliente: (json['id_cliente'] as num).toInt(),
      idRuta: (json['id_ruta'] as num).toInt(),
      idUsuario: (json['id_usuario'] as num?)?.toInt(),
      fechaPago: DateTime.tryParse((json['fecha_pago'] ?? '') as String),
      segundaFecha: json['segunda_fecha'] as String?,
      idYapeCliente: (json['id_yape_cliente'] as num?)?.toInt(),
      montoAbono: (json['monto_abono'] as num?)?.toDouble() ?? 0,
      saldoAnterior: (json['saldo_anterior'] as num?)?.toDouble() ?? 0,
      saldoPosterior: (json['saldo_posterior'] as num?)?.toDouble() ?? 0,
      observaciones: json['observaciones'] as String?,
      esDevolucion: json['es_devolucion'] == true || json['es_devolucion'] == 1,
      conceptos: conceptosJson is List
          ? conceptosJson
              .whereType<Map>()
              .map((e) => ConceptoAbono.fromJson(e))
              .toList()
          : const [],
      estadoSync: EstadoSync.sincronizado,
      clienteNombre: json['cliente_nombre'] as String?,
      usuarioNombre: json['usuario_nombre'] as String?,
      createdAt: json['created_at'] as String?,
      updatedAt: json['updated_at'] as String?,
    );
  }

  factory Abono.desdeDb(Map<String, Object?> map) {
    final conceptos = map['conceptos_json'] as String?;
    List<ConceptoAbono> lista = const [];
    if (conceptos != null && conceptos.isNotEmpty) {
      final decodificado = jsonDecode(conceptos);
      if (decodificado is List) {
        lista = decodificado
            .whereType<Map>()
            .map((e) => ConceptoAbono.fromJson(e))
            .toList();
      }
    }

    return Abono(
      clave: map['clave'] as String,
      clientUuid: map['client_uuid'] as String?,
      idAbono: (map['id_abono'] as num?)?.toInt(),
      idCredito: (map['id_credito'] as num).toInt(),
      idCliente: (map['id_cliente'] as num).toInt(),
      idRuta: (map['id_ruta'] as num).toInt(),
      idUsuario: (map['id_usuario'] as num?)?.toInt(),
      fechaPago: DateTime.tryParse((map['fecha_pago'] ?? '') as String),
      segundaFecha: map['segunda_fecha'] as String?,
      idYapeCliente: (map['id_yape_cliente'] as num?)?.toInt(),
      montoAbono: (map['monto_abono'] as num?)?.toDouble() ?? 0,
      saldoAnterior: (map['saldo_anterior'] as num?)?.toDouble() ?? 0,
      saldoPosterior: (map['saldo_posterior'] as num?)?.toDouble() ?? 0,
      observaciones: map['observaciones'] as String?,
      esDevolucion: (map['es_devolucion'] as num?)?.toInt() == 1,
      conceptos: lista,
      estadoSync: (map['estado_sync'] ?? EstadoSync.sincronizado) as String,
      errorSync: map['error_sync'] as String?,
      clienteNombre: map['cliente_nombre'] as String?,
      usuarioNombre: map['usuario_nombre'] as String?,
      createdAt: map['created_at'] as String?,
      updatedAt: map['updated_at'] as String?,
    );
  }

  Map<String, Object?> aDb() => {
        'clave': clave,
        'client_uuid': clientUuid,
        'id_abono': idAbono,
        'id_credito': idCredito,
        'id_cliente': idCliente,
        'id_ruta': idRuta,
        'id_usuario': idUsuario,
        'fecha_pago': fechaPago?.toIso8601String(),
        'segunda_fecha': segundaFecha,
        'id_yape_cliente': idYapeCliente,
        'monto_abono': montoAbono,
        'saldo_anterior': saldoAnterior,
        'saldo_posterior': saldoPosterior,
        'observaciones': observaciones,
        'es_devolucion': esDevolucion ? 1 : 0,
        'conceptos_json': jsonEncode(conceptos.map((e) => e.toJson()).toList()),
        'estado_sync': estadoSync,
        'error_sync': errorSync,
        'cliente_nombre': clienteNombre,
        'usuario_nombre': usuarioNombre,
        'created_at': createdAt,
        'updated_at': updatedAt,
      };

  Abono copyWith({
    String? clave,
    int? idAbono,
    String? segundaFecha,
    int? idYapeCliente,
    double? montoAbono,
    double? saldoAnterior,
    double? saldoPosterior,
    String? observaciones,
    bool? esDevolucion,
    List<ConceptoAbono>? conceptos,
    String? estadoSync,
    String? errorSync,
    String? updatedAt,
  }) =>
      Abono(
        clave: clave ?? this.clave,
        clientUuid: clientUuid,
        idAbono: idAbono ?? this.idAbono,
        idCredito: idCredito,
        idCliente: idCliente,
        idRuta: idRuta,
        idUsuario: idUsuario,
        fechaPago: fechaPago,
        segundaFecha: segundaFecha ?? this.segundaFecha,
        idYapeCliente: idYapeCliente ?? this.idYapeCliente,
        montoAbono: montoAbono ?? this.montoAbono,
        saldoAnterior: saldoAnterior ?? this.saldoAnterior,
        saldoPosterior: saldoPosterior ?? this.saldoPosterior,
        observaciones: observaciones ?? this.observaciones,
        esDevolucion: esDevolucion ?? this.esDevolucion,
        conceptos: conceptos ?? this.conceptos,
        estadoSync: estadoSync ?? this.estadoSync,
        errorSync: errorSync ?? this.errorSync,
        clienteNombre: clienteNombre,
        usuarioNombre: usuarioNombre,
        createdAt: createdAt,
        updatedAt: updatedAt ?? this.updatedAt,
      );
}
