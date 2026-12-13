import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/theme/web_colors.dart';
import '../models/ruta.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../screens/abonos_page_screen.dart';
import '../screens/clientes_screen.dart';
import '../screens/creditos_screen.dart';
import '../screens/creditos_vencidos_screen.dart';
import '../screens/yapes_screen.dart';
import 'boton_sync.dart';
import 'chip_ruta.dart';
import 'dialogo_seleccion_ruta.dart';

/// Menu lateral (drawer) compartido por todas las pantallas.
///
/// Es el mismo menu del escritorio: agrupa Clientes, Creditos, Abonos y las
/// demas secciones, ademas de las acciones de sincronizacion, cambio de ruta y
/// cierre de sesion. Al definir un `drawer` en cualquier `Scaffold`, Flutter
/// muestra solo el boton "espagueti" (☰) en la barra superior.
class MenuLateral extends StatelessWidget {
  const MenuLateral({super.key, this.activo});

  /// Id de la seccion activa ("escritorio", "clientes", etc.) para resaltarla.
  final String? activo;

  void _cerrar(BuildContext context) {
    Scaffold.of(context).closeDrawer();
  }

  /// Cierra el menu y deja la pantalla pedida como unica pantalla encima del
  /// escritorio (evita que la pila crezca al navegar desde el menu).
  void _ir(BuildContext context, Widget destino) {
    _cerrar(context);
    final navigator = Navigator.of(context);
    navigator.popUntil((ruta) => ruta.isFirst);
    navigator.push(MaterialPageRoute(builder: (_) => destino));
  }

  void _escritorio(BuildContext context) {
    _cerrar(context);
    Navigator.of(context).popUntil((ruta) => ruta.isFirst);
  }

  bool _puede(AppState estado, String permiso) {
    final usuario = estado.usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  /// Cambiar de ruta solo selecciona: [AppState.seleccionarRuta] ya trae y
  /// sincroniza en segundo plano los datos (clientes, creditos y abonos) de la
  /// ruta elegida, sin que el usuario tenga que pulsar sincronizar.
  Future<void> _cambiarRuta(BuildContext context) async {
    _cerrar(context);
    final estado = AppScope.of(context);
    final elegida = await showDialog<Ruta>(
      context: context,
      barrierDismissible: true,
      builder: (_) => const DialogoSeleccionRuta(),
    );
    if (elegida != null) await estado.seleccionarRuta(elegida);
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Drawer(
      backgroundColor: WebColors.fondo,
      child: SafeArea(
        child: ListView(
          padding: const EdgeInsets.symmetric(vertical: 12),
          children: [
            const Padding(
              padding: EdgeInsets.fromLTRB(20, 12, 20, 20),
              child: Text(
                'KASSISEM',
                style: TextStyle(
                  color: WebColors.texto,
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  letterSpacing: 1,
                ),
              ),
            ),
            _item(
              icono: Icons.home_outlined,
              titulo: 'Escritorio',
              activo: activo == 'escritorio',
              onTap: () => _escritorio(context),
            ),
            if (_puede(estado, 'Listar Concepto Abonos'))
              _item(
                icono: Icons.inventory_2_outlined,
                titulo: 'Conceptos de Abonos',
                activo: activo == 'conceptos',
                onTap: () => _ir(context, const Proximamente('Conceptos de Abonos')),
              ),
            const SizedBox(height: 8),
            if (_puede(estado, 'Listar Clientes') || _puede(estado, 'Listar Creditos'))
              _grupo('CRÉDITOS'),
            if (_puede(estado, 'Listar Clientes'))
              _item(
                icono: Icons.people_outline,
                titulo: 'Clientes',
                activo: activo == 'clientes',
                onTap: () => _ir(context, const ClientesScreen()),
              ),
            if (_puede(estado, 'Listar Creditos'))
              _item(
                icono: Icons.description_outlined,
                titulo: 'Listar Créditos',
                activo: activo == 'creditos',
                onTap: () => _ir(context, const CreditosScreen()),
              ),
            const SizedBox(height: 8),
            if (_puede(estado, 'Listar Abonos') ||
                _puede(estado, 'Ver Creditos Vencidos') ||
                _puede(estado, 'Listar YapeClientes'))
              _grupo('MOVIMIENTOS'),
            if (_puede(estado, 'Listar Abonos'))
              _item(
                icono: Icons.payments_outlined,
                titulo: 'Abonos',
                activo: activo == 'abonos',
                onTap: () => _ir(context, const AbonosPageScreen()),
              ),
            if (_puede(estado, 'Ver Creditos Vencidos'))
              _item(
                icono: Icons.error_outline,
                titulo: 'Créditos vencidos',
                activo: activo == 'vencidos',
                onTap: () => _ir(context, const CreditosVencidosScreen()),
              ),
            if (_puede(estado, 'Listar YapeClientes'))
              _item(
                icono: Icons.account_balance_wallet_outlined,
                titulo: 'Yapes del día',
                activo: activo == 'yapes',
                onTap: () => _ir(context, const YapesScreen()),
              ),
            const SizedBox(height: 8),
            _grupo('ACCIONES'),
            // Seleccion de ruta: solo selecciona y sincroniza sus datos.
            _item(
              icono: Icons.route_outlined,
              titulo: 'Cambiar ruta',
              onTap: () => _cambiarRuta(context),
            ),
            _item(
              icono: Icons.download_outlined,
              titulo: 'Descargar datos de la ruta',
              onTap: () {
                _cerrar(context);
                AppScope.of(context).descargar();
              },
            ),
            _item(
              icono: estado.modoOscuro
                  ? Icons.light_mode_outlined
                  : Icons.dark_mode_outlined,
              titulo: estado.modoOscuro ? 'Modo claro' : 'Modo oscuro',
              onTap: () =>
                  AppScope.of(context).cambiarModoOscuro(!estado.modoOscuro),
            ),
            const SizedBox(height: 16),
            const Padding(
              padding: EdgeInsets.symmetric(horizontal: 16),
              child: IconTheme(
                data: IconThemeData(color: WebColors.textoSuave),
                child: BotonSync(),
              ),
            ),
            const SizedBox(height: 12),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Text(
                estado.usuario?.nombreVisible ?? '',
                style: const TextStyle(color: WebColors.textoTenue, fontSize: 12),
              ),
            ),
            TextButton.icon(
              onPressed: () {
                _cerrar(context);
                AppScope.of(context).logout();
              },
              icon: const Icon(Icons.logout, color: WebColors.textoTenue, size: 18),
              label: const Text('Cerrar sesion', style: TextStyle(color: WebColors.textoTenue)),
            ),
          ],
        ),
      ),
    );
  }

