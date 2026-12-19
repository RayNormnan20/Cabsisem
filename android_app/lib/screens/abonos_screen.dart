import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/estado_sync_chip.dart';
import '../widgets/menu_lateral.dart';
import 'abono_form_screen.dart';
import 'historial_abonos_screen.dart';

/// Colores del badge y de los botones de accion, iguales al listado "Abonos".
const Color _verde = Color(0xFF22C55E);
const Color _rojo = Color(0xFFF43F5E);

/// Historial de abonos de un credito, con opciones de crear, editar y eliminar.
class AbonosScreen extends StatefulWidget {
  const AbonosScreen({super.key, required this.credito});

  final Credito credito;

  @override
  State<AbonosScreen> createState() => _AbonosScreenState();
}

class _AbonosScreenState extends State<AbonosScreen> {
  late Credito _credito = widget.credito;
  List<Abono> _abonos = const [];

  /// Ruta de la que se esta listando, para recargar solo cuando cambie.
  int? _idRuta;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Al cambiar de ruta (chip o menu) se recarga con los abonos de la ruta
    // nueva, sin dejar los de la ruta anterior.
    final idActual = AppScope.of(context).ruta?.idRuta;
    if (_idRuta != idActual) {
      _idRuta = idActual;
      _cargar();
    }
  }

  Future<void> _cargar() async {
    try {
      final estado = AppScope.of(context);
      final credito = await estado.creditoPorId(widget.credito.idCredito);
      final abonos = await estado.abonos(idCredito: widget.credito.idCredito);
      if (!mounted) return;
      setState(() {
        _credito = credito ?? widget.credito;
        _abonos = abonos;
      });
    } catch (_) {
      // Se mantiene lo que ya estaba en memoria: la vista no se queda
      // "cargando" si falla una lectura local.
    }
  }

  Future<void> _nuevo() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => AbonoFormScreen(credito: _credito)),
    );
    if (mounted) await _cargar();
  }

  Future<void> _editar(Abono abono) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => AbonoFormScreen(credito: _credito, abono: abono)),
    );
    if (mounted) await _cargar();
  }

  Future<void> _eliminar(Abono abono) async {
    // Igual que el web: antes de borrar se valida que el cliente del credito
    // no tenga YA otro credito activo. Si lo tiene, el abono no se puede
    // eliminar y se muestra el mismo mensaje que da el panel web.
    final bloqueo = await AppScope.of(context).motivoNoEliminarAbono(abono);
    if (!mounted) return;
    if (bloqueo != null) {
      await showDialog<void>(
        context: context,
        builder: (_) => AlertDialog(
          title: const Text('No se puede eliminar este abono'),
          content: Text(bloqueo),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Entendido'),
            ),
          ],
        ),
      );
      return;
    }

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
    if (mounted) await _cargar();
  }

  @override
  Widget build(BuildContext context) {
    final usuario = AppScope.of(context).usuario;
    final puedeCrear = usuario == null || usuario.permisos.isEmpty || usuario.puede('Crear Abonos');

    return Scaffold(
      appBar: AppBar(
        title: Text(
          _credito.clienteNombre ?? 'Credito #${_credito.idCredito}',
          overflow: TextOverflow.ellipsis,
        ),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) await _cargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'abonos'),
      floatingActionButton: puedeCrear
          ? FloatingActionButton.extended(
              onPressed: _nuevo,
              icon: const Icon(Icons.add),
              label: const Text('Nuevo abono'),
            )
          : null,
      body: Column(
        children: [
          _encabezado(context),
          const Divider(height: 1),
          Expanded(
            child: _abonos.isEmpty
                ? const Center(child: Text('Aun no hay abonos registrados.'))
                : RefreshIndicator(
                    onRefresh: _cargar,
                    child: ListView.builder(
                      padding: const EdgeInsets.only(bottom: 90),
                      itemCount: _abonos.length,
                      itemBuilder: (context, indice) => _fila(_abonos[indice]),
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _encabezado(BuildContext context) {
    final c = AppColors.of(context);
    return Container(
      width: double.infinity,
      color: c.tarjeta,
      padding: const EdgeInsets.all(16),
      child: Row(
        children: [
          Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Saldo actual', style: TextStyle(color: c.label, fontSize: 12)),
              Text(
                Moneda.formatear(_credito.saldoActual),
                style: const TextStyle(fontSize: 24, fontWeight: FontWeight.bold),
              ),
            ],
          ),
          const Spacer(),
          Column(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Text('Credito: ${Moneda.plano(_credito.valorCredito)}',
                  style: TextStyle(fontSize: 12, color: c.label)),
              if (_credito.valorCuota > 0)
                Text('Cuota: ${Moneda.plano(_credito.valorCuota)}',
                    style: TextStyle(fontSize: 12, color: c.label)),
              if (_credito.fechaVencimiento != null)
                Text('Vence: ${Fechas.fecha(_credito.fechaVencimiento)}',
                    style: TextStyle(fontSize: 12, color: c.label)),
            ],
          ),
        ],
      ),
    );
  }

  /// Tarjeta de abono con el mismo diseño del listado "Abonos": cabecera con
  /// el cliente y el badge ABONO / DEVOLUCIÓN, los campos etiqueta/valor y la
  /// fila de acciones (HISTORIAL, Editar y Eliminar segun permisos).
  Widget _fila(Abono abono) {
    final c = AppColors.of(context);
    final devolucion = abono.esDevolucion;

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
                  abono.clienteNombre ?? _credito.clienteNombre ?? 'Cliente #${abono.idCliente}',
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
                    _campo(context, 'FORMA DE PAGO', _formaPago(_credito)),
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
          if (abono.pendiente || abono.conError) ...[
            const SizedBox(height: 2),
            _estadoSync(context, abono),
          ],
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

  /// Solo se muestra cuando el abono aun no llego al servidor o fue rechazado.
  Widget _estadoSync(BuildContext context, Abono abono) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (abono.conError && abono.errorSync != null)
          Padding(
            padding: const EdgeInsets.only(bottom: 4),
            child: Text(
              abono.errorSync!,
              style: const TextStyle(color: Color(0xFFC62828), fontSize: 12),
            ),
          ),
        Align(alignment: Alignment.centerLeft, child: EstadoSyncChip(abono: abono)),
      ],
    );
  }

  Future<void> _abrirHistorial() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => HistorialAbonosScreen(credito: _credito)),
    );
    if (mounted) await _cargar();
  }

  /// Fila de acciones de la tarjeta, igual que el listado "Abonos": HISTORIAL
  /// siempre, y Editar / Eliminar segun los permisos del rol del usuario.
  Widget _accionesAbono(BuildContext context, Abono abono) {
    final c = AppColors.of(context);
    final botones = <Widget>[
      _botonAccion(
        texto: 'HISTORIAL',
        icono: Icons.menu,
        color: c.label,
        onTap: _abrirHistorial,
      ),
      if (_puede('Actualizar Abonos'))
        _botonAccion(
          texto: 'Editar',
          icono: Icons.edit_outlined,
          color: c.azulTexto,
          onTap: () => _editar(abono),
        ),
      if (_puede('Eliminar Abonos'))
        _botonAccion(
          texto: 'Eliminar',
          icono: Icons.delete_outline,
          color: _rojo,
          onTap: () => _eliminar(abono),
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

  /// Igual que el web: las acciones se muestran segun los permisos del rol.
  /// Si el usuario aun no tiene cargados los permisos, no se ocultan acciones.
  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  /// Nombre de la forma de pago, igual que el web (credito.tipoPago.nombre,
  /// con "Diario" por defecto). Si el servidor no manda el nombre, se resuelve
  /// con el catalogo local (id -> nombre).
  String _formaPago(Credito credito) {
    final nombre = credito.formaPagoNombre;
    if (nombre != null && nombre.isNotEmpty) return nombre;

    final codigo = credito.formaPago;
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
    final usuario = AppScope.of(context).usuario;
    if (abono.idUsuario != null && usuario != null && usuario.id == abono.idUsuario) {
      return usuario.nombreVisible;
    }
    return '---';
  }
}
