import 'package:flutter/material.dart';

import '../core/network/api_exception.dart';
import '../core/theme/app_theme.dart';
import '../state/app_scope.dart';

/// Inicio de sesion con el mismo diseno de "calculadora" que usa la web.
///
/// Paso 1: se escribe el celular (o correo). Se pueden usar los operadores
/// + - * / para ocultar el numero ante quien mire la pantalla.
/// Paso 2: se escribe la clave (se muestra como asteriscos).
/// La tecla "=" valida el paso actual: en el paso 1 comprueba que el usuario
/// exista y avanza; en el paso 2 intenta iniciar sesion.
class LoginScreen extends StatefulWidget {
  const LoginScreen({
    super.key,
    this.desbloqueo = false,
    this.pideLogin = true,
    this.aviso,
  });

  /// `true` cuando la pantalla se usa para REABRIR una sesion bloqueada (por
  /// inactividad o por el cambio de dia) en vez de un inicio de sesion normal.
  final bool desbloqueo;

  /// En modo desbloqueo: `true` pide celular + contraseña (cierre diario),
  /// `false` pide solo la contraseña (bloqueo por inactividad).
  final bool pideLogin;

  /// Mensaje que explica por que se bloqueo la sesion.
  final String? aviso;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  // Paleta identica a la web (calc-login.blade.php).
  static const _bg = Color(0xFF2F3B46);
  static const _panel = Color(0xFF3B4854);
  static const _panelHover = Color(0xFF4A5662);
  static const _gridBg = Color(0xFF2E3944);
  static const _text = Color(0xFFE5EEF5);
  static const _rojo = Color(0xFFFF7385);

  int _paso = 1; // 1: celular, 2: clave
  String _valor = ''; // lo que se escribe en el paso 1
  String _clave = ''; // lo que se escribe en el paso 2
  String _login = ''; // celular/correo confirmado en el paso 1
  String _etiqueta = ''; // "Clave" cuando se viene del paso 1
  String _error = '';
  bool _ocupado = false;

  /// Intentos fallidos seguidos de contraseña. Al tercero se vuelve a pedir
  /// celular + contraseña (login completo), igual que el bloqueo de la web.
  int _intentos = 0;

  /// `true` cuando se exige celular + contraseña. Empieza con lo que pide la
  /// app (cierre diario) y pasa a `true` al tercer fallo seguido.
  bool _pideLoginCompleto = false;

  @override
  void initState() {
    super.initState();
    _pideLoginCompleto = widget.pideLogin;
    // Bloqueo por inactividad: se pide solo la contraseña, arrancando ya en el
    // paso 2 (el numero del usuario ya se conoce).
    if (widget.desbloqueo && !widget.pideLogin) {
      _paso = 2;
      _etiqueta = 'Clave';
    }
  }

  /// Cuenta un intento fallido de contraseña. Al tercero se borra lo escrito y
  /// se vuelve al paso 1 para pedir de nuevo celular + contraseña.
  void _registrarFallo() {
    _intentos++;
    _clave = '';
    if (_intentos >= 3) {
      _intentos = 0;
      _pideLoginCompleto = true;
      _paso = 1;
      _valor = '';
      _login = '';
      _etiqueta = '';
      _error = 'Demasiados intentos. Ingresa tu número y tu contraseña.';
    } else {
      _error = 'Contraseña incorrecta. Inténtalo de nuevo.';
    }
  }

  // ---------------------------------------------------------------------------
  // Teclas
  // ---------------------------------------------------------------------------

  void _digito(String d) {
    setState(() {
      if (_paso == 1) {
        _valor += d;
      } else {
        _clave += d;
      }
      _error = '';
    });
  }

  void _punto() {
    setState(() {
      if (_paso == 1) {
        if (!_valor.endsWith('.')) _valor += '.';
      } else {
        if (!_clave.endsWith('.')) _clave += '.';
      }
      _error = '';
    });
  }

  void _limpiar() {
    setState(() {
      if (_paso == 1) {
        _valor = '';
      } else {
        _clave = '';
      }
      _error = '';
    });
  }

