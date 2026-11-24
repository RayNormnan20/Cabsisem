@php
    $resumen = $this->getResumenMatriz();
    $alquiler = $resumen['alquiler'];
    $garantia = $resumen['garantia'];
    $impuesto = $resumen['impuesto'];
    $totales = $resumen['totales'];
@endphp

<div class="mt-6 border-t pt-4 bg-white dark:bg-gray-800 rounded-lg shadow w-full max-w-none">
    <div wire:poll.5s class="px-4 py-4 space-y-4">

        <div class="text-lg font-bold text-gray-800 dark:text-gray-100">Resumen de Cobros</div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse">
                <thead>
                    <tr class="bg-gray-100 dark:bg-gray-700">
                        <th class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-left text-sm font-bold text-gray-700 dark:text-gray-200">Tipo</th>
                        <th class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-purple-700 dark:text-purple-400">Yape</th>
                        <th class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-green-700 dark:text-green-400">Efectivo</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-sm font-semibold text-gray-800 dark:text-gray-200">Pago Alquiler</td>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-purple-700 dark:text-purple-400">{{ number_format($alquiler['yape'], 2) }}</td>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-green-700 dark:text-green-400">{{ number_format($alquiler['efectivo'], 2) }}</td>
                    </tr>
                    <tr>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-sm font-semibold text-gray-800 dark:text-gray-200">Garantía</td>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-purple-700 dark:text-purple-400">{{ number_format($garantia['yape'], 2) }}</td>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-green-700 dark:text-green-400">{{ number_format($garantia['efectivo'], 2) }}</td>
                    </tr>
                    <tr class="bg-gray-50 dark:bg-gray-700/50">
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-sm font-bold text-gray-900 dark:text-gray-100">Totales</td>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-purple-700 dark:text-purple-400">{{ number_format($totales['yape'], 2) }}</td>
                        <td class="border border-gray-300 dark:border-gray-600 px-4 py-2 text-right text-sm font-bold text-green-700 dark:text-green-400">{{ number_format($totales['efectivo'], 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center gap-x-8 gap-y-3">
            <div class="flex items-center gap-2">
                <span class="text-base font-bold text-gray-800 dark:text-gray-200">Transferencia</span>
                <span class="text-lg font-extrabold text-sky-700 dark:text-sky-400">= S/ {{ number_format($totales['transferencia'], 2) }}</span>
            </div>

            <div class="flex items-center gap-2">
                <span class="text-base font-bold text-gray-800 dark:text-gray-200">Impuesto</span>
                <span class="text-lg font-extrabold text-rose-700 dark:text-rose-400">= S/ {{ number_format($impuesto['total'], 2) }}</span>
            </div>
        </div>

    </div>
</div>
