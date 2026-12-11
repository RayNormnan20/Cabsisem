import 'package:flutter/material.dart';

import '../models/abono.dart';

/// Etiqueta pequena que indica si un abono ya subio al servidor.
class EstadoSyncChip extends StatelessWidget {
  const EstadoSyncChip({super.key, required this.abono, this.compacto = false});

  final Abono abono;
  final bool compacto;

  @override
  Widget build(BuildContext context) {
    if (abono.sincronizado) {
      return compacto
          ? const SizedBox.shrink()
          : const Row(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Icons.cloud_done_outlined, size: 14, color: Color(0xFF0284C7)),
                SizedBox(width: 4),
                Text(
                  'Sincronizado',
                  style: TextStyle(
                    color: Color(0xFF0284C7),
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ],
            );
    }

    late final Color color;
    late final IconData icono;
    late final String texto;

    if (abono.conError) {
      color = const Color(0xFFC62828);
      icono = Icons.error_outline;
      texto = 'Con error';
    } else if (abono.estadoSync == EstadoSync.eliminando) {
      color = const Color(0xFFE65100);
      icono = Icons.delete_outline;
      texto = 'Por eliminar';
    } else {
      color = const Color(0xFFE65100);
      icono = Icons.cloud_upload_outlined;
      texto = 'Pendiente';
    }

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(icono, size: 14, color: color),
        const SizedBox(width: 4),
        Text(
          texto,
          style: TextStyle(color: color, fontSize: 12, fontWeight: FontWeight.w600),
        ),
      ],
    );
  }
}
