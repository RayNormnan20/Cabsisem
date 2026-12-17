import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';
import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;

import '../utils/formatters.dart';

/// Genera el comprobante de un abono en Efectivo como **imagen (PNG)** o
/// **PDF**, con los datos que pide el cobrador: cliente, fecha, hora y monto.
///
/// El archivo queda guardado en el telefono (carpeta privada de la app) y su
/// ruta se guarda en el comprobante local; al compartirlo se abre el menu
/// nativo del celular (WhatsApp, etc.). No se sube nada aqui: la subida al
/// servidor la hace [SyncService] cuando hay conexion.
class ComprobanteService {
  ComprobanteService._();

  /// Nombre que aparece en la cabecera del comprobante.
  static const String empresa = 'CABSISEM';

  static const String formatoImagen = 'imagen';
  static const String formatoPdf = 'pdf';

  static Future<Directory> _carpeta() async {
    final dir = Directory(
      p.join((await getApplicationDocumentsDirectory()).path, 'comprobantes_enviados'),
    );
    if (!await dir.exists()) {
      await dir.create(recursive: true);
    }
    return dir;
  }

  /// Genera el comprobante en el formato pedido y devuelve su ruta local.
  static Future<String> generar({
    required String formato,
    required String cliente,
    required double monto,
    required DateTime fecha,
    String? cobrador,
    String? referencia,
  }) {
    if (formato == formatoPdf) {
      return _generarPdf(
        cliente: cliente,
        monto: monto,
        fecha: fecha,
        cobrador: cobrador,
        referencia: referencia,
      );
    }
    return _generarImagen(
      cliente: cliente,
      monto: monto,
      fecha: fecha,
      cobrador: cobrador,
      referencia: referencia,
    );
  }

  // ---------------------------------------------------------------------------
  // Imagen (PNG)
  // ---------------------------------------------------------------------------

  static Future<String> _generarImagen({
    required String cliente,
    required double monto,
    required DateTime fecha,
    String? cobrador,
    String? referencia,
  }) async {
    const double ancho = 720;
    const double alto = 1040;

    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder, const Rect.fromLTWH(0, 0, ancho, alto));

    // Fondo blanco.
    canvas.drawRect(
      const Rect.fromLTWH(0, 0, ancho, alto),
      Paint()..color = const Color(0xFFFFFFFF),
    );

    // Cabecera oscura.
    canvas.drawRect(
      const Rect.fromLTWH(0, 0, ancho, 190),
      Paint()..color = const Color(0xFF0F172A),
    );

    void dibujar(
      String texto,
      double y, {
      double size = 30,
      Color color = const Color(0xFF0F172A),
      FontWeight peso = FontWeight.w500,
      TextAlign align = TextAlign.left,
    }) {
      final painter = TextPainter(
        text: TextSpan(
          text: texto,
          style: TextStyle(fontSize: size, color: color, fontWeight: peso),
        ),
        textDirection: TextDirection.ltr,
        textAlign: align,
      )..layout(maxWidth: ancho, minWidth: ancho);
      painter.paint(canvas, Offset(0, y));
    }

    dibujar(empresa, 46, size: 52, color: const Color(0xFFFFFFFF),
        peso: FontWeight.w800, align: TextAlign.center);
    dibujar('COMPROBANTE DE PAGO', 120, size: 26,
        color: const Color(0xFF93C5FD), align: TextAlign.center);

    // Filas de datos.
    final x = 56.0;
    var y = 240.0;

    void fila(String etiqueta, String valor, {bool destacado = false}) {
      final painter = TextPainter(
        text: TextSpan(
          text: etiqueta,
          style: const TextStyle(
            fontSize: 22,
            color: Color(0xFF64748B),
            fontWeight: FontWeight.w600,
          ),
        ),
        textDirection: TextDirection.ltr,
      )..layout();
      painter.paint(canvas, Offset(x, y));

      final valorPainter = TextPainter(
        text: TextSpan(
          text: valor,
          style: TextStyle(
            fontSize: destacado ? 42 : 30,
            color: destacado ? const Color(0xFF16A34A) : const Color(0xFF0F172A),
            fontWeight: destacado ? FontWeight.w800 : FontWeight.w600,
          ),
        ),
        textDirection: TextDirection.ltr,
        textAlign: TextAlign.right,
      )..layout(maxWidth: ancho - 112, minWidth: ancho - 112);
      valorPainter.paint(canvas, Offset(x, y + (destacado ? 30 : 26)));
      y += destacado ? 110 : 84;
    }

    fila('CLIENTE', cliente.isEmpty ? '—' : cliente);
    fila('FECHA', Fechas.fechaDe(fecha));
    fila('HORA', _hora(fecha));
    fila('MONTO', Moneda.formatear(monto), destacado: true);

    if (cobrador != null && cobrador.isNotEmpty) {
      fila('COBRADOR', cobrador);
    }
    if (referencia != null && referencia.isNotEmpty) {
      fila('REFERENCIA', referencia);
    }

