import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/credito.dart';
import '../models/credito_vencido.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'abono_form_screen.dart';
import 'historial_abonos_screen.dart';

/// Categoría de días vencidos con su color, igual que la web.
class _Categoria {
  const _Categoria(this.clave, this.titulo, this.dias, this.fondo);

  final String clave;

  /// Descripción que se muestra al mantener pulsado el indicador.
  final String titulo;

  /// Rango de días de atraso (1 a 7, 8 a 15, ...). `null` = sin tope.
  final (int, int?) dias;

  /// Color de fondo del indicador (mismos tonos del web).
  final Color fondo;
}

/// "Créditos vencidos": replica la pantalla del web.
///
/// Misma consulta sobre la ruta (créditos con saldo pendiente y vencidos),
/// mismas categorías por días de atraso con sus contadores, búsqueda por
/// cliente/teléfono y las acciones "Pagar" e "Historial".
class CreditosVencidosScreen extends StatefulWidget {
  const CreditosVencidosScreen({super.key});

  @override
  State<CreditosVencidosScreen> createState() => _CreditosVencidosScreenState();
}

class _CreditosVencidosScreenState extends State<CreditosVencidosScreen> {
  static const List<_Categoria> _categorias = [
    _Categoria('7_dias', '1 a 7 días', (1, 7), Color(0xFFB8F3C3)),
    _Categoria('15_dias', '8 a 15 días', (8, 15), Color(0xFFFFE7A3)),
    _Categoria('30_dias', '16 a 30 días', (16, 30), Color(0xFFFFB3B3)),
    _Categoria('60_dias', '31 a 60 días', (31, 60), Color(0xFFD6C7FF)),
    _Categoria('90_dias', 'Más de 60 días', (61, null), Color(0xFFE5E7EB)),
  ];

  final _busqueda = TextEditingController();
  String _categoria = '7_dias';

  List<CreditoVencido> _datos = const [];
  int? _idRuta;

  // Para recargar la lista cuando termina una descarga o sincronizacion en
  // segundo plano y asi mostrar los datos recien bajados sin refrescar a mano.
  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    final idActual = estado.ruta?.idRuta;

    if (_idRuta != idActual) {
      // Cambio de ruta: se recarga con los vencidos de la ruta nueva, sin
      // dejar los de la ruta anterior.
      _idRuta = idActual;
      _datos = const [];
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

  /// Lee los vencidos del almacen local sin bloquear la pantalla con un
  /// spinner. Si falla, se conserva lo que ya estaba en memoria.
  Future<void> _cargar() async {
    try {
      final estado = AppScope.of(context);
      final lista = await estado.creditosVencidosDeRuta();
      if (!mounted) return;
      setState(() {
        _datos = lista;
      });
    } catch (_) {
      // Se mantiene la lista anterior.
    }
  }

  Future<void> _refrescar() async {
    await _cargar();
  }

  bool _puedeCrearAbonos() {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede('Crear Abonos');
  }

  Future<Credito> _creditoDe(CreditoVencido vencido) async {
    final credito = await AppScope.of(context).creditoPorId(vencido.idCredito);
    return credito ??
        Credito(
          idCredito: vencido.idCredito,
          idCliente: vencido.idCliente,
          idRuta: _idRuta ?? 0,
          clienteNombre: vencido.clienteNombre,
          saldoActual: vencido.saldoActual,
          valorCredito: vencido.valorCredito,
          porcentajeInteres: vencido.porcentajeInteres,
          fechaCredito: vencido.fechaCredito,
        );
  }

  /// "Pagar": abre el formulario de abono del crédito (igual que el botón del
  /// web, que lleva a crear un abono).
  Future<void> _pagar(CreditoVencido vencido) async {
    final credito = await _creditoDe(vencido);
    if (!mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => AbonoFormScreen(credito: credito)),
    );
    if (mounted) await _refrescar();
  }