  void _borrar() {
    setState(() {
      if (_paso == 1) {
        if (_valor.isNotEmpty) _valor = _valor.substring(0, _valor.length - 1);
      } else {
        if (_clave.isNotEmpty) _clave = _clave.substring(0, _clave.length - 1);
      }
      _error = '';
    });
  }

  /// Agrega un operador. Si el ultimo caracter ya era operador, lo reemplaza.
  void _operador(String op) {
    final esOperadorFinal = RegExp(r'[+\-*/]$');
    setState(() {
      if (_paso == 1) {
        if (_valor.isEmpty) return;
        _valor = esOperadorFinal.hasMatch(_valor)
            ? '${_valor.substring(0, _valor.length - 1)}$op'
            : '$_valor$op';
      } else {
        if (_clave.isEmpty) return;
        _clave = esOperadorFinal.hasMatch(_clave)
            ? '${_clave.substring(0, _clave.length - 1)}$op'
            : '$_clave$op';
      }
      _error = '';
    });
  }

  /// Tecla "=".
  Future<void> _igual() async {
    if (_ocupado) return;
    final estado = AppScope.of(context);

    if (_paso == 1) {
      var valor = _valor;
      if (RegExp(r'[+\-*/]').hasMatch(valor)) {
        final resultado = _evaluar(valor);
        if (resultado == null) {
          setState(() => _error = 'Operación inválida');
          return;
        }
        valor = _numeroATexto(resultado);
      }

      // En modo desbloqueo no se consulta al servidor (puede no haber red): se
      // pasa directo al paso de la contraseña y se valida de forma local.
      if (widget.desbloqueo) {
        setState(() {
          _login = valor;
          _valor = '';
          _clave = '';
          _paso = 2;
          _etiqueta = 'Clave';
        });
        return;
      }

      setState(() {
        _ocupado = true;
        _error = '';
      });
      try {
        final existe = await estado.existeLogin(valor);
        if (!mounted) return;
        if (existe) {
          setState(() {
            _login = valor;
            _valor = '';
            _clave = '';
            _paso = 2;
            _etiqueta = 'Clave';
            _ocupado = false;
          });
        } else {
          setState(() {
            _valor = valor;
            _ocupado = false;
          });
        }
      } on ApiException catch (e) {
        if (!mounted) return;
        // Sin conexion: si el equipo ya tiene guardado este usuario se avanza
        // al paso de la clave para poder entrar SIN señal (la clave se valida
        // contra la copia local cifrada). Si no hay nada guardado, se avisa.
        if (e.esDeRed && await estado.esLoginGuardado(valor)) {
          if (!mounted) return;
          setState(() {
            _login = valor;
            _valor = '';
            _clave = '';
            _paso = 2;
            _etiqueta = 'Clave';
            _ocupado = false;
          });
          return;
        }
        setState(() {
          _error = e.esDeRed
              ? 'Sin conexión. La primera vez necesitas internet para iniciar sesión.'
              : e.message;
          _ocupado = false;
        });
      } catch (_) {
        if (!mounted) return;
        setState(() {
          _error = 'No se pudo conectar con el servidor';
          _ocupado = false;
        });
      }
      return;
    }

    // Paso 2: si hay operadores, primero se resuelve la operacion.
    if (RegExp(r'[+\-*/]').hasMatch(_clave)) {
      final resultado = _evaluar(_clave);
      if (resultado == null) {
        setState(() => _error = 'Operación inválida');
        return;
      }
      setState(() {
        _clave = _numeroATexto(resultado);
        _etiqueta = '';
      });
      return;
    }

    setState(() {
      _ocupado = true;
      _error = '';
    });

    // Desbloqueo: se valida la clave y la sesion se reabre donde estaba.
    if (widget.desbloqueo) {
      try {
        final ok = await estado.desbloquear(
          password: _clave,
          login: _pideLoginCompleto ? _login : null,
          requiereLoginCompleto: _pideLoginCompleto,
        );
        if (!mounted) return;
        if (!ok) {
          setState(() {
            _registrarFallo();
            _ocupado = false;
          });
        }
        // Si es correcta, la capa de desbloqueo desaparece sola.
      } on ApiException catch (e) {
        if (!mounted) return;
        setState(() {
          if (e.esDeRed) {
            _error = e.message;
          } else {
            _registrarFallo();
          }
          _ocupado = false;
        });
      } catch (_) {
        if (!mounted) return;
        setState(() {
          _error = 'No se pudo reabrir la sesión. Revisa la conexión.';
          _ocupado = false;
        });
      }
      return;
    }

    try {
      await estado.login(login: _login, password: _clave);
      // Si entra, la app cambia de pantalla sola.
    } on ApiException catch (e) {
      if (!mounted) return;
      // Sin conexion: se intenta entrar reutilizando la sesion guardada en el
      // equipo (usuario, clave contra la copia cifrada). Asi se puede trabajar
      // sin señal despues de haber iniciado sesion una vez con internet.
      if (e.esDeRed) {
        if (await estado.entrarSinConexion(login: _login, password: _clave)) {
          return; // ya autenticado: la app cambia de pantalla sola
        }
        if (!mounted) return;
        // Si el equipo ya tiene guardado este usuario, la copia local confirma
        // que la clave es incorrecta, asi que CUENTA como intento fallido
        // (igual que en linea). Si no hay nada guardado, no se puede validar
        // sin conexion y solo se avisa.
        final guardado = await estado.esLoginGuardado(_login);
        if (!mounted) return;
        setState(() {
          if (guardado) {
            _registrarFallo();
          } else {
            _error = 'Sin conexión. Conéctate a internet para iniciar sesión la primera vez.';
            _clave = '';
          }
          _ocupado = false;
        });
        return;
      }
      if (!mounted) return;
      setState(() {
        _registrarFallo();
        _ocupado = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'No se pudo iniciar sesión. Inténtalo de nuevo.';
        _ocupado = false;
      });
    }
  }

