import 'package:flutter/material.dart';

import 'core/config/app_config.dart';
import 'core/theme/app_theme.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';
import 'state/app_scope.dart';
import 'state/app_state.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  runApp(const CabsisemApp());
}

/// Raiz de la app: crea el estado global y decide la primera pantalla.
class CabsisemApp extends StatefulWidget {
  const CabsisemApp({super.key});

  @override
  State<CabsisemApp> createState() => _CabsisemAppState();
}

class _CabsisemAppState extends State<CabsisemApp> {
  late final AppState _estado;

  @override
  void initState() {
    super.initState();
    _estado = AppState();
    _estado.iniciar();
  }

  @override
  void dispose() {
    _estado.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AppScope(
      state: _estado,
      child: ListenableBuilder(
        listenable: _estado,
        builder: (context, _) {
          return MaterialApp(
            title: AppConfig.appName,
            debugShowCheckedModeBanner: false,
            theme: AppTheme.claro(),
            darkTheme: AppTheme.oscuro(),
            themeMode: _estado.modoOscuro ? ThemeMode.dark : ThemeMode.light,
            // La pantalla de desbloqueo se pinta ENCIMA del navegador (no como
            // una ruta mas): asi cubre cualquier pantalla abierta y, al
            // ingresar, el usuario vuelve exactamente a donde estaba.
            builder: (context, child) {
              if (!_estado.autenticado || !_estado.bloqueado) {
                return child ?? const SizedBox.shrink();
              }
              return Stack(
                textDirection: TextDirection.ltr,
                children: [
                  child ?? const SizedBox.shrink(),
                  Positioned.fill(
                    child: LoginScreen(
                      desbloqueo: true,
                      pideLogin: _estado.bloqueoPideLogin,
                      aviso: _estado.avisoBloqueo,
                    ),
                  ),
                ],
              );
            },
            home: const _Raiz(),
          );
        },
      ),
    );
  }
}

/// Elige la pantalla segun el estado: login o el contenedor con el menu
/// lateral (que abre el modal de ruta si aun no hay ninguna elegida).
class _Raiz extends StatelessWidget {
  const _Raiz();

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    if (estado.iniciando) {
      return const Scaffold(
        body: Center(child: CircularProgressIndicator()),
      );
    }
    if (!estado.autenticado) {
      return const LoginScreen();
    }
    return const HomeShell();
  }
}
