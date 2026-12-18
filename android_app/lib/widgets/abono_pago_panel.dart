import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/services/foto_service.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/catalogo.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../repositories/abono_repository.dart';
import '../state/app_scope.dart';
import 'comprobante_flujo.dart';

/// Colores tomados del CSS de la vista responsive del web
/// (`create-abonos-responsive.blade.php`).
const Color _azul = Color(0xFF0EA5E9);
const Color _danger = Color(0xFFEF4444);
const Color _verde = Color(0xFF22C55E);
const Color _morado = Color(0xFFA855F7);

/// Panel de pago de un abono.
///
/// Es un port fiel de la vista responsive movil del web
/// (`create-abonos-responsive.blade.php`): la tarjeta resumen del credito, la
/// tarjeta de pago (direccion, selector de metodo, monto con −/+, botones
/// Historial / PAGAR, switches y comprobante) y los comentarios.
///
/// Se reutiliza tanto en la pantalla de crear/editar abono como dentro de la
/// pagina "Abonos", por eso el guardado y el historial se avisan por callbacks.
class PanelPagoAbono extends StatefulWidget {
  const PanelPagoAbono({
    super.key,
    required this.credito,
    this.abono,
    this.onGuardado,
    this.onVerHistorial,
    this.onVerCreditos,
    this.onConceptoRegistrado,
  });

  final Credito credito;

  /// Si viene, el panel trabaja en modo edicion.
  final Abono? abono;

  /// Se llama tras guardar con exito (crear o editar).
  final VoidCallback? onGuardado;

  /// Se llama al pulsar "Historial".
  final Future<void> Function()? onVerHistorial;

  /// Se llama al pulsar el boton "Créditos" (tercer boton de la fila).
  final VoidCallback? onVerCreditos;

  /// Se llama tras registrar un concepto de caja (uno "sin cliente": Otros
  /// egresos, Sueldo cobrador, Entrega E., ...). En el web ese caso lleva al
  /// listado de "Conceptos de Abonos"; aqui se avisa al contenedor para que
  /// navegue a esa pantalla. Si no se indica, se usa [onGuardado].
  final VoidCallback? onConceptoRegistrado;

  @override
  State<PanelPagoAbono> createState() => _PanelPagoAbonoState();
}

class _PanelPagoAbonoState extends State<PanelPagoAbono> {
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

  /// Tipos que exigen un cliente seleccionado (`getMobileTiposRequiereCliente()`
  /// del web). Sin cliente se muestran deshabilitados; desde "Otros egresos"
  /// hacia abajo, en cambio, quedan siempre disponibles porque son conceptos
  /// de caja (no de un credito).
  static const List<String> _tiposRequiereCliente = [
    'Yape',
    'Efectivo',
    'Abono completar p.',
    'Abono sin firma Chis',
    'Abono no Registrado',
  ];

  /// Conceptos de caja (`getMobileConceptoAbonoTipos()` del web): se registran
  /// SIN cliente ni credito, como un `ConceptoAbono` suelto.
  static const List<String> _tiposConceptoCaja = [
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

  late final TextEditingController _monto;
  late final TextEditingController _referencia;

  /// Las observaciones no se exponen en la vista movil pero se conservan al
  /// editar para no perder el dato.
  late String? _observaciones;

  late String _tipoConcepto;
  late bool _devolucion;
  String? _fotoPath;

  /// Opciones del web replicadas en el movil.
  bool _segundoRecorrido = false;
  bool _usarSegundaFecha = false;
  DateTime? _segundaFecha;
  bool _soloCompletados = false;
  int? _idYapeCliente;

  Cliente? _cliente;
  List<Abono> _abonos = const [];
  bool _resumenExpandido = false;

  bool _primero = true;
  bool _guardando = false;
  String? _error;

  /// El aviso naranja de "sin creditos activos" se puede cerrar como en el web.
  bool _avisoCreditosCerrado = false;

  bool get _esEdicion => widget.abono != null;

  /// El panel tambien se muestra sin cliente elegido (igual que la web): en ese
  /// caso se usa un credito "vacio" (id 0) y todo queda con valores en blanco.
  bool get _sinCliente => widget.credito.idCliente == 0;

  /// Hay cliente elegido pero NO tiene credito activo (por eso sale en rojo en
  /// el selector). Se avisa con la franja naranja, igual que el web.
  bool get _sinCredito => widget.credito.idCliente > 0 && widget.credito.idCredito == 0;

  /// El tipo elegido es un concepto de caja: se registra como `ConceptoAbono`
  /// suelto aunque no haya cliente ni credito (igual que el web).
  bool get _esConceptoCaja =>
      !_esEdicion && _tiposConceptoCaja.contains(_tipoConcepto);

  @override
  void initState() {
    super.initState();
    final original = widget.abono;
    final concepto = original?.primerConcepto;

    // Igual que la web: al crear un abono el monto viene precargado con la
    // cuota del credito (o el interes si es un credito adicional). Al editar se
    // conserva el monto que ya tenia el abono.
    final cuota = widget.credito.esAdicional
        ? widget.credito.porcentajeInteres
        : widget.credito.valorCuota;
    _monto = TextEditingController(
      text: original != null
          ? Moneda.plano(original.montoAbono)
          : (cuota > 0 ? Moneda.plano(cuota) : ''),
    );
    _referencia = TextEditingController(text: concepto?.referencia ?? '');
    _observaciones = original?.observaciones;
    _devolucion = original?.esDevolucion ?? false;
    _fotoPath = concepto?.fotoLocalPath;
    _tipoConcepto = concepto?.tipoConcepto ?? 'Efectivo';

    // Opciones que el web guarda en el abono/credito.
    _segundoRecorrido = widget.credito.segundoRecorrido;
    _idYapeCliente = original?.idYapeCliente;
    final segunda = original?.segundaFecha;
    if (segunda != null && segunda.isNotEmpty) {
      _usarSegundaFecha = true;
      _segundaFecha = DateTime.tryParse(segunda);
    }

    // Al escribir un monto nuevo se oculta el aviso de error anterior, igual
    // que el web (que vuelve a validar en cada intento).
    _monto.addListener(_limpiarError);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_primero) return;
    _primero = false;
    _cargarResumen();
  }

