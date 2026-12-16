import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/theme/web_colors.dart';
import '../core/utils/formatters.dart';
import '../models/dashboard.dart';
import '../state/app_scope.dart';
import 'abonos_page_screen.dart';
import 'clientes_screen.dart';
import 'creditos_screen.dart';

/// Escritorio: replica el widget de la web (FinancialStatsWidget) con las
/// mismas tarjetas y colores, filtrado por la ruta seleccionada.
class DashboardScreen extends StatelessWidget {
  const DashboardScreen({super.key, required this.onSeleccionarRuta});

  final VoidCallback onSeleccionarRuta;

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    if (estado.ruta == null) {
      return _sinRuta(context);
    }

    final data = estado.dashboard;
    if (data == null) {
      // Mientras llegan las metricas se muestra una carga ligera, nunca un
      // spinner que tape toda la pantalla: el menu y la navegacion siguen
      // vivos y la app se puede usar mientras se sincroniza.
      if (estado.cargandoDashboard) return _cargando(context);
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
              Expanded(child: _stat(context, 'POR COBRAR', Moneda.web(data.porCobrar), WebColors.morado)),
              const SizedBox(width: 12),
              Expanded(child: _stat(context, 'PAGOS HOY', Moneda.web(data.pagosHoy), WebColors.morado)),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: [
              Expanded(child: _stat(context, 'Cuotas Hoy', '${data.cuotasHoy}', WebColors.morado)),
              const SizedBox(width: 12),
              Expanded(child: _stat(context, 'Pagadas Hoy', '${data.pagadasHoy}', WebColors.verde)),
            ],
          ),
          const SizedBox(height: 16),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _clientes(context, data)),
                const SizedBox(width: 12),
                Expanded(child: _abonos(context, data)),
              ],
            ),
          ),
          const SizedBox(height: 12),
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Expanded(child: _creditos(context, data)),
                const SizedBox(width: 12),
                Expanded(child: _pagos(context, data)),
              ],
            ),
          ),
        ],
      ),
    );
  }

  // ---------------------------------------------------------------------------
  // Tarjetas
  // ---------------------------------------------------------------------------

  Widget _stat(BuildContext context, String titulo, String valor, Color colorValor) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(
            titulo,
            style: TextStyle(
              color: c.label,
              fontSize: 13,
              fontWeight: FontWeight.w800,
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

  /// Abre la pantalla pedida, igual que el menu lateral: deja el destino como
  /// unica pantalla encima del escritorio (no apila vistas).
  void _abrir(BuildContext context, Widget destino) {
    final navigator = Navigator.of(context);
    navigator.popUntil((ruta) => ruta.isFirst);
    navigator.push(MaterialPageRoute(builder: (_) => destino));
  }

  Widget _clientes(BuildContext context, Dashboard d) {
    return _detalle(
      context,
      borde: WebColors.primary,
      titulo: 'CLIENTES',
      lineas: ['${d.clientesRegistrados} registrados'],
      onTap: () => _abrir(context, const ClientesScreen()),
    );
  }

  Widget _abonos(BuildContext context, Dashboard d) {
    return _detalle(
      context,
      borde: WebColors.verde,
      titulo: 'ABONOS',
      lineas: [
        '${d.abonosRegistrados} registrados',
        '${Moneda.web(d.abonosAbonados)} abonados',
      ],
      onTap: () => _abrir(context, const AbonosPageScreen()),
    );
  }

  Widget _creditos(BuildContext context, Dashboard d) {
    return _detalle(
      context,
      borde: WebColors.indigo,
      titulo: 'CRÉDITOS',
      lineas: [
        '${d.creditosActivos} activos',
        '${Moneda.web(d.creditosOtorgados)} otorgados',
      ],
      onTap: () => _abrir(context, const CreditosScreen()),
    );
  }

  Widget _pagos(BuildContext context, Dashboard d) {
    final c = AppColors.of(context);
    return Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        border: const Border(left: BorderSide(color: WebColors.azul, width: 4)),
      ),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(
            'PAGOS',
            style: TextStyle(
              color: c.texto,
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 6),
          _filaPago(context, 'YAPE:', WebColors.ambar, d.yapeCount, d.yapeSum),
          const SizedBox(height: 4),
          _filaPago(context, 'EFECTIVO:', WebColors.esmeralda, d.efectivoCount, d.efectivoSum),
          const SizedBox(height: 6),
          Divider(height: 1, color: c.borde),
          const SizedBox(height: 4),
          Text(
            'Total: ${Moneda.web(d.pagosTotal)}',
            style: TextStyle(
              color: c.texto,
              fontSize: 12.5,
              fontWeight: FontWeight.bold,
            ),
          ),
        ],
      ),
    );
  }

  Widget _filaPago(BuildContext context, String etiqueta, Color color, int cantidad, double monto) {
    final c = AppColors.of(context);
    return Row(
      mainAxisAlignment: MainAxisAlignment.spaceBetween,
      children: [
        Text(
          etiqueta,
          style: TextStyle(color: color, fontSize: 11.5, fontWeight: FontWeight.w800),
        ),
        Text(
          '$cantidad (${Moneda.web(monto)})',
          style: TextStyle(color: c.label, fontSize: 11.5, fontWeight: FontWeight.w600),
        ),
      ],
    );
  }

  Widget _detalle(
    BuildContext context, {
    required Color borde,
    required String titulo,
    required List<String> lineas,
    VoidCallback? onTap,
  }) {
    final c = AppColors.of(context);
    final tarjeta = Container(
      padding: const EdgeInsets.all(10),
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(12),
        border: Border(left: BorderSide(color: borde, width: 4)),
      ),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Text(
            titulo,
            style: TextStyle(
              color: c.texto,
              fontSize: 16,
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 4),
          for (final linea in lineas)
            Text(
              linea,
              textAlign: TextAlign.center,
              style: TextStyle(
                color: c.label,
                fontSize: 12,
                fontWeight: FontWeight.w600,
                height: 1.3,
              ),
            ),
        ],
      ),
    );

    if (onTap == null) return tarjeta;
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(12),
      child: tarjeta,
    );
  }

  /// Carga ligera mientras llegan las metricas del escritorio.
  Widget _cargando(BuildContext context) {
    final c = AppColors.of(context);
    return ListView(
      padding: const EdgeInsets.fromLTRB(14, 18, 14, 14),
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(4),
          child: const LinearProgressIndicator(minHeight: 4),
        ),
        const SizedBox(height: 18),
        Text(
          'Cargando escritorio…',
          style: TextStyle(color: c.label, fontSize: 13),
        ),
      ],
    );
  }

  /// Ruta elegida pero el servidor aun no devuelve las metricas.
  Widget _sinDatos(BuildContext context) {
    final c = AppColors.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.cloud_off_outlined, size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            Text(
              'No se pudieron cargar los datos del escritorio.',
              textAlign: TextAlign.center,
              style: TextStyle(color: c.label),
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

  Widget _sinRuta(BuildContext context) {
    final c = AppColors.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.route_outlined, size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            Text(
              'Selecciona una ruta para ver el escritorio',
              textAlign: TextAlign.center,
              style: TextStyle(color: c.label),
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
