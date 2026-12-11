<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AbonoResource;
use App\Http\Resources\Api\V1\ClienteResource;
use App\Http\Resources\Api\V1\CreditoResource;
use App\Http\Resources\Api\V1\RutaResource;
use App\Models\Abonos;
use App\Models\Clientes;
use App\Models\Creditos;
use App\Models\Ruta;
use Illuminate\Http\Request;

class RutaApiController extends Controller
{
    public function index(Request $request)
    {
        return response()->json([
            'status' => 'success',
            'data' => RutaResource::collection($request->user()->rutas()->get()),
        ]);
    }

    /**
     * Descarga previa: creditos activos (con su cliente) de la ruta para
     * poder registrar abonos sin conexion.
     */
    public function creditos(Request $request, int $idRuta)
    {
        $this->autorizarRuta($request, $idRuta);

        $creditos = Creditos::query()
            ->where('id_ruta', $idRuta)
            ->where('saldo_actual', '>', 0)
            ->with('cliente')
            ->get();

        return response()->json([
            'status' => 'success',
            'ruta' => new RutaResource(Ruta::findOrFail($idRuta)),
            'data' => CreditoResource::collection($creditos),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /**
     * Clientes de la ruta (seccion Clientes de la app).
     */
    public function clientes(Request $request, int $idRuta)
    {
        $this->autorizarRuta($request, $idRuta);

        $clientes = Clientes::query()
            ->where('id_ruta', $idRuta)
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => ClienteResource::collection($clientes),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /**
     * Historial de abonos de la ruta. Con ?since= se obtiene solo lo cambiado.
     */
    public function abonos(Request $request, int $idRuta)
    {
        $this->autorizarRuta($request, $idRuta);

        $query = Abonos::query()
            ->where('id_ruta', $idRuta)
            ->with('conceptosabonos');

        if ($since = $request->query('since')) {
            $query->where('updated_at', '>=', $since);
        }

        if ($idCliente = $request->query('cliente_id')) {
            $query->where('id_cliente', $idCliente);
        }

        return response()->json([
            'status' => 'success',
            'data' => AbonoResource::collection($query->orderByDesc('fecha_pago')->get()),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    private function autorizarRuta(Request $request, int $idRuta): void
    {
        $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();

        abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
    }
}
