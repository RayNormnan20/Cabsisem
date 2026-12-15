import 'package:intl/intl.dart';

/// Formato de montos en soles (S/).
class Moneda {
  Moneda._();

  /// Formato de las vistas moviles del web (`number_format($v, 2)`): miles con
  /// coma y decimales con punto. Ejemplo: "S/ 1,000.00".
  static final NumberFormat _formato = NumberFormat.currency(
    locale: 'en_US',
    symbol: 'S/ ',
    decimalDigits: 2,
  );

  /// Formato del dashboard del web (miles con punto, decimales con coma).
  /// Ejemplo: "S/ 70.907,21".
  static final NumberFormat _web = NumberFormat('#,##0.00', 'de_DE');

  /// Formatea un numero como "S/ 1,234.50". Acepta null.
  static String formatear(num? valor) => _formato.format(valor ?? 0);

  /// Formato identico al del escritorio web: "S/ 70.907,21".
  static String web(num? valor) => 'S/ ${_web.format(valor ?? 0)}';

  /// Texto plano solo con los dos decimales ("1234.50").
  static String plano(num? valor) => (valor ?? 0).toStringAsFixed(2);
}

/// Formatos de fecha usados en pantalla y en la API.
class Fechas {
  Fechas._();

  static final DateFormat _fechaHora = DateFormat('dd/MM/yyyy HH:mm');
  static final DateFormat _soloFecha = DateFormat('dd/MM/yyyy');
  static final DateFormat _apiFecha = DateFormat('yyyy-MM-dd');
  static final DateFormat _apiFechaHora = DateFormat('yyyy-MM-dd HH:mm:ss');

  static DateTime? parsear(String? texto) {
    if (texto == null || texto.isEmpty) return null;
    return DateTime.tryParse(texto);
  }

  static String fechaHora(String? iso) {
    final d = parsear(iso);
    return d == null ? '—' : _fechaHora.format(d.toLocal());
  }

  static String fecha(String? iso) {
    final d = parsear(iso);
    return d == null ? '—' : _soloFecha.format(d.toLocal());
  }

  static String fechaDe(DateTime? d) => d == null ? '—' : _soloFecha.format(d);

  /// Formato esperado por el endpoint (fecha_pago).
  static String paraApi(DateTime d) => _apiFechaHora.format(d);

  /// Formato de fecha simple (yyyy-MM-dd).
  static String paraApiFecha(DateTime d) => _apiFecha.format(d);

  /// Etiqueta corta: "Hoy 14:30", "Ayer 09:05" o "12/03/2026 09:05".
  static String relativa(String? iso) {
    final d = parsear(iso);
    if (d == null) return '—';
    final local = d.toLocal();
    final ahora = DateTime.now();
    final soloDia = DateTime(local.year, local.month, local.day);
    final hoy = DateTime(ahora.year, ahora.month, ahora.day);
    final hora = DateFormat('HH:mm').format(local);

    final diferencia = hoy.difference(soloDia).inDays;
    if (diferencia == 0) return 'Hoy $hora';
    if (diferencia == 1) return 'Ayer $hora';
    return _fechaHora.format(local);
  }
}
