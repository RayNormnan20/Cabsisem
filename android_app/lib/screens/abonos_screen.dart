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

  Widget _fila(Abono abono) {
    final usuario = AppScope.of(context).usuario;
    final sinPermisos = usuario == null || usuario.permisos.isEmpty;
    final puedeEditar = sinPermisos || usuario.puede('Actualizar Abonos');
    final puedeEliminar = sinPermisos || usuario.puede('Eliminar Abonos');

    return Card(
      child: ListTile(
        leading: CircleAvatar(
          backgroundColor: abono.esDevolucion
              ? const Color(0xFF6A1B9A)
              : const Color(0xFF0284C7),
          child: Icon(
            abono.esDevolucion ? Icons.undo : Icons.attach_money,
            color: Colors.white,
            size: 20,
          ),
        ),
        title: Text(
          Moneda.formatear(abono.montoAbono),
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('${abono.metodoPago} • ${Fechas.fechaHora(abono.fechaPago?.toIso8601String())}'),
            if (abono.observaciones != null && abono.observaciones!.isNotEmpty)
              Text(abono.observaciones!, maxLines: 1, overflow: TextOverflow.ellipsis),
            if (abono.conError && abono.errorSync != null)
              Text(
                abono.errorSync!,
                style: const TextStyle(color: Color(0xFFC62828), fontSize: 12),
              ),
            const SizedBox(height: 4),
            EstadoSyncChip(abono: abono),
          ],
        ),
        isThreeLine: true,
        trailing: (puedeEditar || puedeEliminar)
            ? PopupMenuButton<String>(
                onSelected: (valor) {
                  if (valor == 'editar') _editar(abono);
                  if (valor == 'eliminar') _eliminar(abono);
                },
                itemBuilder: (_) => [
                  if (puedeEditar) const PopupMenuItem(value: 'editar', child: Text('Editar')),
                  if (puedeEliminar) const PopupMenuItem(value: 'eliminar', child: Text('Eliminar')),
                ],
              )
            : null,
      ),
    );
  }
}
