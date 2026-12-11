import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/services/foto_service.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../repositories/abono_repository.dart';
import '../state/app_scope.dart';
import 'abonos_screen.dart';

/// Colores tomados del CSS de la vista responsive del web
/// (`create-abonos-responsive.blade.php`).
const Color _azul = Color(0xFF0EA5E9);
const Color _azulTexto = Color(0xFF0369A1);
const Color _shellFondo = Color(0xFFF3F4F6);
const Color _labelColor = Color(0xFF64748B);
const Color _valorColor = Color(0xFF0F172A);
const Color _danger = Color(0xFFEF4444);
const Color _bordeSuave = Color(0xFFCBD5E1);
const Color _verde = Color(0xFF22C55E);
const Color _morado = Color(0xFFA855F7);

/// Formulario para crear o editar un abono.
///
/// Es un port fiel de la vista responsive movil del web
/// (`create-abonos-responsive.blade.php`): layout tipo "telefono" con la
/// tarjeta resumen del credito, la tarjeta de pago (direccion, selector de
/// metodo como hoja/overlay con boton "Cerrar", monto con −/+ y botones
/// Historial / PAGAR), los switches, el comprobante y los comentarios.
///
/// El abono se guarda en el telefono al instante (funciona sin senal) y la
/// sincronizacion se ocupa despues de subirlo al servidor.
class AbonoFormScreen extends StatefulWidget {
  const AbonoFormScreen({super.key, required this.credito, this.abono});

  final Credito credito;

  /// Si viene, la pantalla trabaja en modo edicion.
  final Abono? abono;

  @override
  State<AbonoFormScreen> createState() => _AbonoFormScreenState();
}

class _AbonoFormScreenState extends State<AbonoFormScreen> {
  /// Mismas opciones que `getMobileTipoConceptoOptions()` del web.
  static const List<String> _opcionesMetodo = [
    'Yape',
    'Efectivo',
    'Abono completar p.',
    'Abono sin firma Chis',
    'Abono no Registrado',
    'Otros egresos',
    'Otros ingresos',
    'Abono sobrante cob',
    'Abono faltante cob',
    'Sueldo cobrador',
    'Efectivo CLi. No Regis.',
    'Entrega caja COBRADOR',
    'Abono de Descuento',
    'Entrega E.',
  ];

  /// Tipos que muestran el comprobante (`shouldShowMobileComprobante`).
  static const List<String> _tiposConComprobante = [
    'Yape',
    'Efectivo',
    'Abono no Registrado',
  ];

  late final TextEditingController _monto;
  late final TextEditingController _referencia;

  /// Las observaciones no se exponen en la vista movil pero se conservan al
  /// editar para no perder el dato.
  late String? _observaciones;

  late String _tipoConcepto;
  late bool _devolucion;
  String? _fotoPath;

  Cliente? _cliente;
  List<Abono> _abonos = const [];
  bool _resumenListo = false;
  bool _resumenExpandido = false;

  bool _primero = true;
  bool _guardando = false;
  String? _error;

  bool get _esEdicion => widget.abono != null;

