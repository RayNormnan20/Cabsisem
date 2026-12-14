import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../models/abono.dart';
import '../models/credito.dart';
import '../widgets/abono_pago_panel.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'abonos_screen.dart';

/// Pantalla para crear o editar un abono de un credito concreto.
///
/// Es la version "una sola pantalla" de la vista responsive del web: solo
/// envuelve el [PanelPagoAbono] (resumen + pago + comentarios). El listado de
/// abonos de la ruta vive en la pagina "Abonos".
class AbonoFormScreen extends StatelessWidget {
  const AbonoFormScreen({super.key, required this.credito, this.abono});

  final Credito credito;

  /// Si viene, la pantalla trabaja en modo edicion.
  final Abono? abono;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return Scaffold(
      appBar: AppBar(
        title: Text(abono == null ? 'Crear Abono' : 'Editar Abono'),
        actions: const [
          ChipRuta(),
          SizedBox(width: 4),
          BotonSync(),
          BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'abonos'),
      backgroundColor: c.fondo,
      body: ListView(
        padding: const EdgeInsets.fromLTRB(8, 8, 8, 32),
        children: [
          PanelPagoAbono(
            credito: credito,
            abono: abono,
            onGuardado: () => Navigator.of(context).pop(),
            onVerHistorial: () => Navigator.of(context).push(
              MaterialPageRoute(builder: (_) => AbonosScreen(credito: credito)),
            ),
          ),
        ],
      ),
    );
  }
}
