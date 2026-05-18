<x-filament::widget>
    <x-filament::card>
        {{-- ELIMINA 'max-w-none' de este div si está presente --}}
        <div class="w-full bg-white dark:bg-gray-800 shadow rounded-xl p-1 mb9">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">
                        {{ strtoupper($record->cliente->nombre_completo ?? 'SIN NOMBRE') }}
                    </h2>

                    <p class="text-sm text-gray-600 dark:text-gray-400 mt-2">
                        <strong class="text-gray-800 dark:text-gray-200">DNI:</strong> {{ $record->cliente->numero_documento ?? 'N/D' }}
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Fecha de Crédito:</strong> {{ $record->fecha_credito?->format('d M Y') ?? 'N/D' }}
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Días Transcurridos:</strong>
                        <span class="{{ now()->gt($record->fecha_vencimiento) ? 'text-red-600 dark:text-red-400 font-semibold' : '' }}">
                            {{ $record->fecha_credito ? $record->fecha_credito->diffInDays(now()) : 'N/D' }}
                        </span>
                    </p>
                </div>

                <div>
                    <div class="mb-4"></div>
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Monto:</strong> S/ {{ number_format($record->valor_credito, 2, '.', ',') }}
                    </p>

                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Saldo Actual:</strong> S/ {{ number_format($record->saldo_actual, 2, '.', ',') }}
                    </p>

                    @if($record->es_adicional ?? false)
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Cuota diaria:</strong>
                        <span class="text-primary-600 dark:text-primary-400 font-semibold">S/
                            {{ number_format($record->porcentaje_interes, 2, '.', ',') }}</span>
                    </p>
                    @else
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Interés:</strong>
                        <span
                            class="text-primary-600 dark:text-primary-400 font-semibold">{{ number_format($record->porcentaje_interes, 2) }}%</span>
                    </p>
                    @endif

                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        <strong class="text-gray-800 dark:text-gray-200">Estado:</strong>
                        <span class="font-semibold {{ $record->saldo_actual > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400' }}">
                            {{ $record->saldo_actual > 0 ? 'Crédito Activo' : 'Crédito Cancelado' }}
                        </span>
                    </p>
                </div>
            </div>
        </div>
    </x-filament::card>
</x-filament::widget>