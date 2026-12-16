<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\FechaHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CreditoResource;
use App\Models\Abonos;
use App\Models\Clientes;
use App\Models\Concepto;
use App\Models\ConceptoCredito;
use App\Models\Creditos;
use App\Models\LogActividad;
use App\Models\Ruta;
use App\Models\TipoPago;
use App\Models\YapeCliente;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Registro de creditos para la app movil.
 *
 * Replica EXACTAMENTE la logica de la pagina web (CreateCreditos): mismas
 * validaciones (suma del desglose, bloqueo si el cliente tiene saldo pendiente,
 * distribucion Yape estricta), las mismas formulas de calculo (total con
 * interes, numero de cuotas por forma de pago, fechas de vencimiento y proximo
 * pago) y los mismos efectos (conceptos del desglose y cuentas Yape).
 */
class CreditoApiController extends Controller
{
    /**
     * Registra un credito nuevo en la ruta indicada.
     */
    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('Crear Creditos'), 403, 'No tiene permiso para crear créditos.');

        $data = $request->validate($this->reglas());

        $idRuta = (int) $data['id_ruta'];
        $this->autorizarRuta($request, $idRuta);

        $ruta = Ruta::find($idRuta);
        if (! $ruta) {
            abort(404, 'La ruta no existe.');
        }

        if ($ruta->estaCerradaParaRegistrar()) {
            return $this->error('No se puede registrar un crédito cuando la ruta está cerrada.');
        }

        $cliente = Clientes::findOrFail((int) $data['id_cliente']);
        if ((int) $cliente->id_ruta !== $idRuta) {
            return $this->error('El cliente no pertenece a la ruta indicada.');
        }

        // Igual que el web: no se permite crear un credito si el cliente tiene
        // creditos con saldo pendiente (debe cancelar o renovar antes).
        $pendientes = Creditos::where('id_cliente', $cliente->id_cliente)
            ->where('saldo_actual', '>', 0)
            ->get();

        if ($pendientes->count() > 0) {
            $detalles = $pendientes->map(function ($c) {
                $fecha = optional($c->fecha_credito)->format('d/m/Y');
                $saldo = number_format((float) $c->saldo_actual, 2);

                return "ID {$c->id_credito} - Fecha {$fecha} - Saldo S/ {$saldo}";
            })->implode("\n");

            return $this->error(
                "El cliente tiene créditos con saldo pendiente.\n\n{$detalles}\n\nDebe cancelar o renovar antes de crear uno nuevo."
            );
        }

        $conceptos = $data['conceptos'];
        $valorCredito = (float) $data['valor_credito'];

        // La suma del desglose de entrega debe cuadrar con el valor del credito.
        $sumaConceptos = 0.0;
        foreach ($conceptos as $concepto) {
            $sumaConceptos += (float) ($concepto['monto'] ?? 0);
        }

        if (abs($sumaConceptos - $valorCredito) > 0.01) {
            $mensaje = $sumaConceptos < $valorCredito
                ? 'La suma de los montos (S/ ' . number_format($sumaConceptos, 2) . ') es menor al valor del crédito (S/ ' . number_format($valorCredito, 2) . '). Diferencia: S/ ' . number_format($valorCredito - $sumaConceptos, 2)
                : 'La suma de los montos (S/ ' . number_format($sumaConceptos, 2) . ') es mayor al valor del crédito (S/ ' . number_format($valorCredito, 2) . '). Diferencia: S/ ' . number_format($sumaConceptos - $valorCredito, 2);

            return $this->error($mensaje);
        }

        $esAdicional = (bool) ($data['es_adicional'] ?? false);

        $nombresSeleccionados = $esAdicional
            ? ($data['nombre_yape_adicional'] ?? [])
            : ($data['nombre_yape'] ?? []);
        if (is_string($nombresSeleccionados)) {
            $nombresSeleccionados = [$nombresSeleccionados];
        }
        if (! is_array($nombresSeleccionados)) {
            $nombresSeleccionados = [];
        }
        $nombresSeleccionados = array_values(array_filter($nombresSeleccionados, fn ($n) => is_string($n) && trim($n) !== ''));

        $distribucion = $data['distribucion_yape'] ?? [];
        if (! is_array($distribucion)) {
            $distribucion = [];
        }

        // Distribucion Yape estricta: con mas de un nombre la suma debe ser
        // igual al monto del concepto Yape.
        $yapeMonto = 0.0;
        foreach ($conceptos as $concepto) {
            if (($concepto['tipo_concepto'] ?? '') === 'Yape') {
                $yapeMonto = (float) ($concepto['monto'] ?? 0);
                break;
            }
        }

        if (count($nombresSeleccionados) > 1) {
            $sumaDistribucion = 0.0;
            foreach ($distribucion as $monto) {
                $sumaDistribucion += (float) $monto;
            }

            if (empty($distribucion) || abs($sumaDistribucion - $yapeMonto) > 0.01) {
                return $this->error(
                    'La suma asignada por Nombre Yape debe ser igual al monto del concepto Yape (S/ ' . number_format($yapeMonto, 2) . ').'
                );
            }
        }

        $atributos = $this->calcularAtributos($data, $esAdicional);

        $credito = DB::transaction(function () use ($atributos, $cliente, $idRuta, $user, $conceptos, $nombresSeleccionados, $distribucion) {
            $credito = new Creditos();
            $credito->fill($atributos);
            $credito->id_cliente = $cliente->id_cliente;
            $credito->id_ruta = $idRuta;
            $credito->id_usuario_creador = $user->id;
            $credito->save();

            // Desglose de entrega (ConceptoCredito por cada item del formulario).
            foreach ($conceptos as $concepto) {
                ConceptoCredito::create([
                    'id_credito' => $credito->id_credito,
                    'tipo_concepto' => $concepto['tipo_concepto'] ?? null,
                    'monto' => $concepto['monto'] ?? 0,
                    'foto_comprobante' => ! empty($concepto['foto_comprobante_base64'])
                        ? $this->guardarComprobante($concepto['foto_comprobante_base64'], $concepto['tipo_concepto'] ?? null)
                        : ($concepto['foto_comprobante'] ?? null),
                ]);
            }

            $this->registrarYapes($credito, $cliente, $user->id, $nombresSeleccionados, $distribucion);

            return $credito;
        });

        try {
            LogActividad::registrar(
                'Créditos',
                "Registró un nuevo crédito de {$cliente->nombre} {$cliente->apellido} de la ruta {$ruta->nombre}",
                [
                    'credito_id' => $credito->id_credito,
                    'cliente_id' => $credito->id_cliente,
                    'valor_credito' => $credito->valor_credito,
                    'saldo_actual' => $credito->saldo_actual,
                    'fecha_credito' => optional($credito->fecha_credito)->format('Y-m-d'),
                ],
                $user->id
            );
        } catch (\Throwable $e) {
            // El log de actividad no debe romper la creacion del credito.
        }

        $credito->load(['cliente', 'tipoPago', 'usuarioCreador', 'conceptosCredito']);

        return response()->json([
            'status' => 'success',
            'data' => new CreditoResource($credito),
        ], 201);
    }

    /**
     * Elimina un credito replicando la regla del listado web (ListCreditos):
     * no se puede borrar cuando el credito ya tiene abonos registrados.
     */
    public function destroy(Request $request, int $idCredito)
    {
        $user = $request->user();
        abort_unless($user->can('Eliminar Creditos'), 403, 'No tiene permiso para eliminar créditos.');

        $credito = Creditos::findOrFail($idCredito);
        $this->autorizarRuta($request, (int) $credito->id_ruta);

        $ruta = $credito->ruta;
        if ($ruta && $ruta->estaCerradaParaRegistrar()) {
            return $this->error('No se puede eliminar un crédito cuando la ruta está cerrada.');
        }

        if ($credito->abonos()->exists()) {
            return $this->error('Este crédito tiene abonos realizados y no puede ser eliminado.');
        }

        // Igual que el web: eliminar el YapeCliente asociado si existe.
        if ($credito->yapeCliente) {
            $credito->yapeCliente->forceDelete();
        }

        try {
            LogActividad::registrar(
                'Créditos',
                "Eliminó el crédito #{$credito->id_credito} de la ruta " . ($ruta->nombre ?? 'Ruta desconocida'),
                [
                    'credito_id' => $credito->id_credito,
                    'cliente_id' => $credito->id_cliente,
                    'datos_eliminados' => $credito->toArray(),
                ],
                $user->id
            );
        } catch (\Throwable $e) {
            // El log de actividad no debe romper la eliminacion del credito.
        }

        $credito->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Crédito eliminado correctamente.',
        ]);
    }

    /**
     * Cancela un credito replicando CreditoController@cancelar: crea un abono
     * por el saldo actual con concepto "Cancelado" y deja el saldo en cero.
     */
    public function cancelar(Request $request, int $idCredito)
    {
        $user = $request->user();

        $credito = Creditos::findOrFail($idCredito);
        $this->autorizarRuta($request, (int) $credito->id_ruta);

        $respuesta = DB::transaction(function () use ($credito, $user) {
            // Buscar el credito con bloqueo para evitar cancelaciones duplicadas.
            $credito = Creditos::where('id_credito', $credito->id_credito)
                ->lockForUpdate()
                ->firstOrFail();

            $yaTieneCancelacion = Abonos::where('id_credito', $credito->id_credito)
                ->whereHas('conceptosabonos', fn ($q) => $q->where('tipo_concepto', 'Cancelado'))
                ->exists();

            if ($credito->saldo_actual <= 0 || $yaTieneCancelacion) {
                return $this->error('El crédito ya está cancelado.');
            }

            $conceptoAbono = Concepto::where('nombre', 'Abono')->first();
            if (! $conceptoAbono) {
                return $this->error('El concepto "Abono" no existe en la base de datos. Ejecute los seeders.');
            }

            $saldoAnterior = (float) $credito->saldo_actual;

            $abono = Abonos::create([
                'id_credito' => $credito->id_credito,
                'id_cliente' => $credito->id_cliente,
                'id_ruta' => $credito->id_ruta,
                'id_usuario' => $user->id,
                'fecha_pago' => now(),
                'monto_abono' => $saldoAnterior,
                'saldo_anterior' => $saldoAnterior,
                'saldo_posterior' => 0,
                'observaciones' => 'Cancelación de crédito',
                'id_concepto' => $conceptoAbono->id,
                'estado' => true,
                'activar_segundo_recorrido' => false,
            ]);

            $abono->conceptosabonos()->create([
                'id_usuario' => $user->id,
                'tipo_concepto' => 'Cancelado',
                'monto' => $saldoAnterior,
                'referencia' => 'Cancelación de crédito',
                'id_caja' => 1,
            ]);

            $credito->saldo_actual = 0;
            $credito->save();

            LogActividad::registrar(
                'Cancelación de Crédito',
                "Crédito cancelado para cliente: {$credito->cliente->nombre_completo}, Ruta: {$credito->ruta->nombre}, Monto: S/ " . number_format($abono->monto_abono, 2),
                [
                    'tabla_afectada' => 'creditos',
                    'registro_id' => $credito->id_credito,
                    'monto_cancelado' => $abono->monto_abono,
                    'cliente_id' => $credito->id_cliente,
                    'ruta_id' => $credito->id_ruta,
                ],
                $user->id
            );

            return response()->json([
                'status' => 'success',
                'message' => 'Crédito cancelado correctamente.',
                'data' => [
                    'id_credito' => $credito->id_credito,
                    'saldo_anterior' => $saldoAnterior,
                    'saldo_posterior' => 0,
                ],
            ]);
        });

        return $respuesta;
    }

    /**
     * Renueva un credito replicando CreditoController@renovar: paga el saldo
     * del credito original y crea uno nuevo con los valores enviados.
     */
    public function renovar(Request $request, int $idCredito)
    {
        $user = $request->user();

        $credito = Creditos::findOrFail($idCredito);
        $this->autorizarRuta($request, (int) $credito->id_ruta);

        $diasPago = (int) $request->input('dias_plazo');
        if ($diasPago <= 0) {
            return $this->error('Los días de pago deben ser mayor a cero.');
        }

        // Igual que el web: bloquear si el cliente tiene otros creditos con
        // saldo pendiente (el original se excluye porque pasa a saldo 0).
        $pendientes = $this->creditosPendientes((int) $credito->id_cliente, (int) $credito->id_credito);
        if ($pendientes->count() > 0) {
            return $this->error($this->mensajeCreditosPendientes($pendientes));
        }

        $valorCredito = (float) $request->input('valor_credito');
        $porcentajeInteres = (float) $request->input('porcentaje_interes');
        $interesCalculado = ($valorCredito * $porcentajeInteres) / 100;
        $saldoNuevo = $valorCredito + $interesCalculado;
        $cuotaDiaria = round(($valorCredito + $interesCalculado) / $diasPago, 2);
        $descuento = (float) $request->input('descuento', 0);

        if ($descuento > 0 && $descuento > $saldoNuevo) {
            return $this->error('El descuento no puede ser mayor al nuevo saldo.');
        }

        try {
            $nuevoCredito = DB::transaction(function () use ($credito, $request, $user, $diasPago, $valorCredito, $porcentajeInteres, $interesCalculado, $saldoNuevo, $cuotaDiaria, $descuento) {
                $saldoAnterior = (float) $credito->saldo_actual;

                // Crear abono del saldo actual antes de renovar.
                if ($saldoAnterior > 0) {
                    $conceptoRenovacion = Concepto::firstOrCreate(
                        ['nombre' => 'Abono de Renovación'],
                        ['tipo' => 'Ingresos']
                    );

                    $abono = Abonos::create([
                        'id_credito' => $credito->id_credito,
                        'id_cliente' => $credito->id_cliente,
                        'id_ruta' => $credito->id_ruta,
                        'id_usuario' => $user->id,
                        'fecha_pago' => now(),
                        'monto_abono' => $saldoAnterior,
                        'saldo_anterior' => $saldoAnterior,
                        'saldo_posterior' => 0,
                        'observaciones' => 'Abono automático por renovación',
                        'id_concepto' => $conceptoRenovacion->id,
                        'estado' => true,
                        'activar_segundo_recorrido' => false,
                    ]);

                    $abono->conceptosabonos()->create([
                        'id_usuario' => $user->id,
                        'tipo_concepto' => 'Abono de Renovación',
                        'monto' => $saldoAnterior,
                        'referencia' => 'Abono automático por renovación',
                        'id_caja' => 1,
                    ]);

                    // Marcar el credito original como pagado.
                    $credito->saldo_actual = 0;
                    $credito->por_renovar = false;
                    $credito->save();
                }

                // Usar la fecha editada si se proporciona, sino la actual.
                $fechaCredito = $request->input('fecha_credito')
                    ? Carbon::parse($request->input('fecha_credito'))
                    : now();

                $nuevoCredito = new Creditos();
                $nuevoCredito->fill([
                    'id_concepto' => $credito->id_concepto,
                    'forma_pago' => $credito->forma_pago,
                    'orden_cobro' => $credito->orden_cobro,
                    'fecha_credito' => $fechaCredito,
                    'fecha_vencimiento' => $request->input('fecha_vencimiento'),
                    'fecha_proximo_pago' => now()->addDays($diasPago),
                    'valor_credito' => $valorCredito,
                    'porcentaje_interes' => $porcentajeInteres,
                    'valor_cuota' => $cuotaDiaria,
                    'numero_cuotas' => $diasPago,
                    'dias_plazo' => $diasPago,
                    'saldo_actual' => $saldoNuevo,
                    'por_renovar' => false,
                    'descuento_aplicado' => 0,
                    'es_adicional' => false,
                ]);
                $nuevoCredito->id_cliente = $credito->id_cliente;
                $nuevoCredito->id_ruta = $credito->id_ruta;
                $nuevoCredito->id_usuario_creador = $user->id;
                $nuevoCredito->save();

                // Aplicar descuento al nuevo credito si se proporciona.
                if ($descuento > 0) {
                    $nuevoCredito->saldo_actual = $saldoNuevo - $descuento;
                    $nuevoCredito->descuento_aplicado = $descuento;
                    $nuevoCredito->save();
                }

                $this->registrarMediosPago(
                    $nuevoCredito,
                    (array) $request->input('medios_pago', []),
                    (float) $nuevoCredito->valor_credito,
                    false,
                    $user->id
                );

                LogActividad::registrar(
                    'Renovación de Crédito',
                    "Crédito renovado para cliente: {$nuevoCredito->cliente->nombre_completo}. Nuevo crédito creado: #{$nuevoCredito->id_credito}" .
                    ($descuento > 0 ? ", Descuento aplicado: S/ " . number_format($descuento, 2) : ''),
                    [
                        'tabla_afectada' => 'creditos',
                        'registro_id' => $nuevoCredito->id_credito,
                        'descuento_aplicado' => $descuento,
                        'cliente_id' => $nuevoCredito->id_cliente,
                    ],
                    $user->id
                );

                return $nuevoCredito;
            });
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error al renovar crédito: ' . $e->getMessage(),
            ], 500);
        }

        $nuevoCredito->load(['cliente', 'tipoPago', 'usuarioCreador', 'conceptosCredito']);

        return response()->json([
            'status' => 'success',
            'message' => 'Crédito renovado correctamente.',
            'data' => [
                'credito' => new CreditoResource($nuevoCredito),
                'credito_original_pagado' => $credito->id_credito,
            ],
        ]);
    }

    /**
     * Procesa un "bajo cuenta" replicando la rama tipo_operacion === 'bajo_cuenta'
     * de CreditoController@update: paga el saldo del credito actual y crea uno nuevo.
     */
    public function bajoCuenta(Request $request, int $idCredito)
    {
        $user = $request->user();

        $credito = Creditos::findOrFail($idCredito);
        $this->autorizarRuta($request, (int) $credito->id_ruta);

        $diasPago = (int) $request->input('forma_pago');
        if ($diasPago <= 0) {
            return $this->error('Los días de pago deben ser mayor a cero.');
        }

        // Igual que el web: bloquear si el cliente tiene otros creditos con
        // saldo pendiente (el original se excluye porque pasa a saldo 0).
        $pendientes = $this->creditosPendientes((int) $credito->id_cliente, (int) $credito->id_credito);
        if ($pendientes->count() > 0) {
            return $this->error($this->mensajeCreditosPendientes($pendientes));
        }

        $nuevaCuenta = (float) $request->input('nueva_cuenta');
        $porcentajeInteres = ((float) $request->input('nuevo_interes')) / 100;
        $interesCalculado = $nuevaCuenta * $porcentajeInteres;
        $saldoNuevo = $nuevaCuenta + $interesCalculado;
        $cuotaDiaria = ($nuevaCuenta + $interesCalculado) / $diasPago;
        $descuento = (float) $request->input('descuento', 0);

        if ($descuento > 0 && $descuento > $saldoNuevo) {
            return $this->error('El descuento no puede ser mayor al nuevo saldo.');
        }

        try {
            $nuevoCredito = DB::transaction(function () use ($credito, $request, $user, $diasPago, $nuevaCuenta, $saldoNuevo, $cuotaDiaria, $descuento) {
                $saldoAnterior = (float) $credito->saldo_actual;

                $conceptoBajoCuenta = Concepto::firstOrCreate(
                    ['nombre' => 'Abono de Bajo Cuenta'],
                    ['tipo' => 'Ingresos']
                );

                $abono = Abonos::create([
                    'id_credito' => $credito->id_credito,
                    'id_cliente' => $credito->id_cliente,
                    'id_ruta' => $credito->id_ruta,
                    'id_usuario' => $user->id,
                    'fecha_pago' => now(),
                    'monto_abono' => $saldoAnterior,
                    'saldo_anterior' => $saldoAnterior,
                    'saldo_posterior' => 0,
                    'observaciones' => 'Abono automático por bajo cuenta',
                    'id_concepto' => $conceptoBajoCuenta->id,
                    'estado' => true,
                    'activar_segundo_recorrido' => false,
                ]);

                $abono->conceptosabonos()->create([
                    'id_usuario' => $user->id,
                    'tipo_concepto' => 'Abono de Bajo Cuenta',
                    'monto' => $saldoAnterior,
                    'referencia' => 'Abono automático por bajo cuenta',
                    'id_caja' => 1,
                ]);

                // Marcar el credito original como pagado.
                $credito->saldo_actual = 0;
                $credito->save();

                // Igual que el web, el nuevo credito usa la fecha actual.
                $fechaCredito = now();

                $nuevoCredito = new Creditos();
                $nuevoCredito->fill([
                    'id_concepto' => $credito->id_concepto,
                    'forma_pago' => $credito->forma_pago,
                    'orden_cobro' => $credito->orden_cobro,
                    'fecha_credito' => $fechaCredito,
                    'fecha_vencimiento' => $request->input('fecha_vencimiento'),
                    'fecha_proximo_pago' => $fechaCredito->copy()->addDays($diasPago),
                    'valor_credito' => $nuevaCuenta,
                    'porcentaje_interes' => (float) $request->input('nuevo_interes'),
                    'valor_cuota' => $cuotaDiaria,
                    'numero_cuotas' => $diasPago,
                    'dias_plazo' => $diasPago,
                    'saldo_actual' => $saldoNuevo,
                    'por_renovar' => false,
                    'descuento_aplicado' => 0,
                    'es_adicional' => false,
                ]);
                $nuevoCredito->id_cliente = $credito->id_cliente;
                $nuevoCredito->id_ruta = $credito->id_ruta;
                $nuevoCredito->id_usuario_creador = $user->id;
                $nuevoCredito->save();

                // Aplicar descuento al nuevo credito si se proporciona.
                if ($descuento > 0) {
                    $nuevoCredito->saldo_actual = $saldoNuevo - $descuento;
                    $nuevoCredito->descuento_aplicado = $descuento;
                    $nuevoCredito->save();
                }

                $this->registrarMediosPago(
                    $nuevoCredito,
                    (array) $request->input('medios_pago', []),
                    (float) $nuevoCredito->valor_credito,
                    true,
                    $user->id
                );

                LogActividad::registrar(
                    'Bajo Cuenta',
                    "Bajo cuenta realizado para cliente: {$credito->cliente->nombre_completo}. Nuevo crédito creado: #{$nuevoCredito->id_credito}" .
                    ($descuento > 0 ? ", Descuento aplicado: S/ " . number_format($descuento, 2) : ''),
                    [
                        'tabla_afectada' => 'creditos',
                        'registro_id' => $nuevoCredito->id_credito,
                        'descuento_aplicado' => $descuento,
                        'cliente_id' => $nuevoCredito->id_cliente,
                    ],
                    $user->id
                );

                return $nuevoCredito;
            });
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Error al procesar bajo cuenta: ' . $e->getMessage(),
            ], 500);
        }

        $nuevoCredito->load(['cliente', 'tipoPago', 'usuarioCreador', 'conceptosCredito']);

        return response()->json([
            'status' => 'success',
            'message' => 'Bajo cuenta procesado correctamente.',
            'data' => [
                'credito' => new CreditoResource($nuevoCredito),
                'credito_original_pagado' => $credito->id_credito,
            ],
        ]);
    }

    /**
     * Devuelve los comprobantes (fotos) del credito, igual que el modal web:
     * solo los conceptos_credito con foto_comprobante no nulo.
     */
    public function comprobantes(Request $request, int $idCredito)
    {
        $credito = Creditos::findOrFail($idCredito);
        $this->autorizarRuta($request, (int) $credito->id_ruta);

        $comprobantes = $credito->conceptosCredito()
            ->whereNotNull('foto_comprobante')
            ->get()
            ->map(function ($concepto) {
                return [
                    'id' => $concepto->id_concepto_credito,
                    'tipo_concepto' => $concepto->tipo_concepto,
                    'monto' => (float) $concepto->monto,
                    'foto_url' => asset('storage/' . $concepto->foto_comprobante),
                ];
            })
            ->values();

        return response()->json([
            'status' => 'success',
            'data' => $comprobantes,
        ]);
    }

    /**
     * Crea/actualiza las cuentas Yape asociadas al credito, igual que
     * afterCreate() del web.
     */
    private function registrarYapes(Creditos $credito, Clientes $cliente, int $userId, array $nombresSeleccionados, array $distribucion): void
    {
        $credito->load('conceptosCredito');

        foreach ($credito->conceptosCredito as $concepto) {
            if ($concepto->tipo_concepto !== 'Yape') {
                continue;
            }

            $nombres = $nombresSeleccionados;
            if (empty($nombres)) {
                $nombres = [$cliente->nombre_completo];
            }

            $mapeo = [];
            foreach ($distribucion as $nombre => $monto) {
                if (is_string($nombre)) {
                    $mapeo[$nombre] = (float) $monto;
                }
            }

            foreach ($nombres as $index => $nombreYape) {
                if (! empty($mapeo) && count($nombres) > 1) {
                    $montoAsignado = (float) ($mapeo[$nombreYape] ?? 0);
                } elseif (count($nombres) === 1) {
                    $montoAsignado = (float) ($concepto->monto ?? 0);
                } else {
                    $montoAsignado = $index === 0 ? (float) ($concepto->monto ?? 0) : 0.0;
                }

                $yapeExistente = YapeCliente::where('id_cliente', $cliente->id_cliente)
                    ->where('nombre', $nombreYape)
                    ->whereNull('id_credito')
                    ->first();

                if ($yapeExistente) {
                    $yapeExistente->update([
                        'id_credito' => $credito->id_credito,
                        'monto' => $montoAsignado,
                        'valor' => $credito->valor_credito,
                        'entregar' => 0,
                        'user_id' => $userId,
                    ]);
                } else {
                    YapeCliente::create([
                        'id_cliente' => $cliente->id_cliente,
                        'id_credito' => $credito->id_credito,
                        'nombre' => $nombreYape,
                        'user_id' => $userId,
                        'monto' => $montoAsignado,
                        'valor' => $credito->valor_credito,
                        'entregar' => 0,
                    ]);
                }
            }

            break;
        }
    }

    /**
     * Calcula los atributos del credito con las mismas formulas del web.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function calcularAtributos(array $data, bool $esAdicional): array
    {
        $fechaCredito = Carbon::parse($data['fecha_credito']);

        if ($esAdicional) {
            $valorCredito = (float) $data['valor_credito'];
            $cuotaDiaria = (float) $data['porcentaje_interes'];

            $concepto = Concepto::where('nombre', 'Adicional')->first();
            if (! $concepto) {
                throw ValidationException::withMessages([
                    'valor_credito' => 'El concepto "Adicional" no existe en la tabla de conceptos.',
                ]);
            }

            return [
                'fecha_credito' => $fechaCredito->format('Y-m-d'),
                'valor_credito' => $valorCredito,
                // Se reutiliza porcentaje_interes como cuota diaria.
                'porcentaje_interes' => $cuotaDiaria,
                'saldo_actual' => $valorCredito,
                'dias_plazo' => 0,
                'numero_cuotas' => 0,
                'valor_cuota' => 0,
                'es_adicional' => true,
                'fecha_proximo_pago' => FechaHelper::siguienteDiaLaborable($fechaCredito->copy()->addDay())->format('Y-m-d'),
                'fecha_vencimiento' => '2099-12-31',
                'forma_pago' => TipoPago::where('nombre', 'Diario')->value('id_forma_pago'),
                'orden_cobro' => $data['orden_cobro'] ?? null,
                'id_concepto' => $concepto->id,
            ];
        }

        $valorCredito = (float) $data['valor_credito'];
        $porcentaje = (float) $data['porcentaje_interes'];
        $dias = (int) $data['dias_plazo'];
        $tipoPago = TipoPago::findOrFail((int) $data['forma_pago']);
        $formaPago = $tipoPago->nombre;

        $valorTotal = $valorCredito * (1 + ($porcentaje / 100));

        switch (strtolower((string) $formaPago)) {
            case 'diario':
                $numeroCuotas = $dias;
                break;
            case 'semanal':
                $numeroCuotas = (int) ceil($dias / 7);
                break;
            case 'quincenal':
                $numeroCuotas = (int) ceil($dias / 15);
                break;
            case 'mensual':
                $numeroCuotas = (int) ceil($dias / 30);
                break;
            default:
                $numeroCuotas = $dias;
        }
        $numeroCuotas = max(1, $numeroCuotas);

        $fechaVencimiento = $fechaCredito->copy()->addDays($dias);

        switch (strtolower((string) $formaPago)) {
            case 'diario':
                $next = $fechaCredito->copy()->addDay();
                break;
            case 'semanal':
                $next = $fechaCredito->copy()->addWeek();
                break;
            case 'quincenal':
                $next = $fechaCredito->copy()->addDays(15);
                break;
            case 'mensual':
                $next = $fechaCredito->copy()->addMonth();
                break;
            default:
                $next = $fechaCredito->copy()->addDay();
        }

        $concepto = Concepto::where('nombre', 'Desembolso')->first();
        if (! $concepto) {
            throw ValidationException::withMessages([
                'valor_credito' => 'El concepto "Desembolso" no existe en la tabla de conceptos.',
            ]);
        }

        return [
            'fecha_credito' => $fechaCredito->format('Y-m-d'),
            'valor_credito' => $valorCredito,
            'porcentaje_interes' => $porcentaje,
            'saldo_actual' => $valorTotal,
            'dias_plazo' => $dias,
            'numero_cuotas' => $numeroCuotas,
            'valor_cuota' => $valorTotal / $numeroCuotas,
            'es_adicional' => false,
            'fecha_proximo_pago' => $next->format('Y-m-d'),
            'fecha_vencimiento' => $fechaVencimiento->format('Y-m-d'),
            'forma_pago' => (int) $data['forma_pago'],
            'orden_cobro' => $data['orden_cobro'] ?? null,
            'id_concepto' => $concepto->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reglas(): array
    {
        return [
            'id_ruta' => ['required', 'integer', 'exists:ruta,id_ruta'],
            'id_cliente' => ['required', 'integer', 'exists:clientes,id_cliente'],
            'es_adicional' => ['required', 'boolean'],
            'fecha_credito' => ['required', 'date'],
            'valor_credito' => ['required', 'numeric', 'min:1'],
            'porcentaje_interes' => ['required', 'numeric', 'min:0', 'max:100'],
            'forma_pago' => ['nullable', 'integer', 'exists:forma_pago,id_forma_pago'],
            'dias_plazo' => ['nullable', 'integer', 'min:1'],
            'orden_cobro' => ['required', 'integer', 'exists:orden_cobro,id_orden_cobro'],
            'nombre_yape' => ['nullable', 'array'],
            'nombre_yape.*' => ['nullable', 'string'],
            'nombre_yape_adicional' => ['nullable', 'array'],
            'nombre_yape_adicional.*' => ['nullable', 'string'],
            'distribucion_yape' => ['nullable', 'array'],
            'conceptos' => ['required', 'array', 'min:1'],
            'conceptos.*.tipo_concepto' => ['required', 'string'],
            'conceptos.*.monto' => ['required', 'numeric', 'min:0'],
            'conceptos.*.foto_comprobante' => ['nullable', 'string'],
            'conceptos.*.foto_comprobante_base64' => ['nullable', 'string'],
        ];
    }

    private function autorizarRuta(Request $request, int $idRuta): void
    {
        $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();

        abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
    }

    private function error(string $mensaje)
    {
        return response()->json([
            'status' => 'error',
            'message' => $mensaje,
        ], 422);
    }

    /**
     * Guarda el comprobante enviado en base64 y devuelve su ruta relativa.
     * La carpeta sigue la misma convencion que el web (yape/efectivo/generales).
     */
    private function guardarComprobante(string $base64, ?string $tipoConcepto): ?string
    {
        $extension = 'jpg';

        if (preg_match('/^data:image\/([a-zA-Z0-9]+);base64,/', $base64, $coincidencias)) {
            $extension = strtolower($coincidencias[1]) === 'jpeg' ? 'jpg' : strtolower($coincidencias[1]);
            $base64 = substr($base64, strlen($coincidencias[0]));
        }

        $binario = base64_decode($base64, true);

        if ($binario === false) {
            return null;
        }

        $carpeta = match ($tipoConcepto) {
            'Yape' => 'comprobantes/yape',
            'Efectivo' => 'comprobantes/efectivo',
            default => 'comprobantes/generales',
        };

        $ruta = $carpeta . '/' . uniqid('credito_', true) . '.' . $extension;

        Storage::disk('public')->put($ruta, $binario);

        return $ruta;
    }

    /**
     * Creditos del cliente con saldo pendiente, excluyendo el credito que se
     * esta pagando en la operacion (su saldo pasa a 0). Mismo criterio del web.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, Creditos>
     */
    private function creditosPendientes(int $idCliente, int $exceptoIdCredito)
    {
        return Creditos::where('id_cliente', $idCliente)
            ->where('id_credito', '!=', $exceptoIdCredito)
            ->where('saldo_actual', '>', 0)
            ->get();
    }

    /**
     * Arma el mensaje de bloqueo por creditos pendientes (igual que el web).
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, Creditos>  $pendientes
     */
    private function mensajeCreditosPendientes($pendientes): string
    {
        $detalles = $pendientes->map(function ($c) {
            $fecha = optional($c->fecha_credito)->format('d/m/Y');
            $saldo = number_format((float) $c->saldo_actual, 2);

            return "ID {$c->id_credito} - Fecha {$fecha} - Saldo S/ {$saldo}";
        })->implode("\n");

        return "El cliente tiene créditos con saldo pendiente.\n\n{$detalles}\n\nDebe cancelar o renovar antes de crear uno nuevo.";
    }

    /**
     * Registra los medios de pago del nuevo credito replicando el bloque
     * equivalente del web (renovar / bajo cuenta): conceptos_credito + YapeCliente.
     *
     * Cuando $esBajoCuenta es false se usa el comportamiento de renovacion
     * (YapeCliente.entregar arranca en 0); cuando es true se usa el de bajo
     * cuenta (entregar arranca en el monto y solo se crean medios con monto > 0).
     *
     * @param  array<int, array{tipo?: string, monto?: numeric, nombre_cliente?: string}>  $mediosPago
     */
    private function registrarMediosPago(Creditos $credito, array $mediosPago, float $valorCredito, bool $esBajoCuenta, int $userId): void
    {
        foreach ($mediosPago as $medioPago) {
            $tipo = $medioPago['tipo'] ?? null;
            $monto = (float) ($medioPago['monto'] ?? 0);

            if ($esBajoCuenta && $monto <= 0) {
                continue;
            }

            $credito->conceptosCredito()->create([
                'tipo_concepto' => $tipo,
                'monto' => $medioPago['monto'] ?? 0,
            ]);

            if ($tipo !== 'Yape' || empty($medioPago['nombre_cliente'] ?? null)) {
                continue;
            }

            // Extraer el nombre limpio (sin "(Nuevo)" si existe).
            $nombreLimpio = str_replace(' (Nuevo)', '', $medioPago['nombre_cliente']);
            $esNuevoRegistro = strpos($medioPago['nombre_cliente'], '(Nuevo)') !== false;
            $entregarInicial = $esBajoCuenta ? $monto : 0;

            if ($esNuevoRegistro) {
                YapeCliente::create([
                    'id_cliente' => $credito->id_cliente,
                    'id_credito' => $credito->id_credito,
                    'nombre' => $nombreLimpio,
                    'user_id' => $userId,
                    'monto' => $monto,
                    'entregar' => $entregarInicial,
                    'valor' => $valorCredito,
                ]);
                continue;
            }

            // Buscar YapeCliente existente sin id_credito asignado (disponible).
            $yapeClienteDisponible = YapeCliente::where('id_cliente', $credito->id_cliente)
                ->where('nombre', $nombreLimpio)
                ->whereNull('id_credito')
                ->first();

            if ($yapeClienteDisponible) {
                $yapeClienteDisponible->update([
                    'id_credito' => $credito->id_credito,
                    'monto' => $yapeClienteDisponible->monto + $monto,
                    'entregar' => $yapeClienteDisponible->entregar + $monto,
                    'valor' => $valorCredito,
                ]);
                continue;
            }

            // Buscar si ya existe un YapeCliente para este credito especifico.
            $yapeClienteCredito = YapeCliente::where('id_cliente', $credito->id_cliente)
                ->where('nombre', $nombreLimpio)
                ->where('id_credito', $credito->id_credito)
                ->first();

            if ($yapeClienteCredito) {
                $yapeClienteCredito->monto += $monto;
                if ($esBajoCuenta) {
                    $yapeClienteCredito->entregar += $monto;
                } else {
                    $yapeClienteCredito->valor = $valorCredito;
                }
                $yapeClienteCredito->save();
                continue;
            }

            YapeCliente::create([
                'id_cliente' => $credito->id_cliente,
                'id_credito' => $credito->id_credito,
                'nombre' => $nombreLimpio,
                'user_id' => $userId,
                'monto' => $monto,
                'entregar' => $entregarInicial,
                'valor' => $valorCredito,
            ]);
        }
    }
}
