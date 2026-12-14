import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';

/// Vista "Historial de Abonos" de un credito.
///
/// Es un port fiel de `historial-abonos-cliente-widget.blade.php` (la vista
/// movil que el web abre con el boton de historial junto a PAGAR): primero el
/// desembolso del credito ("Capital + Interes") y despues cada abono con su
/// saldo, y al final el total de abonos y el saldo actual.
///
/// Lee siempre de los datos locales ([AppState.abonos]) y nunca bloquea la
/// entrada por una sincronizacion en curso (local-first).
class HistorialAbonosScreen extends StatefulWidget {
  const HistorialAbonosScreen({super.key, required this.credito});

  /// Credito cuyo historial se muestra (si no tiene credito activo llega con
  /// `idCredito == 0` y se muestra el estado vacio, igual que el web).
  final Credito credito;

  @override
  State<HistorialAbonosScreen> createState() => _HistorialAbonosScreenState();
}

class _HistorialAbonosScreenState extends State<HistorialAbonosScreen> {
  List<Abono> _abonos = const [];

  /// Copia del credito releida del almacen local en cada carga: asi el saldo y
  /// los importes reflejan lo que llega con la sincronizacion, sin quedarse con
  /// el objeto que se paso al abrir la vista.
  late Credito _credito;

  String _nombreCliente = '---';
  bool _primero = true;

  /// Ruta de la que es el credito mostrado; si cambia se cierra la vista
  /// (el historial es de un credito de la ruta anterior).
  int? _idRuta;

  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void initState() {
    super.initState();
    _credito = widget.credito;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    final idRutaActual = estado.ruta?.idRuta;

    if (_primero) {
      _primero = false;
      _idRuta = idRutaActual;
      _cargar();
    } else if (_idRuta != idRutaActual) {
      // Cambio la ruta: si la nueva ruta no es la del credito mostrado, se deja
      // la pantalla tal cual pero vacia (sin cliente, abonos ni totales) para
      // no mostrar datos que pertenecen a otra ruta.
      _idRuta = idRutaActual;
      _credito = const Credito(idCredito: 0, idCliente: 0, idRuta: 0);
      _abonos = const [];
      _nombreCliente = '---';
      _cargar();
    } else if ((_descargandoPrev && !estado.descargando) ||
        (_sincronizandoPrev && !estado.sincronizando)) {
      // Termino una sincronizacion: se refresca el historial con lo que llego.
      _cargar();
    }
    _descargandoPrev = estado.descargando;
    _sincronizandoPrev = estado.sincronizando;
  }

  /// Relee el credito, sus abonos y su cliente desde el almacen local.
  ///
  /// La lectura es local (rapida) y nunca bloquea la pantalla con un spinner:
  /// si falla, se conserva lo que ya estaba en memoria para no dejar la vista
  /// colgada "cargando".
  Future<void> _cargar() async {
    try {
      final estado = AppScope.of(context);

      // El credito mostrado pertenece a una ruta concreta. Si la ruta activa ya
      // no es esa, la pantalla queda vacia (sin cliente, abonos ni totales) en
      // vez de mostrar datos que corresponden a otra ruta.
      final esDeRutaActual = widget.credito.idCredito > 0 &&
          widget.credito.idRuta == estado.ruta?.idRuta;

      // Se relee el credito del almacen local para reflejar los cambios que
      // llegan con la sincronizacion (por ejemplo, un abono eliminado o su
      // saldo ya recalculado). Si no se encuentra, se usa el que se paso.
      var credito = esDeRutaActual
          ? widget.credito
          : const Credito(idCredito: 0, idCliente: 0, idRuta: 0);
      if (credito.idCredito > 0) {
        credito = (await estado.creditoPorId(credito.idCredito)) ?? credito;
      }

      final abonos = credito.idCredito == 0
          ? const <Abono>[]
          : await estado.abonos(idCredito: credito.idCredito);
      Cliente? cliente;
      if (credito.idCliente > 0) {
        cliente = await estado.clientePorId(credito.idCliente);
      }

      // Orden cronologico ascendente (desembolso primero, luego abonos), igual
      // que el web (`orderBy fecha_pago asc`).
      final ordenados = [...abonos]..sort((a, b) {
          final fa = a.fechaPago;
          final fb = b.fechaPago;
          if (fa == null && fb == null) return 0;
          if (fa == null) return -1;
          if (fb == null) return 1;
          final cmp = fa.compareTo(fb);
          if (cmp != 0) return cmp;
          return (a.idAbono ?? 0).compareTo(b.idAbono ?? 0);
        });

      if (!mounted) return;
      setState(() {
        _credito = credito;
        _abonos = ordenados;
        _nombreCliente =
            cliente?.etiqueta ?? credito.clienteNombre ?? '---';
      });
    } catch (_) {
      // Se mantiene lo que ya estaba en memoria.
    }
  }

  // ---------------------------------------------------------------------------
  // Calculos (port de `calcularSaldoHasta` del web)
  // ---------------------------------------------------------------------------

