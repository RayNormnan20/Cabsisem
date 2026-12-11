import 'package:flutter/widgets.dart';

import 'app_state.dart';

/// Expone el [AppState] a todo el arbol de widgets.
///
/// Al ser un [InheritedNotifier], cualquier pantalla que llame a
/// `AppScope.of(context)` se reconstruye automaticamente cuando cambia el
/// estado (sesion, ruta, pendientes, sincronizacion...).
class AppScope extends InheritedNotifier<AppState> {
  const AppScope({
    super.key,
    required AppState state,
    required super.child,
  }) : super(notifier: state);

  static AppState of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppScope>();
    assert(scope != null, 'AppScope no encontrado en el arbol de widgets.');
    return scope!.notifier!;
  }
}
