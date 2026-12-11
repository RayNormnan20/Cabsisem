<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ProcesaOperacionesAbono;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AbonoResource;
use App\Models\Abonos;
use App\Services\AbonoService;
use Illuminate\Http\Request;

class AbonoApiController extends Controller
{
    use ProcesaOperacionesAbono;

    public function index(Request $request)
    {
        $user = $request->user();

        $query = Abonos::query()
            ->with(['conceptosabonos', 'cliente'])
            ->whereIn('id_ruta', $user->rutas()->pluck('ruta.id_ruta'));

        if ($idRuta = $request->query('ruta_id')) {
            $query->where('id_ruta', $idRuta);
        }

        if ($idCliente = $request->query('cliente_id')) {
            $query->where('id_cliente', $idCliente);
        }

        if ($idCredito = $request->query('credito_id')) {
            $query->where('id_credito', $idCredito);
        }

        if ($desde = $request->query('desde')) {
            $query->where('fecha_pago', '>=', $desde);
        }

        if ($hasta = $request->query('hasta')) {
            $query->where('fecha_pago', '<=', $hasta);
        }

        $abonos = $query->orderByDesc('fecha_pago')->paginate($request->integer('per_page', 50));

        return AbonoResource::collection($abonos)->additional(['status' => 'success']);
    }

    public function show(Request $request, int $idAbono)
    {
        $abono = Abonos::with(['conceptosabonos', 'cliente'])->findOrFail($idAbono);

        return (new AbonoResource($abono))->additional(['status' => 'success']);
    }

    public function store(Request $request, AbonoService $service)
    {
        $data = $request->validate($this->reglas(true));

        $abono = $this->ejecutarCrear($request->user(), $data, $service);

        return (new AbonoResource($abono))
            ->additional(['status' => 'success'])
            ->response()
            ->setStatusCode(201);
    }

    public function update(Request $request, int $idAbono, AbonoService $service)
    {
        $data = $request->validate($this->reglas(false));

        $abono = $this->ejecutarActualizar($request->user(), $idAbono, $data, $service);

        return (new AbonoResource($abono))->additional(['status' => 'success']);
    }

    public function destroy(Request $request, int $idAbono, AbonoService $service)
    {
        $this->ejecutarEliminar($request->user(), $idAbono, $service);

        return response()->json(['status' => 'success', 'message' => 'Abono eliminado.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function reglas(bool $creando): array
    {
        return [
            'client_uuid' => ['nullable', 'uuid'],
            'id_credito' => [$creando ? 'required' : 'sometimes', 'integer', 'exists:creditos,id_credito'],
            'id_yape_cliente' => ['nullable', 'integer'],
            'fecha_pago' => ['nullable', 'date'],
            'segunda_fecha' => ['nullable', 'date'],
            'monto_abono' => [$creando ? 'required' : 'sometimes', 'numeric', 'min:0.01'],
            'observaciones' => ['nullable', 'string'],
            'es_devolucion' => ['boolean'],
            'coordenadas_gps' => ['nullable', 'array'],
            'conceptos' => [$creando ? 'required' : 'sometimes', 'array', 'min:1'],
            'conceptos.*.tipo_concepto' => ['required_with:conceptos', 'string'],
            'conceptos.*.monto' => ['required_with:conceptos', 'numeric', 'min:0'],
            'conceptos.*.referencia' => ['nullable', 'string'],
            'conceptos.*.foto_comprobante' => ['nullable', 'string'],
            'conceptos.*.foto_comprobante_base64' => ['nullable', 'string'],
        ];
    }
}