  @override
  void didUpdateWidget(covariant PanelPagoAbono oldWidget) {
    super.didUpdateWidget(oldWidget);
    // Al cambiar de cliente/credito se reinician los avisos (naranja de "sin
    // creditos" y rojo de validacion).
    if (oldWidget.credito.idCredito != widget.credito.idCredito ||
        oldWidget.credito.idCliente != widget.credito.idCliente) {
      _avisoCreditosCerrado = false;
      _error = null;
    }
  }

  /// Oculta el aviso de error de validacion en cuanto cambia el monto.
  void _limpiarError() {
    if (_error != null && mounted) setState(() => _error = null);
  }

  @override
  void dispose() {
    _monto.dispose();
    _referencia.dispose();
    super.dispose();
  }

  Future<void> _cargarResumen() async {
    // Sin cliente no hay nada que consultar: se muestra en blanco al instante.
    if (_sinCliente) return;
    final estado = AppScope.of(context);
    // Aunque el cliente no tenga credito activo se carga su ficha (direccion
    // en la tarjeta de pago) y, si tiene credito, tambien sus abonos.
    final cliente = await estado.clientePorId(widget.credito.idCliente);
    final abonos = widget.credito.idCredito == 0
        ? const <Abono>[]
        : await estado.abonos(idCredito: widget.credito.idCredito);
    if (!mounted) return;
    setState(() {
      _cliente = cliente;
      _abonos = abonos;
    });
  }

  // ---------------------------------------------------------------------------
  // Datos derivados para la tarjeta resumen
  // ---------------------------------------------------------------------------

  String get _nombreCliente {
    // Sin cliente no hay nada que mostrar; con cliente se muestra su nombre
    // aunque no tenga credito activo (asi se pinta en rojo en el resumen, igual
    // que en el selector).
    if (_sinCliente) return '---';
    return _cliente?.etiqueta ?? widget.credito.clienteNombre ?? '---';
  }

  /// `calculateDisplayedSaldo()` del web: el saldo se recalcula a partir del
  /// monto con intereses menos el descuento aplicado y los abonos (sin contar
  /// devoluciones), en vez de confiar en el `saldo_actual` guardado.
  double get _saldoWeb {
    final credito = widget.credito;
    if (credito.esAdicional) return credito.saldoActual;
    final totalConIntereses =
        credito.valorCredito * (1 + (credito.porcentajeInteres / 100));
    final abonosNoDevolucion = _abonos
        .where((a) => !a.esDevolucion)
        .fold<double>(0, (suma, a) => suma + a.montoAbono);
    final saldo = totalConIntereses - credito.descuentoAplicado - abonosNoDevolucion;
    return double.parse(saldo.toStringAsFixed(2));
  }

  double get _saldoDisponible {
    final original = widget.abono;
    // Al editar, el monto del propio abono ya esta restado del saldo, por eso
    // se vuelve a sumar para saber cuanto se puede asignar.
    if (original != null && !original.esDevolucion) return _saldoWeb + original.montoAbono;
    return _saldoWeb;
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

  int get _pagadas => _abonos.where((a) => !a.esDevolucion).length;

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
                    requiereCliente: _tiposRequiereCliente,
                    hayCliente: !_sinCliente,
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
    if (_sinCliente) return;
    await widget.onVerHistorial?.call();
    if (mounted) await _cargarResumen();
  }

