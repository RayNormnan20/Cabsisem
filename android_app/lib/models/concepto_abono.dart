/// Concepto (metodo de pago) dentro de un abono: "Efectivo", "Yape", etc.
///
/// La foto puede venir del servidor ([fotoComprobante]/[fotoUrl]) o ser un
/// archivo capturado sin conexion ([fotoLocalPath]).
class ConceptoAbono {
  const ConceptoAbono({
    this.idConceptoAbono,
    required this.tipoConcepto,
    required this.monto,
    this.referencia,
    this.fotoComprobante,
    this.fotoLocalPath,
    this.fotoUrl,
    this.fechaConcepto,
  });

  final int? idConceptoAbono;
  final String tipoConcepto;
  final double monto;
  final String? referencia;

  /// Ruta relativa guardada en el servidor (carpeta storage/public).
  final String? fotoComprobante;

  /// Ruta del archivo en el telefono (cuando aun no se ha sincronizado).
  final String? fotoLocalPath;

  /// URL publica de la foto en el servidor.
  final String? fotoUrl;

  final String? fechaConcepto;

  bool get tieneFoto =>
      (fotoLocalPath != null && fotoLocalPath!.isNotEmpty) ||
      (fotoUrl != null && fotoUrl!.isNotEmpty);

  factory ConceptoAbono.fromJson(Map<dynamic, dynamic> json) => ConceptoAbono(
        idConceptoAbono: (json['id_concepto_abono'] as num?)?.toInt(),
        tipoConcepto: (json['tipo_concepto'] ?? 'Efectivo') as String,
        monto: (json['monto'] as num?)?.toDouble() ?? 0,
        referencia: json['referencia'] as String?,
        fotoComprobante: json['foto_comprobante'] as String?,
        fotoUrl: json['foto_comprobante_url'] as String?,
        fechaConcepto: json['fecha_concepto'] as String?,
      );

  Map<String, dynamic> toJson() => {
        'tipo_concepto': tipoConcepto,
        'monto': monto,
        'referencia': referencia,
        'foto_comprobante': fotoComprobante,
        'foto_local_path': fotoLocalPath,
        'foto_comprobante_url': fotoUrl,
      };
}
