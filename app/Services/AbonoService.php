<?php

namespace App\Services;

use App\Models\Abonos;
use App\Models\Concepto;
use App\Models\Creditos;
use App\Models\LogActividad;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Centraliza el alta, edición y borrado de abonos reutilizando exactamente
 * las mismas reglas de negocio que la vista web (Filament), para que la app
 * movil no descuadre los saldos de los creditos.
 */
class AbonoService
{
    /**
     * @param  array<int, array{tipo_concepto: string, monto: float|string, referencia?: string, foto_comprobante?: string|null}>  $conceptos
     */
    public function crear(User $usuario, array $data, array $conceptos): Abonos
    {
        // Idempotencia: si el dispositivo reintenta el envio de un abono ya
        // sincronizado, devolvemos el existente en lugar de duplicarlo.
        if (! empty($data['client_uuid'])) {
            $existente = Abonos::where('client_uuid', $data['client_uuid'])->first();
            if ($existente) {
                return $existente->load(['conceptosabonos', 'cliente', 'credito']);
            }
        }

        return DB::transaction(function () use ($usuario, $data, $conceptos) {
            $credito = Creditos::lockForUpdate()->findOrFail($data['id_credito']);

            $this->asegurarRutaAbierta($credito);

            $esDevolucion = (bool) ($data['es_devolucion'] ?? false);
            $montoAbono = round((float) $data['monto_abono'], 2);
            $saldoAnterior = $this->calcularSaldoAnterior($credito);

            if (! $esDevolucion && $montoAbono > $saldoAnterior + 0.0001) {
                throw ValidationException::withMessages([
                    'monto_abono' => 'El abono supera el saldo actual del credito.',
                ]);
            }

            $saldoPosterior = $esDevolucion
                ? round($saldoAnterior, 2)
                : round(max(0, $saldoAnterior - $montoAbono), 2);

            $conceptoAbono = Concepto::where('nombre', 'Abono')->first();

            if (! $conceptoAbono) {
                throw new \RuntimeException('El concepto "Abono" no existe en la tabla de conceptos.');
            }

            $abono = Abonos::create([
                'client_uuid' => $data['client_uuid'] ?? null,
                'id_credito' => $credito->id_credito,
                'id_cliente' => $credito->id_cliente,
                'id_ruta' => $credito->id_ruta,
                'id_usuario' => $usuario->id,
                'id_concepto' => $conceptoAbono->id,
                'id_yape_cliente' => $data['id_yape_cliente'] ?? null,
                'fecha_pago' => $data['fecha_pago'] ?? now(),
                'segunda_fecha' => $data['segunda_fecha'] ?? null,
                'monto_abono' => $montoAbono,
                'saldo_anterior' => $saldoAnterior,
                'saldo_posterior' => $saldoPosterior,
                'observaciones' => $data['observaciones'] ?? null,
                'coordenadas_gps' => $data['coordenadas_gps'] ?? null,
                'estado' => true,
                'activar_segundo_recorrido' => (bool) $credito->segundo_recorrido,
                'es_devolucion' => $esDevolucion,
            ]);

            $this->guardarConceptos($abono, $usuario, $conceptos);

            if (! $esDevolucion) {
                $credito->saldo_actual = $saldoPosterior;
                $credito->save();
            }

            // Igual que el web: dejar constancia en el log de actividad. Sin
            // esto los abonos que llegan desde la app (offline) no aparecian.
            $this->registrarLog($abono, $usuario, 'Creo');

            return $abono->fresh(['conceptosabonos', 'cliente', 'credito']);
        });
    }

