<x-filament::card>
    <!-- Contenedor principal que ocupa todo el ancho -->
    <div class="w-full space-y-6">

        <!-- Primera fila: Cards con valores principales (CUA, Clientes de la Ruta, Total Créditos) -->
        <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-4 w-full">
            <!-- Card CUA Actual 
             
            <div class="p-4 bg-white rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700">TOTAL CRÉDITOS OTORGADOS</h3>
                <p class="text-2xl font-bold text-purple-500">
                     {{ $totalCreditosRutaCount }}
                </p>
            </div>-->

            <!-- Card CUA Anterior -->

            <div class="p-4 bg-white dark:bg-gray-900 rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">POR COBRAR</h3>
                <p class="text-2xl font-bold text-purple-500">
                    S/ {{ $totalCuotasHoySum }}
                </p>
            </div>
            <div class="p-4 bg-white dark:bg-gray-900 rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">PAGOS HOY</h3>
                <p class="text-2xl font-bold text-purple-500">
                    S/ {{ $totalAbonosHoySum }}
                </p>
            </div>

            <!-- Card Clientes en Ruta Actual 
            <div class="p-4 bg-white rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700">CLIENTES EN RUTA</h3>
                <p class="text-2xl font-bold text-blue-500">
                    {{ $totalClientesRuta }} {{-- ¡CORREGIDO! Usar la variable filtrada por ruta --}}
                </p>
            </div>-->

            <!-- Card Total de Créditos Otorgados en Ruta 
            <div class="p-4 bg-white rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700">CRÉDITOS OTORGADOS</h3>
                <p class="text-2xl font-bold text-purple-500">
                    S/ {{ $totalCreditosRutaSum }}
                </p>
            </div>-->

            <!--
            <div class="p-4 bg-white rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700">Cuotas Pendientes</h3>
                <p class="text-2xl font-bold text-purple-500">
                     {{ $cuotasPendientes }}
                </p>
            </div>
        
            <div class="p-4 bg-white rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700">Cuotas Vencidas</h3>
                <p class="text-2xl font-bold text-purple-500">
                     {{ $cuotasVencidas }}
                </p>
            </div>
            -->
            <div class="p-4 bg-white dark:bg-gray-900 rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">Cuotas Hoy</h3>
                <p class="text-2xl font-bold text-purple-500">
                    {{ $cuotasHoy }}
                </p>
            </div>
            
            <div class="p-4 bg-white dark:bg-gray-900 rounded-lg shadow w-full">
                <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">Pagadas Hoy</h3>
                <p class="text-2xl font-bold text-green-500">
                    {{ $cuotasPagadasHoy }}
                </p>
            </div>
        </div>

        <!-- Tercera fila: Secciones adicionales con conteos y sumas detalladas -->
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 w-full">
            <!-- CLIENTES (detalle) -->
            <div class="bg-white dark:bg-gray-900 p-2 rounded-xl shadow cursor-pointer transition hover:scale-105 hover:shadow-xl border-l-4 border-primary-500"
                onclick="window.location.href='{{ route('filament.resources.clientes.index') }}'">
                <div class="text-center">
                    <!-- Ícono oculto en móvil, visible desde md -->
                    <div class="bg-primary-100 dark:bg-primary-900/30 p-1 rounded-full w-10 h-10 items-center justify-center mx-auto mb-1 hidden md:flex">
                        <x-heroicon-o-users class="w-5 h-5 text-primary-600" />
                    </div>
                    <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">CLIENTES</h3>
                    <p class="text-[10px] text-gray-500 dark:text-gray-300 leading-tight">{{ $totalClientesRuta }} registrados</p>
                </div>
            </div>

            <!-- ABONOS (detalle) -->
            <div class="bg-white dark:bg-gray-900 p-2 rounded-xl shadow cursor-pointer transition hover:scale-105 hover:shadow-xl border-l-4 border-green-500"
                onclick="window.location.href='{{ route('filament.resources.abonos.index') }}'">
                <div class="text-center">
                    <div class="bg-green-100 dark:bg-green-900/30 p-1 rounded-full w-10 h-10 items-center justify-center mx-auto mb-1 hidden md:flex">
                        <x-heroicon-o-cash class="w-5 h-5 text-green-600" />
                    </div>
                    <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">ABONOS</h3>
                    <p class="text-[10px] text-gray-500 dark:text-gray-300 leading-tight">{{ $totalAbonosRutaCount }} registrados</p>
                    <p class="text-[10px] text-gray-500 dark:text-gray-300 leading-tight">S/ {{ $totalAbonosRutaSum }} abonados</p>
                </div>
            </div>

            <!-- CRÉDITOS (detalle) -->
            <div class="bg-white dark:bg-gray-900 p-2 rounded-xl shadow cursor-pointer transition hover:scale-105 hover:shadow-xl border-l-4 border-indigo-500"
                onclick="window.location.href='{{ route('filament.resources.creditos.index') }}'">
                <div class="text-center">
                    <div class="bg-indigo-100 dark:bg-indigo-900/30 p-1 rounded-full w-10 h-10 items-center justify-center mx-auto mb-1 hidden md:flex">
                        <x-heroicon-o-office-building class="w-5 h-5 text-indigo-600" />
                    </div>
                    <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">CRÉDITOS</h3>
                    <p class="text-[10px] text-gray-500 dark:text-gray-300 leading-tight">{{ $totalCreditosRutaCount }} activos</p>
                    <p class="text-[10px] text-gray-500 dark:text-gray-300 leading-tight">S/ {{ $totalCreditosRutaSum }} otorgados</p>
                </div>
            </div>

            <!-- PAGOS COMBINADOS (YAPE + EFECTIVO) -->
            <div class="bg-white dark:bg-gray-900 p-2 rounded-xl shadow cursor-pointer transition hover:scale-105 hover:shadow-xl border-l-4 border-blue-500"
                onclick="window.location.href='{{ route('filament.pages.pagos-del-dia') }}'">
                <div class="text-center">
                    <div class="bg-blue-100 dark:bg-blue-900/30 p-1 rounded-full w-10 h-10 items-center justify-center mx-auto mb-1 hidden md:flex">
                        <x-heroicon-o-eye class="w-5 h-5 text-blue-600" />
                    </div>
                    <h3 class="text-lg font-semibold text-gray-700 dark:text-gray-200">PAGOS</h3>
                    <div class="space-y-1">
                        <div class="flex justify-between items-center">
                            <span class="text-[9px] text-yellow-600 font-medium">YAPE:</span>
                            <span class="text-[9px] text-gray-700 dark:text-gray-200"><span class="font-bold px-1">{{ $countPagosYapeHoy }}</span> (S/ {{ $totalPagosYapeHoy }})</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-[9px] text-emerald-600 font-medium">EFECTIVO:</span>
                            <span class="text-[9px] text-gray-700 dark:text-gray-200"><span class="font-bold px-1">{{ $countPagosEfectivoHoy }}</span> (S/ {{ $totalPagosEfectivoHoy }})</span>
                        </div>
                        <div class="border-t pt-1">
                            <p class="text-[10px] text-gray-800 dark:text-gray-100 font-bold">Total: S/ {{ number_format((float)$totalPagosYapeHoy + (float)$totalPagosEfectivoHoy, 2) }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>


    </div>
</x-filament::card>