  /// Evalua una expresion aritmetica simple (+ - * / y decimales).
  /// Devuelve null si la expresion no es valida.
  double? _evaluar(String expresion) {
    final tokens = <String>[];
    var i = 0;
    while (i < expresion.length) {
      final c = expresion[i];
      if (RegExp(r'[0-9.]').hasMatch(c)) {
        final inicio = i;
        while (i < expresion.length && RegExp(r'[0-9.]').hasMatch(expresion[i])) {
          i++;
        }
        tokens.add(expresion.substring(inicio, i));
      } else if ('+-*/'.contains(c)) {
        tokens.add(c);
        i++;
      } else if (c == ' ') {
        i++;
      } else {
        return null;
      }
    }

    var pos = 0;

    double? factor() {
      if (pos >= tokens.length) return null;
      var t = tokens[pos];
      var signo = 1.0;
      if (t == '-') {
        signo = -1.0;
        pos++;
        if (pos >= tokens.length) return null;
        t = tokens[pos];
      } else if (t == '+') {
        pos++;
        if (pos >= tokens.length) return null;
        t = tokens[pos];
      }
      final n = double.tryParse(t);
      if (n == null) return null;
      pos++;
      return signo * n;
    }

    double? termino() {
      var v = factor();
      if (v == null) return null;
      while (pos < tokens.length && (tokens[pos] == '*' || tokens[pos] == '/')) {
        final op = tokens[pos++];
        final r = factor();
        if (r == null) return null;
        if (op == '*') {
          v = v! * r;
        } else {
          if (r == 0) return null;
          v = v! / r;
        }
      }
      return v;
    }

    var total = termino();
    if (total == null) return null;
    while (pos < tokens.length && (tokens[pos] == '+' || tokens[pos] == '-')) {
      final op = tokens[pos++];
      final r = termino();
      if (r == null) return null;
      total = op == '+' ? total! + r : total! - r;
    }

    if (pos != tokens.length || !total!.isFinite) return null;
    return total;
  }

  String _numeroATexto(double valor) => valor == valor.roundToDouble()
      ? valor.toInt().toString()
      : valor.toString();

