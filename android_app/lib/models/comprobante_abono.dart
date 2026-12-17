import 'abono.dart';

/// Comprobante (imagen o PDF) generado al registrar un abono en Efectivo y
/// enviado al cliente por WhatsApp.
///
/// La app no puede saber con certeza si WhatsApp entrego el mensaje: al tocar
/// "Compartir" se abre el menu del celular y, al volver, el cobrador confirma
/// si lo envio o no. Ese dato se guarda en [enviado] / [fechaEnvio] y puede
/// corregirse despues (aqui y en el panel web).
class ComprobanteAbono {
  const ComprobanteAbono({
    this.idComprobanteAbono,
    required this.clientUuid,
    this.idAbono,
    this.abonoClientUuid,
    this.idCliente,
    this.idRuta,
    this.idUsuario,
    this.usuarioNombre,
    this.clienteNombre,
    this.clienteCelular,
    required this.monto,
    this.fechaAbono,
    this.formato = 'imagen',
    this.archivoLocal,
    this.archivoUrl,
    this.enviado = false,
    this.fechaEnvio,
    this.canal,
    this.observaciones,
    this.estadoSync = EstadoSync.sincronizado,
    this.errorSync,
    this.createdAt,
    this.updatedAt,
  });

  /// Id del servidor (negativo mientras solo existe en el telefono).
  final int? idComprobanteAbono;

  /// Identidad local: se usa para reemplazar el id temporal por el real al
  /// confirmar el push, y para la subida idempotente (el servidor no duplica).
  final String clientUuid;
  final int? idAbono;
  final String? abonoClientUuid;
  final int? idCliente;
  final int? idRuta;
  final int? idUsuario;
  final String? usuarioNombre;
  final String? clienteNombre;

  /// Celular del cliente, para prellenar el envio por WhatsApp.
  final String? clienteCelular;
  final double monto;
  final String? fechaAbono;

  /// `imagen` o `pdf`.
  final String formato;

  /// Ruta del archivo generado en el telefono (se sube al servidor).
  final String? archivoLocal;

  /// URL del archivo ya subido al servidor (cuando se descarga del web).
  final String? archivoUrl;
  final bool enviado;
  final String? fechaEnvio;

  /// `whatsapp`, `compartir`, etc.
  final String? canal;
  final String? observaciones;

  /// Estado respecto a la sincronizacion (igual que abonos/conceptos).
  final String estadoSync;
  final String? errorSync;
  final String? createdAt;
  final String? updatedAt;

  static const String formatoImagen = 'imagen';
  static const String formatoPdf = 'pdf';

  /// Formato legible para mostrar en la interfaz.
  String get formatoEtiqueta =>
      formato == formatoPdf ? 'PDF' : 'Imagen';

  factory ComprobanteAbono.fromJson(Map<dynamic, dynamic> json) =>
      ComprobanteAbono(
        idComprobanteAbono: (json['id_comprobante_abono'] as num?)?.toInt(),
        clientUuid: (json['client_uuid'] ?? '') as String,
        idAbono: (json['id_abono'] as num?)?.toInt(),
        idCliente: (json['id_cliente'] as num?)?.toInt(),
        idRuta: (json['id_ruta'] as num?)?.toInt(),
        idUsuario: (json['id_usuario'] as num?)?.toInt(),
        usuarioNombre: json['usuario_nombre'] as String?,
        clienteNombre: json['cliente_nombre'] as String?,
        monto: (json['monto'] as num?)?.toDouble() ?? 0,
        fechaAbono: json['fecha_abono'] as String?,
        formato: (json['formato'] as String?) ?? formatoImagen,
        archivoUrl: json['archivo_url'] as String?,
        enviado: _aBool(json['enviado']),
        fechaEnvio: json['fecha_envio'] as String?,
        canal: json['canal'] as String?,
        observaciones: json['observaciones'] as String?,
        createdAt: json['created_at'] as String?,
        updatedAt: json['updated_at'] as String?,
      );

