import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'cliente_detalle_screen.dart';
import 'cliente_form_screen.dart';

/// Lista de clientes de la ruta seleccionada.
///
/// Cada cliente muestra su nombre (en mayusculas), documento, direccion y el
/// estado de su credito activo: "No tiene crédito activo." o el saldo con las
/// cuotas atrasadas. Al abrir uno se ve su ficha, para editarlo o eliminarlo
/// (respetando los permisos y las reglas del panel web).
class ClientesScreen extends StatefulWidget {
  const ClientesScreen({super.key});

  @override
  State<ClientesScreen> createState() => _ClientesScreenState();
}

class _ClientesScreenState extends State<ClientesScreen> {
  final _busqueda = TextEditingController();

  List<Cliente> _datos = const [];
  Map<int, CreditoActivoCliente> _creditos = const {};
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
      // Cambio de ruta (chip o menu): se recarga con los clientes de la ruta
      // nueva, sin dejar los de la ruta anterior.
      _idRuta = idActual;
      _datos = const [];
      _creditos = const {};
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

  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  /// Lee la lista de clientes y el estado de sus creditos del almacen local.
  ///
  /// La lectura es local (rapida) y nunca bloquea la pantalla con un spinner:
  /// si falla, se conserva lo que ya estaba en memoria para no dejar la vista
  /// colgada "cargando".
  Future<void> _cargar() async {
    try {
      final estado = AppScope.of(context);
      final lista = await estado.clientesDeRuta();
      final creditos = await estado.creditosActivosPorCliente();
      if (!mounted) return;
      setState(() {
        _datos = lista;
        _creditos = creditos;
      });
    } catch (_) {
      // Se mantiene la lista anterior.
    }
  }

  Future<void> _recargar() async {
    await _cargar();
  }

  Future<void> _refrescar() async {
    try {
      await AppScope.of(context).recargarClientes();
    } catch (_) {
      // Sin conexion se conserva la lista descargada.
    }
    if (mounted) await _recargar();
  }

