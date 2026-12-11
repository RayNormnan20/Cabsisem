import 'package:flutter/material.dart';

import 'core/config/app_config.dart';
import 'core/theme/app_theme.dart';
import 'screens/creditos_screen.dart';
import 'screens/login_screen.dart';
import 'screens/rutas_screen.dart';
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
      child: MaterialApp(
        title: AppConfig.appName,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.claro(),
        home: const _Raiz(),
      ),
    );
  }
}

/// Elige la pantalla segun el estado: login, seleccion de ruta o creditos.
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
    if (estado.ruta == null) {
      return const RutasScreen();
    }
    return const CreditosScreen();
  }
}