    // Separador y pie.
    canvas.drawRect(
      Rect.fromLTWH(x, y + 10, ancho - 112, 2),
      Paint()..color = const Color(0xFFE2E8F0),
    );

    dibujar('Comprobante generado desde la app móvil',
        alto - 70, size: 20, color: const Color(0xFF94A3B8), align: TextAlign.center);

    final imagen = await recorder.endRecording().toImage(ancho.toInt(), alto.toInt());
    final bytes = await imagen.toByteData(format: ui.ImageByteFormat.png);

    final carpeta = await _carpeta();
    final archivo = File(
      p.join(carpeta.path, 'comprobante_${fecha.millisecondsSinceEpoch}.png'),
    );
    await archivo.writeAsBytes(bytes!.buffer.asUint8List(), flush: true);
    return archivo.path;
  }

  // ---------------------------------------------------------------------------
  // PDF
  // ---------------------------------------------------------------------------

  static Future<String> _generarPdf({
    required String cliente,
    required double monto,
    required DateTime fecha,
    String? cobrador,
    String? referencia,
  }) async {
    final documento = pw.Document();

    documento.addPage(
      pw.Page(
        pageFormat: PdfPageFormat.a5,
        margin: const pw.EdgeInsets.all(32),
        build: (contexto) {
          return pw.Column(
            crossAxisAlignment: pw.CrossAxisAlignment.stretch,
            children: [
              pw.Container(
                padding: const pw.EdgeInsets.symmetric(vertical: 20),
                decoration: pw.BoxDecoration(
                  color: const PdfColor.fromInt(0xFF0F172A),
                  borderRadius: pw.BorderRadius.circular(8),
                ),
                child: pw.Column(
                  children: [
                    pw.Text(empresa,
                        style: pw.TextStyle(
                          fontSize: 26,
                          fontWeight: pw.FontWeight.bold,
                          color: const PdfColor.fromInt(0xFFFFFFFF),
                        )),
                    pw.SizedBox(height: 4),
                    pw.Text('COMPROBANTE DE PAGO',
                        style: pw.TextStyle(
                          fontSize: 14,
                          color: const PdfColor.fromInt(0xFF93C5FD),
                        )),
                  ],
                ),
              ),
              pw.SizedBox(height: 24),
              _filaPdf('Cliente', cliente.isEmpty ? '—' : cliente),
              _filaPdf('Fecha', Fechas.fechaDe(fecha)),
              _filaPdf('Hora', _hora(fecha)),
              if (cobrador != null && cobrador.isNotEmpty)
                _filaPdf('Cobrador', cobrador),
              if (referencia != null && referencia.isNotEmpty)
                _filaPdf('Referencia', referencia),
              pw.SizedBox(height: 12),
              pw.Divider(),
              pw.SizedBox(height: 8),
              pw.Row(
                mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
                children: [
                  pw.Text('MONTO PAGADO',
                      style: pw.TextStyle(
                        fontSize: 14,
                        fontWeight: pw.FontWeight.bold,
                        color: const PdfColor.fromInt(0xFF64748B),
                      )),
                  pw.Text(Moneda.formatear(monto),
                      style: pw.TextStyle(
                        fontSize: 22,
                        fontWeight: pw.FontWeight.bold,
                        color: const PdfColor.fromInt(0xFF16A34A),
                      )),
                ],
              ),
              pw.Spacer(),
              pw.Center(
                child: pw.Text('Comprobante generado desde la app móvil',
                    style: pw.TextStyle(
                      fontSize: 10,
                      color: const PdfColor.fromInt(0xFF94A3B8),
                    )),
              ),
            ],
          );
        },
      ),
    );

    final bytes = await documento.save();
    final carpeta = await _carpeta();
    final archivo = File(
      p.join(carpeta.path, 'comprobante_${fecha.millisecondsSinceEpoch}.pdf'),
    );
    await archivo.writeAsBytes(bytes, flush: true);
    return archivo.path;
  }

  static pw.Widget _filaPdf(String etiqueta, String valor) {
    return pw.Padding(
      padding: const pw.EdgeInsets.symmetric(vertical: 6),
      child: pw.Row(
        mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
        crossAxisAlignment: pw.CrossAxisAlignment.start,
        children: [
          pw.Text(etiqueta,
              style: pw.TextStyle(
                fontSize: 12,
                color: const PdfColor.fromInt(0xFF64748B),
              )),
          pw.SizedBox(width: 12),
          pw.Expanded(
            child: pw.Text(valor,
                textAlign: pw.TextAlign.right,
                style: pw.TextStyle(
                  fontSize: 13,
                  fontWeight: pw.FontWeight.bold,
                )),
          ),
        ],
      ),
    );
  }

  static String _hora(DateTime fecha) {
    final local = fecha.toLocal();
    return '${local.hour.toString().padLeft(2, '0')}:${local.minute.toString().padLeft(2, '0')}';
  }
}