  Future<void> _abrirDetalle(Cliente cliente) async {
    final cambio = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => ClienteDetalleScreen(cliente: cliente)),
    );
    if (cambio == true && mounted) await _recargar();
  }

  Future<void> _crear() async {
    final guardado = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => const ClienteFormScreen()),
    );
    if (guardado == true && mounted) await _recargar();
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);
    final puedeCrear = _puede('Crear Clientes');

    return Scaffold(
      appBar: AppBar(
        title: const Text('Clientes'),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) await _recargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'clientes'),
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
            // El boton de crear va al costado del buscador (ya no en el AppBar).
            child: Row(
              children: [
                Expanded(
                  child: TextField(
                    controller: _busqueda,
                    onChanged: (_) => setState(() {}),
                    decoration: const InputDecoration(
                      hintText: 'Buscar',
                      prefixIcon: Icon(Icons.search),
                      isDense: true,
                    ),
                  ),
                ),
                if (puedeCrear) ...[
                  const SizedBox(width: 8),
                  IconButton.filled(
                    tooltip: 'Crear cliente',
                    onPressed: _crear,
                    icon: const Icon(Icons.add),
                  ),
                ],
              ],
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
            final nombre = (c.nombreCompleto ?? c.etiqueta).toLowerCase();
            final documento = (c.numeroDocumento ?? '').toLowerCase();
            final celular = (c.celular ?? '').toLowerCase();
            return nombre.contains(filtro) ||
                documento.contains(filtro) ||
                celular.contains(filtro);
          }).toList();

    if (lista.isEmpty) return _vacio(_datos.isEmpty);

    return RefreshIndicator(
      onRefresh: _refrescar,
      child: ListView.builder(
        padding: const EdgeInsets.only(top: 4, bottom: 20),
        itemCount: lista.length,
        itemBuilder: (context, indice) => _tarjeta(lista[indice]),
      ),
    );
  }

  Widget _tarjeta(Cliente cliente) {
    final c = AppColors.of(context);
    final credito = _creditos[cliente.idCliente];
    final tieneCredito = credito != null;
    final direccion = _direccionVisible(cliente);

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 5),
      child: Material(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: () => _abrirDetalle(cliente),
          child: Container(
            decoration: BoxDecoration(
              borderRadius: BorderRadius.circular(14),
              border: Border.all(
                color: tieneCredito ? c.azul : c.borde,
                width: tieneCredito ? 1.4 : 1,
              ),
            ),
            // IntrinsicHeight es imprescindible: sin el, la `Row` con
            // `stretch` dentro del ListView recibe altura infinita y la lista
            // solo llega a construir la primera tarjeta (se veia un solo
            // cliente). Con una altura real, la franja se estira y se listan
            // todos.
            child: IntrinsicHeight(
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  // Franja de color a la izquierda cuando el cliente tiene un
                  // credito activo (igual que el resaltado del web).
                  if (tieneCredito)
                    Container(
                      width: 5,
                      decoration: BoxDecoration(
                        color: c.azul,
                        borderRadius: const BorderRadius.horizontal(left: Radius.circular(13)),
                      ),
                    ),
                  Expanded(
                    child: Padding(
                      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            cliente.etiqueta.toUpperCase(),
                            style: TextStyle(
                              fontWeight: FontWeight.w800,
                              fontSize: 16,
                              color: c.texto,
                            ),
                          ),
                          const SizedBox(height: 2),
                          Text(
                            cliente.numeroDocumento ?? '—',
                            style: TextStyle(
                              fontWeight: FontWeight.w700,
                              fontSize: 14,
                              color: c.label,
                            ),
                          ),
                          if (direccion != null)
                            Text(
                              direccion,
                              maxLines: 1,
                              overflow: TextOverflow.ellipsis,
                              style: TextStyle(fontSize: 13, color: c.labelTenue),
                            ),
                          const SizedBox(height: 8),
                          _estadoCredito(credito),
                        ],
                      ),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  /// Direccion visible: la principal y, si no hay, el negocio/referencia.
  String? _direccionVisible(Cliente cliente) {
    final direccion = cliente.direccion?.trim();
    if (direccion != null && direccion.isNotEmpty) return direccion;
    final negocio = cliente.nombreNegocio?.trim();
    if (negocio != null && negocio.isNotEmpty) return negocio;
    return null;
  }

  Widget _estadoCredito(CreditoActivoCliente? credito) {
    final c = AppColors.of(context);
    if (credito == null) {
      return Text(
        'No tiene crédito activo.',
        style: TextStyle(fontSize: 13.5, color: c.label),
      );
    }

    // El saldo se muestra en soles (S/), igual que en el web.
    final saldo = Moneda.formatear(credito.saldo);
    return Text.rich(
      TextSpan(
        children: [
          TextSpan(text: 'Saldo: ', style: TextStyle(color: c.label)),
          TextSpan(
            text: saldo,
            style: TextStyle(color: c.texto, fontWeight: FontWeight.w800),
          ),
          TextSpan(text: ' - ', style: TextStyle(color: c.label)),
          TextSpan(text: 'Atrasadas: ', style: TextStyle(color: c.label)),
          TextSpan(
            text: '${credito.atrasadas}',
            style: TextStyle(color: c.texto, fontWeight: FontWeight.w800),
          ),
        ],
      ),
      style: const TextStyle(fontSize: 13.5),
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
            Icon(Icons.people_outline, size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            Text(sinDatos
                ? 'No hay clientes descargados.\nToca "Descargar datos de la ruta".'
                : 'Sin resultados para la busqueda.'),
            const SizedBox(height: 12),
            OutlinedButton.icon(
              onPressed: () async {
                // Boton explicito de "descargar": siempre baja el historial
                // completo (no el pull incremental).
                await AppScope.of(context).descargar(forzarCompleto: true);
                if (mounted) _recargar();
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
