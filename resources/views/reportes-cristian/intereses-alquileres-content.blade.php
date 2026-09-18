<!-- Contenido específico de deuda de interés/impuesto de alquiler formal por edificio -->
<div x-data="{ open:false, selectedNombre:null, selectedDetalle:[], selectedDetalleDepartamentos:[], datos: @entangle('interesAlquilerPorEdificio'), toMoney(v){ const n = Number(v||0); return new Intl.NumberFormat('es-PE', { style:'currency', currency:'PEN' }).format(n); } }">
    <div class="overflow-x-auto bg-white dark:bg-gray-900 rounded-lg shadow">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-600">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase tracking-wider">
                        <i class="fas fa-building mr-1"></i>Edificio
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white uppercase tracking-wider">
                        <i class="fas fa-percentage mr-1"></i>% Interés
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white uppercase tracking-wider">
                        <i class="fas fa-hashtag mr-1"></i>Formales
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white uppercase tracking-wider">
                        <i class="fas fa-dollar-sign mr-1"></i>Debe
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white uppercase tracking-wider">
                        <i class="fas fa-wallet mr-1"></i>Pagado
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white uppercase tracking-wider">
                        <i class="fas fa-file-invoice-dollar mr-1"></i>Pendiente
                    </th>
                </tr>
            </thead>
            <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                @php
                    $datosInteres = $interesAlquilerPorEdificio ?? [];
                    $totalCantidadFormales = collect($datosInteres)->sum('cantidad_formales');
                    $totalMontoDebe = collect($datosInteres)->sum('monto_programado');
                    $totalMontoPagado = collect($datosInteres)->sum('monto_pagado');
                    $totalMontoPendiente = collect($datosInteres)->sum('monto_pendiente');
                    $porcentajeGeneral = collect($datosInteres)->max('porcentaje_interes');
                @endphp

                @forelse($datosInteres as $fila)
                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors duration-200">
                    <td class="px-3 py-2 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-gray-100">
                        <button type="button" class="text-blue-700 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 font-semibold" @click.prevent="selectedNombre='{{ addslashes($fila['edificio']) }}'; selectedDetalle=(datos||[]).find(d=>d.edificio_id==={{ $fila['edificio_id'] }})?.detalle||[]; selectedDetalleDepartamentos=(datos||[]).find(d=>d.edificio_id==={{ $fila['edificio_id'] }})?.departamentos_detalle||[]; open=true" aria-label="Ver interés de {{ addslashes($fila['edificio']) }}" title="Ver detalle del edificio">
                            {{ $fila['edificio'] }}
                        </button>
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300 text-center font-semibold">
                        {{ number_format((float) ($fila['porcentaje_interes'] ?? 0), 2) }}%
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300 text-center font-semibold">
                        {{ $fila['cantidad_formales'] }}
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-sm font-bold text-blue-600 text-center">
                        S/ {{ number_format($fila['monto_programado'], 2) }}
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-sm font-bold text-emerald-600 text-center">
                        S/ {{ number_format($fila['monto_pagado'], 2) }}
                    </td>
                    <td class="px-2 py-2 whitespace-nowrap text-sm font-bold text-amber-600 text-center">
                        S/ {{ number_format($fila['monto_pendiente'], 2) }}
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="px-6 py-8 text-center">
                        <i class="fas fa-percent text-gray-400 text-4xl mb-3 block"></i>
                        <p class="text-gray-500 dark:text-gray-300">No hay deuda de interés o impuestos pendiente actualmente.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
            @if(!empty($datosInteres))
            <tfoot class="bg-gray-800 dark:bg-gray-950">
                <tr>
                    <th class="px-3 py-2 text-left text-xs font-medium text-white uppercase">TOTAL</th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white font-bold">
                        {{ number_format((float) $porcentajeGeneral, 2) }}%
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white font-bold">
                        {{ $totalCantidadFormales }}
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white font-bold">
                        S/ {{ number_format($totalMontoDebe, 2) }}
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white font-bold">
                        S/ {{ number_format($totalMontoPagado, 2) }}
                    </th>
                    <th class="px-2 py-2 text-center text-xs font-medium text-white font-bold">
                        S/ {{ number_format($totalMontoPendiente, 2) }}
                    </th>
                </tr>
            </tfoot>
            @endif
        </table>
    </div>

    <div x-show="open" x-transition @keydown.window.escape="open=false" class="fixed inset-0 z-[1000] flex items-center justify-center p-4" style="display: none;">
        <div class="absolute inset-0 bg-black bg-opacity-40" @click="open=false"></div>
        <div class="relative bg-white dark:bg-gray-800 rounded-xl shadow-xl w-full max-w-3xl mx-auto">
            <div class="flex items-center justify-between px-4 py-3 border-b bg-gradient-to-r from-blue-600 to-indigo-600 text-white rounded-t-xl">
                <h3 class="text-base font-semibold">
                    Deuda de interés / impuestos — <span x-text="selectedNombre"></span>
                </h3>
                <button class="p-2 rounded-full hover:bg-white/20 text-white focus:outline-none z-10" @click="open=false" aria-label="Cerrar modal">
                    <span class="block leading-none text-2xl">&times;</span>
                </button>
            </div>
            <div class="max-h-[70vh] sm:max-h-[75vh] overflow-y-auto overscroll-contain p-4">
                <template x-if="!selectedDetalleDepartamentos || selectedDetalleDepartamentos.length === 0">
                    <p class="text-sm text-gray-500 dark:text-gray-300">Sin detalle de deuda de interés o impuestos por departamento.</p>
                </template>
                <div class="space-y-5">
                    <template x-for="(dept, dIdx) in selectedDetalleDepartamentos" :key="dIdx">
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700">
                            <div class="px-3 py-2 bg-blue-50 dark:bg-blue-900/30 text-sm font-semibold text-blue-800 dark:text-blue-200 border-l-4 border-blue-500 flex items-center justify-between gap-3">
                                <div class="min-w-0 flex items-center gap-2">
                                    <span x-text="dept.departamento"></span>
                                    <span class="truncate text-xs sm:text-sm font-medium text-blue-600 dark:text-blue-300" x-text="dept.cliente_nombre"></span>
                                </div>
                                <span class="text-[10px] bg-orange-100 text-orange-700 px-2 py-0.5 rounded-full border border-orange-200" x-text="(Number(dept.porcentaje_interes || 0)).toFixed(2) + '%'"></span>
                            </div>
                            <div class="p-3 grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <template x-if="!dept.meses || dept.meses.length === 0">
                                    <p class="text-xs text-gray-500 dark:text-gray-300">Sin meses con deuda de interés o impuestos registrada.</p>
                                </template>
                                <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <div class="rounded-md border border-blue-100 bg-blue-50 px-3 py-2 text-sm">
                                        <div class="text-[11px] font-semibold uppercase text-blue-700">Debe</div>
                                        <div class="font-bold text-blue-900" x-text="toMoney(dept.total_programado || 0)"></div>
                                    </div>
                                    <div class="rounded-md border border-emerald-100 bg-emerald-50 px-3 py-2 text-sm">
                                        <div class="text-[11px] font-semibold uppercase text-emerald-700">Pagado</div>
                                        <div class="font-bold text-emerald-900" x-text="toMoney(dept.total_pagado || 0)"></div>
                                    </div>
                                    <div class="rounded-md border border-amber-100 bg-amber-50 px-3 py-2 text-sm">
                                        <div class="text-[11px] font-semibold uppercase text-amber-700">Pendiente</div>
                                        <div class="font-bold text-amber-900" x-text="toMoney(dept.total_pendiente || 0)"></div>
                                    </div>
                                </div>
                                <template x-for="(m, idx) in dept.meses || []" :key="idx">
                                    <div class="rounded-md px-3 py-2 bg-white dark:bg-gray-900 hover:bg-gray-50 dark:hover:bg-gray-800 transition border border-gray-100 dark:border-gray-700 shadow-sm sm:col-span-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="text-xs sm:text-sm font-medium text-gray-900 dark:text-gray-100" x-text="m.label"></div>
                                            <div class="grid grid-cols-3 gap-3 text-[11px] sm:text-xs">
                                                <div class="text-right">
                                                    <div class="font-semibold text-blue-700">Debe</div>
                                                    <div class="font-bold text-blue-900" x-text="toMoney(m.monto_programado)"></div>
                                                </div>
                                                <div class="text-right">
                                                    <div class="font-semibold text-emerald-700">Pagado</div>
                                                    <div class="font-bold text-emerald-900" x-text="toMoney(m.monto_pagado)"></div>
                                                </div>
                                                <div class="text-right">
                                                    <div class="font-semibold text-amber-700">Pendiente</div>
                                                    <div class="font-bold text-amber-900" x-text="toMoney(m.monto_pendiente)"></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
                <template x-if="selectedDetalle">
                    <div class="mt-4 border-t pt-3 grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="rounded-md border border-blue-100 bg-blue-50 px-3 py-2">
                            <div class="text-xs font-semibold uppercase text-blue-700">Total deuda del edificio</div>
                            <div class="text-lg font-bold text-blue-900" x-text="toMoney((selectedDetalle||[]).reduce((acc, i)=>acc + Number(i.monto_programado||0), 0))"></div>
                        </div>
                        <div class="rounded-md border border-emerald-100 bg-emerald-50 px-3 py-2">
                            <div class="text-xs font-semibold uppercase text-emerald-700">Total pagado del edificio</div>
                            <div class="text-lg font-bold text-emerald-900" x-text="toMoney((selectedDetalle||[]).reduce((acc, i)=>acc + Number(i.monto_pagado||0), 0))"></div>
                        </div>
                        <div class="rounded-md border border-amber-100 bg-amber-50 px-3 py-2">
                            <div class="text-xs font-semibold uppercase text-amber-700">Total pendiente del edificio</div>
                            <div class="text-lg font-bold text-amber-900" x-text="toMoney((selectedDetalle||[]).reduce((acc, i)=>acc + Number(i.monto_pendiente||0), 0))"></div>
                        </div>
                    </div>
                </template>
            </div>
            <div class="px-4 py-3 border-t border-gray-200 dark:border-gray-700 flex justify-end">
                <button class="bg-blue-600 hover:bg-blue-700 text-white px-3 py-1 rounded-md text-sm" @click="open=false">Cerrar</button>
            </div>
        </div>
    </div>
</div>
