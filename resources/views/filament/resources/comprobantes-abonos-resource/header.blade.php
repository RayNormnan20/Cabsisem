{{--
    Control de "Filtrar por fecha" del listado de Comprobantes de Abonos.

    Usa el mismo diseno que "Vencidos por fecha" de Planilla Recaudador (imagen
    de referencia): boton con la fecha elegida, y al abrirlo un panel con
    "Periodo", el rango de fechas (calendario doble) y los botones
    Limpiar / Cancelar / Aplicar. El componente Alpine reutilizado
    (`comprobantesDateFilter`) escribe directamente las propiedades Livewire
    `fechaComprobanteDesde/Hasta/Periodo` del listado.

    Solo se muestra si el rol tiene el permiso "Actualizar Comprobante Abono"
    (el listado lo decide en `ListComprobantesAbonos::getHeader()`).
--}}
<div class="flex flex-col space-y-4 mb-4">
    <div class="flex flex-wrap items-start gap-4">
        <div class="w-72">
            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Filtrar por fecha</label>
            <div class="relative inline-block text-left w-full"
                x-data='comprobantesDateFilter({
                    inicialDesde: @json($fechaComprobanteDesde),
                    inicialHasta: @json($fechaComprobanteHasta),
                    inicialPeriodo: @json($fechaComprobantePeriodo)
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
                    class="origin-top-left absolute left-0 mt-2 w-[680px] rounded-md shadow-lg bg-white dark:bg-gray-800 ring-1 ring-black ring-opacity-5 z-50">
                    <div class="p-4">
                        <!-- Selector de Periodo -->
                        <div class="mb-3">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-200 mb-1">Periodo</label>
                            <select x-model="periodo" @change="aplicarPeriodo(periodo)"
                                class="w-full border-gray-300 dark:border-gray-600 rounded-md shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                                <option value="hoy">Hoy</option>
                                <option value="ayer">Ayer</option>
                                <option value="semana">Semana Actual</option>
                                <option value="semana_anterior">Semana Anterior</option>
                                <option value="ultimas_2_semanas">Ultimas 2 Semanas</option>
                                <option value="mes">Mes Actual</option>
                                <option value="mes_anterior">Mes Anterior</option>
                                <option value="personalizado">Personalizado</option>
                            </select>
                        </div>

                        <!-- Boton de rango (abre el calendario doble) -->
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
                            <button type="button" @click="limpiar(); $wire.call('limpiarFiltroFechaComprobantes')"
                                class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600">
                                Limpiar
                            </button>
                            <div class="flex gap-2">
                                <button type="button" @click="openDropdown = false; openCalendar = false"
                                    class="px-4 py-2 text-sm text-gray-700 dark:text-gray-300 bg-gray-100 dark:bg-gray-700 rounded-md hover:bg-gray-200 dark:hover:bg-gray-600">
                                    Cancelar
                                </button>
                                <button type="button"
                                    @click="$wire.set('fechaComprobanteDesde', fechaDesde); $wire.set('fechaComprobanteHasta', fechaHasta); $wire.set('fechaComprobantePeriodo', periodo); openDropdown = false; openCalendar = false;"
                                    class="px-4 py-2 text-sm text-white bg-indigo-600 rounded-md hover:bg-indigo-700">
                                    Aplicar
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
