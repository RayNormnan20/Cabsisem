import 'package:flutter/material.dart';

import '../core/network/api_exception.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/concepto_caja.dart';
import '../repositories/concepto_caja_repository.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';

/// "Conceptos de Abonos": conceptos de caja SIN cliente ni credito ("Otros
/// egresos", "Sueldo cobrador", "Entrega E.", etc.).
///
/// Es el port del listado del web (`ListConceptosAbonos`): se pueden registrar,
/// editar y eliminar segun los permisos del rol (`ConceptoAbonoPolicy`). La
/// lectura es local-first y nunca bloquea la pantalla con un spinner.
class ConceptosAbonosScreen extends StatefulWidget {
  const ConceptosAbonosScreen({super.key});

  @override
  State<ConceptosAbonosScreen> createState() => _ConceptosAbonosScreenState();
}

class _ConceptosAbonosScreenState extends State<ConceptosAbonosScreen> {
  List<ConceptoCaja> _datos = const [];
  int? _idRuta;

  /// Periodo del filtro de fecha (igual que el web, "hoy" por defecto).
  String _periodo = 'hoy';

  // Para recargar cuando termina una descarga/sincronizacion en segundo plano.
  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    final idActual = estado.ruta?.idRuta;

    if (_idRuta != idActual) {
      _idRuta = idActual;
      _datos = const [];
      _cargar();
    } else if ((_descargandoPrev && !estado.descargando) ||
        (_sincronizandoPrev && !estado.sincronizando)) {
      _cargar();
    }

