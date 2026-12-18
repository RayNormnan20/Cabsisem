import 'dart:io';

import 'package:flutter/material.dart';

import '../core/services/compartir_service.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/comprobante_abono.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/comprobante_flujo.dart';
import '../widgets/filtro_fecha_sheet.dart';
import '../widgets/menu_lateral.dart';

/// "Comprobantes de Abonos": comprobantes (imagen o PDF) generados al registrar
/// un abono en Efectivo y enviados al cliente por WhatsApp.
///
/// Muestra si cada comprobante se envió o no, permite volver a compartirlo,
/// marcar/desmarcar el envío, editarlo y eliminarlo, según los permisos del rol
/// (`ComprobanteAbonoPolicy`). La lectura es local-first.
class ComprobantesAbonosScreen extends StatefulWidget {
  const ComprobantesAbonosScreen({super.key});

  @override
  State<ComprobantesAbonosScreen> createState() =>
      _ComprobantesAbonosScreenState();
}

class _ComprobantesAbonosScreenState extends State<ComprobantesAbonosScreen> {
  List<ComprobanteAbono> _datos = const [];
  int? _idRuta;

  /// Rango del filtro de fecha (por defecto "hoy", igual que la vista Abonos).
  DateTime _desde = DateTime.now();
  DateTime _hasta = DateTime.now();
  String _periodo = 'hoy';

  /// Para inicializar el filtro por defecto una sola vez.
  bool _primero = true;

  /// Filtro por estado: todos | enviados | no enviados.
  String _estado = 'todos';

  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    final idActual = estado.ruta?.idRuta;

    if (_idRuta != idActual) {
      _idRuta = idActual;
      if (_primero) {
        _primero = false;
        // El filtro de fecha se muestra solo a quien puede "Filtrar Comprobante
        // Abono" y arranca en "hoy" (igual que el web). Sin ese permiso el
        // control no aparece, asi que se lista todo.
        _aplicarPeriodo(_puede('Filtrar Comprobante Abono') ? 'hoy' : 'todos');
      }
      _datos = const [];
      _cargar();
    } else if ((_descargandoPrev && !estado.descargando) ||
        (_sincronizandoPrev && !estado.sincronizando)) {
      _cargar();
    }

