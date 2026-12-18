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

        .fi-header,
        .fi-header-ctn,
        .fi-page-header,
        .fi-header-heading,
        .fi-header-heading-ctn,
        .fi-breadcrumbs,
        .fi-main-ctn::before,
        .fi-page-sub-header,
        header.fi-header {
            display: none !important;
            visibility: hidden !important;
            opacity: 0 !important;
            height: 0 !important;
            margin: 0 !important;
            padding: 0 !important;
            pointer-events: none !important;
            position: absolute !important;
            top: -9999px !important;
        }

        .fi-main-ctn,
        .fi-main,
        .fi-content {
            padding-top: 0 !important;
            margin-top: 0 !important;
        }

        .fi-section {
            margin-top: 0 !important;
        }

        .abono-phone-shell--without-header .abono-phone-card:first-of-type {
            margin-top: 0 !important;
        }

        .abono-phone-shell {
            margin-top: -30px !important;
            /* Ajustado para subir más el filtro */
            width: 100% !important;
            max-width: 100% !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        .abono-phone-container {
            padding-left: 0 !important;
            padding-right: 0 !important;
            width: 100% !important;
        }

        .abono-phone-card {
            margin-left: 0 !important;
            margin-right: 0 !important;
            border-radius: 0 !important;
            /* Ocupar todo el ancho sin bordes redondeados en los lados si se prefiere */
            width: 100% !important;
        }

        .px-4 {
            padding-left: 0.5rem !important;
            padding-right: 0.5rem !important;
        }

        .abono-create-mobile.active,
        .abono-create-mobile:not(.active) {
            display: block;
        }

        .abono-create-mobile.active+.abono-create-desktop,
        .abono-create-mobile:not(.active)+.abono-create-desktop {
            display: none;
        }
    }

    @media (min-width: 430px) and (max-width: 1024px) {

        .abono-create-mobile.active .abono-phone-header__title,
        .abono-create-mobile:not(.active) .abono-phone-header__title {
            font-size: 15px;
        }

        .abono-create-mobile.active .abono-phone-card,
        .abono-create-mobile:not(.active) .abono-phone-card {
            padding: 14px 16px;
        }

        .abono-create-mobile.active .abono-phone-summary__name,
        .abono-create-mobile:not(.active) .abono-phone-summary__name {
            font-size: 17px;
        }

        .abono-create-mobile.active .abono-phone-summary__label,
        .abono-create-mobile:not(.active) .abono-phone-summary__label {
            font-size: 14px;
        }

        .abono-create-mobile.active .abono-phone-summary__value,
        .abono-create-mobile:not(.active) .abono-phone-summary__value {
            font-size: 18px;
            /* Forzado a grande */
        }

        .abono-create-mobile.active .abono-phone-payment__label,
        .abono-create-mobile:not(.active) .abono-phone-payment__label {
            font-size: 16px;
            /* Forzado a grande */
        }

        .abono-create-mobile.active .abono-phone-payment__circle,
        .abono-create-mobile:not(.active) .abono-phone-payment__circle {
            font-size: 24px;
            height: 44px;
            width: 44px;
        }

        .abono-create-mobile.active .abono-phone-payment__value,
        .abono-create-mobile:not(.active) .abono-phone-payment__value {
            font-size: 44px !important;
            /* Restaurado a 84px para pantallas grandes */
        }

        .abono-create-mobile.active .abono-phone-payment__pay,
        .abono-create-mobile:not(.active) .abono-phone-payment__pay {
            font-size: 16px;
            min-height: 52px;
        }

        .abono-create-mobile.active .abono-phone-payment__status-item,
        .abono-create-mobile:not(.active) .abono-phone-payment__status-item,
        .abono-create-mobile.active .abono-phone-switch-button,
        .abono-create-mobile:not(.active) .abono-phone-switch-button,
        .abono-create-mobile.active .abono-phone-input,
        .abono-create-mobile:not(.active) .abono-phone-input,
        .abono-create-mobile.active .abono-phone-select,
        .abono-create-mobile:not(.active) .abono-phone-select,
        .abono-create-mobile.active .abono-phone-textarea,
        .abono-create-mobile:not(.active) .abono-phone-textarea {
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
        color: #1e293b;
        font-size: 18px;
        font-weight: 800;
    }

    .abono-phone-summary__toggle {
        color: #0ea5e9;
    }

    .abono-phone-summary__rows {
        display: grid;
        gap: 0;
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
        font-weight: 900;
    }

        .abono-phone-summary__row--pair {
            border-bottom: 1px solid #f1f5f9;
            display: grid;
            gap: 12px;
            grid-template-columns: 1fr 1fr;
            padding: 6px 0;
        }

        .abono-phone-summary__pair {
            display: grid;
            gap: 6px;
            grid-template-columns: 1fr auto;
        }

        .abono-phone-summary__pair--right {
            justify-items: end;
        }

    .abono-phone-summary__label {
        color: #64748b;
        font-size: 14px;
        font-weight: 900;
    }

    .abono-phone-summary__value {
        color: #0f172a;
        font-size: 18px;
        font-weight: 900;
        text-align: right;
    }

    .abono-phone-summary__value--danger {
        color: #ef4444;
    }

    /* Dias Vencidos Color Logic */
    .abono-phone-summary__value--v-verde { color: #16a34a; font-weight: 900; }
    .abono-phone-summary__value--v-amarillo { color: #d97706; font-weight: 900; }
    .abono-phone-summary__value--v-rojo { color: #dc2626; font-weight: 900; }
    .abono-phone-summary__value--v-morado { color: #7c3aed; font-weight: 900; }
    .abono-phone-summary__value--v-gris { color: #4b5563; font-weight: 900; }



    /* Estilos para el selector de tipo de pago como chips */
    .payment-methods-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
        gap: 8px;
        margin-bottom: 15px;
    }

    .payment-method-chip {
        background: #f8fafc;
        border: 1.5px solid #e2e8f0;
        border-radius: 10px;
        padding: 8px 4px;
        text-align: center;
        font-size: 12px;
        font-weight: 700;
        color: #64748b;
        cursor: pointer;
        transition: all 0.2s ease;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4px;
    }

    .payment-method-chip.active {
        background: #e0f2fe;
        border-color: #0ea5e9;
        color: #0369a1;
        box-shadow: 0 2px 4px rgba(14, 165, 233, 0.15);
    }

    .payment-method-chip i,
    .payment-method-chip svg {
        font-size: 18px;
    }

    .abono-phone-payment {
        border-left: 6px solid #0ea5e9;
        padding-left: 14px;
        background: #fff;
        position: relative;
    }

    .abono-phone-payment__label {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #f1f5f9;
        color: #475569;
        font-size: 16px;
        font-weight: 900;
        padding: 8px 24px;
        border-radius: 12px;
        margin: 0 auto 0;
        /* Reducido de 20px a 5px */
        text-align: center;
        text-transform: uppercase;
        letter-spacing: 0.15em;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        width: fit-content;
    }

    .label-efectivo {
        background: #22c55e;
        color: #ffffff;
        border: none;
    }

    .label-yape {
        background: #a855f7;
        color: #ffffff;
        border: none;
    }

    .label-abono {
        background: #0ea5e9;
        color: #ffffff;
        border: none;
    }

    .abono-phone-success {
        position: sticky;
        top: 0;
        z-index: 80;
        margin: 0 0 8px;
        padding: 10px 12px;
        border-radius: 12px;
        background: linear-gradient(180deg, #22c55e 0%, #16a34a 100%);
        color: #ffffff;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0.16em;
        text-transform: uppercase;
        box-shadow: 0 10px 20px rgba(2, 6, 23, 0.15);
    }

    .abono-phone-method-btn {
        cursor: pointer;
        gap: 10px;
    }

    .abono-phone-method-btn svg {
        height: 14px;
        width: 14px;
        opacity: 0.9;
    }

    .abono-phone-method-overlay {
        position: fixed;
        inset: 0;
        z-index: 70;
        background: rgba(2, 6, 23, 0.45);
        display: flex;
        align-items: flex-end;
        justify-content: center;
        padding: 14px;
    }

    .abono-phone-method-sheet {
        width: 100%;
        max-width: 560px;
        background: #ffffff;
        border-radius: 18px;
        box-shadow: 0 30px 60px rgba(2, 6, 23, 0.35);
        overflow: hidden;
    }

    .abono-phone-method-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 12px 14px;
        border-bottom: 1px solid #eef2f7;
        background: #f8fafc;
    }

    .abono-phone-method-title {
        font-size: 11px;
        font-weight: 900;
        letter-spacing: 0.18em;
        text-transform: uppercase;
        color: #64748b;
    }

    .abono-phone-method-close {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #0f172a;
        border-radius: 10px;
        padding: 6px 10px;
        font-size: 11px;
        font-weight: 800;
    }

    .abono-phone-method-list {
        max-height: 58vh;
        overflow-y: auto;
        -webkit-overflow-scrolling: touch;
        padding: 8px;
    }

    .abono-phone-method-item {
        width: 100%;
        text-align: left;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 12px 12px;
        border-radius: 12px;
        border: 1px solid transparent;
        font-size: 12px;
        font-weight: 900;
        letter-spacing: 0.14em;
        text-transform: uppercase;
        color: #0f172a;
        background: #ffffff;
    }

    .abono-phone-method-item.is-active {
        border-color: #0ea5e9;
        background: #e0f2fe;
        color: #0369a1;
    }

    .abono-phone-method-item.is-disabled {
        opacity: 0.55;
        color: #64748b;
        background: #f8fafc;
        cursor: not-allowed;
    }

    .abono-phone-payment-container {
        display: flex;
        flex-direction: column;
        align-items: center;
    }

    .abono-phone-payment__amount {
        align-items: center;
        display: grid;
        gap: 15px;
        grid-template-columns: 50px 1fr 50px;
        margin-bottom: 18px;
    }

    .abono-phone-payment__circle {
        align-items: center;
        background: #0ea5e9;
        border-radius: 12px;
        color: #fff;
        display: inline-flex;
        font-size: 24px;
        font-weight: 800;
        height: 44px;
        justify-content: center;
        text-decoration: none;
        width: 44px;
        box-shadow: 0 4px 6px -1px rgba(14, 165, 233, 0.2);
    }

    .abono-phone-payment__value {
        background: transparent;
        border: none;
        border-bottom: 3px solid #e2e8f0;
        color: #0ea5e9;
        font-size: 100px;
        /* Aumentado de 64px a 84px */
        font-weight: 900;
        padding: 0;
        text-align: center;
        width: 100%;
        transition: border-color 0.3s;
    }

    .abono-phone-payment__value:focus {
        border-bottom-color: #0ea5e9;
        outline: none;
    }

    .abono-phone-payment__actions {
        display: grid;
        gap: 8px;
        grid-template-columns: 52px 1fr 52px;
        margin-bottom: 10px;
    }

    .abono-phone-payment__actions-stack {
        display: flex;
        flex-direction: column;
        gap: 8px;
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
        flex-direction: column;
        gap: 2px;
        padding: 6px 0;
    }

    .abono-phone-payment__history svg {
        height: 18px;
        width: 18px;
    }

    .abono-phone-payment__history span {
        font-size: 9px;
        font-weight: 900;
        letter-spacing: 0.18em;
        text-transform: uppercase;
        line-height: 1;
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
        display: flex;
        gap: 8px;
        margin: 2px 0 12px;
        flex-wrap: nowrap;
    }

    .abono-phone-switches--double {
        grid-template-columns: none;
    }

    .abono-phone-switch-button {
        align-items: center;
        background: #fff;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        color: #0f172a;
        display: flex;
        flex: 1 1 0;
        font-size: 15px;
        font-weight: 700;
        justify-content: space-between;
        min-height: 46px;
        min-width: 0;
        padding: 0 13px;
    }

    .abono-phone-switch-button--compact {
        flex: 0 0 56px;
        justify-content: center;
        padding: 0;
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
        background: #dc2626;
        color: #fff;
    }

    /* DARK MODE SUPPORT */
    .dark .abono-phone-shell {
        background: #111827;
    }

    .dark .abono-phone-header {
        color: #e2e8f0;
    }

    .dark .abono-phone-card {
        background: #1f2937;
        box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3);
    }

    .dark .abono-phone-summary__name {
        color: #f8fafc;
    }

    .dark .abono-phone-summary__row {
        border-bottom-color: #374151;
    }

    .dark .abono-phone-summary__label {
        color: #cbd5e1;
    }

    .dark .abono-phone-summary__value {
        color: #f1f5f9;
    }

    .dark .abono-phone-summary__value--danger {
        color: #f87171 !important;
    }



    .dark .payment-method-chip {
        background: #374151;
        border-color: #4b5563;
        color: #94a3b8;
    }

    .dark .payment-method-chip.active {
        background: #0c4a6e;
        border-color: #0ea5e9;
        color: #7dd3fc;
    }

    .dark .abono-phone-payment {
        background: #1f2937;
    }

    .dark .abono-phone-address {
        color: #7dd3fc !important;
    }

    .dark .abono-phone-payment__label {
        background: #374151;
        color: #cbd5e1;
    }

    .dark .abono-phone-method-sheet {
        background: #1f2937;
    }

    .dark .abono-phone-method-head {
        background: #111827;
        border-bottom-color: #374151;
    }

    .dark .abono-phone-method-title {
        color: #94a3b8;
    }

    .dark .abono-phone-method-close {
        background: #374151;
        border-color: #4b5563;
        color: #e2e8f0;
    }

    .dark .abono-phone-method-item {
        background: #1f2937;
        color: #f1f5f9;
    }

    .dark .abono-phone-method-item.is-active {
        background: #0c4a6e;
        border-color: #0ea5e9;
        color: #7dd3fc;
    }

    .dark .abono-phone-method-item.is-disabled {
        background: #111827;
        color: #4b5563;
    }

    .dark .abono-phone-payment__value {
        border-bottom-color: #4b5563;
        color: #38bdf8;
    }

    .dark .abono-phone-payment__history {
        background: linear-gradient(180deg, #374151 0%, #1f2937 100%);
        border-color: #4b5563;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.05), 0 1px 3px rgba(0, 0, 0, 0.3);
    }

    .dark .abono-phone-payment__status-item {
        background: #1f2937;
        border-color: #4b5563;
        color: #f1f5f9;
    }

    .dark .abono-phone-input,
    .dark .abono-phone-select,
    .dark .abono-phone-textarea {
        background: #1f2937;
        border-color: #4b5563;
        color: #f1f5f9;
    }

    .dark .abono-phone-upload {
        background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
        border-color: #3b82f6;
    }

    .dark .abono-phone-upload__trigger {
        background: #1f2937;
        border-color: #334155;
        color: #60a5fa;
    }

    .dark .abono-phone-upload__icon {
        background: #1e3a8a;
        color: #3b82f6;
    }

    .dark .abono-phone-switch-button {
        background: #1f2937;
        border-color: #4b5563;
        color: #f1f5f9;
    }

    .dark .abono-phone-switch-button--active {
        background: linear-gradient(135deg, #064e3b 0%, #065f46 100%);
        border-color: #10b981;
        color: #d1fae5;
    }

    .dark .abono-phone-switch-button__indicator {
        background: #374151;
        border-color: #4b5563;
    }

    .dark .abono-phone-modal__card {
        background: #1f2937;
        color: #f1f5f9;
    }

    .dark .abono-phone-modal__title {
        color: #f8fafc;
    }

    .dark .abono-phone-modal__text {
        color: #94a3b8;
    }

    .dark .abono-phone-modal__button--cancel {
        background: #374151;
        border-color: #4b5563;
        color: #e2e8f0;
    }

    /* Créditos Responsive Dark Mode */
    .dark .abonos-creditos-responsive .credito-item {
        background: #1f2937;
    }

    .dark .abonos-creditos-responsive .credito-header {
        background: #111827;
        border-bottom-color: #374151;
    }

    .dark .abonos-creditos-responsive .credito-cliente {
        color: #f1f5f9;
    }

    .dark .abonos-creditos-responsive .estado-activo {
        background-color: #064e3b;
        color: #a7f3d0;
    }

    .dark .abonos-creditos-responsive .estado-pagado {
        background-color: #7f1d1d;
        color: #fecaca;
    }

    .dark .abonos-creditos-responsive .credito-value {
        color: #f1f5f9;
    }

    .dark .abonos-creditos-responsive .credito-detalle {
        background: #111827;
        color: #94a3b8;
    }

    .dark .abonos-creditos-responsive .credito-actions {
        border-top-color: #374151;
    }

    @media (max-width: 430px) {
        .abono-phone-payment__value {
            font-size: 44px !important;
            /* Ajustado para iPhone 11 y similares para que no se corte */
        }

        .abono-phone-payment__amount {
            gap: 8px;
            /* Menos espacio para que quepa el número */
        }
    }
    </style>

    <x-filament::form wire:submit.prevent="{{ $responsiveFormSubmitMethod }}" x-data="{ isDesktopSubmitting: false }"
        x-on:submit="if (isDesktopSubmitting) { $event.preventDefault(); return; } isDesktopSubmitting = true"
        x-on:mobile-abono-submit-finished.window="isDesktopSubmitting = false">
        <!--
        <script>
            // Redirigir al 'Listado' si la pantalla es grande (PC)
            function checkPCStoreRedirect() {
                if (window.innerWidth >= 768) {
                    window.location.href = "{{ \App\Filament\Resources\AbonosResource::getUrl('index') }}";
                }
            }

            // Ejecutar al cargar
            checkPCStoreRedirect();

            // Detectar si el usuario agranda la ventana en PC
            window.addEventListener('resize', function() {
                checkPCStoreRedirect();
            });
        </script>
        -->
        <div x-data="{
                showSegundoRecorridoModal: false,
                isSubmittingAbono: false,
                isUploadingComprobante: false,
                successOpen: @js(session()->has('mobile_success')),
                successMessage: @js(session('mobile_success')),
            }" x-init="if (successOpen) { setTimeout(() => successOpen = false, 2400) }"
            x-on:mobile-abono-submit-started.window="isSubmittingAbono = true"
            x-on:mobile-abono-submit-finished.window="isSubmittingAbono = false"
            x-on:mobile-comprobante-upload-state.window="isUploadingComprobante = !!$event.detail.uploading"
            x-on:mobile-success.window="successMessage = ($event.detail && $event.detail.message) ? $event.detail.message : 'Registrado con Exito'; successOpen = true; setTimeout(() => successOpen = false, 2400)"
            x-on:abonos-scroll-creditos.window="setTimeout(() => { const el = document.getElementById('abonos-creditos-anchor'); if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'start' }); } }, 80)"
            class="abono-create-mobile {{ $this->shouldUseResponsiveCloseView() ? 'active' : '' }}">
            <div class="abono-phone-shell abono-phone-shell--without-header">

                <div class="px-2 pt-0 space-y-2">
                    <div x-cloak x-show="successOpen" class="abono-phone-success" x-text="successMessage"></div>
                    <!-- Selector de cliente searchable (Tradicional) -->
                    <div class="px-0 relative" x-data="{
                    open: false,
                    search: '',
                    canSelect: @js(method_exists($this, 'cargarDatosCliente')),
                    rutaCerrada: @js((bool) ($this->rutaCerrada ?? false)),
                    selectedClienteId: @entangle('cliente_id'),
                    clientesActivos: @entangle('clientesActivos'),
                    clientes: @entangle('clientes'),
                    normalize(str) {
                        return (str || '').toString().toLowerCase()
                            .normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                    },
                    focusSearch() {
                        this.$nextTick(() => {
                            if (this.$refs.searchInput) this.$refs.searchInput.focus();
                        });
                    },
                    get filteredClientes() {
                        const clientes = this.clientes || {};
                        const q = this.normalize(this.search).trim();
                        const terms = q ? q.split(/\s+/) : [];
                        const lista = Object.entries(clientes)
                            .filter(([, nombre]) => {
                                if (terms.length === 0) return true;
                                const n = this.normalize(nombre);
                                return terms.every(t => n.includes(t));
                            })
                            .sort((a, b) => String(a[1]).localeCompare(String(b[1]), 'es', { sensitivity: 'base' }));
                        // Sin búsqueda: solo los primeros 20. Con búsqueda: todas las coincidencias de la ruta.
                        return terms.length === 0 ? lista.slice(0, 20) : lista;
                    },
                    get selectedClienteName() {
                        const clientes = this.clientes || {};
                        if (!this.selectedClienteId) return 'Todos los clientes';
                        return String(clientes[this.selectedClienteId] ?? 'Cliente no encontrado');
                    },
                    selectCliente(id) {
                        if (!this.canSelect) return;
                        this.selectedClienteId = id === '' ? null : parseInt(id);
                        this.open = false;
                        this.search = '';
                        if (this.rutaCerrada) {
                            $wire.setClienteFiltroMobile(this.selectedClienteId);
                            return;
                        }
                        $wire.cargarDatosCliente(this.selectedClienteId);
                    }
                }">
                        <button @click="if (!canSelect) return; open = !open; if (open) focusSearch()" type="button" :disabled="!canSelect"
                            class="w-full flex items-center justify-between px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg shadow-sm bg-white dark:bg-gray-800 text-gray-900 dark:text-gray-100 text-sm text-left focus:ring-1 focus:ring-primary-500 transition-all active:bg-gray-50 dark:active:bg-gray-700"
                            :style="!canSelect ? 'opacity:.65; cursor:not-allowed;' : ''">
                            <span x-text="selectedClienteName" class="block truncate"
                                :class="selectedClienteId && !clientesActivos[selectedClienteId] ? 'text-red-600 font-bold' : 'font-medium'"></span>
                            <svg class="w-4 h-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <div x-show="open" @click.away="open = false" x-cloak
                            class="absolute z-[60] mt-1 w-full left-0 bg-white dark:bg-gray-800 border border-gray-300 dark:border-gray-600 rounded-lg shadow-xl max-h-80 overflow-hidden">
                            <div class="p-2 border-b border-gray-200 dark:border-gray-700">
                                <input x-ref="searchInput" x-model="search"
                                    type="text" placeholder="Buscar cliente..."
                                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-md text-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-1 focus:ring-primary-500">
                                <p class="mt-1 px-1 text-[10px] text-gray-500 dark:text-gray-400">
                                    Escribe para buscar entre todos los clientes. Se muestran hasta 20 coincidencias.
                                </p>
                            </div>
                            <div class="max-h-60 overflow-y-auto">
                                <button @click="selectCliente('')" type="button"
                                    class="w-full px-3 py-2 text-left text-sm hover:bg-gray-100 dark:hover:bg-gray-700 dark:text-gray-100"
                                    :class="{ 'bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 font-bold': selectedClienteId === null }">
                                    Todos los clientes
                                </button>
                                <template x-for="[id, nombre] in filteredClientes" :key="id">
                                    <button @click="selectCliente(id)" type="button"
                                        class="w-full px-3 py-2 text-left text-sm hover:bg-gray-100 dark:hover:bg-gray-700 dark:text-gray-100"
                                        :class="{ 'bg-primary-50 dark:bg-primary-900/30 text-primary-600 dark:text-primary-400 font-bold': selectedClienteId == id }">
                                        <span x-text="nombre"
                                            :class="!clientesActivos[id] ? 'text-red-500 font-medium' : ''"></span>
                                    </button>
                                </template>
                                <div x-show="filteredClientes.length === 0"
                                    class="px-3 py-3 text-center text-xs text-gray-500 dark:text-gray-400">
                                    No se encontraron clientes.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                @if(!($this->rutaCerrada ?? false))
                @if($summary)
                <div class="abono-phone-card">
                    <button type="button" wire:click="toggleMobileSummary" class="abono-phone-summary__head">
                        <div
                            class="abono-phone-summary__name {{ (($summary['dias_vencidos'] ?? 0) <= 0) ? 'text-emerald-600' : ((($summary['dias_vencidos'] ?? 0) <= 5) ? 'text-orange-600' : 'text-red-600') }}">
                            {{ $summary['nombre'] }}
                        </div>
                        <svg xmlns="http://www.w3.org/2000/svg" class="abono-phone-summary__toggle h-5 w-5" fill="none"
                            viewBox="0 0 24 24" stroke="currentColor">
                            @if($this->mobileSummaryExpanded)
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
                            @else
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            @endif
                        </svg>
                    </button>
                    <div class="abono-phone-summary__rows">
                        @if($this->mobileSummaryExpanded)
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Dias de Plazo (Term)</span>
                            <span class="abono-phone-summary__value">{{ $summary['dias'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Documento</span>
                            <span class="abono-phone-summary__value">{{ $summary['documento'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Fecha Vencimiento</span>
                            <span
                                class="abono-phone-summary__value {{ !empty($summary['fecha_vencimiento_vencida']) ? 'abono-phone-summary__value--danger' : '' }}">{{ $summary['fecha_vencimiento'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Ultimo Pago</span>
                            <span class="abono-phone-summary__value">{{ $summary['ultimo_pago'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
                            <span class="abono-phone-summary__label">Total abonado</span>
                            <span class="abono-phone-summary__value">S/
                                {{ number_format($summary['total_abonado'], 2) }}</span>
                        </div>
                        <div class="abono-phone-summary__row">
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
                        @endif
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Dias Transcurridos</span>
                            <span class="abono-phone-summary__value">{{ $summary['dias_transcurridos'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Dias vencidos</span>
                            <span
                                class="abono-phone-summary__value {{ ($summary['dias_vencidos'] ?? 0) > 0 ? 'abono-phone-summary__value--danger' : '' }}">{{ $summary['dias_vencidos'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Capital</span>
                            <span class="abono-phone-summary__value">S/
                                {{ number_format($summary['valor_credito'], 2) }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Abonos</span>
                            <span class="abono-phone-summary__value">S/
                                {{ number_format($summary['suma_abonos'], 2) }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Saldo</span>
                            <span class="abono-phone-summary__value">S/ {{ number_format($summary['saldo'], 2) }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Interes %</span>
                            <span
                                class="abono-phone-summary__value">{{ rtrim(rtrim(number_format($summary['porcentaje'], 2, '.', ''), '0'), '.') }}%</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Tipo</span>
                            <span class="abono-phone-summary__value">{{ (int) ($summary['dias'] ?? 0) }} días</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Usuario</span>
                            <span class="abono-phone-summary__value">{{ $summary['usuario_creador'] }}</span>
                        </div>
                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Fecha</span>
                            <span class="abono-phone-summary__value">{{ $summary['fecha_credito'] }}</span>
                        </div>

                        <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                            <span class="abono-phone-summary__label">Entrega</span>
                            <span class="abono-phone-summary__value">{{ $summary['entrega'] ?? 'S/ 0.00' }}</span>
                        </div>
                    </div>
                </div>

                <div class="abono-phone-card abono-phone-payment">
                    <div class="abono-phone-payment-container">
                        @php
                        $montoLabel = $this->getCurrentMobileTipoConcepto() ?: 'Abono';
                        $labelClass = '';
                        if (str_contains(strtolower($montoLabel), 'efectivo')) $labelClass = 'label-efectivo';
                        elseif (str_contains(strtolower($montoLabel), 'yape')) $labelClass = 'label-yape';
                        else $labelClass = 'label-abono';
                        @endphp

                        @php
                        $esModoConcepto = method_exists($this, 'isMobileConceptoAbonoMode') &&
                        $this->isMobileConceptoAbonoMode();
                        $clienteSeleccionado = filled(data_get($this->data, 'id_cliente', $this->cliente_id));
                        $tiposRequiereCliente = method_exists($this, 'getMobileTiposRequiereCliente') ?
                        $this->getMobileTiposRequiereCliente() : [];
                        @endphp

                        <div class="w-full px-1 text-center" style="margin-bottom: 4px;">
                            <span class="abono-phone-address" style="font-size: 18px; font-weight: 800; color: #0369a1; word-break: break-word;">{{ $summary['direccion'] ?? '---' }}</span>
                        </div>

                        <div class="relative w-full flex justify-center">
                            <div x-data="{
                                    open: false,
                                    selected: @entangle('data.conceptosabonos.0.tipo_concepto'),
                                    clienteId: @entangle('data.id_cliente'),
                                    opciones: @js($this->getMobileTipoConceptoOptions()),
                                    requiere: @js($tiposRequiereCliente),
                                    get hasCliente() { return !!this.clienteId; },
                                    select(value) {
                                        if (!this.hasCliente && this.requiere.includes(value)) {
                                            $wire.showMobileMetodoBloqueadoWarning();
                                            return;
                                        }
                                        this.selected = value;
                                        this.open = false;
                                    }
                                }" class="w-full flex justify-center">
                                <button type="button"
                                    class="abono-phone-payment__label {{ $labelClass }} abono-phone-method-btn border-none focus:ring-0"
                                    style="min-width: 160px;" @click="open = true">
                                    <span x-text="opciones[selected] ?? selected ?? 'Efectivo'"></span>
                                    <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd"
                                            d="M5.23 7.21a.75.75 0 011.06.02L10 10.94l3.71-3.71a.75.75 0 111.06 1.06l-4.24 4.25a.75.75 0 01-1.06 0L5.21 8.29a.75.75 0 01.02-1.08z"
                                            clip-rule="evenodd" />
                                    </svg>
                                </button>

                                <div x-cloak x-show="open" class="abono-phone-method-overlay"
                                    @click.self="open = false">
                                    <div class="abono-phone-method-sheet">
                                        <div class="abono-phone-method-head">
                                            <div class="abono-phone-method-title">Métodos de pago</div>
                                            <button type="button" class="abono-phone-method-close"
                                                @click="open = false">Cerrar</button>
                                        </div>
                                        <div class="abono-phone-method-list">
                                            <template x-for="(label, value) in opciones" :key="value">
                                                <button type="button" class="abono-phone-method-item"
                                                    :class="(!hasCliente && requiere.includes(value)) ? 'is-disabled' : (value === selected ? 'is-active' : '')"
                                                    @click="select(value)">
                                                    <span x-text="label"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    @if($esModoConcepto)
                    <div class="mt-2 bg-white dark:bg-gray-800 rounded-2xl border border-slate-200 dark:border-slate-700 shadow-sm p-4 space-y-3">
                        <div class="grid grid-cols-1 gap-3">
                            <div>
                                <label
                                    class="block text-[10px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-widest mb-1">Monto</label>
                                <input type="number" step="0.01" min="0.01"
                                    wire:model.defer="mobileConceptoAbonoForm.monto"
                                    class="w-full border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-sm font-black text-slate-900 dark:text-slate-100 bg-white dark:bg-gray-700 focus:border-primary-500 focus:ring-primary-500"
                                    placeholder="0.00" />
                                @error('mobileConceptoAbonoForm.monto')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label
                                    class="block text-[10px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-widest mb-1">Fecha</label>
                                <input type="date" wire:model.live="mobileConceptoAbonoForm.fecha_concepto"
                                    class="w-full border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-sm font-medium text-slate-800 dark:text-slate-200 bg-white dark:bg-gray-700 focus:border-primary-500 focus:ring-primary-500" />
                            </div>
                            <div>
                                <label
                                    class="block text-[10px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-widest mb-1">Observación</label>
                                <input type="text" wire:model.defer="mobileConceptoAbonoForm.referencia"
                                    class="w-full border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-sm font-medium text-slate-800 dark:text-slate-200 bg-white dark:bg-gray-700 focus:border-primary-500 focus:ring-primary-500"
                                    placeholder="Observación" />
                            </div>
                        </div>
                    </div>
                    <div class="abono-phone-payment__actions-stack">
                        <button type="button" class="abono-phone-payment__pay w-full"
                            x-bind:disabled="isSubmittingAbono"
                            x-on:click.prevent="if (isSubmittingAbono) return; $wire.submitMobileConceptoAbono()"
                            wire:loading.attr="disabled" wire:target="submitMobileConceptoAbono">
                            <span x-show="!isSubmittingAbono">REGISTRAR</span>
                            <span x-cloak x-show="isSubmittingAbono">PROCESANDO...</span>
                        </button>
                    </div>
                    @else
                    <div class="abono-phone-payment__amount">
                        <button type="button" wire:click="decrementMobileAbono"
                            class="abono-phone-payment__circle">-</button>
                        <input type="number" step="0.01" min="0.01" wire:model="data.monto_abono"
                            class="abono-phone-payment__value" />
                        <button type="button" wire:click="incrementMobileAbono"
                            class="abono-phone-payment__circle">+</button>
                    </div>
                    @error('data.monto_abono')
                    <p class="text-sm text-red-600">{{ $message }}</p>
                    @enderror
                    <div class="abono-phone-payment__actions">
                        @php
                        $mobileHistorialUrl = method_exists($this, 'getMobileHistorialUrl') ?
                        $this->getMobileHistorialUrl() : null;
                        $mobileHasCliente = (int) (data_get($this->data, 'id_cliente') ?: ($this->cliente_id ?: 0)) > 0;
                        @endphp
                        @if($mobileHistorialUrl)
                        <a href="{{ $mobileHistorialUrl }}" class="abono-phone-payment__history" title="Historial"
                            wire:navigate>
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                            <span></span>
                        </a>
                        @else
                        <button type="button" class="abono-phone-payment__history" title="Selecciona un cliente"
                            disabled style="opacity: .55; cursor: not-allowed; pointer-events: none;">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                            <span></span>
                        </button>
                        @endif
                        <button type="button" class="abono-phone-payment__pay"
                            x-bind:disabled="isSubmittingAbono || isUploadingComprobante"
                            x-on:click.prevent="if (isSubmittingAbono || isUploadingComprobante) return; $wire.submitMobileAbono()"
                            wire:loading.attr="disabled" wire:target="submitMobileAbono,mobileComprobanteUpload">
                            <span
                                x-show="!isSubmittingAbono">{{ method_exists($this, 'getMobileSubmitLabel') ? $this->getMobileSubmitLabel() : 'PAGAR' }}</span>
                            <span x-cloak x-show="isSubmittingAbono">PROCESANDO...</span>
                        </button>
                        @if($mobileHasCliente)
                        <button type="button" wire:click="showMobileListadoCreditos"
                            class="abono-phone-payment__history" title="Créditos">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.25 8.25h19.5M3 9v9.75A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V9M3 9l2.25-3h13.5L21 9M7.5 15h3" />
                            </svg>
                            <span></span>
                        </button>
                        @else
                        <button type="button" class="abono-phone-payment__history" title="Selecciona un cliente"
                            disabled style="opacity: .55; cursor: not-allowed; pointer-events: none;">
                            <svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24"
                                stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M2.25 8.25h19.5M3 9v9.75A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V9M3 9l2.25-3h13.5L21 9M7.5 15h3" />
                            </svg>
                            <span></span>
                        </button>
                        @endif
                    </div>
                    @endif

                    @if(! $esModoConcepto)
                    @php
                    $switchCount = 1
                    + ($this->shouldShowMobileDevolucionToggle() ? 1 : 0)
                    + ($this->shouldShowMobileSegundoRecorridoToggle() ? 1 : 0);
                    @endphp
                    <div class="abono-phone-switches {{ $switchCount > 1 ? 'abono-phone-switches--double' : '' }}">
                        @if($this->shouldShowMobileDevolucionToggle())
                        <button type="button" wire:click="toggleMobileDevolucion"
                            class="abono-phone-switch-button {{ data_get($this->data, 'es_devolucion') ? 'abono-phone-switch-button--active' : '' }}">
                            <span>Devolución</span>
                            <span class="abono-phone-switch-button__indicator">
                                @if(data_get($this->data, 'es_devolucion'))
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20"
                                    fill="currentColor">
                                    <path fill-rule="evenodd"
                                        d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                        clip-rule="evenodd" />
                                </svg>
                                @endif
                            </span>
                        </button>
                        @endif

                        @if($this->shouldShowMobileSegundoRecorridoToggle())
                        <button type="button" x-on:click.prevent="showSegundoRecorridoModal = true"
                            class="abono-phone-switch-button {{ data_get($this->data, 'activar_segundo_recorrido') ? 'abono-phone-switch-button--active' : '' }}">
                            <span>2do recorrido</span>
                            <span class="abono-phone-switch-button__indicator">
                                @if(data_get($this->data, 'activar_segundo_recorrido'))
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20"
                                    fill="currentColor">
                                    <path fill-rule="evenodd"
                                        d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                        clip-rule="evenodd" />
                                </svg>
                                @endif
                            </span>
                        </button>
                        @endif

                        <button type="button" wire:click="toggleMobileSegundaFecha" title="Segunda fecha"
                            aria-label="Segunda fecha"
                            class="abono-phone-switch-button abono-phone-switch-button--compact {{ data_get($this->data, 'usar_segunda_fecha') ? 'abono-phone-switch-button--active' : '' }}">
                            <span class="abono-phone-switch-button__indicator">
                                @if(data_get($this->data, 'usar_segunda_fecha'))
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" viewBox="0 0 20 20"
                                    fill="currentColor">
                                    <path fill-rule="evenodd"
                                        d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z"
                                        clip-rule="evenodd" />
                                </svg>
                                @endif
                            </span>
                        </button>
                    </div>
                    @endif

                    @if(! $esModoConcepto && data_get($this->data, 'usar_segunda_fecha'))
                    <div class="abono-phone-field">
                        <label for="mobile-segunda-fecha">Segunda Fecha</label>
                        <input id="mobile-segunda-fecha" type="date" wire:model.live="data.segunda_fecha"
                            class="abono-phone-input" />
                        @error('segunda_fecha')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif

                    @if(! $esModoConcepto && $this->shouldShowMobileYapeCompletedFilter())
                    <div class="abono-phone-field">
                        <label class="abono-phone-switch">
                            <input type="checkbox" wire:model.live="data.mostrar_solo_completados">
                            <span class="abono-phone-switch__text">Mostrar solo Yape completados o en exceso</span>
                        </label>
                    </div>
                    @endif

                    @if(! $esModoConcepto && $this->shouldShowMobileYapeSelector())
                    <div class="abono-phone-field">
                        <label for="mobile-yape-name">Nombre Yape del Dia</label>
                        <select id="mobile-yape-name" wire:model.live="data.nombres_yape_del_dia"
                            class="abono-phone-select">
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

                    @if(! $esModoConcepto && $this->shouldShowMobileComprobante())
                    <div class="abono-phone-field"
                        x-data="{ previewComprobanteUrl: @entangle('mobileComprobantePreviewUrl'), initialPreviewComprobanteUrl: @js($this->getMobileComprobanteUrl()), isUploading: false }"
                        x-init="if (!previewComprobanteUrl && initialPreviewComprobanteUrl) previewComprobanteUrl = initialPreviewComprobanteUrl"
                        x-on:livewire-upload-start="isUploading = true; previewComprobanteUrl = null; $dispatch('mobile-comprobante-upload-state', { uploading: true })"
                        x-on:livewire-upload-finish="isUploading = false; $dispatch('mobile-comprobante-upload-state', { uploading: false })"
                        x-on:livewire-upload-error="isUploading = false; $dispatch('mobile-comprobante-upload-state', { uploading: false })">
                        <label for="mobile-comprobante">Comprobante</label>
                        <div class="abono-phone-upload" x-bind:class="{ 'hidden': isUploading }">
                            <label for="mobile-comprobante" class="abono-phone-upload__trigger">
                                <span class="abono-phone-upload__icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none"
                                        viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M3 16l5-5a2 2 0 012.828 0L16 16m-2-2l1-1a2 2 0 012.828 0L21 16m-6-10h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </span>
                                <span class="abono-phone-upload__text">
                                    <span class="abono-phone-upload__title" x-text="previewComprobanteUrl ? 'Cambiar imagen' : 'Seleccionar imagen'"></span>
                                    <span class="abono-phone-upload__hint">PNG o JPG</span>
                                </span>
                            </label>
                            <input id="mobile-comprobante" type="file" accept="image/png,image/jpeg,image/jpg"
                                x-ref="mobileComprobanteInput" wire:model="mobileComprobanteUpload">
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
                            <button type="button" class="abono-phone-preview-remove" x-on:click="
                                        previewComprobanteUrl = null;
                                        isUploading = false;
                                        $dispatch('mobile-comprobante-upload-state', { uploading: false });
                                        $refs.mobileComprobanteInput.value = '';
                                        $wire.clearMobileComprobante();
                                    ">
                                x
                            </button>
                            <img x-bind:src="previewComprobanteUrl" alt="Comprobante actual"
                                class="abono-phone-preview">
                        </div>
                        @error('data.conceptosabonos.0.foto_comprobante')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif
                </div>

                @if(! $esModoConcepto)
                <div class="abono-phone-card">
                    <div class="abono-phone-comments">Comentarios</div>
                    <div class="abono-phone-comments-panel">
                        <div class="abono-phone-field">
                            <textarea id="mobile-observaciones" wire:model.defer="data.conceptosabonos.0.referencia"
                                class="abono-phone-textarea"
                                placeholder="Escribe un comentario u observacion"></textarea>
                            @error('data.conceptosabonos.0.referencia')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
                @endif
                @endif

                <div x-cloak x-show="showSegundoRecorridoModal" x-transition.opacity class="abono-phone-modal"
                    x-on:click.self="showSegundoRecorridoModal = false"
                    x-on:keydown.escape.window="showSegundoRecorridoModal = false">
                    <div class="abono-phone-modal__card">
                        <div class="abono-phone-modal__title">Confirmar 2do recorrido</div>
                        <div class="abono-phone-modal__text">
                            {{ data_get($this->data, 'activar_segundo_recorrido') ? 'Se desactivará el segundo recorrido para este crédito.' : 'Se activará el segundo recorrido para este crédito.' }}
                        </div>
                        <div class="abono-phone-modal__actions">
                            <button type="button" class="abono-phone-modal__button abono-phone-modal__button--cancel"
                                x-on:click="showSegundoRecorridoModal = false">
                                Cancelar
                            </button>
                            <button type="button" class="abono-phone-modal__button abono-phone-modal__button--confirm"
                                x-on:click="$wire.confirmToggleMobileSegundoRecorrido(); showSegundoRecorridoModal = false">
                                Confirmar
                            </button>
                        </div>
                    </div>
                </div>

                <div class="abono-phone-actions">
                    <x-filament::form.actions :actions="$this->getCachedFormActions()"
                        :full-width="$this->hasFullWidthFormActions()" />
                </div>
                @endif
            </div>

            {{-- Listado de Abonos al final de la vista responsive --}}
            @if($this->showListadoMobile)
            @php
            $mobileListadoTab = $this->mobileListadoTab ?? 'abonos';
            $mobileHasCliente = (int) (data_get($this->data, 'id_cliente') ?: ($this->cliente_id ?: 0)) > 0;
            $abonosRecords = $mobileListadoTab === 'abonos' ? $this->getMobileAbonosList() : collect();
            $creditosRecords = $mobileListadoTab === 'creditos' ? $this->getMobileCreditosList() : collect();
            @endphp

            <div class="mt-4 px-4 pb-24" x-transition>
                <div id="abonos-creditos-anchor"></div>
                <!-- Filtro de fecha antes del listado (Tradicional) -->
                @if($mobileListadoTab === 'abonos')
                <div class="mb-6">
                    <div class="relative w-full" x-data="{ open: false }">
                        <button @click="open = !open" type="button"
                            class="w-full flex items-center justify-center gap-2 px-3 py-3 border border-gray-300 dark:border-gray-600 rounded-lg bg-white dark:bg-gray-800 shadow-sm text-sm text-gray-900 dark:text-gray-100 hover:bg-gray-50 dark:hover:bg-gray-700 transition-all active:scale-95">
                            <svg class="w-4 h-4 text-primary-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            <span class="text-[12px] font-black uppercase tracking-widest text-slate-600 dark:text-slate-400">
                                {{ $fechaDesde ? \Carbon\Carbon::parse($fechaDesde)->format('d M Y') : 'Inicio' }} -
                                {{ $fechaHasta ? \Carbon\Carbon::parse($fechaHasta)->format('d M Y') : 'Fin' }}
                            </span>
                        </button>

                        <div x-show="open" @click.away="open = false" x-cloak
                            class="absolute top-full left-0 z-[60] mt-2 w-full rounded-2xl shadow-2xl bg-white dark:bg-gray-800 ring-1 ring-black ring-opacity-5 p-5 space-y-4 border border-gray-100 dark:border-gray-700">
                            <div>
                                <label
                                    class="block text-[10px] font-black text-gray-400 dark:text-gray-500 uppercase tracking-widest mb-2">Seleccionar
                                    Período:</label>
                                <select wire:model.live="periodoSeleccionado"
                                    class="w-full border-gray-300 dark:border-gray-600 rounded-xl shadow-sm bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 text-sm focus:ring-primary-500 focus:border-primary-500">
                                    <option value="hoy">Hoy</option>
                                    <option value="ayer">Ayer</option>
                                    <option value="semana_actual">Esta semana</option>
                                    <option value="semana_anterior">Semana pasada</option>
                                    <option value="ultimas_2_semanas">Últimas 2 semanas</option>
                                    <option value="mes_actual">Este mes</option>
                                    <option value="mes_anterior">Mes pasado</option>
                                    <option value="personalizado">Personalizado</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <span class="text-[9px] font-bold text-gray-400 dark:text-gray-500 uppercase ml-1">Desde</span>
                                    <input type="date" wire:model.live="fechaDesde"
                                        class="w-full border-gray-300 dark:border-gray-600 rounded-xl text-xs bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-primary-500" />
                                </div>
                                <div class="space-y-1">
                                    <span class="text-[9px] font-bold text-gray-400 dark:text-gray-500 uppercase ml-1">Hasta</span>
                                    <input type="date" wire:model.live="fechaHasta"
                                        class="w-full border-gray-300 dark:border-gray-600 rounded-xl text-xs bg-white dark:bg-gray-700 text-gray-900 dark:text-gray-100 focus:ring-primary-500" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-[13px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-widest">
                        {{ $mobileListadoTab === 'creditos' ? 'Listado de Créditos' : 'Listado de Abonos' }}
                    </h2>
                    <div class="flex items-center gap-2">
                        <button type="button" wire:click="showMobileListadoAbonos"
                            class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest {{ $mobileListadoTab === 'abonos' ? 'bg-primary-600 text-white' : 'bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-slate-600 dark:text-slate-400' }}">
                            Abonos
                        </button>
                        <button type="button" wire:click="showMobileListadoCreditos" @if(! $mobileHasCliente) disabled
                            @endif
                            class="px-3 py-1.5 rounded-lg text-[10px] font-black uppercase tracking-widest {{ $mobileListadoTab === 'creditos' ? 'bg-primary-600 text-white' : 'bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-slate-600 dark:text-slate-400' }}"
                            style="{{ ! $mobileHasCliente ? 'opacity: .55; cursor: not-allowed; pointer-events: none;' : '' }}">
                            Créditos
                        </button>
                    </div>
                </div>

                @if($mobileListadoTab === 'abonos')
                <div
                    class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm dark:border-slate-700 dark:bg-gray-800">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-primary-50 text-primary-600 dark:bg-primary-900/30 dark:text-primary-300">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <label for="mobile-abonos-per-page"
                                class="block truncate text-xs font-bold text-slate-800 dark:text-slate-100">
                                Mostrar abonos
                            </label>
                            <p class="truncate text-[10px] text-slate-500 dark:text-slate-400">
                                Del filtro seleccionado
                            </p>
                        </div>
                    </div>
                    <div class="relative shrink-0">
                        <select id="mobile-abonos-per-page" wire:model.live="mobileAbonosPerPage"
                            class="w-40 max-w-[44vw] appearance-none rounded-lg border border-slate-300 bg-slate-50 py-2 pl-2.5 pr-8 text-xs font-semibold text-slate-700 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-600 dark:bg-gray-700 dark:text-slate-100">
                            <option value="20">20 por página</option>
                            <option value="all">Todos los filtrados</option>
                        </select>
                        <svg class="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500 dark:text-slate-300"
                            viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path fill-rule="evenodd"
                                d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.09 1.032l-4.25 4.5a.75.75 0 01-1.09 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                                clip-rule="evenodd" />
                        </svg>
                    </div>
                </div>
                @endif

                <div class="space-y-4">
                    @if($mobileListadoTab === 'creditos')
                    @once
                    <style>
                        .abonos-creditos-responsive .credito-item {
                            background: white;
                            margin-bottom: 0.75rem;
                            border-radius: 12px;
                            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
                            overflow: hidden;
                            border-left: 4px solid transparent;
                        }

                        .abonos-creditos-responsive .credito-header {
                            background: #f8f9fa;
                            border-bottom: 1px solid #e9ecef;
                            padding: 0.75rem 1rem;
                            display: flex;
                            justify-content: space-between;
                            align-items: center;
                        }

                        .abonos-creditos-responsive .credito-cliente {
                            font-weight: 600;
                            font-size: 0.9rem;
                            color: #2c3e50;
                            max-width: 60%;
                            overflow: hidden;
                            text-overflow: ellipsis;
                            white-space: nowrap;
                        }

                        .abonos-creditos-responsive .credito-estado {
                            font-size: 0.75rem;
                            font-weight: 600;
                            padding: 0.25rem 0.5rem;
                            border-radius: 9999px;
                        }

                        .abonos-creditos-responsive .estado-activo {
                            background-color: #d4edda;
                            color: #155724;
                        }

                        .abonos-creditos-responsive .estado-pagado {
                            background-color: #f8d7da;
                            color: #721c24;
                        }

                        .abonos-creditos-responsive .credito-body {
                            padding: 0.75rem 1rem;
                        }

                        .abonos-creditos-responsive .credito-detalle {
                            background: #f8f9fa;
                            padding: 0.5rem;
                            border-radius: 6px;
                            font-size: 0.8rem;
                            margin-top: 0.5rem;
                            color: #6c757d;
                        }

                        .abonos-creditos-responsive .credito-actions {
                            display: flex;
                            gap: 0.5rem;
                            margin-top: 0.75rem;
                            padding-top: 0.75rem;
                            border-top: 1px solid #e9ecef;
                        }

                        .abonos-creditos-responsive .credito-action-btn {
                            flex: 1;
                            padding: 0.5rem;
                            border-radius: 6px;
                            text-align: center;
                            font-size: 0.8rem;
                            font-weight: 600;
                            text-decoration: none;
                            transition: all 0.2s;
                        }

                        .abonos-creditos-responsive .btn-primary {
                            background-color: #3b82f6;
                            color: white;
                        }

                        .abonos-creditos-responsive .btn-secondary {
                            background-color: #6b7280;
                            color: white;
                        }
                    </style>
                    @endonce

                    <div class="abonos-creditos-responsive">
                    @forelse($creditosRecords as $record)
                    @php
                    $estadoActivo = (float) ($record->saldo_actual ?? 0) > 0;
                    $vencida = !empty($record->fecha_vencimiento)
                    && now()->gt($record->fecha_vencimiento)
                    && (float) ($record->saldo_actual ?? 0) > 0;
                    $cuotaMostrar = $record->es_adicional ? (float) ($record->porcentaje_interes ?? 0) : (float)
                    ($record->valor_cuota ?? 0);
                    $diasTranscurridos = !empty($record->fecha_credito)
                    ? \Carbon\Carbon::parse($record->fecha_credito)->diffInDays(now())
                    : 0;
                    $diasVencidos = ($vencida && !empty($record->fecha_vencimiento))
                    ? \Carbon\Carbon::parse($record->fecha_vencimiento)->startOfDay()->diffInDays(now()->startOfDay())
                    : 0;
                    $diasPlazo = is_numeric($record->dias_plazo ?? null) ? (int) $record->dias_plazo : null;
                    $abonosSum = (float) (data_get($record, 'suma_abonos') ?? data_get($record, 'abonos_sum_monto_abono') ?? 0);
                    $puedeEditar = auth()->user()?->can('Actualizar Creditos') ?? false;
                    @endphp

                    <div class="credito-item" style="border-left-color: {{ $estadoActivo ? '#3b82f6' : '#f97316' }};">
                        <div class="credito-header">
                            <div class="credito-cliente">
                                <div>{{ $record->cliente->nombre_completo ?? 'Sin cliente' }}</div>
                            </div>
                            <div class="credito-estado {{ $estadoActivo ? 'estado-activo' : 'estado-pagado' }}">
                                {{ $estadoActivo ? 'ACTIVO' : 'PAGADO' }}
                            </div>
                        </div>

                        <div class="credito-body">
                            @php
                            $entregaStr = $record->conceptosCredito->map(fn($c) => "{$c->tipo_concepto}: S/ " . number_format($c->monto, 2))->join(' | ');
                            $saldoMostrar = $this->calculateDisplayedSaldo($record);
                            @endphp

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Días Transcurridos</span>
                                <span class="abono-phone-summary__value">{{ $diasTranscurridos }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Días vencidos</span>
                                <span class="abono-phone-summary__value {{ $diasVencidos > 0 ? 'abono-phone-summary__value--danger' : '' }}">{{ $diasVencidos }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Capital</span>
                                <span class="abono-phone-summary__value">S/ {{ number_format((float) ($record->valor_credito ?? 0), 2) }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Abonos</span>
                                <span class="abono-phone-summary__value">S/ {{ number_format($abonosSum, 2) }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Saldo</span>
                                <span class="abono-phone-summary__value">S/ {{ number_format($saldoMostrar, 2) }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Interes %</span>
                                <span class="abono-phone-summary__value">{{ number_format((float) ($record->porcentaje_interes ?? 0)) }}%</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Tipo</span>
                                <span class="abono-phone-summary__value">{{ $diasPlazo ? ($diasPlazo . ' días') : '---' }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Usuario</span>
                                <span class="abono-phone-summary__value">{{ optional($record->usuarioCreador)->name ?? '---' }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Fecha</span>
                                <span class="abono-phone-summary__value">{{ optional($record->fecha_credito)->format('d/m/Y') ?: '-' }}</span>
                            </div>

                            <div class="abono-phone-summary__row abono-phone-summary__row--compact">
                                <span class="abono-phone-summary__label">Entrega</span>
                                <span class="abono-phone-summary__value">{{ $entregaStr ?: '---' }}</span>
                            </div>

                            <div class="credito-actions">
                                {{--
                                @if($puedeEditar)
                                <a href="{{ \App\Filament\Resources\CreditosResource::getUrl('edit', ['record' => $record->id_credito]) }}"
                                    class="credito-action-btn btn-secondary" wire:navigate>
                                    Editar
                                </a>
                                @endif
                                --}}
                                <a href="{{ route('filament.resources.creditos.historial-credito', ['credito' => $record->id_credito]) }}"
                                    class="credito-action-btn btn-primary" wire:navigate>
                                    Ver Historial
                                </a>
                            </div>
                        </div>
                    </div>
                    @empty
                    <div
                        class="flex flex-col items-center justify-center py-12 bg-white dark:bg-gray-800 rounded-3xl border-2 border-dashed border-slate-100 dark:border-slate-700">
                            <div class="text-[11px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-widest">Sin créditos
                            </div>
                    </div>
                    @endforelse
                    </div>
                    @else
                    @forelse($abonosRecords as $record)
                    @php
                    $esDevolucion = (bool) $record->es_devolucion;
                    $conceptos = $record->conceptosabonos ?? collect();
                    $primerConcepto = $conceptos->first();
                    $credito = $record->credito ?? null;
                    $fmtMoney = function ($value) {
                    if ($this instanceof \App\Filament\Resources\AbonosResource\Pages\EditAbonos) {
                    $formatted = number_format((float) $value, 2, '.', ',');
                    $formatted = rtrim(rtrim($formatted, '0'), '.');
                    return $formatted === '' ? '0' : $formatted;
                    }

                    return number_format((float) $value, 2);
                    };

                    $formaPago = $credito?->tipoPago?->nombre ?? '---';
                    @endphp
                    <div
                        class="bg-white dark:bg-gray-800 rounded-xl shadow-md border border-gray-200 dark:border-gray-700 overflow-hidden transition-all active:scale-[0.99]">
                        <!-- Cabecera de la tarjeta -->
                        <div class="px-4 py-2.5 border-b border-gray-100 dark:border-gray-700 flex justify-between items-center">
                            <div class="text-[14px] font-black text-slate-800 dark:text-slate-100 tracking-tight">
                                {{ $record->cliente->nombre_completo ?? 'Cliente' }}
                            </div>
                            <span
                                class="text-[9px] font-black px-2 py-0.5 rounded {{ $esDevolucion ? 'bg-rose-500' : 'bg-emerald-500' }} text-white uppercase tracking-widest">
                                {{ $esDevolucion ? 'DEVOLUCIÓN' : 'ABONO' }}
                            </span>
                        </div>

                        <!-- Cuerpo con cuadrícula de datos (Ultra Compacto) -->
                        <div class="p-2 grid grid-cols-2 gap-y-1 gap-x-4">
                            <div class="flex flex-col">
                                <span
                                    class="text-[8px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest leading-none">FECHA</span>
                                <div class="text-[11px] font-black text-slate-800 dark:text-slate-100 leading-tight">
                                    {{ $record->fecha_pago->format('d/m/Y H:i') }}
                                </div>
                            </div>
                            <div class="flex flex-col text-right">
                                <span
                                    class="text-[8px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest leading-none">USUARIO</span>
                                <div class="text-[11px] font-black text-slate-800 dark:text-slate-100 leading-tight">
                                    {{ $record->usuario->name ?? '---' }}
                                </div>
                            </div>

                            <div class="flex flex-col">
                                <span
                                    class="text-[8px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest leading-none">FORMA
                                    DE PAGO</span>
                                <div class="text-[11px] font-black text-slate-800 dark:text-slate-100 leading-tight">{{ $formaPago }}</div>
                            </div>
                            <div class="flex flex-col text-right">
                                <span
                                    class="text-[8px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest leading-none">CANTIDAD</span>
                                <div class="text-[11px] font-black text-slate-800 dark:text-slate-100 leading-tight">S/
                                    {{ $fmtMoney($record->monto_abono) }}
                                </div>
                            </div>

                            <div class="flex flex-col">
                                <span
                                    class="text-[8px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest leading-none">DETALLE</span>
                                <div class="text-[11px] font-black text-slate-800 dark:text-slate-100 leading-tight">
                                    {{ $primerConcepto?->tipo_concepto ?? 'Efectivo' }}
                                </div>
                            </div>
                            <div class="flex flex-col text-right">
                                <span
                                    class="text-[8px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-widest leading-none">MONTO</span>
                                <div class="text-[11px] font-black text-slate-800 dark:text-slate-100 leading-tight">S/
                                    {{ $fmtMoney($record->monto_abono) }}
                                </div>
                            </div>
                        </div>

                        <!-- Botones de acción -->
                        <div class="px-2 pb-2 flex gap-1">
                            @if($record->id_credito)
                            <a href="{{ route('filament.resources.creditos.historial-credito', ['credito' => $record->id_credito]) }}"
                                class="flex-1 py-1.5 bg-slate-500 text-white text-[9px] font-black rounded-md text-center uppercase tracking-widest shadow-sm active:bg-slate-600 transition-all">
                                HISTORIAL
                            </a>
                            @endif
                            @can('view', $record)
                            @php
                            $comprobante = null;
                            if($conceptos && $conceptos->count()) {
                            $comprobante = $conceptos->first(function($c){ return !empty($c->foto_comprobante); });
                            }
                            @endphp
                            @if($comprobante)
                            <button type="button" wire:click="openComprobanteModal({{ $record->id_abono }})"
                                class="flex-1 py-1.5 bg-sky-500 text-white text-[9px] font-black rounded-md text-center uppercase tracking-widest shadow-sm active:bg-sky-600 transition-all">
                                FOTOS
                            </button>
                            @endif
                            @endcan
                            @can('update', $record)
                            <button type="button" wire:click="editMobileAbono({{ $record->id_abono }})"
                                class="flex-1 py-1.5 bg-blue-600 text-white text-[9px] font-black rounded-md text-center uppercase tracking-widest shadow-sm active:bg-blue-700 transition-all">
                                EDITAR
                            </button>
                            @endcan
                            @can('delete', $record)
                            <button type="button" wire:click="openDeleteModal({{ $record->id_abono }})"
                                class="flex-1 py-1.5 bg-rose-600 text-white text-[9px] font-black rounded-md text-center uppercase tracking-widest shadow-sm active:bg-rose-700 transition-all">
                                ELIMINAR
                            </button>
                            @endcan
                        </div>
                    </div>
                    @empty
                    <div
                        class="flex flex-col items-center justify-center py-12 bg-white dark:bg-gray-800 rounded-3xl border-2 border-dashed border-slate-100 dark:border-slate-700">
                        <div class="text-4xl mb-2 opacity-20">💸</div>
                        <div class="text-[11px] font-black text-slate-400 dark:text-slate-500 uppercase tracking-widest">Sin registros</div>
                    </div>
                    @endforelse
                    @if($mobileListadoTab === 'abonos' && method_exists($abonosRecords, 'links') && $abonosRecords->hasPages())
                    <div class="pt-2">
                        {{ $abonosRecords->links() }}
                    </div>
                    @endif
                    @endif
                </div>
            </div>
            @endif

            @if($this->viewerOpen)
            <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black bg-opacity-50" wire:ignore>
                <div class="bg-white dark:bg-gray-800 rounded-lg shadow-xl w-full max-w-3xl p-4">
                    <div x-data="{
                        items: @js($this->viewerItems),
                        index: {{ $this->viewerIndex }},
                        prev() { if (this.index > 0) this.index--; },
                        next() { if (this.index < this.items.length - 1) this.index++; }
                    }" class="space-y-4">
                        <div class="flex justify-between items-center mb-2">
                            <button type="button" @click="prev" :disabled="index === 0"
                                class="px-3 py-2 bg-blue-600 text-white text-sm rounded disabled:bg-gray-300 dark:disabled:bg-gray-700">Anterior</button>
                            <span class="text-sm font-semibold dark:text-gray-200">Comprobante <span x-text="index+1"></span> de <span
                                    x-text="items.length"></span></span>
                            <button type="button" @click="next" :disabled="index === items.length - 1"
                                class="px-3 py-2 bg-blue-600 text-white text-sm rounded disabled:bg-gray-300 dark:disabled:bg-gray-700">Siguiente</button>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-xs p-2 bg-gray-50 dark:bg-gray-900 rounded">
                            <div>
                                <p class="font-medium text-gray-500 dark:text-gray-400">Usuario</p>
                                <p x-text="items[index].usuario" class="dark:text-gray-300"></p>
                                <p class="font-medium text-gray-500 dark:text-gray-400 mt-2">Cliente</p>
                                <p x-text="items[index].cliente" class="dark:text-gray-300"></p>
                            </div>
                            <div>
                                <p class="font-medium text-gray-500 dark:text-gray-400">Fecha</p>
                                <p x-text="items[index].fecha" class="dark:text-gray-300"></p>
                                <p class="font-medium text-gray-500 dark:text-gray-400 mt-2">Nombre Yape</p>
                                <p x-text="items[index].yape_nombre" class="text-red-600 dark:text-red-400 font-bold"></p>
                            </div>
                            <div>
                                <p class="font-medium text-gray-500 dark:text-gray-400">Métodos de pago</p>
                                <p x-text="items[index].metodos" class="dark:text-gray-300"></p>
                                <p class="font-medium text-gray-500 dark:text-gray-400">Monto</p>
                                <p class="dark:text-gray-300">S/ <span x-text="items[index].monto"></span></p>
                            </div>
                        </div>
                        <template x-if="items[index].url">
                            <div class="flex justify-center">
                                <img :src="items[index].url" class="rounded max-h-[290px] object-contain cursor-pointer"
                                    @click="window.open(items[index].url, '_blank')">
                            </div>
                        </template>
                        <template x-if="!items[index].url">
                            <p class="text-center text-gray-400 dark:text-gray-500">No hay comprobante disponible</p>
                        </template>
                    </div>
                    <div class="mt-4 flex justify-end gap-2">
                        <button class="px-3 py-2 bg-gray-200 dark:bg-gray-700 dark:text-gray-200 rounded" wire:click="closeComprobanteModal">Cerrar</button>
                    </div>
                </div>
            </div>
            @endif

            @if($this->confirmDeleteOpen)
            <div class="abono-phone-modal" wire:ignore.self>
                <div class="abono-phone-modal__card">
                    <div class="abono-phone-modal__title">Confirmar eliminación</div>
                    <div class="abono-phone-modal__text">¿Seguro que deseas eliminar este abono? Esta acción no se puede
                        deshacer.</div>
                    <div class="abono-phone-modal__actions">
                        <button type="button" class="abono-phone-modal__button abono-phone-modal__button--cancel"
                            wire:click="closeDeleteModal">Cancelar</button>
                        <button type="button" class="abono-phone-modal__button abono-phone-modal__button--confirm"
                            wire:click="confirmDelete">Eliminar</button>
                    </div>
                </div>
            </div>
            @endif
        </div>

        <div class="abono-create-desktop">
            <div>
                {{ $this->form }}

                <div class="mt-6">
                    <x-filament::form.actions :actions="$this->getCachedFormActions()"
                        :full-width="$this->hasFullWidthFormActions()" />
                </div>
            </div>
        </div>
    </x-filament::form>
</x-filament::page>
