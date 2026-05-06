<x-filament::page>
    @php
        $summary = $this->getMobileClientSummary();
        $historialUrl = $this->getMobileHistorialUrl();
        $responsiveFormSubmitMethod = method_exists($this, 'getResponsiveFormSubmitMethod')
            ? $this->getResponsiveFormSubmitMethod()
            : 'create';
        $showMobileInnerHeader = ! method_exists($this, 'shouldShowMobileInnerHeader')
            || $this->shouldShowMobileInnerHeader();
        $showMobileHeaderActions = ! method_exists($this, 'shouldShowMobileHeaderActions')
            || $this->shouldShowMobileHeaderActions();
    @endphp

    <style>
        [x-cloak] {
            display: none !important;
        }

        .abono-create-mobile {
            display: none;
        }

        .abono-create-desktop {
            display: block;
        }

        @media (max-width: 1024px) {
            .abono-create-mobile.active {
                display: block;
            }

            .abono-create-mobile.active + .abono-create-desktop {
                display: none;
            }
        }

        @media (min-width: 430px) and (max-width: 1024px) {
            .abono-create-mobile.active .abono-phone-header__title {
                font-size: 15px;
            }

            .abono-create-mobile.active .abono-phone-card {
                padding: 14px 16px;
            }

            .abono-create-mobile.active .abono-phone-summary__name {
                font-size: 17px;
            }

            .abono-create-mobile.active .abono-phone-summary__label {
                font-size: 14px;
            }

            .abono-create-mobile.active .abono-phone-summary__value {
                font-size: 16px;
            }

            .abono-create-mobile.active .abono-phone-payment__label {
                font-size: 14px;
            }

            .abono-create-mobile.active .abono-phone-payment__circle {
                font-size: 22px;
                height: 42px;
                width: 42px;
            }

            .abono-create-mobile.active .abono-phone-payment__value {
                font-size: 36px;
            }

            .abono-create-mobile.active .abono-phone-payment__pay {
                font-size: 14px;
                min-height: 48px;
            }

            .abono-create-mobile.active .abono-phone-payment__status-item,
            .abono-create-mobile.active .abono-phone-switch-button,
            .abono-create-mobile.active .abono-phone-input,
            .abono-create-mobile.active .abono-phone-select,
            .abono-create-mobile.active .abono-phone-textarea {
                font-size: 15px;
            }
        }

        .abono-phone-shell {
            background: #f3f4f6;
            border-radius: 18px;
            overflow: hidden;
            padding-top: 0;
        }

        .abono-phone-shell--without-header .abono-phone-card:first-of-type {
            margin-top: 14px;
        }

        .abono-phone-header {
            align-items: center;
            background: transparent;
            border-radius: 0;
            box-shadow: none;
            color: #334155;
            display: flex;
            justify-content: flex-start;
            margin: 0;
            padding: 0 14px 0;
        }

        .abono-phone-header__title {
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0;
            line-height: 1.2;
        }

        .abono-phone-header__actions {
            align-items: center;
            display: flex;
            gap: 8px;
        }

        .abono-phone-header__action {
            align-items: center;
            display: inline-flex;
            height: 22px;
            justify-content: center;
            width: 22px;
        }

        .abono-phone-header__action svg {
            height: 15px;
            opacity: 0.95;
            width: 15px;
        }

        .abono-phone-card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.08);
            margin: 5px 0;
            padding: 12px 14px;
        }

        .abono-phone-card:first-of-type {
            margin-top: 0;
        }

        .abono-phone-summary__head {
            align-items: center;
            background: transparent;
            border: none;
            color: #6b7280;
            display: flex;
            justify-content: space-between;
            margin-bottom: 6px;
            padding: 0;
            width: 100%;
        }

        .abono-phone-summary__name {
            color: #6b7280;
            font-size: 15px;
            font-weight: 700;
        }

        .abono-phone-summary__toggle {
            color: #0ea5e9;
        }

        .abono-phone-summary__rows {
            display: grid;
            gap: 0;
        }

        .abono-phone-summary__row {
            border-bottom: 1px solid #eceff3;
            display: grid;
            gap: 8px;
            grid-template-columns: 1fr auto;
            padding: 1px 0;
        }

        .abono-phone-summary__row:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }

        .abono-phone-summary__row--compact .abono-phone-summary__label {
            color: #6b7280;
            font-size: 13px;
            font-weight: 600;
        }

        .abono-phone-summary__row--compact .abono-phone-summary__value {
            font-size: 14px;
        }

        .abono-phone-summary__label {
            color: #9ca3af;
            font-size: 13px;
        }

        .abono-phone-summary__value {
            color: #111827;
            font-size: 14px;
            font-weight: 700;
            text-align: right;
        }

        .abono-phone-summary__value--danger {
            color: #dc2626;
        }

        .abono-phone-payment {
            border-left: 5px solid #4b5563;
            padding-left: 12px;
        }

        .abono-phone-payment .abono-phone-field:first-child {
            margin-top: 2px;
        }

        .abono-phone-payment__label {
            color: #6b7280;
            font-size: 13px;
            margin-bottom: 8px;
            text-align: center;
        }

        .abono-phone-payment__amount {
            align-items: center;
            display: grid;
            gap: 12px;
            grid-template-columns: 42px 1fr 42px;
            margin-bottom: 14px;
        }

        .abono-phone-payment__circle {
            align-items: center;
            background: #0ea5e9;
            border-radius: 9999px;
            color: #fff;
            display: inline-flex;
            font-size: 20px;
            font-weight: 700;
            height: 36px;
            justify-content: center;
            text-decoration: none;
            width: 36px;
        }

        .abono-phone-payment__value {
            background: transparent;
            border: none;
            border-bottom: 1px solid #d1d5db;
            color: #0ea5e9;
            font-size: 32px;
            font-weight: 700;
            padding: 4px 0 8px;
            text-align: center;
            width: 100%;
        }

        .abono-phone-payment__actions {
            display: grid;
            gap: 8px;
            grid-template-columns: 52px 1fr;
            margin-bottom: 10px;
        }

        .abono-phone-payment__history {
            align-items: center;
            background: linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%);
            border: 1px solid #d6dde8;
            border-radius: 6px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.8), 0 1px 3px rgba(15, 23, 42, 0.12);
            color: #1d9bf0;
            display: inline-flex;
            justify-content: center;
            min-height: 44px;
            text-decoration: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .abono-phone-payment__history svg {
            height: 18px;
            width: 18px;
        }

        .abono-phone-payment__history:active {
            transform: scale(0.98);
        }

        .abono-phone-payment__pay {
            align-items: center;
            background: linear-gradient(180deg, #1da1f2 0%, #1696e8 100%);
            border: 1px solid #1489d4;
            border-radius: 4px;
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2);
            color: #fff;
            display: inline-flex;
            font-size: 13px;
            font-weight: 700;
            justify-content: center;
            letter-spacing: 0.28em;
            min-height: 44px;
            padding: 0 14px;
            text-transform: uppercase;
        }

        .abono-phone-payment__pay[disabled] {
            cursor: not-allowed;
            opacity: 0.7;
        }

        .abono-phone-payment__status {
            display: grid;
            gap: 10px;
            grid-template-columns: 1fr 1fr;
        }

        .abono-phone-payment__status-item {
            align-items: center;
            background: #fff;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.08);
            color: #111827;
            display: inline-flex;
            font-size: 14px;
            justify-content: center;
            min-height: 46px;
        }

        .abono-phone-payment__receipt {
            align-items: center;
            display: flex;
            justify-content: space-between;
            margin-top: 18px;
        }

        .abono-phone-payment__receipt-text {
            color: #374151;
            font-size: 14px;
            font-weight: 500;
        }

        .abono-phone-toggle {
            background: #e5e7eb;
            border-radius: 9999px;
            height: 34px;
            position: relative;
            width: 58px;
        }

        .abono-phone-toggle::after {
            background: #fff;
            border-radius: 9999px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.15);
            content: '';
            height: 28px;
            left: 3px;
            position: absolute;
            top: 3px;
            width: 28px;
        }

        .abono-phone-comments {
            align-items: center;
            background: transparent;
            border: none;
            color: #6b7280;
            display: flex;
            font-size: 13px;
            font-weight: 700;
            justify-content: space-between;
            padding: 0;
            width: 100%;
        }

        .abono-phone-form {
            margin: 10px 0;
        }

        .abono-phone-fields {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.08);
            margin: 10px 0;
            padding: 14px;
        }

        .abono-phone-field {
            margin-bottom: 12px;
        }

        .abono-phone-field:last-child {
            margin-bottom: 0;
        }

        .abono-phone-field label {
            color: #374151;
            display: block;
            font-size: 14px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .abono-phone-input,
        .abono-phone-select,
        .abono-phone-textarea {
            border: 1px solid #d1d5db;
            border-radius: 10px;
            font-size: 14px;
            padding: 12px 14px;
            width: 100%;
        }

        .abono-phone-textarea {
            min-height: 96px;
            resize: vertical;
        }

        .abono-phone-upload {
            background: linear-gradient(180deg, #f8fbff 0%, #eef6ff 100%);
            border: 1px dashed #60a5fa;
            border-radius: 14px;
            padding: 12px;
        }

        .abono-phone-upload input[type="file"] {
            width: 100%;
        }

        .abono-phone-upload input[type="file"] {
            display: none;
        }

        .abono-phone-upload__trigger {
            align-items: center;
            background: #fff;
            border: 1px solid #bfdbfe;
            border-radius: 12px;
            color: #1d4ed8;
            cursor: pointer;
            display: flex;
            gap: 10px;
            justify-content: center;
            min-height: 52px;
            padding: 0 14px;
            text-align: center;
        }

        .abono-phone-upload__icon {
            align-items: center;
            background: #dbeafe;
            border-radius: 9999px;
            color: #2563eb;
            display: inline-flex;
            height: 30px;
            justify-content: center;
            width: 30px;
        }

        .abono-phone-upload__text {
            display: grid;
            gap: 1px;
        }

        .abono-phone-upload__title {
            font-size: 14px;
            font-weight: 700;
            line-height: 1.2;
        }

        .abono-phone-upload__hint {
            color: #64748b;
            font-size: 12px;
            line-height: 1.2;
        }

        .abono-phone-actions {
            margin: 10px 0;
        }

        .abono-phone-comments-panel {
            margin-top: 4px;
        }

        .abono-phone-actions {
            display: none;
        }

        .abono-phone-switches {
            display: grid;
            gap: 8px;
            margin: 2px 0 12px;
        }

        .abono-phone-switches--double {
            grid-template-columns: 1fr 1fr;
        }

        .abono-phone-switch-button {
            align-items: center;
            background: #fff;
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
            color: #0f172a;
            display: flex;
            font-size: 15px;
            font-weight: 700;
            justify-content: space-between;
            min-height: 46px;
            padding: 0 13px;
        }

        .abono-phone-switch-button span:first-child {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .abono-phone-switch-button--active {
            background: linear-gradient(135deg, #ecfdf5 0%, #dcfce7 100%);
            border-color: #22c55e;
            color: #166534;
        }

        .abono-phone-switch-button__indicator {
            align-items: center;
            background: #f8fafc;
            border: 1.5px solid #cbd5e1;
            border-radius: 9999px;
            display: inline-flex;
            height: 22px;
            justify-content: center;
            width: 22px;
        }

        .abono-phone-switch-button--active .abono-phone-switch-button__indicator {
            background: #22c55e;
            border-color: #22c55e;
            color: #fff;
        }

        .abono-phone-switch__text {
            color: #374151;
            font-size: 15px;
            font-weight: 600;
        }

        .abono-phone-preview {
            border-radius: 12px;
            margin-top: 10px;
            max-height: 180px;
            object-fit: cover;
            width: 100%;
        }

        .abono-phone-preview-wrapper {
            margin-top: 10px;
            position: relative;
        }

        .abono-phone-preview-remove {
            align-items: center;
            background: rgba(15, 23, 42, 0.82);
            border-radius: 9999px;
            color: #fff;
            display: inline-flex;
            font-size: 16px;
            font-weight: 700;
            height: 28px;
            justify-content: center;
            position: absolute;
            right: 8px;
            top: 8px;
            width: 28px;
            z-index: 2;
        }

        .abono-phone-modal {
            align-items: center;
            background: rgba(15, 23, 42, 0.55);
            display: flex;
            inset: 0;
            justify-content: center;
            padding: 18px;
            position: fixed;
            z-index: 60;
        }

        .abono-phone-modal__card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 18px 45px rgba(15, 23, 42, 0.24);
            max-width: 340px;
            padding: 18px 16px 14px;
            width: 100%;
        }

        .abono-phone-modal__title {
            color: #0f172a;
            font-size: 17px;
            font-weight: 700;
            margin-bottom: 6px;
        }

        .abono-phone-modal__text {
            color: #475569;
            font-size: 14px;
            line-height: 1.45;
            margin-bottom: 16px;
        }

        .abono-phone-modal__actions {
            display: grid;
            gap: 10px;
            grid-template-columns: 1fr 1fr;
        }

        .abono-phone-modal__button {
            align-items: center;
            border-radius: 10px;
            display: inline-flex;
            font-size: 14px;
            font-weight: 700;
            justify-content: center;
            min-height: 42px;
            padding: 0 12px;
        }

        .abono-phone-modal__button--cancel {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            color: #334155;
        }

        .abono-phone-modal__button--confirm {
            background: #0ea5e9;
            color: #fff;
        }
    </style>

    <x-filament::form
        wire:submit.prevent="{{ $responsiveFormSubmitMethod }}"
        x-data="{ isDesktopSubmitting: false }"
        x-on:submit="if (isDesktopSubmitting) { $event.preventDefault(); return; } isDesktopSubmitting = true"
        x-on:mobile-abono-submit-finished.window="isDesktopSubmitting = false"
    >
        <div
            x-data="{ showSegundoRecorridoModal: false, isSubmittingAbono: false, isUploadingComprobante: false }"
            x-on:mobile-abono-submit-started.window="isSubmittingAbono = true"
            x-on:mobile-abono-submit-finished.window="isSubmittingAbono = false"
            x-on:mobile-comprobante-upload-state.window="isUploadingComprobante = !!$event.detail.uploading"
            class="abono-create-mobile {{ $this->shouldUseResponsiveCloseView() ? 'active' : '' }}"
        >
            <div class="abono-phone-shell {{ $showMobileInnerHeader ? '' : 'abono-phone-shell--without-header' }}">
            @if($showMobileInnerHeader)
                <div class="abono-phone-header">
                    <div class="abono-phone-header__title">{{ method_exists($this, 'getMobilePageTitle') ? $this->getMobilePageTitle() : 'Crear Abono' }}</div>
                    @if($showMobileHeaderActions)
                        <div class="abono-phone-header__actions">
                            <span class="abono-phone-header__action">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5h2l3.6 7.59a1 1 0 00.88.55h5.84a1 1 0 00.88-.55L20 5h2" />
                                </svg>
                            </span>
                            <span class="abono-phone-header__action">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-10h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                            </span>
                            <span class="abono-phone-header__action">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                </svg>
                            </span>
                        </div>
                    @endif
                </div>
            @endif

            @if($summary)
                <div class="abono-phone-card">
                    <button type="button" wire:click="toggleMobileSummary" class="abono-phone-summary__head">
                        <div class="abono-phone-summary__name">{{ $summary['nombre'] }}</div>
                        <svg xmlns="http://www.w3.org/2000/svg" class="abono-phone-summary__toggle h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            @if($this->mobileSummaryExpanded)
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                            @else
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            @endif
                        </svg>
                    </button>
                    <div class="abono-phone-summary__rows">
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Dias transcurridos</span>
                            <span class="abono-phone-summary__value abono-phone-summary__value--danger">{{ $summary['dias_transcurridos'] }}</span>
                        </div>
                        @if($this->mobileSummaryExpanded)
                            <div class="abono-phone-summary__row">
                                <span class="abono-phone-summary__label">Documento</span>
                                <span class="abono-phone-summary__value">{{ $summary['documento'] }}</span>
                            </div>
                            <div class="abono-phone-summary__row">
                                <span class="abono-phone-summary__label">Fecha Credito</span>
                                <span class="abono-phone-summary__value">{{ $summary['fecha_credito'] }}</span>
                            </div>
                            <div class="abono-phone-summary__row">
                                <span class="abono-phone-summary__label">Fecha Vencimiento</span>
                                <span class="abono-phone-summary__value {{ !empty($summary['fecha_vencimiento_vencida']) ? 'abono-phone-summary__value--danger' : '' }}">{{ $summary['fecha_vencimiento'] }}</span>
                            </div>
                            <div class="abono-phone-summary__row">
                                <span class="abono-phone-summary__label">Ultimo Pago</span>
                                <span class="abono-phone-summary__value">{{ $summary['ultimo_pago'] }}</span>
                            </div>
                            <div class="abono-phone-summary__row">
                                <span class="abono-phone-summary__label">Valor Credito</span>
                                <span class="abono-phone-summary__value">S/ {{ number_format($summary['valor_credito'], 2) }}</span>
                            </div>
                        @endif
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Saldo</span>
                                <span class="abono-phone-summary__value">S/ {{ number_format($summary['saldo'], 2) }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Cuota</span>
                                <span class="abono-phone-summary__value">S/ {{ number_format($summary['cuota'], 2) }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Pagadas</span>
                            <span class="abono-phone-summary__value">{{ $summary['pagadas'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Pendientes</span>
                            <span class="abono-phone-summary__value">{{ $summary['pendientes'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Atrasadas</span>
                            <span class="abono-phone-summary__value">{{ $summary['atrasadas'] }}</span>
                        </div>
                    </div>
                </div>

                <div class="abono-phone-card abono-phone-payment">
                    @if($this->shouldShowMobileTipoConceptoSelector())
                        <div class="abono-phone-field">
                            <label for="mobile-tipo-concepto">Tipo concepto</label>
                            <select
                                id="mobile-tipo-concepto"
                                wire:model="data.conceptosabonos.0.tipo_concepto"
                                class="abono-phone-select"
                            >
                                @foreach($this->getMobileTipoConceptoOptions() as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="abono-phone-payment__label">Abono</div>
                    <div class="abono-phone-payment__amount">
                        <button type="button" wire:click="decrementMobileAbono" class="abono-phone-payment__circle">-</button>
                        <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            wire:model.live.debounce.300ms="data.monto_abono"
                            class="abono-phone-payment__value"
                        />
                        <button type="button" wire:click="incrementMobileAbono" class="abono-phone-payment__circle">+</button>
                    </div>
                    @error('data.monto_abono')
                        <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <div class="abono-phone-payment__actions">
                        @if($historialUrl)
                            <a href="{{ $historialUrl }}" wire:navigate class="abono-phone-payment__history" title="Ver historial">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 6h11M8 12h11M8 18h11M4 6h.01M4 12h.01M4 18h.01" />
                                </svg>
                            </a>
                        @else
                            <span class="abono-phone-payment__history">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 6h11M8 12h11M8 18h11M4 6h.01M4 12h.01M4 18h.01" />
                                </svg>
                            </span>
                        @endif
                        <button
                            type="button"
                            class="abono-phone-payment__pay"
                            x-bind:disabled="isSubmittingAbono || isUploadingComprobante"
                            x-on:click.prevent="if (isSubmittingAbono || isUploadingComprobante) return; $wire.submitMobileAbono()"
                            wire:loading.attr="disabled"
                            wire:target="submitMobileAbono,mobileComprobanteUpload"
                        >
                            <span x-show="!isSubmittingAbono">{{ method_exists($this, 'getMobileSubmitLabel') ? $this->getMobileSubmitLabel() : 'PAGAR' }}</span>
                            <span x-cloak x-show="isSubmittingAbono">PROCESANDO...</span>
                        </button>
                    </div>

                    @if($this->shouldShowMobileDevolucionToggle() || $this->shouldShowMobileSegundoRecorridoToggle())
                        <div class="abono-phone-switches {{ $this->shouldShowMobileDevolucionToggle() && $this->shouldShowMobileSegundoRecorridoToggle() ? 'abono-phone-switches--double' : '' }}">
                            @if($this->shouldShowMobileDevolucionToggle())
                                <button
                                    type="button"
                                    wire:click="toggleMobileDevolucion"
                                    class="abono-phone-switch-button {{ data_get($this->data, 'es_devolucion') ? 'abono-phone-switch-button--active' : '' }}"
                                >
                                    <span>Devolución</span>
                                    <span class="abono-phone-switch-button__indicator">
                                        @if(data_get($this->data, 'es_devolucion'))
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                            </svg>
                                        @endif
                                    </span>
                                </button>
                            @endif

                            @if($this->shouldShowMobileSegundoRecorridoToggle())
                                <button
                                    type="button"
                                    x-on:click.prevent="showSegundoRecorridoModal = true"
                                    class="abono-phone-switch-button {{ data_get($this->data, 'activar_segundo_recorrido') ? 'abono-phone-switch-button--active' : '' }}"
                                >
                                    <span>2do recorrido</span>
                                    <span class="abono-phone-switch-button__indicator">
                                        @if(data_get($this->data, 'activar_segundo_recorrido'))
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                                <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                            </svg>
                                        @endif
                                    </span>
                                </button>
                            @endif
                        </div>
                    @endif

                    @if($this->shouldShowMobileYapeCompletedFilter())
                        <div class="abono-phone-field">
                            <label class="abono-phone-switch">
                                <input type="checkbox" wire:model.live="data.mostrar_solo_completados">
                                <span class="abono-phone-switch__text">Mostrar solo Yape completados o en exceso</span>
                            </label>
                        </div>
                    @endif

                    @if($this->shouldShowMobileYapeSelector())
                        <div class="abono-phone-field">
                            <label for="mobile-yape-name">Nombre Yape del Dia</label>
                            <select id="mobile-yape-name" wire:model.live="data.nombres_yape_del_dia" class="abono-phone-select">
                                <option value="">Seleccionar nombre Yape</option>
                                @foreach($this->getMobileYapeOptions() as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                            @error('data.nombres_yape_del_dia')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    @if($this->shouldShowMobileComprobante())
                        <div
                            class="abono-phone-field"
                            x-data="{ previewComprobanteUrl: @entangle('mobileComprobantePreviewUrl'), initialPreviewComprobanteUrl: @js($this->getMobileComprobanteUrl()), isUploading: false }"
                            x-init="if (!previewComprobanteUrl && initialPreviewComprobanteUrl) previewComprobanteUrl = initialPreviewComprobanteUrl"
                            x-on:livewire-upload-start="isUploading = true; previewComprobanteUrl = null; $dispatch('mobile-comprobante-upload-state', { uploading: true })"
                            x-on:livewire-upload-finish="isUploading = false; $dispatch('mobile-comprobante-upload-state', { uploading: false })"
                            x-on:livewire-upload-error="isUploading = false; $dispatch('mobile-comprobante-upload-state', { uploading: false })"
                        >
                            <label for="mobile-comprobante">Comprobante</label>
                            <div class="abono-phone-upload" x-show="!previewComprobanteUrl && !isUploading">
                                <label for="mobile-comprobante" class="abono-phone-upload__trigger">
                                    <span class="abono-phone-upload__icon">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 16l5-5a2 2 0 012.828 0L16 16m-2-2l1-1a2 2 0 012.828 0L21 16m-6-10h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                    </span>
                                    <span class="abono-phone-upload__text">
                                        <span class="abono-phone-upload__title">Seleccionar imagen</span>
                                        <span class="abono-phone-upload__hint">PNG o JPG</span>
                                    </span>
                                </label>
                                <input
                                    id="mobile-comprobante"
                                    type="file"
                                    accept="image/png,image/jpeg,image/jpg"
                                    x-ref="mobileComprobanteInput"
                                    wire:model="mobileComprobanteUpload"
                                >
                            </div>
                            <div class="abono-phone-upload abono-phone-upload--loading" x-cloak x-show="isUploading">
                                <div class="abono-phone-upload__trigger">
                                    <span class="abono-phone-upload__text">
                                        <span class="abono-phone-upload__title">Subiendo imagen...</span>
                                        <span class="abono-phone-upload__hint">Espera un momento para registrar</span>
                                    </span>
                                </div>
                            </div>
                            <div class="abono-phone-preview-wrapper" x-cloak x-show="previewComprobanteUrl">
                                <button
                                    type="button"
                                    class="abono-phone-preview-remove"
                                    x-on:click="
                                        previewComprobanteUrl = null;
                                        isUploading = false;
                                        $dispatch('mobile-comprobante-upload-state', { uploading: false });
                                        $refs.mobileComprobanteInput.value = '';
                                        $wire.clearMobileComprobante();
                                    "
                                >
                                    x
                                </button>
                                <img
                                    x-bind:src="previewComprobanteUrl"
                                    alt="Comprobante actual"
                                    class="abono-phone-preview"
                                >
                            </div>
                            @error('data.conceptosabonos.0.foto_comprobante')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif
                </div>

                <div class="abono-phone-card">
                    <div class="abono-phone-comments">Comentarios</div>
                    <div class="abono-phone-comments-panel">
                        <div class="abono-phone-field">
                            <textarea
                                id="mobile-observaciones"
                                wire:model.defer="data.conceptosabonos.0.referencia"
                                class="abono-phone-textarea"
                                placeholder="Escribe un comentario u observacion"
                            ></textarea>
                            @error('data.conceptosabonos.0.referencia')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
            @endif

            <div
                x-cloak
                x-show="showSegundoRecorridoModal"
                x-transition.opacity
                class="abono-phone-modal"
                x-on:click.self="showSegundoRecorridoModal = false"
                x-on:keydown.escape.window="showSegundoRecorridoModal = false"
            >
                <div class="abono-phone-modal__card">
                    <div class="abono-phone-modal__title">Confirmar 2do recorrido</div>
                    <div class="abono-phone-modal__text">
                        {{ data_get($this->data, 'activar_segundo_recorrido') ? 'Se desactivará el segundo recorrido para este crédito.' : 'Se activará el segundo recorrido para este crédito.' }}
                    </div>
                    <div class="abono-phone-modal__actions">
                        <button
                            type="button"
                            class="abono-phone-modal__button abono-phone-modal__button--cancel"
                            x-on:click="showSegundoRecorridoModal = false"
                        >
                            Cancelar
                        </button>
                        <button
                            type="button"
                            class="abono-phone-modal__button abono-phone-modal__button--confirm"
                            x-on:click="$wire.confirmToggleMobileSegundoRecorrido(); showSegundoRecorridoModal = false"
                        >
                            Confirmar
                        </button>
                    </div>
                </div>
            </div>

            <div class="abono-phone-actions">
                <x-filament::form.actions
                    :actions="$this->getCachedFormActions()"
                    :full-width="$this->hasFullWidthFormActions()"
                />
            </div>
            </div>
        </div>

        <div class="abono-create-desktop">
            <div>
                {{ $this->form }}

                <div class="mt-6">
                    <x-filament::form.actions
                        :actions="$this->getCachedFormActions()"
                        :full-width="$this->hasFullWidthFormActions()"
                    />
                </div>
            </div>
        </div>
    </x-filament::form>
</x-filament::page>
