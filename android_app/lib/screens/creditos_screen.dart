import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'crear_credito_screen.dart';
import 'historial_abonos_screen.dart';

/// Lista de creditos activos de la ruta seleccionada.
///
/// Es el port fiel de la vista movil del web
/// (`list-creditos-responsive.blade.php`): una tarjeta por credito con la
/// franja lateral azul (activo) o naranja (pagado), la cabecera con el nombre
/// del cliente y su direccion mas el badge ACTIVO/PAGADO, las mismas 10 filas
/// y el boton "Ver Historial".
class CreditosScreen extends StatefulWidget {
  const CreditosScreen({super.key});

  @override
  State<CreditosScreen> createState() => _CreditosScreenState();
}

class _CreditosScreenState extends State<CreditosScreen> {
  final _busqueda = TextEditingController();

  /// Creditos activos (con saldo pendiente) de la ruta.
  List<Credito> _datos = const [];

  /// Todos los abonos de la ruta (para la fila "Abonos" de cada tarjeta).
  List<Abono> _abonos = const [];

  final Map<int, Cliente> _clientesPorId = {};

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
      // Cambio de ruta: se recarga con los creditos de la ruta nueva, sin
      // dejar los de la ruta anterior.
      _idRuta = idActual;
      _datos = const [];
      _abonos = const [];
      _clientesPorId.clear();
      _cargar();
    } else if ((_descargandoPrev && !estado.descargando) ||
        (_sincronizandoPrev && !estado.sincronizando)) {
      _cargar();
    }

    _descargandoPrev = estado.descargando;
    _sincronizandoPrev = estado.sincronizando;
  }

  @override
  void dispose() {
    _busqueda.dispose();
    super.dispose();
  }

  /// Lee los creditos, clientes y abonos del almacen local sin bloquear la
  /// pantalla con un spinner. Si falla, se conserva lo que ya estaba en memoria.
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

      setState(() {
        _abonos = abonos;
        // Esta seccion lista solo los creditos ACTIVOS de la ruta (con saldo
        // pendiente), igual que la pestana "Créditos" del web.
        _datos = creditos.where((c) => c.saldoActual > 0).toList();
      });
    } catch (_) {
      // Se mantiene la lista anterior.
    }
  }

  Future<void> _recargar() async {
    await _cargar();
  }

  /// Abre el "Historial de Abonos" del credito, igual que el boton
  /// "Ver Historial" de la tarjeta del web.
  Future<void> _abrirHistorial(Credito credito) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HistorialAbonosScreen(credito: credito)),
    );
    if (mounted) await _recargar();
  }

  /// Abre el formulario "Crear Crédito" (mismo del web) y recarga la lista.
  Future<void> _crearCredito() async {
    final creado = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => const CrearCreditoScreen()),
    );
    if (creado == true && mounted) await _recargar();
  }

  /// Igual que el menu: sin permisos cargados se asume que si puede.
  bool _puede(AppState estado, String permiso) {
    final usuario = estado.usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Créditos'),
        actions: [
          if (_puede(estado, 'Crear Creditos'))
            IconButton(
              icon: const Icon(Icons.add),
              tooltip: 'Crear Crédito',
              onPressed: _crearCredito,
            ),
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
              child: Text(estado.avisoSync!, style: const TextStyle(color: Color(0xFF8D4E00))),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 4),
            child: TextField(
              controller: _busqueda,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(
                hintText: 'Buscar cliente por nombre o documento',
                prefixIcon: Icon(Icons.search),
                isDense: true,
              ),
            ),
          ),
          Expanded(child: _cuerpo()),
        ],
      ),
    );
  }

  Widget _cuerpo() {
    final filtro = _busqueda.text.trim().toLowerCase();
    final lista = filtro.isEmpty
        ? _datos
        : _datos.where((c) {
            final nombre = (c.clienteNombre ?? _nombreDeCliente(c.idCliente)).toLowerCase();
            final documento = (_clientesPorId[c.idCliente]?.numeroDocumento ?? '').toLowerCase();
            return nombre.contains(filtro) || documento.contains(filtro);
          }).toList();

    if (lista.isEmpty) {
      return _vacio(_datos.isEmpty);
    }

    return RefreshIndicator(
      onRefresh: () async {
        await AppScope.of(context).descargar();
        if (mounted) await _recargar();
      },
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 20),
        itemCount: lista.length,
        itemBuilder: (context, indice) => _tarjeta(lista[indice]),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de credito (port de `.credito-item` del web)
  // ---------------------------------------------------------------------------

  Widget _tarjeta(Credito credito) {
    final c = AppColors.of(context);
    final oscuro = c.esOscuro;

    // Igual que el web: el credito esta ACTIVO mientras tenga saldo pendiente.
    final activo = credito.saldoActual > 0;
    final vencida = activo && credito.vencido;
    final diasVencidos = vencida ? credito.diasVencidos : 0;

    // Colores del CSS de `list-creditos-responsive.blade.php`.
    final divider = oscuro ? const Color(0xFF374151) : const Color(0xFFF1F5F9);
    final labelColor = oscuro ? const Color(0xFFCBD5E1) : const Color(0xFF64748B);
    final valueColor = oscuro ? const Color(0xFFF1F5F9) : const Color(0xFF0F172A);
    final danger = oscuro ? const Color(0xFFF87171) : const Color(0xFFEF4444);

    final plazo = credito.diasPlazo;
    final direccion = _direccionDe(credito.idCliente);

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
                            color: oscuro ? const Color(0xFF38BDF8) : const Color(0xFF0EA5E9),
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
                  child: _botonHistorial(credito),
                ),
              ],
            ),
          ),
        ],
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

  /// Boton "Ver Historial" de la tarjeta (btn-primary azul del web).
  Widget _botonHistorial(Credito credito) {
    return Material(
      color: const Color(0xFF3B82F6),
      borderRadius: BorderRadius.circular(6),
      child: InkWell(
        borderRadius: BorderRadius.circular(6),
        onTap: () => _abrirHistorial(credito),
        child: const SizedBox(
          height: 38,
          child: Center(
            child: Text(
              'Ver Historial',
              style: TextStyle(
                color: Colors.white,
                fontSize: 13,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
        ),
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Calculos y textos (mismos que el web)
  // ---------------------------------------------------------------------------

  /// Suma de los abonos del credito (sin devoluciones), igual que la columna
  /// `suma_abonos` del web.
  double _sumaAbonos(int idCredito) {
    var total = 0.0;
    for (final abono in _abonos) {
      if (abono.idCredito != idCredito || abono.esDevolucion) continue;
      total += abono.montoAbono;
    }
    return total;
  }

  /// Dias desde la fecha del credito hasta hoy (`fecha_credito->diffInDays(now())`
  /// del web).
  int _diasTranscurridos(String? fechaCredito) {
    final fecha = Fechas.parsear(fechaCredito);
    if (fecha == null) return 0;
    final hoy = DateTime.now();
    final dias = DateTime(hoy.year, hoy.month, hoy.day)
        .difference(DateTime(fecha.year, fecha.month, fecha.day))
        .inDays;
    return dias < 0 ? 0 : dias;
  }

  /// Nombre del usuario que creo el credito o "---", igual que el web.
  String _usuarioDe(Credito credito) {
    final usuario = credito.usuarioCreador?.trim();
    return (usuario == null || usuario.isEmpty) ? '---' : usuario;
  }

  /// Entrega del credito ("Yape: S/ 150,000.00", ...) o "---", igual que el web.
  String _entregaDe(Credito credito) {
    final entrega = credito.entrega?.trim();
    return (entrega == null || entrega.isEmpty) ? '---' : entrega;
  }

  /// Nombre del cliente: el del credito o el del cliente de la ruta.
  String _nombreDeCliente(int idCliente, [String? nombreCredito]) {
    final directo = nombreCredito?.trim();
    if (directo != null && directo.isNotEmpty) return directo;
    final cliente = _clientesPorId[idCliente];
    if (cliente != null) return cliente.etiqueta;
    return 'Cliente #$idCliente';
  }

  /// Direccion del cliente ("direccion - direccion2"), igual que el web.
  String _direccionDe(int idCliente) {
    final cliente = _clientesPorId[idCliente];
    if (cliente == null) return '';
    return [cliente.direccion, cliente.direccion2]
        .map((t) => t?.trim() ?? '')
        .where((t) => t.isNotEmpty)
        .join(' - ');
  }

  Widget _vacio(bool sinDatos) {
    final c = AppColors.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.credit_card_outlined, size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            Text(
              sinDatos
                  ? 'Sin créditos disponibles.\nToca "Descargar datos de la ruta".'
                  : 'No hay créditos que coincidan con los filtros aplicados.',
              textAlign: TextAlign.center,
            ),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: () async {
                await AppScope.of(context).descargar();
                if (mounted) await _recargar();
              },
              icon: const Icon(Icons.download_outlined),
              label: const Text('Descargar datos de la ruta'),
            ),
          ],
        ),
      ),
    );
  }
}
