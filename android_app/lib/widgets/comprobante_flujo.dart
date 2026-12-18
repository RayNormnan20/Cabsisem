import 'package:flutter/material.dart';

import '../core/services/compartir_service.dart';
import '../core/services/comprobante_service.dart';
import '../core/theme/app_theme.dart';
import '../core/utils/formatters.dart';
import '../models/comprobante_abono.dart';
import '../repositories/comprobante_abono_repository.dart';
import '../state/app_state.dart';

/// Flujo "comprobante de un abono en Efectivo".
///
/// El comprobante se genera y se registra SIEMPRE (queda en el historial y se
/// sube al servidor al sincronizar). Lo unico opcional es el envio: solo
/// cuando [preguntarEnvio] es `true` (opcion "preguntar_comprobante_efectivo"
/// del web) se pregunta si enviarlo y se abre WhatsApp.
///
/// 1. Si [preguntarEnvio], pregunta si se desea enviar y el formato
///    (imagen o PDF); si no, se genera en imagen por defecto sin preguntar.
/// 2. Genera el archivo con cliente, fecha, hora y monto.
/// 3. Si se pidio enviar, abre la hoja nativa de "compartir" (WhatsApp, etc.)
///    y al volver pregunta si se llego a enviar (estado enviado/no enviado).
/// 4. Registra el comprobante y lo deja en cola para el servidor.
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
  bool preguntarEnvio = true,
}) async {
  final fechaAbono = fecha ?? DateTime.now();
  final origen = CompartirService.origenDe(context);

  var formato = ComprobanteService.formatoImagen;
  var compartir = false;

  if (preguntarEnvio) {
    final quiere = await _confirmar(
      context,
      titulo: 'Enviar comprobante',
      mensaje: '¿Deseas enviar el comprobante de ${Moneda.formatear(monto)} '
          'a $clienteNombre?',
      textoSi: 'Enviar',
      textoNo: 'Ahora no',
    );
    if (!context.mounted) return;

    if (quiere == true) {
      final elegido = await _elegirFormato(context);
      if (!context.mounted) return;
      if (elegido != null) {
        formato = elegido;
        compartir = true;
      }
    }
  }

  // 1) Generar el archivo SIEMPRE, para que el comprobante quede registrado.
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

  // 2) Compartir por WhatsApp solo si el cobrador lo pidio.
  var enviado = false;
  if (compartir && context.mounted) {
    await _compartir(
      context,
      archivo: archivo,
      clienteNombre: clienteNombre,
      monto: monto,
      origen: origen,
    );

    if (!context.mounted) return;
    enviado = await _confirmarEnvio(context);
    if (!context.mounted) return;
  }

  // 3) Registrar el comprobante (siempre) y dejarlo en cola para el servidor.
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
      canal: compartir ? 'whatsapp' : null,
    ));
    if (context.mounted) {
      _aviso(
        context,
        enviado ? 'Comprobante registrado como enviado.' : 'Comprobante generado.',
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
