import 'package:flutter/material.dart';

import '../core/services/compartir_service.dart';
import '../core/services/comprobante_service.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/comprobante_abono.dart';
import '../repositories/comprobante_abono_repository.dart';
import '../state/app_state.dart';

/// Flujo "enviar comprobante de un abono en Efectivo".
///
/// 1. Pregunta si se desea enviar (si la opcion esta activa).
/// 2. Pide el formato (imagen o PDF), genera el archivo con cliente, fecha,
///    hora y monto, y abre la hoja nativa de "compartir" (WhatsApp, etc.).
/// 3. Al volver, pregunta si se llego a enviar: eso queda como estado
///    enviado/no enviado, corregible despues.
Future<void> ofrecerEnviarComprobante(
  BuildContext context, {
  required AppState estado,
  required int idRuta,
  required double monto,
  required String clienteNombre,
  String? clienteCelular,
  int? idAbono,
  String? abonoClientUuid,
  int? idCliente,
  DateTime? fecha,
  String? referencia,
}) async {
  final quiere = await _confirmar(
    context,
    titulo: 'Enviar comprobante',
    mensaje: '¿Deseas enviar el comprobante de ${Moneda.formatear(monto)} '
        'a $clienteNombre?',
    textoSi: 'Enviar',
    textoNo: 'Ahora no',
  );
  if (quiere != true || !context.mounted) return;

  final formato = await _elegirFormato(context);
  if (formato == null || !context.mounted) return;

  final fechaAbono = fecha ?? DateTime.now();
  final origen = CompartirService.origenDe(context);

  final String archivo;
  try {
    archivo = await ComprobanteService.generar(
      formato: formato,
      cliente: clienteNombre,
      monto: monto,
      fecha: fechaAbono,
      cobrador: estado.usuario?.nombreVisible,
      referencia: referencia,
    );
  } catch (_) {
    if (context.mounted) _aviso(context, 'No se pudo generar el comprobante.');
    return;
  }

  if (!context.mounted) return;
  await _compartir(
    context,
    archivo: archivo,
    clienteNombre: clienteNombre,
    monto: monto,
    origen: origen,
  );

  final enviado = await _confirmarEnvio(context);
  if (!context.mounted) return;

  try {
    await estado.registrarComprobante(DatosComprobante(
      idRuta: idRuta,
      monto: monto,
      formato: formato,
      idAbono: idAbono,
      abonoClientUuid: abonoClientUuid,
      idCliente: idCliente,
      clienteNombre: clienteNombre,
      clienteCelular: clienteCelular,
      fechaAbono: fechaAbono,
      archivoLocal: archivo,
      enviado: enviado,
      fechaEnvio: enviado ? DateTime.now() : null,
      canal: 'whatsapp',
    ));
    if (context.mounted) {
      _aviso(
        context,
        enviado
            ? 'Comprobante registrado como enviado.'
            : 'Comprobante registrado como no enviado.',
      );
    }
  } catch (_) {
    if (context.mounted) _aviso(context, 'No se pudo guardar el comprobante.');
  }
}

/// Vuelve a compartir un comprobante ya guardado (por ejemplo, desde la
/// pantalla "Comprobantes de Abonos") y actualiza su estado enviado/no enviado.
Future<void> recompartirComprobante(
  BuildContext context, {
  required AppState estado,
  required ComprobanteAbono comprobante,
}) async {
  final origen = CompartirService.origenDe(context);

  var archivo = comprobante.archivoLocal;
  if (archivo == null || archivo.isEmpty) {
    try {
      archivo = await ComprobanteService.generar(
        formato: comprobante.formato,
        cliente: comprobante.clienteNombre ?? '—',
        monto: comprobante.monto,
        fecha: Fechas.parsear(comprobante.fechaAbono) ?? DateTime.now(),
        cobrador: comprobante.usuarioNombre ?? estado.usuario?.nombreVisible,
      );
    } catch (_) {
      archivo = null;
    }
  }

  if (archivo == null) {
    if (context.mounted) {
      _aviso(context, 'El archivo del comprobante ya no está disponible.');
    }
    return;
  }

  if (!context.mounted) return;
  await _compartir(
    context,
    archivo: archivo,
    clienteNombre: comprobante.clienteNombre ?? '—',
    monto: comprobante.monto,
    origen: origen,
  );

  final enviado = await _confirmarEnvio(context);
  if (!context.mounted) return;

  await estado.actualizarComprobante(
    comprobante.copyWith(
      archivoLocal: archivo,
      enviado: enviado,
      fechaEnvio: enviado
          ? (comprobante.fechaEnvio ?? DateTime.now().toIso8601String())
          : null,
      canal: enviado ? 'whatsapp' : comprobante.canal,
    ),
  );
}

// -----------------------------------------------------------------------------
// Auxiliares
// -----------------------------------------------------------------------------

Future<void> _compartir(
  BuildContext context, {
  required String archivo,
  required String clienteNombre,
  required double monto,
  Rect? origen,
}) async {
  try {
    await CompartirService.compartirArchivo(
      archivo,
      texto: 'Comprobante de pago a $clienteNombre por ${Moneda.formatear(monto)}.',
      asunto: 'Comprobante de pago',
      origen: origen,
    );
  } catch (_) {
    if (context.mounted) {
      _aviso(context, 'No se pudo abrir el menú para compartir.');
    }
  }
}

Future<bool?> _confirmar(
  BuildContext context, {
  required String titulo,
  required String mensaje,
  required String textoSi,
  required String textoNo,
}) {
  return showDialog<bool>(
    context: context,
    builder: (_) => AlertDialog(
      title: Text(titulo),
      content: Text(mensaje),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: Text(textoNo),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, true),
          child: Text(textoSi),
        ),
      ],
    ),
  );
}

Future<String?> _elegirFormato(BuildContext context) {
  final c = AppColors.of(context);
  return showDialog<String>(
    context: context,
    builder: (_) => SimpleDialog(
      title: const Text('Formato del comprobante'),
      children: [
        SimpleDialogOption(
          onPressed: () => Navigator.pop(context, ComprobanteService.formatoImagen),
          child: Row(
            children: [
              Icon(Icons.image_outlined, color: c.azulTexto),
              const SizedBox(width: 12),
              const Text('Imagen (PNG)'),
            ],
          ),
        ),
        SimpleDialogOption(
          onPressed: () => Navigator.pop(context, ComprobanteService.formatoPdf),
          child: Row(
            children: [
              Icon(Icons.picture_as_pdf_outlined, color: c.rojo),
              const SizedBox(width: 12),
              const Text('PDF'),
            ],
          ),
        ),
      ],
    ),
  );
}

Future<bool> _confirmarEnvio(BuildContext context) async {
  final resultado = await showDialog<bool>(
    context: context,
    builder: (_) => AlertDialog(
      title: const Text('¿Se envió el comprobante?'),
      content: const Text(
        'Marca "Sí" si ya lo enviaste al cliente por WhatsApp. '
        'Si no, quedará registrado como no enviado y podrás corregirlo después.',
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: const Text('No'),
        ),
        FilledButton(
          onPressed: () => Navigator.pop(context, true),
          child: const Text('Sí, enviado'),
        ),
      ],
    ),
  );
  return resultado ?? false;
}

void _aviso(BuildContext context, String mensaje) {
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mensaje)));
}
