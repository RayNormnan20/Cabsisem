import 'dart:io';

import 'package:flutter/material.dart';

import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../widgets/abono_pago_panel.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'abono_form_screen.dart';

/// Colores tomados del CSS de la vista responsive del web.
const Color _azul = Color(0xFF0EA5E9);
const Color _azulTexto = Color(0xFF0369A1);
const Color _shellFondo = Color(0xFFF3F4F6);
const Color _labelColor = Color(0xFF64748B);
const Color _valorColor = Color(0xFF0F172A);
const Color _verde = Color(0xFF22C55E);
const Color _rojo = Color(0xFFF43F5E);
const Color _bordeSuave = Color(0xFFE2E8F0);

/// Pagina "Abonos": es el port fiel de `create-abonos-responsive.blade.php`.
///
/// Reune en una sola pantalla el selector de cliente, el panel de pago, el
/// filtro de fecha y el "LISTADO DE ABONOS" con su toggle ABONOS / CREDITOS.
class AbonosPageScreen extends StatefulWidget {
  const AbonosPageScreen({super.key});

  @override
  State<AbonosPageScreen> createState() => _AbonosPageScreenState();
}

class _AbonosPageScreenState extends State<AbonosPageScreen> {
  List<Credito> _creditos = const [];
  List<Abono> _abonos = const [];

  final Map<int, Cliente> _clientesPorId = {};
  final Map<int, Credito> _creditosPorId = {};

  Credito? _creditoSel;

  DateTime _desde = DateTime.now();
  DateTime _hasta = DateTime.now();
  String _periodo = 'hoy';

  /// 'abonos' o 'creditos'.
  String _tab = 'abonos';

  /// true = mostrar todos los filtrados; false = 20 por pagina.
  bool _todos = false;

  bool _cargando = true;
  bool _primero = true;

  /// Ruta de la que se esta listando, para recargar solo cuando cambie.
  int? _idRuta;

  /// Fuerza a reconstruir el panel de pago tras registrar un abono.
  int _refresco = 0;

  // Para recargar el listado cuando termina una descarga o sincronizacion en
  // segundo plano, de modo que los datos recien subidos/bajados aparezcan solos
  // (por ejemplo el nombre del usuario de un abono recien registrado).
  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Al cambiar de ruta (desde el chip o desde el menu) se recarga el listado
    // con los datos de la ruta nueva, sin quedarse con los de la anterior.
    final estado = AppScope.of(context);
    final idActual = estado.ruta?.idRuta;
    if (_idRuta != idActual) {
      _idRuta = idActual;
      if (_primero) {
        _primero = false;
        _aplicarPeriodo('hoy');
      }
      _cargar();
    } else if ((_descargandoPrev && !estado.descargando) ||
        (_sincronizandoPrev && !estado.sincronizando)) {
      // Termino una descarga/sincronizacion: se refresca el listado para que
      // se vean los cambios que llegaron del servidor.
      _cargar();
    }

