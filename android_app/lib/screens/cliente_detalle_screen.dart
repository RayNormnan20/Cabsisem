import 'package:flutter/material.dart';

import '../core/network/api_exception.dart';
import '../core/theme/app_theme.dart';
import '../models/cliente.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'cliente_form_screen.dart';

/// Ficha del cliente: muestra toda su informacion y, si el rol lo permite,
/// las acciones de Editar y Eliminar (igual que la tabla del panel web).
class ClienteDetalleScreen extends StatefulWidget {
  const ClienteDetalleScreen({super.key, required this.cliente});

  final Cliente cliente;

  @override
  State<ClienteDetalleScreen> createState() => _ClienteDetalleScreenState();
}

class _ClienteDetalleScreenState extends State<ClienteDetalleScreen> {
  late Cliente _cliente = widget.cliente;
  bool _cambiado = false;
  bool _eliminando = false;

  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  Future<void> _editar() async {
    final guardado = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => ClienteFormScreen(cliente: _cliente)),
    );
    if (guardado != true || !mounted) return;
    _cambiado = true;
    final actualizado = await AppScope.of(context).clientePorId(_cliente.idCliente);
    if (actualizado != null && mounted) setState(() => _cliente = actualizado);
  }

  Future<void> _eliminar() async {
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Eliminar cliente'),
        content: Text('¿Seguro que deseas eliminar a ${_cliente.etiqueta}?'),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: const Text('Cancelar'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: const Text('Eliminar'),
          ),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;

    setState(() => _eliminando = true);
    try {
      await AppScope.of(context).eliminarCliente(_cliente.idCliente);
      if (!mounted) return;
      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _eliminando = false);
      // El servidor aplica la regla del web: si tiene creditos asignados
      // devuelve 422 con el motivo exacto.
      _aviso(error.esDeRed
          ? 'Necesitas conexión para eliminar el cliente.'
          : error.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _eliminando = false);
      _aviso('No se pudo eliminar el cliente.');
    }
  }

  void _aviso(String mensaje) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mensaje)));
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final puedeEditar = _puede('Actualizar Clientes');
    final puedeEliminar = _puede('Eliminar Clientes');

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (didPop) return;
        Navigator.of(context).pop(_cambiado);
      },
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Cliente'),
          actions: const [
            ChipRuta(),
            SizedBox(width: 4),
            BotonSync(),
            BotonModoOscuro(),
          ],
        ),
        drawer: const MenuLateral(activo: 'clientes'),
        backgroundColor: c.fondo,
        body: ListView(
          padding: const EdgeInsets.fromLTRB(12, 12, 12, 24),
          children: [
            _encabezado(c),
            const SizedBox(height: 12),
            _tarjeta(c, [
              _fila(c, 'Documento', _cliente.numeroDocumento),
              _fila(c, 'Nombre', _cliente.nombre),
              _fila(c, 'Apellido', _cliente.apellido),
              _fila(c, 'Celular', _cliente.celular),
              _fila(c, 'Teléfono', _cliente.telefono),
              _fila(c, 'Dirección', _cliente.direccion),
              _fila(c, 'Dirección 2', _cliente.direccion2),
              _fila(c, 'Ciudad', _cliente.ciudad),
              _fila(c, 'Referencias / Alias', _cliente.nombreNegocio),
            ]),
            if (_tieneFotos) ...[
              const SizedBox(height: 12),
              _seccionTitulo(c, 'Fotos'),
              const SizedBox(height: 8),
              _fotos(c),
            ],
          ],
        ),
        bottomNavigationBar: (puedeEditar || puedeEliminar) ? _acciones(c, puedeEditar, puedeEliminar) : null,
      ),
    );
  }

  bool get _tieneFotos =>
      (_cliente.foto1Url?.isNotEmpty ?? false) || (_cliente.foto2Url?.isNotEmpty ?? false);

  Widget _encabezado(AppColors c) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.borde),
      ),
      child: Row(
        children: [
          CircleAvatar(
            radius: 26,
            backgroundColor: c.azul,
            child: Text(
              _cliente.etiqueta.trim().isEmpty
                  ? '?'
                  : _cliente.etiqueta.trim()[0].toUpperCase(),
              style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.bold),
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  _cliente.etiqueta.toUpperCase(),
                  style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16, color: c.texto),
                ),
                const SizedBox(height: 4),
                _chipEstado(c),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _chipEstado(AppColors c) {
    final activo = _cliente.activo;
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 3),
      decoration: BoxDecoration(
        color: activo
            ? (c.esOscuro ? const Color(0xFF0C4A6E) : const Color(0xFFE0F2FE))
            : (c.esOscuro ? const Color(0xFF374151) : const Color(0xFFE5E7EB)),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        activo ? 'Activo' : 'Inactivo',
        style: TextStyle(
          color: activo ? c.azulTexto : (c.esOscuro ? const Color(0xFFD1D5DB) : const Color(0xFF4B5563)),
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }

  Widget _seccionTitulo(AppColors c, String texto) => Text(
        texto,
        style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: c.texto),
      );

  Widget _tarjeta(AppColors c, List<Widget> hijos) {
    return Container(
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.borde),
      ),
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
      child: Column(children: hijos),
    );
  }

  Widget _fila(AppColors c, String etiqueta, String? valor) {
    final texto = (valor == null || valor.trim().isEmpty) ? '—' : valor;
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(
            width: 130,
            child: Text(etiqueta, style: TextStyle(color: c.label, fontSize: 13)),
          ),
          Expanded(
            child: Text(
              texto,
              style: TextStyle(color: c.texto, fontSize: 14, fontWeight: FontWeight.w500),
            ),
          ),
        ],
      ),
    );
  }

  Widget _fotos(AppColors c) {
    final urls = [_cliente.foto1Url, _cliente.foto2Url]
        .where((u) => u != null && u.trim().isNotEmpty)
        .cast<String>()
        .toList();

    return Row(
      children: [
        for (final url in urls)
          Padding(
            padding: const EdgeInsets.only(right: 10),
            child: GestureDetector(
              onTap: () => _verFoto(url),
              child: ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: Image.network(
                  url,
                  width: 96,
                  height: 96,
                  fit: BoxFit.cover,
                  errorBuilder: (_, _, _) => Container(
                    width: 96,
                    height: 96,
                    color: c.tarjetaSuave,
                    child: Icon(Icons.broken_image_outlined, color: c.labelTenue),
                  ),
                ),
              ),
            ),
          ),
      ],
    );
  }

  void _verFoto(String url) {
    showDialog<void>(
      context: context,
      builder: (_) => Dialog(
        backgroundColor: Colors.transparent,
        child: GestureDetector(
          onTap: () => Navigator.of(context).pop(),
          child: Image.network(url, fit: BoxFit.contain),
        ),
      ),
    );
  }

  Widget _acciones(AppColors c, bool puedeEditar, bool puedeEliminar) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 12),
        child: Row(
          children: [
            if (puedeEditar)
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _eliminando ? null : _editar,
                  icon: const Icon(Icons.edit_outlined, size: 18),
                  label: const Text('Editar'),
                ),
              ),
            if (puedeEditar && puedeEliminar) const SizedBox(width: 10),
            if (puedeEliminar)
              Expanded(
                child: FilledButton.icon(
                  onPressed: _eliminando ? null : _eliminar,
                  style: FilledButton.styleFrom(backgroundColor: c.rojo),
                  icon: _eliminando
                      ? const SizedBox(
                          width: 16,
                          height: 16,
                          child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                        )
                      : const Icon(Icons.delete_outline, size: 18),
                  label: const Text('Eliminar'),
                ),
              ),
          ],
        ),
      ),
    );
  }
}
