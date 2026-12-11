import 'dart:io';

import 'package:image_picker/image_picker.dart';
import 'package:path/path.dart' as p;
import 'package:path_provider/path_provider.dart';

/// Toma o elige la foto del comprobante y la deja dentro de la app.
///
/// La imagen se reduce (calidad/ancho) para que subirla al sincronizar sea
/// rapido incluso con poca senal. El archivo queda guardado hasta que el
/// servidor lo confirme.
class FotoService {
  FotoService._();

  static final ImagePicker _picker = ImagePicker();

  static Future<String?> capturar({bool camara = true}) async {
    final archivo = await _picker.pickImage(
      source: camara ? ImageSource.camera : ImageSource.gallery,
      imageQuality: 70,
      maxWidth: 1280,
    );
    if (archivo == null) return null;

    final carpeta = Directory(
      p.join((await getApplicationDocumentsDirectory()).path, 'comprobantes'),
    );
    if (!await carpeta.exists()) {
      await carpeta.create(recursive: true);
    }

    final destino = p.join(
      carpeta.path,
      'abono_${DateTime.now().millisecondsSinceEpoch}.jpg',
    );
    await File(archivo.path).copy(destino);
    return destino;
  }
}
