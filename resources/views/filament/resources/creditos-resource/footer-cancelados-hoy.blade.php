@if($puedeVerCreditosCancelados)
    <div class="p-4">
        <div class="bg-white rounded-lg shadow border border-gray-200">
            <div class="px-4 py-3 border-b border-gray-200">
                <div class="text-base font-semibold text-gray-800">Cancelados hoy (última cuota)</div>
                <div class="text-xs text-gray-500">Solo créditos que hoy quedaron en saldo 0 por el pago de la última cuota.</div>
            </div>
            <div class="p-4">
                <div class="flex items-center justify-between mb-3">
                    <div class="text-sm font-semibold text-gray-700">Total</div>
                    <div class="text-sm font-bold text-blue-700">{{ (int) ($total ?? 0) }}</div>
                </div>

                @if(!empty($items) && $items->count() > 0)
                    <div class="space-y-2">
                        @foreach($items as $creditoCancelado)
                            @php
                                $abonoCierre = $creditoCancelado->relationLoaded('abonos')
                                    ? $creditoCancelado->abonos
                                        ->filter(function ($a) {
                                            $fechaPago = $a->fecha_pago ? \Carbon\Carbon::parse($a->fecha_pago)->toDateString() : null;
                                            return $fechaPago === now()->toDateString()
                                                && (bool) ($a->estado ?? false)
                                                && !(bool) ($a->es_devolucion ?? false)
                                                && (float) ($a->saldo_anterior ?? 0) > 0
                                                && (float) ($a->saldo_posterior ?? 0) <= 0;
                                        })
                                        ->sortByDesc('fecha_pago')
                                        ->first()
                                    : null;
                                $cuotaMostrada = $creditoCancelado->es_adicional ? $creditoCancelado->porcentaje_interes : $creditoCancelado->valor_cuota;
                            @endphp

                            <div class="rounded-lg border border-gray-200 p-3 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="text-sm font-semibold text-gray-900 truncate">
                                        {{ $creditoCancelado->cliente->nombre_completo ?? ('Crédito #' . $creditoCancelado->id_credito) }}
                                    </div>
                                    <div class="text-xs text-gray-600">
                                        Crédito #{{ $creditoCancelado->id_credito }} · Cuota: S/ {{ number_format((float) $cuotaMostrada, 2) }}
                                    </div>
                                    <div class="text-xs text-gray-500">
                                        Pagó última cuota hoy: S/ {{ number_format((float) ($abonoCierre->monto_abono ?? 0), 2) }} · Saldo final: S/ {{ number_format((float) ($abonoCierre->saldo_posterior ?? 0), 2) }}
                                    </div>
                                </div>
                                <a
                                    href="{{ route('filament.resources.creditos.historial-credito', ['credito' => $creditoCancelado->id_credito]) }}"
                                    class="px-3 py-1 rounded-md bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold whitespace-nowrap"
                                >
                                    Ver Historial
                                </a>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-sm text-gray-500">Sin créditos cancelados hoy por última cuota con los filtros actuales.</div>
                @endif
            </div>
        </div>
    </div>
@endif
