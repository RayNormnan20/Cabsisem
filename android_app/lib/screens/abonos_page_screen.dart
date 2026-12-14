import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../widgets/abono_pago_panel.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'abono_form_screen.dart';
import 'conceptos_abonos_screen.dart';
import 'historial_abonos_screen.dart';

/// Colores de acento tomados del CSS de la vista responsive del web.
/// Los colores de superficie, texto y borde se resuelven con [AppColors] para
/// respetar el modo oscuro global.
const Color _azul = Color(0xFF0EA5E9);
const Color _verde = Color(0xFF22C55E);
const Color _rojo = Color(0xFFF43F5E);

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

  /// Lee los creditos, clientes y abonos del almacen local.
  ///
  /// La lectura es local (rapida) y nunca bloquea la pantalla con un spinner:
  /// si algo falla se conserva lo que ya estaba en memoria y la vista sigue
  /// usable. Asi editar un abono no puede dejar "cargando" esta ni otra vista.
  Future<void> _cargar() async {
    try {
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
        // Si el cliente elegido desaparecio, se limpia la seleccion.
        if (_creditoSel != null &&
            _creditoSel!.idCredito != 0 &&
            !_creditosPorId.containsKey(_creditoSel!.idCredito)) {
          _creditoSel = null;
        }
      });
    } catch (_) {
      // Se mantiene lo que ya estaba en memoria.
    }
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

  /// Igual que el web: al registrar un concepto de caja (uno "sin cliente",
  /// como Otros egresos, Sueldo cobrador o Entrega E.) se lleva al listado de
  /// Conceptos de Abonos.
  Future<void> _trasRegistrarConcepto() async {
    await _trasRegistrar();
    if (!mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => const ConceptosAbonosScreen()),
    );
    if (mounted) await _cargar();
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
    final c = AppColors.of(context);
    // Un credito activo por cliente: SOLO los que tienen saldo pendiente
    // (saldo > 0), igual que `clientesActivos` del web. Los clientes cuyo
    // credito ya esta en 0 (pagado) salen en rojo, no en negro.
    final activos = <int, Credito>{};
    for (final credito in _creditos) {
      if (credito.saldoActual <= 0) continue;
      activos.putIfAbsent(credito.idCliente, () => credito);
    }
    // Igual que el header del web: los clientes se listan por `id_cliente`.
    final clientes = _clientesPorId.values.toList()
      ..sort((a, b) => a.idCliente.compareTo(b.idCliente));

    final elegido = await showModalBottomSheet<Credito?>(
      context: context,
      isScrollControlled: true,
      backgroundColor: c.tarjeta,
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
    final c = AppColors.of(context);
    final resultado = await showModalBottomSheet<_FiltroFechaResult>(
      context: context,
      backgroundColor: c.tarjeta,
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

  /// Abre la vista "Historial de Abonos" del credito (port de
  /// `route('...historial-credito')` del web: el mismo boton HISTORIAL del
  /// listado y el boton junto a PAGAR llevan aqui).
  Future<void> _abrirHistorialCredito(Credito? credito) async {
    if (credito == null) return;
    await Navigator.of(context).push(
      MaterialPageRoute(
        builder: (_) => HistorialAbonosScreen(credito: credito),
      ),
    );
    if (mounted) await _cargar();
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
    final c = AppColors.of(context);
    return Scaffold(
      backgroundColor: c.fondo,
      appBar: AppBar(
        title: const Text('Abonos'),
        actions: [
          // Chip de ruta: se mantiene visible arriba y permite cambiar de ruta.
          // Al cambiarla se recarga sola la lista de la nueva ruta.
          ChipRuta(onCambio: _cargar),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'abonos'),
      // La lectura es local y rapida: nunca se muestra un spinner de pantalla
      // completa, (asi registrar un abono no deja la vista "cargando").
      body: RefreshIndicator(
        onRefresh: _cargar,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(8, 8, 8, 32),
          children: [
            _selectorCliente(context),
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
              // Un concepto de caja (sin cliente) lleva a Conceptos de Abonos.
              onConceptoRegistrado: _trasRegistrarConcepto,
              // Primer boton del panel (a la izquierda de PAGAR): abre el
              // mismo "Historial de Abonos" del credito que el web.
              onVerHistorial: () => _abrirHistorialCredito(_creditoSel),
              // Tercer boton del panel: muestra el listado de creditos.
              onVerCreditos: () => setState(() => _tab = 'creditos'),
            ),
            _botonFiltroFecha(context),
            _cabeceraListado(context),
            _barraListado(context),
            ..._contenidoListado(context),
          ],
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Selector de cliente
  // ---------------------------------------------------------------------------

  Widget _selectorCliente(BuildContext context) {
    final c = AppColors.of(context);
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
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        boxShadow: const [
          BoxShadow(color: Color(0x141F2937), offset: Offset(0, 3), blurRadius: 10),
        ],
      ),
      child: Row(
        children: [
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
                      Icon(Icons.person_search_outlined, size: 18, color: c.azulTexto),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          nombre,
                          overflow: TextOverflow.ellipsis,
                          style: TextStyle(
                            color: seleccionado == null
                                ? c.label
                                : (sinCredito ? const Color(0xFFB91C1C) : c.texto),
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
          if (seleccionado != null)
            IconButton(
              tooltip: 'Quitar cliente',
              onPressed: () => setState(() => _creditoSel = null),
              icon: Icon(Icons.close, size: 20, color: c.label),
            ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Filtro de fecha
  // ---------------------------------------------------------------------------

  Widget _botonFiltroFecha(BuildContext context) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 5),
      child: Material(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: _abrirFiltroFecha,
          child: Container(
            height: 46,
            padding: const EdgeInsets.symmetric(horizontal: 14),
            decoration: BoxDecoration(
              border: Border.all(color: c.borde),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                Icon(Icons.calendar_today_outlined, size: 16, color: c.azulTexto),
                const SizedBox(width: 10),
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
    );
  }

  // ---------------------------------------------------------------------------
  // Cabecera del listado (toggle ABONOS / CREDITOS)
  // ---------------------------------------------------------------------------

  Widget _cabeceraListado(BuildContext context) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(top: 10, bottom: 6),
      child: Row(
        children: [
          Expanded(
            child: Text(
              _tab == 'abonos' ? 'LISTADO DE ABONOS' : 'LISTADO DE CRÉDITOS',
              style: TextStyle(
                color: c.label,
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

  Widget _barraListado(BuildContext context) {
    final c = AppColors.of(context);
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.borde),
      ),
      child: Row(
        children: [
          Icon(Icons.menu, size: 18, color: c.azulTexto),
          const SizedBox(width: 10),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _tab == 'abonos' ? 'Mostrar abonos' : 'Mostrar créditos',
                  style: TextStyle(
                    color: c.texto,
                    fontSize: 13,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                Text(
                  'Del filtro seleccionado',
                  style: TextStyle(color: c.label, fontSize: 11),
                ),
              ],
            ),
          ),
          if (_tab == 'abonos')
            DropdownButton<bool>(
              value: _todos,
              underline: const SizedBox.shrink(),
              style: TextStyle(
                color: c.texto,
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

  List<Widget> _contenidoListado(BuildContext context) {
    final c = AppColors.of(context);
    if (_tab == 'creditos') {
      final creditos = _creditosListado;
      if (creditos.isEmpty) {
        return [_vacio(context, 'No hay créditos para el filtro seleccionado.')];
      }
      return creditos.map((credito) => _tarjetaCredito(context, credito)).toList();
    }

    final abonos = _visibles;
    if (abonos.isEmpty) {
      return [_vacio(context, 'No hay abonos para el filtro seleccionado.')];
    }

    final tarjetas = abonos.map((abono) => _tarjetaAbono(context, abono)).toList();
    if (!_todos && _filtrados.length > abonos.length) {
      tarjetas.add(
        Padding(
          padding: const EdgeInsets.only(top: 4),
          child: Text(
            'Mostrando 20 de ${_filtrados.length}. Cambia a "Todos los filtrados" para ver más.',
            textAlign: TextAlign.center,
            style: TextStyle(color: c.label, fontSize: 12),
          ),
        ),
      );
    }
    return tarjetas;
  }

  Widget _vacio(BuildContext context, String texto) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 28),
      alignment: Alignment.center,
      child: Text(texto, style: TextStyle(color: c.label)),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de abono
  // ---------------------------------------------------------------------------

  Widget _tarjetaAbono(BuildContext context, Abono abono) {
    final c = AppColors.of(context);
    final devolucion = abono.esDevolucion;
    final credito = _creditosPorId[abono.idCredito];

    // Igual que el listado del web: "Cantidad" es el monto total del abono
    // (monto_abono) y "Detalle"/"Monto" listan TODOS los conceptos del abono,
    // porque una misma fila puede tener varios metodos de pago.
    final detalle = abono.conceptos.isEmpty
        ? '—'
        : abono.conceptos.map((concepto) => concepto.tipoConcepto).join(' | ');
    final montos = abono.conceptos.isEmpty
        ? Moneda.formatear(abono.montoAbono)
        : abono.conceptos
            .map((concepto) => Moneda.formatear(concepto.monto))
            .join(' | ');

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.borde),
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
                  style: TextStyle(
                    color: c.texto,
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
                    _campo(context, 'FECHA', Fechas.fechaHora(abono.fechaPago?.toIso8601String())),
                    _campo(context, 'FORMA DE PAGO', _formaPago(credito)),
                    _campo(context, 'DETALLE', detalle),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _campo(context, 'USUARIO', _usuarioDeAbono(abono)),
                    _campo(context, 'CANTIDAD', Moneda.formatear(abono.montoAbono)),
                    _campo(context, 'MONTO', montos),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          _accionesAbono(context, abono),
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

  Widget _campo(BuildContext context, String etiqueta, String valor) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            etiqueta,
            style: TextStyle(
              color: c.labelTenue,
              fontSize: 10,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.4,
            ),
          ),
          const SizedBox(height: 1),
          Text(
            valor,
            style: TextStyle(
              color: c.texto,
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
  Widget _accionesAbono(BuildContext context, Abono abono) {
    final c = AppColors.of(context);
    final credito = _creditosPorId[abono.idCredito];

    final botones = <Widget>[
      _botonAccion(
        texto: 'HISTORIAL',
        icono: Icons.menu,
        color: c.label,
        onTap: credito == null ? null : () => _abrirHistorialCredito(credito),
      ),
      if (_puede('Actualizar Abonos'))
        _botonAccion(
          texto: 'Editar',
          icono: Icons.edit_outlined,
          color: c.azulTexto,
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

  Widget _tarjetaCredito(BuildContext context, Credito credito) {
    final c = AppColors.of(context);
    final nombre = credito.clienteNombre ?? _nombreDeCliente(credito.idCliente);
    // Igual que el web: el credito esta ACTIVO mientras tenga saldo pendiente.
    final activo = credito.saldoActual > 0;
    final vencido = activo && credito.vencido;

    // Cuota: en los creditos adicionales el web muestra el porcentaje de
    // interes en lugar del valor de la cuota.
    final cuota = credito.esAdicional
        ? Moneda.formatear(credito.porcentajeInteres)
        : Moneda.formatear(credito.valorCuota);
    final interes = '${_sinDecimales(credito.porcentajeInteres)} %';
    final detalle = credito.entrega?.trim();

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.borde),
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
                  nombre,
                  style: TextStyle(
                    color: c.texto,
                    fontSize: 14,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: 8),
              _badgeEstado(activo),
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
                    _campoCredito(context, 'FECHA', Fechas.fecha(credito.fechaCredito)),
                    _campoCredito(context, 'SALDO', Moneda.formatear(credito.saldoActual)),
                    _campoCredito(context, 'INTERÉS', interes),
                    _campoCredito(context, 'USUARIO', credito.usuarioCreador ?? 'Sin usuario'),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    _campoCredito(context, 'VALOR', Moneda.formatear(credito.valorCredito)),
                    _campoCredito(context, 'CUOTA', cuota),
                    _campoCredito(context, 'TIPO', _formaPago(credito)),
                    _campoCredito(
                      context,
                      'VENCIMIENTO',
                      Fechas.fecha(credito.fechaVencimiento),
                      color: vencido ? const Color(0xFFDC2626) : _verde,
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (detalle != null && detalle.isNotEmpty) ...[
            const SizedBox(height: 4),
            Container(
              width: double.infinity,
              padding: const EdgeInsets.all(8),
              decoration: BoxDecoration(
                color: c.tarjetaSuave,
                borderRadius: BorderRadius.circular(8),
              ),
              child: Text(
                'Detalle: $detalle',
                style: TextStyle(color: c.label, fontSize: 11.5),
              ),
            ),
          ],
          const SizedBox(height: 10),
          _botonAccion(
            texto: 'Ver Historial',
            icono: Icons.history,
            color: _azul,
            onTap: () => _abrirHistorialCredito(credito),
          ),
        ],
      ),
    );
  }

  /// Badge ACTIVO / PAGADO de la tarjeta de credito (igual que el web).
  Widget _badgeEstado(bool activo) {
    final fondo = activo ? const Color(0xFFDCFCE7) : const Color(0xFFFEE2E2);
    final texto = activo ? const Color(0xFF15803D) : const Color(0xFFB91C1C);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: fondo,
        borderRadius: BorderRadius.circular(6),
      ),
      child: Text(
        activo ? 'ACTIVO' : 'PAGADO',
        style: TextStyle(
          color: texto,
          fontSize: 10,
          fontWeight: FontWeight.w900,
          letterSpacing: 0.6,
        ),
      ),
    );
  }

  /// Campo etiqueta/valor del grid de la tarjeta de credito.
  Widget _campoCredito(
    BuildContext context,
    String etiqueta,
    String valor, {
    Color? color,
  }) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            etiqueta,
            style: TextStyle(
              color: c.labelTenue,
              fontSize: 10,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.4,
            ),
          ),
          const SizedBox(height: 1),
          Text(
            valor,
            style: TextStyle(
              color: color ?? c.texto,
              fontSize: 13,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    );
  }

  /// Muestra el numero sin decimales cuando son ".0" (p.ej. "10", no "10.0"),
  /// igual que el web.
  static String _sinDecimales(double valor) {
    if (valor == valor.roundToDouble()) return valor.toInt().toString();
    return valor.toString();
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
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.all(3),
      decoration: BoxDecoration(
        color: c.tarjetaSuave,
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
                    color: opcion.valor == valor ? Colors.white : c.label,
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
    final c = AppColors.of(context);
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
            onTap: () => Navigator.pop(context, null),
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
                      final activo = _tieneCreditoActivo(cliente);
                      final color = activo ? c.texto : const Color(0xFFB91C1C);
                      return ListTile(
                        title: Text(
                          cliente.etiqueta,
                          style: TextStyle(
                            color: color,
                            fontWeight: activo ? FontWeight.w700 : FontWeight.w800,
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
                        onTap: () => Navigator.pop(context, _creditoDe(cliente)),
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
                Expanded(child: _cajaFecha(context, 'Desde', _desde, () => _elegir(esDesde: true))),
                const SizedBox(width: 10),
                Expanded(child: _cajaFecha(context, 'Hasta', _hasta, () => _elegir(esDesde: false))),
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

  Widget _cajaFecha(BuildContext context, String etiqueta, DateTime fecha, VoidCallback onTap) {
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
