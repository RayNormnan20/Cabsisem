import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';

import '../core/network/api_exception.dart';
import '../core/services/foto_service.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/cliente.dart';
import '../models/credito.dart';
import '../models/yape_cliente.dart';
import '../repositories/credito_repository.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';

/// Pantalla "Crear Crédito".
///
/// Replica el formulario del panel web (CreditosResource/CreateCreditos): los
/// mismos campos, en el mismo orden, con las mismas formulas de calculo (total
/// con interes, cuotas por forma de pago, fecha de vencimiento y proximo pago),
/// la misma distribucion por Nombre Yape y el desglose de entrega. Al guardar
/// llama al endpoint `POST /api/v1/creditos`, que valida en el servidor todas
/// las reglas del web (suma del desglose, bloqueo por saldo pendiente, etc.).
class CrearCreditoScreen extends StatefulWidget {
  const CrearCreditoScreen({
    super.key,
    this.idCliente,
    this.esAdicional = false,
    this.credito,
  });

  /// Cliente preseleccionado (se llega aquí desde "Crear cliente" cuando el
  /// toggle "Crear crédito después de guardar" esta activo).
  final int? idCliente;

  /// Abre el formulario directamente como "Crédito Adicional" (equivale al
  /// `?tipo=adicional` del header web).
  final bool esAdicional;

  /// Si viene, el formulario trabaja en modo edicion, precargado con los datos
  /// del credito seleccionado (equivale a "Editar Crédito" del header web).
  final Credito? credito;

  @override
  State<CrearCreditoScreen> createState() => _CrearCreditoScreenState();
}

class _CrearCreditoScreenState extends State<CrearCreditoScreen> {
  final _formKey = GlobalKey<FormState>();

  final _valorCtrl = TextEditingController();
  final _porcentajeCtrl = TextEditingController();
  final _diasCtrl = TextEditingController();
  final _nuevoNombreCtrl = TextEditingController();

  List<Cliente> _clientes = const [];
  List<YapeCliente> _yapes = const [];
  List<_ConceptoForm> _conceptos = const [];

  int? _idCliente;
  int? _idFormaPago;
  int? _idOrdenCobro;
  bool _esAdicional = false;
  DateTime _fechaCredito = DateTime.now();
  List<String> _nombresYape = [];

  bool _cargando = true;
  bool _guardando = false;
  bool _inicializado = false;

