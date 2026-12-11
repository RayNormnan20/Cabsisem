import 'package:flutter/material.dart';

/// Colores del panel web (Tailwind) para replicar el escritorio y el menu
/// lateral en la app movil.
class WebColors {
  WebColors._();

  // Fondos oscuros (gray-900 / gray-800 / gray-700)
  static const Color fondo = Color(0xFF111827);
  static const Color panel = Color(0xFF1F2937);
  static const Color panelClaro = Color(0xFF374151);
  static const Color borde = Color(0xFF374151);

  // Textos
  static const Color texto = Color(0xFFF9FAFB);
  static const Color textoSuave = Color(0xFFD1D5DB);
  static const Color textoTenue = Color(0xFF9CA3AF);

  // Acentos (Filament / Tailwind 500)
  static const Color primary = Color(0xFF6366F1); // indigo (borde CLIENTES)
  static const Color azul = Color(0xFF3B82F6); // blue (borde PAGOS)
  static const Color verde = Color(0xFF22C55E); // green
  static const Color indigo = Color(0xFF6366F1);
  static const Color morado = Color(0xFFA855F7); // purple-500 (montos)
  static const Color ambar = Color(0xFFEAB308); // yellow-600 (YAPE)
  static const Color esmeralda = Color(0xFF059669); // emerald-600 (EFECTIVO)
  static const Color seleccion = Color(0xFF2563EB); // item activo del menu
}
