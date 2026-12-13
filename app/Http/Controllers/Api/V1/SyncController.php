<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ProcesaOperacionesAbono;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AbonoResource;
use App\Http\Resources\Api\V1\CreditoResource;
use App\Models\Abonos;
use App\Models\Creditos;
use App\Services\AbonoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class SyncController extends Controller
{
    use ProcesaOperacionesAbono;

    /**
     * Recibe la cola de operaciones que el dispositivo genero sin conexion
     * y las aplica en orden. Cada operacion se procesa de forma independiente
     * para que un error no descarte el resto.
     */
    public function push(Request $request, AbonoService $service)
    {
        $data = $request->validate([
            'operaciones' => ['required', 'array', 'min:1'],
            'operaciones.*.tipo' => ['required', 'in:crear,actualizar,eliminar'],
            'operaciones.*.data' => ['required', 'array'],
        ]);

        $user = $request->user();
        $resultados = [];

        foreach ($data['operaciones'] as $indice => $operacion) {
            $datos = $operacion['data'];

            try {
                $resultado = $this->procesarOperacion($user, $operacion['tipo'], $datos, $service);

                $resultados[] = [
                    'indice' => $indice,
                    'tipo' => $operacion['tipo'],
                    'client_uuid' => $datos['client_uuid'] ?? null,
                    'status' => 'ok',
                    'data' => $resultado,
                ];
            } catch (ValidationException $excepcion) {
                $resultados[] = [
                    'indice' => $indice,
                    'tipo' => $operacion['tipo'],
                    'client_uuid' => $datos['client_uuid'] ?? null,
                    'status' => 'error',
                    'message' => $excepcion->getMessage(),
                    'errors' => $excepcion->errors(),
                ];
            } catch (Throwable $excepcion) {
                $resultados[] = [
                    'indice' => $indice,
                    'tipo' => $operacion['tipo'],
                    'client_uuid' => $datos['client_uuid'] ?? null,
                    'status' => 'error',
                    'message' => $excepcion->getMessage(),
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'resultados' => $resultados,
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /**
     * Descarga incremental: abonos y creditos modificados desde "since".
     *
     * Los abonos se entregan paginados para no agotar la memoria del servidor
     * en la primera sincronizacion (sin "since"). Los creditos, que son mucho
     * menos, viajan solo en la primera pagina.
     */
    public function pull(Request $request)
    {
        $since = $this->fecha($request->query('since'));
        $idRuta = $request->query('ruta_id');
        $porPagina = $this->porPagina($request);
        $pagina = max((int) $request->query('page', 1), 1);

        $abonosQuery = Abonos::query()
            ->when($since, fn ($query) => $query->where('updated_at', '>', $since))
            ->when($idRuta, fn ($query) => $query->where('id_ruta', $idRuta));

        $totalAbonos = (clone $abonosQuery)->count();

        $abonos = $abonosQuery
            ->with(['conceptosabonos', 'usuario'])
            ->orderBy('id_abono')
            ->forPage($pagina, $porPagina)
            ->get();

        $creditos = [];
        if ($pagina === 1) {
            $creditos = Creditos::query()
                ->when($since, fn ($query) => $query->where('updated_at', '>', $since))
                ->when($idRuta, fn ($query) => $query->where('id_ruta', $idRuta))
                ->with(['cliente', 'usuarioCreador', 'conceptosCredito', 'tipoPago'])
                ->get();
        }

        return response()->json([
            'status' => 'success',
            'server_time' => now()->toIso8601String(),
            'abonos' => AbonoResource::collection($abonos),
            'abonos_page' => $pagina,
            'abonos_per_page' => $porPagina,
            'abonos_total' => $totalAbonos,
            'abonos_last_page' => max((int) ceil($totalAbonos / $porPagina), 1),
            'creditos' => CreditoResource::collection($creditos),
        ]);
    }

    /** Tamano de pagina pedido por el cliente (500 por defecto, tope 1000). */
    private function porPagina(Request $request): int
    {
        return max(min((int) $request->query('per_page', 500), 1000), 1);
    }

    /**
     * Convierte el "since" recibido (ISO 8601 del dispositivo) a una fecha que
     * Eloquent pueda comparar contra la columna datetime sin ambiguedades. Si
     * no se puede interpretar se ignora (se devuelve todo).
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

    /**
     * @return array<string, mixed>|null
     */
    private function procesarOperacion($user, string $tipo, array $datos, AbonoService $service): ?array
    {
        switch ($tipo) {
            case 'crear':
                $abono = $this->ejecutarCrear($user, $datos, $service);

                return (new AbonoResource($abono->loadMissing('usuario')))->resolve();

            case 'actualizar':
                $abono = $this->ejecutarActualizar($user, (int) ($datos['id_abono'] ?? 0), $datos, $service);

                return (new AbonoResource($abono->loadMissing('usuario')))->resolve();

            case 'eliminar':
                $this->ejecutarEliminar($user, (int) ($datos['id_abono'] ?? 0), $service);

                return null;
        }

        return null;
    }
}
