<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\FechaHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CreditoResource;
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
}
