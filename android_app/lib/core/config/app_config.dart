/// Configuracion global de la app.
///
/// Toda la comunicacion con el servidor pasa por [Endpoints]; si cambia la
/// version de la API solo hay que tocar este archivo.
class AppConfig {
  AppConfig._();

  static const String appName = 'Cabsisem';

  /// Version visible de la app (se muestra en el menu lateral).
  static const String appVersion = '1.0.17';

  /// URL base de la API v1. La app trabaja solo contra produccion.
  static const String defaultBaseUrl = 'https://kassisem.tech/api/v1';

  /// Pusher: mismo servicio que usa el panel web para el tiempo real.
  ///
  /// La app se suscribe a los mismos canales publicos que el web
  /// (`ruta.{id}`) y, cuando llega un evento (abono/credito/cliente nuevo),
  /// hace una sincronizacion al instante. La clave es publica: viaja en los
  /// clientes web/app; el SECRETO nunca se pone aqui.
  static const String pusherKey = '1d36bbd8649e937c02da';
  static const String pusherCluster = 'us2';

  static const Duration timeout = Duration(seconds: 20);
  static const Duration timeoutSubida = Duration(seconds: 60);

  /// La foto del comprobante se reduce antes de guardarla/enviarla.
  static const int maxAnchoImagen = 1280;
  static const int calidadImagen = 70;
}

/// Rutas de la API v1 (relativas a la URL base).
class Endpoints {
  Endpoints._();

  static const String login = '/login';
  static const String loginCheck = '/login/check';
  static const String me = '/me';
  static const String logout = '/logout';

  static const String catalogos = '/catalogos';
  static const String yapeOpciones = '/yape-opciones';
  static const String rutas = '/rutas';

  static const String dashboard = '/dashboard';

  static String creditosDeRuta(int idRuta) => '/rutas/$idRuta/creditos';
  static String clientesDeRuta(int idRuta) => '/rutas/$idRuta/clientes';
  static String yapesDeRuta(int idRuta) => '/rutas/$idRuta/yapes';
  static String abonosDeRuta(int idRuta) => '/rutas/$idRuta/abonos';

  /// Activa/desactiva el segundo recorrido del credito (modal del web).
  static String segundoRecorrido(int idCredito) => '/creditos/$idCredito/segundo-recorrido';

  static const String abonos = '/abonos';
  static String abono(int idAbono) => '/abonos/$idAbono';

  /// CRUD de clientes (crear / editar / eliminar), igual que el panel web.
  static const String clientes = '/clientes';
  static String cliente(int idCliente) => '/clientes/$idCliente';

  /// Crear crédito (replica reglas y fórmulas del panel web).
  static const String creditos = '/creditos';
  static String credito(int idCredito) => '/creditos/$idCredito';

  /// Acciones sobre un crédito (replican el listado del panel web):
  /// eliminar, cancelar, renovar, bajo cuenta y ver comprobantes.
  static String eliminarCredito(int idCredito) => '/creditos/$idCredito';
  static String cancelarCredito(int idCredito) => '/creditos/$idCredito/cancelar';
  static String renovarCredito(int idCredito) => '/creditos/$idCredito/renovar';
  static String bajoCuentaCredito(int idCredito) => '/creditos/$idCredito/bajo-cuenta';
  static String comprobantesCredito(int idCredito) => '/creditos/$idCredito/comprobantes';

  /// Conceptos de abonos sin cliente ni credito (conceptos de caja).
  static const String conceptosAbonos = '/conceptos-abonos';
  static String conceptoAbono(int idConcepto) => '/conceptos-abonos/$idConcepto';

  /// Comprobantes de abonos (imagen/PDF enviado al cliente por WhatsApp).
  static const String comprobantesAbonos = '/comprobantes-abonos';
  static String comprobanteAbono(int idComprobante) => '/comprobantes-abonos/$idComprobante';

  static const String syncPush = '/sync/push';
  static const String syncPull = '/sync/pull';
}
