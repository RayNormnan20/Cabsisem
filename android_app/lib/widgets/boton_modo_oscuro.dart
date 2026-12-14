import 'package:flutter/material.dart';

import '../state/app_scope.dart';

/// Boton de la barra superior que alterna entre modo claro y oscuro.
///
/// Se deja SOLO arriba (en la AppBar de cada vista), igual que el boton de tema
/// del panel web, que vive en la barra superior. Quien lo use no necesita
/// gestionar estado: lee y cambia el modo desde [AppState].
class BotonModoOscuro extends StatelessWidget {
  const BotonModoOscuro({super.key});

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);
    return IconButton(
      tooltip: estado.modoOscuro ? 'Modo claro' : 'Modo oscuro',
      onPressed: () =>
          AppScope.of(context).cambiarModoOscuro(!estado.modoOscuro),
      icon: Icon(
        estado.modoOscuro ? Icons.light_mode_outlined : Icons.dark_mode_outlined,
      ),
    );
  }
}
