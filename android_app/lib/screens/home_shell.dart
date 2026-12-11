import 'package:flutter/material.dart';

import '../core/theme/web_colors.dart';
import '../models/ruta.dart';
import '../state/app_scope.dart';
import '../state/app_state.dart';
import '../widgets/boton_sync.dart';
import 'ajustes_screen.dart';
import 'creditos_screen.dart';
import 'dashboard_screen.dart';

/// Contenedor principal tras iniciar sesion: menu lateral (drawer) igual al
/// de la web y el escritorio como pantalla de inicio.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  final _scaffoldKey = GlobalKey<ScaffoldState>();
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
      builder: (_) => const _DialogoSeleccionRuta(),
    );
    _dialogoRutaAbierto = false;
    if (elegida != null && mounted) {
      await AppScope.of(context).seleccionarRuta(elegida);
    }
  }

  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  void _cerrarDrawer() {
    _scaffoldKey.currentState?.closeDrawer();
  }

  Future<void> _abrir(Widget pantalla) async {
    _cerrarDrawer();
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => pantalla));
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      key: _scaffoldKey,
      backgroundColor: WebColors.fondo,
      appBar: _appBar(estado),
      drawer: _drawer(estado),
      body: DashboardScreen(onSeleccionarRuta: _seleccionarRuta),
    );
  }

  // ---------------------------------------------------------------------------
  // Barra superior (campana + chip de ruta + engranaje + avatar)
  // ---------------------------------------------------------------------------

  PreferredSizeWidget _appBar(AppState estado) {
    return AppBar(
      backgroundColor: WebColors.fondo,
      elevation: 0,
      iconTheme: const IconThemeData(color: WebColors.texto),
      titleSpacing: 0,
      actions: [
        IconButton(
          tooltip: 'Notificaciones',
          onPressed: () {},
          icon: const Icon(Icons.notifications_none, color: WebColors.textoSuave),
        ),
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
        IconButton(
          tooltip: 'Servidor',
          onPressed: () => Navigator.of(context).push(
            MaterialPageRoute(builder: (_) => const AjustesScreen()),
          ),
          icon: const Icon(Icons.settings, color: WebColors.textoSuave),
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

  // ---------------------------------------------------------------------------
  // Menu lateral
  // ---------------------------------------------------------------------------

  Widget _drawer(AppState estado) {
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
              activo: true,
              onTap: _cerrarDrawer,
            ),
            if (_puede('Listar Concepto Abonos'))
              _item(
                icono: Icons.inventory_2_outlined,
                titulo: 'Conceptos de Abonos',
                onTap: () => _abrir(const _Proximamente('Conceptos de Abonos')),
              ),
            const SizedBox(height: 8),
            if (_puede('Listar Clientes') || _puede('Listar Creditos'))
              _grupo('CRÉDITOS'),
            if (_puede('Listar Clientes'))
              _item(
                icono: Icons.people_outline,
                titulo: 'Clientes',
                onTap: () => _abrir(const _Proximamente('Clientes')),
              ),
            if (_puede('Listar Creditos'))
              _item(
                icono: Icons.description_outlined,
                titulo: 'Listar Créditos',
                onTap: () => _abrir(const CreditosScreen()),
              ),
            const SizedBox(height: 8),
            if (_puede('Listar Abonos') ||
                _puede('Ver Creditos Vencidos') ||
                _puede('Listar YapeClientes'))
              _grupo('MOVIMIENTOS'),
            if (_puede('Listar Abonos'))
              _item(
                icono: Icons.payments_outlined,
                titulo: 'Abonos',
                onTap: () => _abrir(const _Proximamente('Abonos')),
              ),
            if (_puede('Ver Creditos Vencidos'))
              _item(
                icono: Icons.error_outline,
                titulo: 'Créditos vencidos',
                onTap: () => _abrir(const _Proximamente('Créditos vencidos')),
              ),
            if (_puede('Listar YapeClientes'))
              _item(
                icono: Icons.account_balance_wallet_outlined,
                titulo: 'Yapes del día',
                onTap: () => _abrir(const _Proximamente('Yapes del día')),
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
              onPressed: () => AppScope.of(context).logout(),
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
class _Proximamente extends StatelessWidget {
  const _Proximamente(this.titulo);

  final String titulo;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(titulo)),
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.construction, size: 56, color: Colors.black26),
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

/// Modal de seleccion de ruta, con la misma forma que la web
/// ("-- Seleccionar --" + lista de rutas + botones Seleccionar / Cerrar).
class _DialogoSeleccionRuta extends StatefulWidget {
  const _DialogoSeleccionRuta();

  @override
  State<_DialogoSeleccionRuta> createState() => _DialogoSeleccionRutaState();
}

class _DialogoSeleccionRutaState extends State<_DialogoSeleccionRuta> {
  int? _elegida;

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
                    _opcion(null, '-- Seleccionar --'),
                    for (final ruta in estado.rutas) _opcion(ruta.idRuta, '- ${ruta.etiqueta}'),
                  ],
                ),
              ),
            const Divider(height: 1, color: WebColors.borde),
            Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                children: [
                  FilledButton(
                    onPressed: _elegida == null
                        ? null
                        : () {
                            final ruta = estado.rutas
                                .firstWhere((r) => r.idRuta == _elegida);
                            Navigator.of(context).pop(ruta);
                          },
                    child: const Text('Seleccionar'),
                  ),
                  const SizedBox(width: 8),
                  OutlinedButton(
                    onPressed: () => Navigator.of(context).pop(),
                    style: OutlinedButton.styleFrom(
                      foregroundColor: WebColors.textoSuave,
                      side: const BorderSide(color: WebColors.borde),
                    ),
                    child: const Text('Cerrar'),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _opcion(int? id, String etiqueta) {
    final seleccionado = _elegida == id;
    return InkWell(
      onTap: () => setState(() => _elegida = id),
      child: Padding(
        padding: const EdgeInsets.symmetric(horizontal: 20, vertical: 14),
        child: Row(
          children: [
            Icon(
              seleccionado ? Icons.check : Icons.check_box_outline_blank,
              size: 18,
              color: seleccionado ? WebColors.seleccion : WebColors.textoTenue,
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Text(
                etiqueta,
                style: TextStyle(
                  color: seleccionado ? WebColors.texto : WebColors.textoSuave,
                  fontSize: 14,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
