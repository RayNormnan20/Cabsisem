import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../core/services/foto_service.dart';
import '../core/utils/formatters.dart';
import '../models/abono.dart';
import '../models/credito.dart';
import '../repositories/abono_repository.dart';
import '../state/app_scope.dart';

/// Formulario para crear o editar un abono.
///
/// Guarda en el telefono al instante (funciona sin senal) y la sincronizacion
/// se ocupa despues de subirlo al servidor.
class AbonoFormScreen extends StatefulWidget {
  const AbonoFormScreen({super.key, required this.credito, this.abono});

  final Credito credito;

  /// Si viene, la pantalla trabaja en modo edicion.
  final Abono? abono;

  @override
  State<AbonoFormScreen> createState() => _AbonoFormScreenState();
}

class _AbonoFormScreenState extends State<AbonoFormScreen> {
  final _formulario = GlobalKey<FormState>();

  late final TextEditingController _monto;
  late final TextEditingController _referencia;
  late final TextEditingController _observaciones;

  late DateTime _fecha;
  late bool _devolucion;
  String? _tipoConcepto;
  String? _fotoPath;

  bool _primero = true;
  bool _guardando = false;
  String? _error;

  bool get _esEdicion => widget.abono != null;

  @override
  void initState() {
    super.initState();
    final original = widget.abono;
    final concepto = original?.primerConcepto;

    _monto = TextEditingController(text: original == null ? '' : Moneda.plano(original.montoAbono));
    _referencia = TextEditingController(text: concepto?.referencia ?? '');
    _observaciones = TextEditingController(text: original?.observaciones ?? '');
    _fecha = original?.fechaPago ?? DateTime.now();
    _devolucion = original?.esDevolucion ?? false;
    _fotoPath = concepto?.fotoLocalPath;
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (!_primero) return;
    _primero = false;

    final disponibles = AppScope.of(context).catalogo.tiposConceptoAbono;
    _tipoConcepto = widget.abono?.primerConcepto?.tipoConcepto ??
        (disponibles.isEmpty ? 'Efectivo' : disponibles.first);
  }

  @override
  void dispose() {
    _monto.dispose();
    _referencia.dispose();
    _observaciones.dispose();
    super.dispose();
  }

  List<String> get _tipos {
    final base = List<String>.from(AppScope.of(context).catalogo.tiposConceptoAbono);
    if (base.isEmpty) base.addAll(const ['Efectivo', 'Yape']);
    final actual = _tipoConcepto;
    if (actual != null && !base.contains(actual)) base.add(actual);
    return base;
  }

  double get _saldoDisponible {
    final original = widget.abono;
    final base = widget.credito.saldoActual;
    if (original != null && !original.esDevolucion) return base + original.montoAbono;
    return base;
  }

  Future<void> _elegirFecha() async {
    final elegida = await showDatePicker(
      context: context,
      initialDate: _fecha,
      firstDate: DateTime(2020),
      lastDate: DateTime(2100),
    );
    if (elegida == null) return;
    setState(() {
      _fecha = DateTime(elegida.year, elegida.month, elegida.day, _fecha.hour, _fecha.minute);
    });
  }

  Future<void> _elegirHora() async {
    final elegida = await showTimePicker(
      context: context,
      initialTime: TimeOfDay.fromDateTime(_fecha),
    );
    if (elegida == null) return;
    setState(() {
      _fecha = DateTime(_fecha.year, _fecha.month, _fecha.day, elegida.hour, elegida.minute);
    });
  }

  Future<void> _elegirFoto({required bool camara}) async {
    final ruta = await FotoService.capturar(camara: camara);
    if (ruta != null && mounted) {
      setState(() => _fotoPath = ruta);
    }
  }

