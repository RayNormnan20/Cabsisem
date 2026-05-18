<x-filament::widget>
    <x-filament::card>
        {{-- Tabla de abonos --}}
        {{ $this->table }}

        {{-- Pie con el total y saldo final --}}
        <div
            class="mt-4 px-4 py-3 border-t flex justify-between items-center text-base text-gray-800 dark:text-gray-100 font-bold">
            <div class="flex items-center space-x-2">
                <span class="uppercase">Total Abonos:</span>
                <span class="text-primary-600 text-lg">S/ {{ number_format($totalCantidad, 2) }}</span>
            </div>

            <div class="flex items-center space-x-2">
                <span class="uppercase">Saldo Actual:</span>
                <span class="{{ $ultimoSaldoPosterior < 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }} text-lg">
                    S/ {{ number_format($ultimoSaldoPosterior, 2) }}
                </span>
            </div>
        </div>
    </x-filament::card>

    <x-filament::card class="mt-6">
        <div class="px-2">
            <h3 class="text-base font-bold text-gray-800 dark:text-gray-100 mb-4">Comentarios del crédito:</h3>

            @if($abonosConObservaciones->count() > 0)
            <div class="space-y-6">
                @foreach($abonosConObservaciones as $abono)
                @php
                $comentarios = [];

                // Priorizar la referencia de conceptos_abono
                if ($abono->conceptosabonos) {
                foreach ($abono->conceptosabonos as $concepto) {
                if (!empty($concepto->referencia)) {
                $comentarios[] = $concepto->referencia;
                }
                }
                }

                // Si no hay referencia en conceptos, o si queremos mostrar también la del abono
                if (!empty($abono->observaciones)) {
                $comentarios[] = $abono->observaciones;
                }

                $textoComentario = implode(' | ', array_unique($comentarios));
                @endphp

                @if(!empty($textoComentario))
                <div class="flex items-start gap-4">
                    <div class="flex-shrink-0">
                        <div
                            class="w-10 h-10 rounded-full bg-gray-200 dark:bg-gray-700 flex items-center justify-center">
                            <x-heroicon-s-user class="w-6 h-6 text-gray-400 dark:text-gray-500" />
                        </div>
                    </div>
                    <div class="flex-1 pt-1">
                        <p class="text-sm font-medium text-gray-800 dark:text-gray-200">
                            {{ $abono->usuario->name ?? 'Usuario' }}
                            <span class="font-normal text-gray-600 dark:text-gray-400">
                                {{ $textoComentario }}
                            </span>
                        </p>
                        <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">
                            {{ \Carbon\Carbon::parse($abono->fecha_pago)->translatedFormat('d M Y - H:i') }}
                        </p>
                    </div>
                </div>
                @endif
                @endforeach
            </div>
            @else
            <p class="text-sm text-gray-600 dark:text-gray-400">Sin comentarios</p>
            @endif
        </div>
    </x-filament::card>
</x-filament::widget>
