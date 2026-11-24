<x-filament::page class="pa-create-pago-alquiler-page">
    <!-- Elemento raíz único para Livewire -->
        @php
            $ua = request()->userAgent();
            $isMobileUA = is_string($ua) && preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $ua);
            $isMobileDevice = $isMobileUA;
            // ESTE DE ACA DECIDE SI SALE EN MOBILE VIEW
            // SI ES FALSE, NO SALE EN MOBILE VIEW
            $responsiveEnabled = \App\Filament\Resources\PagosAlquilerResource::shouldUseResponsiveMobileView();
            $useMobileView = $responsiveEnabled && $isMobileDevice;
            $rutaId = session('selected_ruta_id');
            $alquileresCollection = \App\Models\Alquiler::query()
                ->with(['departamento.edificio', 'inquilino'])
                ->where('estado_alquiler', 'activo')
                ->when($rutaId, function ($query) use ($rutaId) {
                    $query->whereHas('departamento', function ($q) use ($rutaId) {
                        $q->where('id_ruta', $rutaId);
                    });
                })
                ->orderByDesc('id_alquiler')
                ->get();

            $alquilerOptions = $alquileresCollection
                ->mapWithKeys(fn($a) => [
                    $a->id_alquiler =>
                        ($a->departamento?->edificio?->nombre ?? 'Sin edificio') . ' - Depto. ' .
                        ($a->departamento?->numero_departamento ?? 'S/N') . ' (' .
                        ($a->inquilino?->nombre_completo ?? 'Sin inquilino') . ')',
                ])
                ->toArray();
        @endphp
        <div class="pa-create-pago-alquiler-body" x-data="{
            tab: 'historial',
            isMobile: false,
            videoUrl: null,
            showVideoModal: false,
            pdfUrl: null,
            pdfBlobUrl: null,
            showPdfModal: false,
            forceMobileView: @js($responsiveEnabled && $useMobileView),

            async openPdf(url) {
                this.pdfUrl = url;
                this.showPdfModal = true;
                this.pdfBlobUrl = null;
                try {
                    const response = await fetch(url);
                    const blob = await response.blob();
                    this.pdfBlobUrl = URL.createObjectURL(blob);
                } catch (e) {
                    console.error('Error cargando PDF:', e);
                    this.pdfBlobUrl = url; // Fallback al original
                }
            },
            closePdf() {
                this.showPdfModal = false;
                if (this.pdfBlobUrl && this.pdfBlobUrl.startsWith('blob:')) {
                    URL.revokeObjectURL(this.pdfBlobUrl);
                }
                this.pdfBlobUrl = null;
                this.pdfUrl = null;
            },
            livewireId: @js(method_exists($this, 'getId') ? $this->getId() : null),
            callLivewire(method, ...args) {
                try {
                    if (!this.livewireId) return false;
                    if (!window.Livewire || typeof window.Livewire.find !== 'function') return false;
                    const c = window.Livewire.find(this.livewireId);
                    if (!c || typeof c.call !== 'function') return false;
                    c.call(method, ...args);
                    return true;
                } catch (e) {
                    return false;
                }
            },
            clickListadoTab(tab) {
                const selector = tab === 'alquileres'
                    ? '[data-pa-mobile-tab=alquileres]'
                    : '[data-pa-mobile-tab=abonos]';
                const btn = document.querySelector(selector);
                if (btn) btn.click();
            },
            handleMobileListadoScroll(tab) {
                const anchor = document.getElementById('pa-mobile-listado-anchor');
                if (!anchor) return false;

                if (!this.callLivewire('setMobileListadoTab', tab)) {
                    this.clickListadoTab(tab);
                }

                setTimeout(() => { anchor.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 60);
                return true;
            },
            init() {
                const update = () => { this.isMobile = !!this.forceMobileView || (window.matchMedia && window.matchMedia('(max-width: 767px)').matches); };
                update();
                window.addEventListener('resize', update);
            },
        }"
        x-init="init()"
        x-on:pagos-alquiler-scroll-historial.window="
            if (!($data && typeof $data.handleMobileListadoScroll === 'function' && $data.handleMobileListadoScroll('abonos'))) {
                tab = 'historial';
                setTimeout(() => { const el = document.getElementById('pagos-alquiler-resumen-anchor'); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }, 120);
            }
        "
        x-on:pagos-alquiler-scroll-alquileres-cliente.window="
            if (!($data && typeof $data.handleMobileListadoScroll === 'function' && $data.handleMobileListadoScroll('alquileres'))) {
                tab = 'alquileres';
                setTimeout(() => { document.getElementById('pagos-alquiler-historial-anchor')?.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 80);
            }
        ">

        <style>
            .pagos-alquiler-mobile { display: none !important; }
            .pagos-alquiler-desktop { display: block; }

            @if($responsiveEnabled)
            @media (max-width: 767px) {
                .pagos-alquiler-form-desktop { display: none !important; }
                .pagos-alquiler-desktop { display: none !important; }
                .pagos-alquiler-mobile { display: block !important; }
                .pa-create-pago-alquiler-page .filament-header { display: none !important; }
                .pa-create-pago-alquiler-page { margin-top: -36px; }
                .pa-create-pago-alquiler-body { margin-top: -24px; }
            }
            @endif

            @if($responsiveEnabled && $useMobileView)
                .pagos-alquiler-form-desktop { display: none !important; }
                .pagos-alquiler-desktop { display: none !important; }
                .pagos-alquiler-mobile { display: block !important; }
                .pa-create-pago-alquiler-page .filament-header { display: none !important; }
                .pa-create-pago-alquiler-page { margin-top: -36px; }
                .pa-create-pago-alquiler-body { margin-top: -24px; }
            @endif
        </style>

        @if($responsiveEnabled)
        <div class="pagos-alquiler-mobile"
            x-data="{
                isSubmittingPago: false,
                isUploadingPago: false,
                uploadProgress: 0,
                monto: @entangle('data.monto_pagado').defer,
                get montoNumero() {
                    const n = parseFloat(this.monto);
                    return Number.isFinite(n) ? n : 0;
                },
            }"
            x-on:pa-mobile-scroll-form-top.window="
                setTimeout(() => {
                    const el = document.getElementById('pa-mobile-form-top');
                    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    else window.scrollTo({ top: 0, behavior: 'smooth' });
                }, 80);
            "
            x-on:mobile-pago-submit-started.window="isSubmittingPago = true"
            x-on:mobile-pago-submit-finished.window="isSubmittingPago = false"
            x-on:livewire-upload-start.window="isUploadingPago = true; uploadProgress = 0"
            x-on:livewire-upload-progress.window="uploadProgress = $event.detail.progress"
            x-on:livewire-upload-finish.window="isUploadingPago = false"
            x-on:livewire-upload-error.window="isUploadingPago = false">
            <x-filament::form>
                <div id="pa-mobile-form-top"></div>
                <div wire:init="initMobileDefaults"></div>
                @once
                <style>
                    .pagos-alquiler-mobile .border-slate-200,
                    .pagos-alquiler-mobile .border-gray-200 {
                        border-color: #cbd5e1 !important;
                        border-width: 1px !important;
                    }

                    .dark .pagos-alquiler-mobile .border-slate-200,
                    .dark .pagos-alquiler-mobile .border-gray-200 {
                        border-color: #334155 !important;
                    }

                    .pagos-alquiler-mobile .border-slate-100 {
                        border-color: #cbd5e1 !important;
                    }

                    .dark .pagos-alquiler-mobile .border-slate-100 {
                        border-color: #334155 !important;
                    }

                    .pagos-alquiler-mobile .border-sky-300 {
                        border-color: #93c5fd !important;
                        border-width: 1px !important;
                    }

                    .dark .pagos-alquiler-mobile .border-sky-300 {
                        border-color: #0ea5e9 !important;
                    }

                    .pa-mobile-summary {
                        background: #fff;
                        border: 1px solid #e5e7eb;
                        border-radius: 12px;
                        overflow: hidden;
                    }

                    .dark .pa-mobile-summary {
                        background: #1e293b;
                        border-color: #334155;
                    }

                    .pa-mobile-summary__header {
                        padding: 12px 14px;
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        border-bottom: 1px solid #e5e7eb;
                        background: #fff;
                    }

                    .dark .pa-mobile-summary__header {
                        background: #1e293b;
                        border-color: #334155;
                    }

                    .pa-mobile-summary__title {
                        font-weight: 800;
                        font-size: 14px;
                        color: #0f172a;
                        letter-spacing: -.01em;
                        overflow: hidden;
                        text-overflow: ellipsis;
                        white-space: nowrap;
                        max-width: 75%;
                    }

                    .dark .pa-mobile-summary__title {
                        color: #f1f5f9;
                    }

                    .pa-mobile-summary__chev {
                        color: #0ea5e9;
                        width: 18px;
                        height: 18px;
                    }

                    .pa-mobile-summary__rows {
                        padding: 10px 14px;
                        background: #fff;
                    }

                    .dark .pa-mobile-summary__rows {
                        background: #1e293b;
                    }

                    .pa-mobile-summary__row {
                        display: grid;
                        grid-template-columns: 1fr auto;
                        gap: 8px;
                        padding: 6px 0;
                        border-top: 1px solid #f1f5f9;
                        align-items: center;
                    }

                    .dark .pa-mobile-summary__row {
                        border-color: #334155;
                    }

                    .pa-mobile-summary__row:first-child {
                        border-top: 0;
                    }

                    .pa-mobile-summary__label {
                        color: #64748b;
                        font-weight: 700;
                        font-size: 13px;
                    }

                    .dark .pa-mobile-summary__label {
                        color: #94a3b8;
                    }

                    .pa-mobile-summary__value {
                        color: #0f172a;
                        font-weight: 900;
                        font-size: 13px;
                        text-align: right;
                    }

                    .dark .pa-mobile-summary__value {
                        color: #f1f5f9;
                    }

                    .pa-mobile-pill {
                        width: 100%;
                        display: flex;
                        justify-content: center;
                        align-items: center;
                        gap: 10px;
                        padding: 10px 12px;
                        border-radius: 12px;
                        background: #22c55e;
                        color: #fff;
                        font-weight: 900;
                        font-size: 12px;
                        letter-spacing: .16em;
                        text-transform: uppercase;
                        box-shadow: 0 8px 18px rgba(34, 197, 94, .22);
                    }

                    .pa-mobile-pill--yape {
                        background: #7c3aed;
                        box-shadow: 0 8px 18px rgba(124, 58, 237, .22);
                    }

                    .pa-mobile-pill__chev {
                        width: 14px;
                        height: 14px;
                        opacity: .95;
                    }

                    .pa-mobile-dropdown {
                        position: relative;
                    }

                    .pa-mobile-dropdown__menu {
                        position: absolute;
                        z-index: 50;
                        left: 0;
                        right: 0;
                        top: calc(100% + 8px);
                        background: #fff;
                        border: 1px solid #e5e7eb;
                        border-radius: 14px;
                        overflow: hidden;
                        box-shadow: 0 12px 30px rgba(15, 23, 42, .12);
                    }

                    .dark .pa-mobile-dropdown__menu {
                        background: #1e293b;
                        border-color: #334155;
                        box-shadow: 0 12px 30px rgba(0, 0, 0, .4);
                    }

                    .pa-mobile-dropdown__item {
                        width: 100%;
                        text-align: left;
                        padding: 12px 14px;
                        font-weight: 900;
                        font-size: 12px;
                        letter-spacing: .16em;
                        text-transform: uppercase;
                        color: #0f172a;
                        background: #fff;
                        border-top: 1px solid #f1f5f9;
                    }

                    .dark .pa-mobile-dropdown__item {
                        color: #f1f5f9;
                        background: #1e293b;
                        border-color: #334155;
                    }

                    .pa-mobile-dropdown__item:first-child {
                        border-top: 0;
                    }

                    .pa-mobile-dropdown__item--active {
                        background: #f0fdf4;
                        color: #16a34a;
                    }

                    .dark .pa-mobile-dropdown__item--active {
                        background: #064e3b;
                        color: #34d399;
                    }

                    .pa-mobile-switches {
                        display: grid;
                        grid-template-columns: 1fr;
                        gap: 10px;
                    }

                    .pa-mobile-switch {
                        width: 100%;
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        padding: 12px 14px;
                        border-radius: 12px;
                        border: 2px solid #cbd5e1;
                        background: #fff;
                        font-weight: 900;
                        font-size: 12px;
                        letter-spacing: .14em;
                        text-transform: uppercase;
                        color: #0f172a;
                    }

                    .dark .pa-mobile-switch {
                        background: #1e293b;
                        border-color: #334155;
                        color: #f1f5f9;
                    }

                    .pa-mobile-switch--active {
                        border-color: #fb7185;
                        background: #fff1f2;
                        color: #be123c;
                    }

                    .dark .pa-mobile-switch--active {
                        border-color: #be123c;
                        background: #4c0519;
                        color: #fda4af;
                    }

                    .pa-mobile-switch__text {
                        display: inline-flex;
                        align-items: center;
                        gap: 8px;
                    }

                    .pa-mobile-switch__badge {
                        min-width: 56px;
                        height: 30px;
                        padding: 0 10px;
                        border-radius: 9999px;
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        font-size: 11px;
                        font-weight: 900;
                        letter-spacing: .18em;
                        border: 2px solid #cbd5e1;
                        background: #f8fafc;
                        color: #0f172a;
                    }

                    .dark .pa-mobile-switch__badge {
                        border-color: #475569;
                        background: #334155;
                        color: #f1f5f9;
                    }

                    .pa-mobile-switch__badge--off {
                        background: #f1f5f9;
                        color: #334155;
                        border-color: #cbd5e1;
                    }

                    .dark .pa-mobile-switch__badge--off {
                        background: #1e293b;
                        color: #94a3b8;
                        border-color: #334155;
                    }

                    .pa-mobile-switch__badge--on {
                        background: #fb7185;
                        color: #fff;
                        border-color: #fb7185;
                        box-shadow: 0 10px 22px rgba(251, 113, 133, .25);
                    }

                    .pa-mobile-switch__dot {
                        width: 18px;
                        height: 18px;
                        border-radius: 9999px;
                        border: 2px solid #cbd5e1;
                        display: grid;
                        place-items: center;
                    }

                    .dark .pa-mobile-switch__dot {
                        border-color: #475569;
                    }

                    .pa-mobile-switch--active .pa-mobile-switch__dot {
                        border-color: #fb7185;
                        background: #fb7185;
                    }

                    .pa-mobile-switch__dot svg {
                        width: 12px;
                        height: 12px;
                        color: #fff;
                    }
                </style>
                @endonce

                <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
                        @php
                            $selectedAlquilerIdMobile = (int) (data_get($this->data, 'id_alquiler') ?? 0);
                            $alquilerInfo = $selectedAlquilerIdMobile
                                ? \App\Models\Alquiler::with(['departamento.edificio', 'inquilino'])->find($selectedAlquilerIdMobile)
                                : null;

                            $inquilinoNombre = $alquilerInfo?->inquilino?->nombre_completo ?? '---';
                            $edificioNombre = $alquilerInfo?->departamento?->edificio?->nombre ?? '---';
                            $deptoNumero = $alquilerInfo?->departamento?->numero_departamento ?? '---';
                            $estadoAlquiler = $alquilerInfo?->estado_alquiler ?? null;
                            $precioMensual = (float) ($alquilerInfo?->precio_mensual ?? 0);
                            $depositoGarantia = (float) ($alquilerInfo?->deposito_garantia ?? 0);
                            $fechaInicioAlq = $alquilerInfo?->fecha_inicio ? \Carbon\Carbon::parse($alquilerInfo->fecha_inicio)->format('d/m/Y') : '---';
                            $fechaFinAlq = $alquilerInfo?->fecha_fin ? \Carbon\Carbon::parse($alquilerInfo->fecha_fin)->format('d/m/Y') : '---';
                            $proximoPago = $alquilerInfo?->fecha_proximo_pago ? \Carbon\Carbon::parse($alquilerInfo->fecha_proximo_pago)->format('d/m/Y') : '---';
                            $diasAtraso = (int) ($alquilerInfo?->dias_atraso ?? 0);
                            $deudaTotal = (float) ($alquilerInfo?->deuda_total ?? 0);
                            $metodoPago = (string) (data_get($this->data, 'metodo_pago') ?? '');
                            $departamentoIdForHistorial = (int) ($alquilerInfo?->id_departamento ?? 0);
                            $edificioIdForHistorial = (int) ($alquilerInfo?->departamento?->id_edificio ?? 0);
                            $alquilerIdForCreateSession = (int) ($alquilerInfo?->id_alquiler ?? 0);
                            $historialAlquileresUrl = $departamentoIdForHistorial && $edificioIdForHistorial
                                ? url('/historial-alquileres') . '?' . http_build_query([
                                    'edificio_id' => $edificioIdForHistorial,
                                    'departamento_id' => $departamentoIdForHistorial,
                                    'pa_create_alquiler_id' => $alquilerIdForCreateSession,
                                ])
                                : '';

                            $generalSettings = app(\App\Settings\GeneralSettings::class);
                            $cuentaBancariaNombre = $generalSettings->cuenta_bancaria_nombre;
                            $cuentaBancariaNumero = $generalSettings->cuenta_bancaria_numero;
                        @endphp

                    <div class="p-4 space-y-4" x-data="{
                        openAlquiler: false,
                        searchAlquiler: '',
                        alquileres: @js($alquilerOptions),
                        selectedAlquilerId: @entangle('data.id_alquiler'),
                        get filteredAlquileres() {
                            const all = this.alquileres || {};
                            const term = String(this.searchAlquiler || '').toLowerCase().trim();
                            if (!term) return all;
                            const filtered = {};
                            Object.keys(all).forEach(id => {
                                const label = String(all[id] ?? '').toLowerCase();
                                if (label.includes(term)) filtered[id] = all[id];
                            });
                            return filtered;
                        },
                        get selectedAlquilerLabel() {
                            if (!this.selectedAlquilerId) return '-- Seleccionar alquiler --';
                            const all = this.alquileres || {};
                            return all[this.selectedAlquilerId] || '-- Seleccionar alquiler --';
                        },
                        selectAlquiler(id) {
                            const next = id ? parseInt(id) : null;
                            this.selectedAlquilerId = next;
                            this.openAlquiler = false;
                            this.searchAlquiler = '';
                        }
                    }">
                        <div class="space-y-1">
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Alquiler</div>
                            <button type="button" @click="openAlquiler = !openAlquiler"
                                class="w-full flex items-center justify-between px-3 py-3 border border-slate-200 dark:border-gray-600 rounded-xl bg-white dark:bg-gray-700 text-left text-sm font-semibold text-slate-800 dark:text-gray-200">
                                <span class="truncate" x-text="selectedAlquilerLabel"></span>
                                <svg class="w-5 h-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                            @error('data.id_alquiler')
                                <div class="text-xs text-red-600 font-semibold">{{ $message }}</div>
                            @enderror

                            <div x-show="openAlquiler" x-cloak @click.away="openAlquiler = false"
                                class="mt-2 w-full bg-white dark:bg-gray-700 border border-slate-200 dark:border-gray-600 rounded-xl shadow-lg overflow-hidden">
                                <div class="p-2 border-b border-slate-100 dark:border-gray-600">
                                    <input type="text" x-model="searchAlquiler" placeholder="Buscar..."
                                        class="w-full px-3 py-2 border border-slate-200 dark:border-gray-600 rounded-lg text-sm dark:bg-gray-800 dark:text-gray-200">
                                </div>
                                <div class="max-h-56 overflow-y-auto">
                                    <button type="button" @click="selectAlquiler(null)"
                                        class="w-full px-3 py-2 text-left text-sm hover:bg-slate-50 dark:hover:bg-gray-600 dark:text-gray-200">
                                        -- Seleccionar alquiler --
                                    </button>
                                    <template x-for="[id, label] in Object.entries(filteredAlquileres)" :key="id">
                                        <button type="button" @click="selectAlquiler(id)"
                                            class="w-full px-3 py-2 text-left text-sm hover:bg-slate-50 dark:hover:bg-gray-600 dark:text-gray-200">
                                            <span x-text="label"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        @php
                            $hasAlquilerInfo = (bool) $alquilerInfo;
                            $precioMensualDisplay = $hasAlquilerInfo ? (float) $precioMensual : 0;
                            $saldoDisplay = $hasAlquilerInfo ? (float) $deudaTotal : 0;
                            $garantiaPagadaDisplay = $hasAlquilerInfo ? (float) (data_get($this->garantiaData, 'pagado') ?? 0) : 0;
                            $contratoRegistrado = $hasAlquilerInfo ? !empty($alquilerInfo->contrato_path) : null;
                            $videoRegistrado = $hasAlquilerInfo ? !empty($alquilerInfo->video_path) : null;
                            $modalidad = ! $hasAlquilerInfo
                                ? '---'
                                : ($alquilerInfo->tipo_alquiler === null
                                    ? '---'
                                    : (((int) $alquilerInfo->tipo_alquiler) === 1 ? 'F.' : 'NO F.'));
                        @endphp
                        <div class="pa-mobile-summary">
                            <div class="pa-mobile-summary__rows">
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Nombre</div>
                                    <div class="pa-mobile-summary__value">{{ $hasAlquilerInfo ? $inquilinoNombre : '---' }}</div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Fecha de ingreso</div>
                                    <div class="pa-mobile-summary__value">{{ $hasAlquilerInfo ? $fechaInicioAlq : '---' }}</div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Alquiler</div>
                                    <div class="pa-mobile-summary__value">S/ {{ number_format($precioMensualDisplay, 2) }}</div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Saldo</div>
                                    <div class="pa-mobile-summary__value">S/ {{ number_format($saldoDisplay, 2) }}</div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Garantía cancelada</div>
                                    <div class="pa-mobile-summary__value">S/ {{ number_format($garantiaPagadaDisplay, 2) }}</div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Contrato registrado</div>
                                    <div class="pa-mobile-summary__value">
                                        @if($hasAlquilerInfo && $contratoRegistrado)
                                            <button type="button" 
                                               x-on:click="openPdf('{{ asset('storage/' . $alquilerInfo->contrato_path) }}')"
                                               class="inline-flex items-center px-2 py-0.5 rounded-md bg-blue-100 text-blue-700 text-[10px] font-black uppercase tracking-widest border border-blue-200">
                                                VER PDF
                                            </button>
                                        @elseif($hasAlquilerInfo)
                                            NO
                                        @else
                                            ---
                                        @endif
                                    </div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Video</div>
                                    <div class="pa-mobile-summary__value">
                                        @if($hasAlquilerInfo && $videoRegistrado)
                                            <button type="button" 
                                                x-on:click="$dispatch('open-video-modal', { url: '{{ asset('storage/' . $alquilerInfo->video_path) }}' })"
                                                class="inline-flex items-center px-2 py-0.5 rounded-md bg-purple-100 text-purple-700 text-[10px] font-black uppercase tracking-widest border border-purple-200">
                                                VER VIDEO
                                            </button>
                                        @elseif($hasAlquilerInfo)
                                            NO
                                        @else
                                            ---
                                        @endif
                                    </div>
                                </div>
                                <div class="pa-mobile-summary__row">
                                    <div class="pa-mobile-summary__label">Modalidad</div>
                                    <div class="pa-mobile-summary__value">{{ $modalidad }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Fecha de pago</div>
                            <input type="date" wire:model.defer="data.fecha_pago"
                                class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-3 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                            @error('data.fecha_pago')
                                <div class="text-xs text-red-600 font-semibold">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="pa-mobile-dropdown" x-data="{ openMetodo: false }">
                            @if($cuentaBancariaNombre || $cuentaBancariaNumero)
                                <div class="mb-2 text-center px-2 leading-6"
                                    x-show="$wire.data.metodo_pago === 'transferencia'"
                                    x-cloak>
                                    @if($cuentaBancariaNombre)
                                        <div class="text-sm font-bold text-sky-700 dark:text-sky-400">Titular: {{ $cuentaBancariaNombre }}</div>
                                    @endif
                                    @if($cuentaBancariaNumero)
                                        <div class="text-sm font-bold text-sky-700 dark:text-sky-400">Cuenta: {{ $cuentaBancariaNumero }}</div>
                                    @endif
                                </div>
                            @endif
                            <button type="button" class="pa-mobile-pill {{ in_array($metodoPago, ['Yape', 'yape'], true) ? 'pa-mobile-pill--yape' : '' }}" x-on:click="openMetodo = !openMetodo">
                                <span>{{ $metodoPago ? strtoupper($metodoPago) : 'SELECCIONAR' }}</span>
                                <svg xmlns="http://www.w3.org/2000/svg" class="pa-mobile-pill__chev" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>
                            <div class="pa-mobile-dropdown__menu" x-show="openMetodo" x-cloak @click.away="openMetodo = false">
                                <button type="button"
                                    class="pa-mobile-dropdown__item {{ $metodoPago === 'efectivo' ? 'pa-mobile-dropdown__item--active' : '' }}"
                                    wire:click="$set('data.metodo_pago', 'efectivo'); $set('data.referencia_pago', '')" x-on:click="openMetodo = false">
                                    EFECTIVO
                                </button>
                                <button type="button"
                                    class="pa-mobile-dropdown__item {{ $metodoPago === 'Yape' ? 'pa-mobile-dropdown__item--active' : '' }}"
                                    wire:click="$set('data.metodo_pago', 'Yape'); $set('data.referencia_pago', '')" x-on:click="openMetodo = false">
                                    YAPE
                                </button>
                                <button type="button"
                                    class="pa-mobile-dropdown__item {{ $metodoPago === 'transferencia' ? 'pa-mobile-dropdown__item--active' : '' }}"
                                    wire:click="$set('data.metodo_pago', 'transferencia')" x-on:click="openMetodo = false">
                                    TRANSFERENCIA
                                </button>
                            </div>
                            @error('data.metodo_pago')
                                <div class="text-xs text-red-600 font-semibold mt-2">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="space-y-1" x-show="$wire.data.metodo_pago === 'transferencia'" x-cloak>
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Nro. de Operación</div>
                            <input type="text" wire:model.defer="data.referencia_pago"
                                class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-3 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700"
                                placeholder="Ingresa el número de operación">
                            @error('data.referencia_pago')
                                <div class="text-xs text-red-600 font-semibold">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="space-y-2">
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Monto</div>
                            <div class="flex items-center gap-2">
                                <button type="button"
                                    class="w-10 h-10 rounded-xl bg-sky-500 text-white text-2xl font-black shadow-sm"
                                    wire:click="decrementMontoPago">
                                    -
                                </button>
                                <input type="number" step="0.01" min="0" wire:model.defer="data.monto_pagado" x-model.number="monto"
                                    class="flex-1 min-w-0 h-10 border-2 border-slate-500 dark:border-gray-500 rounded-xl px-3 text-center text-2xl font-black text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                <button type="button"
                                    class="w-10 h-10 rounded-xl bg-sky-500 text-white text-2xl font-black shadow-sm"
                                    wire:click="incrementMontoPago">
                                    +
                                </button>
                            </div>
                            @error('data.monto_pagado')
                                <div class="text-xs text-red-600 font-semibold">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button"
                                class="w-12 h-12 rounded-xl bg-rose-500 text-white font-black text-xl disabled:opacity-60 disabled:cursor-not-allowed"
                                x-bind:disabled="!selectedAlquilerId"
                                x-on:click="if (!selectedAlquilerId) return; @if($historialAlquileresUrl) window.location.href = @js($historialAlquileresUrl); @endif"
                                title="Historial">
                                ≡
                            </button>
                            @if($this->mobileEditingPagoId)
                                <button type="button"
                                    class="flex-1 h-12 rounded-xl bg-blue-600 text-white text-[12px] font-black uppercase tracking-widest shadow active:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed"
                                    x-bind:disabled="!selectedAlquilerId || isSubmittingPago || isUploadingPago || montoNumero <= 0 || @js($this->debeBloquearBotonRegistroAbono())"
                                    x-on:click="if (!isSubmittingPago && !isUploadingPago) { isSubmittingPago = true }"
                                    wire:click.prevent="saveMobileEditPago"
                                    wire:loading.attr="disabled"
                                    wire:target="saveMobileEditPago,mobileFoto1Upload,mobileFoto2Upload,mobileFoto3Upload">
                                    <span x-show="!isSubmittingPago && !isUploadingPago">Guardar</span>
                                    <span x-cloak x-show="isUploadingPago">SUBIENDO...</span>
                                    <span x-cloak x-show="!isUploadingPago && isSubmittingPago">PROCESANDO...</span>
                                </button>
                            @else
                                <button type="button"
                                    class="flex-1 h-12 rounded-xl bg-blue-600 text-white text-[12px] font-black uppercase tracking-widest shadow active:bg-blue-700 disabled:opacity-60 disabled:cursor-not-allowed"
                                    x-bind:disabled="!selectedAlquilerId || isSubmittingPago || isUploadingPago || montoNumero <= 0 || @js($this->debeBloquearBotonRegistroAbono())"
                                    x-on:click="if (!isSubmittingPago && !isUploadingPago) { isSubmittingPago = true }"
                                    wire:click.prevent="create"
                                    wire:loading.attr="disabled"
                                    wire:target="create,mobileFoto1Upload,mobileFoto2Upload,mobileFoto3Upload">
                                    <span x-show="!isSubmittingPago && !isUploadingPago">Registrar</span>
                                    <span x-cloak x-show="isUploadingPago">SUBIENDO...</span>
                                    <span x-cloak x-show="!isUploadingPago && isSubmittingPago">PROCESANDO...</span>
                                </button>
                            @endif
                            <button type="button"
                                class="w-12 h-12 rounded-xl bg-purple-600 text-white font-black text-xl disabled:opacity-60 disabled:cursor-not-allowed"
                                x-bind:disabled="!selectedAlquilerId"
                                x-on:click="if (!selectedAlquilerId) return; window.dispatchEvent(new CustomEvent('pagos-alquiler-scroll-alquileres-cliente'))"
                                title="Alquileres">
                                ▣
                            </button>
                        </div>
                        @if($this->mobileEditingPagoId)
                            <button type="button" wire:click="cancelMobileEditPago" class="text-[11px] font-black text-slate-500">
                                Cancelar edición
                            </button>
                        @endif
                        @if($this->mensajeBloqueoRegistroAbono)
                            <div class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-[11px] font-bold text-red-600">
                                {{ $this->mensajeBloqueoRegistroAbono }}
                            </div>
                        @endif

                        <div class="pa-mobile-switches">
                            <button type="button" wire:click="$toggle('data.es_garantia')"
                                class="pa-mobile-switch {{ data_get($this->data, 'es_garantia') ? 'pa-mobile-switch--active' : '' }}">
                                <span class="pa-mobile-switch__text">Es Garantía</span>
                                <span class="pa-mobile-switch__badge {{ data_get($this->data, 'es_garantia') ? 'pa-mobile-switch__badge--on' : 'pa-mobile-switch__badge--off' }}">
                                    {{ data_get($this->data, 'es_garantia') ? 'SI' : 'NO' }}
                                </span>
                            </button>
                            <button type="button" wire:click="$toggle('data.es_impuesto')"
                                class="pa-mobile-switch {{ data_get($this->data, 'es_impuesto') ? 'pa-mobile-switch--active' : '' }}">
                                <span class="pa-mobile-switch__text">Es Impuesto</span>
                                <span class="pa-mobile-switch__badge {{ data_get($this->data, 'es_impuesto') ? 'pa-mobile-switch__badge--on' : 'pa-mobile-switch__badge--off' }}">
                                    {{ data_get($this->data, 'es_impuesto') ? 'SI' : 'NO' }}
                                </span>
                            </button>
                        </div>

                        @php
                            $meses = [
                                1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
                                7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
                            ];
                        @endphp

                        <div class="rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-800 p-3 space-y-3">
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Período</div>
                            <div class="grid grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Mes</div>
                                    <select wire:model.live="data.mes_correspondiente"
                                        class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-3 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                        @foreach($meses as $k => $v)
                                            <option value="{{ $k }}">{{ $v }}</option>
                                        @endforeach
                                    </select>
                                    @error('data.mes_correspondiente')
                                        <div class="text-xs text-red-600 font-semibold">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="space-y-1">
                                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Año</div>
                                    <input type="number" min="2020" max="2050" wire:model.live="data.ano_correspondiente"
                                        class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-3 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                    @error('data.ano_correspondiente')
                                        <div class="text-xs text-red-600 font-semibold">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Observaciones</div>
                            <textarea rows="3" wire:model.defer="data.observaciones"
                                class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-3 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700"
                                placeholder="Escribe un comentario u observación"></textarea>
                        </div>

                        <div class="rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-800 p-3 space-y-3">
                            <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Fotos</div>
                            <div class="space-y-2">
                                <div x-cloak x-show="isUploadingPago" class="w-full rounded-xl border border-sky-200 bg-sky-50 dark:bg-sky-900/30 px-4 py-3 text-center">
                                    <div class="text-[12px] font-black text-slate-700 dark:text-sky-300">Subiendo imagen... <span x-text="uploadProgress + '%'"></span></div>
                                    <div class="text-[10px] font-bold text-slate-500 dark:text-sky-400">Espera un momento para registrar</div>
                                </div>
                                @php
                                    $foto1 = $this->mobileFoto1Upload;
                                    $foto2 = $this->mobileFoto2Upload;
                                    $foto3 = $this->mobileFoto3Upload;
                                    $existingFoto1Path = $this->mobileExistingFotoPaths[1] ?? null;
                                    $existingFoto2Path = $this->mobileExistingFotoPaths[2] ?? null;
                                    $existingFoto3Path = $this->mobileExistingFotoPaths[3] ?? null;
                                    $existingFoto1Url = $existingFoto1Path ? asset('storage/' . $existingFoto1Path) : null;
                                    $existingFoto2Url = $existingFoto2Path ? asset('storage/' . $existingFoto2Path) : null;
                                    $existingFoto3Url = $existingFoto3Path ? asset('storage/' . $existingFoto3Path) : null;
                                    $foto1Url = $foto1 instanceof \Livewire\TemporaryUploadedFile ? $foto1->temporaryUrl() : $existingFoto1Url;
                                    $foto2Url = $foto2 instanceof \Livewire\TemporaryUploadedFile ? $foto2->temporaryUrl() : $existingFoto2Url;
                                    $foto3Url = $foto3 instanceof \Livewire\TemporaryUploadedFile ? $foto3->temporaryUrl() : $existingFoto3Url;
                                @endphp
                                <div class="space-y-2">
                                    <label class="block">
                                        <input id="pa-foto-1" type="file" accept="image/png,image/jpeg,image/jpg" wire:model="mobileFoto1Upload" class="hidden">
                                        @if($foto1Url)
                                            <div x-cloak x-show="!isUploadingPago" class="relative w-full overflow-hidden rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-700">
                                                <img src="{{ $foto1Url }}" alt="Foto 1" class="w-full h-44 object-cover">
                                                <button type="button" wire:click="clearMobileFoto(1)"
                                                    class="absolute top-2 right-2 w-9 h-9 rounded-full bg-black/70 text-white font-black text-lg">
                                                    ×
                                                </button>
                                            </div>
                                        @else
                                            <div class="w-full rounded-xl border border-dashed border-sky-300 bg-sky-50 dark:bg-sky-900/20 px-4 py-4 text-center">
                                                <div class="text-[12px] font-black text-slate-700 dark:text-sky-300">Seleccionar imagen</div>
                                                <div class="text-[10px] font-bold text-slate-500 dark:text-sky-400">PNG o JPG</div>
                                            </div>
                                        @endif
                                    </label>

                                    <label class="block">
                                        <input id="pa-foto-2" type="file" accept="image/png,image/jpeg,image/jpg" wire:model="mobileFoto2Upload" class="hidden">
                                        @if($foto2Url)
                                            <div x-cloak x-show="!isUploadingPago" class="relative w-full overflow-hidden rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-700">
                                                <img src="{{ $foto2Url }}" alt="Foto 2" class="w-full h-44 object-cover">
                                                <button type="button" wire:click="clearMobileFoto(2)"
                                                    class="absolute top-2 right-2 w-9 h-9 rounded-full bg-black/70 text-white font-black text-lg">
                                                    ×
                                                </button>
                                            </div>
                                        @else
                                            <div class="w-full rounded-xl border border-dashed border-sky-300 bg-sky-50 dark:bg-sky-900/20 px-4 py-4 text-center">
                                                <div class="text-[12px] font-black text-slate-700 dark:text-sky-300">Seleccionar imagen</div>
                                                <div class="text-[10px] font-bold text-slate-500 dark:text-sky-400">PNG o JPG</div>
                                            </div>
                                        @endif
                                    </label>

                                    <label class="block">
                                        <input id="pa-foto-3" type="file" accept="image/png,image/jpeg,image/jpg" wire:model="mobileFoto3Upload" class="hidden">
                                        @if($foto3Url)
                                            <div x-cloak x-show="!isUploadingPago" class="relative w-full overflow-hidden rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-700">
                                                <img src="{{ $foto3Url }}" alt="Foto 3" class="w-full h-44 object-cover">
                                                <button type="button" wire:click="clearMobileFoto(3)"
                                                    class="absolute top-2 right-2 w-9 h-9 rounded-full bg-black/70 text-white font-black text-lg">
                                                    ×
                                                </button>
                                            </div>
                                        @else
                                            <div class="w-full rounded-xl border border-dashed border-sky-300 bg-sky-50 dark:bg-sky-900/20 px-4 py-4 text-center">
                                                <div class="text-[12px] font-black text-slate-700 dark:text-sky-300">Seleccionar imagen</div>
                                                <div class="text-[10px] font-bold text-slate-500 dark:text-sky-400">PNG o JPG</div>
                                            </div>
                                        @endif
                                    </label>
                                </div>
                                @error('mobileFoto1Upload') <div class="text-xs text-red-600 font-semibold">{{ $message }}</div> @enderror
                                @error('mobileFoto2Upload') <div class="text-xs text-red-600 font-semibold">{{ $message }}</div> @enderror
                                @error('mobileFoto3Upload') <div class="text-xs text-red-600 font-semibold">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                </div>
            </x-filament::form>
        </div>

            <div id="pa-mobile-listado-anchor" class="md:hidden mt-6 -mx-3">
                <div class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-200 dark:border-gray-700 shadow-sm overflow-hidden">
                    <div class="px-3 pt-4 pb-3 border-b border-gray-100 dark:border-gray-700">
                        <div class="flex items-center justify-between gap-3">
                            <div class="text-[11px] font-black text-slate-400 uppercase tracking-widest">Listado</div>
                            <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 dark:bg-gray-700 p-1">
                                <button type="button" data-pa-mobile-tab="abonos" wire:click="setMobileListadoTab('abonos')"
                                    class="h-8 px-3 rounded-lg text-[10px] font-black uppercase tracking-widest {{ $this->mobileListadoTab === 'abonos' ? 'bg-blue-600 text-white shadow-sm' : 'bg-transparent text-slate-600 dark:text-gray-400' }}">
                                    Abonos
                                </button>
                                <button type="button" data-pa-mobile-tab="alquileres" wire:click="setMobileListadoTab('alquileres')"
                                    class="h-8 px-3 rounded-lg text-[10px] font-black uppercase tracking-widest {{ $this->mobileListadoTab === 'alquileres' ? 'bg-blue-600 text-white shadow-sm' : 'bg-transparent text-slate-600 dark:text-gray-400' }}">
                                    Alquileres
                                </button>
                            </div>
                        </div>

                        @php
                            $mobileDesdeLabel = $this->mobileDesde ? \Carbon\Carbon::parse($this->mobileDesde)->format('d/m/Y') : now()->format('d/m/Y');
                            $mobileHastaLabel = $this->mobileHasta ? \Carbon\Carbon::parse($this->mobileHasta)->format('d/m/Y') : $mobileDesdeLabel;
                            $mobileTipoFechaLabel = $this->mobileTipoFecha === 'created_at' ? 'Fecha de registro' : 'Fecha de pago';
                        @endphp

                        <div class="mt-3" x-data="{ openFilters: false }">
                            <button type="button" x-on:click="openFilters = !openFilters"
                                class="w-full rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-3 text-left">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="text-[12px] font-black text-slate-800 dark:text-gray-200 truncate">
                                            {{ $mobileDesdeLabel }} - {{ $mobileHastaLabel }}
                                        </div>
                                        <div class="mt-0.5 text-[11px] font-bold text-slate-500 dark:text-gray-400 truncate">
                                            {{ $mobileTipoFechaLabel }}
                                        </div>
                                    </div>
                                    <svg class="w-5 h-5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </div>
                            </button>

                            <div class="mt-2 rounded-xl border border-slate-200 dark:border-gray-600 bg-white dark:bg-gray-700 p-3 space-y-3" x-show="openFilters" x-cloak>
                                <div class="space-y-1">
                                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Período</div>
                                    <select wire:model="mobilePeriodoSeleccionado"
                                        class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-800">
                                        <option value="hoy">Hoy</option>
                                        <option value="ayer">Ayer</option>
                                        <option value="esta_semana">Esta semana</option>
                                        <option value="semana_pasada">Semana pasada</option>
                                        <option value="ultimas_2_semanas">Últimas 2 semanas</option>
                                        <option value="este_mes">Este mes</option>
                                        <option value="mes_pasado">Mes pasado</option>
                                        <option value="personalizado">Personalizado</option>
                                    </select>
                                </div>

                                <div class="space-y-1">
                                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Tipo de fecha</div>
                                    <select wire:model="mobileTipoFecha"
                                        class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-800">
                                        <option value="created_at">Fecha de registro</option>
                                        <option value="fecha_pago">Fecha de pago</option>
                                    </select>
                                </div>

                                <div class="space-y-1">
                                    <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Rango personalizado</div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="date" wire:model="mobileDesde"
                                            class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-800">
                                        <input type="date" wire:model="mobileHasta"
                                            class="w-full border border-slate-200 dark:border-gray-600 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-800">
                                    </div>
                                </div>

                                <div class="flex items-center justify-between">
                                    <button type="button" wire:click="resetMobileListadoFilters"
                                        class="text-[11px] font-black text-slate-500 dark:text-gray-400">
                                        Limpiar filtros
                                    </button>
                                    <div class="text-[11px] font-black text-slate-500 dark:text-gray-400">
                                        {{ $this->mobileTipoFecha === 'created_at' ? 'Filtrar por fecha de registro' : 'Filtrar por fecha de pago' }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="px-3 py-4">
                        @if($this->mobileListadoTab === 'abonos')
                            @php
                                $pagosList = $this->mobilePagosListado;
                            @endphp
                            <div class="space-y-3">
                                @forelse($pagosList as $pago)
                                    @php
                                        $edificio = $pago->alquiler?->departamento?->edificio?->nombre ?? 'Edificio';
                                        $depto = $pago->alquiler?->departamento?->numero_departamento ?? 'S/N';
                                        $cliente = $pago->alquiler?->inquilino?->nombre_completo ?? 'Cliente';
                                        $registrado = $pago->usuarioRegistro?->name ?? '---';
                                        $fechaPago = $pago->fecha_pago ? \Carbon\Carbon::parse($pago->fecha_pago)->format('d/m/Y') : '---';
                                        $periodo = str_pad((int) $pago->mes_correspondiente, 2, '0', STR_PAD_LEFT) . '/' . (int) $pago->ano_correspondiente;
                                        $metodo = (string) ($pago->metodo_pago ?? '');
                                        $tipo = (string) ($pago->tipo_pago ?? 'alquiler');
                                        $tieneFotos = !empty($pago->foto_1_path) || !empty($pago->foto_2_path) || !empty($pago->foto_3_path);
                                        $user = auth()->user();
                                        $canEditPago = $user ? $user->can('update', $pago) : false;
                                        $canDeletePago = $user ? $user->can('delete', $pago) : false;
                                        $canViewPago = $user ? $user->can('view', $pago) : false;
                                        $canViewFotos = $tieneFotos && $canViewPago;
                                        $actionsCount = ($canEditPago ? 1 : 0) + ($canViewFotos ? 1 : 0) + ($canDeletePago ? 1 : 0);
                                        $actionsGrid = $actionsCount >= 3 ? 'grid-cols-3' : ($actionsCount === 2 ? 'grid-cols-2' : 'grid-cols-1');
                                    @endphp
                                    <div class="rounded-2xl border border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-sm overflow-hidden">
                                        <div class="px-3 py-3 bg-slate-50 dark:bg-gray-700 border-b border-slate-100 dark:border-gray-600 flex items-center justify-between gap-3">
                                            <div class="min-w-0">
                                                <div class="text-[12px] font-black text-slate-800 dark:text-gray-200 truncate">{{ $edificio }} - {{ $depto }}</div>
                                                <div class="text-[11px] font-bold text-slate-500 dark:text-gray-400 truncate">{{ $cliente }}</div>
                                            </div>
                                            <div class="text-right">
                                                <div class="text-[13px] font-black text-emerald-600">S/ {{ number_format((float) $pago->monto_pagado, 2) }}</div>
                                                @php
                                                    $tipoLabel = match ($tipo) {
                                                        'garantia' => 'GARANTIA',
                                                        'impuesto' => 'IMPUESTO',
                                                        default => 'ALQUILER',
                                                    };
                                                    $tipoClass = match ($tipo) {
                                                        'garantia' => 'text-amber-600',
                                                        'impuesto' => 'text-rose-600',
                                                        default => 'text-blue-600',
                                                    };
                                                @endphp
                                                <div class="text-[10px] font-black uppercase tracking-widest {{ $tipoClass }}">{{ $tipoLabel }}</div>
                                            </div>
                                        </div>
                                        <div class="px-3 py-3 space-y-2 text-[12px]">
                                            <div class="flex justify-between">
                                                <span class="text-slate-500 dark:text-gray-400 font-semibold">Fecha</span>
                                                <span class="text-slate-800 dark:text-gray-200 font-black">{{ $fechaPago }}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-slate-500 dark:text-gray-400 font-semibold">Período</span>
                                                <span class="text-slate-800 dark:text-gray-200 font-black">{{ $periodo }}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-slate-500 dark:text-gray-400 font-semibold">Método</span>
                                                <span class="text-slate-800 dark:text-gray-200 font-black">{{ strtoupper($metodo) }}</span>
                                            </div>
                                            <div class="flex justify-between">
                                                <span class="text-slate-500 dark:text-gray-400 font-semibold">Registrado</span>
                                                <span class="text-slate-800 dark:text-gray-200 font-black">{{ $registrado }}</span>
                                            </div>
                                        </div>
                                        <div class="px-3 pb-4">
                                            @if($actionsCount > 0)
                                                <div class="grid {{ $actionsGrid }} gap-2">
                                                    @if($canEditPago)
                                                        <button type="button" wire:click="editMobilePago({{ (int) $pago->id_pago_alquiler }})"
                                                            class="h-11 w-full rounded-xl bg-blue-600 text-white grid place-items-center active:bg-blue-700">
                                                            <svg viewBox="0 0 24 24" fill="none" class="w-5 h-5" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 3.487a2.25 2.25 0 013.182 3.182L7.5 19.213 3 21l1.787-4.5L16.862 3.487z" />
                                                            </svg>
                                                        </button>
                                                    @endif
                                                    @if($canViewFotos)
                                                        <button type="button" wire:click="openMobilePagoFotos({{ (int) $pago->id_pago_alquiler }})"
                                                            class="h-11 w-full rounded-xl bg-slate-800 text-white grid place-items-center active:bg-slate-900">
                                                            <svg viewBox="0 0 24 24" fill="none" class="w-5 h-5" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12S5.25 5.25 12 5.25 21.75 12 21.75 12 18.75 18.75 12 18.75 2.25 12 2.25 12z" />
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15a3 3 0 100-6 3 3 0 000 6z" />
                                                            </svg>
                                                        </button>
                                                    @endif
                                                    @if($canDeletePago)
                                                        <button type="button" wire:click="confirmDeleteMobilePago({{ (int) $pago->id_pago_alquiler }})"
                                                            class="h-11 w-full rounded-xl bg-rose-600 text-white text-[10px] font-black uppercase tracking-widest active:bg-rose-700">
                                                            Borrar
                                                        </button>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <div class="flex flex-col items-center justify-center py-10 bg-white dark:bg-gray-800 rounded-2xl border-2 border-dashed border-slate-100 dark:border-gray-700">
                                        <div class="text-[11px] font-black text-slate-400 dark:text-gray-500 uppercase tracking-widest">Sin registros</div>
                                    </div>
                                @endforelse

                                @if(count($pagosList) > 0)
                                    <div class="mt-4 space-y-2">
                                        @foreach($this->getUsuariosResumen() as $usuario)
                                             <div class="bg-slate-50 dark:bg-gray-800/50 rounded-2xl p-3 border border-slate-100">
                                                 <div class="mb-2">
                                                     <span class="text-[13px] font-black text-slate-800 dark:text-gray-200">
                                                         {{ $usuario['name'] }}
                                                     </span>
                                                 </div>
                                                 <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                                       @if(($usuario['efectivo'] ?? 0) > 0)
                                                           <div class="flex items-center gap-0.5 whitespace-nowrap">
                                                               <span class="text-[10px] font-black text-slate-400 uppercase tracking-tighter">EFECTIVO:</span>
                                                               <span class="text-[11px] font-black text-emerald-600">S/{{ number_format($usuario['efectivo'], 2) }}</span>
                                                           </div>
                                                       @endif
 
                                                       @if(($usuario['yape'] ?? 0) > 0)
                                                           <div class="flex items-center gap-0.5 whitespace-nowrap">
                                                               <span class="text-[10px] font-black text-slate-400 uppercase tracking-tighter">YAPE:</span>
                                                               <span class="text-[11px] font-black text-purple-600">S/{{ number_format($usuario['yape'], 2) }}</span>
                                                           </div>
                                                       @endif
 
                                                       @if(($usuario['garantia'] ?? 0) > 0)
                                                           <div class="flex items-center gap-0.5 whitespace-nowrap">
                                                               <span class="text-[10px] font-black text-slate-400 uppercase tracking-tighter">GARANTÍA:</span>
                                                               <span class="text-[11px] font-black text-amber-600">S/{{ number_format($usuario['garantia'], 2) }}</span>
                                                           </div>
                                                       @endif

                                                       @if(($usuario['impuesto'] ?? 0) > 0)
                                                           <div class="flex items-center gap-0.5 whitespace-nowrap">
                                                               <span class="text-[10px] font-black text-slate-400 uppercase tracking-tighter">IMPUESTO:</span>
                                                               <span class="text-[11px] font-black text-rose-600">S/{{ number_format($usuario['impuesto'], 2) }}</span>
                                                           </div>
                                                       @endif

                                                       @if(($usuario['total_e'] ?? 0) > 0)
                                                           <div class="flex items-center gap-0.5 whitespace-nowrap pt-1 sm:pt-0 sm:border-l sm:pl-2 sm:ml-1 border-slate-200 w-full sm:w-auto border-t sm:border-t-0">
                                                               <span class="text-[10px] font-black text-slate-400 uppercase tracking-tighter">TOTAL EFECTIVO:</span>
                                                               <span class="text-[11px] font-black text-blue-600">S/{{ number_format($usuario['total_e'], 2) }}</span>
                                                           </div>
                                                       @endif
                                                   </div>
                                             </div>
                                         @endforeach
                                    </div>
                                @endif
                            </div>
                        @else
                            @php
                                $alqsList = $this->mobileAlquileresListado;
                            @endphp
                            <div class="space-y-3">
                                @forelse($alqsList as $alquilerItem)
                                    @php
                                        $alquilerNombre = $alquilerItem->inquilino?->nombre_completo ?? '---';
                                        $fechaIngreso = $alquilerItem->fecha_inicio ? \Carbon\Carbon::parse($alquilerItem->fecha_inicio)->format('d/m/Y') : '---';
                                        $precioAlquiler = (float) ($alquilerItem->precio_mensual ?? 0);
                                        $saldoAlquiler = (float) ($alquilerItem->deuda_total ?? 0);
                                        $garantiaCancelada = (float) (data_get($alquilerItem, 'garantia_pagada') ?? data_get($alquilerItem, 'garantia_pagada_sum_monto_pagado') ?? 0);
                                        $contratoRegistrado = !empty($alquilerItem->contrato_path);
                                        $videoRegistrado = !empty($alquilerItem->video_path);
                                        $modalidad = $alquilerItem->tipo_alquiler === null
                                            ? '---'
                                            : (((int) $alquilerItem->tipo_alquiler) === 1 ? 'F.' : 'NO F.');

                                        $borderColor = ($alquilerItem->estado_alquiler === 'finalizado')
                                            ? '#f97316'
                                            : (($alquilerItem->estado_alquiler === 'activo') ? '#3b82f6' : '#cbd5e1');
                                    @endphp
                                    <div class="rounded-2xl border border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-800 shadow-sm overflow-hidden" style="border-left: 4px solid {{ $borderColor }};">
                                        <div class="px-4 py-3 bg-white dark:bg-gray-700 border-b border-slate-100 dark:border-gray-600 flex items-start justify-between gap-3">
                                            <div class="min-w-0 text-[13px] font-black text-slate-900 dark:text-gray-100 truncate">
                                                {{ $alquilerItem->departamento?->edificio?->nombre ?? 'Edificio' }} - {{ $alquilerItem->departamento?->numero_departamento ?? 'S/N' }}
                                            </div>
                                            <span class="shrink-0 text-[10px] font-black uppercase tracking-widest px-2.5 py-1 rounded-full {{ $alquilerItem->estado_alquiler === 'activo' ? 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-400' : 'bg-slate-100 text-slate-700 dark:bg-gray-600 dark:text-gray-300' }}">
                                                {{ strtoupper($alquilerItem->estado_alquiler ?? '---') }}
                                            </span>
                                        </div>
                                        <div class="px-4 py-3 text-[12px]">
                                            <div class="grid grid-cols-2 gap-y-2">
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Nombre</div>
                                                <div class="text-right text-slate-900 dark:text-gray-200 font-black">{{ $alquilerNombre }}</div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Fecha de ingreso</div>
                                                <div class="text-right text-slate-900 dark:text-gray-200 font-black">{{ $fechaIngreso }}</div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Alquiler</div>
                                                <div class="text-right text-slate-900 dark:text-gray-200 font-black">S/ {{ number_format($precioAlquiler, 2) }}</div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Saldo</div>
                                                <div class="text-right text-slate-900 dark:text-gray-200 font-black">S/ {{ number_format($saldoAlquiler, 2) }}</div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Garantía cancelada</div>
                                                <div class="text-right text-slate-900 dark:text-gray-200 font-black">S/ {{ number_format($garantiaCancelada, 2) }}</div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Contrato registrado</div>
                                                <div class="text-right">
                                                    @if($contratoRegistrado)
                                                        <button type="button" 
                                                           x-on:click="openPdf('{{ asset('storage/' . $alquilerItem->contrato_path) }}')"
                                                           class="inline-flex items-center px-2 py-0.5 rounded-md bg-blue-100 dark:bg-blue-900/30 text-blue-700 dark:text-blue-400 text-[10px] font-black uppercase tracking-widest border border-blue-200 dark:border-blue-800 hover:bg-blue-200 dark:hover:bg-blue-900/50 transition-colors">
                                                            VER PDF
                                                        </button>
                                                    @else
                                                        <span class="text-slate-400 dark:text-gray-500 font-black text-[10px]">NO</span>
                                                    @endif
                                                </div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Video</div>
                                                <div class="text-right">
                                                    @if($videoRegistrado)
                                                        <button type="button" 
                                                            x-on:click="$dispatch('open-video-modal', { url: '{{ asset('storage/' . $alquilerItem->video_path) }}' })"
                                                            class="inline-flex items-center px-2 py-0.5 rounded-md bg-purple-100 dark:bg-purple-900/30 text-purple-700 dark:text-purple-400 text-[10px] font-black uppercase tracking-widest border border-purple-200 dark:border-purple-800 hover:bg-purple-200 dark:hover:bg-purple-900/50 transition-colors">
                                                            VER VIDEO
                                                        </button>
                                                    @else
                                                        <span class="text-slate-400 dark:text-gray-500 font-black text-[10px]">NO</span>
                                                    @endif
                                                </div>
                                                <div class="text-[10px] font-black text-slate-400 uppercase tracking-widest">Modalidad</div>
                                                <div class="text-right text-slate-900 dark:text-gray-200 font-black">{{ $modalidad }}</div>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    @if($this->selectedAlquilerId)
                                        <div class="flex flex-col items-center justify-center py-10 bg-white dark:bg-gray-800 rounded-2xl border-2 border-dashed border-slate-100 dark:border-gray-700">
                                            <div class="text-[11px] font-black text-slate-400 dark:text-gray-500 uppercase tracking-widest">Sin registros</div>
                                        </div>
                                    @else
                                        <div class="flex flex-col items-center justify-center py-10 bg-white dark:bg-gray-800 rounded-2xl border-2 border-dashed border-slate-100 dark:border-gray-700">
                                            <div class="text-[11px] font-black text-slate-400 dark:text-gray-500 uppercase tracking-widest">Selecciona un alquiler</div>
                                        </div>
                                    @endif
                                @endforelse
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            @if($this->mobileViewerOpen)
                <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black bg-opacity-50">
                    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-4">
                        <div class="flex items-center justify-between mb-3">
                            <div class="text-sm font-black text-slate-800">Fotos</div>
                            <button type="button" wire:click="closeMobilePagoFotos" class="w-10 h-10 rounded-xl bg-slate-800 text-white font-black text-lg">×</button>
                        </div>
                        <div class="grid grid-cols-1 gap-3">
                            @foreach($this->mobileViewerItems as $url)
                                <img src="{{ $url }}" class="w-full rounded-xl border border-slate-200 object-contain max-h-[420px]" alt="Foto">
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif

            @if($this->mobileConfirmDeleteOpen)
                <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black bg-opacity-50">
                    <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm p-4">
                        <div class="text-sm font-black text-slate-800">Eliminar</div>
                        <div class="mt-2 text-sm font-semibold text-slate-600">¿Eliminar este abono?</div>
                        <div class="mt-4 flex gap-2">
                            <button type="button" wire:click="cancelDeleteMobilePago"
                                class="flex-1 h-11 rounded-xl bg-slate-200 text-slate-700 font-black uppercase tracking-widest text-[10px]">
                                Cancelar
                            </button>
                            <button type="button" wire:click="deleteMobilePago"
                                class="flex-1 h-11 rounded-xl bg-rose-600 text-white font-black uppercase tracking-widest text-[10px]">
                                Borrar
                            </button>
                        </div>
                    </div>
                </div>
            @endif

        @endif

        <!-- Modal para Video -->
        <div x-show="showVideoModal" 
             x-on:open-video-modal.window="showVideoModal = true; videoUrl = $event.detail.url"
             x-cloak
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black bg-opacity-75 p-4">
            <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl w-full max-w-2xl overflow-hidden" x-on:click.away="showVideoModal = false; videoUrl = null">
                <div class="px-4 py-3 border-b border-slate-100 dark:border-gray-700 flex justify-between items-center">
                    <h3 class="font-black text-slate-800 dark:text-gray-200 text-sm uppercase">Vista de Video</h3>
                    <button type="button" x-on:click="showVideoModal = false; videoUrl = null" class="text-slate-400 hover:text-slate-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <div class="p-2 bg-black">
                    <template x-if="videoUrl">
                        <video x-bind:src="videoUrl" controls class="w-full max-h-[70vh]" autoplay></video>
                    </template>
                </div>
            </div>
        </div>

        <!-- Modal para PDF -->
        <div x-show="showPdfModal" 
             x-cloak
             class="fixed inset-0 z-[100] flex items-center justify-center bg-black bg-opacity-75 p-4">
            <div class="bg-white rounded-2xl shadow-xl w-full max-w-4xl h-[90vh] flex flex-col overflow-hidden" x-on:click.away="closePdf()">
                <div class="px-4 py-3 border-b border-slate-100 dark:border-gray-700 flex justify-between items-center bg-white dark:bg-gray-800">
                    <div class="flex items-center gap-3">
                        <h3 class="font-black text-slate-800 dark:text-gray-200 text-sm uppercase">Vista de Contrato</h3>
                        <template x-if="pdfUrl">
                            <a x-bind:href="pdfUrl" target="_blank" class="bg-blue-600 text-white px-2 py-1 rounded text-[10px] font-black uppercase tracking-widest">
                                Abrir en otra pestaña
                            </a>
                        </template>
                    </div>
                    <button type="button" x-on:click="closePdf()" class="text-slate-400 hover:text-slate-600">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                <div class="flex-1 bg-slate-100 dark:bg-gray-900 relative">
                    <template x-if="pdfBlobUrl">
                        <iframe x-bind:src="pdfBlobUrl" class="w-full h-full border-none"></iframe>
                    </template>
                    <template x-if="!pdfBlobUrl && pdfUrl">
                        <div class="flex items-center justify-center h-full">
                            <div class="text-slate-500 dark:text-gray-400 font-bold text-sm">Cargando contrato...</div>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <div class="space-y-6 pagos-alquiler-desktop">
            <!-- Formulario principal -->
            <div class="pagos-alquiler-form-desktop">
                @if(! ($responsiveEnabled && $isMobileDevice))
                {{ $this->form }}
                
                <!-- Acciones de Filament (botón Crear) -->
                <div class="mt-6">
                    <x-filament::form.actions 
                        :actions="$this->getCachedFormActions()"
                        :full-width="$this->hasFullWidthFormActions()"
                    />
                </div>
                @endif
            </div>

            @if(! ($responsiveEnabled && $isMobileDevice))
                {{-- 
                <div id="pagos-alquiler-historial-anchor"></div>

                <!-- Historial General de Pagos (Desktop) -->
                <div class="space-y-6 mt-10">
                    <x-filament::card>
                        <div class="p-0">
                            <div class="mb-4 px-4 pt-4 flex items-center justify-between">
                                <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                                    Historial General de Pagos
                                </h3>
                                <div class="flex items-center gap-4">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-slate-500 uppercase tracking-widest">Período:</span>
                                        <select wire:model="mobilePeriodoSeleccionado"
                                            class="border border-slate-200 dark:border-gray-600 rounded-lg px-3 py-1 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                            <option value="hoy">Hoy</option>
                                            <option value="ayer">Ayer</option>
                                            <option value="esta_semana">Esta semana</option>
                                            <option value="semana_pasada">Semana pasada</option>
                                            <option value="ultimas_2_semanas">Últimas 2 semanas</option>
                                            <option value="este_mes">Este mes</option>
                                            <option value="mes_pasado">Mes pasado</option>
                                            <option value="personalizado">Personalizado</option>
                                        </select>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-bold text-slate-500 uppercase tracking-widest">Fecha:</span>
                                        <select wire:model="mobileTipoFecha"
                                            class="border border-slate-200 dark:border-gray-600 rounded-lg px-3 py-1 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                            <option value="created_at">Registro</option>
                                            <option value="fecha_pago">Pago</option>
                                        </select>
                                    </div>
                                    @if($mobilePeriodoSeleccionado === 'personalizado')
                                        <div class="flex items-center gap-2">
                                            <input type="date" wire:model="mobileDesde" class="border border-slate-200 dark:border-gray-600 rounded-lg px-2 py-1 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                            <span class="text-slate-400">-</span>
                                            <input type="date" wire:model="mobileHasta" class="border border-slate-200 dark:border-gray-600 rounded-lg px-2 py-1 text-sm font-semibold text-slate-800 dark:text-gray-200 bg-white dark:bg-gray-700">
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg mx-4 mb-4">
                                <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
                                    <thead class="bg-gray-50 dark:bg-gray-800">
                                        <tr>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">EDIFICIO/DEPTO</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">CLIENTE</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">REGISTRADO</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">FECHA</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MONTO</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">PERÍODO</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MÉTODO</th>
                                            <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">TIPO</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                        @forelse($this->mobilePagosListado as $pago)
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                    {{ $pago->alquiler?->departamento?->edificio?->nombre ?? 'Edificio' }} - {{ $pago->alquiler?->departamento?->numero_departamento ?? 'S/N' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ $pago->alquiler?->inquilino?->nombre_completo ?? 'Cliente' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ $pago->usuarioRegistro?->name ?? '---' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ $pago->fecha_pago ? \Carbon\Carbon::parse($pago->fecha_pago)->format('d/m/Y') : '---' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-emerald-600">
                                                    S/ {{ number_format((float) $pago->monto_pagado, 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ str_pad((int) $pago->mes_correspondiente, 2, '0', STR_PAD_LEFT) }}/{{ (int) $pago->ano_correspondiente }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white uppercase">
                                                    {{ $pago->metodo_pago }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                                    @php
                                                        $tipoPagoBadge = (string) ($pago->tipo_pago ?? 'alquiler');
                                                        $tipoPagoBadgeClass = match ($tipoPagoBadge) {
                                                            'garantia' => 'bg-amber-100 text-amber-800',
                                                            'impuesto' => 'bg-rose-100 text-rose-800',
                                                            default => 'bg-blue-100 text-blue-800',
                                                        };
                                                    @endphp
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full {{ $tipoPagoBadgeClass }}">
                                                        {{ strtoupper($tipoPagoBadge) }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="px-6 py-4 text-center text-sm text-gray-500">No hay registros para este período</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                            <!-- Totales Desktop -->
                            @if(count($this->mobilePagosListado) > 0)
                                <div class="px-4 py-3 bg-gray-50 dark:bg-gray-800 border-t border-gray-200 dark:border-gray-700 flex flex-wrap gap-x-8 gap-y-4">
                                    @foreach($this->getUsuariosResumen() as $usuario)
                                        <div class="flex items-center gap-3 bg-white dark:bg-gray-900 rounded-lg px-4 py-2 shadow-sm border border-gray-200 dark:border-gray-700">
                                            <span class="text-sm font-black text-gray-800 dark:text-gray-200">
                                                {{ $usuario['name'] }}
                                            </span>

                                            @if(($usuario['efectivo'] ?? 0) > 0)
                                                <span class="text-[12px] font-bold text-emerald-600">
                                                    Efectivo: S/ {{ number_format($usuario['efectivo'], 2) }}
                                                </span>
                                            @endif

                                            @if(($usuario['yape'] ?? 0) > 0)
                                                <span class="text-[12px] font-bold text-purple-600">
                                                    Yape: S/ {{ number_format($usuario['yape'], 2) }}
                                                </span>
                                            @endif

                                            @if(($usuario['garantia'] ?? 0) > 0)
                                                <span class="text-[12px] font-bold text-amber-600">
                                                    Garantía: S/ {{ number_format($usuario['garantia'], 2) }}
                                                </span>
                                            @endif

                                            @if(($usuario['impuesto'] ?? 0) > 0)
                                                <span class="text-[12px] font-bold text-rose-600">
                                                    Impuesto: S/ {{ number_format($usuario['impuesto'], 2) }}
                                                </span>
                                            @endif

                                            @if(($usuario['total_e'] ?? 0) > 0)
                                                <span class="text-[12px] font-bold text-blue-600 border-l pl-2 ml-1 border-gray-300">
                                                    Total EFECTIVO: S/ {{ number_format($usuario['total_e'], 2) }}
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </x-filament::card>
                </div>
                --}}

                <div id="resumen-footer" wire:key="resumen-footer"
                    x-show="!isMobile || tab === 'historial'" x-cloak>
                    <div id="pagos-alquiler-resumen-anchor"></div>
            
            @if($selectedAlquilerId && count($pagosMensuales) > 0)
            <div class="space-y-4" style="margin: 0; padding: 0;">
                <!-- Resumen de Pagos Mensuales -->
                <x-filament::card>
                    <div class="p-0">
                        <div class="mb-4 px-4 pt-4">
                            <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                                Resumen de Pagos Mensuales
                            </h3>
                        </div>

                        <style>
                            .resumen-pagos-responsive {
                                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                            }

                            .mobile-resumen-container {
                                display: block;
                                padding: 0;
                                background-color: transparent;
                                border-radius: 0;
                                overflow: hidden;
                                width: 100%;
                                max-width: 100%;
                                margin: 0;
                            }

                            .resumen-item {
                                background: white;
                                margin: 0 0 0.75rem 0;
                                border-radius: 8px;
                                box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                                overflow: hidden;
                                width: 100%;
                            }

                            .dark .resumen-item {
                                background: #1e293b;
                                box-shadow: 0 2px 8px rgba(0,0,0,0.4);
                            }

                            .resumen-header {
                                background: #f8f9fa;
                                border-bottom: 1px solid #e9ecef;
                                padding: 0.75rem 1rem;
                                display: flex;
                                justify-content: space-between;
                                align-items: center;
                            }

                            .dark .resumen-header {
                                background: #334155;
                                border-color: #475569;
                            }

                            .resumen-mes {
                                font-weight: 600;
                                font-size: 0.9rem;
                                color: #2c3e50;
                            }

                            .dark .resumen-mes {
                                color: #f1f5f9;
                            }

                            .resumen-estado {
                                font-weight: 600;
                                font-size: 0.8rem;
                                padding: 0.25rem 0.5rem;
                                border-radius: 9999px;
                            }

                            .resumen-body {
                                padding: 0.75rem 1rem;
                            }

                            .resumen-info {
                                display: flex;
                                justify-content: space-between;
                                margin-bottom: 0.5rem;
                                font-size: 0.85rem;
                            }

                            .resumen-label {
                                color: #7f8c8d;
                                font-weight: 500;
                            }

                            .dark .resumen-label {
                                color: #94a3b8;
                            }

                            .resumen-value {
                                color: #2c3e50;
                                font-weight: 600;
                            }

                            .dark .resumen-value {
                                color: #f1f5f9;
                            }

                            .desktop-resumen-table {
                                display: none;
                            }

                            .total-abonos-card {
                                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                                color: white;
                                margin-top: 1rem;
                                border-radius: 12px;
                                padding: 1rem;
                                text-align: center;
                            }

                            .total-abonos-amount {
                                font-size: 1.5rem;
                                font-weight: 700;
                                margin-bottom: 0.5rem;
                            }

                            .total-abonos-text {
                                font-size: 0.9rem;
                                opacity: 0.9;
                            }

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
                                @if($garantiaData && $garantiaData['total'] > 0)
                                    <div class="resumen-item" style="border-left: 4px solid #f1c40f;">
                                        <div class="resumen-header" style="background: #fef9e7;">
                                            <div class="resumen-mes">GARANTÍA</div>
                                            <div class="resumen-estado 
                                                @if($garantiaData['deuda'] <= 0) bg-green-100 text-green-800
                                                @else bg-orange-100 text-orange-800
                                                @endif">
                                                {{ $garantiaData['deuda'] <= 0 ? 'CANCELADO' : 'PENDIENTE' }}
                                            </div>
                                        </div>
                                        <div class="resumen-body">
                                            <div class="resumen-info">
                                                <span class="resumen-label">Total Garantía:</span>
                                                <span class="resumen-value">S/ {{ number_format($garantiaData['total'], 2) }}</span>
                                            </div>
                                            <div class="resumen-info">
                                                <span class="resumen-label">Pagado:</span>
                                                <span class="resumen-value" style="color: #27ae60; font-weight: 700;">S/ {{ number_format($garantiaData['pagado'], 2) }}</span>
                                            </div>
                                            @if($garantiaData['deuda'] > 0)
                                            <div class="resumen-info">
                                                <span class="resumen-label">Deuda:</span>
                                                <span class="resumen-value" style="color: #e67e22; font-weight: 700;">S/ {{ number_format($garantiaData['deuda'], 2) }}</span>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                @endif

                                @forelse($pagosMensuales as $pago)
                                    <div class="resumen-item">
                                        <div class="resumen-header">
                                            <div class="resumen-mes">{{ $pago['mes'] }}</div>
                                            <div class="resumen-estado 
                                                @if($pago['estado'] === 'CANCELADO') bg-green-100 text-green-800
                                                @elseif($pago['estado'] === 'DEUDA PENDIENTE') bg-red-100 text-red-800
                                                @elseif($pago['estado'] === 'PAGO PARCIAL') bg-orange-100 text-orange-800
                                                @else bg-yellow-100 text-yellow-800
                                                @endif">
                                                {{ $pago['estado'] }}
                                            </div>
                                        </div>
                                        <div class="resumen-body">
                                            <div class="resumen-info">
                                                <span class="resumen-label">Total del Mes:</span>
                                                <span class="resumen-value">S/ {{ number_format($pago['total'], 2) }}</span>
                                            </div>
                                            <div class="resumen-info">
                                                <span class="resumen-label">Cliente:</span>
                                                <span class="resumen-value" style="font-weight: 700;">{{ $pago['cliente'] ?? 'N/A' }}</span>
                                            </div>
                                            <div class="resumen-info">
                                                <span class="resumen-label">Pagado:</span>
                                                <span class="resumen-value" style="color: #27ae60; font-weight: 700;">S/ {{ number_format($pago['pagado'], 2) }}</span>
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-4 text-gray-500">
                                        No hay datos disponibles
                                    </div>
                                @endforelse

                                @if(count($pagosMensuales) > 0)
                                    <div class="total-abonos-card">
                                        <div class="total-abonos-amount">S/ {{ number_format($totalAbonos, 2) }}</div>
                                        <div class="total-abonos-text">
                                            Total de Abonos<br>
                                            {{ count(array_filter($pagosMensuales, fn($p) => $p['estado'] === 'CANCELADO')) }} de {{ count($pagosMensuales) }} pagos completados
                                        </div>
                                    </div>
                                @endif
                            </div>

                            <!-- Diseño para PC - Tabla -->
                            <div class="desktop-resumen-table">
                                <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                                    <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
                                        <thead class="bg-gray-50 dark:bg-gray-800">
                                            <tr>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                                    MES
                                                </th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                                    CLIENTE
                                                </th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                                    TOTAL
                                                </th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                                    PAGADO
                                                </th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                                    ESTADO
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                            @if($garantiaData && $garantiaData['total'] > 0)
                                            <tr class="bg-yellow-50 dark:bg-yellow-900/20">
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                                    GARANTÍA
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                                    {{ $pagosMensuales[0]['cliente'] ?? 'N/A' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    S/ {{ number_format($garantiaData['total'], 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">
                                                    S/ {{ number_format($garantiaData['pagado'], 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    @if($garantiaData['deuda'] <= 0)
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100">
                                                        CANCELADO
                                                    </span>
                                                    @else
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-orange-100 text-orange-800 dark:bg-orange-800 dark:text-orange-100">
                                                        PENDIENTE: S/ {{ number_format($garantiaData['deuda'], 2) }}
                                                    </span>
                                                    @endif
                                                </td>
                                            </tr>
                                            @endif
                                            @forelse($pagosMensuales as $pago)
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                    {{ $pago['mes'] }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                                    {{ $pago['cliente'] ?? 'N/A' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    S/ {{ number_format($pago['total'], 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">
                                                    S/ {{ number_format($pago['pagado'], 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap">
                                                    @if($pago['estado'] === 'CANCELADO')
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-800 dark:bg-green-800 dark:text-green-100">
                                                        {{ $pago['estado'] }}
                                                    </span>
                                                    @elseif($pago['estado'] === 'DEUDA PENDIENTE')
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-800 dark:bg-red-800 dark:text-red-100">
                                                        {{ $pago['estado'] }}
                                                    </span>
                                                    @elseif($pago['estado'] === 'PAGO PARCIAL')
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-orange-100 text-orange-800 dark:bg-orange-800 dark:text-orange-100">
                                                        {{ $pago['estado'] }}
                                                    </span>
                                                    @else
                                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full bg-yellow-100 text-yellow-800 dark:bg-yellow-800 dark:text-yellow-100">
                                                        {{ $pago['estado'] }}
                                                    </span>
                                                    @endif
                                                </td>
                                            </tr>
                                            @empty
                                            <tr>
                                                <td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                    No hay datos disponibles
                                                </td>
                                            </tr>
                                            @endforelse

                                            @if(count($pagosMensuales) > 0)
                                            <tr class="bg-gray-100 dark:bg-gray-800 font-bold">
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                                    TOTAL
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white"></td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                                    S/ {{ number_format($totalGenerado ?? 0, 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                                    S/ {{ number_format($totalAbonos, 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-700 dark:text-red-300">
                                                    DEUDA: S/ {{ number_format(max(($totalGenerado ?? 0) - $totalAbonos, 0), 2) }}
                                                </td>
                                            </tr>
                                            @endif
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </x-filament::card>

                <!-- Detalles de Pagos Realizados -->
                <x-filament::card>
                    <div class="p-0">
                        <div class="mb-4 px-4 pt-4">
                            <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                                Detalles de Pagos Realizados
                            </h3>
                        </div>

                        <style>
                            .detalles-pagos-responsive {
                                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                            }

                            .mobile-cards-container {
                                display: block;
                                padding: 0;
                                background-color: transparent;
                                border-radius: 0;
                                overflow: hidden;
                                width: 100%;
                                max-width: 100%;
                                margin: 0;
                            }

                            .pago-item {
                                background: white;
                                margin: 0 0 0.75rem 0;
                                border-radius: 12px;
                                box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                                overflow: hidden;
                                width: 100%;
                                border: 1px solid #e5e7eb;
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
                                margin-bottom: 0.5rem;
                                font-size: 0.85rem;
                            }

                            .pago-label {
                                color: #7f8c8d;
                                font-weight: 500;
                            }

                            .pago-value {
                                color: #2c3e50;
                                font-weight: 600;
                            }

                            .desktop-table {
                                display: none;
                            }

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
                                @forelse($detallesPagos as $detalle)
                                    <div class="pago-item">
                                        <div class="pago-header">
                                            <div class="pago-cliente">{{ $detalle['cliente_nombre'] ?? 'N/A' }}</div>
                                            <div class="pago-monto">S/ {{ number_format($detalle['monto_pagado'], 2) }}</div>
                                        </div>
                                        <div class="pago-body">
                                            <div class="pago-info">
                                                <span class="pago-label">Fecha:</span>
                                                <span class="pago-value">{{ \Carbon\Carbon::parse($detalle['fecha_pago'])->format('d/m/Y') }}</span>
                                            </div>
                                            <div class="pago-info">
                                                <span class="pago-label">Mes/Año:</span>
                                                <span class="pago-value">{{ str_pad($detalle['mes_correspondiente'], 2, '0', STR_PAD_LEFT) }}/{{ $detalle['ano_correspondiente'] }}</span>
                                            </div>
                                            <div class="pago-info">
                                                <span class="pago-label">Método:</span>
                                                <span class="pago-value">{{ ucfirst($detalle['metodo_pago']) }}</span>
                                            </div>
                                            <div class="pago-info">
                                                <span class="pago-label">Cobrador:</span>
                                                <span class="pago-value">{{ $detalle['cobrador_nombre'] }}</span>
                                            </div>
                                            @if($detalle['observaciones'])
                                            <div class="pago-info">
                                                <span class="pago-label">Observaciones:</span>
                                                <span class="pago-value">{{ $detalle['observaciones'] }}</span>
                                            </div>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <div class="text-center py-4 text-gray-500">
                                        No hay pagos registrados para este alquiler
                                    </div>
                                @endforelse
                            </div>

                            <!-- Diseño para PC - Tabla -->
                            <div class="desktop-table">
                                <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                                    <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
                                        <thead class="bg-gray-50 dark:bg-gray-800">
                                            <tr>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">CLIENTE</th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">FECHA</th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MES/AÑO</th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MONTO</th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MÉTODO</th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">COBRADOR</th>
                                                <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">OBSERVACIONES</th>
                                            </tr>
                                        </thead>
                                        <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                            @forelse($detallesPagos as $detalle)
                                            <tr>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                                    {{ $detalle['cliente_nombre'] ?? 'N/A' }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ \Carbon\Carbon::parse($detalle['fecha_pago'])->format('d/m/Y') }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ str_pad($detalle['mes_correspondiente'], 2, '0', STR_PAD_LEFT) }}/{{ $detalle['ano_correspondiente'] }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">
                                                    S/ {{ number_format($detalle['monto_pagado'], 2) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ ucfirst($detalle['metodo_pago']) }}
                                                </td>
                                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                                    {{ $detalle['cobrador_nombre'] }}
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-900 dark:text-white">
                                                    {{ $detalle['observaciones'] ?? '-' }}
                                                </td>
                                            </tr>
                                            @empty
                                            <tr>
                                                <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                                    No hay pagos registrados para este alquiler
                                                </td>
                                            </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </x-filament::card>
            </div>
            @endif

        </div>
            @endif
    </div>

    @if(! $useMobileView)
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            try {
                if (window.matchMedia && window.matchMedia('(max-width: 767px)').matches) {
                    return;
                }
            } catch (e) {
            }
            let selectedAlquilerId = null;
            let pagosMensuales = [];
            let detallesPagos = [];
            let totalAbonos = 0;
            let garantiaData = null;
            
            // Variable para rastrear el último estado del footer
            let lastFooterState = null;
            let lastAlquilerId = null;
            let lastPagosMensualesCount = null;

            // Función para actualizar el contenido del footer dinámicamente
            function updateFooterContent(data) {
                const footer = document.getElementById('resumen-footer');
                if (!footer || !data.pagosMensuales || !data.detallesPagos) {
                    console.log('⚠️ No se puede actualizar el footer - datos insuficientes');
                    return;
                }
                
                // console.log('🔄 Actualizando contenido del footer con nuevos datos');
                // console.log('📊 Datos recibidos:', data);
                
                // Generar HTML para pagos mensuales
                let pagosMensualesHTML = '';
                
                // Agregar fila de GARANTÍA si existe
                if (data.garantiaData && data.garantiaData.total > 0) {
                    const g = data.garantiaData;
                    const estadoG = g.deuda <= 0 ? 'CANCELADO' : 'PENDIENTE';
                    const classG = g.deuda <= 0 ? 'bg-green-100 text-green-800' : 'bg-orange-100 text-orange-800';
                    const labelG = g.deuda <= 0 ? 'CANCELADO' : `PENDIENTE: S/ ${parseFloat(g.deuda).toFixed(2)}`;
                    
                    pagosMensualesHTML += `
                        <tr class="bg-yellow-50 dark:bg-yellow-900/20">
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">GARANTÍA</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">${data.pagosMensuales[0]?.cliente || 'N/A'}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">S/ ${parseFloat(g.total).toFixed(2)}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">S/ ${parseFloat(g.pagado).toFixed(2)}</td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full ${classG}">${labelG}</span>
                            </td>
                        </tr>
                    `;
                }

                data.pagosMensuales.forEach(pago => {
                        
                        const estadoClass = pago.estado === 'CANCELADO' ? 'bg-green-100 text-green-800' :
                                           pago.estado === 'PAGO PARCIAL' ? 'bg-yellow-100 text-yellow-800' :
                                           pago.estado === 'DEUDA PENDIENTE' ? 'bg-red-100 text-red-800' :
                                           'bg-gray-100 text-gray-800';
                        
                        // Usar los datos correctos del servidor
                        const mesNombre = pago.mes || 'Mes desconocido';
                        const totalMes = pago.total ? parseFloat(pago.total) : 0;
                        const pagadoMes = pago.pagado ? parseFloat(pago.pagado) : 0;
                        const estado = pago.estado || 'DEUDA PENDIENTE';
                        const clienteNombre = pago.cliente || 'N/A';
                        
                        pagosMensualesHTML += `
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                    ${mesNombre}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">
                                    ${clienteNombre}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">
                                    S/ ${totalMes.toFixed(2)}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">
                                    S/ ${pagadoMes.toFixed(2)}
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="inline-flex px-2 py-1 text-xs font-semibold rounded-full ${estadoClass}">
                                        ${estado}
                                    </span>
                                </td>
                            </tr>
                        `;
                    });

                // Agregar fila de TOTAL en la tabla (PC)
                if (data.pagosMensuales && data.pagosMensuales.length > 0) {
                    const totalGenerado = (data.totalGenerado !== undefined && data.totalGenerado !== null)
                        ? parseFloat(data.totalGenerado)
                        : data.pagosMensuales.reduce((sum, p) => sum + (parseFloat(p.total || 0) || 0), 0);
                    const totalAbonosTabla = (data.totalAbonos !== undefined && data.totalAbonos !== null)
                        ? parseFloat(data.totalAbonos)
                        : data.pagosMensuales.reduce((sum, p) => sum + (parseFloat(p.pagado || 0) || 0), 0);
                    const deudaTotal = Math.max(totalGenerado - totalAbonosTabla, 0);

                    pagosMensualesHTML += `
                        <tr class="bg-gray-100 dark:bg-gray-800 font-bold">
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">TOTAL</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white"></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">S/ ${totalGenerado.toFixed(2)}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-white">S/ ${totalAbonosTabla.toFixed(2)}</td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-red-700 dark:text-red-300">DEUDA: S/ ${deudaTotal.toFixed(2)}</td>
                        </tr>
                    `;
                }
                
                // Array de nombres de meses en español
                const mesesNombres = [
                    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
                    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'
                ];
                
                // Generar HTML para detalles de pagos (PC)
                let detallesPagosHTML = '';
                // Generar HTML para detalles de pagos (Móvil)
                let detallesPagosMobileHTML = '';

                data.detallesPagos.forEach(detalle => {
                    
                    // Validar y procesar datos de detalle
                    const fechaPago = detalle.fecha_pago ? new Date(detalle.fecha_pago) : new Date();
                    const fechaFormateada = fechaPago.toLocaleDateString('es-PE');
                    const clienteNombre = detalle.cliente_nombre || 'N/A';
                    const mesCorrespondiente = detalle.mes_correspondiente ? parseInt(detalle.mes_correspondiente) : 1;
                    const anoCorrespondiente = detalle.ano_correspondiente ? parseInt(detalle.ano_correspondiente) : new Date().getFullYear();
                    const mesNombreDetalle = mesesNombres[mesCorrespondiente - 1] || 'Mes';
                    const montoPagado = detalle.monto_pagado ? parseFloat(detalle.monto_pagado) : 0;
                    const metodoPago = detalle.metodo_pago ? detalle.metodo_pago.charAt(0).toUpperCase() + detalle.metodo_pago.slice(1) : 'N/A';
                    const cobradorNombre = detalle.cobrador_nombre || 'N/A';
                    const observaciones = detalle.observaciones || '-';
                    const idPago = detalle.id_pago_alquiler;
                    
                    detallesPagosHTML += `
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                ${clienteNombre}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                ${fechaFormateada}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                ${mesNombreDetalle} ${anoCorrespondiente}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white font-bold">
                                S/ ${montoPagado.toFixed(2)}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                ${metodoPago}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                ${cobradorNombre}
                            </td>
                            <td class="px-6 py-4 text-sm text-gray-900 dark:text-white">
                                ${observaciones}
                            </td>
                        </tr>
                    `;

                    detallesPagosMobileHTML += `
                        <div class="pago-item">
                            <div class="pago-header">
                                <div class="pago-cliente">${clienteNombre}</div>
                                <div class="pago-monto">S/ ${montoPagado.toFixed(2)}</div>
                            </div>
                            <div class="pago-body">
                                <div class="pago-info">
                                    <span class="pago-label">Fecha:</span>
                                    <span class="pago-value">${fechaFormateada}</span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Mes/Año:</span>
                                    <span class="pago-value">${mesNombreDetalle} ${anoCorrespondiente}</span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Método:</span>
                                    <span class="pago-value">${metodoPago}</span>
                                </div>
                                <div class="pago-info">
                                    <span class="pago-label">Cobrador:</span>
                                    <span class="pago-value">${cobradorNombre}</span>
                                </div>
                                ${observaciones !== '-' ? `
                                <div class="pago-info">
                                    <span class="pago-label">Obs:</span>
                                    <span class="pago-value">${observaciones}</span>
                                </div>
                                ` : ''}
                                
                                <div class="mt-4 flex items-center justify-start gap-3">
                                    <button type="button" onclick="window.livewire.emit('editMobileAbono', ${idPago})"
                                        class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-gray-800 hover:bg-gray-900 text-white transition-all shadow-sm active:scale-95">
                                        <svg class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                                        </svg>
                                        Editar
                                    </button>
                                    <button type="button" onclick="window.livewire.emit('deleteMobileAbono', ${idPago})"
                                        class="inline-flex items-center px-3 py-1.5 text-[10px] font-bold uppercase tracking-wider rounded-lg bg-red-600 hover:bg-red-700 text-white transition-all shadow-sm active:scale-95">
                                        <svg class="w-3 h-3 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                                        </svg>
                                        Eliminar
                                    </button>
                                </div>
                            </div>
                        </div>
                    `;
                });
                
                // Generar HTML para cards móviles de resumen
                let resumenCardsHTML = '';
                
                // Card de GARANTÍA para móvil
                if (data.garantiaData && data.garantiaData.total > 0) {
                    const g = data.garantiaData;
                    const estadoClassG = g.deuda <= 0 ? 'bg-green-100 text-green-800' : 'bg-orange-100 text-orange-800';
                    const estadoLabelG = g.deuda <= 0 ? 'CANCELADO' : 'PENDIENTE';
                    
                    resumenCardsHTML += `
                        <div class="resumen-item" style="border-left: 4px solid #f1c40f;">
                            <div class="resumen-header" style="background: #fef9e7;">
                                <div class="resumen-mes">GARANTÍA</div>
                                <div class="resumen-estado ${estadoClassG}">
                                    ${estadoLabelG}
                                </div>
                            </div>
                            <div class="resumen-body">
                                <div class="resumen-info">
                                    <span class="resumen-label">Total Garantía:</span>
                                    <span class="resumen-value">S/ ${parseFloat(g.total).toFixed(2)}</span>
                                </div>
                                <div class="resumen-info">
                                    <span class="resumen-label">Pagado:</span>
                                    <span class="resumen-value" style="color: #27ae60; font-weight: 700;">S/ ${parseFloat(g.pagado).toFixed(2)}</span>
                                </div>
                                ${g.deuda > 0 ? `
                                <div class="resumen-info">
                                    <span class="resumen-label">Deuda:</span>
                                    <span class="resumen-value" style="color: #e67e22; font-weight: 700;">S/ ${parseFloat(g.deuda).toFixed(2)}</span>
                                </div>
                                ` : ''}
                            </div>
                        </div>
                    `;
                }

                if (data.pagosMensuales && data.pagosMensuales.length > 0) {
                    resumenCardsHTML = data.pagosMensuales.map(pago => {
                        let estadoClass = '';
                        if (pago.estado === 'CANCELADO') {
                            estadoClass = 'bg-green-100 text-green-800';
                        } else if (pago.estado === 'DEUDA PENDIENTE') {
                            estadoClass = 'bg-red-100 text-red-800';
                        } else if (pago.estado === 'PAGO PARCIAL') {
                            estadoClass = 'bg-orange-100 text-orange-800';
                        } else {
                            estadoClass = 'bg-yellow-100 text-yellow-800';
                        }
                        
                        return `
                            <div class="resumen-item">
                                <div class="resumen-header">
                                    <div class="resumen-mes">${pago.mes}</div>
                                    <div class="resumen-estado ${estadoClass}">
                                        ${pago.estado}
                                    </div>
                                </div>
                                <div class="resumen-body">
                                    <div class="resumen-info">
                                        <span class="resumen-label">Total del Mes:</span>
                                        <span class="resumen-value">S/ ${parseFloat(pago.total).toFixed(2)}</span>
                                    </div>
                                    <div class="resumen-info">
                                        <span class="resumen-label">Cliente:</span>
                                        <span class="resumen-value" style="font-weight: 700;">${pago.cliente || 'N/A'}</span>
                                    </div>
                                    <div class="resumen-info">
                                        <span class="resumen-label">Pagado:</span>
                                        <span class="resumen-value" style="color: #27ae60; font-weight: 700;">S/ ${parseFloat(pago.pagado).toFixed(2)}</span>
                                    </div>
                                </div>
                            </div>
                        `;
                    }).join('');
                    
                    // Calcular total de abonos
                    const totalGeneradoCards = (data.totalGenerado !== undefined && data.totalGenerado !== null)
                        ? parseFloat(data.totalGenerado)
                        : data.pagosMensuales.reduce((sum, p) => sum + (parseFloat(p.total || 0) || 0), 0);
                    const totalAbonos = (data.totalAbonos !== undefined && data.totalAbonos !== null)
                        ? parseFloat(data.totalAbonos)
                        : data.pagosMensuales.reduce((sum, pago) => sum + parseFloat(pago.pagado || 0), 0);
                    const deudaTotalCards = Math.max(totalGeneradoCards - totalAbonos, 0);
                    const pagosCompletados = data.pagosMensuales.filter(p => p.estado === 'CANCELADO').length;

                    resumenCardsHTML += `
                        <div class="resumen-total-card">
                            <div class="resumen-total-title">RESUMEN</div>
                            <div class="resumen-total-grid">
                                <div class="resumen-total-item">
                                    <div class="resumen-total-label">Total</div>
                                    <div class="resumen-total-value">S/ ${totalGeneradoCards.toFixed(2)}</div>
                                </div>
                                <div class="resumen-total-item">
                                    <div class="resumen-total-label">Abonado</div>
                                    <div class="resumen-total-value">S/ ${totalAbonos.toFixed(2)}</div>
                                </div>
                                <div class="resumen-total-item">
                                    <div class="resumen-total-label">Deuda</div>
                                    <div class="resumen-total-value">S/ ${deudaTotalCards.toFixed(2)}</div>
                                </div>
                            </div>
                            <div class="resumen-total-stats">
                                ${pagosCompletados} de ${data.pagosMensuales.length} pagos completados
                            </div>
                        </div>
                    `;
                } else {
                    resumenCardsHTML = '<div class="text-center py-4 text-gray-500">No hay datos disponibles</div>';
                }

                // Actualizar el contenido completo del footer
                footer.innerHTML = `
                    <style>
                        .resumen-pagos-responsive {
                            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
                        }

                        .mobile-resumen-container {
                            display: block;
                            padding: 0;
                            background-color: transparent;
                            border-radius: 0;
                            overflow: hidden;
                            width: 100%;
                            max-width: 100%;
                        }

                        .resumen-item {
                            background: white;
                            margin-bottom: 0.75rem;
                            border-radius: 12px;
                            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                            overflow: hidden;
                            border: 1px solid #e5e7eb;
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
                            font-weight: 600;
                            font-size: 0.8rem;
                            padding: 0.25rem 0.5rem;
                            border-radius: 9999px;
                        }

                        .resumen-body {
                            padding: 0.75rem 1rem;
                        }

                        .resumen-info {
                            display: flex;
                            justify-content: space-between;
                            margin-bottom: 0.5rem;
                            font-size: 0.85rem;
                        }

                        .resumen-label {
                            color: #7f8c8d;
                            font-weight: 500;
                        }

                        .resumen-value {
                            color: #2c3e50;
                            font-weight: 600;
                        }

                        .desktop-resumen-table {
                            display: none;
                        }

                        /* Tarjeta RESUMEN (móvil) igual al diseño de historial */
                        .resumen-total-card {
                            background: white;
                            border-radius: 12px;
                            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
                            padding: 1rem;
                            margin-top: 1rem;
                        }
                        .resumen-total-title {
                            font-weight: 700;
                            font-size: 0.95rem;
                            color: #2c3e50;
                            margin-bottom: 0.5rem;
                        }
                        .resumen-total-grid {
                            display: grid;
                            grid-template-columns: repeat(3, 1fr);
                            gap: 0.75rem;
                        }
                        .resumen-total-item { background: #f8f9fa; border-radius: 8px; padding: 0.75rem; }
                        .resumen-total-label { color: #7f8c8d; font-weight: 600; font-size: 0.8rem; }
                        .resumen-total-value { color: #2c3e50; font-weight: 700; font-size: 1rem; }
                        .resumen-total-stats { margin-top: 0.75rem; font-size: 0.85rem; color: #7f8c8d; text-align: center; }

                        @media (min-width: 768px) {
                            .mobile-resumen-container {
                                display: none;
                            }
                            
                            .desktop-resumen-table {
                                display: block;
                            }
                        }
                    </style>
                    <div class="space-y-6">
                        <!-- Resumen de Pagos Mensuales -->
                        <div class="bg-white dark:bg-gray-800 shadow rounded-lg">
                            <div class="p-6">
                                <div class="mb-4">
                                    <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                                        Resumen de Pagos Mensuales
                                    </h3>
                                </div>
                                
                                <div class="resumen-pagos-responsive">
                                    <!-- Diseño para móviles - Cards -->
                                    <div class="mobile-resumen-container">
                                        ${resumenCardsHTML}
                                    </div>

                                    <!-- Diseño para PC - Tabla -->
                                    <div class="desktop-resumen-table">
                                        <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                                            <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
                                                <thead class="bg-gray-50 dark:bg-gray-800">
                                                    <tr>
                                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MES</th>
                                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">CLIENTE</th>
                                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">TOTAL</th>
                                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">PAGADO</th>
                                                        <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">ESTADO</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                                    ${pagosMensualesHTML || '<tr><td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">No hay datos de pagos mensuales</td></tr>'}
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Detalles de Pagos -->
                        <div class="bg-white dark:bg-gray-800 shadow rounded-lg">
                            <div class="p-6">
                                <div class="mb-4">
                                    <h3 class="text-lg font-medium text-gray-900 dark:text-white">
                                        Detalles de Pagos Realizados
                                    </h3>
                                </div>
                                
                                <!-- Diseño para móviles - Cards -->
                                <div class="mobile-resumen-container">
                                    ${detallesPagosMobileHTML || '<div class="text-center py-4 text-gray-500">No hay detalles de pagos</div>'}
                                </div>

                                <!-- Diseño para PC - Tabla -->
                                <div class="desktop-resumen-table">
                                    <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                                        <table class="min-w-full divide-y divide-gray-300 dark:divide-gray-600">
                                            <thead class="bg-gray-50 dark:bg-gray-800">
                                                <tr>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">CLIENTE</th>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">FECHA PAGO</th>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MES CORRESPONDIENTE</th>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MONTO PAGADO</th>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">MÉTODO</th>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">COBRADOR</th>
                                                    <th scope="col" class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">OBSERVACIONES</th>
                                                </tr>
                                            </thead>
                                            <tbody class="bg-white dark:bg-gray-900 divide-y divide-gray-200 dark:divide-gray-700">
                                                ${detallesPagosHTML || '<tr><td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">No hay detalles de pagos</td></tr>'}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
                
            }



            // Función para mostrar/ocultar el footer basado en los datos
            function showFooterIfHasData() {
                const footer = document.getElementById('resumen-footer');
                const createButton = document.getElementById('create-pago-button');
                
                if (!footer) return;

                const hasData = selectedAlquilerId && pagosMensuales && pagosMensuales.length > 0;
                const currentState = {
                    alquilerId: selectedAlquilerId,
                    pagosMensualesCount: pagosMensuales ? pagosMensuales.length : 0,
                    hasData: hasData
                };

                // Solo actualizar si el estado ha cambiado
                if (JSON.stringify(currentState) !== JSON.stringify(lastFooterState)) {
                    lastFooterState = currentState;
                    
                    if (hasData) {
                        footer.style.display = 'block';
                    } else {
                        footer.style.display = 'none';
                    }
                }

                // Mostrar/ocultar botón de crear pago
                if (createButton) {
                    if (selectedAlquilerId) {
                        createButton.style.display = 'block';
                    } else {
                        createButton.style.display = 'none';
                    }
                }
            }

            // Función para configurar el listener del select de alquiler
            function setupAlquilerListener() {
                
                // Lista de selectores posibles para el select de alquiler
                const possibleSelectors = [
                    'select[wire\\:model="data.alquiler_id"]',
                    'select[name="data.alquiler_id"]',
                    'select[wire\\:model="alquiler_id"]',
                    'select[name="alquiler_id"]',
                    '#data\\.alquiler_id',
                    'select[id*="alquiler"]',
                    'select[name*="alquiler"]'
                ];

                let alquilerSelect = null;

                // Intentar encontrar el select con los selectores conocidos
                for (const selector of possibleSelectors) {
                    try {
                        const element = document.querySelector(selector);
                        if (element && !element.closest('.fi-modal')) {
                            alquilerSelect = element;
                            break;
                        } else if (element && element.closest('.fi-modal')) {
                            // Skip modal selects
                        }
                    } catch (error) {
                        // Selector inválido, continuar
                    }
                }

                // Si no se encontró, buscar manualmente
                if (!alquilerSelect) {
                    const allSelects = document.querySelectorAll('select');
                    
                    allSelects.forEach((select, index) => {
                        const wireModel = select.getAttribute('wire:model');
                        const name = select.name;
                        const id = select.id;
                        
                        // Verificar si es el select de alquiler y no está en un modal
                        if ((wireModel && (wireModel.includes('alquiler_id') || wireModel === 'data.alquiler_id')) ||
                            (name && (name.includes('alquiler_id') || name === 'data.alquiler_id')) ||
                            (id && id.includes('alquiler'))) {
                            
                            // Verificar que no esté en un modal
                            if (!select.closest('.fi-modal')) {
                                alquilerSelect = select;
                                return;
                            }
                        }
                    });
                }

                if (alquilerSelect) {
                    
                    // Función para manejar el cambio de alquiler
                    function handleAlquilerChange(e) {
                        
                        // Actualizar la variable global
                        selectedAlquilerId = e.target.value;
                        
                        if (selectedAlquilerId) {
                            
                            // Hacer petición AJAX para obtener el resumen
                            fetch(`/admin/pagos-alquiler/get-resumen-data/${selectedAlquilerId}`)
                                .then(response => response.json())
                                .then(data => {
                                    
                                    // Actualizar variables globales
                                    pagosMensuales = data.pagosMensuales || [];
                                    detallesPagos = data.detallesPagos || [];
                                    totalAbonos = data.totalAbonos || 0;
                                    
                                    // Actualizar el footer con los nuevos datos
                                    updateFooterContent(data);
                                    showFooterIfHasData();

                                    // Usar el evento de Livewire en lugar de llamar directamente al método
                                    try {
                                        // Emitir evento que el componente Livewire está escuchando
                                        window.Livewire.emit('alquilerChanged', selectedAlquilerId);
                                    } catch (error) {
                                        console.error('Error al emitir evento alquilerChanged:', error);
                                        // Fallback: usar solo las variables globales
                                    }
                                })
                                .catch(error => {
                                    console.error('Error al cargar resumen:', error);
                                });
                        } else {
                            // Limpiar datos cuando no hay alquiler seleccionado
                            pagosMensuales = [];
                            detallesPagos = [];
                            totalAbonos = 0;
                            showFooterIfHasData();
                        }
                    }

                    // Agregar event listeners
                    alquilerSelect.addEventListener('change', handleAlquilerChange);
                    alquilerSelect.addEventListener('input', handleAlquilerChange);
                    
                } else {
                    // No se encontró el select
                }
            }

            // Configurar cuando Livewire esté listo
            if (typeof window.Livewire !== 'undefined') {
                setupAlquilerListener();
            } else {
                document.addEventListener('livewire:load', function() {
                    setupAlquilerListener();
                });
            }

            // También configurar cuando Livewire se actualice
            document.addEventListener('livewire:update', function() {
                setupAlquilerListener();
            });

            // Configurar inicialmente
            setupAlquilerListener();
        });
    </script>
    @endif
</x-filament::page>
