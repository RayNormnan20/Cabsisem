<style>
    /* Ocultar completamente la tabla principal de Filament */
    .fi-ta-table,
    .fi-ta-content,
    .fi-ta-header,
    .fi-ta-empty-state,
    .fi-ta-pagination,
    .fi-ta-filters,
    .fi-ta-actions,
    .fi-ta-bulk-actions,
    .fi-ta-search,
    .fi-ta-toolbar,
    .fi-table,
    .fi-table-container,
    .fi-table-header,
    .fi-table-body,
    .fi-table-footer,
    .fi-table-empty-state,
    .fi-table-pagination,
    .fi-table-filters,
    .fi-table-actions,
    .fi-table-bulk-actions,
    .fi-table-search,
    .fi-table-toolbar,
    [data-table],
    [data-table-container],
    [data-table-header],
    [data-table-body],
    [data-table-footer],
    [data-table-empty-state],
    [data-table-pagination],
    [data-table-filters],
    [data-table-actions],
    [data-table-bulk-actions],
    [data-table-search],
    [data-table-toolbar],
    .filament-tables-container,
    .filament-tables-table,
    .filament-tables-header,
    .filament-tables-body,
    .filament-tables-footer,
    .filament-tables-empty-state,
    .filament-tables-pagination,
    .filament-tables-filters,
    .filament-tables-actions,
    .filament-tables-bulk-actions,
    .filament-tables-search,
    .filament-tables-toolbar {
        display: none !important;
        visibility: hidden !important;
        height: 0 !important;
        overflow: hidden !important;
        opacity: 0 !important;
    }

    /* Ocultar cualquier div que contenga "No se encontraron registros" */
    div:contains("No se encontraron registros") {
        display: none !important;
    }

    /* Ocultar elementos con texto específico */
    [data-testid="table-empty-state"],
    [data-testid="table-container"],
    [data-testid="table-header"],
    [data-testid="table-body"],
    [data-testid="table-footer"] {
        display: none !important;
    }
</style>

