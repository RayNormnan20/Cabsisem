import 'dart:convert';

import '../core/config/app_config.dart';
import '../core/network/api_client.dart';
import '../core/storage/preferences.dart';
import '../models/catalogo.dart';

/// Descarga y cachea los catalogos (metodos de pago, conceptos, formas pago).
class CatalogoRepository {
  CatalogoRepository(this._api, this._prefs);

  final ApiClient _api;
  final Preferences _prefs;

  /// Descarga los catalogos del servidor y los deja guardados para uso offline.
  Future<Catalogo> descargar() async {
    final respuesta = await _api.get(Endpoints.catalogos);
    final mapa = respuesta as Map;
    final catalogo = Catalogo.fromJson(mapa['data'] as Map);

    await _prefs.setCatalogosJson(jsonEncode(catalogo.toJson()));
    return catalogo;
  }

  /// Catalogo guardado localmente (o uno minimo por defecto).
  Catalogo local() {
    final json = _prefs.catalogosJson;
    if (json == null || json.isEmpty) return Catalogo.vacio;
    try {
      return Catalogo.fromJson(jsonDecode(json) as Map);
    } catch (_) {
      return Catalogo.vacio;
    }
  }

  /// Cuentas Yape del dia (frescas) para el selector "Nombre Yape del Dia".
  Future<List<YapeOpcion>> descargarYapeOpciones() async {
    final respuesta = await _api.get(Endpoints.yapeOpciones);
    final lista = (respuesta as Map)['data'] as List? ?? const [];
    return lista.whereType<Map>().map((e) => YapeOpcion.fromJson(e)).toList();
  }
}
