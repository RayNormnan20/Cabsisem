/// "Yape" registrado a un cliente de la ruta.
///
/// Replica lo que muestra el listado "Yapes del día" del web: el cliente, el
/// nombre de quien yapea, el cobrador, el valor del prestamo, el monto a yapear
/// y la fecha de registro.
class YapeCliente {
  const YapeCliente({
    required this.id,
    this.idCliente,
    this.idCredito,
    this.idRuta,
    this.clienteNombre,
    this.nombre,
    this.cobrador,
    this.valor = 0,
    this.monto = 0,
    this.entregar = 0,
    this.createdAt,
  });

  final int id;
  final int? idCliente;
  final int? idCredito;
  final int? idRuta;

  /// Nombre completo del cliente asociado (columna "Cliente").
  final String? clienteNombre;

  /// Nombre de quien yapea (columna "Nombre Yape").
  final String? nombre;

  /// Cobrador que registro el yape (columna "Cobrador").
  final String? cobrador;

  /// Valor total del credito/prestamo (columna "Prestamo").
  final double valor;

  /// Monto a entregar por yape (columna "Por Yapear").
  final double monto;

  /// Monto entregado por yape (si el web lo hubiera registrado).
  final double entregar;

  /// Fecha de registro ("Fecha de Registro").
  final String? createdAt;

  factory YapeCliente.fromJson(Map<dynamic, dynamic> json) => YapeCliente(
        id: (json['id'] as num).toInt(),
        idCliente: (json['id_cliente'] as num?)?.toInt(),
        idCredito: (json['id_credito'] as num?)?.toInt(),
        clienteNombre: json['cliente_nombre']?.toString(),
        nombre: json['nombre']?.toString(),
        cobrador: json['cobrador']?.toString(),
        valor: (json['valor'] as num?)?.toDouble() ?? 0,
        monto: (json['monto'] as num?)?.toDouble() ?? 0,
        entregar: (json['entregar'] as num?)?.toDouble() ?? 0,
        createdAt: json['created_at'] as String?,
      );

  factory YapeCliente.fromDb(Map<String, Object?> map) => YapeCliente(
        id: (map['id'] as num).toInt(),
        idCliente: (map['id_cliente'] as num?)?.toInt(),
        idCredito: (map['id_credito'] as num?)?.toInt(),
        idRuta: (map['id_ruta'] as num?)?.toInt(),
        clienteNombre: map['cliente_nombre'] as String?,
        nombre: map['nombre'] as String?,
        cobrador: map['cobrador'] as String?,
        valor: (map['valor'] as num?)?.toDouble() ?? 0,
        monto: (map['monto'] as num?)?.toDouble() ?? 0,
        entregar: (map['entregar'] as num?)?.toDouble() ?? 0,
        createdAt: map['created_at'] as String?,
      );

  Map<String, Object?> toDb() => {
        'id': id,
        'id_cliente': idCliente,
        'id_credito': idCredito,
        'id_ruta': idRuta,
        'cliente_nombre': clienteNombre,
        'nombre': nombre,
        'cobrador': cobrador,
        'valor': valor,
        'monto': monto,
        'entregar': entregar,
        'created_at': createdAt,
      };
}