  /// Modo edicion: se llega con un credito existente para precargar el
  /// formulario ("Editar Crédito").
  bool get _esEdicion => widget.credito != null;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_inicializado) return;
    _inicializado = true;
    _inicializarDefaults();
    _cargar();
  }

  @override
  void dispose() {
    _valorCtrl.dispose();
    _porcentajeCtrl.dispose();
    _diasCtrl.dispose();
    _nuevoNombreCtrl.dispose();
    for (final c in _conceptos) {
      c.dispose();
    }
    super.dispose();
  }

  /// Valores por defecto iguales que el web: cliente preseleccionado, forma de
  /// pago "Diario", orden de cobro "Ultimo" (id 2), 30 dias y el % de la oficina.
  void _inicializarDefaults() {
    final estado = AppScope.of(context);

    _idOrdenCobro = estado.catalogo.ordenesCobro.any((o) => o.id == 2)
        ? 2
        : (estado.catalogo.ordenesCobro.isNotEmpty
            ? estado.catalogo.ordenesCobro.first.id
            : null);

    final credito = widget.credito;
    if (credito != null) {
      // Modo edicion: precarga los datos del credito seleccionado.
      _idCliente = credito.idCliente;
      _esAdicional = credito.esAdicional;
      _valorCtrl.text = _textoNumero(credito.valorCredito);
      _porcentajeCtrl.text = _textoNumero(credito.porcentajeInteres);
      _diasCtrl.text = (credito.diasPlazo ?? 30).toString();
      _fechaCredito =
          DateTime.tryParse(credito.fechaCredito ?? '') ?? DateTime.now();
      _idFormaPago = _buscarFormaPago(credito.formaPagoNombre ?? '');
      _idFormaPago ??= estado.catalogo.formasPago.isNotEmpty
          ? estado.catalogo.formasPago.first.id
          : null;
      _conceptos = [_ConceptoForm()];
      return;
    }

    _idCliente = widget.idCliente;
    _esAdicional = widget.esAdicional;

    _idFormaPago = _buscarFormaPago('Diario');
    _idFormaPago ??= estado.catalogo.formasPago.isNotEmpty
        ? estado.catalogo.formasPago.first.id
        : null;

    _porcentajeCtrl.text = _textoNumero(estado.ruta?.porcentajeInteresDefault ?? 20);
    _diasCtrl.text = '30';

    _conceptos = [_ConceptoForm()];
  }

  int? _buscarFormaPago(String nombre) {
    for (final f in AppScope.of(context).catalogo.formasPago) {
      if (f.nombre.toLowerCase() == nombre.toLowerCase()) return f.id;
    }
    return null;
  }

  /// "20.0" -> "20", "20.5" -> "20.5".
  static String _textoNumero(double valor) {
    if (valor == valor.roundToDouble()) return valor.toInt().toString();
    return valor.toString();
  }

  Future<void> _cargar() async {
    final estado = AppScope.of(context);
    try {
      final clientes = await estado.clientesDeRuta();
      final yapes = await estado.yapesDeRuta();
      if (!mounted) return;
      setState(() {
        _clientes = clientes;
        _yapes = yapes;
        _cargando = false;
      });
      _sincronizarNombresYape();
    } catch (_) {
      if (!mounted) return;
      setState(() => _cargando = false);
    }
  }

  // ---------------------------------------------------------------- Calculos

  /// Mismas formulas del web (`calculateCreditValues`).
  _Calculos _calculos() {
    final valor = double.tryParse(_valorCtrl.text.trim()) ?? 0;
    final porcentaje = double.tryParse(_porcentajeCtrl.text.trim()) ?? 0;
    final dias = int.tryParse(_diasCtrl.text.trim()) ?? 0;
    final formaPago = _nombreFormaPago(_idFormaPago);

    if (valor <= 0 || dias <= 0 || formaPago == null) {
      return const _Calculos();
    }

    final valorTotal = valor * (1 + (porcentaje / 100));

    int cuotas;
    switch (formaPago.toLowerCase()) {
      case 'diario':
        cuotas = dias;
        break;
      case 'semanal':
        cuotas = (dias / 7).ceil();
        break;
      case 'quincenal':
        cuotas = (dias / 15).ceil();
        break;
      case 'mensual':
        cuotas = (dias / 30).ceil();
        break;
      default:
        cuotas = dias;
    }
    if (cuotas < 1) cuotas = 1;

    final vencimiento = _fechaCredito.add(Duration(days: dias));

    DateTime proximo;
    switch (formaPago.toLowerCase()) {
      case 'diario':
        proximo = _fechaCredito.add(const Duration(days: 1));
        break;
      case 'semanal':
        proximo = _fechaCredito.add(const Duration(days: 7));
        break;
      case 'quincenal':
        proximo = _fechaCredito.add(const Duration(days: 15));
        break;
      case 'mensual':
        proximo = DateTime(
          _fechaCredito.year,
          _fechaCredito.month + 1,
          _fechaCredito.day,
        );
        break;
      default:
        proximo = _fechaCredito.add(const Duration(days: 1));
    }

    return _Calculos(
      saldo: valorTotal,
      valorCuota: valorTotal / cuotas,
      numeroCuotas: cuotas,
      vencimiento: vencimiento,
      proximoPago: proximo,
    );
  }

  String? _nombreFormaPago(int? id) {
    if (id == null) return null;
    for (final f in AppScope.of(context).catalogo.formasPago) {
      if (f.id == id) return f.nombre;
    }
    return null;
  }

  /// Dias transcurridos desde la fecha del credito (rojo, como el web).
  int get _diasTranscurridos {
    final soloFecha = DateTime(_fechaCredito.year, _fechaCredito.month, _fechaCredito.day);
    final hoy = DateTime.now();
    final dias = DateTime(hoy.year, hoy.month, hoy.day).difference(soloFecha).inDays;
    return dias < 0 ? 0 : dias;
  }

  // ------------------------------------------------------------------- Yape

  bool get _hayConceptoYape => _conceptos.any((c) => c.tipoConcepto == 'Yape');

  double _yapeMonto() {
    for (final c in _conceptos) {
      if (c.tipoConcepto == 'Yape') {
        return double.tryParse(c.montoCtrl.text.trim()) ?? 0;
      }
    }
    return 0;
  }

  /// Nombre Yape por defecto: el YapeCliente del cliente sin credito asignado o,
  /// si no hay, el nombre completo del cliente (igual que el web).
  String? _nombreYapePorDefecto() {
    final id = _idCliente;
    if (id == null) return null;
    for (final y in _yapes) {
      if (y.idCliente == id &&
          y.idCredito == null &&
          (y.nombre ?? '').trim().isNotEmpty) {
        return y.nombre!.trim();
      }
    }
    for (final c in _clientes) {
      if (c.idCliente == id) return c.etiqueta;
    }
    return null;
  }

  /// Nombres Yape sugeridos para el cliente (existentes + nombre del cliente).
  List<String> _sugerenciasNombreYape() {
    final id = _idCliente;
    final nombres = <String>[];
    if (id != null) {
      for (final y in _yapes) {
        final nombre = (y.nombre ?? '').trim();
        if (y.idCliente == id && y.idCredito == null && nombre.isNotEmpty) {
          nombres.add(nombre);
        }
      }
    }
    final porDefecto = _nombreYapePorDefecto();
    if (porDefecto != null && !nombres.contains(porDefecto)) {
      nombres.add(porDefecto);
    }
    return nombres.toSet().toList();
  }

  /// Si hay concepto Yape y aun no hay nombres, se preselecciona el del cliente.
  void _sincronizarNombresYape() {
    if (_hayConceptoYape && _nombresYape.isEmpty) {
      final porDefecto = _nombreYapePorDefecto();
      if (porDefecto != null) {
        setState(() => _nombresYape = [porDefecto]);
      }
    }
  }

  /// Reparte el monto Yape entre los nombres (igual que el web: la ultima
  /// cuota absorbe el redondeo para que la suma sea exacta).
  Map<String, double> _distribucionYape() {
    final nombres = _nombresYape;
    final monto = _yapeMonto();
    final mapa = <String, double>{};
    if (nombres.isEmpty) return mapa;

    if (nombres.length == 1) {
      mapa[nombres.first] = monto;
      return mapa;
    }

    final base = double.parse((monto / nombres.length).toStringAsFixed(2));
    var acumulado = 0.0;
    for (var i = 0; i < nombres.length; i++) {
      if (i < nombres.length - 1) {
        mapa[nombres[i]] = base;
        acumulado += base;
      } else {
        mapa[nombres[i]] = double.parse((monto - acumulado).toStringAsFixed(2));
      }
    }
    return mapa;
  }

  double _sumaDistribucion() {
    var total = 0.0;
    for (final monto in _distribucionYape().values) {
      total += monto;
    }
    return total;
  }

  void _agregarNombre(String nombre) {
    final limpio = nombre.trim();
    if (limpio.isEmpty || _nombresYape.contains(limpio)) return;
    setState(() => _nombresYape = [..._nombresYape, limpio]);
  }

  void _quitarNombre(String nombre) {
    setState(() => _nombresYape = _nombresYape.where((n) => n != nombre).toList());
  }

  // -------------------------------------------------------------- Desglose

  void _agregarConcepto() {
    setState(() => _conceptos = [..._conceptos, _ConceptoForm()]);
  }

  void _quitarConcepto(int indice) {
    if (_conceptos.length <= 1) return;
    final copia = [..._conceptos];
    copia.removeAt(indice).dispose();
    setState(() => _conceptos = copia);
  }

  Future<void> _tomarFoto(_ConceptoForm concepto) async {
    final ruta = await FotoService.capturar(camara: true);
    if (ruta == null || !mounted) return;
    setState(() => concepto.fotoPath = ruta);
  }

  Future<String?> _aBase64(String? ruta) async {
    if (ruta == null || ruta.isEmpty) return null;
    final bytes = await File(ruta).readAsBytes();
    return 'data:image/jpeg;base64,${base64Encode(bytes)}';
  }

  // ---------------------------------------------------------------- Guardar

  Future<void> _guardar() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_idCliente == null) {
      _aviso('Selecciona un cliente.');
      return;
    }

    final estado = AppScope.of(context);
    final ruta = estado.ruta;
    if (ruta == null) {
      _aviso('Selecciona una ruta antes de crear un crédito.');
      return;
    }

    final valorCredito = double.tryParse(_valorCtrl.text.trim()) ?? 0;
    final porcentaje = double.tryParse(_porcentajeCtrl.text.trim()) ?? 0;

    // La suma del desglose debe cuadrar con el valor del credito (regla del web).
    var sumaConceptos = 0.0;
    for (final c in _conceptos) {
      sumaConceptos += double.tryParse(c.montoCtrl.text.trim()) ?? 0;
    }
    if ((sumaConceptos - valorCredito).abs() > 0.01) {
      _aviso(
        'La suma del desglose (${Moneda.formatear(sumaConceptos)}) debe ser igual al valor del crédito (${Moneda.formatear(valorCredito)}).',
      );
      return;
    }

    if (_hayConceptoYape && _nombresYape.isEmpty) {
      _aviso('Selecciona al menos un Nombre Yape.');
      return;
    }

    setState(() => _guardando = true);

    try {
      final conceptos = <ConceptoEntrega>[];
      for (final c in _conceptos) {
        conceptos.add(ConceptoEntrega(
          tipoConcepto: c.tipoConcepto ?? 'Efectivo',
          monto: double.tryParse(c.montoCtrl.text.trim()) ?? 0,
          fotoBase64: await _aBase64(c.fotoPath),
        ));
      }

      final datos = DatosCredito(
        idRuta: ruta.idRuta,
        idCliente: _idCliente!,
        esAdicional: _esAdicional,
        fechaCredito: _fechaCredito,
        valorCredito: valorCredito,
        porcentajeInteres: porcentaje,
        formaPago: _esAdicional ? null : _idFormaPago,
        diasPlazo: _esAdicional ? null : (int.tryParse(_diasCtrl.text.trim()) ?? 0),
        ordenCobro: _idOrdenCobro!,
        nombresYape: _nombresYape,
        distribucionYape: _distribucionYape(),
        conceptos: conceptos,
      );

      await estado.crearCredito(datos);
      if (!mounted) return;
      _aviso('Crédito registrado correctamente.');
      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _guardando = false);
      _aviso(error.esDeRed
          ? 'Necesitas conexión para registrar el crédito.'
          : error.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _guardando = false);
      _aviso('No se pudo registrar el crédito. Inténtalo de nuevo.');
    }
  }

  void _aviso(String mensaje) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mensaje)));
  }

  // ------------------------------------------------------------------ Build

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final estado = AppScope.of(context);
    final calculos = _calculos();
    final permiteEditarInteres = estado.ruta?.editarInteresCredito ?? true;

    return Scaffold(
      appBar: AppBar(
        title: Text(_esEdicion ? 'Editar Crédito' : 'Crear Crédito'),
        actions: const [
          ChipRuta(),
          SizedBox(width: 4),
          BotonSync(),
          BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'creditos'),
      backgroundColor: c.fondo,
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(12, 12, 12, 28),
          children: [
            if (_cargando) const LinearProgressIndicator(minHeight: 2),
            _seccion('Datos del Crédito', [
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                value: _esAdicional,
                activeThumbColor: c.azul,
                onChanged: (valor) => setState(() => _esAdicional = valor),
                title: const Text('Crédito Adicional'),
              ),
              Align(
                alignment: Alignment.centerRight,
                child: Text(
                  'Dias transcurridos: $_diasTranscurridos',
                  style: const TextStyle(
                    color: Color(0xFFDC2626),
                    fontWeight: FontWeight.w800,
                    fontSize: 16,
                  ),
                ),
              ),
              DropdownButtonFormField<int>(
                initialValue: _idCliente,
                isExpanded: true,
                decoration: const InputDecoration(labelText: '*Cliente', isDense: true),
                items: [
                  for (final cliente in _clientes)
                    DropdownMenuItem<int>(
                      value: cliente.idCliente,
                      child: Text(cliente.etiqueta, overflow: TextOverflow.ellipsis),
                    ),
                ],
                validator: (v) => v == null ? 'Selecciona un cliente' : null,
                onChanged: (valor) => setState(() {
                  _idCliente = valor;
                  _nombresYape = [];
                  _sincronizarNombresYape();
                }),
              ),
              _campoFecha(
                etiqueta: '*Fecha del Crédito',
                valor: _fechaCredito,
                onElegir: (fecha) => setState(() => _fechaCredito = fecha),
              ),
              TextFormField(
                controller: _valorCtrl,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: const InputDecoration(
                  labelText: '*Valor del Crédito',
                  helperText: 'Por favor ingresa el valor de Crédito',
                  isDense: true,
                ),
                style: const TextStyle(color: Colors.black),
                onChanged: (_) => setState(() {}),
                validator: (v) {
                  final n = double.tryParse((v ?? '').trim());
                  if (n == null || n < 1) return 'Ingresa un valor válido';
                  return null;
                },
              ),
              TextFormField(
                controller: _porcentajeCtrl,
                enabled: _esAdicional || permiteEditarInteres,
                keyboardType: const TextInputType.numberWithOptions(decimal: true),
                decoration: InputDecoration(
                  labelText: _esAdicional ? '*Cuota Diaria' : '*Porcentaje',
                  helperText: _esAdicional ? 'Ingresa el monto fijo por cuota diaria' : null,
                  isDense: true,
                ),
                onChanged: (_) => setState(() {}),
                validator: (v) {
                  final n = double.tryParse((v ?? '').trim());
                  if (n == null || n < 0 || n > 100) return 'Entre 0 y 100';
                  return null;
                },
              ),
              DropdownButtonFormField<int>(
                initialValue: _idFormaPago,
                isExpanded: true,
                decoration: const InputDecoration(labelText: '*Forma de Pago', isDense: true),
                items: [
                  for (final forma in estado.catalogo.formasPago)
                    DropdownMenuItem<int>(
                      value: forma.id,
                      child: Text(forma.nombre, overflow: TextOverflow.ellipsis),
                    ),
                ],
                onChanged: _esAdicional
                    ? null
                    : (valor) => setState(() => _idFormaPago = valor),
                validator: (v) => v == null ? 'Selecciona la forma de pago' : null,
              ),
              if (!_esAdicional)
                TextFormField(
                  controller: _diasCtrl,
                  keyboardType: TextInputType.number,
                  decoration: const InputDecoration(labelText: '*Días', isDense: true),
                  onChanged: (_) => setState(() {}),
                  validator: (v) {
                    final n = int.tryParse((v ?? '').trim());
                    if (n == null || n < 1) return 'Ingresa los días';
                    return null;
                  },
                ),
              DropdownButtonFormField<int>(
                initialValue: _idOrdenCobro,
                isExpanded: true,
                decoration: const InputDecoration(labelText: '*Orden de Cobro', isDense: true),
                items: [
                  for (final orden in estado.catalogo.ordenesCobro)
                    DropdownMenuItem<int>(
                      value: orden.id,
                      child: Text(orden.nombre, overflow: TextOverflow.ellipsis),
                    ),
                ],
                validator: (v) => v == null ? 'Selecciona el orden de cobro' : null,
                onChanged: (valor) => setState(() => _idOrdenCobro = valor),
              ),
            ]),
            const SizedBox(height: 12),
            if (!_esAdicional) ...[
              _seccion('Cálculos', [
                Row(
                  children: [
                    Expanded(
                      child: _campoCalculado(
                        'Saldo',
                        calculos.saldo == null ? '—' : Moneda.formatear(calculos.saldo),
                      ),
                    ),
                    const SizedBox(width: 12),
                    Expanded(
                      child: _campoCalculado(
                        'Valor de la Cuota',
                        calculos.valorCuota == null
                            ? '—'
                            : Moneda.formatear(calculos.valorCuota),
                      ),
                    ),
                  ],
                ),
                _campoCalculado(
                  'No. de Cuotas',
                  calculos.numeroCuotas?.toString() ?? '—',
                ),
                _campoCalculado(
                  'Fecha de Vencimiento',
                  Fechas.fechaDe(calculos.vencimiento),
                ),
                _campoCalculado(
                  'Fecha de Próximo Pago',
                  Fechas.fechaDe(calculos.proximoPago),
                ),
              ]),
              const SizedBox(height: 12),
            ],
            if (_hayConceptoYape) ...[
              _seccion('Nombre Yape', [
                Wrap(
                  spacing: 8,
                  runSpacing: 4,
                  children: [
                    for (final nombre in _nombresYape)
                      InputChip(
                        label: Text(nombre),
                        onDeleted: () => _quitarNombre(nombre),
                      ),
                  ],
                ),
                Row(
                  children: [
                    Expanded(
                      child: TextField(
                        controller: _nuevoNombreCtrl,
                        decoration: const InputDecoration(
                          labelText: 'Agregar nombre Yape',
                          isDense: true,
                        ),
                      ),
                    ),
                    IconButton(
                      icon: const Icon(Icons.add),
                      tooltip: 'Agregar',
                      onPressed: () {
                        _agregarNombre(_nuevoNombreCtrl.text);
                        _nuevoNombreCtrl.clear();
                      },
                    ),
                  ],
                ),
                Wrap(
                  spacing: 8,
                  children: [
                    for (final sugerencia in _sugerenciasNombreYape())
                      if (!_nombresYape.contains(sugerencia))
                        ActionChip(
                          label: Text(sugerencia),
                          onPressed: () => _agregarNombre(sugerencia),
                        ),
                  ],
                ),
                if (_nombresYape.length > 1)
                  Container(
                    width: double.infinity,
                    padding: const EdgeInsets.all(10),
                    decoration: BoxDecoration(
                      color: c.tarjetaSuave,
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: c.borde),
                    ),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Distribución por Nombre Yape',
                          style: TextStyle(
                            fontWeight: FontWeight.w700,
                            color: c.texto,
                          ),
                        ),
                        const SizedBox(height: 6),
                        for (final entrada in _distribucionYape().entries)
                          Padding(
                            padding: const EdgeInsets.symmetric(vertical: 2),
                            child: Row(
                              children: [
                                Expanded(child: Text(entrada.key)),
                                Text(Moneda.formatear(entrada.value)),
                              ],
                            ),
                          ),
                        const SizedBox(height: 4),
                        Text(
                          'Total Yape: ${Moneda.formatear(_yapeMonto())} | Asignado: ${Moneda.formatear(_sumaDistribucion())}',
                          style: TextStyle(color: c.label, fontSize: 12),
                        ),
                      ],
                    ),
                  ),
              ]),
              const SizedBox(height: 12),
            ],
            _seccion('Desglose del Crédito', [
              for (var i = 0; i < _conceptos.length; i++) _conceptoVista(i),
              OutlinedButton.icon(
                onPressed: _agregarConcepto,
                icon: const Icon(Icons.add),
                label: const Text('Agregar concepto'),
              ),
            ]),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _guardando ? null : _guardar,
              child: _guardando
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(
                        strokeWidth: 2,
                        color: Colors.white,
                      ),
                    )
                  : Text(_esEdicion ? 'Guardar Cambios' : 'Crear Crédito'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _conceptoVista(int indice) {
    final c = AppColors.of(context);
    final concepto = _conceptos[indice];
    final tipos = AppScope.of(context).catalogo.tiposConceptoEntrega;
    final tipo = concepto.tipoConcepto;
    final mostrarFoto = tipo == 'Yape' || tipo == 'Efectivo';

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: c.tarjetaSuave,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.borde),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(
                child: DropdownButtonFormField<String>(
                  initialValue: tipo,
                  isExpanded: true,
                  decoration: const InputDecoration(labelText: 'Forma de entrega', isDense: true),
                  items: [
                    for (final opcion in tipos)
                      DropdownMenuItem<String>(
                        value: opcion,
                        child: Text(opcion, overflow: TextOverflow.ellipsis),
                      ),
                  ],
                  validator: (v) => v == null ? 'Selecciona la forma de entrega' : null,
                  onChanged: (valor) => setState(() {
                    concepto.tipoConcepto = valor;
                    if (valor == 'Yape') _sincronizarNombresYape();
                  }),
                ),
              ),
              if (_conceptos.length > 1)
                IconButton(
                  icon: const Icon(Icons.delete_outline),
                  tooltip: 'Quitar',
                  onPressed: () => _quitarConcepto(indice),
                ),
            ],
          ),
          const SizedBox(height: 8),
          TextFormField(
            controller: concepto.montoCtrl,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Monto', isDense: true),
            onChanged: (_) => setState(() {}),
            validator: (v) {
              final n = double.tryParse((v ?? '').trim());
              if (n == null || n < 0) return 'Ingresa el monto';
              return null;
            },
          ),
          if (mostrarFoto) ...[
            const SizedBox(height: 8),
            Row(
              children: [
                InkWell(
                  onTap: () => _tomarFoto(concepto),
                  borderRadius: BorderRadius.circular(10),
                  child: Container(
                    width: 56,
                    height: 56,
                    decoration: BoxDecoration(
                      color: c.tarjeta,
                      borderRadius: BorderRadius.circular(10),
                      border: Border.all(color: c.borde),
                    ),
                    clipBehavior: Clip.antiAlias,
                    child: concepto.fotoPath == null
                        ? Icon(Icons.camera_alt_outlined, color: c.labelTenue)
                        : Image.file(
                            File(concepto.fotoPath!),
                            width: 56,
                            height: 56,
                            fit: BoxFit.cover,
                          ),
                  ),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Text(
                    'Comprobante ${tipo ?? ''} (opcional)',
                    style: TextStyle(color: c.label, fontSize: 13),
                  ),
                ),
                if (concepto.fotoPath != null)
                  IconButton(
                    icon: const Icon(Icons.close, size: 18),
                    tooltip: 'Quitar',
                    onPressed: () => setState(() => concepto.fotoPath = null),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  /// Campo de solo lectura con el resultado calculado (fondo gris del web).
  Widget _campoCalculado(String etiqueta, String valor) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 12),
        decoration: BoxDecoration(
          color: const Color(0xFFC9C9C9),
          borderRadius: BorderRadius.circular(8),
          border: Border.all(color: c.borde),
        ),
        child: Row(
          children: [
            Expanded(
              child: Text(
                etiqueta,
                style: const TextStyle(color: Colors.black54, fontSize: 13),
              ),
            ),
            Text(
              valor,
              style: const TextStyle(
                color: Colors.black,
                fontWeight: FontWeight.w700,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _campoFecha({
    required String etiqueta,
    required DateTime valor,
    required ValueChanged<DateTime> onElegir,
  }) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        onTap: () async {
          final elegida = await showDatePicker(
            context: context,
            initialDate: valor,
            firstDate: DateTime(2020),
            lastDate: DateTime(2100),
          );
          if (elegida != null) onElegir(elegida);
        },
        borderRadius: BorderRadius.circular(8),
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: etiqueta,
            isDense: true,
            suffixIcon: const Icon(Icons.calendar_today_outlined, size: 18),
          ),
          child: Text(
            Fechas.fechaDe(valor),
            style: TextStyle(color: c.texto),
          ),
        ),
      ),
    );
  }

  /// Tarjeta con el titulo de la seccion y sus campos separados.
  Widget _seccion(String titulo, List<Widget> hijos) {
    final c = AppColors.of(context);
    return Container(
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.borde),
      ),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            titulo,
            style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: c.texto),
          ),
          const SizedBox(height: 12),
          for (final hijo in hijos) ...[hijo, const SizedBox(height: 12)],
        ],
      ),
    );
  }
}

/// Resultado de los calculos del credito (Saldo, cuota, cuotas y fechas).
class _Calculos {
  const _Calculos({
    this.saldo,
    this.valorCuota,
    this.numeroCuotas,
    this.vencimiento,
    this.proximoPago,
  });

  final double? saldo;
  final double? valorCuota;
  final int? numeroCuotas;
  final DateTime? vencimiento;
  final DateTime? proximoPago;
}

/// Un item editable del desglose de entrega del credito.
class _ConceptoForm {
  String? tipoConcepto;
  final TextEditingController montoCtrl = TextEditingController();
  String? fotoPath;

  void dispose() => montoCtrl.dispose();
}