    _descargandoPrev = estado.descargando;
    _sincronizandoPrev = estado.sincronizando;
  }

  bool _puede(String permiso) {
    final usuario = AppScope.of(context).usuario;
    if (usuario == null || usuario.permisos.isEmpty) return true;
    return usuario.puede(permiso);
  }

  Future<void> _cargar() async {
    try {
      final lista = await AppScope.of(context).conceptosDeRuta();
      if (!mounted) return;
      setState(() => _datos = lista);
    } catch (_) {
      // Se mantiene lo que ya estaba en memoria.
    }
  }

  Future<void> _refrescar() async {
    try {
      await AppScope.of(context).recargarConceptos();
    } catch (_) {
      // Sin conexion se conserva lo descargado.
    }
    if (mounted) await _cargar();
  }

  // ---------------------------------------------------------------------------
  // Filtro de fecha
  // ---------------------------------------------------------------------------

  (DateTime, DateTime) get _rango {
    final hoy = DateTime.now();
    final d0 = DateTime(hoy.year, hoy.month, hoy.day);
    switch (_periodo) {
      case 'ayer':
        final ayer = d0.subtract(const Duration(days: 1));
        return (ayer, ayer);
      case 'semana':
        return (d0.subtract(Duration(days: d0.weekday - 1)), d0);
      case 'mes':
        return (DateTime(hoy.year, hoy.month, 1), d0);
      case 'todos':
        return (DateTime(2000), DateTime(2100));
      default: // hoy
        return (d0, d0);
    }
  }

  List<ConceptoCaja> get _filtrados {
    final (desde, hasta) = _rango;
    return _datos.where((concepto) {
      final fecha = _fechaDe(concepto.fechaConcepto);
      if (fecha == null) return _periodo == 'todos';
      final dia = DateTime(fecha.year, fecha.month, fecha.day);
      return !dia.isBefore(desde) && !dia.isAfter(hasta);
    }).toList();
  }

  static DateTime? _fechaDe(String? valor) {
    if (valor == null || valor.isEmpty) return null;
    return DateTime.tryParse(valor)?.toLocal();
  }

  // ---------------------------------------------------------------------------
  // Acciones
  // ---------------------------------------------------------------------------

  Future<void> _abrirFormulario({ConceptoCaja? concepto}) async {
    final datos = await showModalBottomSheet<DatosConceptoCajaForm>(
      context: context,
      isScrollControlled: true,
      backgroundColor: AppColors.of(context).tarjeta,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(18)),
      ),
      builder: (_) => _ConceptoFormSheet(concepto: concepto),
    );
    if (datos == null || !mounted) return;

    try {
      if (concepto == null) {
        await AppScope.of(context).crearConceptoCaja(datos);
      } else {
        await AppScope.of(context).actualizarConceptoCaja(concepto.idConceptoAbono, datos);
      }
      if (!mounted) return;
      await _cargar();
    } on ApiException catch (error) {
      if (!mounted) return;
      _aviso(error.esDeRed ? 'Necesitas conexión para guardar el concepto.' : error.message);
    } catch (_) {
      if (mounted) _aviso('No se pudo guardar el concepto.');
    }
  }

  Future<void> _eliminar(ConceptoCaja concepto) async {
    final confirmar = await showDialog<bool>(
      context: context,
      builder: (_) => AlertDialog(
        title: const Text('Eliminar concepto'),
        content: Text(
          '¿Seguro que deseas eliminar "${concepto.tipoConcepto}"'
          ' de ${Moneda.formatear(concepto.monto)}?',
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancelar')),
          FilledButton(onPressed: () => Navigator.pop(context, true), child: const Text('Eliminar')),
        ],
      ),
    );
    if (confirmar != true || !mounted) return;

    try {
      await AppScope.of(context).eliminarConceptoCaja(concepto.idConceptoAbono);
      if (!mounted) return;
      await _cargar();
    } on ApiException catch (error) {
      if (!mounted) return;
      _aviso(error.esDeRed ? 'Necesitas conexión para eliminar el concepto.' : error.message);
    } catch (_) {
      if (mounted) _aviso('No se pudo eliminar el concepto.');
    }
  }

  void _aviso(String mensaje) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mensaje)));
  }

  // ---------------------------------------------------------------------------
  // Build
  // ---------------------------------------------------------------------------

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final puedeCrear = _puede('Crear Concepto Abono');

    return Scaffold(
      backgroundColor: c.fondo,
      appBar: AppBar(
        title: const Text('Conceptos de Abonos'),
        actions: [
          if (puedeCrear)
            IconButton(
              tooltip: 'Registrar concepto',
              icon: const Icon(Icons.add),
              onPressed: () => _abrirFormulario(),
            ),
          ChipRuta(onCambio: () async {
            if (mounted) await _cargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'conceptos'),
      body: Column(
        children: [
          if (AppScope.of(context).descargando) const LinearProgressIndicator(),
          _filtroFecha(c),
          Expanded(child: _cuerpo(c)),
        ],
      ),
    );
  }

  Widget _filtroFecha(AppColors c) {
    const opciones = [
      ['hoy', 'Hoy'],
      ['ayer', 'Ayer'],
      ['semana', 'Semana'],
      ['mes', 'Mes'],
      ['todos', 'Todos'],
    ];
    return SingleChildScrollView(
      scrollDirection: Axis.horizontal,
      padding: const EdgeInsets.fromLTRB(12, 8, 12, 4),
      child: Row(
        children: [
          for (final opcion in opciones)
            Padding(
              padding: const EdgeInsets.only(right: 8),
              child: ChoiceChip(
                label: Text(opcion[1]),
                selected: _periodo == opcion[0],
                onSelected: (_) => setState(() => _periodo = opcion[0]),
              ),
            ),
        ],
      ),
    );
  }

  Widget _cuerpo(AppColors c) {
    final lista = _filtrados;
    if (lista.isEmpty) {
      return RefreshIndicator(
        onRefresh: _refrescar,
        child: ListView(
          children: [
            Padding(
              padding: const EdgeInsets.all(32),
              child: Column(
                children: [
                  Icon(Icons.inventory_2_outlined, size: 56, color: c.labelTenue),
                  const SizedBox(height: 12),
                  Text(
                    _datos.isEmpty
                        ? 'No hay conceptos descargados.\nDesliza para actualizar.'
                        : 'No hay conceptos para el filtro seleccionado.',
                    textAlign: TextAlign.center,
                  ),
                ],
              ),
            ),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _refrescar,
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(12, 4, 12, 20),
        itemCount: lista.length,
        itemBuilder: (_, indice) => _tarjeta(c, lista[indice]),
      ),
    );
  }

  Widget _tarjeta(AppColors c, ConceptoCaja concepto) {
    final puedeEditar = _puede('Actualizar Concepto Abono');
    final puedeEliminar = _puede('Eliminar Concepto Abono');
    final usuario = concepto.usuarioNombre?.trim();

    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: c.borde),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(
                child: Text(
                  concepto.tipoConcepto,
                  style: TextStyle(color: c.texto, fontSize: 15, fontWeight: FontWeight.w800),
                ),
              ),
              Text(
                Moneda.formatear(concepto.monto),
                style: TextStyle(color: c.texto, fontSize: 15, fontWeight: FontWeight.w900),
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            'Fecha: ${Fechas.fechaHora(concepto.fechaConcepto)}',
            style: TextStyle(color: c.label, fontSize: 12),
          ),
          if (usuario != null && usuario.isNotEmpty)
            Text('Usuario: $usuario', style: TextStyle(color: c.label, fontSize: 12)),
          if ((concepto.referencia?.trim().isNotEmpty ?? false))
            Text('Referencia: ${concepto.referencia!.trim()}', style: TextStyle(color: c.label, fontSize: 12)),
          if (puedeEditar || puedeEliminar) ...[
            const SizedBox(height: 10),
            Row(
              children: [
                if (puedeEditar)
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () => _abrirFormulario(concepto: concepto),
                      icon: const Icon(Icons.edit_outlined, size: 18),
                      label: const Text('Editar'),
                    ),
                  ),
                if (puedeEditar && puedeEliminar) const SizedBox(width: 10),
                if (puedeEliminar)
                  Expanded(
                    child: FilledButton.icon(
                      onPressed: () => _eliminar(concepto),
                      style: FilledButton.styleFrom(backgroundColor: c.rojo),
                      icon: const Icon(Icons.delete_outline, size: 18),
                      label: const Text('Eliminar'),
                    ),
                  ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}

/// Formulario (hoja inferior) para registrar/editar un concepto de caja.
class _ConceptoFormSheet extends StatefulWidget {
  const _ConceptoFormSheet({this.concepto});

  final ConceptoCaja? concepto;

  @override
  State<_ConceptoFormSheet> createState() => _ConceptoFormSheetState();
}

class _ConceptoFormSheetState extends State<_ConceptoFormSheet> {
  late String _tipo = widget.concepto?.tipoConcepto ?? tiposConceptoSuelto.first;
  late final TextEditingController _monto =
      TextEditingController(text: widget.concepto == null ? '' : widget.concepto!.monto.toString());
  late final TextEditingController _referencia =
      TextEditingController(text: widget.concepto?.referencia ?? '');
  late DateTime _fecha = _fechaDe(widget.concepto?.fechaConcepto);
  final _formKey = GlobalKey<FormState>();

  static DateTime _fechaDe(String? valor) {
    if (valor == null || valor.isEmpty) return DateTime.now();
    return DateTime.tryParse(valor)?.toLocal() ?? DateTime.now();
  }

  @override
  void dispose() {
    _monto.dispose();
    _referencia.dispose();
    super.dispose();
  }

  Future<void> _elegirFecha() async {
    final elegida = await showDatePicker(
      context: context,
      initialDate: _fecha,
      firstDate: DateTime(2015),
      lastDate: DateTime(2100),
    );
    if (elegida != null) setState(() => _fecha = elegida);
  }

  void _guardar() {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    final monto = double.parse(_monto.text.replaceAll(',', '.').trim());
    Navigator.pop(
      context,
      DatosConceptoCajaForm(
        tipoConcepto: _tipo,
        monto: monto,
        referencia: _referencia.text.trim().isEmpty ? null : _referencia.text.trim(),
        fechaConcepto: _fecha,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final editando = widget.concepto != null;

    return Padding(
      padding: EdgeInsets.only(bottom: MediaQuery.of(context).viewInsets.bottom),
      child: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 16, 16, 16),
          child: Form(
            key: _formKey,
            child: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  editando ? 'Editar concepto' : 'Registrar concepto',
                  style: TextStyle(color: c.texto, fontSize: 16, fontWeight: FontWeight.w800),
                ),
                const SizedBox(height: 14),
                DropdownButtonFormField<String>(
                  value: _tipo,
                  decoration: const InputDecoration(labelText: 'Tipo de concepto', isDense: true),
                  items: [
                    for (final tipo in tiposConceptoSuelto)
                      DropdownMenuItem(value: tipo, child: Text(tipo)),
                  ],
                  onChanged: (valor) => setState(() => _tipo = valor ?? _tipo),
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _monto,
                  keyboardType: const TextInputType.numberWithOptions(decimal: true),
                  decoration: const InputDecoration(labelText: 'Monto', isDense: true),
                  validator: (valor) {
                    final monto = double.tryParse((valor ?? '').replaceAll(',', '.').trim());
                    if (monto == null || monto <= 0) return 'Ingresa un monto mayor a 0.';
                    return null;
                  },
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _referencia,
                  decoration: const InputDecoration(labelText: 'Referencia (opcional)', isDense: true),
                ),
                const SizedBox(height: 12),
                InkWell(
                  onTap: _elegirFecha,
                  borderRadius: BorderRadius.circular(10),
                  child: InputDecorator(
                    decoration: const InputDecoration(labelText: 'Fecha', isDense: true),
                    child: Row(
                      children: [
                        Expanded(child: Text(Fechas.fecha(_fecha.toIso8601String()))),
                        Icon(Icons.calendar_today_outlined, size: 16, color: c.label),
                      ],
                    ),
                  ),
                ),
                const SizedBox(height: 18),
                SizedBox(
                  width: double.infinity,
                  child: FilledButton(
                    onPressed: _guardar,
                    child: Text(editando ? 'Guardar cambios' : 'Registrar'),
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
