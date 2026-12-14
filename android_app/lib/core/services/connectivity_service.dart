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
    // El plugin de conectividad puede lanzar (p. ej. si el sistema no concede
    // ACCESS_NETWORK_STATE). Se atrapa para no abortar el arranque: sin este
    // try la excepcion subia hasta AppState.iniciar() y la app se quedaba
    // cargando para siempre en la pantalla de inicio.
    try {
      _aplicar(await _connectivity.checkConnectivity());
    } catch (_) {
      // Sin dato fiable se asume que hay red; los intentos de sincronizar
      // fallaran y se reintentaran solos, pero la app queda usable.
      _enLinea = true;
    }
    _connectivity.onConnectivityChanged.listen(_aplicar, onError: (_) {});
  }

  void _aplicar(List<ConnectivityResult> resultados) {
    final conectado = resultados.any((r) => r != ConnectivityResult.none);
    if (conectado == _enLinea) return;
    _enLinea = conectado;
    _controller.add(_enLinea);
  }
}
