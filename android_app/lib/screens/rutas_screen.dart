import 'package:flutter/material.dart';

import '../models/ruta.dart';
import '../state/app_scope.dart';
import '../widgets/boton_sync.dart';
import 'ajustes_screen.dart';

/// Seleccion de la ruta (zona de cobranza) que se va a trabajar.
///
/// Al elegir una ruta se descargan sus creditos y abonos para poder cobrar
/// despues sin conexion.
class RutasScreen extends StatefulWidget {
  const RutasScreen({super.key});

  @override
  State<RutasScreen> createState() => _RutasScreenState();
}

class _RutasScreenState extends State<RutasScreen> {
  bool _ocupado = false;

  Future<void> _elegir(Ruta ruta) async {
    setState(() => _ocupado = true);
    await AppScope.of(context).seleccionarRuta(ruta);
    if (!mounted) return;
    setState(() => _ocupado = false);
    final navigator = Navigator.of(context);
    if (navigator.canPop()) navigator.pop();
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Seleccionar ruta'),
        actions: [
          const BotonSync(),
          PopupMenuButton<String>(
            onSelected: (valor) async {
              switch (valor) {
                case 'ajustes':
                  await Navigator.of(context).push(
                    MaterialPageRoute(builder: (_) => const AjustesScreen()),
                  );
                  break;
                case 'salir':
                  await AppScope.of(context).logout();
                  break;
              }
            },
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'ajustes', child: Text('Ajustes del servidor')),
              PopupMenuItem(value: 'salir', child: Text('Cerrar sesion')),
            ],
          ),
        ],
      ),
      body: Column(
        children: [
          if (_ocupado) const LinearProgressIndicator(),
          if (estado.avisoSync != null)
            Container(
              width: double.infinity,
              color: const Color(0xFFFFF3E0),
              padding: const EdgeInsets.all(12),
              child: Text(estado.avisoSync!, style: const TextStyle(color: Color(0xFF8D4E00))),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(16, 16, 16, 8),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'Hola, ${estado.usuario?.nombreVisible ?? ''}',
                    style: Theme.of(context).textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.bold,
                        ),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.symmetric(horizontal: 16),
            child: Row(
              children: [
                const Icon(Icons.route_outlined, size: 18, color: Colors.black54),
                const SizedBox(width: 6),
                Text(
                  'Elige una ruta para descargar sus datos',
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ],
            ),
          ),
          const SizedBox(height: 8),
          Expanded(
            child: estado.rutas.isEmpty
                ? _vacio()
                : RefreshIndicator(
                    onRefresh: () => AppScope.of(context).recargarRutas(),
                    child: ListView.builder(
                      padding: const EdgeInsets.only(bottom: 16),
                      itemCount: estado.rutas.length,
                      itemBuilder: (context, indice) {
                        final ruta = estado.rutas[indice];
                        return Card(
                          child: ListTile(
                            leading: CircleAvatar(
                              backgroundColor: const Color(0xFF0284C7),
                              child: Text(
                                '${indice + 1}',
                                style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
                              ),
                            ),
                            title: Text(ruta.etiqueta),
                            subtitle: Text(
                              ruta.cerrada
                                  ? 'Ruta cerrada (no admite abonos)'
                                  : (ruta.codigo ?? 'Ruta activa'),
                              style: TextStyle(color: ruta.cerrada ? Colors.red : Colors.black54),
                            ),
                            trailing: const Icon(Icons.chevron_right),
                            enabled: !_ocupado,
                            onTap: () => _elegir(ruta),
                          ),
                        );
                      },
                    ),
                  ),
          ),
        ],
      ),
    );
  }

  Widget _vacio() {
    return Center(
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          const Icon(Icons.route_outlined, size: 56, color: Colors.black26),
          const SizedBox(height: 12),
          const Text('No hay rutas asignadas.'),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: () => AppScope.of(context).recargarRutas(),
            icon: const Icon(Icons.refresh),
            label: const Text('Actualizar lista'),
          ),
        ],
      ),
    );
  }
}
