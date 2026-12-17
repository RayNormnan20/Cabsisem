import 'dart:convert';

/// Operacion guardada en la cola local (outbox) pendiente de enviar.
class OutboxItem {
  const OutboxItem({
    this.id,
    required this.clave,
    required this.tipo,
    required this.payload,
    this.intentos = 0,
    this.errorMensaje,
    this.createdAt,
  });

  /// Operaciones de abono: crear | actualizar | eliminar.
  static const String crear = 'crear';
  static const String actualizar = 'actualizar';
  static const String eliminar = 'eliminar';

  /// Concepto de caja sin cliente ni credito (el web lo guarda como un
  /// `ConceptoAbono` suelto): "Otros egresos", "Sueldo cobrador", etc.
  static const String concepto = 'concepto';

  /// Clientes: alta, edicion y baja sin conexion.
  static const String clienteCrear = 'cliente_crear';
  static const String clienteActualizar = 'cliente_actualizar';
  static const String clienteEliminar = 'cliente_eliminar';

  /// Creditos: alta, baja, cancelacion, renovacion y bajo cuenta sin conexion.
  static const String creditoCrear = 'credito_crear';
  static const String creditoEliminar = 'credito_eliminar';
  static const String creditoCancelar = 'credito_cancelar';
  static const String creditoRenovar = 'credito_renovar';
  static const String creditoBajoCuenta = 'credito_bajo_cuenta';

  /// Conceptos de caja: edicion y baja sin conexion (el alta es [concepto]).
  static const String conceptoActualizar = 'concepto_actualizar';
  static const String conceptoEliminar = 'concepto_eliminar';

  /// Comprobantes de abonos: alta, edicion (marcar enviado/no enviado) y baja
  /// sin conexion.
  static const String comprobanteCrear = 'comprobante_crear';
  static const String comprobanteActualizar = 'comprobante_actualizar';
  static const String comprobanteEliminar = 'comprobante_eliminar';

  final int? id;
  final String clave;
  final String tipo;

  /// Datos de la operacion en JSON.
  final String payload;
  final int intentos;
  final String? errorMensaje;
  final String? createdAt;

  Map<String, dynamic> get datos => jsonDecode(payload) as Map<String, dynamic>;

  factory OutboxItem.fromDb(Map<String, Object?> map) => OutboxItem(
        id: (map['id'] as num?)?.toInt(),
        clave: map['clave'] as String,
        tipo: map['tipo'] as String,
        payload: map['payload'] as String,
        intentos: (map['intentos'] as num?)?.toInt() ?? 0,
        errorMensaje: map['error_mensaje'] as String?,
        createdAt: map['created_at'] as String?,
      );

  Map<String, Object?> toDb() => {
        if (id != null) 'id': id,
        'clave': clave,
        'tipo': tipo,
        'payload': payload,
        'intentos': intentos,
        'error_mensaje': errorMensaje,
        'created_at': createdAt ?? DateTime.now().toIso8601String(),
      };
}
