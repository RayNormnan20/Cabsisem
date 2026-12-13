import 'package:flutter/material.dart';

import 'web_colors.dart';

/// Colores semanticos de la app resueltos segun el modo (claro / oscuro).
///
/// Las vistas usan esta paleta en vez de colores fijos para que el "modo
/// oscuro" (igual que el del panel web) funcione de forma general en TODAS las
/// pantallas, sin duplicar estilos.
class AppColors {
  AppColors._(this.esOscuro);

  /// True cuando la app esta en modo oscuro.
  final bool esOscuro;

  static AppColors of(BuildContext context) =>
      AppColors._(Theme.of(context).brightness == Brightness.dark);

  // Fondos
  Color get fondo => esOscuro ? const Color(0xFF0B1220) : const Color(0xFFF3F4F6);
  Color get tarjeta => esOscuro ? WebColors.panel : Colors.white;
  Color get tarjetaSuave =>
      esOscuro ? const Color(0xFF111827) : const Color(0xFFF8FAFC);

  // Textos
  Color get texto => esOscuro ? const Color(0xFFF1F5F9) : const Color(0xFF0F172A);
  Color get label => esOscuro ? const Color(0xFF9CA3AF) : const Color(0xFF64748B);
  Color get labelTenue =>
      esOscuro ? const Color(0xFF6B7280) : const Color(0xFF94A3B8);

  // Bordes
  Color get borde => esOscuro ? WebColors.borde : const Color(0xFFE2E8F0);
  Color get bordeFuerte =>
      esOscuro ? const Color(0xFF4B5563) : const Color(0xFFCBD5E1);

  // Acentos (se mantienen iguales en ambos modos)
  Color get azul => const Color(0xFF0EA5E9);
  Color get azulTexto => esOscuro ? const Color(0xFF7DD3FC) : const Color(0xFF0369A1);
  Color get rojo => const Color(0xFFF43F5E);
  Color get verde => const Color(0xFF22C55E);
  Color get morado => const Color(0xFFA855F7);
  Color get ambar => const Color(0xFFEAB308);

  // Controles de formulario
  Color get inputFondo => esOscuro ? const Color(0xFF111827) : Colors.white;

  // Sombra de las tarjetas
  Color get sombra =>
      esOscuro ? const Color(0x66000000) : const Color(0x141F2937);
}

/// Tema visual unico de la app (claro y oscuro).
class AppTheme {
  AppTheme._();

  /// Azul celeste de la marca (el mismo de la vista responsive del web).
  static const Color _celeste = Color(0xFF0EA5E9);
  static const Color _celesteOscuro = Color(0xFF0284C7);

  static ThemeData claro() {
    final esquema = ColorScheme.fromSeed(
      seedColor: _celeste,
      primary: _celesteOscuro,
    );

    return ThemeData(
      useMaterial3: true,
      colorScheme: esquema,
      scaffoldBackgroundColor: const Color(0xFFF4F6F5),
      appBarTheme: AppBarTheme(
        backgroundColor: esquema.primary,
        foregroundColor: esquema.onPrimary,
        centerTitle: false,
        elevation: 0,
      ),
      cardTheme: const CardThemeData(
        elevation: 0,
        margin: EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.all(Radius.circular(14)),
        ),
      ),
      inputDecorationTheme: const InputDecorationTheme(
        filled: true,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.all(Radius.circular(12)),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(52),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      ),
    );
  }

  /// Tema oscuro: replica el "dark mode" del panel web (Tailwind gray-900 /
  /// gray-800) para todas las vistas de la app.
  static ThemeData oscuro() {
    final esquema = ColorScheme.fromSeed(
      seedColor: _celeste,
      brightness: Brightness.dark,
      primary: _celeste,
      surface: WebColors.panel,
    );

    return ThemeData(
      useMaterial3: true,
      brightness: Brightness.dark,
      colorScheme: esquema,
      scaffoldBackgroundColor: const Color(0xFF0B1220),
      appBarTheme: const AppBarTheme(
        backgroundColor: WebColors.panel,
        foregroundColor: WebColors.texto,
        centerTitle: false,
        elevation: 0,
      ),
      cardTheme: const CardThemeData(
        elevation: 0,
        margin: EdgeInsets.symmetric(horizontal: 12, vertical: 6),
        color: WebColors.panel,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.all(Radius.circular(14)),
        ),
      ),
      dialogTheme: const DialogThemeData(
        backgroundColor: WebColors.panel,
        titleTextStyle: TextStyle(
          color: WebColors.texto,
          fontSize: 18,
          fontWeight: FontWeight.w700,
        ),
        contentTextStyle: TextStyle(color: WebColors.textoSuave, fontSize: 14),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        backgroundColor: WebColors.panel,
        surfaceTintColor: Colors.transparent,
      ),
      dividerTheme: const DividerThemeData(color: WebColors.borde),
      inputDecorationTheme: const InputDecorationTheme(
        filled: true,
        fillColor: WebColors.panel,
        border: OutlineInputBorder(
          borderRadius: BorderRadius.all(Radius.circular(12)),
        ),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(52),
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(12),
          ),
        ),
      ),
    );
  }
}
