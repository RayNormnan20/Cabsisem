import 'abono.dart';

/// Concepto de caja SIN cliente ni credito ("Otros egresos", "Sueldo
/// cobrador", "Entrega E.", etc.), como los que el web guarda en
/// "Conceptos de Abonos".
class ConceptoCaja {
  const ConceptoCaja({
    required this.idConceptoAbono,
    this.clientUuid,
    this.idRuta,
    this.idUsuario,
    this.usuarioNombre,
    required this.tipoConcepto,
    required this.monto,
    this.referencia,
    this.fechaConcepto,
    this.fotoUrl,
    this.estadoSync = EstadoSync.sincronizado,
  });

  final int idConceptoAbono;

  /// Identificador local de un concepto creado en el telefono. Se usa para
  /// reemplazar su id temporal por el real cuando el servidor lo confirma.
  final String? clientUuid;
  final int? idRuta;
  final int? idUsuario;
  final String? usuarioNombre;
  final String tipoConcepto;
  final double monto;
  final String? referencia;
  final String? fechaConcepto;
  final String? fotoUrl;

  /// Estado respecto a la sincronizacion (igual que los abonos). Un concepto
  /// creado o editado sin conexion queda en `pendiente` hasta confirmarse.
  final String estadoSync;

  factory ConceptoCaja.fromJson(Map<dynamic, dynamic> json) => ConceptoCaja(
        idConceptoAbono: (json['id_concepto_abono'] as num).toInt(),
        clientUuid: json['client_uuid'] as String?,
        idRuta: (json['id_ruta'] as num?)?.toInt(),
        idUsuario: (json['id_usuario'] as num?)?.toInt(),
        usuarioNombre: json['usuario_nombre'] as String?,
        tipoConcepto: (json['tipo_concepto'] ?? '') as String,
        monto: (json['monto'] as num?)?.toDouble() ?? 0,
        referencia: json['referencia'] as String?,
        fechaConcepto: json['fecha_concepto'] as String?,
        fotoUrl: json['foto_comprobante_url'] as String?,
      );

  factory ConceptoCaja.fromDb(Map<String, Object?> map) => ConceptoCaja(
        idConceptoAbono: (map['id_concepto_abono'] as num).toInt(),
        clientUuid: map['client_uuid'] as String?,
        idRuta: (map['id_ruta'] as num?)?.toInt(),
        idUsuario: (map['id_usuario'] as num?)?.toInt(),
        usuarioNombre: map['usuario_nombre'] as String?,
        tipoConcepto: (map['tipo_concepto'] as String?) ?? '',
        monto: (map['monto'] as num?)?.toDouble() ?? 0,
        referencia: map['referencia'] as String?,
        fechaConcepto: map['fecha_concepto'] as String?,
        fotoUrl: map['foto_url'] as String?,
        estadoSync:
            (map['estado_sync'] as String?) ?? EstadoSync.sincronizado,
      );

  Map<String, Object?> toDb() => {
        'id_concepto_abono': idConceptoAbono,
        'client_uuid': clientUuid,
        'id_ruta': idRuta,
        'id_usuario': idUsuario,
        'usuario_nombre': usuarioNombre,
        'tipo_concepto': tipoConcepto,
        'monto': monto,
        'referencia': referencia,
        'fecha_concepto': fechaConcepto,
        'foto_url': fotoUrl,
        'estado_sync': estadoSync,
      };
}