  Future<void> _guardar() async {
    if (!_formulario.currentState!.validate()) return;

    final monto = double.parse(_monto.text.replaceAll(',', '.'));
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
    final datos = DatosAbono(
      idCredito: widget.credito.idCredito,
      idCliente: widget.credito.idCliente,
      idRuta: widget.credito.idRuta,
      monto: monto,
      fechaPago: _fecha,
      tipoConcepto: _tipoConcepto ?? 'Efectivo',
      referencia: _referencia.text.trim().isEmpty ? null : _referencia.text.trim(),
      fotoLocalPath: _fotoPath,
      observaciones: _observaciones.text.trim().isEmpty ? null : _observaciones.text.trim(),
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
      appBar: AppBar(title: Text(_esEdicion ? 'Editar abono' : 'Nuevo abono')),
      body: Form(
        key: _formulario,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            _cliente(),
            const SizedBox(height: 16),
            _filaFecha(),
            const SizedBox(height: 16),
            TextFormField(
              controller: _monto,
              keyboardType: const TextInputType.numberWithOptions(decimal: true),
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9.,]'))],
              decoration: InputDecoration(
                labelText: 'Monto del abono',
                prefixText: 'S/ ',
                helperText: 'Saldo disponible: ${Moneda.formatear(_saldoDisponible)}',
              ),
              validator: (valor) {
                final monto = double.tryParse((valor ?? '').replaceAll(',', '.'));
                if (monto == null || monto <= 0) return 'Ingresa un monto valido';
                return null;
              },
            ),
            const SizedBox(height: 16),
            DropdownButtonFormField<String>(
              initialValue: _tipoConcepto,
              decoration: const InputDecoration(labelText: 'Tipo de concepto (metodo de pago)'),
              items: _tipos
                  .map((tipo) => DropdownMenuItem(value: tipo, child: Text(tipo)))
                  .toList(),
              onChanged: (valor) => setState(() => _tipoConcepto = valor),
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _referencia,
              decoration: const InputDecoration(
                labelText: 'Referencia (nro. de operacion)',
                prefixIcon: Icon(Icons.tag),
              ),
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _observaciones,
              maxLines: 2,
              decoration: const InputDecoration(
                labelText: 'Observaciones',
                prefixIcon: Icon(Icons.notes),
              ),
            ),
            const SizedBox(height: 8),
            SwitchListTile(
              value: _devolucion,
              onChanged: (valor) => setState(() => _devolucion = valor),
              title: const Text('Es devolucion'),
              subtitle: const Text('No descuenta del saldo del credito'),
            ),
            const SizedBox(height: 8),
            _seccionFoto(),
            if (_error != null) ...[
              const SizedBox(height: 16),
              Container(
                padding: const EdgeInsets.all(12),
                decoration: BoxDecoration(
                  color: const Color(0xFFFDECEA),
                  borderRadius: BorderRadius.circular(10),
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
              ),
            ],
            const SizedBox(height: 24),
            FilledButton.icon(
              onPressed: _guardando ? null : _guardar,
              icon: _guardando
                  ? const SizedBox(
                      width: 18,
                      height: 18,
                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                    )
                  : const Icon(Icons.save_outlined),
              label: Text(_guardando ? 'Guardando...' : 'Guardar abono'),
            ),
            const SizedBox(height: 8),
            const Text(
              'El abono queda guardado en el telefono al instante. Si no hay senal, se subira al sincronizar.',
              textAlign: TextAlign.center,
              style: TextStyle(fontSize: 12, color: Colors.black54),
            ),
          ],
        ),
      ),
    );
  }

  Widget _cliente() {
    return Card(
      margin: EdgeInsets.zero,
      child: ListTile(
        leading: const CircleAvatar(
          backgroundColor: Color(0xFF0B5D2E),
          child: Icon(Icons.person, color: Colors.white),
        ),
        title: Text(
          widget.credito.clienteNombre ?? 'Credito #${widget.credito.idCredito}',
          style: const TextStyle(fontWeight: FontWeight.bold),
        ),
        subtitle: Text('Saldo actual: ${Moneda.formatear(widget.credito.saldoActual)}'),
      ),
    );
  }

  Widget _filaFecha() {
    return Row(
      children: [
        Expanded(
          child: OutlinedButton.icon(
            onPressed: _elegirFecha,
            icon: const Icon(Icons.calendar_today, size: 18),
            label: Text(Fechas.fechaDe(_fecha)),
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: OutlinedButton.icon(
            onPressed: _elegirHora,
            icon: const Icon(Icons.access_time, size: 18),
            label: Text(TimeOfDay.fromDateTime(_fecha).format(context)),
          ),
        ),
      ],
    );
  }

  Widget _seccionFoto() {
    final path = _fotoPath ?? widget.abono?.primerConcepto?.fotoLocalPath;
    final url = widget.abono?.primerConcepto?.fotoUrl;

    Widget contenido;
    if (path != null && File(path).existsSync()) {
      contenido = Image.file(File(path), height: 160, fit: BoxFit.cover);
    } else if (url != null) {
      contenido = Image.network(
        url,
        height: 160,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => const Text('Comprobante ya registrado en el servidor'),
      );
    } else {
      contenido = const SizedBox(
        height: 90,
        child: Center(child: Text('Sin comprobante')),
      );
    }

    return Card(
      margin: EdgeInsets.zero,
      child: Padding(
        padding: const EdgeInsets.all(12),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Foto del comprobante (opcional)',
                style: TextStyle(fontWeight: FontWeight.bold)),
            const SizedBox(height: 8),
            ClipRRect(
              borderRadius: BorderRadius.circular(10),
              child: SizedBox(width: double.infinity, child: contenido),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _elegirFoto(camara: true),
                    icon: const Icon(Icons.photo_camera_outlined, size: 18),
                    label: const Text('Camara'),
                  ),
                ),
                const SizedBox(width: 8),
                Expanded(
                  child: OutlinedButton.icon(
                    onPressed: () => _elegirFoto(camara: false),
                    icon: const Icon(Icons.photo_library_outlined, size: 18),
                    label: const Text('Galeria'),
                  ),
                ),
                if (path != null)
                  IconButton(
                    tooltip: 'Quitar foto',
                    onPressed: () => setState(() => _fotoPath = null),
                    icon: const Icon(Icons.close),
                  ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}
