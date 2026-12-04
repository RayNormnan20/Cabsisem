{{-- Vista responsiva para listado de créditos --}}
<x-filament::page>
    <div class="creditos-responsive-container">
        <style>
        .creditos-responsive-container {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        /* Diseño para móviles - Cards como historial de abonos */
        .mobile-creditos-container {
            display: block;
            padding: 0;
            background-color: transparent;
            border-radius: 0;
            overflow: hidden;
            width: 100%;
            max-width: 100%;
        }

        .credito-item {
            background: white;
            margin-bottom: 0.75rem;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            border-left: 4px solid #3b82f6;
        }

        .credito-item--pagado {
            border-left-color: #f97316 !important;
        }

        .credito-header {
            background: #f8f9fa;
            border-bottom: 1px solid #e9ecef;
            padding: 0.75rem 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
        }

        .credito-header-left {
            display: flex;
            flex-direction: column;
            min-width: 0;
            flex: 1;
        }

        .credito-cliente {
            font-weight: 600;
            font-size: 0.9rem;
            color: #2c3e50;
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .credito-estado {
            font-size: 0.75rem;
            font-weight: 600;
            padding: 0.25rem 0.5rem;
            border-radius: 9999px;
        }

        .estado-activo {
            background-color: #d4edda;
            color: #155724;
        }

        .estado-pagado {
            background-color: #f8d7da;
            color: #721c24;
        }

        .credito-body {
            padding: 0.75rem 1rem;
        }

        .credito-direccion {
            font-size: 0.9rem;
            font-weight: 600;
            color: #0ea5e9;
            margin-top: 0.15rem;
            word-break: break-word;
        }

        .abono-phone-summary__row {
            border-bottom: 1px solid #f1f5f9;
            display: grid;
            gap: 8px;
            grid-template-columns: 1fr auto;
            padding: 4px 0;
        }

        .abono-phone-summary__row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .abono-phone-summary__row--compact .abono-phone-summary__label {
            color: #64748b;
            font-size: 14px;
            font-weight: 900;
        }

        .abono-phone-summary__row--compact .abono-phone-summary__value {
            font-size: 18px;
            color: #0f172a;
            font-weight: 900;
            text-align: right;
        }

        .abono-phone-summary__value--danger {
            color: #ef4444 !important;
        }

        .credito-info {
            display: flex;
            justify-content: space-between;
            margin-bottom: 0.5rem;
            font-size: 0.85rem;
        }

        .credito-info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem;
            margin-bottom: 0.5rem;
        }

        .credito-label {
            color: #7f8c8d;
            font-weight: 500;
        }

        .credito-value {
            color: #2c3e50;
            font-weight: 600;
        }

        .credito-detalle {
            background: #f8f9fa;
            padding: 0.5rem;
            border-radius: 6px;
            font-size: 0.8rem;
            margin-top: 0.5rem;
            color: #6c757d;
        }

        .credito-actions {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid #e9ecef;
        }

        .credito-action-btn {
            flex: 1;
            padding: 0.5rem;
            border-radius: 6px;
            text-align: center;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.2s;
        }

        .btn-primary {
            background-color: #3b82f6;
            color: white;
        }

        .btn-primary:hover {
            background-color: #2563eb;
        }

        .btn-secondary {
            background-color: #6b7280;
            color: white;
        }

        .btn-secondary:hover {
            background-color: #4b5563;
        }

        .btn-danger {
            background-color: #dc2626;
            color: white;
        }

        .btn-danger:hover {
            background-color: #b91c1c;
        }

        .empty-state-creditos {
            text-align: center;
            padding: 2rem;
            color: #7f8c8d;
        }

        /* DARK MODE SUPPORT */
        .dark .mobile-creditos-container {
            background-color: #111827;
        }

        .dark .credito-item {
            background: #1f2937;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.3);
            border-left-color: #2563eb;
        }

        .dark .credito-header {
            background: #111827;
            border-bottom-color: #374151;
        }

        .dark .credito-cliente {
            color: #f1f5f9;
        }

        .dark .credito-direccion {
            color: #38bdf8;
        }

        .dark .estado-activo {
            background-color: #064e3b;
            color: #a7f3d0;
        }

        .dark .estado-pagado {
            background-color: #450a0a;
            color: #fecaca;
        }

        .dark .credito-label {
            color: #94a3b8;
        }

        .dark .credito-value {
            color: #f1f5f9;
        }

        .dark .abono-phone-summary__row {
            border-bottom-color: #374151;
        }

        .dark .abono-phone-summary__row--compact .abono-phone-summary__label {
            color: #cbd5e1;
        }

        .dark .abono-phone-summary__row--compact .abono-phone-summary__value {
            color: #f1f5f9;
        }

        .dark .abono-phone-summary__value--danger {
            color: #f87171 !important;
        }

        .dark .credito-detalle {
            background: #111827;
            color: #cbd5e1;
        }

        .dark .credito-actions {
            border-top-color: #374151;
        }

        .dark .empty-state-creditos {
            color: #94a3b8;
            background: #1f2937;
            border-radius: 12px;
        }

        .dark .creditos-tabs-container a.bg-white {
            background-color: #1f2937;
            color: #94a3b8;
            border-color: #374151;
        }

        .dark .creditos-tabs-container a.bg-primary-600 {
            background-color: #2563eb;
        }

        .dark .delete-modal-content {
            background-color: #1f2937;
            color: #f1f5f9;
        }

        .dark .delete-modal-header {
            border-bottom-color: #374151;
            color: #f1f5f9;
        }

        .dark .delete-modal-footer {
            background-color: #111827;
        }

        .dark .btn-cancel {
            background-color: #374151;
            color: #f1f5f9;
        }

        .dark .btn-cancel:hover {
            background-color: #4b5563;
        }

        /* Tabla para PC - oculta en móvil */
        .desktop-creditos-table {
            display: none;
        }

        /* Media queries para responsividad */
        @media (min-width: 768px) {
            .mobile-creditos-container {
                display: none;
            }

            .desktop-creditos-table {
                display: block;
            }
        }

        /* Estilos para fechas vencidas */
        .fecha-vencida {
            color: #dc3545;
            font-weight: bold;
        }

        .fecha-normal {
            color: #28a745;
        }

        /* Estilos para los tabs responsivos */
        .creditos-tabs-container {
            display: block;
            margin-bottom: 1rem;
            padding: 0;
        }

        @media (min-width: 768px) {
            .creditos-tabs-container {
                display: none;
            }
        }
        </style>

        <!-- Tabs responsivos para móviles -->
        <div class="creditos-tabs-container">
            <div class="flex gap-2">
                @php
                $clienteIdParam = $this->clienteId ? (int) $this->clienteId : null;
                $urlCreditos = route('filament.resources.creditos.index', array_filter(['cliente_id' =>
                $clienteIdParam]));
                $urlCanceladosHoy = route('filament.resources.creditos.cancelados', array_filter(['cliente_id' =>
                $clienteIdParam]));
                $puedeVerCreditosCancelados = auth()->user()?->can('Ver Creditos Cancelados') ?? false;
                $activeKey = ($this->vista === 'cancelados_hoy') ? 'cancelados_hoy' : 'creditos';
                @endphp

                <a href="{{ $urlCreditos }}"
                    class="flex-1 text-center py-2 px-4 rounded-lg text-sm font-bold transition-all {{ $activeKey === 'creditos' ? 'bg-primary-600 text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200' }}">
                    Créditos
                </a>

                @if($puedeVerCreditosCancelados)
                @php
                // Calcular el total para el badge
                $originalVista = $this->vista;
                $this->vista = 'cancelados_hoy';
                $canceladosHoyTotal = $this->getFilteredTableQuery()->count();
                $this->vista = $originalVista;
                @endphp
                <a href="{{ $urlCanceladosHoy }}"
                    class="flex-1 text-center py-2 px-4 rounded-lg text-sm font-bold transition-all {{ $activeKey === 'cancelados_hoy' ? 'bg-primary-600 text-white shadow-md' : 'bg-white text-gray-600 border border-gray-200' }}">
                    Cancelados ({{ (int) $canceladosHoyTotal }})
                </a>
                @endif
            </div>
        </div>

        <!-- Diseño para móviles - Cards -->
        <div class="mobile-creditos-container" x-data="{ 
            showDeleteModal: false, 
            deleteCreditoId: null,
            confirmDelete() {
                const rutaId = {{ $this->clienteId ? (\App\Models\Clientes::find($this->clienteId)?->id_ruta ?? 'null') : 'null' }};
                if (rutaId) {
                    fetch(`/rutas/${rutaId}/check-cerrada`, {
                        method: 'GET',
                        headers: { 'Accept': 'application/json' }
                    })
                    .then(r => r.json())
                    .then(res => {
                        if (res.cerrada) {
                            if (typeof window.filament !== 'undefined' && window.filament.notify) {
                                window.filament.notify({
                                    title: 'Ruta cerrada',
                                    body: 'No se puede eliminar este crédito cuando la ruta está cerrada.',
                                    status: 'danger',
                                    duration: 6000
                                });
                            } else {
                                window.dispatchEvent(new CustomEvent('notification-sent', {
                                    detail: {
                                        status: 'danger',
                                        title: 'Ruta cerrada',
                                        message: 'No se puede eliminar este crédito cuando la ruta está cerrada.'
                                    }
                                }));
                            }
                            this.showDeleteModal = false;
                            this.deleteCreditoId = null;
                            return;
                        }
                        this.$wire.deleteCredito(this.deleteCreditoId);
                        this.showDeleteModal = false;
                        this.deleteCreditoId = null;
                    });
                } else {
                    this.$wire.deleteCredito(this.deleteCreditoId);
                    this.showDeleteModal = false;
                    this.deleteCreditoId = null;
                }
            }
        }">
            @if($records && $records->count() > 0)
            @foreach($records as $record)
            @php
                $esPagado = (float) ($record->saldo_actual ?? 0) <= 0;
            @endphp
            <div class="credito-item {{ $esPagado ? 'credito-item--pagado' : '' }}">
                <div class="credito-header">
                    <div class="credito-header-left">
                        <div class="credito-cliente">{{ $record->cliente->nombre_completo ?? 'Sin cliente' }}</div>
                        @php
                        $direccionCliente = trim(implode(' - ', array_filter([
                            $record->cliente?->direccion,
                            $record->cliente?->direccion2,
                        ])));
                        @endphp
                        @if($direccionCliente)
                        <div class="credito-direccion">{{ $direccionCliente }}</div>
                        @endif
                    </div>
                    <div class="credito-estado {{ $record->saldo_actual > 0 ? 'estado-activo' : 'estado-pagado' }}">
                        {{ $record->saldo_actual > 0 ? 'ACTIVO' : 'PAGADO' }}
                    </div>
                </div>
                <div class="credito-body">
                    @php
                    $diasTranscurridos = $record->fecha_credito->diffInDays(now());
                    $vencida = now()->gt($record->fecha_vencimiento) && $record->saldo_actual > 0;
                    $diasVencidos = $vencida ? $record->fecha_vencimiento->startOfDay()->diffInDays(now()->startOfDay()) : 0;
                    $abonosSum = $record->abonos()->where('es_devolucion', false)->sum('monto_abono');
                    $entregaStr = $record->conceptosCredito->map(fn($c) => "{$c->tipo_concepto}: S/ " . number_format($c->monto, 2))->join(' | ');
                    @endphp

                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Días Transcurridos</span>
                        <span class="abono-phone-summary__value">{{ $diasTranscurridos }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Días vencidos</span>
                        <span
                            class="abono-phone-summary__value {{ $diasVencidos > 0 ? 'abono-phone-summary__value--danger' : '' }}">{{ $diasVencidos }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Capital</span>
                        <span class="abono-phone-summary__value">S/ {{ number_format($record->valor_credito, 2) }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Abonos</span>
                        <span class="abono-phone-summary__value">S/ {{ number_format($abonosSum, 2) }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Saldo</span>
                        <span class="abono-phone-summary__value">S/ {{ number_format($record->saldo_actual, 2) }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Interés %</span>
                        <span class="abono-phone-summary__value"> {{ number_format($record->porcentaje_interes) }} %</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Tipo</span>
                        <span class="abono-phone-summary__value">{{ $record->dias_plazo ? ($record->dias_plazo . ' días') : '---' }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Usuario</span>
                        <span
                            class="abono-phone-summary__value">{{ optional($record->usuarioCreador)->name ?? '---' }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Fecha</span>
                        <span class="abono-phone-summary__value">{{ $record->fecha_credito->format('d/m/Y') }}</span>
                    </div>
                    <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                        <span class="abono-phone-summary__label">Entrega</span>
                        <span class="abono-phone-summary__value">{{ $entregaStr ?: '---' }}</span>
                    </div>

                    <div class="credito-actions">
                        @php
                        // Verificar si el crédito tiene abonos
                        $tieneAbonos = $record->abonos()->exists();
                        @endphp

                        {{-- Siempre mostrar Ver Historial (accede por crédito específico) --}}
                        <a href="{{ route('filament.resources.creditos.historial-credito', ['credito' => $record->id_credito]) }}"
                            class="credito-action-btn btn-primary">
                            Ver Historial
                        </a>

                        @if(!$tieneAbonos && (auth()->user()?->can('Eliminar Creditos') ?? false))
                        {{-- Si no tiene abonos, también mostrar botón para eliminar --}}
                        <button type="button"
                            x-on:click="deleteCreditoId = {{ $record->id_credito }}; showDeleteModal = true"
                            class="credito-action-btn btn-danger">
                            Eliminar
                        </button>
                        @endif
                        @if($record->conceptosCredito->where('foto_comprobante', '!=', null)->isNotEmpty())
                        <button class="credito-action-btn btn-secondary"
                            onclick="Livewire.emit('openModal', 'modal-comprobantes', {{ json_encode(['creditoId' => $record->id_credito]) }})">
                            Ver Comprobantes
                        </button>
                        @endif
                    </div>
                </div>
            </div>
            @endforeach
            @else
            <div class="empty-state-creditos">
                <div style="font-size: 3rem; margin-bottom: 1rem;">💳</div>
                <div style="font-size: 1.1rem; font-weight: 600; margin-bottom: 0.5rem;">Sin créditos disponibles</div>
                <div>No hay créditos que coincidan con los filtros aplicados.</div>
            </div>
            @endif

            <div x-show="showDeleteModal" x-transition.opacity x-cloak
                class="fixed inset-0 z-50 flex items-center justify-center p-4" style="background: rgba(0,0,0,.45);"
                x-on:click.self="showDeleteModal = false; deleteCreditoId = null"
                x-on:keydown.escape.window="showDeleteModal = false; deleteCreditoId = null">
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-sm overflow-hidden delete-modal-content">
                    <div class="px-4 py-3 border-b delete-modal-header">
                        <div class="text-base font-semibold text-gray-900 dark:text-gray-100">Eliminar Crédito</div>
                    </div>
                    <div class="px-4 py-4 text-sm text-gray-700 dark:text-gray-300">
                        ¿Está seguro de que desea eliminar este crédito?
                        <div class="mt-2 text-red-600 dark:text-red-400 font-semibold">Esta acción no se puede deshacer.</div>
                    </div>
                    <div class="px-4 py-3 bg-gray-50 dark:bg-gray-900/50 flex gap-2 justify-end delete-modal-footer">
                        <button type="button"
                            class="px-4 py-2 rounded-md text-sm font-semibold bg-gray-200 dark:bg-gray-700 text-gray-800 dark:text-gray-200 hover:bg-gray-300 dark:hover:bg-gray-600 btn-cancel"
                            x-on:click="showDeleteModal = false; deleteCreditoId = null">
                            Cancelar
                        </button>
                        <button type="button"
                            class="px-4 py-2 rounded-md text-sm font-semibold bg-red-600 text-white hover:bg-red-700"
                            x-on:click="confirmDelete()">
                            Sí, eliminar
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Diseño para PC - Tabla original de Filament -->
        <div class="desktop-creditos-table">
            {{-- Aquí se renderiza la tabla original de Filament --}}
            {{ $this->table }}
        </div>
    </div>
</x-filament::page>
