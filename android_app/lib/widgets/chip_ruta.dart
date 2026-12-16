import 'package:flutter/material.dart';

import '../core/theme/web_colors.dart';
import '../models/ruta.dart';
import '../state/app_scope.dart';
import 'dialogo_seleccion_ruta.dart';

/// Chip de la ruta activa para la barra superior de cualquier pantalla.
///
/// Muestra la ruta actual y, al tocarlo, abre el modal de seleccion. Si se
/// elige otra ruta se aplica de inmediato ([AppState.seleccionarRuta], que ya
/// trae los datos de la ruta nueva) y despues se avisa por [onCambio] para que
/// la pantalla recargue lo que tenga en pantalla.
class ChipRuta extends StatefulWidget {
  const ChipRuta({
    super.key,
    this.onCambio,
    this.fondo,
    this.colorTexto,
  });

  /// Se llama tras cambiar de ruta, para recargar los datos de la pantalla.
  final Future<void> Function()? onCambio;

  final Color? fondo;
  final Color? colorTexto;

  @override
  State<ChipRuta> createState() => _ChipRutaState();
}

class _ChipRutaState extends State<ChipRuta> {
  bool _abierto = false;

  Future<void> _seleccionar() async {
    if (_abierto) return;
    _abierto = true;
    final estado = AppScope.of(context);
    final elegida = await showDialog<Ruta>(
      context: context,
      barrierDismissible: true,
      builder: (_) => const DialogoSeleccionRuta(),
    );
    _abierto = false;
    if (elegida == null || !mounted) return;
    if (elegida.idRuta == estado.ruta?.idRuta) return;
    await estado.seleccionarRuta(elegida);
    if (mounted) await widget.onCambio?.call();
  }

  @override
  Widget build(BuildContext context) {
    final etiqueta = AppScope.of(context).ruta?.etiqueta ?? 'Ruta';

    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 10),
      child: Material(
        // Igual que el chip del escritorio: pildora azul de marca con texto
        // blanco, para que la ruta se vea identica en todas las vistas.
        color: widget.fondo ?? WebColors.seleccion,
        borderRadius: BorderRadius.circular(8),
        child: InkWell(
          borderRadius: BorderRadius.circular(8),
          onTap: _seleccionar,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12),
            child: Center(
              child: Text(
                etiqueta,
                style: TextStyle(
                  color: widget.colorTexto ?? Colors.white,
                  fontWeight: FontWeight.w600,
                  fontSize: 13,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
