import 'dart:async';
import 'dart:convert';

import 'package:web_socket_channel/io.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

/// Cliente minimo de Pusher por WebSocket.
///
/// El panel web ya publica sus cambios por Pusher (canales publicos
/// `ruta.{id}` con eventos como `abono.created` o `credito.updated`). Este
/// servicio se conecta al mismo servicio y se suscribe a esos canales para
/// que la app refleje al instante lo que se registra en el web, en vez de
/// esperar a un sondeo periodico.
///
/// No requiere autenticacion porque los canales que usa el backend son
/// publicos (los eventos se emiten con `Channel`, no `PrivateChannel`).
class RealtimeService {
  RealtimeService({
    required this.key,
    required this.cluster,
    required this.onEvento,
  });

  /// Clave publica de Pusher (la misma que usa el web).
  final String key;

  /// Cluster de Pusher (p. ej. `us2`).
  final String cluster;

  /// Se llama con cada evento de negocio recibido (nombre y datos ya decodificados).
  final void Function(String evento, Map<String, dynamic> data) onEvento;

  WebSocketChannel? _socket;
  StreamSubscription<dynamic>? _sub;
  Timer? _reintento;
  Timer? _ping;

  final Set<String> _canales = <String>{};
  bool _activo = false;
  bool _conectado = false;
  int _intentos = 0;

  /// `true` cuando el socket esta arriba y las suscripciones se enviaron.
  bool get conectado => _conectado;

  /// Abre la conexion (o la reabre de inmediato si se habia caido). Repetir la
  /// llamada con el socket ya arriba no hace nada.
  Future<void> conectar() async {
    if (_activo && _conectado) return;
    _activo = true;
    _reintento?.cancel();
    _reintento = null;
    _intentos = 0;
    await _abrir();
  }

  /// Cierra la conexion y las suscripciones. Se puede volver a llamar a
  /// [conectar] despues.
  Future<void> cerrar() async {
    _activo = false;
    _conectado = false;
    _reintento?.cancel();
    _reintento = null;
    _ping?.cancel();
    _ping = null;
    await _sub?.cancel();
    _sub = null;
    try {
      await _socket?.sink.close();
    } catch (_) {
      // El socket ya podia estar cerrado.
    }
    _socket = null;
  }

  /// Se suscribe a [canal] (se recuerda para reenviarla al reconectar).
  void suscribir(String canal) {
    if (!_canales.add(canal)) return;
    if (_conectado) _enviarSuscripcion(canal);
  }

  /// Cancela la suscripcion a [canal].
  void desuscribir(String canal) {
    if (!_canales.remove(canal)) return;
    if (_conectado) {
      _enviar({
        'event': 'pusher:unsubscribe',
        'data': {'channel': canal},
      });
    }
  }

  Future<void> _abrir() async {
    if (!_activo) return;
    final uri = Uri.parse(
      'wss://ws-$cluster.pusher.com/app/$key'
      '?protocol=7&client=flutter&version=1.0&flash=false',
    );
    try {
      final socket = IOWebSocketChannel.connect(
        uri,
        pingInterval: const Duration(seconds: 30),
        connectTimeout: const Duration(seconds: 15),
      );
      _socket = socket;
      _sub = socket.stream.listen(
        _alRecibir,
        onDone: _programarReintento,
        onError: (_) => _programarReintento(),
        cancelOnError: true,
      );
    } catch (_) {
      _programarReintento();
    }
  }

  void _alRecibir(dynamic crudo) {
    Map<String, dynamic> mapa;
    try {
      mapa = jsonDecode(crudo as String) as Map<String, dynamic>;
    } catch (_) {
      return;
    }

    final evento = mapa['event'] as String?;
    if (evento == null) return;

    switch (evento) {
      case 'pusher:connection_established':
        _conectado = true;
        _intentos = 0;
        for (final canal in _canales) {
          _enviarSuscripcion(canal);
        }
        _iniciarPing();
        return;
      case 'pusher:ping':
        _enviar({'event': 'pusher:pong', 'data': <String, dynamic>{}});
        return;
      case 'pusher_internal:subscription_succeeded':
      case 'pusher:error':
        return;
    }

    // El resto son eventos de negocio (`abono.created`, `credito.updated`, ...).
    if (evento.startsWith('pusher:') || evento.startsWith('pusher_internal:')) {
      return;
    }
    onEvento(evento, _decodificar(mapa['data']));
  }

  void _enviarSuscripcion(String canal) {
    _enviar({
      'event': 'pusher:subscribe',
      'data': {'channel': canal},
    });
  }

  void _enviar(Map<String, dynamic> mensaje) {
    try {
      _socket?.sink.add(jsonEncode(mensaje));
    } catch (_) {
      // Si el socket no esta listo se reintentara al reconectar.
    }
  }

  void _iniciarPing() {
    _ping?.cancel();
    _ping = Timer.periodic(const Duration(seconds: 30), (_) {
      _enviar({'event': 'pusher:ping', 'data': <String, dynamic>{}});
    });
  }

  void _programarReintento() {
    _conectado = false;
    _ping?.cancel();
    _ping = null;
    _sub?.cancel();
    _sub = null;
    _socket = null;
    if (!_activo) return;
    _intentos++;
    // Espera creciente (2s, 4s, ...) con tope de 30s para no martillar el server.
    final espera = Duration(seconds: (2 * _intentos).clamp(2, 30));
    _reintento?.cancel();
    _reintento = Timer(espera, _abrir);
  }

  Map<String, dynamic> _decodificar(dynamic data) {
    if (data is Map) return data.cast<String, dynamic>();
    if (data is String && data.isNotEmpty) {
      try {
        final decodificado = jsonDecode(data);
        if (decodificado is Map) return decodificado.cast<String, dynamic>();
      } catch (_) {
        // Se ignora el payload no-JSON.
      }
    }
    return <String, dynamic>{};
  }
}
