import 'package:flutter/material.dart';

import '../state/app_scope.dart';

/// Boton de la barra superior que muestra cuantos abonos faltan por subir
/// y dispara la sincronizacion al tocarlo.
class BotonSync extends StatelessWidget {
  const BotonSync({super.key});

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    if (estado.sincronizando) {
      return const Padding(
        padding: EdgeInsets.symmetric(horizontal: 16),
        child: Center(
          child: SizedBox(
            width: 20,
            height: 20,
            child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
          ),
        ),
      );
    }

    return Stack(
      alignment: Alignment.center,
      children: [
        IconButton(
          tooltip: 'Sincronizar',
          // Al tocar a mano se pide el historial completo: es la unica forma de
          // reflejar los abonos eliminados desde el web (no hay tombstones).
          onPressed:
              estado.autenticado ? () => estado.sincronizar(reconciliar: true) : null,
          icon: Icon(estado.enLinea ? Icons.sync : Icons.cloud_off_outlined),
        ),
        if (estado.pendientes > 0)
          Positioned(
            right: 6,
            top: 6,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 5, vertical: 1),
              decoration: BoxDecoration(
                color: const Color(0xFFE65100),
                borderRadius: BorderRadius.circular(10),
              ),
              child: Text(
                '${estado.pendientes}',
                style: const TextStyle(color: Colors.white, fontSize: 10, fontWeight: FontWeight.bold),
              ),
            ),
          ),
      ],
    );
  }
}