  @override
  void initState() {
    super.initState();
    final original = widget.abono;
    final concepto = original?.primerConcepto;

    _monto = TextEditingController(
      text: original == null ? '' : Moneda.plano(original.montoAbono),
    );
    _referencia = TextEditingController(text: concepto?.referencia ?? '');
    _observaciones = original?.observaciones;
    _devolucion = original?.esDevolucion ?? false;
    _fotoPath = concepto?.fotoLocalPath;
    _tipoConcepto = concepto?.tipoConcepto ?? 'Efectivo';
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_primero) return;
    _primero = false;
    _cargarResumen();
  }

  @override
  void dispose() {
    _monto.dispose();
    _referencia.dispose();
    super.dispose();
  }

  Future<void> _cargarResumen() async {
    final estado = AppScope.of(context);
    final cliente = await estado.clientePorId(widget.credito.idCliente);
    final abonos = await estado.abonos(idCredito: widget.credito.idCredito);
    if (!mounted) return;
    setState(() {
      _cliente = cliente;
      _abonos = abonos;
      _resumenListo = true;
    });
  }

  // ---------------------------------------------------------------------------
  // Datos derivados para la tarjeta resumen
  // ---------------------------------------------------------------------------

  String get _nombreCliente =>
      _cliente?.nombreCompleto ?? widget.credito.clienteNombre ?? '---';

  double get _saldoDisponible {
    final original = widget.abono;
    final base = widget.credito.saldoActual;
    if (original != null && !original.esDevolucion) return base + original.montoAbono;
    return base;
  }

  double get _cuota => widget.credito.esAdicional
      ? widget.credito.porcentajeInteres
      : widget.credito.valorCuota;

  /// `getMobileAbonoStep()` del web: max(0.01, valor_cuota ?? monto).
  double get _paso {
    final cuota = widget.credito.valorCuota;
    if (cuota > 0) return cuota;
    final actual = double.tryParse(_monto.text.replaceAll(',', '.')) ?? 0;
    return actual > 0 ? actual : 1;
  }

  int get _pagadas =>
      _abonos.where((a) => !a.esDevolucion).length;

  int get _pendientes {
    final cuotas = widget.credito.numeroCuotas ?? 0;
    final restante = cuotas - _pagadas;
    return restante < 0 ? 0 : restante;
  }

  double get _sumaAbonos => _abonos
      .where((a) => !a.esDevolucion)
      .fold<double>(0, (suma, a) => suma + a.montoAbono);

  double get _totalAbonado => _abonos.fold<double>(
        0,
        (suma, a) => suma + (a.esDevolucion ? -1 : 1) * a.montoAbono,
      );

  int get _diasTranscurridos {
    final fecha = Fechas.parsear(widget.credito.fechaCredito);
    if (fecha == null) return 0;
    final hoy = DateTime.now();
    final dias = DateTime(hoy.year, hoy.month, hoy.day)
        .difference(DateTime(fecha.year, fecha.month, fecha.day))
        .inDays;
    return dias < 0 ? 0 : dias;
  }

  int get _diasVencidos => widget.credito.diasVencidos;

  int get _atrasadas {
    final proximo = Fechas.parsear(widget.credito.fechaProximoPago);
    if (proximo == null) return 0;
    final hoy = DateTime.now();
    if (!DateTime(proximo.year, proximo.month, proximo.day)
        .isBefore(DateTime(hoy.year, hoy.month, hoy.day))) {
      return 0;
    }
    final dias = DateTime(hoy.year, hoy.month, hoy.day)
        .difference(DateTime(proximo.year, proximo.month, proximo.day))
        .inDays;
    return dias.clamp(0, _pendientes);
  }

  DateTime? get _ultimoPago {
    DateTime? ultimo;
    for (final abono in _abonos) {
      final fecha = abono.fechaPago;
      if (fecha == null) continue;
      if (ultimo == null || fecha.isAfter(ultimo)) ultimo = fecha;
    }
    return ultimo;
  }

  String _dinero(num valor) => Moneda.formatear(valor);

  String _porcentaje(double valor) {
    var texto = valor.toStringAsFixed(2);
    texto = texto.replaceAll(RegExp(r'0+$'), '').replaceAll(RegExp(r'\.$'), '');
    if (texto.isEmpty) texto = '0';
    return '$texto%';
  }

  // ---------------------------------------------------------------------------
  // Acciones
  // ---------------------------------------------------------------------------

  void _cambiarMonto(double delta) {
    final actual = double.tryParse(_monto.text.replaceAll(',', '.')) ?? 0;
    final siguiente = actual + delta;
    final valor = siguiente < 0 ? 0.0 : siguiente;
    _monto.text = Moneda.plano(valor);
  }

  Future<void> _elegirFoto({required bool camara}) async {
    final ruta = await FotoService.capturar(camara: camara);
    if (ruta != null && mounted) {
      setState(() => _fotoPath = ruta);
    }
  }

  Future<void> _mostrarOpcionesFoto() async {
    final camara = await showModalBottomSheet<bool>(
      context: context,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Camara'),
              onTap: () => Navigator.pop(context, true),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: const Text('Galeria'),
              onTap: () => Navigator.pop(context, false),
            ),
          ],
        ),
      ),
    );
    if (camara == null) return;
    await _elegirFoto(camara: camara);
  }

  /// Abre la hoja de metodos de pago (identica al overlay del web:
  /// cabecera "Metodos de pago" + boton "Cerrar" y la lista de opciones).
  Future<void> _elegirMetodo() async {
    final elegido = await showGeneralDialog<String>(
      context: context,
      barrierDismissible: true,
      barrierLabel: 'Cerrar',
      barrierColor: const Color(0x73020617),
      transitionDuration: const Duration(milliseconds: 160),
      pageBuilder: (_, __, ___) => const SizedBox.shrink(),
      transitionBuilder: (context, animacion, _, __) {
        return SafeArea(
          child: Align(
            alignment: Alignment.bottomCenter,
            child: FadeTransition(
              opacity: animacion,
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 560),
                  child: _MetodoSheet(
                    opciones: _opcionesMetodo,
                    actual: _tipoConcepto,
                    onSeleccionar: (valor) => Navigator.pop(context, valor),
                    onCerrar: () => Navigator.pop(context),
                  ),
                ),
              ),
            ),
          ),
        );
      },
    );
    if (elegido != null && mounted) {
      setState(() => _tipoConcepto = elegido);
    }
  }

  Future<void> _abrirHistorial() async {
    await Navigator.of(context).push(
      MaterialPageRoute(builder: (_) => AbonosScreen(credito: widget.credito)),
    );
    if (mounted) await _cargarResumen();
  }

  Future<void> _guardar() async {
    final monto = double.tryParse(_monto.text.replaceAll(',', '.')) ?? 0;
    if (monto <= 0) {
      setState(() => _error = 'Ingresa un monto valido.');
      return;
    }
    if (!_devolucion && monto > _saldoDisponible + 0.001) {
      setState(() => _error =
          'El abono (${Moneda.plano(monto)}) supera el saldo disponible (${Moneda.plano(_saldoDisponible)}).');
      return;
    }

    setState(() {
      _guardando = true;
      _error = null;
    });

    final estado = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final datos = DatosAbono(
      idCredito: widget.credito.idCredito,
      idCliente: widget.credito.idCliente,
      idRuta: widget.credito.idRuta,
      monto: monto,
      fechaPago: widget.abono?.fechaPago ?? DateTime.now(),
      tipoConcepto: _tipoConcepto,
      referencia: _referencia.text.trim().isEmpty ? null : _referencia.text.trim(),
      fotoLocalPath: _fotoPath,
      observaciones: _observaciones,
      esDevolucion: _devolucion,
      clienteNombre: widget.credito.clienteNombre,
    );

    try {
      final original = widget.abono;
      if (original == null) {
        await estado.crearAbono(datos, saldoActual: widget.credito.saldoActual);
      } else {
        await estado.actualizarAbono(original, datos);
      }
      if (!mounted) return;
      Navigator.of(context).pop();
      messenger.showSnackBar(
        SnackBar(content: Text(_esEdicion ? 'Abono actualizado.' : 'Abono registrado.')),
      );
    } catch (_) {
      if (!mounted) return;
      setState(() {
        _error = 'No se pudo guardar el abono.';
        _guardando = false;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_esEdicion ? 'Editar Abono' : 'Crear Abono'),
      ),
      backgroundColor: _shellFondo,
      body: ListView(
        padding: const EdgeInsets.fromLTRB(8, 8, 8, 32),
        children: [
          if (_error != null) _avisoError(),
          _tarjetaResumen(),
          _tarjetaPago(),
          _tarjetaComentarios(),
        ],
      ),
    );
  }

  Widget _avisoError() {
    return Container(
      margin: const EdgeInsets.only(bottom: 8),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: const Color(0xFFFDECEA),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Row(
        children: [
          const Icon(Icons.error_outline, color: Color(0xFFC62828), size: 20),
          const SizedBox(width: 8),
          Expanded(
            child: Text(_error!, style: const TextStyle(color: Color(0xFFC62828))),
          ),
        ],
      ),
    );
  }

  Widget _tarjeta({required Widget hijo, Color? bordeIzquierdo}) {
    return Container(
      margin: const EdgeInsets.symmetric(vertical: 5),
      padding: EdgeInsets.fromLTRB(bordeIzquierdo == null ? 14 : 14, 12, 14, 12),
      decoration: BoxDecoration(
        color: Colors.white,
        borderRadius: BorderRadius.circular(14),
        border: bordeIzquierdo == null
            ? null
            : Border(left: BorderSide(color: bordeIzquierdo, width: 6)),
        boxShadow: const [
          BoxShadow(
            color: Color(0x141F2937),
            offset: Offset(0, 3),
            blurRadius: 10,
          ),
        ],
      ),
      child: hijo,
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta resumen del credito
  // ---------------------------------------------------------------------------

  Widget _tarjetaResumen() {
    final dias = _diasVencidos;
    final colorNombre = dias <= 0
        ? const Color(0xFF059669)
        : (dias <= 5 ? const Color(0xFFEA580C) : const Color(0xFFDC2626));

    return _tarjeta(
      hijo: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          InkWell(
            onTap: () => setState(() => _resumenExpandido = !_resumenExpandido),
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 2),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      _resumenListo ? _nombreCliente : 'Cargando...',
                      style: TextStyle(
                        color: colorNombre,
                        fontSize: 18,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  const Icon(
                    Icons.keyboard_arrow_down,
                    color: _azul,
                    size: 22,
                  ),
                ],
              ),
            ),
          ),
          const SizedBox(height: 2),
          if (_resumenExpandido) ...[
            _filaResumen('Dias de Plazo (Term)', '---'),
            _filaResumen('Documento', _cliente?.numeroDocumento ?? '---'),
            _filaResumen(
              'Fecha Vencimiento',
              Fechas.fecha(widget.credito.fechaVencimiento),
              danger: widget.credito.vencido,
            ),
            _filaResumen(
              'Ultimo Pago',
              _ultimoPago == null ? '---' : Fechas.fechaDe(_ultimoPago),
            ),
            _filaResumen('Total abonado', _dinero(_totalAbonado)),
            _filaResumen('Cuota', _dinero(_cuota)),
            _filaResumen('Pagadas', '$_pagadas'),
            _filaResumen('Pendientes', '$_pendientes'),
            _filaResumen('Atrasadas', '$_atrasadas'),
          ],
          _filaResumen('Dias Transcurridos', '$_diasTranscurridos'),
          _filaResumen(
            'Dias vencidos',
            '$_diasVencidos',
            danger: _diasVencidos > 0,
          ),
          _filaResumen('Capital', _dinero(widget.credito.valorCredito)),
          _filaResumen('Abonos', _dinero(_sumaAbonos)),
          _filaResumen('Saldo', _dinero(widget.credito.saldoActual)),
          _filaResumen('Interes %', _porcentaje(widget.credito.porcentajeInteres)),
          _filaResumen('Tipo', '---'),
          _filaResumen('Usuario', '---'),
          _filaResumen('Fecha', Fechas.fecha(widget.credito.fechaCredito)),
          _filaResumen('Entrega', '---'),
        ],
      ),
    );
  }

  Widget _filaResumen(
    String etiqueta,
    String valor, {
    bool danger = false,
  }) {
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 4),
      decoration: const BoxDecoration(
        border: Border(bottom: BorderSide(color: Color(0xFFF1F5F9))),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Text(
              etiqueta,
              style: const TextStyle(
                color: _labelColor,
                fontSize: 14,
                fontWeight: FontWeight.w900,
              ),
            ),
          ),
          const SizedBox(width: 8),
          Text(
            valor,
            textAlign: TextAlign.right,
            style: TextStyle(
              color: danger ? _danger : _valorColor,
              fontSize: 18,
              fontWeight: FontWeight.w900,
            ),
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de pago
  // ---------------------------------------------------------------------------

  Widget _tarjetaPago() {
    final ancho = MediaQuery.of(context).size.width;
    final tamanoMonto = ancho <= 430 ? 44.0 : 72.0;

    return _tarjeta(
      bordeIzquierdo: _azul,
      hijo: Column(
        children: [
          // Direccion
          Text(
            _cliente?.direccion?.trim().isNotEmpty == true
                ? _cliente!.direccion!.trim()
                : '---',
            textAlign: TextAlign.center,
            style: const TextStyle(
              color: _azulTexto,
              fontSize: 18,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 8),
          _botonMetodo(),
          const SizedBox(height: 18),
          // Monto con − / +
          Row(
            children: [
              _circuloMonto('-', () => _cambiarMonto(-_paso)),
              const SizedBox(width: 8),
              Expanded(
                child: Container(
                  decoration: const BoxDecoration(
                    border: Border(bottom: BorderSide(color: Color(0xFFE2E8F0), width: 3)),
                  ),
                  child: TextField(
                    controller: _monto,
                    textAlign: TextAlign.center,
                    keyboardType: const TextInputType.numberWithOptions(decimal: true),
                    inputFormatters: [
                      FilteringTextInputFormatter.allow(RegExp(r'[0-9.]')),
                    ],
                    style: TextStyle(
                      color: _azul,
                      fontSize: tamanoMonto,
                      fontWeight: FontWeight.w900,
                    ),
                    decoration: const InputDecoration(
                      isDense: true,
                      border: InputBorder.none,
                      contentPadding: EdgeInsets.zero,
                      hintText: '0.00',
                      hintStyle: TextStyle(color: Color(0xFFCBD5E1)),
                    ),
                  ),
                ),
              ),
              const SizedBox(width: 8),
              _circuloMonto('+', () => _cambiarMonto(_paso)),
            ],
          ),
          const SizedBox(height: 18),
          // Acciones: Historial | PAGAR
          Row(
            children: [
              _botonHistorial(),
              const SizedBox(width: 8),
              Expanded(child: _botonPagar()),
            ],
          ),
          const SizedBox(height: 12),
          _switchDevolucion(),
          if (_tiposConComprobante.contains(_tipoConcepto)) ...[
            const SizedBox(height: 12),
            _seccionComprobante(),
          ],
        ],
      ),
    );
  }

  Widget _botonMetodo() {
    final texto = _tipoConcepto;
    final minuscula = texto.toLowerCase();
    Color fondo = const Color(0xFFF1F5F9);
    Color colorTexto = const Color(0xFF475569);
    if (minuscula.contains('efectivo')) {
      fondo = _verde;
      colorTexto = Colors.white;
    } else if (minuscula.contains('yape')) {
      fondo = _morado;
      colorTexto = Colors.white;
    } else {
      fondo = _azul;
      colorTexto = Colors.white;
    }

    return Material(
      color: fondo,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: _elegirMetodo,
        child: Padding(
          padding: const EdgeInsets.symmetric(horizontal: 24, vertical: 8),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                texto.toUpperCase(),
                style: TextStyle(
                  color: colorTexto,
                  fontSize: 16,
                  fontWeight: FontWeight.w900,
                  letterSpacing: 1.4,
                ),
              ),
              const SizedBox(width: 10),
              Icon(Icons.keyboard_arrow_down, color: colorTexto, size: 18),
            ],
          ),
        ),
      ),
    );
  }

  Widget _circuloMonto(String signo, VoidCallback onTap) {
    return Material(
      color: _azul,
      borderRadius: BorderRadius.circular(12),
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: onTap,
        child: SizedBox(
          width: 44,
          height: 44,
          child: Center(
            child: Text(
              signo,
              style: const TextStyle(
                color: Colors.white,
                fontSize: 24,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ),
      ),
    );
  }

  Widget _botonHistorial() {
    return Material(
      borderRadius: BorderRadius.circular(6),
      child: InkWell(
        borderRadius: BorderRadius.circular(6),
        onTap: _abrirHistorial,
        child: Container(
          width: 52,
          height: 44,
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [Color(0xFFF8FAFC), Color(0xFFEEF2F7)],
            ),
            border: Border.all(color: const Color(0xFFD6DDE8)),
            borderRadius: BorderRadius.circular(6),
          ),
          child: const Icon(Icons.menu, size: 18, color: Color(0xFF1D9BF0)),
        ),
      ),
    );
  }

  Widget _botonPagar() {
    return Material(
      borderRadius: BorderRadius.circular(4),
      child: InkWell(
        borderRadius: BorderRadius.circular(4),
        onTap: _guardando ? null : _guardar,
        child: Container(
          height: 44,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            gradient: const LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [Color(0xFF1DA1F2), Color(0xFF1696E8)],
            ),
            border: Border.all(color: const Color(0xFF1489D4)),
            borderRadius: BorderRadius.circular(4),
          ),
          child: _guardando
              ? const SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                )
              : Text(
                  _esEdicion ? 'GUARDAR' : 'PAGAR',
                  style: const TextStyle(
                    color: Colors.white,
                    fontSize: 13,
                    fontWeight: FontWeight.w700,
                    letterSpacing: 3,
                  ),
                ),
        ),
      ),
    );
  }

  Widget _switchDevolucion() {
    final activo = _devolucion;
    return SizedBox(
      width: double.infinity,
      child: Material(
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () => setState(() => _devolucion = !_devolucion),
          child: Container(
            height: 46,
            padding: const EdgeInsets.symmetric(horizontal: 13),
            decoration: BoxDecoration(
              color: activo ? null : Colors.white,
              gradient: activo
                  ? const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [Color(0xFFECFDF5), Color(0xFFDCFCE7)],
                    )
                  : null,
              border: Border.all(color: activo ? _verde : _bordeSuave),
              borderRadius: BorderRadius.circular(12),
              boxShadow: const [
                BoxShadow(
                  color: Color(0x0F0F172A),
                  offset: Offset(0, 2),
                  blurRadius: 8,
                ),
              ],
            ),
            child: Row(
              mainAxisAlignment: MainAxisAlignment.spaceBetween,
              children: [
                Text(
                  'Devolucion',
                  style: TextStyle(
                    color: activo ? const Color(0xFF166534) : const Color(0xFF0F172A),
                    fontSize: 15,
                    fontWeight: FontWeight.w700,
                  ),
                ),
                Container(
                  width: 22,
                  height: 22,
                  decoration: BoxDecoration(
                    color: activo ? _verde : const Color(0xFFF8FAFC),
                    border: Border.all(color: activo ? _verde : const Color(0xFFCBD5E1), width: 1.5),
                    shape: BoxShape.circle,
                  ),
                  child: activo
                      ? const Icon(Icons.check, size: 14, color: Colors.white)
                      : null,
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _seccionComprobante() {
    final path = _fotoPath ?? widget.abono?.primerConcepto?.fotoLocalPath;
    final url = widget.abono?.primerConcepto?.fotoUrl;
    final tiene = (path != null && File(path).existsSync()) || url != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        const Text(
          'Comprobante',
          style: TextStyle(
            color: Color(0xFF374151),
            fontSize: 14,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 5),
        if (!tiene)
          InkWell(
            onTap: _mostrarOpcionesFoto,
            borderRadius: BorderRadius.circular(14),
            child: Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                gradient: const LinearGradient(
                  begin: Alignment.topCenter,
                  end: Alignment.bottomCenter,
                  colors: [Color(0xFFF8FBFF), Color(0xFFEEF6FF)],
                ),
                border: Border.all(color: const Color(0xFF60A5FA)),
                borderRadius: BorderRadius.circular(14),
              ),
              child: Container(
                height: 52,
                decoration: BoxDecoration(
                  color: Colors.white,
                  border: Border.all(color: const Color(0xFFBFDBFE)),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Container(
                      width: 30,
                      height: 30,
                      decoration: const BoxDecoration(
                        color: Color(0xFFDBEAFE),
                        shape: BoxShape.circle,
                      ),
                      child: const Icon(Icons.image_outlined, size: 16, color: Color(0xFF2563EB)),
                    ),
                    const SizedBox(width: 10),
                    const Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Seleccionar imagen',
                          style: TextStyle(
                            color: Color(0xFF1D4ED8),
                            fontSize: 14,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        Text(
                          'PNG o JPG',
                          style: TextStyle(color: _labelColor, fontSize: 12),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          )
        else
          Stack(
            children: [
              ClipRRect(
                borderRadius: BorderRadius.circular(12),
                child: SizedBox(
                  width: double.infinity,
                  height: 180,
                  child: (path != null && File(path).existsSync())
                      ? Image.file(File(path), fit: BoxFit.cover)
                      : Image.network(
                          url!,
                          fit: BoxFit.cover,
                          errorBuilder: (_, __, ___) => const Center(
                            child: Text('Comprobante registrado en el servidor'),
                          ),
                        ),
                ),
              ),
              Positioned(
                top: 8,
                right: 8,
                child: InkWell(
                  onTap: () => setState(() => _fotoPath = null),
                  child: Container(
                    width: 28,
                    height: 28,
                    decoration: const BoxDecoration(
                      color: Color(0xD10F172A),
                      shape: BoxShape.circle,
                    ),
                    child: const Icon(Icons.close, size: 16, color: Colors.white),
                  ),
                ),
              ),
            ],
          ),
      ],
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjeta de comentarios
  // ---------------------------------------------------------------------------

  Widget _tarjetaComentarios() {
    return _tarjeta(
      hijo: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text(
            'Comentarios',
            style: TextStyle(
              color: Color(0xFF6B7280),
              fontSize: 13,
              fontWeight: FontWeight.w700,
            ),
          ),
          const SizedBox(height: 4),
          TextField(
            controller: _referencia,
            maxLines: 4,
            decoration: InputDecoration(
              hintText: 'Escribe un comentario u observacion',
              filled: true,
              fillColor: Colors.white,
              contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(10),
                borderSide: const BorderSide(color: Color(0xFFD1D5DB)),
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(10),
                borderSide: const BorderSide(color: Color(0xFFD1D5DB)),
              ),
            ),
          ),
        ],
      ),
    );
  }
}

/// Hoja/overlay de seleccion de metodo de pago (identica al
/// `.abono-phone-method-sheet` del web).
class _MetodoSheet extends StatelessWidget {
  const _MetodoSheet({
    required this.opciones,
    required this.actual,
    required this.onSeleccionar,
    required this.onCerrar,
  });

  final List<String> opciones;
  final String actual;
  final ValueChanged<String> onSeleccionar;
  final VoidCallback onCerrar;

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Colors.white,
      borderRadius: BorderRadius.circular(18),
      clipBehavior: Clip.antiAlias,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: const BoxDecoration(
              color: Color(0xFFF8FAFC),
              border: Border(bottom: BorderSide(color: Color(0xFFEEF2F7))),
            ),
            child: Row(
              children: [
                const Expanded(
                  child: Text(
                    'METODOS DE PAGO',
                    style: TextStyle(
                      color: _labelColor,
                      fontSize: 11,
                      fontWeight: FontWeight.w900,
                      letterSpacing: 1.8,
                    ),
                  ),
                ),
                OutlinedButton(
                  onPressed: onCerrar,
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Colors.black87,
                    side: const BorderSide(color: _bordeSuave),
                    shape: RoundedRectangleBorder(
                      borderRadius: BorderRadius.circular(10),
                    ),
                    minimumSize: const Size(0, 34),
                    padding: const EdgeInsets.symmetric(horizontal: 10),
                  ),
                  child: const Text(
                    'Cerrar',
                    style: TextStyle(fontSize: 11, fontWeight: FontWeight.w800),
                  ),
                ),
              ],
            ),
          ),
          Flexible(
            child: ListView(
              shrinkWrap: true,
              padding: const EdgeInsets.all(8),
              children: [
                for (final opcion in opciones)
                  _item(opcion == actual, opcion),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _item(bool activo, String valor) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 2),
      child: Material(
        color: activo ? const Color(0xFFE0F2FE) : Colors.white,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () => onSeleccionar(valor),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
            decoration: BoxDecoration(
              border: Border.all(color: activo ? _azul : Colors.transparent),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text(
              valor.toUpperCase(),
              style: TextStyle(
                color: activo ? _azulTexto : _valorColor,
                fontSize: 12,
                fontWeight: FontWeight.w900,
                letterSpacing: 1.4,
              ),
            ),
          ),
        ),
      ),
    );
  }
}
