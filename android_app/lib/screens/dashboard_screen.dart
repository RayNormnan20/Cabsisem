import 'package:flutter/material.dart';

import '../core/theme/web_colors.dart';
import '../core/utils/formatters.dart';
import '../models/dashboard.dart';
import '../state/app_scope.dart';

/// Escritorio: replica el widget de la web (FinancialStatsWidget) con las
/// mismas tarjetas y colores, filtrado por la ruta seleccionada.
class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key, required this.onSeleccionarRuta});

  final VoidCallback onSeleccionarRuta;

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    if (estado.ruta == null) {
      return _sinRuta();
    }

    final data = estado.dashboard;
    if (data == null) {
      // Mientras se cargan los datos de la ruta (o la descarga previa) se
      // muestra el progreso, no el estado de error.
      if (estado.cargandoDashboard || estado.descargando) {
        return const Center(child: CircularProgressIndicator());
      }
      return _sinDatos(context);
    }

    return RefreshIndicator(
      onRefresh: () async {
        await estado.descargar();
        await estado.cargarDashboard();
      },
      color: Colors.white,
      backgroundColor: WebColors.panel,
      child: ListView(
        padding: const EdgeInsets.all(14),
        children: [
          Row(
            children: [
              Expanded(child: _stat('POR COBRAR', Moneda.web(data.porCobrar), WebColors.morado)),
              const SizedBox(width: 12),
              Expanded(child: _stat('PAGOS HOY', Moneda.web(data.pagosHoy), WebColors.morado)),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(child: _stat('Cuotas Hoy', '${data.cuotasHoy}', WebColors.morado)),
              const SizedBox(width: 12),
              Expanded(child: _stat('Pagadas Hoy', '${data.pagadasHoy}', WebColors.verde)),
            ],
          ),
          const SizedBox(height: 16),
          Row(
            children: [
              Expanded(child: _clientes(data)),
              const SizedBox(width: 12),
              Expanded(child: _abonos(data)),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(child: _creditos(data)),
              const SizedBox(width: 12),
              Expanded(child: _pagos(data)),
            ],
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjetas
  // ---------------------------------------------------------------------------

  Widget _stat(String titulo, String valor, Color colorValor) {
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: WebColors.panel,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            titulo,
            style: const TextStyle(
              color: WebColors.textoSuave,
              fontSize: 13,
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 6),
          Text(
            valor,
            style: TextStyle(
              color: colorValor,
              fontSize: 20,
              fontWeight: FontWeight.bold,
            ),
          ),
        ],
      ),
    );
  }

  Widget _clientes(Dashboard d) {
    return _detalle(
      borde: WebColors.primary,
      titulo: 'CLIENTES',
      lineas: ['${d.clientesRegistrados} registrados'],
    );
  }

  Widget _abonos(Dashboard d) {
    return _detalle(
      borde: WebColors.verde,
      titulo: 'ABONOS',
      lineas: [
        '${d.abonosRegistrados} registrados',
        '${Moneda.web(d.abonosAbonados)} abonados',
      ],
    );
  }

  Widget _creditos(Dashboard d) {
    return _detalle(
      borde: WebColors.indigo,
      titulo: 'CRÉDITOS',
      lineas: [
        '${d.creditosActivos} activos',
        '${Moneda.web(d.creditosOtorgados)} otorgados',
      ],
    );
  }

  Widget _pagos(Dashboard d) {
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: WebColors.panel,
        borderRadius: BorderRadius.circular(12),
        border: const Border(left: BorderSide(color: WebColors.azul, width: 4)),
      ),
      child: Column(
        children: [
          const Text(
            'PAGOS',
            style: TextStyle(
              color: WebColors.texto,
              fontSize: 15,
              fontWeight: FontWeight.bold,
            ),
          ),
          const SizedBox(height: 6),
          _filaPago('YAPE:', WebColors.ambar, d.yapeCount, d.yapeSum),
          const SizedBox(height: 4),
          _filaPago('EFECTIVO:', WebColors.esmeralda, d.efectivoCount, d.efectivoSum),
          const SizedBox(height: 6),
          const Divider(height: 1, color: WebColors.borde),
          const SizedBox(height: 4),
          Text(
            'Total: ${Moneda.web(d.pagosTotal)}',
            style: const TextStyle(
              color: WebColors.texto,
              fontSize: 11,
              fontWeight: FontWeight.bold,
            ),
          ),
        ],
      ),
    );
  }

  Widget _filaPago(String etiqueta, Color color, int cantidad, double monto) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          etiqueta,
          style: TextStyle(color: color, fontSize: 10, fontWeight: FontWeight.w600),
        ),
        Text(
          '$cantidad (${Moneda.web(monto)})',
          style: const TextStyle(color: WebColors.textoSuave, fontSize: 10),
        ),
      ],
    );
  }

  Widget _detalle({
    required Color borde,
    required String titulo,
    required List<String> lineas,
  }) {
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: WebColors.panel,
        borderRadius: BorderRadius.circular(12),
        border: Border(left: BorderSide(color: borde, width: 4)),
      ),
      child: Column(
        children: [
          Text(
            titulo,
            style: const TextStyle(
              color: WebColors.texto,
              fontSize: 15,
              fontWeight: FontWeight.bold,
            ),
          ),
          const SizedBox(height: 4),
          for (final linea in lineas)
            Text(
              linea,
              textAlign: TextAlign.center,
              style: const TextStyle(color: WebColors.textoTenue, fontSize: 10, height: 1.3),
            ),
        ],
      ),
    );
  }

  /// Ruta elegida pero el servidor aun no devuelve las metricas.
  Widget _sinDatos(BuildContext context) {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.cloud_off_outlined, size: 56, color: WebColors.textoTenue),
            const SizedBox(height: 12),
            const Text(
              'No se pudieron cargar los datos del escritorio.',
              textAlign: TextAlign.center,
              style: TextStyle(color: WebColors.textoSuave),
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: () => AppScope.of(context).cargarDashboard(),
              icon: const Icon(Icons.refresh),
              label: const Text('Reintentar'),
            ),
          ],
        ),
      ),
    );
  }

  Widget _sinRuta() {
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(Icons.route_outlined, size: 56, color: WebColors.textoTenue),
            const SizedBox(height: 12),
            const Text(
              'Selecciona una ruta para ver el escritorio',
              textAlign: TextAlign.center,
              style: TextStyle(color: WebColors.textoSuave),
            ),
            const SizedBox(height: 16),
            FilledButton.icon(
              onPressed: onSeleccionarRuta,
              icon: const Icon(Icons.route),
              label: const Text('Seleccionar ruta'),
            ),
          ],
        ),
      ),
    );
  }
}
