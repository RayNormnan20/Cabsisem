import 'package:flutter/material.dart';

import '../core/network/api_exception.dart';
import '../state/app_scope.dart';
import 'ajustes_screen.dart';

/// Inicio de sesion con el mismo diseno de "calculadora" que usa la web.
///
/// Paso 1: se escribe el celular (o correo). Se pueden usar los operadores
/// + - * / para ocultar el numero ante quien mire la pantalla.
/// Paso 2: se escribe la clave (se muestra como asteriscos).
/// La tecla "=" valida el paso actual: en el paso 1 comprueba que el usuario
/// exista y avanza; en el paso 2 intenta iniciar sesion.
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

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
  static const _muted = Color(0xFF94A3B8);
  static const _rojo = Color(0xFFFF7385);

  int _paso = 1; // 1: celular, 2: clave
  String _valor = ''; // lo que se escribe en el paso 1
  String _clave = ''; // lo que se escribe en el paso 2
  String _login = ''; // celular/correo confirmado en el paso 1
  String _etiqueta = ''; // "Clave" cuando se viene del paso 1
  String _error = '';
  bool _ocupado = false;

  // ---------------------------------------------------------------------------
  // Teclas
  // ---------------------------------------------------------------------------

  void _digito(String d) {
    setState(() {
      if (_paso == 1) {
        _valor += d;
      } else {
        _clave += d;
        _etiqueta = '';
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
        _etiqueta = '';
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
        _etiqueta = '';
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
        setState(() {
          _error = e.message;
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
    try {
      await estado.login(login: _login, password: _clave);
      // Si entra, la app cambia de pantalla sola.
    } on ApiException catch (e) {
      if (!mounted) return;
      setState(() {
        _error = e.errores['password']?.first ??
            e.errores['login']?.first ??
            e.message;
        _clave = '';
        _ocupado = false;
      });
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'No se pudo iniciar sesión. Revisa la URL del servidor.';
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
    final estado = AppScope.of(context);

    return Scaffold(
      backgroundColor: _bg,
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 32),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 360),
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  Container(
                    decoration: BoxDecoration(
                      color: _panel,
                      borderRadius: BorderRadius.circular(12),
                      boxShadow: const [
                        BoxShadow(
                          color: Color(0x59000000),
                          blurRadius: 36,
                          offset: Offset(0, 16),
                        ),
                      ],
                    ),
                    clipBehavior: Clip.antiAlias,
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [_pantalla(), _teclado()],
                    ),
                  ),
                  Align(
                    alignment: Alignment.centerRight,
                    child: IconButton(
                      tooltip: 'Servidor: ${estado.baseUrl}',
                      onPressed: () => Navigator.of(context).push(
                        MaterialPageRoute(builder: (_) => const AjustesScreen()),
                      ),
                      icon: const Icon(Icons.settings, size: 18, color: Color(0x59E5EEF5)),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _pantalla() {
    final mostrar = _paso == 1
        ? (_valor.isEmpty ? '\u00A0' : _valor.replaceAll('*', 'x'))
        : (_clave.isEmpty ? '\u00A0' : '*' * _clave.length);

    return Container(
      constraints: const BoxConstraints(minHeight: 140),
      padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 32),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            _etiqueta,
            style: TextStyle(
              fontSize: _etiqueta.isEmpty ? 13 : 22,
              fontWeight: _etiqueta.isEmpty ? FontWeight.normal : FontWeight.w600,
              color: _etiqueta.isEmpty ? _muted : _text,
            ),
          ),
          const SizedBox(height: 10),
          Text(
            mostrar,
            textAlign: TextAlign.right,
            style: const TextStyle(fontSize: 28, color: _text),
          ),
          const SizedBox(height: 10),
          Text(_error, style: const TextStyle(fontSize: 12, color: _rojo)),
        ],
      ),
    );
  }

  Widget _teclado() {
    return ColoredBox(
      color: _gridBg,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          _fila([
            _boton('C', _limpiar, operador: true),
            _boton('⌫', _borrar, operador: true),
            _boton('.', _punto, operador: true),
            _boton('/', () => _operador('/'), operador: true),
          ]),
          const SizedBox(height: 1),
          _fila([
            _boton('7', () => _digito('7')),
            _boton('8', () => _digito('8')),
            _boton('9', () => _digito('9')),
            _boton('x', () => _operador('*'), operador: true),
          ]),
          const SizedBox(height: 1),
          _fila([
            _boton('4', () => _digito('4')),
            _boton('5', () => _digito('5')),
            _boton('6', () => _digito('6')),
            _boton('−', () => _operador('-'), operador: true),
          ]),
          const SizedBox(height: 1),
          _fila([
            _boton('1', () => _digito('1')),
            _boton('2', () => _digito('2')),
            _boton('3', () => _digito('3')),
            _boton('+', () => _operador('+'), operador: true),
          ]),
          const SizedBox(height: 1),
          _fila([
            _boton('0', () => _digito('0'), flex: 2),
            _boton('=', _igual, flex: 2, igual: true),
          ]),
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
    return SizedBox(height: 62, child: Row(children: hijos));
  }

  Widget _boton(
    String texto,
    VoidCallback alTocar, {
    int flex = 1,
    bool operador = false,
    bool igual = false,
  }) {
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
                fontSize: igual ? 28 : 20,
                fontWeight: igual ? FontWeight.w600 : FontWeight.normal,
                color: operador ? _muted : _text,
              ),
            ),
          ),
        ),
      ),
    );
  }
}
