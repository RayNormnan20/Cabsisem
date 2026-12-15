import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'abonos_screen.dart';
import 'crear_credito_screen.dart';

/// Lista de creditos activos de la ruta seleccionada.
///
/// Al tocar un credito se abre su historial de abonos.
class CreditosScreen extends StatefulWidget {
  const CreditosScreen({super.key});

  @override
  State<CreditosScreen> createState() => _CreditosScreenState();
}

class _CreditosScreenState extends State<CreditosScreen> {
  final _busqueda = TextEditingController();

  List<Credito> _datos = const [];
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

  /// Lee los creditos del almacen local sin bloquear la pantalla con un
  /// spinner. Si falla, se conserva lo que ya estaba en memoria.
  Future<void> _cargar() async {
    try {
      final lista = await AppScope.of(context).creditosDeRuta();
      if (!mounted) return;
      // Esta seccion lista solo los creditos ACTIVOS de la ruta (con saldo
      // pendiente). Los cancelados/pagados solo aparecen en el listado por
      // cliente de la pestana Creditos de "Abonos".
      setState(() => _datos = lista.where((c) => c.saldoActual > 0).toList());
    } catch (_) {
      // Se mantiene la lista anterior.
    }
  }

  Future<void> _recargar() async {
    await _cargar();
  }

  Future<void> _abrirAbonos(Credito credito) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => AbonosScreen(credito: credito)),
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
            final nombre = (c.clienteNombre ?? '').toLowerCase();
            return nombre.contains(filtro);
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
        padding: const EdgeInsets.only(bottom: 20),
        itemCount: lista.length,
        itemBuilder: (context, indice) => _tarjeta(lista[indice]),
      ),
    );
  }

  Widget _tarjeta(Credito credito) {
    return Card(
      child: ListTile(
        leading: CircleAvatar(
          backgroundColor: credito.vencido ? const Color(0xFFC62828) : const Color(0xFF0284C7),
          child: Text(
            (credito.clienteNombre ?? '?').trim().isEmpty
                ? '?'
                : credito.clienteNombre!.trim()[0].toUpperCase(),
            style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
          ),
        ),
        title: Text(
          credito.clienteNombre ?? 'Cliente #${credito.idCliente}',
          maxLines: 1,
          overflow: TextOverflow.ellipsis,
          style: const TextStyle(fontWeight: FontWeight.w600),
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 2),
            Text('Saldo: ${Moneda.formatear(credito.saldoActual)}'),
            if (credito.valorCuota > 0)
              Text('Cuota: ${Moneda.formatear(credito.valorCuota)}',
                  style: const TextStyle(fontSize: 12)),
            if (credito.vencido)
              Text(
                'Vencido hace ${credito.diasVencidos} dia(s)',
                style: const TextStyle(color: Color(0xFFC62828), fontSize: 12),
              ),
          ],
        ),
        trailing: const Icon(Icons.chevron_right),
        onTap: () => _abrirAbonos(credito),
      ),
    );
  }

  Widget _vacio(bool sinDatos) {
    final c = AppColors.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.inbox_outlined, size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            Text(sinDatos
                ? 'No hay creditos descargados.\nToca "Descargar datos de la ruta".'
                : 'Sin resultados para la busqueda.'),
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