  /// Suma de los abonos que NO son devolucion.
  double get _totalAbonos => _abonos
      .where((a) => !a.esDevolucion)
      .fold<double>(0, (suma, a) => suma + a.montoAbono);

  /// Cantidad de abonos que NO son devolucion.
  int get _contadorAbonos => _abonos.where((a) => !a.esDevolucion).length;

  /// Monto total del credito con intereses: valor * (1 + %interes/100).
  double get _montoConIntereses {
    final c = _credito;
    return c.valorCredito * (1 + (c.porcentajeInteres / 100));
  }

  /// Saldo del abono en la posicion [indice] de [_abonos].
  double _saldoAbono(int indice) {
    final c = _credito;
    if (c.esAdicional) {
      // Abonos posteriores (no devolucion) se suman al saldo base.
      final posteriores = _abonos
          .skip(indice + 1)
          .where((a) => !a.esDevolucion)
          .fold<double>(0, (suma, a) => suma + a.montoAbono);
      return c.saldoActual + posteriores;
    }
    // Abonos hasta este (no devolucion) se restan del total con intereses.
    final hasta = _abonos
        .take(indice + 1)
        .where((a) => !a.esDevolucion)
        .fold<double>(0, (suma, a) => suma + a.montoAbono);
    return _montoConIntereses - c.descuentoAplicado - hasta;
  }

  /// Tipos de concepto distintos, unidos con ", " (igual al GROUP_CONCAT).
  String? _tiposConcepto(Abono abono) {
    final tipos = <String>[];
    for (final concepto in abono.conceptos) {
      final tipo = concepto.tipoConcepto.trim();
      if (tipo.isNotEmpty && !tipos.contains(tipo)) tipos.add(tipo);
    }
    return tipos.isEmpty ? null : tipos.join(', ');
  }

  /// Comentarios (referencias) distintos unidos con " | " (GROUP_CONCAT).
  String? _referencia(Abono abono) {
    final refs = <String>[];
    for (final concepto in abono.conceptos) {
      final ref = concepto.referencia?.trim();
      if (ref != null && ref.isNotEmpty && !refs.contains(ref)) refs.add(ref);
    }
    return refs.isEmpty ? null : refs.join(' | ');
  }

  String _fecha(String? valor, {bool conHora = false}) {
    final d = Fechas.parsear(valor);
    if (d == null) return '--';
    return DateFormat(conHora ? 'dd/MM/yyyy - HH:mm' : 'dd/MM/yyyy')
        .format(d.toLocal());
  }