  /// "Historial": abre el historial de abonos del crédito, igual que el botón
  /// "Ver historial" del web.
  Future<void> _historial(CreditoVencido vencido) async {
    final credito = await _creditoDe(vencido);
    if (!mounted) return;
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HistorialAbonosScreen(credito: credito)),
    );
    if (mounted) await _refrescar();
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Créditos vencidos'),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) await _refrescar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'vencidos'),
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
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 4),
            child: TextField(
              controller: _busqueda,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(
                hintText: 'Buscar por cliente o teléfono',
                prefixIcon: Icon(Icons.search),
                isDense: true,
              ),
            ),
          ),
          _indicadores(),
          Expanded(child: _cuerpo()),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Indicadores de categoría (contadores por color, como el web)
  // ---------------------------------------------------------------------------

  Widget _indicadores() {
    final c = AppColors.of(context);
    final buscados = _buscar(_datos);

    return Container(
      margin: const EdgeInsets.fromLTRB(12, 4, 12, 8),
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
      decoration: BoxDecoration(
        color: Theme.of(context).cardColor,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.borde),
      ),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          for (final categoria in _categorias)
            _indicador(categoria, buscados.where((e) => _esDe(e, categoria)).length),
        ],
      ),
    );
  }

  Widget _indicador(_Categoria categoria, int total) {
    final activo = _categoria == categoria.clave;
    return Tooltip(
      message: categoria.titulo,
      child: GestureDetector(
        onTap: () => setState(() => _categoria = categoria.clave),
        child: Container(
          width: 46,
          height: 46,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            color: categoria.fondo,
            shape: BoxShape.circle,
            border: Border.all(
              color: activo ? const Color(0x803B82F6) : const Color(0x1F000000),
              width: activo ? 3 : 2,
            ),
          ),
          child: Text(
            '$total',
            style: const TextStyle(
              color: Color(0xFF111827),
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
        ),
      ),
    );
  }

  bool _esDe(CreditoVencido vencido, _Categoria categoria) {
    final (desde, hasta) = categoria.dias;
    if (vencido.diasAtraso < desde) return false;
    return hasta == null || vencido.diasAtraso <= hasta;
  }

  /// Filtro de búsqueda del web: por nombre de cliente o teléfono.
  List<CreditoVencido> _buscar(List<CreditoVencido> origen) {
    final filtro = _busqueda.text.trim().toLowerCase();
    if (filtro.isEmpty) return origen;
    return origen.where((e) {
      final nombre = e.clienteNombre.toLowerCase();
      final telefono = (e.telefono ?? '').toLowerCase();
      return nombre.contains(filtro) || telefono.contains(filtro);
    }).toList();
  }

  // ---------------------------------------------------------------------------
  // Cuerpo
  // ---------------------------------------------------------------------------

  Widget _cuerpo() {
    final categoria = _categorias.firstWhere((c) => c.clave == _categoria);
    final lista =
        _buscar(_datos).where((e) => _esDe(e, categoria)).toList();

    if (lista.isEmpty) return _vacio();

    return RefreshIndicator(
      onRefresh: () async {
        await AppScope.of(context).descargar();
        if (mounted) await _refrescar();
      },
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(10, 0, 10, 20),
        itemCount: lista.length,
        itemBuilder: (context, indice) => _tarjeta(lista[indice]),
      ),
    );
  }

  /// Tarjeta de crédito vencido con el mismo diseño del web
  /// (`creditos-vencidos.blade.php`, clases `.cv-*`): cabecera con el cliente y
  /// el badge VENCIDO, filas etiqueta/valor y las acciones "Pagar" /
  /// "Ver historial".
  Widget _tarjeta(CreditoVencido vencido) {
    final oscuro = AppColors.of(context).esOscuro;
    final puedePagar = _puedeCrearAbonos() && vencido.saldoActual > 0;

    // Colores del CSS de `creditos-vencidos.blade.php`.
    final borde = oscuro ? const Color(0xFF374151) : const Color(0xFFE9ECEF);
    final labelColor = oscuro ? const Color(0xFF94A3B8) : const Color(0xFF6B7280);
    final valueColor = oscuro ? const Color(0xFFF1F5F9) : const Color(0xFF111827);
    final danger = oscuro ? const Color(0xFFF87171) : const Color(0xFFDC2626);

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      decoration: BoxDecoration(
        color: oscuro ? const Color(0xFF1F2937) : Colors.white,
        borderRadius: BorderRadius.circular(14),
        boxShadow: const [
          BoxShadow(color: Color(0x14000000), offset: Offset(0, 2), blurRadius: 8),
        ],
      ),
      clipBehavior: Clip.antiAlias,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          // Cabecera: nombre del cliente + badge VENCIDO (`.cv-card-header`).
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 14),
            decoration: BoxDecoration(
              color: oscuro ? const Color(0xFF111827) : const Color(0xFFF8F9FA),
              border: Border(bottom: BorderSide(color: borde)),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    vencido.clienteNombre,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: valueColor,
                      fontSize: 16,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const SizedBox(width: 8),
                _badgeVencido(context),
              ],
            ),
          ),
          // Cuerpo: las filas del web, en el mismo orden.
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 12, 16, 16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                _fila('Dias vencidos', '${vencido.diasAtraso}',
                    labelColor: labelColor,
                    valueColor: valueColor,
                    colorValor: vencido.diasAtraso > 0 ? danger : null),
                _fila('Capital', Moneda.formatear(vencido.valorCredito),
                    labelColor: labelColor, valueColor: valueColor),
                _fila('Abonos', Moneda.formatear(vencido.totalAbonos),
                    labelColor: labelColor, valueColor: valueColor),
                _fila('Saldo', Moneda.formatear(vencido.saldoActual),
                    labelColor: labelColor, valueColor: valueColor),
                _fila('Interes %', '${_interes(vencido.porcentajeInteres)}%',
                    labelColor: labelColor, valueColor: valueColor),
                _fila('Dias Transcurridos', '${vencido.diasTranscurridos}',
                    labelColor: labelColor, valueColor: valueColor),
                _fila('Usuario', vencido.usuarioCreador ?? '---',
                    labelColor: labelColor, valueColor: valueColor),
                _fila('Fecha', _fechaWeb(vencido.fechaCredito),
                    labelColor: labelColor, valueColor: valueColor),
                // Acciones separadas por una linea, igual que el web.
                Container(
                  margin: const EdgeInsets.only(top: 12),
                  padding: const EdgeInsets.only(top: 12),
                  decoration: BoxDecoration(
                    border: Border(top: BorderSide(color: borde)),
                  ),
                  child: _acciones(vencido, puedePagar),
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  /// Fila etiqueta/valor de la tarjeta (`.cv-item`): etiqueta a la izquierda en
  /// gris y valor a la derecha en negrita.
  Widget _fila(
    String etiqueta,
    String valor, {
    required Color labelColor,
    required Color valueColor,
    Color? colorValor,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            etiqueta,
            style: TextStyle(
              color: labelColor,
              fontSize: 14,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              valor,
              textAlign: TextAlign.right,
              style: TextStyle(
                color: colorValor ?? valueColor,
                fontSize: 14,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ],
      ),
    );
  }

  /// Badge VENCIDO con los colores del web (`.cv-badge`).
  Widget _badgeVencido(BuildContext context) {
    final oscuro = AppColors.of(context).esOscuro;
    final fondo = oscuro ? const Color(0xFF2E1065) : const Color(0xFFEDE9FE);
    final texto = oscuro ? const Color(0xFFDDD6FE) : const Color(0xFF5B21B6);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 4),
      decoration: BoxDecoration(
        color: fondo,
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        'VENCIDO',
        style: TextStyle(
          color: texto,
          fontSize: 12,
          fontWeight: FontWeight.w800,
        ),
      ),
    );
  }

  /// Acciones de la tarjeta, igual que el web: "Pagar" (verde) y
  /// "Ver historial" (azul). "Pagar" solo si hay saldo pendiente y el rol
  /// tiene permiso de crear abonos.
  Widget _acciones(CreditoVencido vencido, bool puedePagar) {
    final botones = <Widget>[
      if (puedePagar)
        _botonAccion(
          texto: 'Pagar',
          icono: Icons.payments_outlined,
          color: const Color(0xFF16A34A),
          onTap: () => _pagar(vencido),
        ),
      _botonAccion(
        texto: 'Ver historial',
        icono: Icons.history,
        color: const Color(0xFF3B82F6),
        onTap: () => _historial(vencido),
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
    required VoidCallback onTap,
  }) {
    return Material(
      color: color,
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

  /// Fecha del credito con el mismo formato del web (`d M Y`): "14 Nov 2026".
  ///
  /// Se usa el locale por defecto (en_US), igual que Carbon en el web. No se
  /// pasa un locale explicito porque la app no llama a
  /// `initializeDateFormatting` y `DateFormat` lanzaria LocaleDataException.
  String _fechaWeb(String? iso) {
    final d = Fechas.parsear(iso);
    if (d == null) return '---';
    return DateFormat('d MMM yyyy').format(d.toLocal());
  }

  Widget _vacio() {
    final c = AppColors.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.error_outline, size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            const Text('Sin datos'),
            const SizedBox(height: 4),
            Text(
              'No hay créditos vencidos con los filtros aplicados.',
              textAlign: TextAlign.center,
              style: TextStyle(color: c.labelTenue),
            ),
          ],
        ),
      ),
    );
  }

  /// Formato del web para el interés: quita ceros sobrantes ("20.00" -> "20").
  String _interes(double valor) {
    var texto = valor.toStringAsFixed(2);
    if (texto.contains('.')) {
      texto = texto.replaceFirst(RegExp(r'0+$'), '');
      texto = texto.replaceFirst(RegExp(r'\.$'), '');
    }
    return texto.isEmpty ? '0' : texto;
  }
}
