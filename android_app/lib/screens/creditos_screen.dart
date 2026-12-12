import 'package:flutter/material.dart';

import '../core/utils/formatters.dart';
import '../models/credito.dart';
import '../state/app_scope.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'abonos_screen.dart';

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
  Future<List<Credito>>? _futuro;

  /// Ruta de la que se esta listando, para recargar solo cuando cambie.
  int? _idRuta;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    // Al cambiar de ruta (desde el chip o desde el menu) se recarga la lista
    // con los creditos de la ruta nueva, sin datos de la ruta anterior.
    final idActual = AppScope.of(context).ruta?.idRuta;
    if (_idRuta != idActual) {
      _idRuta = idActual;
      _futuro = AppScope.of(context).creditosDeRuta();
    }
  }

  @override
  void dispose() {
    _busqueda.dispose();
    super.dispose();
  }

  void _recargar() {
    setState(() => _futuro = AppScope.of(context).creditosDeRuta());
  }

  Future<void> _abrirAbonos(Credito credito) async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => AbonosScreen(credito: credito)),
    );
    if (!mounted) return;
    _recargar();
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Créditos'),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) _recargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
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
          Expanded(
            child: FutureBuilder<List<Credito>>(
              future: _futuro,
              builder: (context, snapshot) {
                if (snapshot.connectionState == ConnectionState.waiting) {
                  return const Center(child: CircularProgressIndicator());
                }

                final todos = snapshot.data ?? const <Credito>[];
                final filtro = _busqueda.text.trim().toLowerCase();
                final lista = filtro.isEmpty
                    ? todos
                    : todos.where((c) {
                        final nombre = (c.clienteNombre ?? '').toLowerCase();
                        return nombre.contains(filtro);
                      }).toList();

                if (lista.isEmpty) {
                  return _vacio(todos.isEmpty);
                }

                return RefreshIndicator(
                  onRefresh: () async {
                    await AppScope.of(context).descargar();
                    if (mounted) _recargar();
                  },
                  child: ListView.builder(
                    padding: const EdgeInsets.only(bottom: 20),
                    itemCount: lista.length,
                    itemBuilder: (context, indice) => _tarjeta(lista[indice]),
                  ),
                );
              },
            ),
          ),
        ],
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
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.inbox_outlined, size: 56, color: Colors.black26),
            const SizedBox(height: 12),
            Text(sinDatos
                ? 'No hay creditos descargados.\nToca "Descargar datos de la ruta".'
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
