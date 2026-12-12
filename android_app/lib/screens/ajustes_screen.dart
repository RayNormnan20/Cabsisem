import 'package:flutter/material.dart';

import '../state/app_scope.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';

/// Ajustes: URL de la API del servidor.
class AjustesScreen extends StatefulWidget {
  const AjustesScreen({super.key});

  @override
  State<AjustesScreen> createState() => _AjustesScreenState();
}

class _AjustesScreenState extends State<AjustesScreen> {
  TextEditingController? _url;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    _url ??= TextEditingController(text: AppScope.of(context).baseUrl);
  }

  @override
  void dispose() {
    _url?.dispose();
    super.dispose();
  }

  Future<void> _guardar() async {
    await AppScope.of(context).guardarBaseUrl(_url!.text);
    if (!mounted) return;
    ScaffoldMessenger.of(context).showSnackBar(
      const SnackBar(content: Text('Servidor guardado.')),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Ajustes'),
        actions: const [
          ChipRuta(),
          SizedBox(width: 4),
          BotonSync(),
        ],
      ),
      drawer: const MenuLateral(activo: 'ajustes'),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          const Text(
            'URL del servidor',
            style: TextStyle(fontWeight: FontWeight.bold),
          ),
          const SizedBox(height: 8),
          TextField(
            controller: _url,
            keyboardType: TextInputType.url,
            autocorrect: false,
            decoration: const InputDecoration(
              hintText: 'http://192.168.1.10:8000/api/v1',
              helperText: 'Debe terminar en /api/v1',
            ),
          ),
          const SizedBox(height: 16),
          FilledButton.icon(
            onPressed: _guardar,
            icon: const Icon(Icons.save_outlined),
            label: const Text('Guardar'),
          ),
          const SizedBox(height: 24),
          const Card(
            child: Padding(
              padding: EdgeInsets.all(14),
              child: Text(
                'En el emulador usa http://10.0.2.2:8000/api/v1 (equivale al localhost de la PC). '
                'En un celular real escribe la IP de la computadora donde corre el servidor.',
              ),
            ),
          ),
        ],
      ),
    );
  }
}
