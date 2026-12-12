import 'package:flutter/material.dart';

import '../core/theme/web_colors.dart';
import '../models/ruta.dart';
import '../state/app_scope.dart';

/// Modal de seleccion de ruta.
///
/// Al tocar una ruta se selecciona al instante (se devuelve la ruta elegida y
/// se cierra el modal), sin tener que pulsar un boton aparte. "Cerrar" solo
/// cancela. Se reutiliza tanto desde el escritorio como desde otras paginas
/// (por ejemplo, Abonos) para poder cambiar de ruta en cualquier momento.
class DialogoSeleccionRuta extends StatelessWidget {
  const DialogoSeleccionRuta({super.key});

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Dialog(
      backgroundColor: WebColors.panel,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      child: ConstrainedBox(
        constraints: const BoxConstraints(maxWidth: 380),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 16, 8, 8),
              child: Row(
                children: [
                  const Expanded(
                    child: Text(
                      'Seleccionar ruta',
                      style: TextStyle(
                        color: WebColors.texto,
                        fontSize: 16,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                  IconButton(
                    onPressed: () => Navigator.of(context).pop(),
                    icon: const Icon(Icons.close, color: WebColors.textoTenue),
                  ),
                ],
              ),
            ),
            if (estado.rutas.isEmpty)
              const Padding(
                padding: EdgeInsets.all(24),
                child: Text('No hay rutas asignadas.',
                    style: TextStyle(color: WebColors.textoTenue)),
              )
            else
              ConstrainedBox(
                constraints: const BoxConstraints(maxHeight: 320),
                child: ListView(
                  shrinkWrap: true,
                  children: [
                    for (final ruta in estado.rutas)
                      _opcion(
                        context,
                        ruta,
                        seleccionada: ruta.idRuta == estado.ruta?.idRuta,
                      ),
                  ],
                ),
              ),
            const Divider(height: 1, color: WebColors.borde),
            Padding(
              padding: const EdgeInsets.all(16),
              child: SizedBox(
                width: double.infinity,
                child: OutlinedButton(
                  onPressed: () => Navigator.of(context).pop(),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: WebColors.textoSuave,
                    side: const BorderSide(color: WebColors.borde),
                  ),
                  child: const Text('Cerrar'),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _opcion(BuildContext context, Ruta ruta, {required bool seleccionada}) {
    return InkWell(
      // Un solo toque: aplica la ruta y cierra el modal.
      onTap: () => Navigator.of(context).pop(ruta),
      child: Container(
        color: seleccionada ? WebColors.panelClaro : Colors.transparent,
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
        child: Row(
          children: [
            Icon(
              seleccionada ? Icons.radio_button_checked : Icons.radio_button_unchecked,
              size: 18,
              color: seleccionada ? WebColors.seleccion : WebColors.textoTenue,
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                '- ${ruta.etiqueta}',
                style: TextStyle(
                  color: seleccionada ? WebColors.texto : WebColors.textoSuave,
                  fontSize: 14,
                  fontWeight: seleccionada ? FontWeight.w600 : FontWeight.normal,
                ),
              ),
            ),
            const Icon(Icons.chevron_right, size: 18, color: WebColors.textoTenue),
          ],
        ),
      ),
    );
  }
}
