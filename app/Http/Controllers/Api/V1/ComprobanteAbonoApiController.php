<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ComprobanteAbonoResource;
use App\Models\Abonos;
use App\Models\ComprobanteAbono;
use App\Models\LogActividad;
use App\Models\Ruta;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CRUD de "Comprobantes de Abonos" (imagen o PDF enviados al cliente).
 *
 * El dispositivo genera el comprobante al registrar un abono EN EFECTIVO y lo
 * comparte por WhatsApp. Aqui se guarda el registro (y el archivo subido) para
 * poder gestionar desde el web si se envio o no. Los permisos son los mismos de
 * la `ComprobanteAbonoPolicy` (Listar/Ver/Enviar/Actualizar/Eliminar).
 */
class ComprobanteAbonoApiController extends Controller
{
    /** Lista los comprobantes de la ruta indicada. */
    public function index(Request $request)
    {
        $this->autorizar($request, 'Listar Comprobantes Abonos');

        $idRuta = (int) $request->query('ruta_id');
        if ($idRuta > 0) {
            $this->autorizarRuta($request, $idRuta);
        }

        $desde = $request->query('desde');
        $hasta = $request->query('hasta');
        $enviado = $request->query('enviado');
        $formato = $request->query('formato');

        // Con ?since= solo los comprobantes cambiados desde entonces
        // (sincronizacion incremental); sin el se devuelven todos igual que
        // antes. Filtro de solo lectura: no cambia ninguna regla.
        $since = $this->fecha($request->query('since'));

        $query = ComprobanteAbono::query()->with('usuario');

        if ($idRuta > 0) {
            $query->where('id_ruta', $idRuta);
        }

        if ($desde) {
            $query->whereDate('fecha_abono', '>=', $desde);
        }

        if ($hasta) {
            $query->whereDate('fecha_abono', '<=', $hasta);
        }

        if ($enviado !== null && $enviado !== '') {
            $query->where('enviado', filter_var($enviado, FILTER_VALIDATE_BOOLEAN));
        }

        if ($formato) {
            $query->where('formato', $formato);
        }

        if ($since) {
            $query->where('updated_at', '>=', $since);
        }

        $comprobantes = $query
            ->orderByDesc('fecha_abono')
            ->orderByDesc('id_comprobante_abono')
            ->get();

        // Ids que SI existen: permiten borrar los eliminados desde el web en
        // una descarga incremental, sin volver a bajar el listado completo.
        $vigentes = ComprobanteAbono::query()
            ->when($idRuta > 0, fn ($query) => $query->where('id_ruta', $idRuta))
            ->pluck('id_comprobante_abono')
            ->map(fn ($id) => (int) $id)
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => ComprobanteAbonoResource::collection($comprobantes),
            'vigentes' => $vigentes,
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /** Registra un comprobante (idempotente por `client_uuid`). */
    public function store(Request $request)
    {
        $this->autorizar($request, 'Enviar Comprobante Abono');

        $datos = $this->validar($request, true);
        $this->autorizarRuta($request, (int) ($datos['id_ruta'] ?? 0));

        $idAbono = $this->resolverIdAbono($datos);

        // Si el dispositivo reintenta la misma operacion, no se duplica: se
        // actualiza el comprobante ya guardado con ese `client_uuid`.
        $comprobante = null;
        if (! empty($datos['client_uuid'])) {
            $comprobante = ComprobanteAbono::where('client_uuid', $datos['client_uuid'])->first();
        }

        $atributos = $this->atributos($request, $datos, $idAbono);

        if ($comprobante) {
            $comprobante->fill($atributos)->save();
        } else {
            $comprobante = ComprobanteAbono::create($atributos);
        }

        $this->registrarLog('Registró', $comprobante, $request->user()->id);

        return response()->json([
            'status' => 'success',
            'data' => new ComprobanteAbonoResource($comprobante->loadMissing('usuario')),
        ], $comprobante->wasRecentlyCreated ? 201 : 200);
    }

    /** Edita un comprobante (por id o por `client_uuid`). */
    public function update(Request $request, int $idComprobante = 0)
    {
        $comprobante = $this->buscar($request, $idComprobante);

        $this->autorizar($request, 'Actualizar Comprobante Abono');
        $this->autorizarRuta($request, (int) $comprobante->id_ruta);

        $datos = $this->validar($request, false);

        if (isset($datos['id_ruta'])) {
            $comprobante->id_ruta = (int) $datos['id_ruta'];
        }
        if (isset($datos['id_cliente'])) {
            $comprobante->id_cliente = (int) $datos['id_cliente'];
        }
        if (array_key_exists('cliente_nombre', $datos)) {
            $comprobante->cliente_nombre = $datos['cliente_nombre'];
        }
        if (isset($datos['monto'])) {
            $comprobante->monto = number_format((float) $datos['monto'], 2, '.', '');
        }
        if (! empty($datos['fecha_abono'])) {
            $comprobante->fecha_abono = $this->fecha($datos['fecha_abono']);
        }
        if (isset($datos['formato'])) {
            $comprobante->formato = $datos['formato'];
        }
        if (array_key_exists('enviado', $datos)) {
            $comprobante->enviado = (bool) $datos['enviado'];
            $comprobante->fecha_envio = $comprobante->enviado
                ? ($this->fecha($datos['fecha_envio'] ?? null) ?? now())
                : null;
        }
        if (array_key_exists('observaciones', $datos)) {
            $comprobante->observaciones = (string) ($datos['observaciones'] ?? '');
        }
        if (! empty($datos['archivo_base64'])) {
            $ruta = $this->guardarArchivoBase64($datos['archivo_base64']);
            if ($ruta) {
                $comprobante->archivo = $ruta;
            }
        }

        $comprobante->save();

        $this->registrarLog('Editó', $comprobante, $request->user()->id);

        return response()->json([
            'status' => 'success',
            'data' => new ComprobanteAbonoResource($comprobante->loadMissing('usuario')),
        ]);
    }

    /** Elimina un comprobante (por id o por `client_uuid`). */
    public function destroy(Request $request, int $idComprobante = 0)
    {
        $comprobante = $this->buscar($request, $idComprobante);

        $this->autorizar($request, 'Eliminar Comprobante Abono');
        $this->autorizarRuta($request, (int) $comprobante->id_ruta);

        $this->registrarLog('Eliminó', $comprobante, $request->user()->id);

        $comprobante->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Comprobante de abono eliminado.',
        ]);
    }

    /**
     * Busca el comprobante por id o, si el dispositivo aun no conoce el id
     * real (recogido sin conexion), por su `client_uuid`.
     */
    private function buscar(Request $request, int $idComprobante): ComprobanteAbono
    {
        if ($idComprobante > 0) {
            return ComprobanteAbono::findOrFail($idComprobante);
        }

        $uuid = (string) $request->input('client_uuid', '');

        $comprobante = $uuid !== '' ? ComprobanteAbono::where('client_uuid', $uuid)->first() : null;

        if (! $comprobante) {
            throw ValidationException::withMessages([
                'client_uuid' => 'No se encontró el comprobante indicado.',
            ]);
        }

        return $comprobante;
    }

    /**
     * Arma los atributos del comprobante que se van a guardar.
     *
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function atributos(Request $request, array $datos, ?int $idAbono): array
    {
        $enviado = (bool) ($datos['enviado'] ?? false);

        $archivo = null;
        if (! empty($datos['archivo_base64'])) {
            $archivo = $this->guardarArchivoBase64($datos['archivo_base64']);
        }

        return [
            'client_uuid' => $datos['client_uuid'] ?? null,
            'id_abono' => $idAbono,
            'id_cliente' => isset($datos['id_cliente']) ? (int) $datos['id_cliente'] : null,
            'id_ruta' => (int) ($datos['id_ruta'] ?? 0) ?: null,
            'id_usuario' => $request->user()->id,
            'cliente_nombre' => $datos['cliente_nombre'] ?? null,
            'monto' => number_format((float) ($datos['monto'] ?? 0), 2, '.', ''),
            'fecha_abono' => $this->fecha($datos['fecha_abono'] ?? null),
            'formato' => $datos['formato'] ?? 'imagen',
            'archivo' => $archivo,
            'enviado' => $enviado,
            'fecha_envio' => $enviado ? ($this->fecha($datos['fecha_envio'] ?? null) ?? now()) : null,
            'canal' => $datos['canal'] ?? null,
            'observaciones' => isset($datos['observaciones']) ? (string) $datos['observaciones'] : null,
        ];
    }

    /** Resuelve el abono asociado, admitiendo el `client_uuid` del abono. */
    private function resolverIdAbono(array $datos): ?int
    {
        if (! empty($datos['abono_client_uuid'])) {
            $id = Abonos::where('client_uuid', $datos['abono_client_uuid'])->value('id_abono');
            if ($id) {
                return (int) $id;
            }
        }

        return isset($datos['id_abono']) && (int) $datos['id_abono'] > 0
            ? (int) $datos['id_abono']
            : null;
    }

    /** Guarda la imagen o el PDF enviado en base64 y devuelve su ruta. */
    private function guardarArchivoBase64(string $base64): ?string
    {
        $extension = 'png';

        if (preg_match('/^data:([a-zA-Z0-9\/\.\+-]+);base64,/', $base64, $coincidencias)) {
            $tipo = strtolower($coincidencias[1]);
            $extension = match (true) {
                str_contains($tipo, 'pdf') => 'pdf',
                str_contains($tipo, 'jpeg'), str_contains($tipo, 'jpg') => 'jpg',
                str_contains($tipo, 'png') => 'png',
                default => 'png',
            };
            $base64 = substr($base64, strlen($coincidencias[0]));
        }

        $binario = base64_decode($base64, true);

        if ($binario === false) {
            return null;
        }

        $ruta = 'comprobantes/abonos/' . uniqid('comprobante_', true) . '.' . $extension;

        Storage::disk('public')->put($ruta, $binario);

        return $ruta;
    }

    private function fecha(?string $fecha): ?Carbon
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }

        try {
            return Carbon::parse($fecha);
        } catch (Throwable $excepcion) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, bool $completo = true): array
    {
        $obligatorio = $completo ? 'required' : 'sometimes';

        return $request->validate([
            'client_uuid' => ['nullable', 'string'],
            'abono_client_uuid' => ['nullable', 'string'],
            'id_abono' => ['nullable', 'integer'],
            'id_cliente' => ['nullable', 'integer'],
            'id_ruta' => [$obligatorio, 'integer'],
            'cliente_nombre' => ['nullable', 'string'],
            'monto' => [$obligatorio, 'numeric'],
            'fecha_abono' => ['nullable'],
            'formato' => ['nullable', 'in:imagen,pdf'],
            'archivo_base64' => ['nullable', 'string'],
            'enviado' => ['nullable', 'boolean'],
            'fecha_envio' => ['nullable'],
            'canal' => ['nullable', 'string'],
            'observaciones' => ['nullable', 'string'],
        ]);
    }

    /**
     * Registra en el log de actividad la accion realizada sobre el comprobante.
     */
    private function registrarLog(string $accion, ComprobanteAbono $comprobante, int $userId): void
    {
        $rutaNombre = Ruta::query()->where('id_ruta', $comprobante->id_ruta)->value('nombre') ?? 'Ruta desconocida';

        LogActividad::registrar(
            'Comprobantes de Abonos',
            "{$accion} un comprobante de abono ({$comprobante->formato}) del cliente " . ($comprobante->cliente_nombre ?? '') . " de la ruta {$rutaNombre} por S/" . number_format((float) $comprobante->monto, 2),
            [
                'id_comprobante_abono' => $comprobante->id_comprobante_abono,
                'id_abono' => $comprobante->id_abono,
                'id_ruta' => $comprobante->id_ruta,
                'enviado' => (bool) $comprobante->enviado,
                'monto' => (float) $comprobante->monto,
            ],
            $userId
        );
    }

    private function autorizar(Request $request, string $permiso): void
    {
        abort_unless($request->user()?->can($permiso), 403, 'No tienes permiso para esta accion.');
    }

    private function autorizarRuta(Request $request, int $idRuta): void
    {
        if ($idRuta <= 0) {
            return;
        }

        $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();

        abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
    }
}
