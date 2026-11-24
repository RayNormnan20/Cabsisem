<x-filament::page>
    <div class="cv-container" x-data="{ openAyuda: false }">
        <style>
        .cv-container {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }

        .cv-shell {
            padding: 1rem;
            background-color: #f8f9fa;
            border-radius: 12px;
            width: 100%;
            max-width: 100%;
        }

        .cv-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }

        .cv-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #1f2937;
        }

        .cv-help {
            padding: 0.5rem 0.75rem;
            border-radius: 10px;
            background: #1f5f8b;
            color: #fff;
            font-weight: 600;
            font-size: 0.85rem;
        }

        .cv-controls {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.5rem;
            margin-bottom: 0.75rem;
        }

        .cv-search {
            width: 100%;
            padding: 0.65rem 0.75rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #ffffff;
            font-size: 0.9rem;
        }

        .cv-periodo {
            padding: 0.65rem 0.75rem;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            background: #ffffff;
            font-size: 0.9rem;
            min-width: 140px;
        }

        .cv-indicadores {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.35rem;
            padding: 0.6rem 0.75rem;
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #eef2f7;
            margin-bottom: 0.75rem;
        }

        .cv-dot {
            width: 44px;
            height: 44px;
            border-radius: 9999px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            font-weight: 800;
            color: #111827;
            border: 2px solid rgba(0, 0, 0, 0.12);
            flex: 0 0 44px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.12);
        }

        .dot-verde {
            background: #b8f3c3;
        }

        .dot-amarillo {
            background: #ffe7a3;
        }

        .dot-rojo {
            background: #ffb3b3;
        }

        .dot-morado {
            background: #d6c7ff;
        }

        .dot-gris {
            background: #e5e7eb;
        }

        .cv-dot-btn {
            padding: 0;
            border: 0;
            background: transparent;
            cursor: pointer;
        }

        .cv-dot-active {
            outline: 3px solid rgba(59, 130, 246, 0.5);
            outline-offset: 2px;
        }

        .cv-list {
            display: flex;
            flex-direction: column;
            gap: 0.75rem;
        }

        /* Tabla Filament para PC / pantallas grandes - oculta en móvil */
        .cv-desktop-table {
            display: none;
        }

        /* En pantallas grandes: ocultar cards y mostrar la tabla */
        @media (min-width: 768px) {
            .cv-mobile-only {
                display: none !important;
            }

            .cv-desktop-table {
                display: block;
            }
        }

        .cv-card {
            background: #ffffff;
            border-radius: 14px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }

        .cv-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 0.75rem;
            padding: 0.85rem 1rem;
            background: #f8f9fa;
            border-bottom: 1px solid #e9ecef;
        }

        .cv-card-title {
            font-weight: 700;
            font-size: 0.95rem;
            color: #111827;
            max-width: 70%;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .cv-badge {
            font-size: 0.75rem;
            font-weight: 800;
            padding: 0.25rem 0.55rem;
            border-radius: 9999px;
            background: #ede9fe;
            color: #5b21b6;
        }

        .cv-card-body {
            padding: 0.75rem 0.9rem 0.9rem;
        }

        .cv-name {
            font-weight: 800;
            color: #111827;
            margin-bottom: 0.65rem;
            font-size: 0.95rem;
        }

        .cv-value.cv-value-red {
            color: #dc2626;
        }

        .cv-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 0.35rem 0.6rem;
            font-size: 0.86rem;
            margin-bottom: 0.65rem;
        }

        .cv-item {
            display: flex;
            justify-content: space-between;
            gap: 0.5rem;
            align-items: center;
            min-width: 0;
        }

        .cv-item-full {
            grid-column: 1 / -1;
        }

        .cv-label {
            color: #6b7280;
            font-weight: 600;
            flex: 0 0 auto;
        }

        .cv-value {
            color: #111827;
            font-weight: 800;
            text-align: right;
            flex: 1 1 auto;
            min-width: 0;
            white-space: normal;
            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .cv-actions {
            display: flex;
            gap: 0.5rem;
            border-top: 1px solid #eef2f7;
            padding-top: 0.75rem;
        }

        .cv-btn {
            flex: 1;
            text-align: center;
            padding: 0.55rem 0.75rem;
            border-radius: 10px;
            font-weight: 800;
            font-size: 0.85rem;
            background: #3b82f6;
            color: #fff;
            text-decoration: none;
        }

        .cv-btn-pay {
            background: #16a34a;
        }

        .cv-empty {
            text-align: center;
            padding: 2rem 1rem;
            color: #6b7280;
            background: #ffffff;
            border: 1px solid #eef2f7;
            border-radius: 12px;
        }

        .cv-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            z-index: 9999;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            padding: 1rem;
        }

        .cv-modal {
            width: 100%;
            max-width: 520px;
            background: #ffffff;
            border-radius: 14px;
            overflow: hidden;
        }

        .cv-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.9rem 1rem;
            background: #1f5f8b;
            color: #fff;
            font-weight: 800;
        }

        .cv-modal-body {
            padding: 1rem;
        }

        .cv-help-row {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.55rem 0;
            border-bottom: 1px solid #eef2f7;
        }

        .cv-help-text {
            font-size: 0.9rem;
            color: #374151;
            font-weight: 600;
        }

        /* DARK MODE SUPPORT */
        .dark .cv-shell {
            background-color: #111827;
        }

        .dark .cv-title {
            color: #f8fafc;
        }

        .dark .cv-search,
        .dark .cv-periodo {
            background: #1f2937;
            border-color: #374151;
            color: #f1f5f9;
        }

        .dark .cv-indicadores {
            background: #1f2937;
            border-color: #374151;
        }

        .dark .cv-dot {
            color: #111827;
            border-color: rgba(255, 255, 255, 0.1);
        }

        .dark .cv-card {
            background: #1f2937;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3);
        }

        .dark .cv-card-header {
            background: #111827;
            border-bottom-color: #374151;
        }

        .dark .cv-card-title {
            color: #f1f5f9;
        }

        .dark .cv-badge {
            background: #2e1065;
            color: #ddd6fe;
        }

        .dark .cv-name {
            color: #f1f5f9;
        }

        .dark .cv-label {
            color: #94a3b8;
        }

        .dark .cv-value {
            color: #f1f5f9;
        }

        .dark .cv-actions {
            border-top-color: #374151;
        }

        .dark .cv-empty {
            background: #1f2937;
            border-color: #374151;
            color: #94a3b8;
        }

        .dark .cv-modal {
            background: #1f2937;
        }

        .dark .cv-modal-header {
            background: #1e3a8a;
        }

        .dark .cv-help-row {
            border-bottom-color: #374151;
        }

        .dark .cv-help-text {
            color: #e2e8f0;
        }

        .dark .cv-help-text .text-gray-500 {
            color: #94a3b8;
        }
        </style>

        <div class="cv-shell">
            <div class="cv-topbar">
                <div class="cv-title">Créditos vencidos</div>
                <button type="button" class="cv-help" @click="openAyuda = true">Ayuda</button>
            </div>

            <div class="cv-controls">
                <input class="cv-search" type="text" wire:model.debounce.300ms="search" placeholder="Buscar" />
            </div>

            <div class="cv-indicadores">
                <button type="button" class="cv-dot-btn" wire:click="setCategoria('7_dias')" title="7 días">
                    <div class="cv-dot dot-verde {{ $this->categoria === '7_dias' ? 'cv-dot-active' : '' }}">
                        {{ $contadores['verde'] ?? 0 }}</div>
                </button>
                <button type="button" class="cv-dot-btn" wire:click="setCategoria('15_dias')" title="15 días">
                    <div class="cv-dot dot-amarillo {{ $this->categoria === '15_dias' ? 'cv-dot-active' : '' }}">
                        {{ $contadores['amarillo'] ?? 0 }}</div>
                </button>
                <button type="button" class="cv-dot-btn" wire:click="setCategoria('30_dias')" title="16 a 30 días">
                    <div class="cv-dot dot-rojo {{ $this->categoria === '30_dias' ? 'cv-dot-active' : '' }}">
                        {{ $contadores['rojo'] ?? 0 }}</div>
                </button>
                <button type="button" class="cv-dot-btn" wire:click="setCategoria('60_dias')" title="31 a 60 días">
                    <div class="cv-dot dot-morado {{ $this->categoria === '60_dias' ? 'cv-dot-active' : '' }}">
                        {{ $contadores['morado'] ?? 0 }}</div>
                </button>
                <button type="button" class="cv-dot-btn" wire:click="setCategoria('90_dias')"
                    title="Más de 60 días">
                    <div class="cv-dot dot-gris {{ $this->categoria === '90_dias' ? 'cv-dot-active' : '' }}">
                        {{ $contadores['gris'] ?? 0 }}</div>
                </button>
            </div>

            <div class="cv-list cv-mobile-only">
                @forelse($creditos as $record)
                @php
                $totalAbonos = (float) ($record->total_abonos ?? 0);
                $diasAtraso = (int) ($record->dias_atraso ?? 0);
                $fechaInicio = $record->fecha_credito ? \Carbon\Carbon::parse($record->fecha_credito) : null;
                $diasTranscurridos = $fechaInicio ? $fechaInicio->diffInDays(now()) : 0;
                $fechaCreditoFmt = $fechaInicio ? $fechaInicio->format('d M Y') : '---';
                $usuarioFmt = trim((string) ($record->usuario_creador ?? ''));
                $usuarioFmt = $usuarioFmt !== '' ? $usuarioFmt : '---';
                $interes = (float) ($record->porcentaje_interes ?? 0);
                $interesFmt = rtrim(rtrim(number_format($interes, 2, '.', ''), '0'), '.');
                if ($interesFmt === '') {
                    $interesFmt = '0';
                }
                @endphp

                <div class="cv-card">
                    <div class="cv-card-header">
                        <div class="cv-card-title">{{ $record->cliente_completo ?? 'Cliente' }}</div>
                        <div class="cv-badge">VENCIDO</div>
                    </div>
                    <div class="cv-card-body">
                        <div class="cv-grid">
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Dias vencidos</span>
                                <span class="cv-value {{ $diasAtraso > 0 ? 'cv-value-red' : '' }}">{{ $diasAtraso }}</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Capital</span>
                                <span class="cv-value">S/ {{ number_format((float) ($record->valor_credito ?? 0), 2) }}</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Abonos</span>
                                <span class="cv-value">S/ {{ number_format($totalAbonos, 2) }}</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Saldo</span>
                                <span class="cv-value">S/ {{ number_format((float) ($record->saldo_actual ?? 0), 2) }}</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Interes %</span>
                                <span class="cv-value">{{ $interesFmt }}%</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Dias Transcurridos</span>
                                <span class="cv-value">{{ $diasTranscurridos }}</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Usuario</span>
                                <span class="cv-value">{{ $usuarioFmt }}</span>
                            </div>
                            <div class="cv-item cv-item-full">
                                <span class="cv-label">Fecha</span>
                                <span class="cv-value">{{ $fechaCreditoFmt }}</span>
                            </div>
                        </div>

                        <div class="cv-actions">
                            @can('create', \App\Models\Abonos::class)
                                @if(((float) ($record->saldo_actual ?? 0)) > 0)
                                    <a class="cv-btn cv-btn-pay"
                                        href="{{ \App\Filament\Resources\AbonosResource::getUrl('create') . '?' . http_build_query(['cliente_id' => $record->id_cliente, 'credito_id' => $record->id_credito, 'return_url' => url('/creditos-vencidos')]) }}">Pagar</a>
                                @endif
                            @endcan
                            <a class="cv-btn"
                                href="{{ route('filament.resources.creditos.historial-credito', ['credito' => $record->id_credito]) }}">Ver
                                historial</a>
                        </div>
                    </div>
                </div>
                @empty
                <div class="cv-empty">
                    <div style="font-size: 2rem; margin-bottom: 0.5rem;">Sin datos</div>
                    <div>No hay créditos vencidos con los filtros aplicados.</div>
                </div>
                @endforelse
            </div>

            {{-- Tabla de Filament para PC / pantallas grandes --}}
            <div class="cv-desktop-table">
                {{ $this->table }}
            </div>
        </div>

        <div x-show="openAyuda" x-transition class="cv-modal-backdrop" style="display:none;"
            @click.self="openAyuda=false">
            <div class="cv-modal">
                <div class="cv-modal-header">
                    <div>Ayuda Créditos</div>
                    <button type="button" @click="openAyuda=false"
                        style="font-size:1rem;font-weight:800;">Cerrar</button>
                </div>
                <div class="cv-modal-body">
                    <div class="cv-help-row">
                        <div class="cv-dot dot-verde"> </div>
                        <div class="cv-help-text">
                            <span class="font-bold block">1 a 7 días</span>
                            <span class="text-xs text-gray-500">Créditos con retraso de hasta una semana desde su fecha de vencimiento.</span>
                        </div>
                    </div>
                    <div class="cv-help-row">
                        <div class="cv-dot dot-amarillo"> </div>
                        <div class="cv-help-text">
                            <span class="font-bold block">8 a 15 días</span>
                            <span class="text-xs text-gray-500">Créditos con retraso de más de una semana hasta quince días.</span>
                        </div>
                    </div>
                    <div class="cv-help-row">
                        <div class="cv-dot dot-rojo"> </div>
                        <div class="cv-help-text">
                            <span class="font-bold block">16 a 30 días</span>
                            <span class="text-xs text-gray-500">Créditos con retraso de más de quince días hasta un mes.</span>
                        </div>
                    </div>
                    <div class="cv-help-row">
                        <div class="cv-dot dot-morado"> </div>
                        <div class="cv-help-text">
                            <span class="font-bold block">31 a 60 días</span>
                            <span class="text-xs text-gray-500">Créditos con retraso de uno a dos meses.</span>
                        </div>
                    </div>
                    <div class="cv-help-row" style="border-bottom:0;">
                        <div class="cv-dot dot-gris"> </div>
                        <div class="cv-help-text">
                            <span class="font-bold block">Más de 60 días</span>
                            <span class="text-xs text-gray-500">Créditos con mora crítica superior a los dos meses.</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-filament::page>
