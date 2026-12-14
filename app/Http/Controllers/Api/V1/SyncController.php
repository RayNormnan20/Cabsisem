<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ProcesaOperacionesAbono;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AbonoResource;
use App\Http\Resources\Api\V1\ConceptoAbonoResource;
use App\Http\Resources\Api\V1\CreditoResource;
use App\Models\Abonos;
use App\Models\ConceptoAbono;
use App\Models\Creditos;
use App\Models\LogActividad;
use App\Models\Ruta;
use App\Services\AbonoService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Throwable;

class SyncController extends Controller
{
    use ProcesaOperacionesAbono;

    /**
     * Tipos de concepto que se registran SIN cliente ni credito (conceptos de
     * caja). Coinciden con `getMobileConceptoAbonoTipos()` del panel web.
     *
     * @var array<int, string>
     */
    private const TIPOS_CONCEPTO_SUELTO = [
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

    /**
     * Recibe la cola de operaciones que el dispositivo genero sin conexion
     * y las aplica en orden. Cada operacion se procesa de forma independiente
     * para que un error no descarte el resto.
     */
    public function push(Request $request, AbonoService $service)
    {
        $data = $request->validate([
            'operaciones' => ['required', 'array', 'min:1'],
            'operaciones.*.tipo' => ['required', 'in:crear,actualizar,eliminar,concepto'],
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

        // Lista ligera con los ids de abonos que SI existen en la ruta. El
        // dispositivo la compara con los que tiene guardados y borra los que
        // ya no estan (por ejemplo, los eliminados desde el web). Es una sola
        // columna indexada, no una consulta larga, asi que puede viajar en
        // cada sincronizacion sin frenar el registro de abonos.
        $abonosVigentes = null;
        if ($pagina === 1 && $idRuta) {
            $abonosVigentes = Abonos::query()
                ->where('id_ruta', $idRuta)
                ->pluck('id_abono')
                ->map(fn ($id) => (int) $id)
                ->values();
        }

        return response()->json([
            'status' => 'success',
            'server_time' => now()->toIso8601String(),
            'abonos' => AbonoResource::collection($abonos),
            'abonos_page' => $pagina,
            'abonos_per_page' => $porPagina,
            'abonos_total' => $totalAbonos,
            'abonos_last_page' => max((int) ceil($totalAbonos / $porPagina), 1),
            'abonos_vigentes' => $abonosVigentes,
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

            case 'concepto':
                $concepto = $this->ejecutarCrearConcepto($user, $datos);

                return (new ConceptoAbonoResource($concepto))->resolve();
        }

        return null;
    }

    /**
     * Registra un concepto de caja SIN cliente ni credito.
     *
     * Son los tipos que el web crea desde `submitMobileConceptoAbono()`
     * ("Otros egresos", "Sueldo cobrador", "Entrega E.", etc.): se guarda un
     * [ConceptoAbono] suelto (`id_abono` nulo) asociado a la ruta, sin tocar
     * ningun credito. Asi el dispositivo puede registrar esos movimientos sin
     * un cliente seleccionado, igual que el panel web.
     *
     * @param  \App\Models\User  $user
     * @param  array<string, mixed>  $datos
     */
    private function ejecutarCrearConcepto($user, array $datos): ConceptoAbono
    {
        $tipo = (string) ($datos['tipo_concepto'] ?? '');

        if (! in_array($tipo, self::TIPOS_CONCEPTO_SUELTO, true)) {
            throw ValidationException::withMessages([
                'tipo_concepto' => 'El tipo de concepto no se puede registrar sin cliente.',
            ]);
        }

        $monto = (float) ($datos['monto'] ?? 0);

        if ($monto <= 0) {
            throw ValidationException::withMessages([
                'monto' => 'El monto debe ser mayor a 0.',
            ]);
        }

        $idRuta = (int) ($datos['id_ruta'] ?? 0);

        if ($idRuta <= 0 || ! $user->rutas()->where('ruta.id_ruta', $idRuta)->exists()) {
            throw ValidationException::withMessages([
                'id_ruta' => 'La ruta indicada no es valida para este usuario.',
            ]);
        }

        $ruta = Ruta::find($idRuta);

        if ($ruta && $ruta->estaCerradaParaRegistrar()) {
            throw ValidationException::withMessages([
                'id_ruta' => 'La ruta esta cerrada. No se pueden registrar abonos en este horario.',
            ]);
        }

        // Igual que el web: si llega una fecha se le pone la hora actual; si no,
        // se usa el momento del registro.
        $fecha = $datos['fecha_concepto'] ?? null;
        $fechaConcepto = ($fecha !== null && $fecha !== '')
            ? Carbon::parse($fecha)->setTimeFrom(now())
            : now();

        $concepto = ConceptoAbono::create([
            'id_usuario' => $user->id,
            'id_ruta' => $idRuta,
            'tipo_concepto' => $tipo,
            'referencia' => (string) ($datos['referencia'] ?? ''),
            'fecha_concepto' => $fechaConcepto,
            'monto' => number_format($monto, 2, '.', ''),
            'id_caja' => 1,
        ]);

        LogActividad::registrar(
            'Conceptos de Abonos',
            "Creó un concepto de abono ({$tipo}) de la ruta " . ($ruta->nombre ?? 'Ruta desconocida') . ' por S/' . number_format($monto, 2),
            [
                'id_concepto_abono' => $concepto->id_concepto_abono,
                'id_ruta' => $idRuta,
                'tipo_concepto' => $tipo,
                'monto' => $monto,
                'referencia' => (string) ($datos['referencia'] ?? ''),
                'fecha_concepto' => $fechaConcepto->toDateTimeString(),
            ],
            $user->id
        );

        return $concepto;
    }
}
