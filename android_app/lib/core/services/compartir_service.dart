import 'package:flutter/widgets.dart';
import 'package:share_plus/share_plus.dart';

/// Comparte archivos con el menu nativo del celular.
///
/// La app NO envia nada por si sola: abre la hoja de "compartir" del sistema y
/// el cobrador elige WhatsApp (u otra app). Por eso, al volver, se le pregunta
/// si lo llego a enviar para guardar el estado enviado/no enviado.
class CompartirService {
  CompartirService._();

  /// Abre la hoja de compartir con el archivo [ruta]. Devuelve cuando el
  /// usuario cierra la hoja (no significa que lo haya enviado).
  static Future<void> compartirArchivo(
    String ruta, {
    String? texto,
    String? asunto,
    Rect? origen,
  }) async {
    await Share.shareXFiles(
      [XFile(ruta)],
      text: texto,
      subject: asunto,
      sharePositionOrigin: origen,
    );
  }

  /// Calcula el rectangulo de origen (necesario en iPad) a partir del widget.
  static Rect? origenDe(BuildContext context) {
    final caja = context.findRenderObject();
    if (caja is RenderBox && caja.hasSize) {
      return caja.localToGlobal(Offset.zero) & caja.size;
    }
    return null;
  }
}
