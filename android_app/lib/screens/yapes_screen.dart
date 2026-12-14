import 'package:flutter/material.dart';

import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/yape_cliente.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';

/// "Yapes del día": replica el listado del web.
///
/// Mismas columnas (Cliente, Nombre Yape, Cobrador, Préstamo, Por Yapear y
/// Fecha de Registro), búsqueda por cliente/nombre/cobrador, filtro "Recientes"
/// (últimos 7 días) y filtro por ruta. Se lee de la base local, descargada con
/// la ruta igual que Clientes y Créditos.
class YapesScreen extends StatefulWidget {
  const YapesScreen({super.key});

  @override
  State<YapesScreen> createState() => _YapesScreenState();
}

class _YapesScreenState extends State<YapesScreen> {
  final _busqueda = TextEditingController();

  List<YapeCliente> _datos = const [];
  int? _idRuta;

  /// Filtro "Recientes" del web: solo los registrados en los últimos 7 días.
  bool _soloRecientes = false;

  // Para recargar la lista cuando termina una descarga o sincronizacion en
  // segundo plano, de modo que los datos recien bajados aparezcan solos.
  bool _descargandoPrev = false;
  bool _sincronizandoPrev = false;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    final estado = AppScope.of(context);
    final idActual = estado.ruta?.idRuta;

    if (_idRuta != idActual) {
      // Cambio de ruta: se recarga con los yapes de la ruta nueva, sin dejar
      // los de la ruta anterior.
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

  @override
  void dispose() {
    _busqueda.dispose();
    super.dispose();
  }

  /// Lee los yapes del almacen local sin bloquear la pantalla con un spinner.
  /// Si falla, se conserva lo que ya estaba en memoria.
  Future<void> _cargar() async {
    try {
      final lista = await AppScope.of(context).yapesDeRuta();
      if (!mounted) return;
      setState(() => _datos = lista);
    } catch (_) {
      // Se mantiene la lista anterior.
    }
  }

  Future<void> _recargar() async {
    await _cargar();
  }

  @override
  Widget build(BuildContext context) {
    final estado = AppScope.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Yapes del día'),
        actions: [
          ChipRuta(onCambio: () async {
            if (mounted) await _recargar();
          }),
          const SizedBox(width: 4),
          const BotonSync(),
          const BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'yapes'),
      body: Column(
        children: [
          if (estado.descargando) const LinearProgressIndicator(),
          if (estado.avisoSync != null)
            Container(
              width: double.infinity,
              color: const Color(0xFFFFF3E0),
              padding: const EdgeInsets.all(12),
              child: Text(estado.avisoSync!,
                  style: const TextStyle(color: Color(0xFF8D4E00))),
            ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 12, 12, 4),
            child: TextField(
              controller: _busqueda,
              onChanged: (_) => setState(() {}),
              decoration: const InputDecoration(
                hintText: 'Buscar por cliente, nombre o cobrador',
                prefixIcon: Icon(Icons.search),
                isDense: true,
              ),
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(12, 0, 12, 4),
            child: Align(
              alignment: Alignment.centerLeft,
              child: FilterChip(
                label: const Text('Recientes (últimos 7 días)'),
                selected: _soloRecientes,
                onSelected: (valor) => setState(() => _soloRecientes = valor),
              ),
            ),
          ),
          Expanded(child: _cuerpo(context)),
        ],
      ),
    );
  }

  Widget _cuerpo(BuildContext context) {
    final filtro = _busqueda.text.trim().toLowerCase();
    final lista = _datos.where((y) {
      if (_soloRecientes && !_esReciente(y)) return false;
      if (filtro.isEmpty) return true;
      final cliente = (y.clienteNombre ?? '').toLowerCase();
      final nombre = (y.nombre ?? '').toLowerCase();
      final cobrador = (y.cobrador ?? '').toLowerCase();
      return cliente.contains(filtro) ||
          nombre.contains(filtro) ||
          cobrador.contains(filtro);
    }).toList();

    if (lista.isEmpty) return _vacio(context, _datos.isEmpty);

    return RefreshIndicator(
      onRefresh: () async {
        await AppScope.of(context).descargar();
        if (mounted) await _recargar();
      },
      child: ListView.builder(
        padding: const EdgeInsets.fromLTRB(10, 0, 10, 20),
        itemCount: lista.length,
        itemBuilder: (context, indice) => _tarjeta(context, lista[indice]),
      ),
    );
  }

  bool _esReciente(YapeCliente yape) {
    final fecha = Fechas.parsear(yape.createdAt);
    if (fecha == null) return false;
    return fecha.isAfter(DateTime.now().subtract(const Duration(days: 7)));
  }

  Widget _tarjeta(BuildContext context, YapeCliente yape) {
    final c = AppColors.of(context);
    final cliente = (yape.clienteNombre ?? '').trim();

    return Card(
      margin: const EdgeInsets.symmetric(vertical: 6),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Container(
            padding: const EdgeInsets.fromLTRB(14, 10, 10, 10),
            decoration: BoxDecoration(
              color: c.tarjetaSuave,
              borderRadius: const BorderRadius.vertical(top: Radius.circular(12)),
            ),
            child: Row(
              children: [
                Expanded(
                  child: Text(
                    cliente.isEmpty ? 'Sin cliente asignado' : cliente,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: TextStyle(
                      color: c.texto,
                      fontSize: 15,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
                Container(
                  padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                  decoration: BoxDecoration(
                    color: const Color(0xFFE0F2FE),
                    borderRadius: BorderRadius.circular(999),
                  ),
                  child: const Text(
                    'YAPE',
                    style: TextStyle(
                      color: Color(0xFF075985),
                      fontSize: 11,
                      fontWeight: FontWeight.w800,
                    ),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 10, 14, 12),
            child: Column(
              children: [
                _detalle(context, 'Nombre Yape', yape.nombre ?? '---'),
                _detalle(context, 'Cobrador', yape.cobrador ?? '---'),
                _detalle(context, 'Préstamo', Moneda.formatear(yape.valor)),
                _detalle(context, 'Por Yapear', Moneda.formatear(yape.monto)),
                _detalle(context, 'Fecha Registro', Fechas.fechaHora(yape.createdAt)),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _detalle(BuildContext context, String etiqueta, String valor) {
    final c = AppColors.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 3),
      child: Row(
        children: [
          Text(
            etiqueta,
            style: TextStyle(
                color: c.label, fontSize: 13, fontWeight: FontWeight.w600),
          ),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              valor,
              textAlign: TextAlign.right,
              style: TextStyle(
                color: c.texto,
                fontSize: 13,
                fontWeight: FontWeight.w800,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _vacio(BuildContext context, bool sinDatos) {
    final c = AppColors.of(context);
    return Center(
      child: Padding(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            Icon(Icons.account_balance_wallet_outlined,
                size: 56, color: c.labelTenue),
            const SizedBox(height: 12),
            Text(
              sinDatos
                  ? 'No hay yapes descargados.\nToca "Descargar datos de la ruta".'
                  : 'Sin resultados para los filtros aplicados.',
              textAlign: TextAlign.center,
              style: TextStyle(color: c.labelTenue),
            ),
          ],
        ),
      ),
    );
  }
}
