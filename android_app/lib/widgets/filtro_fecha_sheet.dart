import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';

/// Resultado del filtro de fecha: periodo elegido y rango Desde/Hasta.
class FiltroFechaResult {
  const FiltroFechaResult(this.periodo, this.desde, this.hasta);

  final String periodo;
  final DateTime desde;
  final DateTime hasta;
}

/// Hoja inferior "Filtrar por fecha".
///
/// Muestra los periodos rapidos (Hoy, Ayer, Semana actual, Mes actual, Todos,
/// Personalizado) y el rango Desde/Hasta. Es la misma hoja que usa la vista
/// "Abonos", reutilizada para que el filtro de fecha se vea igual en toda la
/// app.
class FiltroFechaSheet extends StatefulWidget {
  const FiltroFechaSheet({
    super.key,
    required this.periodo,
    required this.desde,
    required this.hasta,
  });

  final String periodo;
  final DateTime desde;
  final DateTime hasta;

  @override
  State<FiltroFechaSheet> createState() => _FiltroFechaSheetState();
}

class _FiltroFechaSheetState extends State<FiltroFechaSheet> {
  late String _periodo = widget.periodo;
  late DateTime _desde = widget.desde;
  late DateTime _hasta = widget.hasta;

  static const List<List<String>> _opciones = [
    ['hoy', 'Hoy'],
    ['ayer', 'Ayer'],
    ['semana', 'Semana actual'],
    ['mes', 'Mes actual'],
    ['todos', 'Todos'],
    ['personalizado', 'Personalizado'],
  ];

  void _aplicar(String periodo) {
    final hoy = DateTime.now();
    final d0 = DateTime(hoy.year, hoy.month, hoy.day);
    setState(() {
      _periodo = periodo;
      switch (periodo) {
        case 'ayer':
          _desde = d0.subtract(const Duration(days: 1));
          _hasta = _desde;
          break;
        case 'semana':
          _desde = d0.subtract(Duration(days: d0.weekday - 1));
          _hasta = d0;
          break;
        case 'mes':
          _desde = DateTime(hoy.year, hoy.month, 1);
          _hasta = d0;
          break;
        case 'todos':
          _desde = DateTime(2000);
          _hasta = DateTime(2100);
          break;
        case 'personalizado':
          break;
        default:
          _desde = d0;
          _hasta = d0;
      }
    });
  }

  Future<void> _elegir({required bool esDesde}) async {
    final elegida = await showDatePicker(
      context: context,
      initialDate: esDesde ? _desde : _hasta,
      firstDate: DateTime(2015),
      lastDate: DateTime(2100),
    );
    if (elegida == null) return;
    setState(() {
      _periodo = 'personalizado';
      if (esDesde) {
        _desde = elegida;
        if (_hasta.isBefore(_desde)) _hasta = _desde;
      } else {
        _hasta = elegida;
        if (_desde.isAfter(_hasta)) _desde = _hasta;
      }
    });
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(16, 14, 16, 16),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(
              'Filtrar por fecha',
              style: TextStyle(
                color: c.texto,
                fontSize: 16,
                fontWeight: FontWeight.w800,
              ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final opcion in _opciones)
                  ChoiceChip(
                    label: Text(opcion[1]),
                    selected: _periodo == opcion[0],
                    onSelected: (_) => _aplicar(opcion[0]),
                  ),
              ],
            ),
            const SizedBox(height: 16),
            Row(
              children: [
                Expanded(
                  child: _cajaFecha(
                    context,
                    'Desde',
                    _desde,
                    () => _elegir(esDesde: true),
                  ),
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: _cajaFecha(
                    context,
                    'Hasta',
                    _hasta,
                    () => _elegir(esDesde: false),
                  ),
                ),
              ],
            ),
            const SizedBox(height: 16),
            SizedBox(
              width: double.infinity,
              child: FilledButton(
                onPressed: () => Navigator.pop(
                  context,
                  FiltroFechaResult(_periodo, _desde, _hasta),
                ),
                child: const Text('Aplicar filtro'),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _cajaFecha(
    BuildContext context,
    String etiqueta,
    DateTime fecha,
    VoidCallback onTap,
  ) {
    final c = AppColors.of(context);
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(10),
      child: Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          border: Border.all(color: c.borde),
          borderRadius: BorderRadius.circular(10),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(etiqueta, style: TextStyle(color: c.label, fontSize: 11)),
            const SizedBox(height: 2),
            Text(
              Fechas.fecha(fecha.toIso8601String()),
              style: TextStyle(
                color: c.texto,
                fontWeight: FontWeight.w800,
              ),
            ),
          ],
        ),
      ),
    );
  }
}
