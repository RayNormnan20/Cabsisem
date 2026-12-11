import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';

/// Vigila si el telefono tiene red. La app puede registrar abonos igual sin
/// senal; este servicio solo decide si vale la pena intentar sincronizar.
class ConnectivityService {
  ConnectivityService._();

  static final ConnectivityService instancia = ConnectivityService._();

  final Connectivity _connectivity = Connectivity();
  final StreamController<bool> _controller = StreamController<bool>.broadcast();

  bool _enLinea = true;

  /// true si hay algun tipo de conexion disponible.
  bool get enLinea => _enLinea;

  /// Emite cada vez que cambia el estado de la conexion.
  Stream<bool> get cambios => _controller.stream;

  Future<void> iniciar() async {
    _aplicar(await _connectivity.checkConnectivity());
    _connectivity.onConnectivityChanged.listen(_aplicar);
  }

  void _aplicar(List<ConnectivityResult> resultados) {
    final conectado = resultados.any((r) => r != ConnectivityResult.none);
    if (conectado == _enLinea) return;
    _enLinea = conectado;
    _controller.add(_enLinea);
  }
}
