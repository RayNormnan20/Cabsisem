import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/theme/web_colors.dart';
import '../models/ruta.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/dialogo_seleccion_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'dashboard_screen.dart';

/// Contenedor principal tras iniciar sesion: menu lateral (drawer) igual al
/// de la web y el escritorio como pantalla de inicio.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  bool _dialogoRutaAbierto = false;
  bool _modalRutaMostrado = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    // Si aun no hay ruta elegida, se abre el modal una vez (como la web).
    if (estado.autenticado &&
        estado.ruta == null &&
        !_modalRutaMostrado &&
        !_dialogoRutaAbierto) {
      _modalRutaMostrado = true;
      WidgetsBinding.instance.addPostFrameCallback((_) => _seleccionarRuta());
    }
  }

  Future<void> _seleccionarRuta() async {
    if (_dialogoRutaAbierto) return;
    _dialogoRutaAbierto = true;
    final elegida = await showDialog<Ruta>(
      context: context,
      barrierDismissible: true,
      builder: (_) => const DialogoSeleccionRuta(),
    );
    _dialogoRutaAbierto = false;
    if (elegida != null && mounted) {
      await AppScope.of(context).seleccionarRuta(elegida);
    }
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);
    final c = AppColors.of(context);

    return Scaffold(
      backgroundColor: c.fondo,
      appBar: _appBar(estado),
      // Mismo menu lateral en todas las vistas; Flutter muestra solo el
      // boton "espagueti" (☰) en la barra superior.
      drawer: const MenuLateral(activo: 'escritorio'),
      body: Column(
        children: [
          // Aviso de sincronizacion (por ejemplo: "3 nuevo(s) desde el
          // servidor"). Se limpia solo a los pocos segundos.
          if (estado.avisoSync != null)
            Container(
              width: double.infinity,
              color: c.esOscuro ? const Color(0xFF3B2A0A) : const Color(0xFFFFF3E0),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
              child: Row(
                children: [
                  Icon(
                    Icons.sync,
                    size: 18,
                    color: c.esOscuro ? const Color(0xFFFCD34D) : const Color(0xFF8D4E00),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      estado.avisoSync!,
                      style: TextStyle(
                        color: c.esOscuro ? const Color(0xFFFCD34D) : const Color(0xFF8D4E00),
                        fontSize: 13,
                      ),
                    ),
                  ),
                ],
              ),
            ),
          Expanded(child: DashboardScreen(onSeleccionarRuta: _seleccionarRuta)),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Barra superior (campana + chip de ruta + engranaje + avatar)
  // ---------------------------------------------------------------------------

  PreferredSizeWidget _appBar(AppState estado) {
    // La barra sigue el tema (azul de marca en claro, gris oscuro en oscuro),
    // igual que el resto de vistas de la app.
    final colorIcono =
        Theme.of(context).appBarTheme.foregroundColor ?? Colors.white;
    return AppBar(
      elevation: 0,
      iconTheme: IconThemeData(color: colorIcono),
      titleSpacing: 0,
      // Feedback mientras se descargan los datos de la ruta elegida.
      bottom: estado.descargando
          ? const PreferredSize(
              preferredSize: Size.fromHeight(3),
              child: LinearProgressIndicator(minHeight: 3),
            )
          : null,
      actions: [
        IconButton(
          tooltip: 'Notificaciones',
          onPressed: () {},
          icon: Icon(Icons.notifications_none, color: colorIcono),
        ),
        const BotonModoOscuro(),
        if (estado.ruta != null)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 10),
            child: Material(
              color: WebColors.seleccion,
              borderRadius: BorderRadius.circular(8),
              child: InkWell(
                borderRadius: BorderRadius.circular(8),
                onTap: _seleccionarRuta,
                child: Padding(
                  padding: const EdgeInsets.symmetric(horizontal: 12),
                  child: Center(
                    child: Text(
                      estado.ruta!.etiqueta,
                      style: const TextStyle(
                        color: Colors.white,
                        fontWeight: FontWeight.w600,
                        fontSize: 13,
                      ),
                    ),
                  ),
                ),
              ),
            ),
          ),
        Padding(
          padding: const EdgeInsets.only(right: 12, left: 4),
          child: CircleAvatar(
            radius: 16,
            backgroundColor: const Color(0xFF9A9A2B),
            child: Text(
              estado.usuario?.inicial ?? '?',
              style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold),
            ),
          ),
        ),
      ],
    );
  }
}
