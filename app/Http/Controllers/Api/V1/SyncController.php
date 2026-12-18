<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ProcesaOperacionesAbono;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AbonoResource;
use App\Http\Resources\Api\V1\ComprobanteAbonoResource;
use App\Http\Resources\Api\V1\ConceptoAbonoResource;
use App\Http\Resources\Api\V1\CreditoResource;
use App\Models\Abonos;
use App\Models\ComprobanteAbono;
use App\Models\ConceptoAbono;
use App\Models\Creditos;
use App\Models\LogActividad;
use App\Models\Ruta;
use App\Services\AbonoService;
use Illuminate\Http\JsonResponse;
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
     * Tipos de operacion que puede traer la cola offline del dispositivo.
     *
     * Ademas de los abonos (`crear`/`actualizar`/`eliminar`) y los conceptos
     * de caja (`concepto`), ahora viajan tambien clientes y creditos para que
     * se pueda crear, editar o eliminar sin conexion y se empuje al recuperar
     * la senal.
     *
     * @var array<int, string>
     */
    private const TIPOS_OPERACION = [
        'crear',
        'actualizar',
        'eliminar',
        'concepto',
        'cliente_crear',
        'cliente_actualizar',
        'cliente_eliminar',
        'credito_crear',
        'credito_eliminar',
        'credito_cancelar',
        'credito_renovar',
        'credito_bajo_cuenta',
        'concepto_actualizar',
        'concepto_eliminar',
        'comprobante_crear',
        'comprobante_actualizar',
        'comprobante_eliminar',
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
            'operaciones.*.tipo' => ['required', 'in:' . implode(',', self::TIPOS_OPERACION)],
            'operaciones.*.data' => ['required', 'array'],
        ]);

        $user = $request->user();
        $resultados = [];

        // Mapa de ids temporales (negativos) que el dispositivo creo sin senal
        // -> id real asignado ahora por el servidor. Permite que las operaciones
        // siguientes del MISMO lote (por ejemplo un credito de un cliente que
        // se acaba de crear) apunten al registro correcto.
        $mapaClientes = [];
        $mapaCreditos = [];

        foreach ($data['operaciones'] as $indice => $operacion) {
            $tipo = $operacion['tipo'];
            $datos = $this->remapearIds($operacion['data'], $mapaClientes, $mapaCreditos);

            try {
                $resultado = $this->procesarOperacion($user, $tipo, $datos, $service);

                // Se anota el id real de lo recien creado para remapear las
                // operaciones que vienen despues en el mismo lote.
                $this->registrarIdReal($tipo, $datos, $resultado, $mapaClientes, $mapaCreditos);

                $resultados[] = [
                    'indice' => $indice,
                    'tipo' => $tipo,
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
            ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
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
                ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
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

        // Igual que `abonos_vigentes`, pero para los creditos: solo los ids,
        // para que el dispositivo borre los creditos eliminados desde el web
        // (que dejan de existir en la tabla y por eso no vienen en el pull).
        $creditosVigentes = null;
        if ($pagina === 1 && $idRuta) {
            $creditosVigentes = Creditos::query()
                ->where('id_ruta', $idRuta)
                ->pluck('id_credito')
                ->map(fn ($id) => (int) $id)
                ->values();
        }

        // Comprobantes de abonos enviados al cliente (imagen/PDF). Son pocos
        // (solo los abonos en efectivo que el cobrador decidio enviar), asi que
        // viajan en la primera pagina. `comprobantes_vigentes` permite borrar
        // los que ya no existen (por ejemplo, eliminados desde el web).
        $comprobantes = [];
        $comprobantesVigentes = null;
        if ($pagina === 1) {
            $comprobantes = ComprobanteAbono::query()
                ->when($since, fn ($query) => $query->where('updated_at', '>=', $since))
                ->when($idRuta, fn ($query) => $query->where('id_ruta', $idRuta))
                ->with('usuario')
                ->orderBy('id_comprobante_abono')
                ->get();

            if ($idRuta) {
                $comprobantesVigentes = ComprobanteAbono::query()
                    ->where('id_ruta', $idRuta)
                    ->pluck('id_comprobante_abono')
                    ->map(fn ($id) => (int) $id)
                    ->values();
            }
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
            'creditos_vigentes' => $creditosVigentes,
            'comprobantes' => ComprobanteAbonoResource::collection($comprobantes),
            'comprobantes_vigentes' => $comprobantesVigentes,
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

            // ---- Clientes: se reutiliza el controlador del CRUD directo,
            //      asi valida permisos y reglas EXACTAMENTE igual que el web ----
            case 'cliente_crear':
                return $this->respuestaDe(
                    fn () => (new ClientesApiController())->store($this->peticion($user, $datos))
                );

            case 'cliente_actualizar':
                return $this->respuestaDe(
                    fn () => (new ClientesApiController())->update(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_cliente'] ?? 0)
                    )
                );

            case 'cliente_eliminar':
                return $this->respuestaDe(
                    fn () => (new ClientesApiController())->destroy(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_cliente'] ?? 0)
                    )
                );

            // ---- Creditos ----
            case 'credito_crear':
                return $this->respuestaDe(
                    fn () => (new CreditoApiController())->store($this->peticion($user, $datos))
                );

            case 'credito_eliminar':
                return $this->respuestaDe(
                    fn () => (new CreditoApiController())->destroy(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_credito'] ?? 0)
                    )
                );

            case 'credito_cancelar':
                return $this->respuestaDe(
                    fn () => (new CreditoApiController())->cancelar(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_credito'] ?? 0)
                    )
                );

            case 'credito_renovar':
                return $this->respuestaDe(
                    fn () => (new CreditoApiController())->renovar(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_credito'] ?? 0)
                    )
                );

            case 'credito_bajo_cuenta':
                return $this->respuestaDe(
                    fn () => (new CreditoApiController())->bajoCuenta(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_credito'] ?? 0)
                    )
                );

            // ---- Conceptos de caja (editar / eliminar) ----
            case 'concepto_actualizar':
                return $this->respuestaDe(
                    fn () => (new ConceptoAbonoApiController())->update(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_concepto_abono'] ?? 0)
                    )
                );

            case 'concepto_eliminar':
                return $this->respuestaDe(
                    fn () => (new ConceptoAbonoApiController())->destroy(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_concepto_abono'] ?? 0)
                    )
                );

            // ---- Comprobantes de abonos (imagen/PDF enviados al cliente) ----
            case 'comprobante_crear':
                return $this->respuestaDe(
                    fn () => (new ComprobanteAbonoApiController())->store($this->peticion($user, $datos))
                );

            case 'comprobante_actualizar':
                return $this->respuestaDe(
                    fn () => (new ComprobanteAbonoApiController())->update(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_comprobante_abono'] ?? 0)
                    )
                );

            case 'comprobante_eliminar':
                return $this->respuestaDe(
                    fn () => (new ComprobanteAbonoApiController())->destroy(
                        $this->peticion($user, $datos),
                        (int) ($datos['id_comprobante_abono'] ?? 0)
                    )
                );
        }

        return null;
    }

    /**
     * Sustituye los ids temporales (negativos) que el dispositivo envio por los
     * ids reales que el servidor asigno a los registros creados en este mismo
     * lote. Asi un credito creado sin senal apunta al cliente que tambien se
     * acaba de crear.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<int, int>  $mapaClientes
     * @param  array<int, int>  $mapaCreditos
     * @return array<string, mixed>
     */
    private function remapearIds(array $datos, array $mapaClientes, array $mapaCreditos): array
    {
        if (isset($datos['id_cliente'])) {
            $id = (int) $datos['id_cliente'];
            if ($id < 0 && isset($mapaClientes[$id])) {
                $datos['id_cliente'] = $mapaClientes[$id];
            }
        }

        if (isset($datos['id_credito'])) {
            $id = (int) $datos['id_credito'];
            if ($id < 0 && isset($mapaCreditos[$id])) {
                $datos['id_credito'] = $mapaCreditos[$id];
            }
        }

        return $datos;
    }

    /**
     * Aplica el cambio de ids dentro del lote (cliente o credito recien creado)
     * para las operaciones siguientes.
     *
     * @param  array<string, mixed>  $datos
     * @param  array<string, mixed>|null  $resultado
     * @param  array<int, int>  $mapaClientes
     * @param  array<int, int>  $mapaCreditos
     */
    private function registrarIdReal(string $tipo, array $datos, ?array $resultado, array &$mapaClientes, array &$mapaCreditos): void
    {
        if (! is_array($resultado)) {
            return;
        }

        $temporal = (int) ($datos['temp_id'] ?? 0);

        if ($tipo === 'cliente_crear' && $temporal < 0) {
            $real = (int) ($resultado['id_cliente'] ?? 0);
            if ($real > 0) {
                $mapaClientes[$temporal] = $real;
            }
        }

        if ($tipo === 'credito_crear' && $temporal < 0) {
            $real = (int) ($resultado['id_credito'] ?? 0);
            if ($real > 0) {
                $mapaCreditos[$temporal] = $real;
            }
        }
    }

    /**
     * Ejecuta la accion de un controlador del CRUD directo y devuelve el bloque
     * `data` de su respuesta. Si el controlador respondio con error (por ejemplo
     * un permiso faltante o una regla del web incumplida) se lanza como error de
     * la operacion para que el dispositivo lo marque.
     *
     * @return array<string, mixed>
     */
    private function respuestaDe(callable $accion): array
    {
        $respuesta = $accion();

        if ($respuesta instanceof JsonResponse) {
            $contenido = $respuesta->getData(true);

            if ($respuesta->getStatusCode() >= 400) {
                throw ValidationException::withMessages([
                    'operacion' => (string) ($contenido['message'] ?? 'La operación fue rechazada.'),
                ]);
            }

            $contenido = is_array($contenido) ? $contenido : [];

            return $contenido['data'] ?? $contenido;
        }

        return is_array($respuesta) ? $respuesta : [];
    }

    /**
     * Arma una peticion con los datos de la operacion offline y el usuario
     * autenticado, para poder reutilizar los controladores del CRUD directo.
     *
     * @param  array<string, mixed>  $datos
     */
    private function peticion($user, array $datos): Request
    {
        $peticion = Request::create('/', 'POST', $datos);
        $peticion->setUserResolver(fn () => $user);

        return $peticion;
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
