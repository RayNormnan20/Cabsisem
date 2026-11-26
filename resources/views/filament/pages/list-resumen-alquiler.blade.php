<x-filament::page>
    <div class="space-y-6">
        <!-- Filtros de Edificio y Departamento -->
        <x-filament::card>
            <div class="p-1">
                <!-- Header con botón de exportar -->
                <div class="flex justify-between items-center mb-4">
                    <div>
                        <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                            Resumen de Alquiler
                        </h3>
                        <p class="text-sm text-gray-500 dark:text-gray-400">
                            Selecciona un edificio y departamento para ver el resumen detallado
                        </p>
                    </div>

                    <!-- Botón de exportar PDF
                    @if($this->selectedEdificio && $this->selectedDepartamento)
                        <div>
                            <button wire:click="exportToPDF" wire:loading.attr="disabled" wire:target="exportToPDF"
                                class="inline-flex items-center px-4 py-2 border border-transparent text-sm leading-4 font-medium rounded-md shadow-sm text-white bg-red-600 hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-red-500 disabled:opacity-50">
                                <svg class="-ml-0.5 mr-2 h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span wire:loading.remove wire:target="exportToPDF">Exportar PDF</span>
                                <span wire:loading wire:target="exportToPDF">Generando...</span>
                            </button>
                        </div>
                    @endif
                    -->
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="edificio" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            Edificio
                        </label>
                        <select wire:model="selectedEdificio" id="edificio"
                            class="block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500">
                            <option value="">Seleccionar edificio</option>
                            @foreach($this->getEdificios() as $id => $nombre)
                            <option value="{{ $id }}">{{ $nombre }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="departamento"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">
                            Departamento
                        </label>
                        <select wire:model="selectedDepartamento" id="departamento"
                            class="block w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800 dark:text-white shadow-sm focus:border-primary-500 focus:ring-primary-500"
                            {{ !$this->selectedEdificio ? 'disabled' : '' }}>
                            <option value="">Seleccionar departamento</option>
                            @foreach($this->getDepartamentos() as $id => $numero)
                            <option value="{{ $id }}">{{ $numero }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </x-filament::card>

        <!-- Tabla de Pagos Mensuales -->
        <x-filament::card>
            <div class="p-0 md:p-1">
                <div class="mb-4 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                            Resumen de Pagos Mensuales
                            @if($this->selectedEdificio && $this->selectedDepartamento)
                                <span class="hidden md:inline">({{ $this->clienteResumen ?: 'N/A' }})</span>
                            @endif
                        </h3>
                        @if($this->alquilerId && ($this->alquilerFechaInicio || $this->alquilerFechaFin))
                            <div class="mt-1 inline-flex items-center gap-2 rounded-lg bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-900 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30">
                                <span>Ingreso:</span>
                                <span class="font-black">{{ $this->alquilerFechaInicio ?? '—' }}</span>
                                <span class="text-amber-700/80 dark:text-amber-200/70">·</span>
                                <span>Fin:</span>
                                <span class="font-black">{{ $this->alquilerFechaFin ?? '—' }}</span>
                            </div>
                        @endif
                    </div>

                    @if($this->alquilerId && auth()->user()?->can('Actualizar Alquiler'))
                        <form method="POST" action="{{ route('alquileres.edit-from-resumen-alquiler', ['record' => $this->alquilerId]) }}">
                            @csrf
                            <input type="hidden" name="edificio_id" value="{{ $this->selectedEdificio }}">
                            <input type="hidden" name="departamento_id" value="{{ $this->selectedDepartamento }}">
                            <button type="submit" class="inline-flex items-center px-4 py-2 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-gray-800 hover:bg-black text-white transition-all shadow-sm active:scale-95 whitespace-nowrap border border-gray-700">
                                <svg class="w-3.5 h-3.5 mr-1.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                </svg>
                                Editar Alquiler
                            </button>
                        </form>
                    @endif
                </div>

                <style>
                .resumen-pagos-responsive {
                    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                }

                /* Diseño para móviles - Cards como historial de abonos */
                .mobile-resumen-container {
                    display: block;
                    padding: 0;
                    background-color: transparent;
                    border-radius: 0;
                    overflow: hidden;
                    width: calc(100% + 2rem);
                    margin-left: -1rem;
                    margin-right: -1rem;
                }

                .resumen-item {
                    background: white;
                    margin-bottom: 0.75rem;
                    border-radius: 0;
                    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
                    overflow: hidden;
                    border-top: 1px solid #e5e7eb;
                    border-bottom: 1px solid #e5e7eb;
                    border-left: none;
                    border-right: none;
                }

                .dark .resumen-item {
                    background: #1f2937;
                    border-color: #374151;
                }

                .resumen-header {
                    background: #f9fafb;
                    border-bottom: 1px solid #e5e7eb;
                    padding: 0.75rem 1rem;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }

                .dark .resumen-header {
                    background: #111827;
                    border-bottom-color: #374151;
                }

                .resumen-mes {
                    font-weight: 600;
                    font-size: 0.9rem;
                    color: #2c3e50;
                }

                .resumen-estado {
                    font-size: 0.75rem;
                    font-weight: 600;
                    padding: 0.25rem 0.5rem;
                    border-radius: 9999px;
                }

                .estado-cancelado {
                    background-color: #d4edda;
                    color: #155724;
                }

                .estado-deuda {
                    background-color: #f8d7da;
                    color: #721c24;
                }

                .estado-parcial {
                    background-color: #fff3cd;
                    color: #856404;
                }

                .estado-otro {
                    background-color: #ffeaa7;
                    color: #6c5ce7;
                }

                .estado-exceso {
                    background-color: #dbeafe;
                    color: #1e40af;
                }

                .resumen-body {
                    padding: 0.75rem 1rem;
                }

                .resumen-info {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    gap: 1rem;
                    margin-bottom: 0.5rem;
                    font-size: 0.85rem;
                }

                .resumen-label {
                    color: #4b5563;
                    font-weight: 700;
                    flex: 1 1 auto;
                    text-transform: uppercase;
                    font-size: 0.75rem;
                    letter-spacing: 0.025em;
                }

                .resumen-label-impuesto {
                    color: #2563eb;
                }

                .dark .resumen-label {
                    color: #9ca3af;
                }

                .resumen-value {
                    color: #111827;
                    font-weight: 800;
                    text-align: right;
                    flex: 0 0 auto;
                }

                .resumen-value-impuesto {
                    color: #be123c;
                }

                .dark .resumen-value {
                    color: #f3f4f6;
                }

                .resumen-value-cliente {
                    font-weight: 700;
                    color: #1f2937;
                }

                .resumen-total-card {
                    background: #111827;
                    color: white;
                    margin-top: 1rem;
                    border-radius: 0;
                    padding: 1rem;
                    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
                    width: calc(100% + 2rem);
                    margin-left: -1rem;
                    margin-right: -1rem;
                }

                .dark .resumen-total-card {
                    background: #030712;
                    border-top: 1px solid #374151;
                }

                .resumen-total-title {
                    font-size: 1rem;
                    font-weight: 700;
                    margin-bottom: 0.5rem;
                    text-align: center;
                }

                .resumen-total-amount {
                    font-size: 1.25rem;
                    font-weight: 800;
                    text-align: center;
                    margin-bottom: 0.5rem;
                }

                .resumen-total-stats {
                    font-size: 0.85rem;
                    text-align: center;
                    opacity: 0.9;
                }

                /* Totales completos dentro del card en modo móvil */
                .resumen-total-grid {
                    display: grid;
                    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
                    gap: 0.5rem;
                    margin-top: 0.5rem;
                }

                .resumen-total-item {
                    background: rgba(255, 255, 255, 0.12);
                    border: 1px solid rgba(255, 255, 255, 0.2);
                    border-radius: 8px;
                    padding: 0.5rem;
                    text-align: center;
                }

                .resumen-total-label {
                    font-size: 0.8rem;
                    opacity: 0.95;
                    margin-bottom: 0.25rem;
                }

                .resumen-total-value {
                    font-size: 0.95rem;
                    font-weight: 700;
                }

                /* Ajustes para pantallas muy pequeñas */
                @media (max-width: 400px) {
                    .resumen-total-grid {
                        grid-template-columns: 1fr 1fr;
                    }
                }

                @media (max-width: 340px) {
                    .resumen-total-grid {
                        grid-template-columns: 1fr;
                    }
                }

                .empty-state-resumen {
                    text-align: center;
                    padding: 2rem;
                    color: #7f8c8d;
                }

                /* Tabla para PC - oculta en móvil */
                .desktop-resumen-table {
                    display: none;
                }

                /* Media queries para responsividad */
                @media (min-width: 768px) {
                    .mobile-resumen-container {
                        display: none;
                    }

                    .desktop-resumen-table {
                        display: block;
                    }
                }
                </style>

                <div class="resumen-pagos-responsive">
                    <!-- Diseño para móviles - Cards -->
                    <div class="mobile-resumen-container">
                        @if($this->selectedEdificio && $this->selectedDepartamento)
                        @if(($this->garantiaTotal ?? 0) > 0 || ($this->garantiaPagada ?? 0) > 0)
                        <div class="resumen-item">
                            <div class="resumen-header">
                                <div class="resumen-mes">GARANTÍA</div>
                                @php
                                $totalGarantia = (float) ($this->garantiaTotal ?? 0);
                                $pagadoGarantia = (float) ($this->garantiaPagada ?? 0);
                                $estadoGarantia = ($totalGarantia > 0 && $pagadoGarantia > $totalGarantia)
                                ? 'EXCESO'
                                : (($totalGarantia > 0 && $pagadoGarantia >= $totalGarantia) ? 'CUBIERTA' :
                                'PENDIENTE');
                                @endphp
                                <div
                                    class="resumen-estado {{ $estadoGarantia === 'CUBIERTA' ? 'estado-cancelado' : ($estadoGarantia === 'EXCESO' ? 'estado-exceso' : 'estado-parcial') }}">
                                    {{ $estadoGarantia }}
                                </div>
                            </div>
                            <div class="resumen-body">
                                <div class="resumen-info">
                                    <span class="resumen-label">Tipo:</span>
                                    <span class="resumen-value">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold bg-yellow-100 text-yellow-800">
                                            Garantía
                                        </span>
                                    </span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label">Cliente:</span>
                                    <span class="resumen-value">{{ $this->clienteResumen ?: 'N/A' }}</span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label">Total:</span>
                                    <span class="resumen-value">S/
                                        {{ number_format($this->garantiaTotal ?? 0, 2) }}</span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label">Pagado:</span>
                                    <span class="resumen-value">S/
                                        {{ number_format($this->garantiaPagada ?? 0, 2) }}</span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label">Pendiente:</span>
                                    <span class="resumen-value">S/
                                        {{ number_format($this->garantiaPendiente ?? 0, 2) }}</span>
                                </div>
                            </div>
                        </div>
                        @endif

                        @forelse($this->pagosMensuales as $pago)
                        @php
                        $hasImpuesto = (float) ($pago['impuesto_total'] ?? 0) > 0;
                        $estadoAlquiler = $pago['alquiler_estado'] ?? 'PENDIENTE';
                        @endphp
                        <div class="resumen-item">
                            <div class="resumen-header">
                                <div class="resumen-mes">{{ $pago['mes'] }}</div>
                                <div class="resumen-estado
                                            @if($estadoAlquiler === 'CANCELADO') estado-cancelado
                                            @elseif($estadoAlquiler === 'DEUDA PENDIENTE') estado-deuda
                                            @elseif($estadoAlquiler === 'PAGO PARCIAL') estado-parcial
                                            @else estado-otro
                                            @endif">
                                    {{ $estadoAlquiler }}
                                </div>
                            </div>
                            <div class="resumen-body">
                                <div class="resumen-info">
                                    <span class="resumen-label">Alquiler:</span>
                                    <span class="resumen-value">S/ {{ number_format($pago['alquiler_total'], 2) }}</span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label">Alq. Pagado:</span>
                                    <span class="resumen-value">S/ {{ number_format($pago['alquiler_pagado'], 2) }}</span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label resumen-label-impuesto">Impuesto:</span>
                                    @if($hasImpuesto)
                                    <span class="resumen-value resumen-value-impuesto">S/ {{ number_format($pago['impuesto_total'], 2) }}</span>
                                    @else
                                    <span class="resumen-value text-gray-400">—</span>
                                    @endif
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label resumen-label-impuesto">Imp. Pagado:</span>
                                    @if($hasImpuesto)
                                    <span class="resumen-value">S/ {{ number_format($pago['impuesto_pagado'], 2) }}</span>
                                    @else
                                    <span class="resumen-value text-gray-400">—</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        @empty
                        <div class="empty-state-resumen">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">📊</div>
                            <div style="font-size: 1.1rem; font-weight: 600; margin-bottom: 0.5rem;">Sin datos
                                disponibles</div>
                            <div>No hay datos disponibles para la selección actual.</div>
                        </div>
                        @endforelse

                        @if(count($this->pagosMensuales) > 0)
                        <div class="resumen-total-card">
                            <div class="resumen-total-title">RESUMEN</div>
                            <div class="resumen-total-grid">
                                <div class="resumen-total-item">
                                    <div class="resumen-total-label">Total</div>
                                    <div class="resumen-total-value">S/ {{ number_format($this->totalGenerado, 2) }}
                                    </div>
                                </div>
                                <div class="resumen-total-item">
                                    <div class="resumen-total-label">Abonado</div>
                                    <div class="resumen-total-value">S/ {{ number_format($this->totalAbonos, 2) }}</div>
                                </div>
                                <div class="resumen-total-item">
                                    <div class="resumen-total-label">Deuda</div>
                                    <div class="resumen-total-value">S/
                                        {{ number_format(max($this->totalGenerado - $this->totalAbonos, 0), 2) }}</div>
                                </div>
                            </div>
                            <div class="resumen-total-stats">
                                {{ count(array_filter($this->pagosMensuales, fn($p) => ($p['alquiler_estado'] ?? '') === 'CANCELADO')) }}
                                de {{ count($this->pagosMensuales) }} meses completados
                            </div>
                        </div>
                        @endif
                        @else
                        <div class="empty-state-resumen">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">🏢</div>
                            <div style="font-size: 1.1rem; font-weight: 600; margin-bottom: 0.5rem;">Selecciona edificio
                                y departamento</div>
                            <div>Selecciona un edificio y departamento para ver los datos.</div>
                        </div>
                        @endif
                    </div>

                    <!-- Diseño para PC - Tabla original -->
                    <div class="desktop-resumen-table overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        MES
                                    </th>
                                    <th
                                        class="px-6 py-3 text-center text-xs font-medium text-blue-600 dark:text-blue-400 uppercase tracking-wider">
                                        ALQ. TOTAL
                                    </th>
                                    <th
                                        class="px-6 py-3 text-center text-xs font-medium text-blue-600 dark:text-blue-400 uppercase tracking-wider">
                                        ALQ. PAGADO
                                    </th>
                                    <th
                                        class="px-6 py-3 text-center text-xs font-medium text-rose-600 dark:text-rose-400 uppercase tracking-wider">
                                        IMP. TOTAL
                                    </th>
                                    <th
                                        class="px-6 py-3 text-center text-xs font-medium text-rose-600 dark:text-rose-400 uppercase tracking-wider">
                                        IMP. PAGADO
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        ESTADO
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                @if($this->selectedEdificio && $this->selectedDepartamento)
                                @if(($this->garantiaTotal ?? 0) > 0 || ($this->garantiaPagada ?? 0) > 0)
                                @php
                                $totalGarantia = (float) ($this->garantiaTotal ?? 0);
                                $pagadoGarantia = (float) ($this->garantiaPagada ?? 0);
                                $estadoGarantia = ($totalGarantia > 0 && $pagadoGarantia > $totalGarantia)
                                ? 'EXCESO'
                                : (($totalGarantia > 0 && $pagadoGarantia >= $totalGarantia) ? 'CUBIERTA' :
                                'PENDIENTE');
                                @endphp
                                <tr class="bg-yellow-50 dark:bg-yellow-900/20 font-bold">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        GARANTÍA
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-blue-900 dark:text-blue-300 text-center">
                                        S/ {{ number_format($totalGarantia, 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white text-center">
                                        S/ {{ number_format($pagadoGarantia, 2) }}
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="text-gray-300 dark:text-gray-600">—</span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="text-gray-300 dark:text-gray-600">—</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $estadoGarantia === 'CUBIERTA' ? 'bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100' : ($estadoGarantia === 'EXCESO' ? 'bg-blue-100 text-blue-800 dark:bg-blue-800 dark:text-blue-100' : 'bg-orange-100 text-orange-800 dark:bg-orange-800 dark:text-orange-100') }}">
                                            {{ $estadoGarantia }}
                                        </span>
                                    </td>
                                </tr>
                                @endif

                                @forelse($this->pagosMensuales as $pago)
                                @php
                                $hasImpuesto = (float) ($pago['impuesto_total'] ?? 0) > 0;
                                $estadoAlquiler = $pago['alquiler_estado'] ?? 'PENDIENTE';
                                @endphp
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                        {{ $pago['mes'] }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm text-blue-900 dark:text-blue-300 font-bold text-center">
                                        S/ {{ number_format($pago['alquiler_total'], 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold text-center">
                                        S/ {{ number_format($pago['alquiler_pagado'], 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm text-rose-900 dark:text-rose-300 font-bold text-center">
                                        @if($hasImpuesto)
                                        S/ {{ number_format($pago['impuesto_total'], 2) }}
                                        @else
                                        <span class="text-gray-300 dark:text-gray-600">—</span>
                                        @endif
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold text-center">
                                        @if($hasImpuesto)
                                        S/ {{ number_format($pago['impuesto_pagado'], 2) }}
                                        @else
                                        <span class="text-gray-300 dark:text-gray-600">—</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($estadoAlquiler === 'CANCELADO')
                                        <span
                                            class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100">
                                            {{ $estadoAlquiler }}
                                        </span>
                                        @elseif($estadoAlquiler === 'DEUDA PENDIENTE')
                                        <span
                                            class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800 dark:bg-red-800 dark:text-red-100">
                                            {{ $estadoAlquiler }}
                                        </span>
                                        @elseif($estadoAlquiler === 'PAGO PARCIAL')
                                        <span
                                            class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-orange-100 text-orange-800 dark:bg-orange-800 dark:text-orange-100">
                                            {{ $estadoAlquiler }}
                                        </span>
                                        @else
                                        <span
                                            class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800 dark:bg-yellow-800 dark:text-yellow-100">
                                            {{ $estadoAlquiler }}
                                        </span>
                                        @endif
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="6"
                                        class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No hay datos disponibles para la selección actual
                                    </td>
                                </tr>
                                @endforelse

                                @if(count($this->pagosMensuales) > 0)
                                @php
                                $totalAlquiler = collect($this->pagosMensuales)->sum('alquiler_total');
                                $totalAlquilerPagado = collect($this->pagosMensuales)->sum('alquiler_pagado');
                                $totalImpuesto = collect($this->pagosMensuales)->sum('impuesto_total');
                                $totalImpuestoPagado = collect($this->pagosMensuales)->sum('impuesto_pagado');
                                @endphp
                                <tr class="bg-gray-100 dark:bg-gray-800 font-bold">
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        TOTAL
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-blue-900 dark:text-blue-300 text-center">
                                        S/ {{ number_format($totalAlquiler, 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white text-center">
                                        S/ {{ number_format($totalAlquilerPagado, 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-rose-900 dark:text-rose-300 text-center">
                                        S/ {{ number_format($totalImpuesto, 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white text-center">
                                        S/ {{ number_format($totalImpuestoPagado, 2) }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-700 dark:text-red-300">
                                        DEUDA: S/
                                        {{ number_format(max($this->totalGenerado - $this->totalAbonos, 0), 2) }}
                                    </td>
                                </tr>
                                @endif
                                @else
                                <tr>
                                    <td colspan="6"
                                        class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                        Selecciona un edificio y departamento para ver los datos
                                    </td>
                                </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </x-filament::card>

        <!-- Tabla de Detalles de Pagos -->
        <x-filament::card>
            <div class="p-0 md:p-1">
                <div class="mb-4">
                    <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                        Detalles de Pagos Realizados
                        @if($this->selectedEdificio && $this->selectedDepartamento)
                        <span class="hidden md:inline">({{ $this->clienteResumen ?: 'N/A' }})</span>
                        @endif
                    </h3>
                </div>

                <style>
                .detalles-pagos-responsive {
                    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                }

                /* Diseño para móviles - Cards como historial de abonos */
                .mobile-cards-container {
                    display: block;
                    padding: 0;
                    background-color: transparent;
                    border-radius: 0;
                    overflow: hidden;
                    width: calc(100% + 2rem);
                    margin-left: -1rem;
                    margin-right: -1rem;
                }

                .pago-item {
                    background: white;
                    margin-bottom: 0.75rem;
                    border-radius: 0;
                    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
                    overflow: hidden;
                    border-top: 1px solid #e5e7eb;
                    border-bottom: 1px solid #e5e7eb;
                    border-left: none;
                    border-right: none;
                }

                .dark .pago-item {
                    background: #1f2937;
                    border-color: #374151;
                }

                .pago-header {
                    background: #f9fafb;
                    border-bottom: 1px solid #e5e7eb;
                    padding: 0.75rem 1rem;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }

                .dark .pago-header {
                    background: #111827;
                    border-bottom-color: #374151;
                }

                .pago-cliente {
                    font-weight: 600;
                    font-size: 0.9rem;
                    color: #2c3e50;
                }

                .pago-monto {
                    font-weight: 700;
                    font-size: 1rem;
                    color: #27ae60;
                }

                .pago-body {
                    padding: 0.75rem 1rem;
                }

                .pago-info {
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    gap: 1rem;
                    margin-bottom: 0.5rem;
                    font-size: 0.85rem;
                }

                .pago-label {
                    color: #4b5563;
                    font-weight: 700;
                    flex: 1 1 auto;
                    text-transform: uppercase;
                    font-size: 0.75rem;
                    letter-spacing: 0.025em;
                }

                .dark .pago-label {
                    color: #9ca3af;
                }

                .pago-value {
                    color: #111827;
                    font-weight: 800;
                    text-align: right;
                    flex: 0 0 auto;
                }

                .dark .pago-value {
                    color: #f3f4f6;
                }

                .pago-fotos {
                    margin-top: 0.5rem;
                    padding-top: 0.5rem;
                    border-top: 1px solid #e9ecef;
                }

                .fotos-container {
                    display: flex;
                    gap: 0.5rem;
                    align-items: center;
                }

                .foto-alquiler {
                    width: 24px;
                    height: 24px;
                    border-radius: 50%;
                    object-fit: cover;
                    border: 1px solid #e9ecef;
                    cursor: pointer;
                    transition: transform 0.2s;
                }

                .foto-alquiler:hover {
                    transform: scale(1.1);
                }

                .empty-state {
                    text-align: center;
                    padding: 2rem;
                    color: #7f8c8d;
                }

                /* Tabla para PC - oculta en móvil */
                .desktop-table {
                    display: none;
                }

                /* Media queries para responsividad */
                @media (min-width: 768px) {
                    .mobile-cards-container {
                        display: none;
                    }

                    .desktop-table {
                        display: block;
                    }
                }
                </style>

                <div class="detalles-pagos-responsive">
                    <!-- Diseño para móviles - Cards -->
                    <div class="mobile-cards-container">
                        @if($this->selectedEdificio && $this->selectedDepartamento)
                        @forelse($this->detallesPagos as $detalle)
                        <div class="pago-item">
                            <div class="pago-header">
                                @php
                                $tipoPagoDetalle = (string) ($detalle['tipo_pago'] ?? 'alquiler');
                                $isGarantia = $tipoPagoDetalle === 'garantia';
                                $isImpuesto = $tipoPagoDetalle === 'impuesto';
                                @endphp
                                <div class="pago-cliente">Abono {{ $loop->iteration }}</div>
                                <div class="pago-monto">S/ {{ number_format($detalle['monto_pagado'], 2) }}</div>
                            </div>
                            <div class="pago-body">
                                <div class="pago-info">
                                    <span class="pago-label">Tipo:</span>
                                    <span class="pago-value">
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold {{ $isGarantia ? 'bg-yellow-100 text-yellow-800' : ($isImpuesto ? 'bg-rose-100 text-rose-800' : 'bg-blue-100 text-blue-800') }}">
                                            {{ $isGarantia ? 'Garantía' : ($isImpuesto ? 'Impuesto' : 'Alquiler') }}
                                        </span>
                                    </span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Cliente:</span>
                                    <span class="pago-value">{{ $this->clienteResumen ?: 'N/A' }}</span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Fecha:</span>
                                    <span
                                        class="pago-value">{{ \Carbon\Carbon::parse($detalle['fecha_pago'])->format('d/m/Y') }}</span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Mes:</span>
                                    <span class="pago-value">
                                        @php
                                        $mesNumero = (int) ($detalle['mes_correspondiente'] ??
                                        \Carbon\Carbon::parse($detalle['fecha_pago'])->format('n'));
                                        $anoNumero = (int) ($detalle['ano_correspondiente'] ??
                                        \Carbon\Carbon::parse($detalle['fecha_pago'])->format('Y'));
                                        $mesTexto = ucfirst(\Carbon\Carbon::createFromDate($anoNumero, $mesNumero,
                                        1)->locale('es')->translatedFormat('F Y'));
                                        $metodoPagoDetalle = strtolower(trim((string) ($detalle['metodo_pago'] ?? '')));
                                        $metodoPagoVisible = match ($metodoPagoDetalle) {
                                            'yape' => 'Yape',
                                            'efectivo' => 'Efectivo',
                                            default => $metodoPagoDetalle !== '' ? ucfirst($metodoPagoDetalle) : null,
                                        };
                                        @endphp
                                        {{ $mesTexto }}
                                    </span>
                                </div>
                                <div class="pago-info">
                                    @php
                                        $metodoPagoDetalleMobile = strtolower(trim((string) ($detalle['metodo_pago'] ?? '')));
                                        $metodoPagoVisibleMobile = match ($metodoPagoDetalleMobile) {
                                            'yape' => 'Yape',
                                            'efectivo' => 'Efectivo',
                                            default => $metodoPagoDetalleMobile !== '' ? ucfirst($metodoPagoDetalleMobile) : 'N/A',
                                        };
                                    @endphp
                                    <span class="pago-label">Pago:</span>
                                    <span class="pago-value">{{ $metodoPagoVisibleMobile }}</span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Cobrador:</span>
                                    <span class="pago-value">{{ $detalle['cobrador_nombre'] ?? 'N/A' }}</span>
                                </div>
                                @if($detalle['foto_1_path'] || $detalle['foto_2_path'] || $detalle['foto_3_path'])
                                <div class="pago-fotos">
                                    <div class="pago-info" style="margin-bottom: 0.25rem;">
                                        <span class="pago-label">Fotos del Pago:</span>
                                    </div>
                                    <div class="fotos-container">
                                        @if($detalle['foto_1_path'])
                                        <img src="{{ asset('storage/' . $detalle['foto_1_path']) }}" alt="Foto Pago 1"
                                            class="foto-alquiler"
                                            onclick="window.open('{{ asset('storage/' . $detalle['foto_1_path']) }}', '_blank')"
                                            title="Click para ver Foto del Pago 1">
                                        @endif
                                        @if($detalle['foto_2_path'])
                                        <img src="{{ asset('storage/' . $detalle['foto_2_path']) }}" alt="Foto Pago 2"
                                            class="foto-alquiler"
                                            onclick="window.open('{{ asset('storage/' . $detalle['foto_2_path']) }}', '_blank')"
                                            title="Click para ver Foto del Pago 2">
                                        @endif
                                        @if($detalle['foto_3_path'])
                                        <img src="{{ asset('storage/' . $detalle['foto_3_path']) }}" alt="Foto Pago 3"
                                            class="foto-alquiler"
                                            onclick="window.open('{{ asset('storage/' . $detalle['foto_3_path']) }}', '_blank')"
                                            title="Click para ver Foto del Pago 3">
                                        @endif
                                    </div>
                                </div>
                                @endif
                                @if(auth()->user()?->can('Editar Abono Resumen Alquileres') ||
                                auth()->user()?->can('Eliminar Abono Resumen Alquileres'))
                                <div class="mt-4 flex items-center justify-start gap-3">
                                    @if(auth()->user()?->can('Editar Abono Resumen Alquileres'))
                                    <form method="POST"
                                        action="{{ route('pago-alquilers.edit-from-resumen-alquiler', ['record' => $detalle['id_pago_alquiler']]) }}">
                                        @csrf
                                        <input type="hidden" name="edificio_id" value="{{ $this->selectedEdificio }}">
                                        <input type="hidden" name="departamento_id"
                                            value="{{ $this->selectedDepartamento }}">
                                        <button type="submit"
                                            class="inline-flex items-center px-4 py-2 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-gray-800 hover:bg-black text-white transition-all shadow-sm active:scale-95 border border-gray-700">
                                            <svg class="w-3.5 h-3.5 mr-1.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                            </svg>
                                            Editar
                                        </button>
                                    </form>
                                    @endif
                                    @if(auth()->user()?->can('Eliminar Abono Resumen Alquileres'))
                                    <button wire:click="confirmarEliminarPago({{ $detalle['id_pago_alquiler'] }})"
                                        class="inline-flex items-center px-4 py-2 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-white hover:bg-red-50 text-red-600 transition-all shadow-sm active:scale-95 border border-red-200 dark:bg-gray-800 dark:hover:bg-red-900/20 dark:border-red-900/30 dark:text-red-400">
                                        <svg class="w-3.5 h-3.5 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                        Eliminar
                                    </button>
                                    @endif
                                </div>
                                @endif
                            </div>
                        </div>
                        @empty
                        <div class="empty-state">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">📄</div>
                            <div style="font-size: 1.1rem; font-weight: 600; margin-bottom: 0.5rem;">Sin pagos
                                registrados</div>
                            <div>No hay pagos registrados para la selección actual.</div>
                        </div>
                        @endforelse
                        @if(count($this->detallesPagos) > 0)
                        <div class="pago-item">
                            <div class="pago-header">
                                <div class="pago-cliente">Total Abonos ({{ count($this->detallesPagos) }})</div>
                                <div class="pago-monto">S/
                                    {{ number_format(collect($this->detallesPagos)->sum('monto_pagado'), 2) }}</div>
                            </div>
                        </div>
                        @endif
                        @else
                        <div class="empty-state">
                            <div style="font-size: 3rem; margin-bottom: 1rem;">🏢</div>
                            <div style="font-size: 1.1rem; font-weight: 600; margin-bottom: 0.5rem;">Selecciona edificio
                                y departamento</div>
                            <div>Selecciona un edificio y departamento para ver los detalles.</div>
                        </div>
                        @endif
                    </div>

                    <!-- Diseño para PC - Tabla original -->
                    <div class="desktop-table overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        ITEM
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        TIPO
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        FECHA
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        COBRADOR
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        ABONO
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        MES
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        PAGO
                                    </th>
                                    <th
                                        class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        FOTOS PAGO
                                    </th>
                                    <th
                                        class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        ACCIONES
                                    </th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                @if($this->selectedEdificio && $this->selectedDepartamento)
                                @forelse($this->detallesPagos as $detalle)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        {{ $loop->iteration }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        @php
                                        $tipoPagoDetalle = (string) ($detalle['tipo_pago'] ?? 'alquiler');
                                        $isGarantia = $tipoPagoDetalle === 'garantia';
                                        $isImpuesto = $tipoPagoDetalle === 'impuesto';
                                        @endphp
                                        <span
                                            class="inline-flex items-center px-2 py-0.5 rounded text-xs font-semibold {{ $isGarantia ? 'bg-yellow-100 text-yellow-800 dark:bg-yellow-800 dark:text-yellow-100' : ($isImpuesto ? 'bg-rose-100 text-rose-800 dark:bg-rose-900/30 dark:text-rose-200' : 'bg-blue-100 text-blue-800 dark:bg-blue-800 dark:text-blue-100') }}">
                                            {{ $isGarantia ? 'Garantía' : ($isImpuesto ? 'Impuesto' : 'Alquiler') }}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                        {{ \Carbon\Carbon::parse($detalle['fecha_pago'])->format('d/m/Y') }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                        {{ $detalle['cobrador_nombre'] ?? 'N/A' }}
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        S/ {{ number_format($detalle['monto_pagado'], 2) }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-900 dark:text-white">
                                        @php
                                        $mesNumero = (int) ($detalle['mes_correspondiente'] ??
                                        \Carbon\Carbon::parse($detalle['fecha_pago'])->format('n'));
                                        $anoNumero = (int) ($detalle['ano_correspondiente'] ??
                                        \Carbon\Carbon::parse($detalle['fecha_pago'])->format('Y'));
                                        $mesTexto = ucfirst(\Carbon\Carbon::createFromDate($anoNumero, $mesNumero,
                                        1)->locale('es')->translatedFormat('F Y'));
                                        $metodoPagoDetalle = strtolower(trim((string) ($detalle['metodo_pago'] ?? '')));
                                        $metodoPagoVisible = match ($metodoPagoDetalle) {
                                            'yape' => 'Yape',
                                            'efectivo' => 'Efectivo',
                                            default => $metodoPagoDetalle !== '' ? ucfirst($metodoPagoDetalle) : null,
                                        };
                                        @endphp
                                        {{ $mesTexto }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        {{ $metodoPagoVisible ?? 'N/A' }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                        <div class="flex items-center space-x-1">
                                            @if($detalle['foto_1_path'])
                                            <img src="{{ asset('storage/' . $detalle['foto_1_path']) }}"
                                                alt="Foto Pago 1"
                                                class="h-[18px] w-[18px] rounded-full object-cover border border-gray-200 cursor-pointer hover:scale-110 transition-transform"
                                                onclick="window.open('{{ asset('storage/' . $detalle['foto_1_path']) }}', '_blank')"
                                                title="Click para ver Foto del Pago 1">
                                            @endif
                                            @if($detalle['foto_2_path'])
                                            <img src="{{ asset('storage/' . $detalle['foto_2_path']) }}"
                                                alt="Foto Pago 2"
                                                class="h-[18px] w-[18px] rounded-full object-cover border border-gray-200 cursor-pointer hover:scale-110 transition-transform"
                                                onclick="window.open('{{ asset('storage/' . $detalle['foto_2_path']) }}', '_blank')"
                                                title="Click para ver Foto del Pago 2">
                                            @endif
                                            @if($detalle['foto_3_path'])
                                            <img src="{{ asset('storage/' . $detalle['foto_3_path']) }}"
                                                alt="Foto Pago 3"
                                                class="h-[18px] w-[18px] rounded-full object-cover border border-gray-200 cursor-pointer hover:scale-110 transition-transform"
                                                onclick="window.open('{{ asset('storage/' . $detalle['foto_3_path']) }}', '_blank')"
                                                title="Click para ver Foto del Pago 3">
                                            @endif
                                            @if(!$detalle['foto_1_path'] && !$detalle['foto_2_path'] &&
                                            !$detalle['foto_3_path'])
                                            <span class="text-gray-400 text-xs">Sin fotos</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white text-right">
                                        <div class="inline-flex items-center gap-2 justify-end">
                                            @if(auth()->user()?->can('Editar Abono Resumen Alquileres'))
                                            <form method="POST"
                                                action="{{ route('pago-alquilers.edit-from-resumen-alquiler', ['record' => $detalle['id_pago_alquiler']]) }}">
                                                @csrf
                                                <input type="hidden" name="edificio_id"
                                                    value="{{ $this->selectedEdificio }}">
                                                <input type="hidden" name="departamento_id"
                                                    value="{{ $this->selectedDepartamento }}">
                                                <button type="submit"
                                                    class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-gray-800 hover:bg-black text-white transition-all shadow-sm active:scale-95 border border-gray-700">
                                                    <svg class="w-3 h-3 mr-1.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                                    </svg>
                                                    Editar
                                                </button>
                                            </form>
                                            @endif
                                            @if(auth()->user()?->can('Eliminar Abono Resumen Alquileres'))
                                            <button
                                                wire:click="confirmarEliminarPago({{ $detalle['id_pago_alquiler'] }})"
                                                class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-white hover:bg-red-50 text-red-600 transition-all shadow-sm active:scale-95 border border-red-200 dark:bg-gray-800 dark:hover:bg-red-900/20 dark:border-red-900/30 dark:text-red-400">
                                                <svg class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                                </svg>
                                                Eliminar
                                            </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @empty
                                <tr>
                                    <td colspan="9"
                                        class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                        No hay pagos registrados para la selección actual
                                    </td>
                                </tr>
                                @endforelse
                                @if(count($this->detallesPagos) > 0)
                                <tr class="bg-gray-100 dark:bg-gray-800 font-bold">
                                    <td colspan="4"
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        Total Abonos ({{ count($this->detallesPagos) }})
                                    </td>
                                    <td
                                        class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                        S/ {{ number_format(collect($this->detallesPagos)->sum('monto_pagado'), 2) }}
                                    </td>
                                    <td colspan="4" class="px-6 py-4"></td>
                                </tr>
                                @endif
                                @else
                                <tr>
                                    <td colspan="9"
                                        class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                        Selecciona un edificio y departamento para ver los detalles
                                    </td>
                                </tr>
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </x-filament::card>

        @if($this->confirmandoEliminacionPago)
        <div class="fixed inset-0 z-50 flex items-center justify-center">
            <div class="absolute inset-0 bg-black/40" wire:click="cancelarEliminarPago"></div>
            <div class="relative bg-white dark:bg-gray-900 rounded-lg shadow-xl w-full max-w-md p-6">
                <h3 class="text-lg font-semibold mb-2">Confirmar eliminación</h3>
                <p class="text-sm text-gray-600 dark:text-gray-300 mb-4">¿Desea eliminar este abono del historial?</p>
                <div class="flex justify-end gap-2">
                    <button wire:click="cancelarEliminarPago"
                        class="px-3 py-2 text-sm bg-gray-200 hover:bg-gray-300 dark:bg-gray-700 dark:hover:bg-gray-600 rounded">Cancelar</button>
                    <button wire:click="eliminarPago"
                        class="px-3 py-2 text-sm bg-red-600 hover:bg-red-700 text-white rounded">Eliminar</button>
                </div>
            </div>
        </div>
        @endif
    </div>
</x-filament::page>
