import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../models/yape_cliente.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'cliente_form_screen.dart';
import 'crear_credito_screen.dart';
import 'historial_abonos_screen.dart';

/// Lista de creditos de la ruta seleccionada.
///
/// Es el port fiel de la cabecera + listado movil del web
/// (`header.blade.php` + `list-creditos-responsive.blade.php`): selector de
/// cliente con navegacion, filtro de fecha, panel de informacion del cliente
/// desplegable (cerrado por defecto), pestañas Créditos / Cancelados y las
/// acciones del credito segun los permisos del rol.
class CreditosScreen extends StatefulWidget {
  const CreditosScreen({super.key});

  @override
  State<CreditosScreen> createState() => _CreditosScreenState();
}

class _CreditosScreenState extends State<CreditosScreen> {
  /// Todos los creditos de la ruta (activos y cancelados).
  List<Credito> _creditos = const [];

  /// Todos los abonos de la ruta (para la fila "Abonos" y la pestaña Cancelados).
  List<Abono> _abonos = const [];

  /// "Yapes del día" de la ruta (para el selector de nombre Yape en las acciones).
  List<YapeCliente> _yapes = const [];

  final Map<int, Cliente> _clientesPorId = {};

  /// Cliente elegido en el selector. `null` = todos los clientes de la ruta.
  Cliente? _clienteSel;

  /// Panel de informacion del cliente (cerrado por defecto, como el web).
  bool _infoAbierta = false;

  /// 'creditos' o 'cancelados'.
  String _tab = 'creditos';

  // Filtro de fecha (aplica cuando NO hay cliente elegido).
  DateTime _desde = DateTime.now();
  DateTime _hasta = DateTime.now();
  String _periodo = 'hoy';

  int? _idRuta;

  // Para recargar la lista cuando termina una descarga o sincronizacion en
  // segundo plano, de modo que los datos recien bajados aparezcan solos.
  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    final idActual = estado.ruta?.idRuta;

    if (_idRuta != idActual) {
      // Cambio de ruta: se recarga con los creditos de la ruta nueva.
      _idRuta = idActual;
      _creditos = const [];
      _abonos = const [];
      _yapes = const [];
      _clientesPorId.clear();
      _clienteSel = null;
      _cargar();
    } else if ((_descargandoPrev && !estado.descargando) ||
        (_sincronizandoPrev && !estado.sincronizando)) {
      _cargar();
    }