    /**
     * @param  array<int, array{tipo_concepto: string, monto: float|string, referencia?: string, foto_comprobante?: string|null}>  $conceptos
     */
    public function actualizar(User $usuario, Abonos $abono, array $data, array $conceptos = []): Abonos
    {
        return DB::transaction(function () use ($usuario, $abono, $data, $conceptos) {
            $credito = Creditos::lockForUpdate()->findOrFail($abono->id_credito);

            $this->asegurarRutaAbierta($credito);
            $this->asegurarSinOtroCreditoActivo($credito);

            $esDevolucion = (bool) ($data['es_devolucion'] ?? $abono->es_devolucion);
            $montoAbono = round((float) ($data['monto_abono'] ?? $abono->monto_abono), 2);

            $oldImpact = (bool) $abono->es_devolucion ? 0.0 : (float) $abono->monto_abono;
            $newImpact = $esDevolucion ? 0.0 : $montoAbono;
            $diff = round($newImpact - $oldImpact, 2);

            if ($diff > 0.0001) {
                if (((float) $credito->saldo_actual) + 0.0001 < $diff) {
                    throw ValidationException::withMessages([
                        'monto_abono' => 'El abono no puede superar el saldo actual.',
                    ]);
                }

                $credito->saldo_actual = round(((float) $credito->saldo_actual) - $diff, 2);
                $credito->save();
            } elseif ($diff < -0.0001) {
                $credito->saldo_actual = round(((float) $credito->saldo_actual) + abs($diff), 2);
                $credito->save();
            }

            $saldoPosterior = (float) $credito->saldo_actual;
            $saldoAnterior = $esDevolucion ? $saldoPosterior : round($saldoPosterior + $newImpact, 2);

            $abono->fill([
                'monto_abono' => $montoAbono,
                'saldo_anterior' => $saldoAnterior,
                'saldo_posterior' => $saldoPosterior,
                'es_devolucion' => $esDevolucion,
                'observaciones' => $data['observaciones'] ?? $abono->observaciones,
                'segunda_fecha' => $data['segunda_fecha'] ?? $abono->segunda_fecha,
                'coordenadas_gps' => $data['coordenadas_gps'] ?? $abono->coordenadas_gps,
            ]);

            if (array_key_exists('fecha_pago', $data) && $data['fecha_pago']) {
                $abono->fecha_pago = $data['fecha_pago'];
            }

            $abono->save();

            if (array_key_exists('conceptos', $data)) {
                $abono->conceptosabonos()->delete();
                $this->guardarConceptos($abono, $usuario, $conceptos);
            }

            $this->registrarLog($abono, $usuario, 'Actualizo');

            return $abono->fresh(['conceptosabonos', 'cliente', 'credito']);
        });
    }

    public function eliminar(User $usuario, Abonos $abono): void
    {
        DB::transaction(function () use ($usuario, $abono) {
            $credito = Creditos::lockForUpdate()->findOrFail($abono->id_credito);

            $this->asegurarRutaAbierta($credito);
            $this->asegurarSinOtroCreditoActivo($credito);

            if (! (bool) $abono->es_devolucion) {
                $credito->saldo_actual = round(((float) $credito->saldo_actual) + (float) $abono->monto_abono, 2);
                $credito->save();
            }

            $this->registrarLog($abono, $usuario, 'Elimino');
            $abono->delete();
        });
    }

    private function calcularSaldoAnterior(Creditos $credito): float
    {
        if ($credito->es_adicional) {
            return round((float) $credito->saldo_actual, 2);
        }

        $montoTotalConIntereses = (float) $credito->valor_credito * (1 + ((float) $credito->porcentaje_interes / 100));
        $descuentoAplicado = (float) ($credito->descuento_aplicado ?? 0);
        $totalAbonosNoDevolucion = (float) Abonos::where('id_credito', $credito->id_credito)
            ->where('es_devolucion', false)
            ->sum('monto_abono');

        return round($montoTotalConIntereses - $descuentoAplicado - $totalAbonosNoDevolucion, 2);
    }

    private function guardarConceptos(Abonos $abono, User $usuario, array $conceptos): void
    {
        foreach ($conceptos as $concepto) {
            $abono->conceptosabonos()->create([
                'id_usuario' => $usuario->id,
                'id_ruta' => $abono->id_ruta,
                'tipo_concepto' => $concepto['tipo_concepto'],
                'monto' => round((float) $concepto['monto'], 2),
                'foto_comprobante' => $concepto['foto_comprobante'] ?? null,
                'referencia' => $concepto['referencia'] ?? null,
            ]);
        }
    }

    private function asegurarRutaAbierta(Creditos $credito): void
    {
        $ruta = $credito->ruta;

        if ($ruta && $ruta->estaCerradaParaRegistrar()) {
            throw ValidationException::withMessages([
                'id_ruta' => 'La ruta esta cerrada. No se pueden registrar abonos en este horario.',
            ]);
        }
    }

    private function asegurarSinOtroCreditoActivo(Creditos $credito): void
    {
        $otroCredito = $credito->obtenerOtroCreditoActivo();

        if ($otroCredito) {
            throw ValidationException::withMessages([
                'id_credito' => 'No se puede modificar este abono porque el cliente ya tiene otro credito activo (#' . $otroCredito->id_credito . ').',
            ]);
        }
    }

    private function registrarLog(Abonos $abono, User $usuario, string $accion): void
    {
        $clienteNombre = trim(($abono->cliente?->nombre ?? '') . ' ' . ($abono->cliente?->apellido ?? ''));
        $rutaNombre = $abono->ruta?->nombre ?? 'Ruta desconocida';

        LogActividad::registrar(
            'Abonos',
            "{$accion} un abono de la ruta {$rutaNombre} para el cliente {$clienteNombre} por S/" . number_format($abono->monto_abono, 2),
            [
                'abono_id' => $abono->id_abono,
                'cliente_id' => $abono->id_cliente,
                'ruta_id' => $abono->id_ruta,
                'monto_abono' => $abono->monto_abono,
            ],
            $usuario->id
        );
    }
}
