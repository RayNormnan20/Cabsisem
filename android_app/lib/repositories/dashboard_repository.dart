import '../core/config/app_config.dart';
import '../core/network/api_client.dart';
import '../models/dashboard.dart';

/// Metricas del escritorio (dashboard) que se piden al servidor por ruta.
class DashboardRepository {
  DashboardRepository(this._api);

  final ApiClient _api;

  Future<Dashboard> cargar(int idRuta) async {
    final respuesta = await _api.get(Endpoints.dashboard, query: {'ruta_id': idRuta});
    final data = (respuesta as Map)['data'] as Map;
    return Dashboard.fromJson(data);
  }
}