  // ---------------------------------------------------------------------------
  // Build
  // ---------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Historial de Abonos'),
        actions: const [
          ChipRuta(),
          SizedBox(width: 4),
          BotonSync(),
          BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(),
      body: ListView(
        padding: EdgeInsets.zero,
        children: [
          _banner(),
          Padding(
            padding: const EdgeInsets.all(16),
            child: _hayRegistros ? _contenido() : _vacio(),
          ),
        ],
      ),
    );
  }

  bool get _hayRegistros =>
      _credito.idCredito > 0 || _abonos.isNotEmpty;

  Widget _banner() {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(16),
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
          colors: [Color(0xFF4A90E2), Color(0xFF357ABD)],
        ),
      ),
      child: Column(
        children: [
          const Text(
            'Historial de Abonos',
            style: TextStyle(
              color: Colors.white,
              fontSize: 17,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            'Cliente: $_nombreCliente',
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 14,
              height: 1.2,
            ),
          ),
        ],
      ),
    );
  }

  Widget _contenido() {
    final c = AppColors.of(context);
    final tarjetas = <Widget>[];

    // Desembolso del credito (tipo_registro = 'credito').
    if (_credito.idCredito > 0) {
      tarjetas.add(_tarjetaDesembolso());
    }

    // Abonos, numerados en orden cronologico.
    var numero = 0;
    for (var i = 0; i < _abonos.length; i++) {
      numero++;
      tarjetas.add(_tarjetaAbono(_abonos[i], i, numero));
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ...tarjetas,
        const SizedBox(height: 4),
        _total('Total Abonos ($_contadorAbonos):', Moneda.formatear(_totalAbonos),
            c.verde),
        _total('Saldo Actual:', Moneda.formatear(_credito.saldoActual),
            c.rojo),
      ],
    );
  }

  Widget _vacio() {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 48),
      child: Column(
        children: [
          const Text('📄', style: TextStyle(fontSize: 48)),
          const SizedBox(height: 16),
          Text(
            'Sin historial de abonos',
            style: TextStyle(
              color: c.texto,
              fontSize: 18,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 8),
          Text(
            'Este cliente no tiene abonos registrados.',
            textAlign: TextAlign.center,
            style: TextStyle(color: c.label, fontSize: 14),
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjetas
  // ---------------------------------------------------------------------------

  Widget _tarjeta({required Widget header, required Widget body}) {
    final c = AppColors.of(context);
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        boxShadow: [
          BoxShadow(color: c.sombra, offset: const Offset(0, 2), blurRadius: 8),
        ],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [header, body],
      ),
    );
  }

  Widget _headerTarjeta({required Widget izquierda, required Widget derecha}) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      decoration: BoxDecoration(
        color: c.tarjetaSuave,
        border: Border(bottom: BorderSide(color: c.borde)),
      ),
      child: Row(
        children: [
          Expanded(child: izquierda),
          const SizedBox(width: 8),
          derecha,
        ],
      ),
    );
  }

  /// Desembolso del credito: concepto "Capital + Interes" y monto en rojo.
  Widget _tarjetaDesembolso() {
    final c = AppColors.of(context);
    final credito = _credito;
    final header = _headerTarjeta(
      izquierda: Text(
        'Capital + Interés',
        style: TextStyle(
          color: c.texto,
          fontSize: 14,
          fontWeight: FontWeight.w600,
        ),
      ),
      derecha: Text(
        'S/${Moneda.plano(_montoConIntereses)}',
        style: const TextStyle(
          color: Color(0xFFE74C3C),
          fontSize: 15,
          fontWeight: FontWeight.w700,
        ),
      ),
    );

    final body = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            _fecha(credito.fechaCredito),
            style: TextStyle(color: c.label, fontSize: 12),
          ),
          const SizedBox(height: 4),
          _infoFila(
            'Usuario',
            credito.usuarioCreador?.isNotEmpty == true
                ? credito.usuarioCreador!
                : 'Sin usuario',
          ),
        ],
      ),
    );

    return _tarjeta(header: header, body: body);
  }

  /// Abono completo, con su saldo, tipo de pago, usuario, fechas y comentario.
  Widget _tarjetaAbono(Abono abono, int indice, int numero) {
    final c = AppColors.of(context);
    final header = _headerTarjeta(
      izquierda: Row(
        children: [
          Text(
            'Abono $numero',
            style: TextStyle(
              color: c.texto,
              fontSize: 14,
              fontWeight: FontWeight.w600,
            ),
          ),
          if (abono.esDevolucion) ...[
            const SizedBox(width: 6),
            const Text(
              '(Devolución)',
              style: TextStyle(color: Color(0xFFE74C3C), fontSize: 12),
            ),
          ],
        ],
      ),
      derecha: Text(
        'S/${Moneda.plano(abono.montoAbono)}',
        style: const TextStyle(
          color: Color(0xFF27AE60),
          fontSize: 15,
          fontWeight: FontWeight.w700,
        ),
      ),
    );

    final tipos = _tiposConcepto(abono);
    final referencia = _referencia(abono) ?? abono.observaciones;

    final body = Padding(
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          _saldoFila(_saldoAbono(indice)),
          if (tipos != null) _infoFila('Tipo de Pago:', tipos),
          _infoFila(
            'Usuario',
            abono.usuarioNombre?.isNotEmpty == true
                ? abono.usuarioNombre!
                : 'Sin usuario',
          ),
          _infoFila('Fecha', _fecha(abono.fechaPago?.toIso8601String(), conHora: true)),
          _infoFila('Segunda Fecha', _fecha(abono.segundaFecha)),
          _infoFila(
            'Comentario',
            (referencia != null && referencia.trim().isNotEmpty)
                ? referencia.trim()
                : '--',
          ),
        ],
      ),
    );

    return _tarjeta(header: header, body: body);
  }

  /// Fila "Saldo" destacada (fondo azul claro, igual al web).
  Widget _saldoFila(double saldo) {
    final c = AppColors.of(context);
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.all(8),
      decoration: BoxDecoration(
        color: c.esOscuro ? const Color(0xFF1E3A8A) : const Color(0xFFE8F4FD),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(
            'Saldo',
            style: TextStyle(
              color: c.esOscuro ? const Color(0xFF94A3B8) : const Color(0xFF7F8C8D),
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
          Text(
            'S/${Moneda.plano(saldo)}',
            style: TextStyle(
              color: c.esOscuro ? const Color(0xFF60A5FA) : const Color(0xFF2980B9),
              fontSize: 14,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }

  Widget _infoFila(String etiqueta, String valor) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            etiqueta,
            style: TextStyle(
              color: c.label,
              fontSize: 13,
              fontWeight: FontWeight.w500,
            ),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              valor,
              textAlign: TextAlign.right,
              style: TextStyle(
                color: c.texto,
                fontSize: 13,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Franja de total (Total Abonos / Saldo Actual), igual a `.total-section`.
  Widget _total(String etiqueta, String valor, Color color) {
    final c = AppColors.of(context);
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        boxShadow: [
          BoxShadow(color: c.sombra, offset: const Offset(0, 2), blurRadius: 8),
        ],
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Expanded(
            child: Text(
              etiqueta,
              style: TextStyle(
                color: c.label,
                fontSize: 15,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          Text(
            valor,
            style: TextStyle(
              color: color,
              fontSize: 20,
              fontWeight: FontWeight.w700,
            ),
          ),
        ],
      ),
    );
  }
}
