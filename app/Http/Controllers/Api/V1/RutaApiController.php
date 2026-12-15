<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AbonoResource;
use App\Http\Resources\Api\V1\ClienteResource;
use App\Http\Resources\Api\V1\CreditoResource;
use App\Http\Resources\Api\V1\RutaResource;
use App\Http\Resources\Api\V1\YapeClienteResource;
use App\Models\Abonos;
use App\Models\Clientes;
use App\Models\Creditos;
use App\Models\Ruta;
use App\Models\YapeCliente;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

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
     * Descarga previa: creditos de la ruta (con su cliente) para poder
     * registrar abonos sin conexion.
     *
     * Se devuelven TODOS los creditos, no solo los activos: el listado por
     * cliente de la app (pestana Creditos de "Abonos") muestra sus creditos
     * activos y cancelados, igual que el web (`getMobileCreditosList()`).
     */
    public function creditos(Request $request, int $idRuta)
    {
        $this->autorizarRuta($request, $idRuta);

        $creditos = Creditos::query()
            ->where('id_ruta', $idRuta)
            ->with(['cliente', 'usuarioCreador', 'conceptosCredito', 'tipoPago'])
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
     * "Yapes del día" de la ruta (seccion Movimientos de la app).
     *
     * Igual que el listado del web: los yapes registrados a los clientes de la
     * ruta, con el cliente, el nombre de quien yapea, el cobrador, el valor del
     * prestamo y el monto a yapear.
     */
    public function yapes(Request $request, int $idRuta)
    {
        $this->autorizarRuta($request, $idRuta);

        $yapes = YapeCliente::query()
            ->whereHas('cliente', fn ($query) => $query->where('id_ruta', $idRuta))
            ->with(['cliente', 'user'])
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => YapeClienteResource::collection($yapes),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /**
     * Historial de abonos de la ruta, paginado.
     *
     * Se pagina a proposito: una ruta grande puede tener miles de abonos con
     * sus conceptos y serializarlos todos de golpe agota la memoria del
     * servidor (HTTP 500). Con ?since= se obtiene solo lo cambiado.
     */
    public function abonos(Request $request, int $idRuta)
    {
        $this->autorizarRuta($request, $idRuta);

        $porPagina = $this->porPagina($request);
        $pagina = max((int) $request->query('page', 1), 1);

        $query = Abonos::query()
            ->where('id_ruta', $idRuta)
            ->with(['conceptosabonos', 'usuario']);

        if ($since = $this->fecha($request->query('since'))) {
            $query->where('updated_at', '>=', $since);
        }

        if ($idCliente = $request->query('cliente_id')) {
            $query->where('id_cliente', $idCliente);
        }

        $total = (clone $query)->count();

        $abonos = $query
            ->orderByDesc('fecha_pago')
            ->orderByDesc('id_abono')
            ->forPage($pagina, $porPagina)
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => AbonoResource::collection($abonos),
            'page' => $pagina,
            'per_page' => $porPagina,
            'total' => $total,
            'last_page' => max((int) ceil($total / $porPagina), 1),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /**
     * Activa/desactiva el segundo recorrido del credito.
     *
     * Igual que el modal "Confirmar 2do recorrido" del formulario web: guarda
     * el flag en el credito del servidor y devuelve el credito actualizado.
     */
    public function segundoRecorrido(Request $request, int $idCredito)
    {
        $credito = Creditos::findOrFail($idCredito);
        $this->autorizarRuta($request, (int) $credito->id_ruta);

        $nuevo = ! (bool) $credito->segundo_recorrido;
        $credito->segundo_recorrido = $nuevo;
        $credito->save();

        return response()->json([
            'status' => 'success',
            'data' => new CreditoResource($credito->fresh(['cliente', 'usuarioCreador', 'conceptosCredito', 'tipoPago'])),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    private function autorizarRuta(Request $request, int $idRuta): void
    {
        $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();

        abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
    }

    /** Tamano de pagina pedido por el cliente (500 por defecto, tope 1000). */
    private function porPagina(Request $request): int
    {
        return max(min((int) $request->query('per_page', 500), 1000), 1);
    }

    /**
     * Convierte el "since" (ISO 8601) a una fecha comparable con la columna
     * datetime. Si no se puede interpretar se ignora (se devuelve todo).
     */
    private function fecha(?string $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        try {
            return Carbon::parse($valor);
        } catch (Throwable $excepcion) {
            return null;
        }
    }
}