    _descargandoPrev = estado.descargando;
    _sincronizandoPrev = estado.sincronizando;
  }

  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  Future<void> _cargar() async {
    try {
      final lista = await AppScope.of(context).comprobantesDeRuta();
      if (!mounted) return;
      setState(() => _datos = lista);
    } catch (_) {
      // Se mantiene lo que ya estaba en memoria.
    }
  }

  Future<void> _refrescar() async {
    try {
      await AppScope.of(context).recargarComprobantes();
    } catch (_) {
      // Sin conexion se conserva lo descargado.
    }
    if (mounted) await _cargar();
  }

  // ---------------------------------------------------------------------------
  // Filtros
  // ---------------------------------------------------------------------------

  /// Fija el rango Desde/Hasta segun el periodo elegido (igual que "Abonos").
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

  /// "11 DIC 2026" (abreviaturas en espanol, sin depender del locale).
  static String _etiquetaDia(DateTime fecha) =>
      '${fecha.day} ${_mesesCortos[fecha.month - 1]} ${fecha.year}';

  String get _etiquetaFiltro => '${_etiquetaDia(_desde)} - ${_etiquetaDia(_hasta)}';

  /// Abre la hoja "Filtrar por fecha" (la misma de la vista Abonos).
  Future<void> _abrirFiltroFecha() async {
    final c = AppColors.of(context);
    final resultado = await showModalBottomSheet<FiltroFechaResult>(
      context: context,
      backgroundColor: c.tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => FiltroFechaSheet(
        periodo: _periodo,
        desde: _desde,
        hasta: _hasta,
      ),
    );
    if (resultado == null || !mounted) return;
    setState(() {
      _periodo = resultado.periodo;
      _desde = resultado.desde;
      _hasta = resultado.hasta;
    });
  }

  List<ComprobanteAbono> get _filtrados {
    final desde = DateTime(_desde.year, _desde.month, _desde.day);
    final hasta = DateTime(_hasta.year, _hasta.month, _hasta.day);
    return _datos.where((c) {
      if (_estado == 'enviados' && !c.enviado) return false;
      if (_estado == 'no_enviados' && c.enviado) return false;

      final fecha = Fechas.parsear(c.fechaAbono)?.toLocal();
      if (fecha == null) return _periodo == 'todos';
      final dia = DateTime(fecha.year, fecha.month, fecha.day);
      return !dia.isBefore(desde) && !dia.isAfter(hasta);
    }).toList();
  }

  // ---------------------------------------------------------------------------
  // Acciones
  // ---------------------------------------------------------------------------

  /// Envia (o reenvia) el comprobante al cliente por WhatsApp y actualiza su
  /// estado enviado/no enviado segun la respuesta.
  Future<void> _enviar(ComprobanteAbono comprobante) async {
    await recompartirComprobante(
      context,
      estado: AppScope.of(context),
      comprobante: comprobante,
    );
    if (mounted) await _cargar();
  }

  Future<void> _editar(ComprobanteAbono comprobante) async {
    final resultado = await showModalBottomSheet<_EdicionComprobante>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.of(context).tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _ComprobanteFormSheet(comprobante: comprobante),
    );
    if (resultado == null || !mounted) return;

    await AppScope.of(context).actualizarComprobante(
      comprobante.copyWith(
        enviado: resultado.enviado,
        fechaEnvio: resultado.enviado
            ? (comprobante.fechaEnvio ?? DateTime.now().toIso8601String())
            : null,
        canal: resultado.enviado ? (comprobante.canal ?? 'whatsapp') : null,
        observaciones: resultado.observaciones,
      ),
    );
    if (mounted) await _cargar();
  }

  Future<void> _eliminar(ComprobanteAbono comprobante) async {
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Eliminar comprobante'),
        content: Text(
          '¿Seguro que deseas eliminar el comprobante de '
          '${Moneda.formatear(comprobante.monto)} de '
          '${comprobante.clienteNombre ?? '—'}?',
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Cancelar')),
          FilledButton(
              onPressed: () => Navigator.pop(context, true),
              child: const Text('Eliminar')),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;

    await AppScope.of(context).eliminarComprobante(comprobante);
    if (mounted) await _cargar();
  }

  /// Abre el archivo del comprobante para verlo (permiso "Ver Comprobante
  /// Abono"). Las imagenes se previsualizan dentro de la app; el PDF se abre
  /// con la hoja de "compartir" del celular.
  Future<void> _ver(ComprobanteAbono comprobante) async {
    final ruta = comprobante.archivoLocal;
    final tieneLocal =
        ruta != null && ruta.isNotEmpty && File(ruta).existsSync();
    final url = comprobante.archivoUrl;
    final tieneUrl = url != null && url.isNotEmpty;

    if (!tieneLocal && !tieneUrl) {
      _aviso('El archivo del comprobante ya no está disponible.');
      return;
    }

    if (comprobante.formato == ComprobanteAbono.formatoPdf) {
      await _verPdf(comprobante, tieneLocal: tieneLocal);
      return;
    }

    await showDialog<void>(
      context: context,
      builder: (_) => Dialog(
        backgroundColor: Colors.black,
        insetPadding: const EdgeInsets.all(16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Flexible(
              child: tieneLocal
                  ? Image.file(File(ruta), fit: BoxFit.contain)
                  : Image.network(
                      url!,
                      fit: BoxFit.contain,
                      loadingBuilder: (_, hijo, progreso) => progreso == null
                          ? hijo
                          : const Padding(
                              padding: EdgeInsets.all(24),
                              child: CircularProgressIndicator(),
                            ),
                      errorBuilder: (_, _, _) => const Padding(
                        padding: EdgeInsets.all(24),
                        child: Text('No se pudo cargar la imagen.',
                            style: TextStyle(color: Colors.white)),
                      ),
                    ),
            ),
            Padding(
              padding: const EdgeInsets.all(8),
              child: TextButton(
                onPressed: () => Navigator.pop(context),
                child:
                    const Text('Cerrar', style: TextStyle(color: Colors.white)),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _verPdf(ComprobanteAbono comprobante,
      {required bool tieneLocal}) async {
    final abrir = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Comprobante en PDF'),
        content: const Text(
          'Este comprobante está en PDF. Puedes abrirlo con otra app del '
          'celular.',
        ),
        actions: [
          TextButton(
              onPressed: () => Navigator.pop(context, false),
              child: const Text('Cerrar')),
          if (tieneLocal)
            FilledButton(
                onPressed: () => Navigator.pop(context, true),
                child: const Text('Abrir')),
        ],
      ),
    );
    if (abrir != true || !mounted) return;

    try {
      await CompartirService.compartirArchivo(
        comprobante.archivoLocal!,
        asunto: 'Comprobante de pago',
        origen: CompartirService.origenDe(context),
      );
    } catch (_) {
      if (mounted) _aviso('No se pudo abrir el archivo.');
    }
  }

  void _aviso(String mensaje) {
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(mensaje)));
  }

  // ---------------------------------------------------------------------------
  // Build
  // ---------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    // El acceso a la vista depende de "Listar Comprobantes Abonos" (igual que
    // la opcion del menu en el web). Ya dentro, cada accion se muestra segun su
    // permiso propio (Ver/Enviar/Actualizar/Eliminar).
    final puedeVer = AppScope.of(context).puedeVerComprobantes;

    if (!puedeVer) {
      return Scaffold(
        backgroundColor: c.fondo,
        appBar: AppBar(title: const Text('Comprobantes')),
        drawer: const MenuLateral(activo: 'comprobantes'),
        body: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Text(
              'No tienes permiso para ver los comprobantes.',
              textAlign: TextAlign.center,
              style: TextStyle(color: c.label),
            ),
          ),
        ),
      );
    }

    return Scaffold(
      backgroundColor: c.fondo,
      appBar: AppBar(
        title: const Text('Comprobantes'),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) await _cargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'comprobantes'),
      body: Column(
        children: [
          if (AppScope.of(context).descargando) const LinearProgressIndicator(),
          _filtros(c),
          Expanded(child: _cuerpo(c)),
        ],
      ),
    );
  }

  Widget _filtros(AppColors c) {
    const estados = [
      ['todos', 'Todos'],
      ['enviados', 'Enviados'],
      ['no_enviados', 'No enviados'],
    ];
    // El filtro de fecha se rige por el permiso propio "Filtrar Comprobante
    // Abono". Los botones de estado (Todos/Enviados/No enviados) siguen
    // dependiendo de "Actualizar Comprobante Abono". Si no tiene ninguno, la
    // barra de filtros no se muestra y el listado va completo.
    final puedeFecha = _puede('Filtrar Comprobante Abono');
    final puedeEstado = _puede('Actualizar Comprobante Abono');
    if (!puedeFecha && !puedeEstado) return const SizedBox.shrink();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        if (puedeFecha)
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
            child: _botonFiltroFecha(c),
          ),
        if (puedeEstado)
          SingleChildScrollView(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
            child: Row(
              children: [
                for (final opcion in estados)
                  Padding(
                    padding: const EdgeInsets.only(right: 8),
                    child: FilterChip(
                      label: Text(opcion[1]),
                      selected: _estado == opcion[0],
                      onSelected: (_) => setState(() => _estado = opcion[0]),
                    ),
                  ),
              ],
            ),
          ),
      ],
    );
  }

  /// Boton unico del filtro de fecha (igual que la vista "Abonos"): muestra el
  /// rango elegido y abre la hoja "Filtrar por fecha".
  Widget _botonFiltroFecha(AppColors c) {
    return Material(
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
    );
  }

  Widget _cuerpo(AppColors c) {
    final lista = _filtrados;
    if (lista.isEmpty) {
      return RefreshIndicator(
        onRefresh: _refrescar,
        child: ListView(
          children: [
            Padding(
              padding: const EdgeInsets.all(32),
              child: Column(
                children: [
                  Icon(Icons.share_outlined, size: 56, color: c.labelTenue),
                  const SizedBox(height: 12),
                  Text(
                    _datos.isEmpty
                        ? 'No hay comprobantes descargados.\nDesliza para actualizar.'
                        : 'No hay comprobantes para el filtro seleccionado.',
                    textAlign: TextAlign.center,
                  ),
                ],
              ),
            ),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _refrescar,
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(12, 4, 12, 20),
        itemCount: lista.length,
        itemBuilder: (_, indice) => _tarjeta(c, lista[indice]),
      ),
    );
  }

  Widget _tarjeta(AppColors c, ComprobanteAbono comprobante) {
    final puedeVerArchivo = _puede('Ver Comprobante Abono');
    final puedeActualizar = _puede('Actualizar Comprobante Abono');
    final puedeEliminar = _puede('Eliminar Comprobante Abono');
    // Enviar: solo se muestra si el rol tiene el permiso propio de envio,
    // igual que el boton "Enviar" del panel web.
    final puedeEnviar = _puede('Enviar Comprobante Abono');
    final tieneArchivo = (comprobante.archivoLocal?.isNotEmpty ?? false) ||
        (comprobante.archivoUrl?.isNotEmpty ?? false);

    final enviado = comprobante.enviado;
    final colorEstado = enviado ? const Color(0xFF16A34A) : c.rojo;

    // Botones de accion: cada uno respeta el permiso del rol. Se muestran solo
    // con icono para que todos entren en una sola linea.
    final acciones = <Widget>[
      if (puedeVerArchivo && tieneArchivo)
        _botonAccion(
          icono: Icons.visibility_outlined,
          tooltip: 'Ver comprobante',
          alPulsar: () => _ver(comprobante),
        ),
      if (puedeEnviar)
        _botonAccion(
          icono: Icons.send_outlined,
          tooltip: 'Enviar',
          alPulsar: () => _enviar(comprobante),
        ),
      if (puedeActualizar)
        _botonAccion(
          icono: Icons.edit_outlined,
          tooltip: 'Editar',
          alPulsar: () => _editar(comprobante),
        ),
      if (puedeEliminar)
        _botonAccion(
          icono: Icons.delete_outline,
          tooltip: 'Eliminar',
          alPulsar: () => _eliminar(comprobante),
          fondo: c.rojo,
          colorTexto: Colors.white,
        ),
    ];

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.borde),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          // Cliente y monto.
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Expanded(
                child: Text(
                  comprobante.clienteNombre ?? '—',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: TextStyle(
                      color: c.texto, fontSize: 15, fontWeight: FontWeight.w800),
                ),
              ),
              const SizedBox(width: 8),
              Text(
                Moneda.formatear(comprobante.monto),
                style: TextStyle(
                    color: c.texto, fontSize: 16, fontWeight: FontWeight.w900),
              ),
            ],
          ),
          const SizedBox(height: 8),
          // Estado de envio y formato.
          Wrap(
            spacing: 8,
            runSpacing: 6,
            children: [
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(
                  color: colorEstado.withValues(alpha: 0.14),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(
                      enviado
                          ? Icons.check_circle_outline
                          : Icons.cancel_outlined,
                      size: 14,
                      color: colorEstado,
                    ),
                    const SizedBox(width: 4),
                    Text(
                      enviado ? 'Enviado' : 'No enviado',
                      style: TextStyle(
                          color: colorEstado,
                          fontSize: 12,
                          fontWeight: FontWeight.w700),
                    ),
                  ],
                ),
              ),
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 2),
                decoration: BoxDecoration(
                  color: c.azulTexto.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Text(
                  comprobante.formatoEtiqueta,
                  style: TextStyle(
                      color: c.azulTexto,
                      fontSize: 12,
                      fontWeight: FontWeight.w700),
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          // Datos del comprobante (etiqueta + valor en columnas alineadas).
          _dato(c, 'Fecha', Fechas.fechaHora(comprobante.fechaAbono)),
          if (enviado && (comprobante.fechaEnvio?.isNotEmpty ?? false))
            _dato(c, 'Enviado', Fechas.fechaHora(comprobante.fechaEnvio)),
          if (comprobante.usuarioNombre?.trim().isNotEmpty ?? false)
            _dato(c, 'Usuario', comprobante.usuarioNombre!.trim()),
          if (comprobante.observaciones?.trim().isNotEmpty ?? false)
            _dato(c, 'Nota', comprobante.observaciones!.trim()),

          if (acciones.isNotEmpty) ...[
            const SizedBox(height: 10),
            Divider(height: 1, color: c.borde),
            const SizedBox(height: 10),
            // Todas las acciones en una sola linea. Si solo hay una, ocupa todo
            // el ancho; si hay varias, se reparten por igual.
            Row(
              children: [
                for (var i = 0; i < acciones.length; i++) ...[
                  if (i > 0) const SizedBox(width: 8),
                  Expanded(child: acciones[i]),
                ],
              ],
            ),
          ],
        ],
      ),
    );
  }

  /// Fila de dato: etiqueta alineada a la izquierda y valor al lado.
  Widget _dato(AppColors c, String etiqueta, String valor) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 62,
            child: Text(etiqueta, style: TextStyle(color: c.label, fontSize: 12)),
          ),
          Expanded(
            child: Text(
              valor,
              style: TextStyle(
                  color: c.texto, fontSize: 12, fontWeight: FontWeight.w600),
            ),
          ),
        ],
      ),
    );
  }

  /// Boton de accion de la tarjeta. Solo icono (con tooltip) para que todas las
  /// acciones quepan en una sola linea sin importar el ancho del telefono.
  Widget _botonAccion({
    required IconData icono,
    required String tooltip,
    required VoidCallback alPulsar,
    Color? fondo,
    Color? colorTexto,
  }) {
    const minimo = Size(0, 44);
    final hijo = Icon(icono, size: 20);

    final Widget boton;
    if (fondo != null) {
      boton = FilledButton(
        onPressed: alPulsar,
        style: FilledButton.styleFrom(
          backgroundColor: fondo,
          foregroundColor: colorTexto,
          minimumSize: minimo,
          padding: EdgeInsets.zero,
        ),
        child: hijo,
      );
    } else {
      boton = OutlinedButton(
        onPressed: alPulsar,
        style: OutlinedButton.styleFrom(
          minimumSize: minimo,
          padding: EdgeInsets.zero,
        ),
        child: hijo,
      );
    }
    return Tooltip(message: tooltip, child: boton);
  }
}

