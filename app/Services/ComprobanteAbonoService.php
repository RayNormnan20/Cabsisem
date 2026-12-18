<?php

namespace App\Services;

use App\Models\Abonos;
use App\Models\ComprobanteAbono;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Genera el comprobante de un abono en EFECTIVO desde el panel web.
 *
 * El aplicativo movil genera su propio comprobante (imagen o PDF) al registrar
 * el abono; aqui se hace lo equivalente cuando el abono en Efectivo se registra
 * desde el web, para que tambien aparezca en "Comprobantes de Abonos". A
 * diferencia del celular, en el web no se pregunta nada: el comprobante queda
 * como "no enviado" y luego se puede marcar como enviado desde el listado.
 */
class ComprobanteAbonoService
{
    /** Tipos de concepto que generan comprobante (igual que el aplicativo). */
    private const TIPOS_CON_COMPROBANTE = ['Efectivo'];

    /**
     * Genera y registra el comprobante del abono indicado.
     *
     * Devuelve el comprobante creado, o `null` cuando el abono no es en Efectivo
     * o si la generacion del archivo falla (nunca interrumpe el registro del
     * abono).
     */
    public function generarParaAbono(Abonos $abono): ?ComprobanteAbono
    {
        // Recarga fresca: en Filament las relaciones se guardan justo antes de
        // `afterCreate()`, y el modelo puede traer la relacion aun sin cargar.
        $abono->load(['conceptosabonos', 'cliente', 'usuario']);

        $concepto = $abono->conceptosabonos->first(
            fn ($c) => in_array($c->tipo_concepto, self::TIPOS_CON_COMPROBANTE, true)
        );

        if (! $concepto) {
            return null;
        }

        // Nunca duplicar: si el abono ya tiene un comprobante, se respeta.
        $existente = ComprobanteAbono::where('id_abono', $abono->id_abono)->first();
        if ($existente) {
            return $existente;
        }

        $clienteNombre = trim(($abono->cliente?->nombre ?? '') . ' ' . ($abono->cliente?->apellido ?? ''));
        $monto = (float) $abono->monto_abono;
        $fecha = $abono->fecha_pago ? Carbon::parse($abono->fecha_pago) : now();

        try {
            $archivo = $this->generarPdf(
                cliente: $clienteNombre,
                monto: $monto,
                fecha: $fecha,
                cobrador: $abono->usuario?->name,
                referencia: $concepto->referencia,
            );
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return ComprobanteAbono::create([
            'client_uuid' => null,
            'id_abono' => $abono->id_abono,
            'id_cliente' => $abono->id_cliente,
            'id_ruta' => $abono->id_ruta,
            'id_usuario' => $abono->id_usuario ?? auth()->id(),
            'cliente_nombre' => $clienteNombre,
            'monto' => number_format($monto, 2, '.', ''),
            'fecha_abono' => $fecha,
            'formato' => 'pdf',
            'archivo' => $archivo,
            'enviado' => false,
            'fecha_envio' => null,
            'canal' => null,
        ]);
    }

    /** Renderiza el comprobante como PDF y devuelve su ruta en el disco public. */
    private function generarPdf(
        string $cliente,
        float $monto,
        Carbon $fecha,
        ?string $cobrador,
        ?string $referencia
    ): string {
        $pdf = Pdf::setOptions(['isFontSubsettingEnabled' => true])
            ->loadView('filament.comprobantes-abonos.comprobante-pdf', [
                'cliente' => $cliente !== '' ? $cliente : '—',
                'monto' => $monto,
                'fecha' => $fecha,
                'cobrador' => $cobrador,
                'referencia' => $referencia,
            ])->setPaper('a5', 'portrait');

        $ruta = 'comprobantes/abonos/' . uniqid('comprobante_', true) . '.pdf';

        Storage::disk('public')->put($ruta, $pdf->output());

        return $ruta;
    }
}