    _descargandoPrev = estado.descargando;
    _sincronizandoPrev = estado.sincronizando;
  }

  // ---------------------------------------------------------------------------
  // Carga de datos
  // ---------------------------------------------------------------------------

  Future<void> _cargar() async {
    final estado = AppScope.of(context);
    final creditos = await estado.creditosDeRuta();
    final clientes = await estado.clientesDeRuta();
    final abonos = await estado.abonos();

    if (!mounted) return;

    _clientesPorId
      ..clear()
      ..addEntries(clientes.map((c) => MapEntry(c.idCliente, c)));
    _creditosPorId
      ..clear()
      ..addEntries(creditos.map((c) => MapEntry(c.idCredito, c)));

    setState(() {
      _creditos = creditos;
      _abonos = abonos;
      _cargando = false;
      // Si el cliente elegido desaparecio, se limpia la seleccion.
      if (_creditoSel != null &&
          _creditoSel!.idCredito != 0 &&
          !_creditosPorId.containsKey(_creditoSel!.idCredito)) {
        _creditoSel = null;
      }
    });
  }

  /// Refresca la vista manteniendo el cliente elegido (editar / eliminar).
  Future<void> _trasGuardar() async {
    await _cargar();
    if (!mounted) return;
    setState(() => _refresco++);
  }

  /// Tras registrar un abono nuevo se limpia el cliente seleccionado, igual
  /// que el web: vuelve a "Todos los clientes" y el panel queda en blanco.
  Future<void> _trasRegistrar() async {
    await _cargar();
    if (!mounted) return;
    setState(() {
      _creditoSel = null;
      _refresco++;
    });
  }

  // ---------------------------------------------------------------------------
  // Periodos y filtros
  // ---------------------------------------------------------------------------

  void _aplicarPeriodo(String periodo) {
    final hoy = DateTime.now();
    final d0 = DateTime(hoy.year, hoy.month, hoy.day);
    switch (periodo) {
      case 'ayer':
        _desde = d0.subtract(const Duration(days: 1));
        _hasta = _desde;
        break;
      case 'semana':
        _desde = d0.subtract(Duration(days: d0.weekday - 1));
        _hasta = d0;
        break;
      case 'mes':
        _desde = DateTime(hoy.year, hoy.month, 1);
        _hasta = d0;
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
    _periodo = periodo;
  }

  static const List<String> _mesesCortos = [
    'ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN',
    'JUL', 'AGO', 'SET', 'OCT', 'NOV', 'DIC',
  ];

  /// "11 DIC 2026" (abreviaturas en espanol, sin depender del locale del
  /// sistema ni de los datos de intl).
  static String _etiquetaDia(DateTime fecha) =>
      '${fecha.day} ${_mesesCortos[fecha.month - 1]} ${fecha.year}';

  String get _etiquetaFiltro =>
      '${_etiquetaDia(_desde)} - ${_etiquetaDia(_hasta)}';

  List<Abono> get _filtrados {
    final desde = DateTime(_desde.year, _desde.month, _desde.day);
    final hasta = DateTime(_hasta.year, _hasta.month, _hasta.day);
    return _abonos.where((a) {
      if (_creditoSel != null && a.idCliente != _creditoSel!.idCliente) {
        return false;
      }
      // Se compara en hora local (Peru), igual que el web: el ISO del servidor
      // suele venir en UTC y sin convertir un abono de las 22:xx caeria en el
      // dia siguiente.
      final f = a.fechaPago?.toLocal();
      if (f == null) return false;
      final dia = DateTime(f.year, f.month, f.day);
      return !dia.isBefore(desde) && !dia.isAfter(hasta);
    }).toList();
  }

  List<Abono> get _visibles {
    final lista = _filtrados;
    if (_todos) return lista;
    return lista.take(20).toList();
  }

  /// Creditos de la ruta (para el tab CREDITOS), filtrados por el cliente.
  List<Credito> get _creditosListado {
    if (_creditoSel == null) return _creditos;
    return _creditos.where((c) => c.idCliente == _creditoSel!.idCliente).toList();
  }

  // ---------------------------------------------------------------------------
  // Acciones
  // ---------------------------------------------------------------------------

  Future<void> _abrirSelectorCliente() async {
    // Un credito activo por cliente: SOLO los que tienen saldo pendiente
    // (saldo > 0), igual que `clientesActivos` del web. Los clientes cuyo
    // credito ya esta en 0 (pagado) salen en rojo, no en negro.
    final activos = <int, Credito>{};
    for (final c in _creditos) {
      if (c.saldoActual <= 0) continue;
      activos.putIfAbsent(c.idCliente, () => c);
    }
    // Igual que el header del web: los clientes se listan por `id_cliente`.
    final clientes = _clientesPorId.values.toList()
      ..sort((a, b) => a.idCliente.compareTo(b.idCliente));

    final elegido = await showModalBottomSheet<Credito?>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _SelectorClienteSheet(
        clientes: clientes,
        activos: activos,
        seleccionado: _creditoSel?.idCliente,
      ),
    );
    if (!mounted) return;
    setState(() => _creditoSel = elegido);
  }

  Future<void> _abrirFiltroFecha() async {
    final resultado = await showModalBottomSheet<_FiltroFechaResult>(
      context: context,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _FiltroFechaSheet(periodo: _periodo, desde: _desde, hasta: _hasta),
    );
    if (resultado == null || !mounted) return;
    setState(() {
      _periodo = resultado.periodo;
      _desde = resultado.desde;
      _hasta = resultado.hasta;
    });
  }

  Future<void> _verHistorial(Abono abono) async {
    final credito = _creditosPorId[abono.idCredito];
    final accion = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      backgroundColor: Colors.white,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _DetalleAbonoSheet(
        abono: abono,
        credito: credito,
        nombreCliente: _nombreDeCliente(abono.idCliente),
        nombreUsuario: _usuarioDeAbono(abono),
      ),
    );
    if (accion == null || !mounted) return;

    if (accion == 'editar' && credito != null) {
      await Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => AbonoFormScreen(credito: credito, abono: abono),
        ),
      );
      if (mounted) await _trasGuardar();
    } else if (accion == 'eliminar') {
      await _confirmarEliminar(abono);
    }
  }

  Future<void> _confirmarEliminar(Abono abono) async {
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Eliminar abono'),
        content: Text(
          'Se eliminara el abono de ${Moneda.formatear(abono.montoAbono)}'
          '${abono.pendiente ? ' (aun no sincronizado)' : ''}. ¿Continuar?',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancelar')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Eliminar')),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;
    await AppScope.of(context).eliminarAbono(abono);
    if (mounted) await _trasGuardar();
  }

  String _nombreDeCliente(int idCliente) {
    final cliente = _clientesPorId[idCliente];
    if (cliente != null) return cliente.etiqueta;
    return _creditosPorId.values
            .firstWhere(
              (c) => c.idCliente == idCliente,
              orElse: () => const Credito(idCredito: 0, idCliente: 0, idRuta: 0),
            )
            .clienteNombre ??
        'Cliente #$idCliente';
  }

  /// Solo se conoce el nombre del usuario que tiene la sesion abierta.
  String _nombreUsuario(int? idUsuario) {
    if (idUsuario == null) return '---';
    final usuario = AppScope.of(context).usuario;
    if (usuario != null && usuario.id == idUsuario) return usuario.nombreVisible;
    return '---';
  }

  /// Igual que el web: las acciones se muestran segun los permisos del rol.
  /// Si el usuario aun no tiene cargados los permisos, no se ocultan acciones
  /// (comportamiento permisivo, igual que el resto de la app).
  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  /// Nombre de la forma de pago, igual que el web (credito.tipoPago.nombre,
  /// con "Diario" por defecto). Si el servidor no manda el nombre, se resuelve
  /// con el catalogo local (id -> nombre).
  String _formaPago(Credito? credito) {
    final nombre = credito?.formaPagoNombre;
    if (nombre != null && nombre.isNotEmpty) return nombre;

    final codigo = credito?.formaPago;
    if (codigo != null && codigo.isNotEmpty) {
      final id = int.tryParse(codigo);
      if (id != null) {
        for (final forma in AppScope.of(context).catalogo.formasPago) {
          if (forma.id == id) return forma.nombre;
        }
      }
      return codigo;
    }
    return 'Diario';
  }

  /// Usuario que registro el abono: el nombre que viene del servidor o, si no
  /// esta disponible, el de la sesion abierta.
  String _usuarioDeAbono(Abono abono) {
    final nombre = abono.usuarioNombre;
    if (nombre != null && nombre.isNotEmpty) return nombre;
    return _nombreUsuario(abono.idUsuario);
  }

  Future<void> _editarAbono(Abono abono, Credito credito) async {
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => AbonoFormScreen(credito: credito, abono: abono),
      ),
    );
    if (mounted) await _trasGuardar();
  }

  // ---------------------------------------------------------------------------
  // Build
  // ---------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: _shellFondo,
      appBar: AppBar(
        title: const Text('Abonos'),
        actions: [
          // Chip de ruta: se mantiene visible arriba y permite cambiar de ruta.
          // Al cambiarla se recarga sola la lista de la nueva ruta.
          ChipRuta(onCambio: _cargar),
          const SizedBox(width: 4),
          const BotonSync(),
        ],
      ),
      drawer: const MenuLateral(activo: 'abonos'),
      body: _cargando
          ? const Center(child: CircularProgressIndicator())
          : RefreshIndicator(
              onRefresh: _cargar,
              child: ListView(
                padding: const EdgeInsets.fromLTRB(8, 8, 8, 32),
                children: [
                  _selectorCliente(),
                  // El panel resumen + pago se muestra siempre, igual que la web.
                  // Sin cliente queda con valores vacios ("---" / S/ 0.00) y el
                  // boton PAGAR avisa que hay que elegir un cliente.
                  PanelPagoAbono(
                    key: ValueKey(
                      'panel-$_refresco-${_creditoSel?.idCredito ?? 0}-${_creditoSel?.idCliente ?? 0}',
                    ),
                    credito: _creditoSel ??
                        const Credito(idCredito: 0, idCliente: 0, idRuta: 0),
                    onGuardado: _trasRegistrar,
                    // Tercer boton del panel: muestra el listado de creditos.
                    onVerCreditos: () => setState(() => _tab = 'creditos'),
                  ),
                  _botonFiltroFecha(),
                  _cabeceraListado(),
                  _barraListado(),
                  ..._contenidoListado(),
                ],
              ),
            ),
    );
  }

  // ---------------------------------------------------------------------------
  // Selector de cliente
  // ---------------------------------------------------------------------------

  Widget _selectorCliente() {
    final seleccionado = _creditoSel;
    final nombre = seleccionado == null
        ? 'Todos los clientes'
        : (_clientesPorId[seleccionado.idCliente]?.etiqueta ??
            seleccionado.clienteNombre ??
            'Cliente #${seleccionado.idCliente}');

    // Cliente sin credito activo (ningun credito con saldo pendiente): se pinta
    // en rojo igual que en el selector y que el header del web.
    final sinCredito = seleccionado != null &&
        !_creditos.any(
          (c) => c.idCliente == seleccionado.idCliente && c.saldoActual > 0,
        );

    return Container(
      margin: const EdgeInsets.symmetric(vertical: 5),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        boxShadow: const [
          BoxShadow(color: Color(0x141F2937), offset: Offset(0, 3), blurRadius: 10),
        ],
      ),
      child: Row(
        children: [
          Expanded(
            child: Material(
              color: Colors.white,
              borderRadius: BorderRadius.circular(10),
              child: InkWell(
                borderRadius: BorderRadius.circular(10),
                onTap: _abrirSelectorCliente,
                child: Container(
                  padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
                  decoration: BoxDecoration(
                    border: Border.all(color: _bordeSuave),
                    borderRadius: BorderRadius.circular(10),
                  ),
                  child: Row(
                    children: [
                      const Icon(Icons.person_search_outlined, size: 18, color: _azulTexto),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          nombre,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: seleccionado == null
                                ? _labelColor
                                : (sinCredito ? const Color(0xFFB91C1C) : _valorColor),
                            fontSize: 14,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                      ),
                      const Icon(Icons.keyboard_arrow_down, size: 18, color: _labelColor),
                    ],
                  ),
                ),
              ),
            ),
          ),
          if (seleccionado != null)
            IconButton(
              tooltip: 'Quitar cliente',
              onPressed: () => setState(() => _creditoSel = null),
              icon: const Icon(Icons.close, size: 20, color: _labelColor),
            ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Filtro de fecha
  // ---------------------------------------------------------------------------

  Widget _botonFiltroFecha() {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Material(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: _abrirFiltroFecha,
          child: Container(
            height: 46,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            decoration: BoxDecoration(
              border: Border.all(color: _bordeSuave),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                const Icon(Icons.calendar_today_outlined, size: 16, color: _azulTexto),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(
                    _etiquetaFiltro,
                    style: const TextStyle(
                      color: _valorColor,
                      fontSize: 13,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const Icon(Icons.keyboard_arrow_down, size: 18, color: _labelColor),
              ],
            ),
          ),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Cabecera del listado (toggle ABONOS / CREDITOS)
  // ---------------------------------------------------------------------------

  Widget _cabeceraListado() {
    return Padding(
      padding: const EdgeInsets.only(top: 10, bottom: 6),
      child: Row(
        children: [
          Expanded(
            child: Text(
              _tab == 'abonos' ? 'LISTADO DE ABONOS' : 'LISTADO DE CRÉDITOS',
              style: const TextStyle(
                color: _labelColor,
                fontSize: 13,
                fontWeight: FontWeight.w900,
                letterSpacing: 0.6,
              ),
            ),
          ),
          _SegmentedToggle(
            valor: _tab,
            opciones: const [
              _SegItem('abonos', 'ABONOS'),
              _SegItem('creditos', 'CRÉDITOS'),
            ],
            onCambio: (valor) => setState(() => _tab = valor),
          ),
        ],
      ),
    );
  }

  Widget _barraListado() {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: _bordeSuave),
      ),
      child: Row(
        children: [
          const Icon(Icons.menu, size: 18, color: _azulTexto),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _tab == 'abonos' ? 'Mostrar abonos' : 'Mostrar créditos',
                  style: const TextStyle(
                    color: _valorColor,
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const Text(
                  'Del filtro seleccionado',
                  style: TextStyle(color: _labelColor, fontSize: 11),
                ),
              ],
            ),
          ),
          if (_tab == 'abonos')
            DropdownButton<bool>(
              value: _todos,
              underline: const SizedBox.shrink(),
              style: const TextStyle(
                color: _valorColor,
                fontSize: 12,
                fontWeight: FontWeight.w700,
              ),
              items: const [
                DropdownMenuItem(value: false, child: Text('20 por página')),
                DropdownMenuItem(value: true, child: Text('Todos los filtrados')),
              ],
              onChanged: (valor) => setState(() => _todos = valor ?? false),
            ),
        ],
      ),
    );
  }

  List<Widget> _contenidoListado() {
    if (_tab == 'creditos') {
      final creditos = _creditosListado;
      if (creditos.isEmpty) {
        return [_vacio('No hay créditos para el filtro seleccionado.')];
      }
      return creditos.map(_tarjetaCredito).toList();
    }

    final abonos = _visibles;
    if (abonos.isEmpty) {
      return [_vacio('No hay abonos para el filtro seleccionado.')];
    }

    final tarjetas = abonos.map(_tarjetaAbono).toList();
    if (!_todos && _filtrados.length > abonos.length) {
      tarjetas.add(
        Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Text(
            'Mostrando 20 de ${_filtrados.length}. Cambia a "Todos los filtrados" para ver más.',
            textAlign: TextAlign.center,
            style: const TextStyle(color: _labelColor, fontSize: 12),
          ),
        ),
      );
    }
    return tarjetas;
  }

  Widget _vacio(String texto) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 28),
      alignment: Alignment.center,
      child: Text(texto, style: const TextStyle(color: _labelColor)),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de abono
  // ---------------------------------------------------------------------------

  Widget _tarjetaAbono(Abono abono) {
    final devolucion = abono.esDevolucion;
    final credito = _creditosPorId[abono.idCredito];
    final cantidad = abono.primerConcepto?.monto ?? abono.montoAbono;

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: _bordeSuave),
        boxShadow: const [
          BoxShadow(color: Color(0x0F0F172A), offset: Offset(0, 2), blurRadius: 8),
        ],
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  abono.clienteNombre ?? _nombreDeCliente(abono.idCliente),
                  style: const TextStyle(
                    color: _valorColor,
                    fontSize: 15,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              _badge(devolucion),
            ],
          ),
          const SizedBox(height: 10),
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _campo('FECHA', Fechas.fechaHora(abono.fechaPago?.toIso8601String())),
                    _campo('FORMA DE PAGO', _formaPago(credito)),
                    _campo('DETALLE', abono.metodoPago),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _campo('USUARIO', _usuarioDeAbono(abono)),
                    _campo('CANTIDAD', Moneda.formatear(cantidad)),
                    _campo('MONTO', Moneda.formatear(abono.montoAbono)),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          _accionesAbono(abono),
        ],
      ),
    );
  }

  Widget _badge(bool devolucion) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: devolucion ? _rojo : _verde,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        devolucion ? 'DEVOLUCIÓN' : 'ABONO',
        style: const TextStyle(
          color: Colors.white,
          fontSize: 10,
          fontWeight: FontWeight.w900,
          letterSpacing: 0.6,
        ),
      ),
    );
  }

  Widget _campo(String etiqueta, String valor) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            etiqueta,
            style: const TextStyle(
              color: Color(0xFF94A3B8),
              fontSize: 10,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.4,
            ),
          ),
          const SizedBox(height: 1),
          Text(
            valor,
            style: const TextStyle(
              color: _valorColor,
              fontSize: 13,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );
  }

  /// Fila de acciones de la tarjeta, igual que el web: HISTORIAL siempre, y
  /// Editar / Eliminar segun los permisos del rol del usuario.
  ///
  /// Los botones se reparten el ancho por igual: con 3 ocupan un tercio cada
  /// uno, con 2 la mitad, y con 1 ocupa todo el ancho.
  Widget _accionesAbono(Abono abono) {
    final credito = _creditosPorId[abono.idCredito];

    final botones = <Widget>[
      _botonAccion(
        texto: 'HISTORIAL',
        icono: Icons.menu,
        color: _labelColor,
        onTap: () => _verHistorial(abono),
      ),
      if (_puede('Actualizar Abonos'))
        _botonAccion(
          texto: 'Editar',
          icono: Icons.edit_outlined,
          color: _azulTexto,
          onTap: credito == null ? null : () => _editarAbono(abono, credito),
        ),
      if (_puede('Eliminar Abonos'))
        _botonAccion(
          texto: 'Eliminar',
          icono: Icons.delete_outline,
          color: _rojo,
          onTap: () => _confirmarEliminar(abono),
        ),
    ];

    return Row(
      children: [
        for (var i = 0; i < botones.length; i++) ...[
          if (i > 0) const SizedBox(width: 8),
          Expanded(child: botones[i]),
        ],
      ],
    );
  }

  /// Boton plano con fondo de color, mismo estilo que el "btn" del web.
  Widget _botonAccion({
    required String texto,
    required IconData icono,
    required Color color,
    required VoidCallback? onTap,
  }) {
    return Material(
      color: onTap == null ? color.withValues(alpha: 0.5) : color,
      borderRadius: BorderRadius.circular(6),
      child: InkWell(
        borderRadius: BorderRadius.circular(6),
        onTap: onTap,
        child: SizedBox(
          height: 36,
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              Icon(icono, size: 15, color: Colors.white),
              const SizedBox(width: 5),
              Flexible(
                child: Text(
                  texto,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 12,
                    fontWeight: FontWeight.w900,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de credito (tab CREDITOS)
  // ---------------------------------------------------------------------------

  Widget _tarjetaCredito(Credito credito) {
    final nombre = credito.clienteNombre ?? _nombreDeCliente(credito.idCliente);
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: _bordeSuave),
      ),
      child: Row(
        children: [
          const CircleAvatar(
            radius: 18,
            backgroundColor: Color(0xFFE0F2FE),
            child: Icon(Icons.description_outlined, size: 18, color: _azulTexto),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  nombre,
                  style: const TextStyle(
                    color: _valorColor,
                    fontSize: 14,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  'Crédito: ${Moneda.formatear(credito.valorCredito)} · '
                  'Cuota: ${Moneda.formatear(credito.valorCuota)}'
                  '${credito.fechaVencimiento != null ? ' · Vence: ${Fechas.fecha(credito.fechaVencimiento)}' : ''}',
                  style: const TextStyle(color: _labelColor, fontSize: 11),
                ),
              ],
            ),
          ),
          const SizedBox(width: 8),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              const Text('Saldo', style: TextStyle(color: _labelColor, fontSize: 10)),
              Text(
                Moneda.formatear(credito.saldoActual),
                style: const TextStyle(
                  color: _valorColor,
                  fontSize: 14,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }
}

// -----------------------------------------------------------------------------
// Widgets de apoyo
// -----------------------------------------------------------------------------

class _SegItem {
  const _SegItem(this.valor, this.texto);
  final String valor;
  final String texto;
}

/// Toggle tipo "pill" (ABONOS / CREDITOS) igual al del web.
class _SegmentedToggle extends StatelessWidget {
  const _SegmentedToggle({
    required this.valor,
    required this.opciones,
    required this.onCambio,
  });

  final String valor;
  final List<_SegItem> opciones;
  final ValueChanged<String> onCambio;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(
        color: const Color(0xFFF1F5F9),
        borderRadius: BorderRadius.circular(50),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          for (final opcion in opciones)
            GestureDetector(
              onTap: () => onCambio(opcion.valor),
              child: Container(
                padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
                decoration: BoxDecoration(
                  color: opcion.valor == valor ? _azul : Colors.transparent,
                  borderRadius: BorderRadius.circular(50),
                ),
                child: Text(
                  opcion.texto,
                  style: TextStyle(
                    color: opcion.valor == valor ? Colors.white : _labelColor,
                    fontSize: 10,
                    fontWeight: FontWeight.w900,
                    letterSpacing: 0.6,
                  ),
                ),
              ),
            ),
        ],
      ),
    );
  }
}

/// Hoja de seleccion de cliente con buscador (igual al selector del web).
///
/// Se listan los clientes de la ruta (los activos). Los que no tienen credito
/// con saldo pendiente se pintan en rojo, igual que `clientesActivos` del web.
class _SelectorClienteSheet extends StatefulWidget {
  const _SelectorClienteSheet({
    required this.clientes,
    required this.activos,
    this.seleccionado,
  });

  final List<Cliente> clientes;

  /// Creditos activos por cliente (idCliente -> credito con saldo pendiente).
  final Map<int, Credito> activos;

  final int? seleccionado;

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

  bool _tieneCreditoActivo(Cliente cliente) =>
      widget.activos.containsKey(cliente.idCliente);

  List<Cliente> get _visibles {
    // Mismo orden que el header del web: por `id_cliente` (no alfabetico).
    final lista = widget.clientes.where((c) => c.activo).toList()
      ..sort((a, b) => a.idCliente.compareTo(b.idCliente));
    if (_texto.trim().isEmpty) return lista;
    final patron = _texto.trim().toLowerCase();
    return lista.where((c) => c.etiqueta.toLowerCase().contains(patron)).toList();
  }

  /// Devuelve el credito del cliente (o uno vacio si no tiene credito activo).
  Credito _creditoDe(Cliente cliente) =>
      widget.activos[cliente.idCliente] ??
      Credito(
        idCredito: 0,
        idCliente: cliente.idCliente,
        idRuta: cliente.idRuta ?? 0,
        clienteNombre: cliente.etiqueta,
      );

  @override
  Widget build(BuildContext context) {
    final lista = _visibles;
    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
            child: Row(
              children: [
                const Expanded(
                  child: Text(
                    'Seleccionar cliente',
                    style: TextStyle(
                      color: _valorColor,
                      fontSize: 16,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
                IconButton(
                  onPressed: () => Navigator.pop(context),
                  icon: const Icon(Icons.close, color: _labelColor),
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
                fillColor: const Color(0xFFF8FAFC),
                border: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: const BorderSide(color: _bordeSuave),
                ),
                enabledBorder: OutlineInputBorder(
                  borderRadius: BorderRadius.circular(10),
                  borderSide: const BorderSide(color: _bordeSuave),
                ),
              ),
            ),
          ),
          const SizedBox(height: 8),
          ListTile(
            leading: const Icon(Icons.people_outline, color: _azulTexto),
            title: const Text(
              'Todos los clientes',
              style: TextStyle(fontWeight: FontWeight.w700),
            ),
            selected: widget.seleccionado == null,
            onTap: () => Navigator.pop(context, null),
          ),
          const Divider(height: 1),
          Flexible(
            child: lista.isEmpty
                ? const Padding(
                    padding: EdgeInsets.all(24),
                    child: Text('Sin resultados.', style: TextStyle(color: _labelColor)),
                  )
                : ListView.builder(
                    shrinkWrap: true,
                    itemCount: lista.length,
                    itemBuilder: (_, indice) {
                      final c = lista[indice];
                      final activo = _tieneCreditoActivo(c);
                      final color = activo ? _valorColor : const Color(0xFFB91C1C);
                      return ListTile(
                        title: Text(
                          c.etiqueta,
                          style: TextStyle(
                            color: color,
                            fontWeight: activo ? FontWeight.w700 : FontWeight.w800,
                          ),
                        ),
                        subtitle: Text(
                          activo
                              ? 'Saldo: ${Moneda.formatear(widget.activos[c.idCliente]!.saldoActual)}'
                              : 'Sin crédito activo',
                          style: TextStyle(
                            color: activo ? _labelColor : const Color(0xFFB91C1C),
                            fontSize: 12,
                          ),
                        ),
                        onTap: () => Navigator.pop(context, _creditoDe(c)),
                      );
                    },
                  ),
          ),
        ],
      ),
    );
  }
}

/// Resultado del filtro de fecha.
class _FiltroFechaResult {
  const _FiltroFechaResult(this.periodo, this.desde, this.hasta);
  final String periodo;
  final DateTime desde;
  final DateTime hasta;
}

/// Hoja del filtro de fecha (periodos + rango personalizado).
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
    ['semana', 'Semana actual'],
    ['mes', 'Mes actual'],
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
        case 'mes':
          _desde = DateTime(hoy.year, hoy.month, 1);
          _hasta = d0;
          break;
        case 'todos':
          _desde = DateTime(2000);
          _hasta = DateTime(2100);
          break;
        case 'personalizado':
          break;
        default:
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
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text(
              'Filtrar por fecha',
              style: TextStyle(
                color: _valorColor,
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
                Expanded(child: _cajaFecha('Desde', _desde, () => _elegir(esDesde: true))),
                const SizedBox(width: 10),
                Expanded(child: _cajaFecha('Hasta', _hasta, () => _elegir(esDesde: false))),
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

  Widget _cajaFecha(String etiqueta, DateTime fecha, VoidCallback onTap) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          border: Border.all(color: _bordeSuave),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(etiqueta, style: const TextStyle(color: _labelColor, fontSize: 11)),
            const SizedBox(height: 2),
            Text(
              Fechas.fecha(fecha.toIso8601String()),
              style: const TextStyle(
                color: _valorColor,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Detalle de un abono dentro de una hoja, con las acciones permitidas.
class _DetalleAbonoSheet extends StatelessWidget {
  const _DetalleAbonoSheet({
    required this.abono,
    required this.credito,
    required this.nombreCliente,
    required this.nombreUsuario,
  });

  final Abono abono;
  final Credito? credito;
  final String nombreCliente;
  final String nombreUsuario;

  bool _puede(BuildContext context, String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  @override
  Widget build(BuildContext context) {
    final concepto = abono.primerConcepto;
    final path = concepto?.fotoLocalPath;
    final url = concepto?.fotoUrl;
    final tieneFoto = (path != null && File(path).existsSync()) || (url != null && url.isNotEmpty);

    return SafeArea(
      child: SingleChildScrollView(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Expanded(
                    child: Text(
                      nombreCliente,
                      style: const TextStyle(
                        color: _valorColor,
                        fontSize: 16,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  Container(
                    padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                    decoration: BoxDecoration(
                      color: abono.esDevolucion ? _rojo : _verde,
                      borderRadius: BorderRadius.circular(6),
                    ),
                    child: Text(
                      abono.esDevolucion ? 'DEVOLUCIÓN' : 'ABONO',
                      style: const TextStyle(
                        color: Colors.white,
                        fontSize: 10,
                        fontWeight: FontWeight.w900,
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              _fila('Fecha', Fechas.fechaHora(abono.fechaPago?.toIso8601String())),
              _fila('Usuario', nombreUsuario),
              _fila('Forma de pago', credito?.formaPagoNombre ?? credito?.formaPago ?? 'Diario'),
              _fila('Detalle', abono.metodoPago),
              _fila('Cantidad', Moneda.formatear(concepto?.monto ?? abono.montoAbono)),
              _fila('Monto', Moneda.formatear(abono.montoAbono)),
              _fila('Saldo anterior', Moneda.formatear(abono.saldoAnterior)),
              _fila('Saldo posterior', Moneda.formatear(abono.saldoPosterior)),
              if (abono.observaciones != null && abono.observaciones!.isNotEmpty)
                _fila('Comentario', abono.observaciones!),
              if (tieneFoto) ...[
                const SizedBox(height: 8),
                ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: SizedBox(
                    width: double.infinity,
                    height: 180,
                    child: (path != null && File(path).existsSync())
                        ? Image.file(File(path), fit: BoxFit.cover)
                        : Image.network(url!, fit: BoxFit.cover),
                  ),
                ),
              ],
              const SizedBox(height: 14),
              Row(
                children: [
                  if (_puede(context, 'Actualizar Abonos'))
                    Expanded(
                      child: OutlinedButton.icon(
                        onPressed: credito == null
                            ? null
                            : () => Navigator.pop(context, 'editar'),
                        icon: const Icon(Icons.edit_outlined, size: 18),
                        label: const Text('Editar'),
                      ),
                    ),
                  if (_puede(context, 'Eliminar Abonos')) ...[
                    const SizedBox(width: 10),
                    Expanded(
                      child: FilledButton.icon(
                        style: FilledButton.styleFrom(backgroundColor: _rojo),
                        onPressed: () => Navigator.pop(context, 'eliminar'),
                        icon: const Icon(Icons.delete_outline, size: 18),
                        label: const Text('Eliminar'),
                      ),
                    ),
                  ],
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _fila(String etiqueta, String valor) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 120,
            child: Text(
              etiqueta,
              style: const TextStyle(
                color: _labelColor,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
          Expanded(
            child: Text(
              valor,
              style: const TextStyle(
                color: _valorColor,
                fontSize: 13,
                fontWeight: FontWeight.w700,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