  /// `showMobileListadoCreditos()`: avisa al contenedor para que muestre el
  /// listado de creditos del cliente.
  void _abrirCreditos() {
    if (_sinCliente) return;
    widget.onVerCreditos?.call();
  }

  /// `confirmToggleMobileSegundoRecorrido()`: modal de confirmacion y, al
  /// aceptar, guarda el segundo recorrido del credito en el servidor.
  Future<void> _confirmarSegundoRecorrido() async {
    final nuevo = !_segundoRecorrido;
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('Confirmar 2do recorrido'),
        content: Text(
          nuevo
              ? 'Se activara el segundo recorrido para este credito.'
              : 'Se desactivara el segundo recorrido para este credito.',
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context, false),
            child: const Text('Cancelar'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, true),
            child: const Text('Confirmar'),
          ),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;

    final estado = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    await estado.cambiarSegundoRecorrido(widget.credito.idCredito, nuevo);
    if (!mounted) return;
    setState(() => _segundoRecorrido = nuevo);
    messenger.showSnackBar(
      SnackBar(
        content: Text(
          nuevo ? 'Segundo recorrido activado' : 'Segundo recorrido desactivado',
        ),
      ),
    );
  }

  /// `toggleMobileSegundaFecha`: selector de fecha para la segunda fecha.
  Future<void> _elegirSegundaFecha() async {
    final hoy = DateTime.now();
    final elegida = await showDatePicker(
      context: context,
      initialDate: _segundaFecha ?? hoy,
      firstDate: DateTime(hoy.year - 3),
      lastDate: DateTime(hoy.year + 3),
    );
    if (elegida != null && mounted) {
      setState(() => _segundaFecha = elegida);
    }
  }

  /// Selector "Nombre Yape del Dia" (misma lista filtrada que el web).
  Future<void> _elegirYape() async {
    final opciones = _yapeVisibles();
    final elegido = await showModalBottomSheet<int?>(
      context: context,
      isScrollControlled: true,
      builder: (context) {
        final c = AppColors.of(context);
        return SafeArea(
          child: ConstrainedBox(
            constraints: BoxConstraints(
              maxHeight: MediaQuery.of(context).size.height * 0.6,
            ),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 14),
                  child: Text(
                    'NOMBRE YAPE DEL DIA',
                    style: TextStyle(
                      color: c.label,
                      fontSize: 11,
                      fontWeight: FontWeight.w900,
                      letterSpacing: 1.8,
                    ),
                  ),
                ),
                Flexible(
                  child: ListView(
                    shrinkWrap: true,
                    children: [
                      ListTile(
                        title: const Text('Seleccionar nombre Yape'),
                        onTap: () => Navigator.pop(context, 0),
                      ),
                      for (final opcion in opciones)
                        ListTile(
                          title: Text(opcion.nombre),
                          selected: opcion.id == _idYapeCliente,
                          onTap: () => Navigator.pop(context, opcion.id),
                        ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        );
      },
    );
    if (elegido == null || !mounted) return;
    setState(() => _idYapeCliente = elegido == 0 ? null : elegido);
  }

  Future<void> _guardar() async {
    final monto = double.tryParse(_monto.text.replaceAll(',', '.')) ?? 0;

    // Conceptos de caja: se registran igual que el web (otro egreso/ingreso,
    // sueldo, entrega...) aunque no haya cliente ni credito. No dependen de un
    // saldo, por eso solo se valida el monto.
    if (_esConceptoCaja) {
      if (monto <= 0) {
        setState(() => _error = 'El monto debe ser mayor a 0.');
        return;
      }

      setState(() {
        _guardando = true;
        _error = null;
      });

      final estado = AppScope.of(context);
      final messenger = ScaffoldMessenger.of(context);
      try {
        await estado.crearConceptoAbono(DatosConceptoCaja(
          idRuta: estado.ruta?.idRuta ?? widget.credito.idRuta,
          tipoConcepto: _tipoConcepto,
          monto: monto,
          referencia:
              _referencia.text.trim().isEmpty ? null : _referencia.text.trim(),
          fechaConcepto: DateTime.now(),
          idUsuario: estado.usuario?.id,
          usuarioNombre: estado.usuario?.nombreVisible,
        ));
        if (!mounted) return;
        // Un concepto de caja "sin cliente" lleva al listado de Conceptos de
        // Abonos (igual que el web); el resto de casos se quedan como estaban.
        (widget.onConceptoRegistrado ?? widget.onGuardado)?.call();
        messenger.showSnackBar(
          SnackBar(content: Text('Abono $_tipoConcepto Creado Exitosamente')),
        );
      } catch (_) {
        if (!mounted) return;
        setState(() {
          _error = 'No se pudo guardar el abono.';
          _guardando = false;
        });
      }
      return;
    }

    // Misma validacion que el "crear abono" del web responsive: no se registra
    // sin cliente ni sin credito activo.
    if (_sinCliente) {
      setState(() => _error = 'Selecciona un cliente para registrar un abono.');
      return;
    }
    if (_sinCredito) {
      setState(() => _error = 'El cliente no tiene créditos activos');
      return;
    }
    if (monto <= 0) {
      setState(() => _error = 'El monto debe ser mayor a 0.');
      return;
    }
    if (!_devolucion && monto > _saldoDisponible + 0.0001) {
      setState(() => _error =
          'El abono supera el saldo. Ingresaste ${Moneda.plano(monto)} y el saldo disponible es ${Moneda.plano(_saldoDisponible)}.');
      return;
    }

    setState(() {
      _guardando = true;
      _error = null;
    });

    final estado = AppScope.of(context);
    final messenger = ScaffoldMessenger.of(context);
    final esYape = _tipoConcepto == 'Yape';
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
      segundaFecha: _usarSegundaFecha && _segundaFecha != null
          ? Fechas.paraApiFecha(_segundaFecha!)
          : null,
      idYapeCliente: esYape ? _idYapeCliente : null,
      clienteNombre: widget.credito.clienteNombre,
      usuarioNombre: estado.usuario?.nombreVisible,
    );

    try {
      final original = widget.abono;
      Abono? guardado;
      if (original == null) {
        guardado = await estado.crearAbono(datos);
      } else {
        await estado.actualizarAbono(original, datos);
      }
      if (!mounted) return;

      // Abono en EFECTIVO: SIEMPRE se genera el comprobante (imagen o PDF con
      // cliente, fecha, hora y monto). La opcion "preguntar_comprobante_efectivo"
      // solo decide si se pregunta al cobrador si desea enviarlo por WhatsApp;
      // si esta desactivada, el comprobante igual se genera y queda registrado.
      // Se hace ANTES del aviso de guardado porque ese aviso puede cerrar la
      // pantalla (y con ella el contexto de los dialogos).
      if (original == null && _tipoConcepto == 'Efectivo') {
        final cliente = await estado.clientePorId(widget.credito.idCliente);
        if (!mounted) return;
        await ofrecerEnviarComprobante(
          context,
          estado: estado,
          idRuta: widget.credito.idRuta,
          monto: monto,
          clienteNombre:
              widget.credito.clienteNombre ?? cliente?.etiqueta ?? '—',
          clienteCelular: cliente?.celular,
          idAbono: guardado?.idAbono,
          abonoClientUuid: guardado?.clientUuid,
          idCliente: widget.credito.idCliente,
          fecha: datos.fechaPago,
          referencia: datos.referencia,
          preguntarEnvio: estado.preguntarComprobanteEfectivo,
        );
        if (!mounted) return;
      }

      widget.onGuardado?.call();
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
    return Column(
      children: [
        if (_error != null) _avisoError(),
        _tarjetaResumen(context),
        _tarjetaPago(context),
        _tarjetaComentarios(context),
        if (_sinCredito && !_avisoCreditosCerrado) _avisoSinCreditos(),
      ],
    );
  }

  /// Franja naranja del web: "El cliente no tiene créditos activos".
  Widget _avisoSinCreditos() {
    return Container(
      margin: const EdgeInsets.symmetric(vertical: 5),
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
      decoration: BoxDecoration(
        color: const Color(0xFFFFFBEB),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: const Color(0xFFFCD34D)),
      ),
      child: Row(
        children: [
          const Icon(Icons.warning_amber_rounded, color: Color(0xFFB45309), size: 22),
          const SizedBox(width: 8),
          const Expanded(
            child: Text(
              'El cliente no tiene créditos activos',
              style: TextStyle(
                color: Color(0xFF92400E),
                fontSize: 14,
                fontWeight: FontWeight.w600,
              ),
            ),
          ),
          InkWell(
            onTap: () => setState(() => _avisoCreditosCerrado = true),
            child: const Icon(Icons.close, size: 18, color: Color(0xFFB45309)),
          ),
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
          InkWell(
            onTap: () => setState(() => _error = null),
            child: const Icon(Icons.close, size: 18, color: Color(0xFFC62828)),
          ),
        ],
      ),
    );
  }

  Widget _tarjeta(
    BuildContext context, {
    required Widget hijo,
    Color? bordeIzquierdo,
  }) {
    final c = AppColors.of(context);
    return Container(
      margin: const EdgeInsets.symmetric(vertical: 5),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        border: bordeIzquierdo == null
            ? null
            : Border(left: BorderSide(color: bordeIzquierdo, width: 6)),
        boxShadow: [
          BoxShadow(
            color: c.sombra,
            offset: const Offset(0, 3),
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

  Widget _tarjetaResumen(BuildContext context) {
    final dias = _diasVencidos;
    // Cuando el cliente no tiene credito activo el nombre sale en rojo (igual
    // que el cliente en el selector); con credito, el color depende de los
    // dias vencidos.
    final colorNombre = _sinCredito
        ? const Color(0xFFDC2626)
        : (dias <= 0
            ? const Color(0xFF059669)
            : (dias <= 5 ? const Color(0xFFEA580C) : const Color(0xFFDC2626)));

    return _tarjeta(
      context,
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
                      _nombreCliente,
                      style: TextStyle(
                        color: colorNombre,
                        fontSize: 18,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  const Icon(Icons.keyboard_arrow_down, color: _azul, size: 22),
                ],
              ),
            ),
          ),
          const SizedBox(height: 2),
          if (_resumenExpandido) ...[
            _filaResumen(context, 'Dias de Plazo (Term)', '${widget.credito.diasPlazo ?? 0}'),
            _filaResumen(context, 'Documento', _cliente?.numeroDocumento ?? '---'),
            _filaResumen(
              context,
              'Fecha Vencimiento',
              Fechas.fecha(widget.credito.fechaVencimiento),
              danger: widget.credito.vencido,
            ),
            _filaResumen(
              context,
              'Ultimo Pago',
              _ultimoPago == null ? '---' : Fechas.fechaDe(_ultimoPago),
            ),
            _filaResumen(context, 'Total abonado', _dinero(_totalAbonado)),
            _filaResumen(context, 'Cuota', _dinero(_cuota)),
            _filaResumen(context, 'Pagadas', '$_pagadas'),
            _filaResumen(context, 'Pendientes', '$_pendientes'),
            _filaResumen(context, 'Atrasadas', '$_atrasadas'),
          ],
          _filaResumen(context, 'Dias Transcurridos', '$_diasTranscurridos'),
          _filaResumen(context, 'Dias vencidos', '$_diasVencidos', danger: _diasVencidos > 0),
          _filaResumen(context, 'Capital', _dinero(widget.credito.valorCredito)),
          _filaResumen(context, 'Abonos', _dinero(_sumaAbonos)),
          _filaResumen(context, 'Saldo', _dinero(_saldoWeb)),
          _filaResumen(context, 'Interes %', _porcentaje(widget.credito.porcentajeInteres)),
          _filaResumen(context, 'Tipo', '${widget.credito.diasPlazo ?? 0} días'),
          _filaResumen(context, 'Usuario', widget.credito.usuarioCreador ?? '---'),
          _filaResumen(context, 'Fecha', Fechas.fecha(widget.credito.fechaCredito)),
          _filaResumen(context, 'Entrega', widget.credito.entrega ?? 'S/ 0.00'),
        ],
      ),
    );
  }

  Widget _filaResumen(
    BuildContext context,
    String etiqueta,
    String valor, {
    bool danger = false,
  }) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(vertical: 4),
      decoration: BoxDecoration(
        border: Border(bottom: BorderSide(color: c.tarjetaSuave)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Expanded(
            child: Text(
              etiqueta,
              style: TextStyle(
                color: c.label,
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
              color: danger ? _danger : c.texto,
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

  Widget _tarjetaPago(BuildContext context) {
    final c = AppColors.of(context);
    final ancho = MediaQuery.of(context).size.width;
    final tamanoMonto = ancho <= 430 ? 44.0 : 72.0;

    return _tarjeta(
      context,
      bordeIzquierdo: _azul,
      hijo: Column(
        children: [
          Text(
            _cliente?.direccion?.trim().isNotEmpty == true
                ? _cliente!.direccion!.trim()
                : '---',
            textAlign: TextAlign.center,
            style: TextStyle(
              color: c.azulTexto,
              fontSize: 18,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 8),
          _botonMetodo(),
          const SizedBox(height: 18),
          Row(
            children: [
              _circuloMonto('-', () => _cambiarMonto(-_paso)),
              const SizedBox(width: 8),
              Expanded(
                child: Container(
                  decoration: BoxDecoration(
                    border: Border(bottom: BorderSide(color: c.borde, width: 3)),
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
          Row(
            children: [
              _botonHistorial(context),
              const SizedBox(width: 8),
              Expanded(child: _botonPagar()),
              const SizedBox(width: 8),
              _botonCreditos(context),
            ],
          ),
          const SizedBox(height: 12),
          _filaSwitches(context),
          if (_usarSegundaFecha) ...[
            const SizedBox(height: 12),
            _campoSegundaFecha(context),
          ],
          if (_mostrarFiltroCompletados) ...[
            const SizedBox(height: 12),
            _campoSoloCompletados(context),
          ],
          if (_mostrarSelectorYape) ...[
            const SizedBox(height: 12),
            _campoYapeSelector(context),
          ],
          if (_tiposConComprobante.contains(_tipoConcepto)) ...[
            const SizedBox(height: 12),
            _seccionComprobante(context),
          ],
        ],
      ),
    );
  }

  Widget _botonMetodo() {
    final texto = _tipoConcepto;
    final minuscula = texto.toLowerCase();
    Color fondo;
    Color colorTexto;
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

  /// Boton cuadrado de la fila de acciones (Historial y Creditos), igual al
  /// `.abono-phone-payment__history` del web. Se atenua cuando no hay cliente.
  Widget _botonAccion(
    BuildContext context, {
    required IconData icono,
    required VoidCallback onTap,
  }) {
    final c = AppColors.of(context);
    final habilitado = !_sinCliente;
    return Opacity(
      opacity: habilitado ? 1 : 0.55,
      child: Material(
        borderRadius: BorderRadius.circular(6),
        child: InkWell(
          borderRadius: BorderRadius.circular(6),
          onTap: habilitado ? onTap : null,
          child: Container(
            width: 52,
            height: 44,
            decoration: BoxDecoration(
              gradient: LinearGradient(
                begin: Alignment.topCenter,
                end: Alignment.bottomCenter,
                colors: [c.tarjetaSuave, c.borde],
              ),
              border: Border.all(color: c.borde),
              borderRadius: BorderRadius.circular(6),
            ),
            child: Icon(icono, size: 18, color: const Color(0xFF1D9BF0)),
          ),
        ),
      ),
    );
  }

  Widget _botonHistorial(BuildContext context) =>
      _botonAccion(context, icono: Icons.menu, onTap: _abrirHistorial);

  /// Tercer boton de la fila: abre el listado de creditos (tab CREDITOS).
  Widget _botonCreditos(BuildContext context) => _botonAccion(
        context,
        icono: Icons.credit_card_outlined,
        onTap: _abrirCreditos,
      );

  Widget _botonPagar() {
    // Sin credito activo el boton PAGAR queda deshabilitado (no se puede
    // registrar un abono), igual que exige la logica del web. Los conceptos de
    // caja son la excepcion: no dependen de un credito, asi que siguen activos.
    final bloqueado = _sinCredito && !_esConceptoCaja;
    final habilitado = !bloqueado && !_guardando;
    return Material(
      borderRadius: BorderRadius.circular(4),
      child: InkWell(
        borderRadius: BorderRadius.circular(4),
        onTap: habilitado ? _guardar : null,
        child: Container(
          height: 44,
          alignment: Alignment.center,
          decoration: BoxDecoration(
            gradient: bloqueado
                ? const LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [Color(0xFFCBD5E1), Color(0xFF94A3B8)],
                  )
                : const LinearGradient(
                    begin: Alignment.topCenter,
                    end: Alignment.bottomCenter,
                    colors: [Color(0xFF1DA1F2), Color(0xFF1696E8)],
                  ),
            border: Border.all(
              color: bloqueado ? const Color(0xFF94A3B8) : const Color(0xFF1489D4),
            ),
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

  // ---------------------------------------------------------------------------
  // Opciones del formulario (misma logica y visibilidad que el web)
  // ---------------------------------------------------------------------------

  AbonoFlags get _flags => AppScope.of(context).catalogo.abonoFlags;

  /// `shouldShowMobileYapeSelector()`.
  bool get _mostrarSelectorYape => _tipoConcepto == 'Yape';

  /// `shouldShowMobileYapeCompletedFilter()`.
  bool get _mostrarFiltroCompletados =>
      _flags.enableYapeFilter && _mostrarSelectorYape && !_devolucion;

  String? get _nombreYapeSeleccionado {
    final id = _idYapeCliente;
    if (id == null) return null;
    for (final opcion in AppScope.of(context).catalogo.yapeOpciones) {
      if (opcion.id == id) return opcion.nombre;
    }
    return null;
  }

  /// `getMobileYapeOptions()`: filtra segun devolucion / solo completados.
  List<YapeOpcion> _yapeVisibles() {
    final opciones = AppScope.of(context).catalogo.yapeOpciones;
    final lista = opciones
        .where((o) => o.visible(esDevolucion: _devolucion, soloCompletados: _soloCompletados))
        .toList();

    // Igual que el web: la cuenta ya elegida se conserva aunque el filtro la
    // deje fuera, para no perder la seleccion.
    final id = _idYapeCliente;
    if (id != null && !lista.any((o) => o.id == id)) {
      for (final opcion in opciones) {
        if (opcion.id == id) {
          lista.add(opcion);
          break;
        }
      }
    }

    lista.sort((a, b) => a.nombre.toLowerCase().compareTo(b.nombre.toLowerCase()));
    return lista;
  }

  /// Fila de switches: devolucion y 2do recorrido solo si el web los habilita;
  /// la segunda fecha siempre se muestra (switch compacto), igual que el web.
  Widget _filaSwitches(BuildContext context) {
    final botones = <Widget>[];
    if (_flags.enableDevolucionFilter) {
      botones.add(
        _switchBoton(
          context,
          'Devolucion',
          _devolucion,
          () => setState(() => _devolucion = !_devolucion),
        ),
      );
    }
    if (_flags.enableSegundoRecorridoFilter) {
      botones.add(
        _switchBoton(context, '2do recorrido', _segundoRecorrido, _confirmarSegundoRecorrido),
      );
    }
    botones.add(_switchCompacto(context));

    return Row(
      children: [
        for (var i = 0; i < botones.length; i++) ...[
          if (i > 0) const SizedBox(width: 8),
          botones[i],
        ],
      ],
    );
  }

  Widget _switchBoton(
    BuildContext context,
    String etiqueta,
    bool activo,
    VoidCallback onTap,
  ) {
    final c = AppColors.of(context);
    return Expanded(
      child: Material(
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: onTap,
          child: Container(
            height: 46,
            padding: const EdgeInsets.symmetric(horizontal: 13),
            decoration: BoxDecoration(
              color: activo ? null : c.tarjeta,
              gradient: activo
                  ? const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [Color(0xFFECFDF5), Color(0xFFDCFCE7)],
                    )
                  : null,
              border: Border.all(color: activo ? _verde : c.bordeFuerte),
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
                Flexible(
                  child: Text(
                    etiqueta,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: activo ? const Color(0xFF166534) : c.texto,
                      fontSize: 15,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                const SizedBox(width: 6),
                _indicador(context, activo),
              ],
            ),
          ),
        ),
      ),
    );
  }

  /// Switch compacto (solo indicador) para la segunda fecha.
  Widget _switchCompacto(BuildContext context) {
    final c = AppColors.of(context);
    return Tooltip(
      message: 'Segunda fecha',
      child: Material(
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: () => setState(() {
            _usarSegundaFecha = !_usarSegundaFecha;
            if (!_usarSegundaFecha) _segundaFecha = null;
          }),
          child: Container(
            width: 56,
            height: 46,
            alignment: Alignment.center,
            decoration: BoxDecoration(
              color: _usarSegundaFecha ? null : c.tarjeta,
              gradient: _usarSegundaFecha
                  ? const LinearGradient(
                      begin: Alignment.topLeft,
                      end: Alignment.bottomRight,
                      colors: [Color(0xFFECFDF5), Color(0xFFDCFCE7)],
                    )
                  : null,
              border: Border.all(color: _usarSegundaFecha ? _verde : c.bordeFuerte),
              borderRadius: BorderRadius.circular(12),
              boxShadow: const [
                BoxShadow(
                  color: Color(0x0F0F172A),
                  offset: Offset(0, 2),
                  blurRadius: 8,
                ),
              ],
            ),
            child: _indicador(context, _usarSegundaFecha),
          ),
        ),
      ),
    );
  }

  Widget _indicador(BuildContext context, bool activo) {
    final c = AppColors.of(context);
    return Container(
      width: 22,
      height: 22,
      decoration: BoxDecoration(
        color: activo ? _verde : c.tarjetaSuave,
        border: Border.all(
          color: activo ? _verde : c.bordeFuerte,
          width: 1.5,
        ),
        shape: BoxShape.circle,
      ),
      child: activo ? const Icon(Icons.check, size: 14, color: Colors.white) : null,
    );
  }

  Widget _campoSegundaFecha(BuildContext context) {
    final c = AppColors.of(context);
    final texto = _segundaFecha == null ? '' : Fechas.paraApiFecha(_segundaFecha!);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Segunda Fecha',
          style: TextStyle(
            color: c.label,
            fontSize: 14,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 5),
        InkWell(
          onTap: _elegirSegundaFecha,
          borderRadius: BorderRadius.circular(10),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: c.inputFondo,
              border: Border.all(color: c.borde),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    texto.isEmpty ? 'Seleccionar fecha' : texto,
                    style: TextStyle(
                      color: texto.isEmpty ? c.label : c.texto,
                      fontSize: 14,
                    ),
                  ),
                ),
                Icon(Icons.calendar_today_outlined, size: 16, color: c.label),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _campoSoloCompletados(BuildContext context) {
    final c = AppColors.of(context);
    return InkWell(
      onTap: () => setState(() => _soloCompletados = !_soloCompletados),
      borderRadius: BorderRadius.circular(8),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(
          children: [
            Container(
              width: 20,
              height: 20,
              decoration: BoxDecoration(
                color: _soloCompletados ? _azul : c.tarjeta,
                border: Border.all(
                  color: _soloCompletados ? _azul : c.labelTenue,
                  width: 1.5,
                ),
                borderRadius: BorderRadius.circular(5),
              ),
              child: _soloCompletados
                  ? const Icon(Icons.check, size: 14, color: Colors.white)
                  : null,
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Text(
                'Mostrar solo Yape completados o en exceso',
                style: TextStyle(
                  color: c.label,
                  fontSize: 15,
                  fontWeight: FontWeight.w600,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _campoYapeSelector(BuildContext context) {
    final c = AppColors.of(context);
    final seleccionado = _nombreYapeSeleccionado;
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Nombre Yape del Dia',
          style: TextStyle(
            color: c.label,
            fontSize: 14,
            fontWeight: FontWeight.w600,
          ),
        ),
        const SizedBox(height: 5),
        InkWell(
          onTap: _elegirYape,
          borderRadius: BorderRadius.circular(10),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: c.inputFondo,
              border: Border.all(color: c.borde),
              borderRadius: BorderRadius.circular(10),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    seleccionado ?? 'Seleccionar nombre Yape',
                    style: TextStyle(
                      color: seleccionado == null ? c.label : c.texto,
                      fontSize: 14,
                    ),
                  ),
                ),
                Icon(Icons.keyboard_arrow_down, size: 20, color: c.label),
              ],
            ),
          ),
        ),
      ],
    );
  }

  Widget _seccionComprobante(BuildContext context) {
    final c = AppColors.of(context);
    final path = _fotoPath ?? widget.abono?.primerConcepto?.fotoLocalPath;
    final url = widget.abono?.primerConcepto?.fotoUrl;
    final tiene = (path != null && File(path).existsSync()) || url != null;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          'Comprobante',
          style: TextStyle(
            color: c.label,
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
                  color: c.tarjeta,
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
                    Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        const Text(
                          'Seleccionar imagen',
                          style: TextStyle(
                            color: Color(0xFF1D4ED8),
                            fontSize: 14,
                            fontWeight: FontWeight.w700,
                          ),
                        ),
                        Text(
                          'PNG o JPG',
                          style: TextStyle(color: c.label, fontSize: 12),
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

  Widget _tarjetaComentarios(BuildContext context) {
    final c = AppColors.of(context);
    return _tarjeta(
      context,
      hijo: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            'Comentarios',
            style: TextStyle(
              color: c.label,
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
              fillColor: c.inputFondo,
              contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
              border: OutlineInputBorder(
                borderRadius: BorderRadius.circular(10),
                borderSide: BorderSide(color: c.borde),
              ),
              enabledBorder: OutlineInputBorder(
                borderRadius: BorderRadius.circular(10),
                borderSide: BorderSide(color: c.borde),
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
    required this.requiereCliente,
    required this.hayCliente,
    required this.onSeleccionar,
    required this.onCerrar,
  });

  final List<String> opciones;
  final String actual;

  /// Tipos que no se pueden elegir mientras no haya un cliente seleccionado.
  final List<String> requiereCliente;

  /// Hay un cliente elegido en el panel.
  final bool hayCliente;

  final ValueChanged<String> onSeleccionar;
  final VoidCallback onCerrar;

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return Material(
      color: c.tarjeta,
      borderRadius: BorderRadius.circular(18),
      clipBehavior: Clip.antiAlias,
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
            decoration: BoxDecoration(
              color: c.tarjetaSuave,
              border: Border(bottom: BorderSide(color: c.borde)),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    'METODOS DE PAGO',
                    style: TextStyle(
                      color: c.label,
                      fontSize: 11,
                      fontWeight: FontWeight.w900,
                      letterSpacing: 1.8,
                    ),
                  ),
                ),
                OutlinedButton(
                  onPressed: onCerrar,
                  style: OutlinedButton.styleFrom(
                    foregroundColor: c.texto,
                    side: BorderSide(color: c.bordeFuerte),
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
                for (final opcion in opciones) _item(context, opcion == actual, opcion),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _item(BuildContext context, bool activo, String valor) {
    final c = AppColors.of(context);
    // Sin cliente, los metodos que dependen de un credito quedan bloqueados
    // (igual que `is-disabled` en el web); los conceptos de caja de abajo
    // siguen disponibles.
    final bloqueado = !hayCliente && requiereCliente.contains(valor);
    final resaltado = activo && !bloqueado;

    return Padding(
      padding: const EdgeInsets.only(bottom: 2),
      child: Material(
        color: resaltado ? const Color(0xFFE0F2FE) : c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          borderRadius: BorderRadius.circular(12),
          onTap: bloqueado
              ? () => ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(
                      content: Text('Selecciona un cliente para usar este método'),
                    ),
                  )
              : () => onSeleccionar(valor),
          child: Container(
            width: double.infinity,
            padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
            decoration: BoxDecoration(
              border: Border.all(color: resaltado ? _azul : Colors.transparent),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Text(
              valor.toUpperCase(),
              style: TextStyle(
                color: bloqueado
                    ? c.labelTenue
                    : (resaltado ? c.azulTexto : c.texto),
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