  Widget _grupo(String titulo) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 8),
      child: Row(
        children: [
          Text(
            titulo,
            style: const TextStyle(
              color: WebColors.textoTenue,
              fontSize: 12,
              fontWeight: FontWeight.bold,
              letterSpacing: 0.5,
            ),
          ),
          const Spacer(),
          const Icon(Icons.keyboard_arrow_up, color: WebColors.textoTenue, size: 18),
        ],
      ),
    );
  }

  Widget _item({
    required IconData icono,
    required String titulo,
    required VoidCallback onTap,
    bool activo = false,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
      child: Material(
        color: activo ? WebColors.seleccion : Colors.transparent,
        borderRadius: BorderRadius.circular(10),
        child: InkWell(
          borderRadius: BorderRadius.circular(10),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
            child: Row(
              children: [
                Icon(icono, size: 20, color: activo ? Colors.white : WebColors.textoSuave),
                const SizedBox(width: 14),
                Text(
                  titulo,
                  style: TextStyle(
                    color: activo ? Colors.white : WebColors.textoSuave,
                    fontSize: 14,
                    fontWeight: activo ? FontWeight.w600 : FontWeight.normal,
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}

/// Pagina temporal para las secciones que aun no se replican en el movil.
class Proximamente extends StatelessWidget {
  const Proximamente(this.titulo, {super.key});

  final String titulo;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(titulo),
        actions: const [
          ChipRuta(),
          SizedBox(width: 4),
          BotonSync(),
        ],
      ),
      drawer: const MenuLateral(),
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Icon(
                Icons.construction,
                size: 56,
                color: AppColors.of(context).labelTenue,
              ),
              const SizedBox(height: 12),
              Text('$titulo\nDisponible próximamente en la app.',
                  textAlign: TextAlign.center),
            ],
          ),
        ),
      ),
    );
  }
}