<div class="flex flex-col space-y-4 mb-6">
    <!-- Título y botón de exportar -->
    <div class="flex justify-between items-center">
        <h1 class="text-xl font-bold text-gray-800 dark:text-gray-100">Planilla Recaudador</h1>
        <button wire:click="exportToPDF" wire:loading.attr="disabled" wire:target="exportToPDF"
            class="flex items-center px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5 mr-2" fill="none" viewBox="0 0 24 24"
                stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                    d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10" />
            </svg>
            <span wire:loading.remove wire:target="exportToPDF">Exportar a PDF</span>
            <span wire:loading wire:target="exportToPDF">Generando PDF...</span>
        </button>
    </div>

    <!-- Fila con filtros alineados a la izquierda -->
    <div class="flex flex-wrap items-start gap-4">
        <!-- Filtro de Orden de Ruta -->

        <!-- Filtro de Ruta -->
        <div class="w-48">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Ruta</label>
            <select wire:model="rutaId"
                class="w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                @foreach($rutas as $ruta)
                <option value="{{ $ruta->id_ruta }}">{{ $ruta->nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="w-48">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Orden de Ruta</label>
            <select wire:model="tableFilters.ordenar_por"
                class="w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                <option value="ruta">Orden de Ruta</option>
                <option value="fecha">Fecha</option>
                <option value="nombre">Nombre del Cliente</option>
            </select>
        </div>

        <!-- Filtro de Estado de Crédito -->
        <div class="w-48">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Estado Crédito</label>
            <select wire:model="estadoCredito"
                class="w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                <option value="todos">Todos</option>
                <option value="activos">Créditos Activos</option>
                <option value="cancelados">Créditos Cancelados</option>
                <option value="adicionales">Créditos Adicionales</option>
                <option value="vencidos">Créditos Vencidos</option>
            </select>
        </div>

        <!-- Filtro de Fechas de Vencimiento -->
        <div class="w-72">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Vencidos por fecha</label>
            <div class="relative inline-block text-left w-full"
                x-data='planillaDateFilter({
                    inicialDesde: @json($fechaVencimientoDesde),
                    inicialHasta: @json($fechaVencimientoHasta),
                    inicialPeriodo: @json($fechaPeriodo)
                })'
                x-init="init()">
            <button @click="openDropdown = !openDropdown; if(openDropdown) { openCalendar = false; }" type="button"
                class="w-full flex items-center gap-2 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-600">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-600 dark:text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
                <span class="flex-1 text-left" x-text="displayLabel"></span>
                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
            </button>

            <div x-show="openDropdown" @click.away="openDropdown = false"
                x-transition:enter="transition ease-out duration-100"
                x-transition:enter-start="transform opacity-0 scale-95"
                x-transition:enter-end="transform opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-75"
                x-transition:leave-start="transform opacity-100 scale-100"
                x-transition:leave-end="transform opacity-0 scale-95"
                class="origin-top-right absolute right-0 mt-2 w-[680px] rounded-md shadow-lg bg-white dark:bg-gray-800 ring-1 ring-black ring-opacity-5 z-50">
                <div class="p-4">
                    <!-- Selector de Período -->
                    <div class="mb-3">
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Período</label>
                        <select x-model="periodo" @change="aplicarPeriodo(periodo)"
                            class="w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            <option value="hoy">Hoy</option>
                            <option value="ayer">Ayer</option>
                            <option value="semana">Semana Actual</option>
                            <option value="semana_anterior">Semana Anterior</option>
                            <option value="ultimas_2_semanas">Últimas 2 Semanas</option>
                            <option value="mes">Mes Actual</option>
                            <option value="mes_anterior">Mes Anterior</option>
                            <option value="personalizado">Personalizado</option>
                        </select>
                    </div>

                    <!-- Botón de rango (abre el calendario doble) -->
                    <div class="mb-3">
                        <button type="button" @click="openCalendar = !openCalendar"
                            class="w-full flex items-center gap-2 px-4 py-2 border border-gray-300 dark:border-gray-600 rounded-md bg-white dark:bg-gray-700 text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-600">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-600 dark:text-gray-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="flex-1 text-left" x-text="displayRange"></span>
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-gray-400 transition-transform" :class="openCalendar ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                    </div>

                    <!-- Calendario doble -->
                    <div x-show="openCalendar" x-transition
                        class="grid grid-cols-2 gap-4 mb-4">
                        <!-- Mes Izquierdo -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <button @click="cambiarMesIzq(-1)" type="button"
                                    class="p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                                    </svg>
                                </button>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-200" x-text="mesIzqLabel"></span>
                                <div class="w-6"></div>
                            </div>
                            <div class="grid grid-cols-7 gap-1">
                                <template x-for="dia in diasSemana" :key="'izq-'+dia">
                                    <div class="text-center text-xs text-gray-500 dark:text-gray-400 py-1" x-text="dia"></div>
                                </template>
                                <template x-for="(celda, idx) in celdasIzq" :key="'izq-celda-'+idx">
                                    <button @click="seleccionarFecha(celda.iso)" type="button"
                                        :class="[
                                            'w-8 h-8 text-xs rounded flex items-center justify-center transition-colors',
                                            !celda.valido ? 'text-gray-300 dark:text-gray-600' : '',
                                            celda.valido && (celda.inRange) ? 'bg-blue-100 text-blue-900' : '',
                                            celda.valido && (celda.isStart || celda.isEnd) ? 'bg-blue-600 text-white font-semibold' : '',
                                            celda.valido && !celda.inRange && !celda.isStart && !celda.isEnd ? 'hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200' : ''
                                        ]"
                                        x-text="celda.dia"></button>
                                </template>
                            </div>
                        </div>
                        <!-- Mes Derecho -->
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <div class="w-6"></div>
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-200" x-text="mesDerLabel"></span>
                                <button @click="cambiarMesDer(1)" type="button"
                                    class="p-1 hover:bg-gray-100 dark:hover:bg-gray-700 rounded">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                </button>
                            </div>
                            <div class="grid grid-cols-7 gap-1">
                                <template x-for="dia in diasSemana" :key="'der-'+dia">
                                    <div class="text-center text-xs text-gray-500 dark:text-gray-400 py-1" x-text="dia"></div>
                                </template>
                                <template x-for="(celda, idx) in celdasDer" :key="'der-celda-'+idx">
                                    <button @click="seleccionarFecha(celda.iso)" type="button"
                                        :class="[
                                            'w-8 h-8 text-xs rounded flex items-center justify-center transition-colors',
                                            !celda.valido ? 'text-gray-300 dark:text-gray-600' : '',
                                            celda.valido && (celda.inRange) ? 'bg-blue-100 text-blue-900' : '',
                                            celda.valido && (celda.isStart || celda.isEnd) ? 'bg-blue-600 text-white font-semibold' : '',
                                            celda.valido && !celda.inRange && !celda.isStart && !celda.isEnd ? 'hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200' : ''
                                        ]"
                                        x-text="celda.dia"></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Botones -->
                    <div class="flex justify-between gap-2 border-t pt-3 border-gray-200 dark:border-gray-700">
                        <button type="button" @click="limpiar(); $wire.call('limpiarFiltroFechasVencimiento')"
                            class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600">
                            Limpiar
                        </button>
                        <div class="flex gap-2">
                            <button type="button" @click="openDropdown = false; openCalendar = false"
                                class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600">
                                Cancelar
                            </button>
                            <button type="button"
                                @click="$wire.set('fechaVencimientoDesde', fechaDesde); $wire.set('fechaVencimientoHasta', fechaHasta); $wire.set('fechaPeriodo', periodo); openDropdown = false; openCalendar = false;"
                                class="px-4 py-2 text-sm text-white bg-indigo-600 rounded-md hover:bg-indigo-700">
                                Aplicar
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </div>

        <!-- Filtro de Días Vencidos -->
        <div class="w-56">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Días vencidos</label>
            <select wire:model="diasVencidos"
                class="w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                <option value="">Todos</option>
                <option value="1">1 día (1-9)</option>
                <option value="10">10 días (10-14)</option>
                <option value="15">15 días (15-19)</option>
                <option value="20">20 días (20-29)</option>
                <option value="30">30 días</option>
                <option value="mas_30">Más de 30 días</option>
                <option value="personalizado">Personalizado</option>
            </select>
            @if($diasVencidos === 'personalizado')
            <input type="number" min="1" wire:model.debounce.500ms="diasVencidosCustom"
                placeholder="N° de días exactos"
                class="mt-2 w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
            @endif
        </div>
    </div>
</div>
