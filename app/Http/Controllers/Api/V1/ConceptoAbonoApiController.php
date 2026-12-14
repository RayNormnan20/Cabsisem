<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ConceptoAbonoResource;
use App\Models\ConceptoAbono;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * CRUD de "Conceptos de Abonos" (conceptos de caja sin cliente ni credito).
 *
 * Replica el listado del panel web (`ListConceptosAbonos`): solo los conceptos
 * con `id_abono` nulo, filtrados por la ruta seleccionada. Los permisos son los
 * mismos del `ConceptoAbonoPolicy` (Listar/Ver/Crear/Actualizar/Eliminar).
 */
class ConceptoAbonoApiController extends Controller
{
    /**
     * Tipos que el web registra SIN cliente ni credito. Coincide con
     * `getMobileConceptoAbonoTipos()` del panel web.
     *
     * @var array<int, string>
     */
    private const TIPOS_SUELTO = [
        'Otros egresos',
        'Otros ingresos',
        'Abono sobrante cob',
        'Abono faltante cob',
        'Sueldo cobrador',
        'Efectivo CLi. No Regis.',
        'Entrega caja COBRADOR',
        'Abono de Descuento',
        'Entrega E.',
    ];

    /** Lista los conceptos de caja de la ruta (los que no cuelgan de un abono). */
    public function index(Request $request)
    {
        $this->autorizar($request, 'Listar Concepto Abonos');

        $idRuta = (int) $request->query('ruta_id');
        if ($idRuta > 0) {
            $this->autorizarRuta($request, $idRuta);
        }

        $desde = $request->query('desde');
        $hasta = $request->query('hasta');
        $campo = $request->query('tipo_fecha') === 'fecha_concepto' ? 'fecha_concepto' : 'created_at';

        $query = ConceptoAbono::query()
            ->whereNull('id_abono')
            ->with('usuario');

        if ($idRuta > 0) {
            $query->where('id_ruta', $idRuta);
        }

        if ($desde) {
            $query->whereDate($campo, '>=', $desde);
        }

        if ($hasta) {
            $query->whereDate($campo, '<=', $hasta);
        }

        $conceptos = $query
            ->orderByDesc('fecha_concepto')
            ->orderByDesc('id_concepto_abono')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => ConceptoAbonoResource::collection($conceptos),
            'tipos' => self::TIPOS_SUELTO,
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /** Registra un concepto de caja nuevo. */
    public function store(Request $request)
    {
        $this->autorizar($request, 'Crear Concepto Abono');

        $datos = $this->validar($request);
        $this->autorizarRuta($request, (int) $datos['id_ruta']);

        $concepto = ConceptoAbono::create([
            'id_usuario' => $request->user()->id,
            'id_ruta' => (int) $datos['id_ruta'],
            'tipo_concepto' => $datos['tipo_concepto'],
            'referencia' => (string) ($datos['referencia'] ?? ''),
            'fecha_concepto' => $this->fechaConcepto($datos['fecha_concepto'] ?? null),
            'monto' => number_format((float) $datos['monto'], 2, '.', ''),
            'id_caja' => 1,
        ]);

        return response()->json([
            'status' => 'success',
            'data' => new ConceptoAbonoResource($concepto->loadMissing('usuario')),
        ], 201);
    }

    /** Edita un concepto de caja existente. */
    public function update(Request $request, int $idConcepto)
    {
        $concepto = ConceptoAbono::findOrFail($idConcepto);
        $this->autorizar($request, 'Actualizar Concepto Abono');
        $this->autorizarRuta($request, (int) $concepto->id_ruta);
        $this->soloSuelto($concepto);

        $datos = $this->validar($request, false);

        if (isset($datos['tipo_concepto'])) {
            $concepto->tipo_concepto = $datos['tipo_concepto'];
        }
        if (isset($datos['monto'])) {
            $concepto->monto = number_format((float) $datos['monto'], 2, '.', '');
        }
        if (array_key_exists('referencia', $datos)) {
            $concepto->referencia = (string) ($datos['referencia'] ?? '');
        }
        if (! empty($datos['fecha_concepto'])) {
            $concepto->fecha_concepto = $this->fechaConcepto($datos['fecha_concepto']);
        }

        $concepto->save();

        return response()->json([
            'status' => 'success',
            'data' => new ConceptoAbonoResource($concepto->loadMissing('usuario')),
        ]);
    }

    /** Elimina un concepto de caja. */
    public function destroy(Request $request, int $idConcepto)
    {
        $concepto = ConceptoAbono::findOrFail($idConcepto);
        $this->autorizar($request, 'Eliminar Concepto Abono');
        $this->autorizarRuta($request, (int) $concepto->id_ruta);
        $this->soloSuelto($concepto);

        $concepto->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Concepto de abono eliminado.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, bool $completo = true): array
    {
        $obligatorio = $completo ? 'required' : 'sometimes';

        return $request->validate([
            'tipo_concepto' => [$obligatorio, 'string', 'in:' . implode(',', self::TIPOS_SUELTO)],
            'monto' => [$obligatorio, 'numeric', 'gt:0'],
            'id_ruta' => [$obligatorio, 'integer'],
            'referencia' => ['nullable', 'string'],
            'fecha_concepto' => ['nullable'],
        ]);
    }

    private function fechaConcepto(?string $fecha): Carbon
    {
        if ($fecha === null || $fecha === '') {
            return now();
        }

        try {
            return Carbon::parse($fecha)->setTimeFrom(now());
        } catch (Throwable $excepcion) {
            return now();
        }
    }

    /** Solo se editan/eliminan los conceptos de caja (sin abono asociado). */
    private function soloSuelto(ConceptoAbono $concepto): void
    {
        abort_if($concepto->id_abono !== null, 422, 'Este concepto pertenece a un abono.');
    }

    private function autorizar(Request $request, string $permiso): void
    {
        abort_unless($request->user()?->can($permiso), 403, 'No tienes permiso para esta accion.');
    }

    private function autorizarRuta(Request $request, int $idRuta): void
    {
        $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();

        abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
    }
}