  factory ComprobanteAbono.fromDb(Map<String, Object?> map) => ComprobanteAbono(
        idComprobanteAbono: (map['id_comprobante_abono'] as num?)?.toInt(),
        clientUuid: (map['client_uuid'] ?? '') as String,
        idAbono: (map['id_abono'] as num?)?.toInt(),
        abonoClientUuid: map['abono_client_uuid'] as String?,
        idCliente: (map['id_cliente'] as num?)?.toInt(),
        idRuta: (map['id_ruta'] as num?)?.toInt(),
        idUsuario: (map['id_usuario'] as num?)?.toInt(),
        usuarioNombre: map['usuario_nombre'] as String?,
        clienteNombre: map['cliente_nombre'] as String?,
        clienteCelular: map['cliente_celular'] as String?,
        monto: (map['monto'] as num?)?.toDouble() ?? 0,
        fechaAbono: map['fecha_abono'] as String?,
        formato: (map['formato'] as String?) ?? formatoImagen,
        archivoLocal: map['archivo_local'] as String?,
        archivoUrl: map['archivo_url'] as String?,
        enviado: _aBool(map['enviado']),
        fechaEnvio: map['fecha_envio'] as String?,
        canal: map['canal'] as String?,
        observaciones: map['observaciones'] as String?,
        estadoSync: (map['estado_sync'] as String?) ?? EstadoSync.sincronizado,
        errorSync: map['error_sync'] as String?,
        createdAt: map['created_at'] as String?,
        updatedAt: map['updated_at'] as String?,
      );

  Map<String, Object?> toDb() => {
        'id_comprobante_abono': idComprobanteAbono,
        'client_uuid': clientUuid,
        'id_abono': idAbono,
        'abono_client_uuid': abonoClientUuid,
        'id_cliente': idCliente,
        'id_ruta': idRuta,
        'id_usuario': idUsuario,
        'usuario_nombre': usuarioNombre,
        'cliente_nombre': clienteNombre,
        'cliente_celular': clienteCelular,
        'monto': monto,
        'fecha_abono': fechaAbono,
        'formato': formato,
        'archivo_local': archivoLocal,
        'archivo_url': archivoUrl,
        'enviado': enviado ? 1 : 0,
        'fecha_envio': fechaEnvio,
        'canal': canal,
        'observaciones': observaciones,
        'estado_sync': estadoSync,
        'error_sync': errorSync,
        'created_at': createdAt,
        'updated_at': updatedAt,
      };

  ComprobanteAbono copyWith({
    int? idComprobanteAbono,
    int? idAbono,
    String? archivoLocal,
    String? archivoUrl,
    bool? enviado,
    String? fechaEnvio,
    String? canal,
    String? observaciones,
    String? estadoSync,
    String? errorSync,
    String? updatedAt,
  }) =>
      ComprobanteAbono(
        idComprobanteAbono: idComprobanteAbono ?? this.idComprobanteAbono,
        clientUuid: clientUuid,
        idAbono: idAbono ?? this.idAbono,
        abonoClientUuid: abonoClientUuid,
        idCliente: idCliente,
        idRuta: idRuta,
        idUsuario: idUsuario,
        usuarioNombre: usuarioNombre,
        clienteNombre: clienteNombre,
        clienteCelular: clienteCelular,
        monto: monto,
        fechaAbono: fechaAbono,
        formato: formato,
        archivoLocal: archivoLocal ?? this.archivoLocal,
        archivoUrl: archivoUrl ?? this.archivoUrl,
        enviado: enviado ?? this.enviado,
        fechaEnvio: fechaEnvio ?? this.fechaEnvio,
        canal: canal ?? this.canal,
        observaciones: observaciones ?? this.observaciones,
        estadoSync: estadoSync ?? this.estadoSync,
        errorSync: errorSync ?? this.errorSync,
        createdAt: createdAt,
        updatedAt: updatedAt ?? this.updatedAt,
      );

  static bool _aBool(Object? valor) {
    if (valor is bool) return valor;
    if (valor is num) return valor != 0;
    if (valor is String) return valor == '1' || valor.toLowerCase() == 'true';
    return false;
  }
}