    _descargandoPrev = estado.descargando;
    _sincronizandoPrev = estado.sincronizando;
  }

  /// Lee los creditos, clientes, abonos y yapes del almacen local sin bloquear
  /// la pantalla con un spinner. Si falla, se conserva lo que ya estaba.
  Future<void> _cargar() async {
    try {
      final estado = AppScope.of(context);
      final creditos = await estado.creditosDeRuta();
      final clientes = await estado.clientesDeRuta();
      final abonos = await estado.abonos();
      final yapes = await estado.yapesDeRuta();
      if (!mounted) return;

      _clientesPorId
        ..clear()
        ..addEntries(clientes.map((c) => MapEntry(c.idCliente, c)));

      setState(() {
        _creditos = creditos;
        _abonos = abonos;
        _yapes = yapes;
        if (_clienteSel != null &&
            !_clientesPorId.containsKey(_clienteSel!.idCliente)) {
          _clienteSel = null;
        }
      });
    } catch (_) {
      // Se mantiene la lista anterior.
    }
  }

  Future<void> _recargar() async {
    await _cargar();
  }

  /// Igual que el menu: sin permisos cargados se asume que si puede.
  bool _puede(AppState estado, String permiso) {
    final usuario = estado.usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  // ---------------------------------------------------------------------------
  // Datos derivados
  // ---------------------------------------------------------------------------

  /// Clientes de la ruta ordenados por `id_cliente`, igual que el header web.
  List<Cliente> get _clientesOrden => _clientesPorId.values.toList()
    ..sort((a, b) => a.idCliente.compareTo(b.idCliente));

  /// Credito activo (con saldo pendiente) de un cliente, o `null`.
  Credito? _creditoActivoDe(int idCliente) {
    for (final credito in _creditos) {
      if (credito.idCliente == idCliente && credito.saldoActual > 0) {
        return credito;
      }
    }
    return null;
  }

  Credito? get _creditoActivoCliente {
    final cliente = _clienteSel;
    if (cliente == null) return null;
    return _creditoActivoDe(cliente.idCliente);
  }

  bool _enRangoFecha(String? fecha) {
    final f = Fechas.parsear(fecha);
    if (f == null) return false;
    final dia = DateTime(f.year, f.month, f.day);
    final d = DateTime(_desde.year, _desde.month, _desde.day);
    final h = DateTime(_hasta.year, _hasta.month, _hasta.day);
    return !dia.isBefore(d) && !dia.isAfter(h);
  }

  /// Un credito esta "cancelado en el rango" cuando su saldo llego a cero por
  /// un abono del rango (misma regla que la vista `cancelados_hoy` del web).
  bool _canceladoEnRango(Credito credito) {
    if (credito.saldoActual > 0) return false;
    for (final abono in _abonos) {
      if (abono.idCredito != credito.idCredito || abono.esDevolucion) continue;
      if (abono.saldoAnterior <= 0 || abono.saldoPosterior > 0) continue;
      final fecha = abono.fechaPago;
      if (fecha == null) continue;
      final dia = DateTime(fecha.year, fecha.month, fecha.day);
      final d = DateTime(_desde.year, _desde.month, _desde.day);
      final h = DateTime(_hasta.year, _hasta.month, _hasta.day);
      if (!dia.isBefore(d) && !dia.isAfter(h)) return true;
    }
    return false;
  }

  /// Lista mostrada: si hay cliente elegido se muestran SOLO sus creditos (sin
  /// filtro de fecha, igual que el web); si no, todos los de la ruta dentro del
  /// rango de fechas. Luego se filtra por la pestaña activa.
  List<Credito> get _listado {
    final cliente = _clienteSel;
    Iterable<Credito> base;
    if (cliente != null) {
      base = _creditos.where((c) => c.idCliente == cliente.idCliente);
    } else {
      base = _creditos.where((c) => _enRangoFecha(c.fechaCredito));
    }
    if (_tab == 'cancelados') {
      base = base.where(_canceladoEnRango);
    } else {
      base = base.where((c) => c.saldoActual > 0);
    }
    final lista = base.toList()
      ..sort((a, b) => b.idCredito.compareTo(a.idCredito));
    return lista;
  }

  int get _totalCancelados {
    final cliente = _clienteSel;
    final base = cliente != null
        ? _creditos.where((c) => c.idCliente == cliente.idCliente)
        : _creditos.where((c) => _enRangoFecha(c.fechaCredito));
    return base.where(_canceladoEnRango).length;
  }

  // ---------------------------------------------------------------------------
  // Selector de cliente
  // ---------------------------------------------------------------------------

  void _navegarCliente(int paso) {
    final lista = _clientesOrden;
    if (lista.isEmpty) return;
    final actual = _clienteSel;
    if (actual == null) {
      setState(() => _clienteSel = paso > 0 ? lista.first : lista.last);
      return;
    }
    final indice = lista.indexWhere((c) => c.idCliente == actual.idCliente);
    final nuevo = indice + paso;
    if (nuevo < 0 || nuevo >= lista.length) return;
    setState(() {
      _clienteSel = lista[nuevo];
      _infoAbierta = false;
    });
  }

  Future<void> _abrirSelectorCliente() async {
    final c = AppColors.of(context);
    final media = MediaQuery.of(context);
    // La hoja arranca justo debajo del AppBar (la "linea dorada" de la
    // referencia): la barra superior queda visible y la lista ocupa el resto.
    final altoHoja = media.size.height - media.padding.top - kToolbarHeight;
    final activos = <int, Credito>{};
    for (final credito in _creditos) {
      if (credito.saldoActual <= 0) continue;
      activos.putIfAbsent(credito.idCliente, () => credito);
    }
    final elegido = await showModalBottomSheet<int>(
      context: context,
      isScrollControlled: true,
      backgroundColor: c.tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _SelectorClienteSheet(
        clientes: _clientesOrden,
        activos: activos,
        seleccionado: _clienteSel?.idCliente,
        altoMax: altoHoja,
      ),
    );
    if (elegido == null || !mounted) return;
    setState(() {
      _clienteSel =
          elegido == 0 ? null : _clientesPorId[elegido];
      _infoAbierta = false;
    });
  }

  Future<void> _abrirFiltroFecha() async {
    final c = AppColors.of(context);
    final resultado = await showModalBottomSheet<_FiltroFechaResult>(
      context: context,
      backgroundColor: c.tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) =>
          _FiltroFechaSheet(periodo: _periodo, desde: _desde, hasta: _hasta),
    );
    if (resultado == null || !mounted) return;
    setState(() {
      _periodo = resultado.periodo;
      _desde = resultado.desde;
      _hasta = resultado.hasta;
    });
  }

  void _limpiar() {
    setState(() {
      _clienteSel = null;
      _infoAbierta = false;
      _periodo = 'hoy';
      final hoy = DateTime.now();
      _desde = DateTime(hoy.year, hoy.month, hoy.day);
      _hasta = _desde;
    });
  }

  // ---------------------------------------------------------------------------
  // Acciones
  // ---------------------------------------------------------------------------

  Future<void> _abrirHistorial(Credito credito) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HistorialAbonosScreen(credito: credito)),
    );
    if (mounted) await _recargar();
  }

  Future<void> _crearCredito({int? idCliente, bool esAdicional = false}) async {
    final creado = await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => CrearCreditoScreen(
          idCliente: idCliente,
          esAdicional: esAdicional,
        ),
      ),
    );
    if (creado == true && mounted) await _recargar();
  }

  Future<void> _editarCliente(Cliente cliente) async {
    final guardado = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => ClienteFormScreen(cliente: cliente)),
    );
    if (guardado == true && mounted) await _recargar();
  }

  /// Abre el formulario de credito precargado con los datos del credito activo
  /// (modo edicion). Por ahora solo muestra el formulario.
  Future<void> _editarCredito(Credito credito) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => CrearCreditoScreen(credito: credito)),
    );
    if (mounted) await _recargar();
  }

  Future<void> _eliminarCredito(Credito credito) async {
    final c = AppColors.of(context);
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Eliminar Crédito'),
        content: Text(
          '¿Eliminar el crédito #${credito.idCredito} de '
          '${_nombreDeCliente(credito.idCliente, credito.clienteNombre)}?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: c.rojo),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Eliminar'),
          ),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;
    final estado = AppScope.of(context);
    try {
      await estado.eliminarCredito(credito.idCredito);
      if (!mounted) return;
      _avisar('Crédito eliminado correctamente.');
      await _recargar();
    } catch (e) {
      if (mounted) _avisar('No se pudo eliminar: $e', error: true);
    }
  }

  Future<void> _cancelarCredito(Credito credito) async {
    final c = AppColors.of(context);
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Cancelar Crédito'),
        content: Text(
          'Se cancelará el crédito #${credito.idCredito} dejando el saldo en '
          'cero (registra el abono "Cancelado"). ¿Continuar?',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('No'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(backgroundColor: c.rojo),
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Sí, cancelar'),
          ),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;
    final estado = AppScope.of(context);
    try {
      await estado.cancelarCredito(credito.idCredito);
      if (!mounted) return;
      _avisar('Crédito cancelado correctamente.');
      await _recargar();
    } catch (e) {
      if (mounted) _avisar('No se pudo cancelar: $e', error: true);
    }
  }

  Future<void> _comprobantes(Credito credito) async {
    final c = AppColors.of(context);
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      backgroundColor: c.tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _ComprobantesSheet(estado: AppScope.of(context), idCredito: credito.idCredito),
    );
  }

  /// Bajo Cuenta / Renovación: formulario con los mismos datos del modal web
  /// (nuevo monto, descuento, interés, días, fechas y medios de pago).
  Future<void> _bajoCuentaORenovar(Credito credito, {required bool esRenovacion}) async {
    final c = AppColors.of(context);
    final nombresYape = _yapes
        .where((y) => y.idCliente == credito.idCliente && (y.nombre ?? '').isNotEmpty)
        .map((y) => y.nombre!)
        .toSet()
        .toList();

    // Total de abonos del crédito (fila "Abonos" del modal web).
    final abonosTotal = _abonos
        .where((a) => a.idCredito == credito.idCredito)
        .fold<double>(0, (suma, a) => suma + a.montoAbono);

    final payload = await showModalBottomSheet<Map<String, dynamic>>(
      context: context,
      isScrollControlled: true,
      backgroundColor: c.tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _FormAccionCredito(
        credito: credito,
        clienteNombre: _nombreDeCliente(credito.idCliente, credito.clienteNombre),
        esRenovacion: esRenovacion,
        nombresYape: nombresYape,
        abonosTotal: abonosTotal,
      ),
    );
    if (payload == null || !mounted) return;

    final estado = AppScope.of(context);
    try {
      if (esRenovacion) {
        await estado.renovarCredito(credito.idCredito, payload);
      } else {
        await estado.bajoCuentaCredito(credito.idCredito, payload);
      }
      if (!mounted) return;
      _avisar(esRenovacion
          ? 'Crédito renovado correctamente.'
          : 'Bajo cuenta procesado correctamente.');
      await _recargar();
    } catch (e) {
      if (mounted) _avisar('No se pudo procesar: $e', error: true);
    }
  }

  void _avisar(String mensaje, {bool error = false}) {
    final c = AppColors.of(context);
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(
        content: Text(mensaje),
        backgroundColor: error ? c.rojo : null,
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Build
  // ---------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Créditos'),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) await _recargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'creditos'),
      body: Column(
        children: [
          if (estado.descargando) const LinearProgressIndicator(),
          if (estado.avisoSync != null)
            Container(
              width: double.infinity,
              color: const Color(0xFFFFF3E0),
              padding: const EdgeInsets.all(12),
              child: Text(estado.avisoSync!,
                  style: const TextStyle(color: Color(0xFF8D4E00))),
            ),
          Expanded(
            child: RefreshIndicator(
              onRefresh: () async {
                await AppScope.of(context).descargar();
                if (mounted) await _recargar();
              },
              child: ListView(
                padding: const EdgeInsets.fromLTRB(12, 12, 12, 24),
                children: [
                  _selectorCliente(),
                  _filtroFecha(),
                  if (_clienteSel != null) _cabeceraCliente(),
                  _tabs(),
                  ..._cuerpo(),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Selector de cliente (◀ ▶ + desplegable)
  // ---------------------------------------------------------------------------

  Widget _selectorCliente() {
    final c = AppColors.of(context);
    final seleccionado = _clienteSel;
    final sinCredito = seleccionado != null &&
        _creditoActivoDe(seleccionado.idCliente) == null;

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        boxShadow: const [
          BoxShadow(color: Color(0x141F2937), offset: Offset(0, 3), blurRadius: 10),
        ],
      ),
      child: Column(
        children: [
          Text(
            'Seleccionar Cliente',
            style: TextStyle(
              color: c.label,
              fontSize: 14,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 8),
          Row(
            children: [
              _flechaNav(Icons.chevron_left, () => _navegarCliente(-1)),
              const SizedBox(width: 8),
              Expanded(
                child: Material(
                  color: c.tarjeta,
                  borderRadius: BorderRadius.circular(10),
                  child: InkWell(
                    borderRadius: BorderRadius.circular(10),
                    onTap: _abrirSelectorCliente,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                      decoration: BoxDecoration(
                        border: Border.all(color: c.borde),
                        borderRadius: BorderRadius.circular(10),
                      ),
                      child: Row(
                        children: [
                          Expanded(
                            child: Text(
                              seleccionado == null
                                  ? '-- Seleccionar --'
                                  : seleccionado.etiqueta,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(
                                color: seleccionado == null
                                    ? c.label
                                    : (sinCredito
                                        ? const Color(0xFFB91C1C)
                                        : c.texto),
                                fontSize: 14,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                          Icon(Icons.keyboard_arrow_down, size: 18, color: c.label),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              _flechaNav(Icons.chevron_right, () => _navegarCliente(1)),
            ],
          ),
        ],
      ),
    );
  }

  Widget _flechaNav(IconData icono, VoidCallback onTap) {
    final c = AppColors.of(context);
    return Material(
      color: c.tarjetaSuave,
      borderRadius: BorderRadius.circular(8),
      child: InkWell(
        borderRadius: BorderRadius.circular(8),
        onTap: onTap,
        child: SizedBox(
          width: 42,
          height: 42,
          child: Icon(icono, color: c.texto),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Filtro de fecha
  // ---------------------------------------------------------------------------

  Widget _filtroFecha() {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        children: [
          Expanded(
            child: Material(
              color: c.tarjeta,
              borderRadius: BorderRadius.circular(12),
              child: InkWell(
                borderRadius: BorderRadius.circular(12),
                onTap: _abrirFiltroFecha,
                child: Container(
                  height: 44,
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  decoration: BoxDecoration(
                    border: Border.all(color: c.borde),
                    borderRadius: BorderRadius.circular(12),
                  ),
                  child: Row(
                    children: [
                      Icon(Icons.calendar_today_outlined, size: 16, color: c.azulTexto),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          _etiquetaFiltro,
                          style: TextStyle(
                            color: c.texto,
                            fontSize: 13,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                      Icon(Icons.keyboard_arrow_down, size: 18, color: c.label),
                    ],
                  ),
                ),
              ),
            ),
          ),
          if (_clienteSel != null) ...[
            const SizedBox(width: 8),
            Material(
              color: const Color(0xFF6B7280),
              borderRadius: BorderRadius.circular(8),
              child: InkWell(
                borderRadius: BorderRadius.circular(8),
                onTap: _limpiar,
                child: const SizedBox(
                  height: 44,
                  child: Padding(
                    padding: EdgeInsets.symmetric(horizontal: 14),
                    child: Center(
                      child: Text(
                        'Limpiar',
                        style: TextStyle(
                          color: Colors.white,
                          fontSize: 13,
                          fontWeight: FontWeight.w700,
                        ),
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ],
        ],
      ),
    );
  }

  static const List<String> _mesesCortos = [
    'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun',
    'Jul', 'Ago', 'Set', 'Oct', 'Nov', 'Dic',
  ];

  static String _etiquetaDia(DateTime fecha) =>
      '${fecha.day} ${_mesesCortos[fecha.month - 1]} ${fecha.year}';

  String get _etiquetaFiltro =>
      '${_etiquetaDia(_desde)} - ${_etiquetaDia(_hasta)}';

  // ---------------------------------------------------------------------------
  // Cabecera del cliente (nombre + Acciones + información desplegable)
  // ---------------------------------------------------------------------------

  Widget _cabeceraCliente() {
    final c = AppColors.of(context);
    final estado = AppScope.of(context);
    final cliente = _clienteSel!;
    final activo = _creditoActivoCliente;

    // Botones segun los permisos del rol, igual que el header web
    // (`@can('update', $cliente)` y `@can('update', $creditoActivo)`).
    final puedeEditarCliente = _puede(estado, 'Actualizar Clientes');
    final puedeEditarCredito = _puede(estado, 'Actualizar Creditos');

    final nombre = Text(
      cliente.etiqueta,
      style: TextStyle(
        color: c.texto,
        fontSize: 20,
        fontWeight: FontWeight.w900,
        height: 1.15,
      ),
    );

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        boxShadow: const [
          BoxShadow(color: Color(0x141F2937), offset: Offset(0, 3), blurRadius: 10),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
            child: activo != null
                // Nombre + "Editar Cliente" / "Editar Crédito" / "Acciones" en
                // la misma linea (igual que el header web).
                ? Row(
                    children: [
                      Expanded(child: nombre),
                      const SizedBox(width: 8),
                      if (puedeEditarCliente) ...[
                        _botonCabecera(
                          'Editar Cliente',
                          colorTexto: c.texto,
                          borde: c.borde,
                          onTap: () => _editarCliente(cliente),
                        ),
                        const SizedBox(width: 6),
                      ],
                      if (puedeEditarCredito) ...[
                        _botonCabecera(
                          'Editar Crédito',
                          fondo: const Color(0xFF2563EB),
                          colorTexto: Colors.white,
                          onTap: () => _editarCredito(activo),
                        ),
                        const SizedBox(width: 6),
                      ],
                      _menuAcciones(activo),
                    ],
                  )
                : Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      nombre,
                      _botonesCrear(cliente),
                    ],
                  ),
          ),
          // Panel de informacion desplegable (cerrado por defecto).
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                InkWell(
                  onTap: () => setState(() => _infoAbierta = !_infoAbierta),
                  child: Padding(
                    padding: const EdgeInsets.symmetric(vertical: 6),
                    child: Text(
                      _infoAbierta
                          ? '▲ Ocultar información'
                          : '▼ Ver información del cliente',
                      style: TextStyle(
                        color: c.azulTexto,
                        fontSize: 14,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                ),
                if (_infoAbierta) _infoCliente(cliente),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Botones del header web cuando el cliente no tiene crédito activo:
  /// "Editar Cliente", "Crear Crédito" y "Adicional" (este último abre el
  /// formulario marcado como crédito adicional, igual que `?tipo=adicional`).
  Widget _botonesCrear(Cliente cliente) {
    final estado = AppScope.of(context);
    final puedeEditarCliente = _puede(estado, 'Actualizar Clientes');
    return Padding(
      padding: const EdgeInsets.only(top: 10),
      child: Wrap(
        alignment: WrapAlignment.end,
        spacing: 8,
        runSpacing: 8,
        children: [
          if (puedeEditarCliente)
            _botonMini('Editar Cliente', const Color(0xFF6B7280),
                () => _editarCliente(cliente)),
          _botonMini('Crear Crédito', const Color(0xFF2563EB),
              () => _crearCredito(idCliente: cliente.idCliente)),
          _botonMini('Adicional', const Color(0xFFCA8A04),
              () => _crearCredito(idCliente: cliente.idCliente, esAdicional: true)),
        ],
      ),
    );
  }

  Widget _menuAcciones(Credito activo) {
    final c = AppColors.of(context);
    return PopupMenuButton<String>(
      onSelected: (valor) {
        switch (valor) {
          case 'nuevo':
            _crearCredito(idCliente: activo.idCliente);
            break;
          case 'bajo':
            _bajoCuentaORenovar(activo, esRenovacion: false);
            break;
          case 'cancelar':
            _cancelarCredito(activo);
            break;
          case 'renovar':
            _bajoCuentaORenovar(activo, esRenovacion: true);
            break;
        }
      },
      itemBuilder: (_) => const [
        PopupMenuItem(value: 'bajo', child: Text('Bajo Cuenta')),
        PopupMenuItem(value: 'cancelar', child: Text('Cancelado')),
        PopupMenuItem(value: 'renovar', child: Text('Renovación')),
      ],
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
        decoration: BoxDecoration(
          border: Border.all(color: c.borde),
          borderRadius: BorderRadius.circular(8),
          color: c.tarjeta,
        ),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: [
            Text(
              'Acciones',
              style: TextStyle(
                color: c.texto,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
            Icon(Icons.keyboard_arrow_down, size: 18, color: c.label),
          ],
        ),
      ),
    );
  }

  Widget _infoCliente(Cliente cliente) {
    final c = AppColors.of(context);
    final oscuro = c.esOscuro;
    final labelColor = oscuro ? const Color(0xFFCBD5E1) : const Color(0xFF374151);
    final valueColor = oscuro ? const Color(0xFFF1F5F9) : const Color(0xFF111827);

    Widget campo(String etiqueta, String? valor, {Widget? valorWidget}) {
      return Padding(
        padding: const EdgeInsets.only(bottom: 10),
        child: RichText(
          text: TextSpan(
            style: TextStyle(fontSize: 13, color: valueColor),
            children: [
              TextSpan(
                text: '$etiqueta: ',
                style: TextStyle(color: labelColor, fontWeight: FontWeight.w700),
              ),
              if (valorWidget == null)
                TextSpan(text: (valor == null || valor.isEmpty) ? '—' : valor),
            ],
          ),
        ),
      );
    }

    return Container(
      margin: const EdgeInsets.only(top: 6),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: c.tarjeta,
        border: Border.all(color: c.bordeFuerte),
        borderRadius: BorderRadius.circular(10),
        boxShadow: const [
          BoxShadow(color: Color(0x14000000), offset: Offset(0, 2), blurRadius: 8),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: campo('Documento', cliente.numeroDocumento)),
              const SizedBox(width: 10),
              Expanded(child: campo('Celular', cliente.celular)),
            ],
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: campo('Teléfono', cliente.telefono)),
              const SizedBox(width: 10),
              Expanded(child: campo('Dirección', cliente.direccion)),
            ],
          ),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(child: campo('Ciudad', cliente.ciudad)),
              const SizedBox(width: 10),
              Expanded(
                child: Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: RichText(
                    text: TextSpan(
                      style: TextStyle(fontSize: 13, color: valueColor),
                      children: [
                        TextSpan(
                          text: 'Status: ',
                          style: TextStyle(
                              color: labelColor, fontWeight: FontWeight.w700),
                        ),
                        TextSpan(
                          text: cliente.activo ? 'Activo' : 'Inactivo',
                          style: TextStyle(
                            color: cliente.activo
                                ? const Color(0xFF16A34A)
                                : const Color(0xFFDC2626),
                            fontWeight: FontWeight.w800,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Pestañas Créditos / Cancelados
  // ---------------------------------------------------------------------------

  Widget _tabs() {
    final c = AppColors.of(context);
    final estado = AppScope.of(context);
    final puedeCancelados = _puede(estado, 'Ver Creditos Cancelados');

    Widget tab(String valor, String texto) {
      final activo = _tab == valor;
      return Expanded(
        child: Material(
          color: activo ? const Color(0xFF2563EB) : c.tarjeta,
          borderRadius: BorderRadius.circular(10),
          child: InkWell(
            borderRadius: BorderRadius.circular(10),
            onTap: () => setState(() => _tab = valor),
            child: Container(
              height: 42,
              alignment: Alignment.center,
              decoration: BoxDecoration(
                border: Border.all(
                  color: activo ? const Color(0xFF2563EB) : c.borde,
                ),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Text(
                texto,
                style: TextStyle(
                  color: activo ? Colors.white : c.texto,
                  fontSize: 14,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
          ),
        ),
      );
    }

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Row(
        children: [
          tab('creditos', 'Créditos'),
          if (puedeCancelados) ...[
            const SizedBox(width: 8),
            tab('cancelados', 'Cancelados ($_totalCancelados)'),
          ],
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Listado
  // ---------------------------------------------------------------------------

  List<Widget> _cuerpo() {
    final lista = _listado;
    if (lista.isEmpty) {
      return [_vacio()];
    }
    return lista.map(_tarjeta).toList();
  }

  Widget _vacio() {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 40),
      alignment: Alignment.center,
      child: Column(
        children: [
          Icon(Icons.credit_card_outlined, size: 56, color: c.labelTenue),
          const SizedBox(height: 12),
          Text(
            _tab == 'cancelados'
                ? 'Sin créditos cancelados.'
                : 'Sin créditos disponibles.',
            textAlign: TextAlign.center,
            style: TextStyle(color: c.label),
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: () async {
              // Boton explicito de "descargar": baja el historial completo.
              await AppScope.of(context).descargar(forzarCompleto: true);
              if (mounted) await _recargar();
            },
            icon: const Icon(Icons.download_outlined),
            label: const Text('Descargar datos de la ruta'),
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de credito (port de `.credito-item` del web)
  // ---------------------------------------------------------------------------

  Widget _tarjeta(Credito credito) {
    final c = AppColors.of(context);
    final oscuro = c.esOscuro;
    final estado = AppScope.of(context);

    // Igual que el web: el credito esta ACTIVO mientras tenga saldo pendiente.
    final activo = credito.saldoActual > 0;
    final vencida = activo && credito.vencido;
    final diasVencidos = vencida ? credito.diasVencidos : 0;

    final divider = oscuro ? const Color(0xFF374151) : const Color(0xFFF1F5F9);
    final labelColor = oscuro ? const Color(0xFFCBD5E1) : const Color(0xFF64748B);
    final valueColor = oscuro ? const Color(0xFFF1F5F9) : const Color(0xFF0F172A);
    final danger = oscuro ? const Color(0xFFF87171) : const Color(0xFFEF4444);

    final plazo = credito.diasPlazo;
    final direccion = _direccionDe(credito.idCliente);

    // Acciones de la tarjeta segun permisos (mismos criterios del web).
    final tieneAbonos = _abonos.any((a) => a.idCredito == credito.idCredito);

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        // Franja lateral: azul si el credito esta activo, naranja si ya se pago.
        border: Border(
          left: BorderSide(
            color: activo ? const Color(0xFF3B82F6) : const Color(0xFFF97316),
            width: 4,
          ),
        ),
        boxShadow: [
          BoxShadow(
            color: oscuro ? const Color(0x4D000000) : const Color(0x14000000),
            offset: const Offset(0, 2),
            blurRadius: 8,
          ),
        ],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Cabecera: nombre del cliente + direccion + badge ACTIVO / PAGADO.
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            decoration: BoxDecoration(
              color: c.tarjetaSuave,
              border: Border(bottom: BorderSide(color: c.borde)),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        _nombreDeCliente(credito.idCliente, credito.clienteNombre),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: TextStyle(
                          color: c.texto,
                          fontSize: 14,
                          fontWeight: FontWeight.w600,
                        ),
                      ),
                      if (direccion.isNotEmpty) ...[
                        const SizedBox(height: 2),
                        Text(
                          direccion,
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: oscuro
                                ? const Color(0xFF38BDF8)
                                : const Color(0xFF0EA5E9),
                            fontSize: 14,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
                const SizedBox(width: 12),
                _badgeEstado(activo),
              ],
            ),
          ),
          // Cuerpo: las mismas 10 filas que el web, en el mismo orden.
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 12),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _filaCredito('Días Transcurridos',
                    '${_diasTranscurridos(credito.fechaCredito)}',
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Días vencidos', '$diasVencidos',
                    labelColor: labelColor,
                    valueColor: valueColor,
                    divider: divider,
                    colorValor: diasVencidos > 0 ? danger : null),
                _filaCredito('Capital', Moneda.formatear(credito.valorCredito),
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Abonos', Moneda.formatear(_sumaAbonos(credito.idCredito)),
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Saldo', Moneda.formatear(credito.saldoActual),
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Interés %', '${credito.porcentajeInteres.round()} %',
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Tipo',
                    (plazo != null && plazo > 0) ? '$plazo días' : '---',
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Usuario', _usuarioDe(credito),
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Fecha', Fechas.fecha(credito.fechaCredito),
                    labelColor: labelColor, valueColor: valueColor, divider: divider),
                _filaCredito('Entrega', _entregaDe(credito),
                    labelColor: labelColor,
                    valueColor: valueColor,
                    divider: divider,
                    ultima: true),
                // Acciones (separadas por una linea, igual que el web).
                Container(
                  margin: const EdgeInsets.only(top: 12),
                  padding: const EdgeInsets.only(top: 12),
                  decoration: BoxDecoration(
                    border: Border(top: BorderSide(color: c.borde)),
                  ),
                  child: _accionesTarjeta(estado, credito, tieneAbonos),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Botones de la tarjeta: Ver Historial siempre; Eliminar si el rol puede y
  /// el credito no tiene abonos; Ver Comprobantes si tiene fotos.
  Widget _accionesTarjeta(AppState estado, Credito credito, bool tieneAbonos) {
    final acciones = <Widget>[
      _botonAccion(
        texto: 'Ver Historial',
        icono: Icons.menu,
        color: const Color(0xFF3B82F6),
        onTap: () => _abrirHistorial(credito),
      ),
      if (!tieneAbonos && _puede(estado, 'Eliminar Creditos'))
        _botonAccion(
          texto: 'Eliminar',
          icono: Icons.delete_outline,
          color: const Color(0xFFDC2626),
          onTap: () => _eliminarCredito(credito),
        ),
      // Igual que el web: solo si el credito tiene un comprobante (foto). Si el
      // servidor no informo el dato (null) se muestra por compatibilidad.
      if (credito.tieneComprobantes != false)
        _botonAccion(
          texto: 'Ver Comprobantes',
          icono: Icons.receipt_long_outlined,
          color: const Color(0xFF64748B),
          onTap: () => _comprobantes(credito),
        ),
    ];

    if (acciones.length == 1) return acciones.first;
    // Los botones se reparten el ancho disponible (responsivo: todos en una fila).
    return Row(
      children: [
        for (var i = 0; i < acciones.length; i++) ...[
          if (i > 0) const SizedBox(width: 8),
          Expanded(child: acciones[i]),
        ],
      ],
    );
  }

  Widget _botonAccion({
    required String texto,
    required IconData icono,
    required Color color,
    required VoidCallback onTap,
  }) {
    return Material(
      color: color,
      borderRadius: BorderRadius.circular(6),
      child: InkWell(
        borderRadius: BorderRadius.circular(6),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 9),
          child: FittedBox(
            fit: BoxFit.scaleDown,
            child: Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(icono, size: 15, color: Colors.white),
                const SizedBox(width: 6),
                Text(
                  texto,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 12,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// Boton compacto de la cabecera del cliente ("Editar Cliente" / "Editar
  /// Crédito"): opcionalmente con fondo y/o borde, igual que el header web.
  Widget _botonCabecera(
    String texto, {
    required VoidCallback onTap,
    required Color colorTexto,
    Color? fondo,
    Color? borde,
  }) {
    return Material(
      color: fondo ?? Colors.transparent,
      borderRadius: BorderRadius.circular(8),
      child: InkWell(
        borderRadius: BorderRadius.circular(8),
        onTap: onTap,
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
          decoration: BoxDecoration(
            border: borde == null ? null : Border.all(color: borde),
            borderRadius: BorderRadius.circular(8),
          ),
          child: Text(
            texto,
            style: TextStyle(
              color: colorTexto,
              fontSize: 12,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ),
    );
  }

  Widget _botonMini(String texto, Color color, VoidCallback onTap) {
    return Material(
      color: color,
      borderRadius: BorderRadius.circular(8),
      child: InkWell(
        borderRadius: BorderRadius.circular(8),
        onTap: onTap,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
          child: Text(
            texto,
            style: const TextStyle(
              color: Colors.white,
              fontSize: 13,
              fontWeight: FontWeight.w700,
            ),
          ),
        ),
      ),
    );
  }

  /// Fila etiqueta/valor de la tarjeta: etiqueta a la izquierda y valor a la
  /// derecha, con la linea divisoria del web.
  Widget _filaCredito(
    String etiqueta,
    String valor, {
    required Color labelColor,
    required Color valueColor,
    required Color divider,
    Color? colorValor,
    bool ultima = false,
  }) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 4),
      decoration: BoxDecoration(
        border: ultima ? null : Border(bottom: BorderSide(color: divider)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Text(
              etiqueta,
              style: TextStyle(
                color: labelColor,
                fontSize: 14,
                fontWeight: FontWeight.w900,
              ),
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              valor,
              textAlign: TextAlign.right,
              style: TextStyle(
                color: colorValor ?? valueColor,
                fontSize: 18,
                fontWeight: FontWeight.w900,
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Badge ACTIVO / PAGADO de la tarjeta (colores del web).
  Widget _badgeEstado(bool activo) {
    final oscuro = AppColors.of(context).esOscuro;
    final fondo = activo
        ? (oscuro ? const Color(0xFF064E3B) : const Color(0xFFD4EDDA))
        : (oscuro ? const Color(0xFF450A0A) : const Color(0xFFF8D7DA));
    final texto = activo
        ? (oscuro ? const Color(0xFFA7F3D0) : const Color(0xFF155724))
        : (oscuro ? const Color(0xFFFECACA) : const Color(0xFF721C24));
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
      decoration: BoxDecoration(
        color: fondo,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        activo ? 'ACTIVO' : 'PAGADO',
        style: TextStyle(
          color: texto,
          fontSize: 12,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Calculos y textos (mismos que el web)
  // ---------------------------------------------------------------------------

  double _sumaAbonos(int idCredito) {
    var total = 0.0;
    for (final abono in _abonos) {
      if (abono.idCredito != idCredito || abono.esDevolucion) continue;
      total += abono.montoAbono;
    }
    return total;
  }

  int _diasTranscurridos(String? fechaCredito) {
    final fecha = Fechas.parsear(fechaCredito);
    if (fecha == null) return 0;
    final hoy = DateTime.now();
    final dias = DateTime(hoy.year, hoy.month, hoy.day)
        .difference(DateTime(fecha.year, fecha.month, fecha.day))
        .inDays;
    return dias < 0 ? 0 : dias;
  }

  String _usuarioDe(Credito credito) {
    final usuario = credito.usuarioCreador?.trim();
    return (usuario == null || usuario.isEmpty) ? '---' : usuario;
  }

  String _entregaDe(Credito credito) {
    final entrega = credito.entrega?.trim();
    return (entrega == null || entrega.isEmpty) ? '---' : entrega;
  }

  String _nombreDeCliente(int idCliente, [String? nombreCredito]) {
    final directo = nombreCredito?.trim();
    if (directo != null && directo.isNotEmpty) return directo;
    final cliente = _clientesPorId[idCliente];
    if (cliente != null) return cliente.etiqueta;
    return 'Cliente #$idCliente';
  }

  String _direccionDe(int idCliente) {
    final cliente = _clientesPorId[idCliente];
    if (cliente == null) return '';
    return [cliente.direccion, cliente.direccion2]
        .map((t) => t?.trim() ?? '')
        .where((t) => t.isNotEmpty)
        .join(' - ');
  }
}

// -----------------------------------------------------------------------------
// Hoja: selector de cliente con buscador (igual al selector del web)
// -----------------------------------------------------------------------------

class _SelectorClienteSheet extends StatefulWidget {
  const _SelectorClienteSheet({
    required this.clientes,
    required this.activos,
    required this.altoMax,
    this.seleccionado,
  });

  final List<Cliente> clientes;
  final Map<int, Credito> activos;
  final int? seleccionado;

  /// Alto maximo de la hoja: desde el borde inferior del AppBar hasta abajo.
  final double altoMax;

  @override
  State<_SelectorClienteSheet> createState() => _SelectorClienteSheetState();
}

class _SelectorClienteSheetState extends State<_SelectorClienteSheet> {
  final _busqueda = TextEditingController();
  String _texto = '';

  @override
  void dispose() {
    _busqueda.dispose();
    super.dispose();
  }

  List<Cliente> get _visibles {
    final lista = widget.clientes.where((c) => c.activo).toList()
      ..sort((a, b) => a.idCliente.compareTo(b.idCliente));
    if (_texto.trim().isEmpty) return lista;
    final patron = _texto.trim().toLowerCase();
    return lista.where((c) => c.etiqueta.toLowerCase().contains(patron)).toList();
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final lista = _visibles;
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: ConstrainedBox(
        // La hoja arranca justo debajo del AppBar (la "linea dorada" de la
        // referencia) y la lista ocupa todo el alto disponible hacia abajo.
        constraints: BoxConstraints(maxHeight: widget.altoMax),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Seleccionar cliente',
                    style: TextStyle(
                      color: c.texto,
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.pop(context),
                  icon: Icon(Icons.close, color: c.label),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: TextField(
              controller: _busqueda,
              onChanged: (valor) => setState(() => _texto = valor),
              decoration: InputDecoration(
                hintText: 'Buscar cliente...',
                prefixIcon: const Icon(Icons.search, size: 18),
                isDense: true,
                filled: true,
                fillColor: c.tarjetaSuave,
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: BorderSide(color: c.borde),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: BorderSide(color: c.borde),
                ),
              ),
            ),
          ),
          const SizedBox(height: 8),
          ListTile(
            leading: Icon(Icons.people_outline, color: c.azulTexto),
            title: const Text(
              'Todos los clientes',
              style: TextStyle(fontWeight: FontWeight.w700),
            ),
            selected: widget.seleccionado == null,
            onTap: () => Navigator.pop(context, 0),
          ),
          const Divider(height: 1),
          Flexible(
            child: lista.isEmpty
                ? Padding(
                    padding: const EdgeInsets.all(24),
                    child: Text('Sin resultados.', style: TextStyle(color: c.label)),
                  )
                : ListView.builder(
                    shrinkWrap: true,
                    itemCount: lista.length,
                    itemBuilder: (_, indice) {
                      final cliente = lista[indice];
                      final activo = widget.activos.containsKey(cliente.idCliente);
                      final color = activo ? c.texto : const Color(0xFFB91C1C);
                      return ListTile(
                        title: Text(
                          cliente.etiqueta,
                          style: TextStyle(
                            color: color,
                            fontWeight:
                                activo ? FontWeight.w700 : FontWeight.w800,
                          ),
                        ),
                        subtitle: Text(
                          activo
                              ? 'Saldo: ${Moneda.formatear(widget.activos[cliente.idCliente]!.saldoActual)}'
                              : 'Sin crédito activo',
                          style: TextStyle(
                            color: activo ? c.label : const Color(0xFFB91C1C),
                            fontSize: 12,
                          ),
                        ),
                        onTap: () => Navigator.pop(context, cliente.idCliente),
                      );
                    },
                  ),
          ),
        ],
        ),
      ),
    );
  }
}

// -----------------------------------------------------------------------------
// Hoja: filtro de fecha (periodos + rango personalizado)
// -----------------------------------------------------------------------------

class _FiltroFechaResult {
  const _FiltroFechaResult(this.periodo, this.desde, this.hasta);
  final String periodo;
  final DateTime desde;
  final DateTime hasta;
}

class _FiltroFechaSheet extends StatefulWidget {
  const _FiltroFechaSheet({
    required this.periodo,
    required this.desde,
    required this.hasta,
  });

  final String periodo;
  final DateTime desde;
  final DateTime hasta;

  @override
  State<_FiltroFechaSheet> createState() => _FiltroFechaSheetState();
}

class _FiltroFechaSheetState extends State<_FiltroFechaSheet> {
  late String _periodo = widget.periodo;
  late DateTime _desde = widget.desde;
  late DateTime _hasta = widget.hasta;

  static const List<List<String>> _opciones = [
    ['hoy', 'Hoy'],
    ['ayer', 'Ayer'],
    ['semana', 'Esta semana'],
    ['semana_anterior', 'Semana pasada'],
    ['ultimas_2_semanas', 'Últimas 2 semanas'],
    ['mes', 'Este mes'],
    ['mes_anterior', 'Mes pasado'],
    ['todos', 'Todos'],
    ['personalizado', 'Personalizado'],
  ];

  void _aplicar(String periodo) {
    final hoy = DateTime.now();
    final d0 = DateTime(hoy.year, hoy.month, hoy.day);
    setState(() {
      _periodo = periodo;
      switch (periodo) {
        case 'ayer':
          _desde = d0.subtract(const Duration(days: 1));
          _hasta = _desde;
          break;
        case 'semana':
          _desde = d0.subtract(Duration(days: d0.weekday - 1));
          _hasta = d0;
          break;
        case 'semana_anterior':
          final inicio = d0.subtract(Duration(days: d0.weekday - 1));
          _desde = inicio.subtract(const Duration(days: 7));
          _hasta = inicio.subtract(const Duration(days: 1));
          break;
        case 'ultimas_2_semanas':
          _desde = d0.subtract(const Duration(days: 13));
          _hasta = d0;
          break;
        case 'mes':
          _desde = DateTime(hoy.year, hoy.month, 1);
          _hasta = d0;
          break;
        case 'mes_anterior':
          _desde = DateTime(hoy.year, hoy.month - 1, 1);
          _hasta = DateTime(hoy.year, hoy.month, 0);
          break;
        case 'todos':
          _desde = DateTime(2000);
          _hasta = DateTime(2100);
          break;
        case 'personalizado':
          break;
        default: // hoy
          _desde = d0;
          _hasta = d0;
      }
    });
  }

  Future<void> _elegir({required bool esDesde}) async {
    final elegida = await showDatePicker(
      context: context,
      initialDate: esDesde ? _desde : _hasta,
      firstDate: DateTime(2015),
      lastDate: DateTime(2100),
    );
    if (elegida == null) return;
    setState(() {
      _periodo = 'personalizado';
      if (esDesde) {
        _desde = elegida;
        if (_hasta.isBefore(_desde)) _hasta = _desde;
      } else {
        _hasta = elegida;
        if (_desde.isAfter(_hasta)) _desde = _hasta;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Filtrar por fecha',
              style: TextStyle(
                color: c.texto,
                fontSize: 16,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final opcion in _opciones)
                  ChoiceChip(
                    label: Text(opcion[1]),
                    selected: _periodo == opcion[0],
                    onSelected: (_) => _aplicar(opcion[0]),
                  ),
              ],
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: _cajaFecha(context, 'Desde', _desde,
                      () => _elegir(esDesde: true)),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _cajaFecha(context, 'Hasta', _hasta,
                      () => _elegir(esDesde: false)),
                ),
              ],
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: () => Navigator.pop(
                  context,
                  _FiltroFechaResult(_periodo, _desde, _hasta),
                ),
                child: const Text('Aplicar filtro'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _cajaFecha(
      BuildContext context, String etiqueta, DateTime fecha, VoidCallback onTap) {
    final c = AppColors.of(context);
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          border: Border.all(color: c.borde),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(etiqueta, style: TextStyle(color: c.label, fontSize: 11)),
            const SizedBox(height: 2),
            Text(
              Fechas.fecha(fecha.toIso8601String()),
              style: TextStyle(
                color: c.texto,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// -----------------------------------------------------------------------------
// Hoja: Bajo Cuenta / Renovación (mismos datos del modal web)
// -----------------------------------------------------------------------------

class _FormAccionCredito extends StatefulWidget {
  const _FormAccionCredito({
    required this.credito,
    required this.clienteNombre,
    required this.esRenovacion,
    required this.nombresYape,
    required this.abonosTotal,
  });

  final Credito credito;
  final String clienteNombre;
  final bool esRenovacion;
  final List<String> nombresYape;

  /// Total de abonos del crédito (fila "Abonos" del modal web).
  final double abonosTotal;

  @override
  State<_FormAccionCredito> createState() => _FormAccionCreditoState();
}

/// Modal "Bajo Cuenta" / "Renovación" con la MISMA estructura del modal del web
/// (`header.blade.php`): un asistente de 2 pasos.
///   Paso 1: "Datos Actuales" + "Nuevo Cálculo" (interés, días, descuento...).
///   Paso 2: "Medios de Pago" para repartir el monto y confirmar.
class _FormAccionCreditoState extends State<_FormAccionCredito> {
  /// 0 = cálculo (datos actuales / nuevo cálculo), 1 = medios de pago.
  int _paso = 0;

  late final TextEditingController _descuento;
  late final TextEditingController _interes;
  late final TextEditingController _dias;
  late final TextEditingController _renovacion;
  late final TextEditingController _efectivo;
  late final TextEditingController _yape;
  late final TextEditingController _caja;
  late final TextEditingController _descuentoPago;
  late final TextEditingController _abonoCompletar;
  late final TextEditingController _otro;

  late DateTime _fecha;
  String _nombreYape = '';

  List<TextEditingController> get _controladores => [
        _descuento,
        _interes,
        _dias,
        _renovacion,
        _efectivo,
        _yape,
        _caja,
        _descuentoPago,
        _abonoCompletar,
        _otro,
      ];

  @override
  void initState() {
    super.initState();
    final credito = widget.credito;
    _descuento = TextEditingController(text: '0');
    _interes = TextEditingController(
      text: credito.porcentajeInteres.toStringAsFixed(2),
    );
    // El web inicia "Forma de Pago (Días)" vacío (obliga a ingresarlo).
    _dias = TextEditingController();
    _renovacion = TextEditingController(text: '0');
    _efectivo = TextEditingController(text: '0');
    _yape = TextEditingController(text: '0');
    _caja = TextEditingController(text: '0');
    _descuentoPago = TextEditingController(text: '0');
    _abonoCompletar = TextEditingController(text: '0');
    _otro = TextEditingController(text: '0');
    _fecha = DateTime.now();
    _nombreYape = widget.nombresYape.isNotEmpty
        ? widget.nombresYape.first
        : widget.clienteNombre;
    for (final controlador in _controladores) {
      controlador.addListener(() => setState(() {}));
    }
  }

  @override
  void dispose() {
    for (final controlador in _controladores) {
      controlador.dispose();
    }
    super.dispose();
  }

  double _num(TextEditingController controller) =>
      double.tryParse(controller.text.replaceAll(',', '.')) ?? 0;

  // --- Datos del crédito (columna "Datos Actuales") --------------------------
  double get _capital => widget.credito.valorCredito;
  double get _saldoActual => widget.credito.saldoActual;
  double get _interesMensual =>
      _capital * (widget.credito.porcentajeInteres / 100);
  double get _saldoTeorico => _capital + _interesMensual;

  // --- "Nuevo Cálculo" -------------------------------------------------------
  double get _interesNuevo => _num(_interes);
  int get _diasVal => int.tryParse(_dias.text) ?? 0;
  double get _descuentoVal => _num(_descuento);

  /// Igual que `calcularFormaPagoYVencimiento()` del web: el interés se calcula
  /// sobre el capital original por los meses ingresados (días / 30).
  double get _interesCalculado =>
      _capital * (_interesNuevo / 100) * (_diasVal / 30);

  /// Nueva cuenta = saldo actual + interés - descuento (igual que el web).
  double get _nuevaCuenta {
    final total = _saldoActual + _interesCalculado - _descuentoVal;
    return total < 0 ? 0 : total;
  }

  double get _valorCuota => _diasVal == 0 ? 0 : _nuevaCuenta / _diasVal;

  /// El web siempre calcula el vencimiento sumando 30 días a la fecha actual.
  DateTime get _vencimiento => _fecha.add(const Duration(days: 30));

  DateTime get _fechaInicio =>
      DateTime.tryParse(widget.credito.fechaCredito ?? '')?.toLocal() ?? _fecha;

  /// Días transcurridos desde la fecha de inicio del crédito.
  int get _diasTranscurridos {
    final actual = DateTime(_fecha.year, _fecha.month, _fecha.day);
    final desde =
        DateTime(_fechaInicio.year, _fechaInicio.month, _fechaInicio.day);
    final dias = actual.difference(desde).inDays;
    return dias < 0 ? 0 : dias;
  }

  /// En renovación el web muestra `saldoActual` = nueva cuenta (se actualiza al
  /// recalcular); en bajo cuenta muestra el saldo real del crédito.
  double get _saldoActualMostrado =>
      widget.esRenovacion ? _nuevaCuenta : _saldoActual;

  /// Monto que deben sumar los medios de pago: la nueva cuenta (bajo cuenta) o
  /// lo que se entrega al cliente (renovación, `aEntregar` = renovación - nueva
  /// cuenta, igual que el web).
  double get _montoObjetivo {
    if (!widget.esRenovacion) return _nuevaCuenta;
    final diferencia = _num(_renovacion) - _nuevaCuenta;
    return diferencia < 0 ? 0 : diferencia;
  }

  double get _totalMediosPago =>
      _num(_efectivo) +
      _num(_yape) +
      _num(_caja) +
      _num(_descuentoPago) +
      _num(_abonoCompletar) +
      _num(_otro);

  List<Map<String, dynamic>> _mediosPago() {
    final lista = <Map<String, dynamic>>[];
    if (_num(_efectivo) > 0) {
      lista.add({'tipo': 'Efectivo', 'monto': _num(_efectivo)});
    }
    if (_num(_yape) > 0) {
      lista.add({
        'tipo': 'Yape',
        'monto': _num(_yape),
        'nombre_cliente': _nombreYape,
      });
    }
    if (_num(_caja) > 0) {
      lista.add({'tipo': 'Caja', 'monto': _num(_caja)});
    }
    if (_num(_descuentoPago) > 0) {
      lista.add({'tipo': 'Descuento', 'monto': _num(_descuentoPago)});
    }
    if (_num(_abonoCompletar) > 0) {
      lista.add({
        'tipo': 'Abono para completar préstamo',
        'monto': _num(_abonoCompletar),
      });
    }
    if (_num(_otro) > 0) {
      lista.add({'tipo': 'Otro', 'monto': _num(_otro)});
    }
    return lista;
  }

  /// Paso 1 -> Paso 2 (el mismo paso para renovación y bajo cuenta).
  void _siguiente() {
    if (_diasVal <= 0) {
      _error('Los días de pago deben ser mayor a cero.');
      return;
    }
    setState(() => _paso = 1);
  }

  void _confirmar() {
    if (_diasVal <= 0) {
      _error('Los días de pago deben ser mayor a cero.');
      return;
    }
    if (_num(_yape) > 0 && _nombreYape.trim().isEmpty) {
      _error('El nombre del cliente Yape es requerido.');
      return;
    }
    // Igual que el web: la suma de los medios de pago debe cuadrar exacto.
    if ((_totalMediosPago - _montoObjetivo).abs() > 0.01) {
      final destino =
          widget.esRenovacion ? 'el monto a entregar' : 'la nueva cuenta';
      _error(
        'La suma de los medios de pago (${Moneda.formatear(_totalMediosPago)}) '
        'debe ser igual a $destino (${Moneda.formatear(_montoObjetivo)}).',
      );
      return;
    }

    final payload = <String, dynamic>{
      'fecha_credito': Fechas.paraApiFecha(_fecha),
      'fecha_vencimiento': Fechas.paraApiFecha(_vencimiento),
      'descuento': _descuentoVal,
      'valor_cuota': double.parse(_valorCuota.toStringAsFixed(2)),
      'medios_pago': _mediosPago(),
    };
    if (widget.esRenovacion) {
      payload['valor_credito'] = _num(_renovacion);
      payload['porcentaje_interes'] = _interesNuevo;
      payload['dias_plazo'] = _diasVal;
      payload['numero_cuotas'] = _diasVal;
    } else {
      payload['nuevo_interes'] = _interesNuevo;
      payload['forma_pago'] = _diasVal;
      payload['nueva_cuenta'] = double.parse(_nuevaCuenta.toStringAsFixed(2));
    }
    Navigator.pop(context, payload);
  }

  void _error(String mensaje) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(mensaje), backgroundColor: const Color(0xFFDC2626)),
    );
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SafeArea(
        child: ConstrainedBox(
          // Alto maximo igual al del modal del web ("max-h-[85vh]").
          constraints: BoxConstraints(
            maxHeight: MediaQuery.of(context).size.height * 0.85,
          ),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              // Encabezado + recuadro de fechas (el "sticky top-0" del web).
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 12, 8, 10),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            widget.esRenovacion
                                ? 'Renovación de Crédito'
                                : 'Bajo Cuenta',
                            style: TextStyle(
                              color: c.texto,
                              fontSize: 18,
                              fontWeight: FontWeight.w900,
                            ),
                          ),
                        ),
                        IconButton(
                          onPressed: () => Navigator.pop(context),
                          icon: Icon(Icons.close, color: c.label),
                        ),
                      ],
                    ),
                    const SizedBox(height: 2),
                    _recuadroFechas(c),
                  ],
                ),
              ),
              // Contenido desplazable (paso 1 o paso 2).
              Flexible(
                child: SingleChildScrollView(
                  padding: const EdgeInsets.fromLTRB(16, 4, 16, 12),
                  child: _paso == 0 ? _pasoCalculo(c) : _pasoMediosPago(c),
                ),
              ),
              // Pie de botones (fijo, como el footer del modal del web).
              _pieBotones(c),
            ],
          ),
        ),
      ),
    );
  }

  // --- Encabezado: Fecha de Inicio / Fecha Actual / Días Transcurridos --------

  Widget _recuadroFechas(AppColors c) {
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
      decoration: BoxDecoration(
        color: c.esOscuro ? const Color(0x331E3A8A) : const Color(0xFFEFF6FF),
        border: Border.all(color: c.bordeFuerte),
        borderRadius: BorderRadius.circular(10),
      ),
      child: Row(
        children: [
          Expanded(
            child: _datoFecha(c, 'Fecha de Inicio', Fechas.fechaDe(_fechaInicio)),
          ),
          Expanded(
            child: _datoFecha(c, 'Fecha Actual', Fechas.fechaDe(_fecha)),
          ),
          Expanded(
            child: _datoFecha(
              c,
              'Días Transcurridos',
              '$_diasTranscurridos',
              acento: true,
            ),
          ),
        ],
      ),
    );
  }

  Widget _datoFecha(
    AppColors c,
    String etiqueta,
    String valor, {
    bool acento = false,
  }) {
    final colorValor = acento
        ? (c.esOscuro ? const Color(0xFFA5B4FC) : const Color(0xFF4338CA))
        : c.texto;
    return Column(
      children: [
        Text(
          etiqueta,
          textAlign: TextAlign.center,
          style: TextStyle(
            color: c.label,
            fontSize: 11,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 2),
        Text(
          valor,
          textAlign: TextAlign.center,
          style: TextStyle(
            color: colorValor,
            fontSize: 15,
            fontWeight: FontWeight.w800,
          ),
        ),
      ],
    );
  }

  // --- Paso 1: "Datos Actuales" + "Nuevo Cálculo" ----------------------------

  Widget _pasoCalculo(AppColors c) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: _columnaActuales(c)),
        const SizedBox(width: 12),
        Expanded(child: _columnaNuevoCalculo(c)),
      ],
    );
  }

  Widget _columnaActuales(AppColors c) {
    final abonosTexto = widget.abonosTotal > 0
        ? Moneda.formatear(widget.abonosTotal)
        : 'No hay abonos por el momento';
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _tituloSeccion(c, 'Datos Actuales'),
        const SizedBox(height: 8),
        _campoFijo(c, 'Cliente', widget.clienteNombre),
        _campoFijo(c, 'Capital', Moneda.formatear(_capital)),
        _campoFijo(c, 'Interés', Moneda.formatear(_interesMensual)),
        _campoFijo(c, 'Saldo', Moneda.formatear(_saldoTeorico)),
        _campoFijo(c, 'Abonos', abonosTexto),
        _campoFijo(c, 'Saldo Actual', Moneda.formatear(_saldoActualMostrado)),
      ],
    );
  }

  Widget _columnaNuevoCalculo(AppColors c) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _tituloSeccion(c, 'Nuevo Cálculo'),
        const SizedBox(height: 8),
        _campoFijo(c, 'Valor Crédito', Moneda.formatear(_capital)),
        _campoEditable(c, 'Descuento', _descuento),
        _campoEditable(c, 'Nuevo Interés', _interes),
        _campoEditable(c, 'Forma de Pago (Días)', _dias, acento: true),
        _campoFijo(c, 'Nueva Cuenta', Moneda.formatear(_nuevaCuenta)),
        _campoFechaActual(c),
        _campoFijo(
          c,
          'Nueva Fecha de Vencimiento',
          Fechas.fechaDe(_vencimiento),
        ),
      ],
    );
  }

  Widget _campoFechaActual(AppColors c) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _etiqueta(c, 'Fecha Actual'),
          const SizedBox(height: 4),
          InkWell(
            onTap: () async {
              final elegida = await showDatePicker(
                context: context,
                initialDate: _fecha,
                firstDate: DateTime(2015),
                lastDate: DateTime(2100),
              );
              if (elegida != null) setState(() => _fecha = elegida);
            },
            borderRadius: BorderRadius.circular(8),
            child: Container(
              width: double.infinity,
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
              decoration: BoxDecoration(
                color: c.inputFondo,
                borderRadius: BorderRadius.circular(8),
                border: Border.all(color: c.borde),
              ),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      Fechas.fechaDe(_fecha),
                      style: TextStyle(
                        color: c.texto,
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  Icon(
                    Icons.calendar_today_outlined,
                    size: 14,
                    color: c.azulTexto,
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  // --- Paso 2: medios de pago -------------------------------------------------

  Widget _pasoMediosPago(AppColors c) =>
      widget.esRenovacion ? _pasoRenovacion(c) : _pasoBajoCuenta(c);

  Widget _pasoBajoCuenta(AppColors c) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _tituloSeccion(c, 'Métodos de Pago - Bajo Cuenta', fontSize: 16),
        const SizedBox(height: 10),
        Container(
          width: double.infinity,
          padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
          decoration: BoxDecoration(
            color: c.esOscuro ? const Color(0x331E3A8A) : const Color(0xFFEFF6FF),
            border: Border.all(
              color:
                  c.esOscuro ? const Color(0x551E40AF) : const Color(0xFFBFDBFE),
            ),
            borderRadius: BorderRadius.circular(8),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      'Nueva Cuenta:',
                      style: TextStyle(
                        color: c.esOscuro
                            ? const Color(0xFF93C5FD)
                            : const Color(0xFF1D4ED8),
                        fontSize: 13,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                  Text(
                    Moneda.formatear(_nuevaCuenta),
                    style: TextStyle(
                      color: c.esOscuro
                          ? const Color(0xFFBFDBFE)
                          : const Color(0xFF1E3A8A),
                      fontSize: 16,
                      fontWeight: FontWeight.w900,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 3),
              Text(
                'La suma de los medios de pago debe ser igual a este monto',
                style: TextStyle(
                  color: c.esOscuro
                      ? const Color(0xFF93C5FD)
                      : const Color(0xFF2563EB),
                  fontSize: 11,
                ),
              ),
            ],
          ),
        ),
        const SizedBox(height: 14),
        _bloqueMediosPago(c),
        if (_num(_yape) > 0) ...[
          const SizedBox(height: 4),
          _desplegableYape(c),
        ],
      ],
    );
  }

  Widget _pasoRenovacion(AppColors c) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _tituloSeccion(c, 'Datos de Renovación', fontSize: 16),
        const SizedBox(height: 10),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              child:
                  _campoFijo(c, 'Saldo Actual', Moneda.formatear(_saldoActualMostrado)),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _campoEditable(c, 'Renovación', _renovacion, acento: true),
            ),
          ],
        ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(
              child: _campoFijo(c, 'A entregar', Moneda.formatear(_montoObjetivo)),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: _num(_yape) > 0
                  ? _desplegableYape(c)
                  : const SizedBox.shrink(),
            ),
          ],
        ),
        const SizedBox(height: 4),
        _bloqueMediosPago(c),
      ],
    );
  }

  Widget _bloqueMediosPago(AppColors c) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        _etiqueta(c, 'Medios de Pago'),
        const SizedBox(height: 8),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(child: _campoEditable(c, 'Efectivo', _efectivo)),
            const SizedBox(width: 12),
            Expanded(child: _campoEditable(c, 'Yape', _yape)),
          ],
        ),
        Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Expanded(child: _campoEditable(c, 'Caja', _caja)),
            const SizedBox(width: 12),
            Expanded(child: _campoEditable(c, 'Descuento', _descuentoPago)),
          ],
        ),
        _campoEditable(c, 'Abono para completar préstamo', _abonoCompletar),
        _campoEditable(c, 'Otro', _otro),
        _campoFijo(c, 'Total Medios de Pago', Moneda.formatear(_totalMediosPago)),
      ],
    );
  }

  Widget _desplegableYape(AppColors c) {
    final opciones = <String>{widget.clienteNombre, ...widget.nombresYape}.toList();
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: 'Nombre Cliente Yape ',
                  style: TextStyle(
                    color: c.label,
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                TextSpan(
                  text: '*',
                  style: TextStyle(
                    color: c.rojo,
                    fontSize: 11,
                    fontWeight: FontWeight.w700,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(height: 4),
          DropdownButtonFormField<String>(
            value: opciones.contains(_nombreYape) ? _nombreYape : null,
            isExpanded: true,
            hint: const Text('Seleccione un nombre Yape'),
            items: [
              for (final nombre in opciones)
                DropdownMenuItem(
                  value: nombre,
                  child: Text(nombre, overflow: TextOverflow.ellipsis),
                ),
            ],
            onChanged: (valor) => setState(() => _nombreYape = valor ?? ''),
            decoration: InputDecoration(
              isDense: true,
              filled: true,
              fillColor: c.inputFondo,
              contentPadding:
                  const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(8),
                borderSide: BorderSide(color: c.azul),
              ),
            ),
          ),
        ],
      ),
    );
  }

  // --- Pie de botones ---------------------------------------------------------

  Widget _pieBotones(AppColors c) {
    final confirmarTexto =
        widget.esRenovacion ? 'Confirmar Renovación' : 'Confirmar Baja de Cuenta';
    // En el web los botones van alineados a la derecha con ancho segun su
    // contenido ("sm:w-auto"). Se anula el ancho minimo global del tema (que
    // los haria ocupar todo el ancho y desbordar la fila) para replicar ese
    // mismo pie en ambos pasos: "Cancelar"/"Volver" junto al boton principal.
    const minimo = Size(0, 48);
    return Container(
      padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
      decoration: BoxDecoration(
        color: c.tarjetaSuave,
        border: Border(top: BorderSide(color: c.borde)),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.end,
        children: [
          TextButton(
            onPressed: _paso == 0
                ? () => Navigator.pop(context)
                : () => setState(() => _paso = 0),
            child: Text(
              _paso == 0 ? 'Cancelar' : 'Volver',
              style: TextStyle(color: c.label, fontWeight: FontWeight.w700),
            ),
          ),
          const SizedBox(width: 8),
          FilledButton(
            style: FilledButton.styleFrom(
              backgroundColor: _paso == 0 ? c.azul : const Color(0xFFDC2626),
              minimumSize: minimo,
            ),
            onPressed: _paso == 0 ? _siguiente : _confirmar,
            child: Text(_paso == 0 ? 'Siguiente' : confirmarTexto),
          ),
        ],
      ),
    );
  }

  // --- Componentes reutilizables ---------------------------------------------

  Widget _tituloSeccion(AppColors c, String texto, {double fontSize = 13}) => Text(
        texto,
        style: TextStyle(
          color: c.texto,
          fontSize: fontSize,
          fontWeight: FontWeight.w800,
        ),
      );

  Widget _etiqueta(AppColors c, String texto) => Text(
        texto,
        style: TextStyle(
          color: c.label,
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      );

  Widget _campoFijo(AppColors c, String etiqueta, String valor) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          _etiqueta(c, etiqueta),
          const SizedBox(height: 4),
          Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
            decoration: BoxDecoration(
              color: c.tarjetaSuave,
              borderRadius: BorderRadius.circular(8),
              border: Border.all(color: c.borde),
            ),
            child: Text(
              valor,
              maxLines: 1,
              overflow: TextOverflow.ellipsis,
              style: TextStyle(
                color: c.texto,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _campoEditable(
    AppColors c,
    String etiqueta,
    TextEditingController controlador, {
    bool acento = false,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            etiqueta,
            style: TextStyle(
              color: acento
                  ? (c.esOscuro
                      ? const Color(0xFF7DD3FC)
                      : const Color(0xFF1D4ED8))
                  : c.label,
              fontSize: 11,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 4),
          TextField(
            controller: controlador,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            style: TextStyle(
              color: c.texto,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
            decoration: InputDecoration(
              isDense: true,
              filled: true,
              fillColor: c.inputFondo,
              contentPadding:
                  const EdgeInsets.symmetric(horizontal: 10, vertical: 11),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(8),
                borderSide: BorderSide(color: c.azul),
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(8),
                borderSide: BorderSide(color: c.azul),
              ),
              focusedBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(8),
                borderSide: BorderSide(color: c.azul, width: 1.6),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

// -----------------------------------------------------------------------------
// Hoja: Ver Comprobantes (fotos de los conceptos del crédito)
// -----------------------------------------------------------------------------

class _ComprobantesSheet extends StatelessWidget {
  const _ComprobantesSheet({required this.estado, required this.idCredito});

  final AppState estado;
  final int idCredito;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      'Comprobantes',
                      style: TextStyle(
                        color: c.texto,
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.pop(context),
                    icon: Icon(Icons.close, color: c.label),
                  ),
                ],
              ),
            ),
            Flexible(
              child: FutureBuilder(
                future: estado.comprobantesCredito(idCredito),
                builder: (context, snapshot) {
                  if (snapshot.connectionState == ConnectionState.waiting) {
                    return const Padding(
                      padding: EdgeInsets.all(32),
                      child: Center(
                        child: SizedBox(
                          width: 26,
                          height: 26,
                          child: CircularProgressIndicator(strokeWidth: 2.5),
                        ),
                      ),
                    );
                  }
                  if (snapshot.hasError) {
                    return Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text(
                        'No se pudieron cargar los comprobantes.',
                        style: TextStyle(color: c.label),
                      ),
                    );
                  }
                  final lista = snapshot.data ?? const [];
                  if (lista.isEmpty) {
                    return Padding(
                      padding: const EdgeInsets.all(24),
                      child: Text('Sin comprobantes.',
                          style: TextStyle(color: c.label)),
                    );
                  }
                  return ListView.builder(
                    shrinkWrap: true,
                    padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
                    itemCount: lista.length,
                    itemBuilder: (_, indice) {
                      final comprobante = lista[indice];
                      return Container(
                        margin: const EdgeInsets.only(bottom: 12),
                        decoration: BoxDecoration(
                          color: c.tarjeta,
                          borderRadius: BorderRadius.circular(12),
                          border: Border.all(color: c.borde),
                        ),
                        clipBehavior: Clip.antiAlias,
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: [
                            Padding(
                              padding: const EdgeInsets.all(12),
                              child: Row(
                                children: [
                                  Expanded(
                                    child: Text(
                                      comprobante.tipoConcepto,
                                      style: TextStyle(
                                        color: c.texto,
                                        fontWeight: FontWeight.w800,
                                      ),
                                    ),
                                  ),
                                  Text(
                                    Moneda.formatear(comprobante.monto),
                                    style: TextStyle(
                                      color: c.texto,
                                      fontWeight: FontWeight.w900,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            Image.network(
                              comprobante.fotoUrl,
                              fit: BoxFit.cover,
                              loadingBuilder: (context, child, progreso) {
                                if (progreso == null) return child;
                                return const SizedBox(
                                  height: 180,
                                  child: Center(child: CircularProgressIndicator()),
                                );
                              },
                              errorBuilder: (context, error, stack) => Container(
                                height: 120,
                                alignment: Alignment.center,
                                child: Text(
                                  'No se pudo cargar la imagen.',
                                  style: TextStyle(color: c.label),
                                ),
                              ),
                            ),
                          ],
                        ),
                      );
                    },
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }
}