/// Cambios devueltos por el formulario de edición de un comprobante.
class _EdicionComprobante {
  const _EdicionComprobante({required this.enviado, this.observaciones});
  final bool enviado;
  final String? observaciones;
}

/// Formulario (hoja inferior) para editar el estado de envío y las notas.
class _ComprobanteFormSheet extends StatefulWidget {
  const _ComprobanteFormSheet({required this.comprobante});

  final ComprobanteAbono comprobante;

  @override
  State<_ComprobanteFormSheet> createState() => _ComprobanteFormSheetState();
}

class _ComprobanteFormSheetState extends State<_ComprobanteFormSheet> {
  late bool _enviado = widget.comprobante.enviado;
  late final TextEditingController _observaciones =
      TextEditingController(text: widget.comprobante.observaciones ?? '');

  @override
  void dispose() {
    _observaciones.dispose();
    super.dispose();
  }

  void _guardar() {
    Navigator.pop(
      context,
      _EdicionComprobante(
        enviado: _enviado,
        observaciones: _observaciones.text.trim().isEmpty
            ? null
            : _observaciones.text.trim(),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Editar comprobante',
                style: TextStyle(
                    color: c.texto, fontSize: 16, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              Text(
                '${widget.comprobante.clienteNombre ?? '—'} · '
                '${Moneda.formatear(widget.comprobante.monto)}',
                style: TextStyle(color: c.label, fontSize: 13),
              ),
              const SizedBox(height: 12),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                title: const Text('Enviado al cliente'),
                subtitle: const Text('Márcalo si ya se envió por WhatsApp'),
                value: _enviado,
                onChanged: (valor) => setState(() => _enviado = valor),
              ),
              const SizedBox(height: 8),
              TextField(
                controller: _observaciones,
                maxLines: 3,
                decoration: const InputDecoration(
                  labelText: 'Observaciones (opcional)',
                  isDense: true,
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 18),
              SizedBox(
                width: double.infinity,
                child: FilledButton(
                  onPressed: _guardar,
                  child: const Text('Guardar cambios'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