  // ---------------------------------------------------------------------------
  // Interfaz
  // ---------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: _bg,
      body: SafeArea(
        child: Column(
          children: [
            // Area de pantalla (crece para ocupar el resto de la altura).
            Expanded(flex: 2, child: _pantalla(context)),
            // Teclado a pantalla completa.
            Expanded(flex: 3, child: _teclado(context)),
          ],
        ),
      ),
    );
  }

  Widget _pantalla(BuildContext context) {
    final c = AppColors.of(context);
    final mostrar = _paso == 1
        ? (_valor.isEmpty ? '\u00A0' : _valor.replaceAll('*', 'x'))
        : (_clave.isEmpty ? '\u00A0' : '*' * _clave.length);

    // El rotulo "Clave" se oculta en cuanto el usuario empieza a escribir la
    // contrasena (mismo comportamiento que la web).
    final etiqueta = _clave.isEmpty ? _etiqueta : '';

    return Padding(
      padding: const EdgeInsets.fromLTRB(24, 8, 24, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          const Spacer(),
          Text(
            etiqueta,
            style: TextStyle(
              fontSize: etiqueta.isEmpty ? 15 : 32,
              fontWeight: etiqueta.isEmpty ? FontWeight.normal : FontWeight.w600,
              color: etiqueta.isEmpty ? c.labelTenue : _text,
            ),
          ),
          const SizedBox(height: 10),
          Text(
            mostrar,
            textAlign: TextAlign.right,
            style: const TextStyle(fontSize: 50, color: _text),
          ),
          const SizedBox(height: 8),
          Text(_error, style: const TextStyle(fontSize: 13, color: _rojo)),
          const SizedBox(height: 8),
        ],
      ),
    );
  }

  Widget _teclado(BuildContext context) {
    return ColoredBox(
      color: _gridBg,
      child: Column(
        children: [
          Expanded(
            child: _fila([
              _boton(context, 'C', _limpiar, operador: true),
              _boton(context, '⌫', _borrar, operador: true),
              _boton(context, '.', _punto, operador: true),
              _boton(context, '/', () => _operador('/'), operador: true),
            ]),
          ),
          const SizedBox(height: 1),
          Expanded(
            child: _fila([
              _boton(context, '7', () => _digito('7')),
              _boton(context, '8', () => _digito('8')),
              _boton(context, '9', () => _digito('9')),
              _boton(context, 'x', () => _operador('*'), operador: true),
            ]),
          ),
          const SizedBox(height: 1),
          Expanded(
            child: _fila([
              _boton(context, '4', () => _digito('4')),
              _boton(context, '5', () => _digito('5')),
              _boton(context, '6', () => _digito('6')),
              _boton(context, '−', () => _operador('-'), operador: true),
            ]),
          ),
          const SizedBox(height: 1),
          Expanded(
            child: _fila([
              _boton(context, '1', () => _digito('1')),
              _boton(context, '2', () => _digito('2')),
              _boton(context, '3', () => _digito('3')),
              _boton(context, '+', () => _operador('+'), operador: true),
            ]),
          ),
          const SizedBox(height: 1),
          Expanded(
            child: _fila([
              _boton(context, '0', () => _digito('0'), flex: 2),
              _boton(context, '=', _igual, flex: 2, igual: true),
            ]),
          ),
        ],
      ),
    );
  }

  Widget _fila(List<Widget> botones) {
    final hijos = <Widget>[];
    for (var i = 0; i < botones.length; i++) {
      if (i > 0) hijos.add(const SizedBox(width: 1));
      hijos.add(botones[i]);
    }
    return Row(children: hijos);
  }

  Widget _boton(
    BuildContext context,
    String texto,
    VoidCallback alTocar, {
    int flex = 1,
    bool operador = false,
    bool igual = false,
  }) {
    final c = AppColors.of(context);
    return Expanded(
      flex: flex,
      child: Material(
        color: _panel,
        child: InkWell(
          onTap: _ocupado ? null : alTocar,
          highlightColor: _panelHover,
          splashColor: Colors.transparent,
          child: Center(
            child: Text(
              texto,
              style: TextStyle(
                fontSize: 42,
                fontWeight: igual ? FontWeight.w600 : FontWeight.normal,
                color: operador ? c.labelTenue : _text,
              ),
            ),
          ),
        ),
      ),
    );
  }
}
