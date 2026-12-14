import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../models/cliente.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';

/// Lista de clientes de la ruta seleccionada.
///
/// Misma informacion que el listado de Clientes del panel web: nombre,
/// documento, celular, fotos y estado. Se descarga con la ruta para poder
/// consultarse sin conexion.
class ClientesScreen extends StatefulWidget {
  const ClientesScreen({super.key});

  @override
  State<ClientesScreen> createState() => _ClientesScreenState();
}

class _ClientesScreenState extends State<ClientesScreen> {
  final _busqueda = TextEditingController();

  List<Cliente> _datos = const [];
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

  /// Lee la lista de clientes del almacen local.
  ///
  /// La lectura es local (rapida) y nunca bloquea la pantalla con un spinner:
  /// si falla, se conserva lo que ya estaba en memoria para no dejar la vista
  /// colgada "cargando".
  Future<void> _cargar() async {
    try {
      final lista = await AppScope.of(context).clientesDeRuta();
      if (!mounted) return;
      setState(() => _datos = lista);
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

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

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
        padding: const EdgeInsets.only(bottom: 20),
        itemCount: lista.length,
        itemBuilder: (context, indice) => _tarjeta(lista[indice]),
      ),
    );
  }

  Widget _tarjeta(Cliente cliente) {
    final primario = Theme.of(context).colorScheme.primary;
    final nombre = cliente.etiqueta;

    return Card(
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            CircleAvatar(
              backgroundColor: primario,
              child: Text(
                nombre.trim().isEmpty ? '?' : nombre.trim()[0].toUpperCase(),
                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    nombre,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
                  ),
                  const SizedBox(height: 2),
                  Text('Documento: ${cliente.numeroDocumento ?? '---'}',
                      style: const TextStyle(fontSize: 13)),
                  Text('Celular: ${cliente.celular ?? '---'}',
                      style: const TextStyle(fontSize: 13)),
                  const SizedBox(height: 6),
                  _fotos(cliente),
                ],
              ),
            ),
            const SizedBox(width: 8),
            _estado(cliente.activo),
          ],
        ),
      ),
    );
  }

  Widget _estado(bool activo) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: activo
            ? (c.esOscuro ? const Color(0xFF0C4A6E) : const Color(0xFFE0F2FE))
            : (c.esOscuro ? const Color(0xFF374151) : const Color(0xFFE5E7EB)),
        borderRadius: BorderRadius.circular(999),
      ),
      child: Text(
        activo ? 'Activo' : 'Inactivo',
        style: TextStyle(
          color: activo
              ? c.azulTexto
              : (c.esOscuro ? const Color(0xFFD1D5DB) : const Color(0xFF4B5563)),
          fontSize: 11,
          fontWeight: FontWeight.w700,
        ),
      ),
    );
  }

  Widget _fotos(Cliente cliente) {
    final c = AppColors.of(context);
    final urls = [cliente.foto1Url, cliente.foto2Url]
        .where((u) => u != null && u.trim().isNotEmpty)
        .cast<String>()
        .toList();

    if (urls.isEmpty) {
      return Text('Sin fotos', style: TextStyle(fontSize: 12, color: c.label));
    }

    return Row(
      children: [
        for (final url in urls)
          Padding(
            padding: const EdgeInsets.only(right: 6),
            child: ClipOval(
              child: Image.network(
                url,
                width: 32,
                height: 32,
                fit: BoxFit.cover,
                errorBuilder: (_, __, ___) => Container(
                  width: 32,
                  height: 32,
                  color: c.tarjetaSuave,
                  child: Icon(Icons.person, size: 18, color: c.labelTenue),
                ),
              ),
            ),
          ),
      ],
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
                await AppScope.of(context).descargar();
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
