import 'package:flutter/material.dart';

 import '../core/config/app_config.dart';
import '../core/theme/app_theme.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../screens/abonos_page_screen.dart';
import '../screens/clientes_screen.dart';
import '../screens/comprobantes_abonos_screen.dart';
import '../screens/conceptos_abonos_screen.dart';
import '../screens/creditos_screen.dart';
import '../screens/creditos_vencidos_screen.dart';
import '../screens/yapes_screen.dart';
import 'boton_sync.dart';

/// Menu lateral (drawer) compartido por todas las pantallas.
///
/// Es el mismo menu del escritorio: agrupa Clientes, Creditos, Abonos y las
/// demas secciones, ademas del cierre de sesion. El cambio de ruta se hace
/// desde el selector de la barra superior (no se repite aqui). Al definir un
/// `drawer` en cualquier `Scaffold`, Flutter muestra solo el boton "espagueti"
/// (☰) en la barra superior.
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

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);
    final c = AppColors.of(context);
    final tenue = c.labelTenue;

    return Drawer(
      // El menu sigue el tema: claro en modo claro y oscuro en modo oscuro.
      backgroundColor: c.tarjeta,
      child: SafeArea(
        child: ListView(
          padding: const EdgeInsets.symmetric(vertical: 12),
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(20, 12, 20, 20),
              child: Text(
                'KASSISEM',
                style: TextStyle(
                  color: c.texto,
                  fontSize: 20,
                  fontWeight: FontWeight.bold,
                  letterSpacing: 1,
                ),
              ),
            ),
            _item(
              c,
              icono: Icons.home_outlined,
              titulo: 'Escritorio',
              activo: activo == 'escritorio',
              onTap: () => _escritorio(context),
            ),
            if (_puede(estado, 'Listar Concepto Abonos'))
              _item(
                c,
                icono: Icons.inventory_2_outlined,
                titulo: 'Conceptos de Abonos',
                activo: activo == 'conceptos',
                onTap: () => _ir(context, const ConceptosAbonosScreen()),
              ),
            const SizedBox(height: 8),
            if (_puede(estado, 'Listar Clientes') || _puede(estado, 'Listar Creditos'))
              _grupo(tenue, 'CRÉDITOS'),
            if (_puede(estado, 'Listar Clientes'))
              _item(
                c,
                icono: Icons.people_outline,
                titulo: 'Clientes',
                activo: activo == 'clientes',
                onTap: () => _ir(context, const ClientesScreen()),
              ),
            if (_puede(estado, 'Listar Creditos'))
              _item(
                c,
                icono: Icons.description_outlined,
                titulo: 'Listar Créditos',
                activo: activo == 'creditos',
                onTap: () => _ir(context, const CreditosScreen()),
              ),
            const SizedBox(height: 8),
            if (_puede(estado, 'Listar Abonos') ||
                _puede(estado, 'Ver Creditos Vencidos') ||
                _puede(estado, 'Listar YapeClientes'))
              _grupo(tenue, 'MOVIMIENTOS'),
            if (_puede(estado, 'Listar Abonos'))
              _item(
                c,
                icono: Icons.payments_outlined,
                titulo: 'Abonos',
                activo: activo == 'abonos',
                onTap: () => _ir(context, const AbonosPageScreen()),
              ),
            if (_puede(estado, 'Listar Comprobantes Abonos'))
              _item(
                c,
                icono: Icons.share_outlined,
                titulo: 'Comprobantes de Abonos',
                activo: activo == 'comprobantes',
                onTap: () => _ir(context, const ComprobantesAbonosScreen()),
              ),
            if (_puede(estado, 'Ver Creditos Vencidos'))
              _item(
                c,
                icono: Icons.error_outline,
                titulo: 'Créditos vencidos',
                activo: activo == 'vencidos',
                onTap: () => _ir(context, const CreditosVencidosScreen()),
              ),
            if (_puede(estado, 'Listar YapeClientes'))
              _item(
                c,
                icono: Icons.account_balance_wallet_outlined,
                titulo: 'Yapes del día',
                activo: activo == 'yapes',
                onTap: () => _ir(context, const YapesScreen()),
              ),
            const SizedBox(height: 12),
            // El interruptor "Enviar comprobante" NO se muestra a todos: solo a
            // quienes administran la configuración general (permiso "Manage
            // general settings"). El valor lo define el administrador en el
            // panel web ("Administrar la configuración general"); aquí solo se
            // refleja como indicador de solo lectura.
            if (estado.puedeConfiguracionGeneral)
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 20),
                child: SwitchListTile(
                  dense: true,
                  contentPadding: EdgeInsets.zero,
                  title: Text(
                    'Enviar comprobante',
                    style: TextStyle(
                        color: c.texto, fontSize: 13.5, fontWeight: FontWeight.w700),
                  ),
                  subtitle: Text(
                    'Al abonar en Efectivo · se administra en el panel web',
                    style: TextStyle(color: tenue, fontSize: 11.5),
                  ),
                  value: estado.preguntarComprobanteEfectivo,
                  onChanged: null,
                ),
              ),
            const SizedBox(height: 8),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: IconTheme(
                data: IconThemeData(color: c.label),
                child: const BotonSync(),
              ),
            ),
            const SizedBox(height: 12),
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: Text(
                'v${AppConfig.appVersion}',
                style: TextStyle(color: tenue, fontSize: 12),
              ),
            ),
            TextButton.icon(
              onPressed: () {
                final estado = AppScope.of(context);
                final navigator = Navigator.of(context);
                _cerrar(context);
                // Al cerrar sesion se vuelve a la raiz del navegador: si no,
                // las pantallas apiladas (Clientes, Abonos, ...) se quedaban
                // encima de la pantalla de login.
                navigator.popUntil((ruta) => ruta.isFirst);
                estado.logout();
              },
              icon: Icon(Icons.logout, color: tenue, size: 18),
              label: Text(
                'Cerrar sesion',
                style: TextStyle(color: tenue, fontWeight: FontWeight.bold),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _grupo(Color color, String titulo) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(20, 16, 20, 8),
      child: Row(
        children: [
          Text(
            titulo,
            style: TextStyle(
              color: color,
              fontSize: 12.5,
              fontWeight: FontWeight.w800,
              letterSpacing: 0.6,
            ),
          ),
          const Spacer(),
          Icon(Icons.keyboard_arrow_up, color: color, size: 18),
        ],
      ),
    );
  }

  Widget _item(
    AppColors c, {
    required IconData icono,
    required String titulo,
    required VoidCallback onTap,
    bool activo = false,
  }) {
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 2),
      child: Material(
        color: activo ? c.azulTexto : Colors.transparent,
        borderRadius: BorderRadius.circular(10),
        child: InkWell(
          borderRadius: BorderRadius.circular(10),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
            child: Row(
              children: [
                Icon(icono, size: 20, color: activo ? Colors.white : c.texto),
                const SizedBox(width: 14),
                Text(
                  titulo,
                  style: TextStyle(
                    color: activo ? Colors.white : c.texto,
                    fontSize: 14.5,
                    fontWeight: FontWeight.bold,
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
