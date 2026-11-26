<?php

namespace App\Filament\Resources\PagosAlquilerResource\Pages;

use App\Filament\Resources\PagosAlquilerResource;
use App\Models\LogActividad;
use App\Models\Alquiler;
use App\Models\PagoAlquiler;
use Filament\Pages\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Gate;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\TemporaryUploadedFile;

class CreatePagosAlquiler extends CreateRecord
{
    protected static string $resource = PagosAlquilerResource::class;

    protected static string $view = 'filament.pages.create-pago-alquiler';

    public function getView(): string
    {
        if (! \App\Filament\Resources\PagosAlquilerResource::shouldUseResponsiveMobileView()) {
            return 'filament::resources.pages.create-record';
        }

        return static::$view;
    }

    public ?int $currentRutaId = null;
    public ?int $selectedAlquilerId = null;
    public array $pagosMensuales = [];
    public array $detallesPagos = [];
    public ?array $garantiaData = null;
    public ?array $impuestoData = null;
    public float $totalAbonos = 0;
    public float $totalGenerado = 0;
    public ?int $mobileEditingPagoId = null;
    public string $mobileListadoTab = 'abonos';
    public string $mobilePeriodoSeleccionado = 'hoy';
    public string $mobileTipoFecha = 'created_at';
    public string $mobileDesde = '';
    public string $mobileHasta = '';
    public bool $mobileFiltrarAlquilerSeleccionado = false;
    public bool $mobileViewerOpen = false;
    public array $mobileViewerItems = [];
    public bool $mobileConfirmDeleteOpen = false;
    public ?int $mobilePagoAEliminarId = null;
    public $mobileFoto1Upload = null;
    public $mobileFoto2Upload = null;
    public $mobileFoto3Upload = null;
    public array $mobileExistingFotoPaths = [];
    public bool $mobileCreateInProgress = false;
    public bool $mobileSaveInProgress = false;

    /**
     * Determina si el impuesto aplica para un mes específico.
     * Usa los campos del alquiler (aplica_impuesto_formal e impuesto_aplica_desde)
     * como fuente de verdad.
     */
    private function impuestoAplicaParaMes($alquiler, Carbon $fechaMes): bool
    {
        if ((int) ($alquiler->tipo_alquiler ?? 0) !== 1) {
            return false;
        }

        if (!(bool) ($alquiler->aplica_impuesto_formal ?? false)) {
            return false;
        }

        $aplicaDesde = $alquiler->impuesto_aplica_desde
            ? Carbon::parse($alquiler->impuesto_aplica_desde)->startOfMonth()
            : null;

        if ($aplicaDesde && $fechaMes->copy()->startOfMonth()->lt($aplicaDesde)) {
            return false;
        }

        return true;
    }

    /**
     * Calcula el impuesto generado en un mes (sobre el precio mensual completo).
     */
    private function calcularImpuestoDelMes($alquiler, Carbon $fechaMes): float
    {
        if (!$this->impuestoAplicaParaMes($alquiler, $fechaMes)) {
            return 0.0;
        }

        $porcentaje = $alquiler->obtenerPorcentajeImpuestoParaMes($fechaMes);
        if ($porcentaje <= 0) {
            $porcentaje = (float) ($alquiler->porcentaje_impuesto_formal ?? 0);
        }
        if ($porcentaje <= 0) {
            return 0.0;
        }

        $precioMensualCompleto = $alquiler->obtenerPrecioMensualParaMes($fechaMes);

        return round(($precioMensualCompleto * $porcentaje) / 100, 2);
    }

    /**
     * Determina si el impuesto de un mes ya es exigible (cobrable),
     * es decir, si ya pasó el mes siguiente al mes evaluado.
     */
    private function calcularImpuestoExigibleDelMes($alquiler, Carbon $fechaMes, Carbon $fechaActual): float
    {
        if (!$this->impuestoAplicaParaMes($alquiler, $fechaMes)) {
            return 0.0;
        }

        $fechaReferencia = $fechaActual->copy()->startOfMonth();
        $mesCobro = $fechaMes->copy()->startOfMonth()->addMonth();

        if (!$mesCobro->lte($fechaReferencia)) {
            return 0.0;
        }

        return $this->calcularImpuestoDelMes($alquiler, $fechaMes);
    }

    protected function obtenerEstadoRegistroAbono(?int $excludePagoId = null): array
    {
        $esImpuesto = (bool) (data_get($this->data, 'es_impuesto') ?? false);
        if (!$esImpuesto) {
            return [
                'bloquear' => false,
                'mensaje' => null,
            ];
        }

        $alquilerId = (int) (data_get($this->data, 'id_alquiler') ?? 0);
        $mes = (int) (data_get($this->data, 'mes_correspondiente') ?? 0);
        $anio = (int) (data_get($this->data, 'ano_correspondiente') ?? 0);

        if ($alquilerId <= 0 || $mes <= 0 || $anio <= 0) {
            return [
                'bloquear' => true,
                'mensaje' => 'Selecciona un alquiler y un período válido para registrar el impuesto.',
            ];
        }

        $alquiler = Alquiler::find($alquilerId);
        $fechaMes = Carbon::createFromDate($anio, $mes, 1);
        $totalImpuesto = $this->calcularImpuestoDelMes($alquiler, $fechaMes);
        $pagadoImpuesto = $alquiler
            ? (float) PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
                ->where('tipo_pago', 'impuesto')
                ->where('mes_correspondiente', $fechaMes->month)
                ->where('ano_correspondiente', $fechaMes->year)
                ->when($excludePagoId, fn ($q) => $q->where('id_pago_alquiler', '!=', $excludePagoId))
                ->sum('monto_pagado')
            : 0;
        $deudaImpuesto = max($totalImpuesto - $pagadoImpuesto, 0);

        if (!$alquiler || $totalImpuesto <= 0) {
            return [
                'bloquear' => true,
                'mensaje' => 'No hay impuesto pendiente para el período seleccionado.',
            ];
        }

        if ($deudaImpuesto <= 0) {
            return [
                'bloquear' => true,
                'mensaje' => 'El impuesto del período seleccionado ya fue cubierto.',
            ];
        }

        return [
            'bloquear' => false,
            'mensaje' => null,
        ];
    }

    public function debeBloquearBotonRegistroAbono(): bool
    {
        return (bool) ($this->obtenerEstadoRegistroAbono($this->mobileEditingPagoId)['bloquear'] ?? false);
    }

    public function getMensajeBloqueoRegistroAbonoProperty(): ?string
    {
        return $this->obtenerEstadoRegistroAbono($this->mobileEditingPagoId)['mensaje'] ?? null;
    }

    protected function resetMobileFormToDefaults(bool $keepFechaPago = false): void
    {
        if (! $keepFechaPago) {
            data_set($this->data, 'fecha_pago', now()->format('Y-m-d'));
        }
        data_set($this->data, 'id_alquiler', null);
        data_set($this->data, 'metodo_pago', 'efectivo');
        data_set($this->data, 'monto_pagado', 0);
        data_set($this->data, 'mes_correspondiente', (int) now()->month);
        data_set($this->data, 'ano_correspondiente', (int) now()->year);
        data_set($this->data, 'referencia_pago', '');
        data_set($this->data, 'observaciones', '');
        data_set($this->data, 'cuenta_bancaria_nombre', '');
        data_set($this->data, 'cuenta_bancaria_numero', '');
        data_set($this->data, 'es_garantia', false);
        data_set($this->data, 'es_impuesto', false);
        data_set($this->data, 'tipo_pago', 'alquiler');

        $this->mobileEditingPagoId = null;
        $this->mobileFoto1Upload = null;
        $this->mobileFoto2Upload = null;
        $this->mobileFoto3Upload = null;
        $this->mobileExistingFotoPaths = [];
    }

    protected function clearSelectedAlquilerSessionAndState(): void
    {
        session()->forget('pa_create_selected_alquiler_id');

        data_set($this->data, 'id_alquiler', null);
        $this->selectedAlquilerId = null;
        $this->mobileFiltrarAlquilerSeleccionado = false;
        $this->mobileEditingPagoId = null;

        $this->pagosMensuales = [];
        $this->detallesPagos = [];
        $this->garantiaData = null;
        $this->impuestoData = null;
        $this->totalAbonos = 0;
        $this->totalGenerado = 0;
    }

    protected function resetMobileEditContext(): void
    {
        $this->mobileViewerOpen = false;
        $this->mobileViewerItems = [];
        $this->mobileConfirmDeleteOpen = false;
        $this->mobilePagoAEliminarId = null;
        $this->mobileEditingPagoId = null;

        $this->resetMobileFormToDefaults();
        $this->clearSelectedAlquilerSessionAndState();
    }

    protected function getTitle(): string
    {
        return $this->mobileEditingPagoId ? 'Editar Pago Alquiler' : 'Crear Pago Alquiler';
    }

    protected function getHeading(): string
    {
        return $this->mobileEditingPagoId ? 'Editar Pago Alquiler' : 'Crear Pago Alquiler';
    }

    protected function isMobileUserAgentRequest(): bool
    {
        $ua = request()->userAgent();
        return is_string($ua) && preg_match('/Mobile|Android|iPhone|iPad|iPod/i', $ua);
    }

    public function mount(): void
    {
        parent::mount();

        $this->currentRutaId = Session::get('selected_ruta_id');

        $this->initMobileDefaults();

        $sessionAlquilerId = session()->pull('pa_create_selected_alquiler_id');
        if (is_numeric($sessionAlquilerId) && (int) $sessionAlquilerId > 0 && !data_get($this->data, 'id_alquiler')) {
            data_set($this->data, 'id_alquiler', (int) $sessionAlquilerId);
            $this->handleAlquilerChanged((int) $sessionAlquilerId);
        }
    }

    public function initMobileDefaults(): void
    {
        $rawFecha = data_get($this->data, 'fecha_pago');
        if ($rawFecha) {
            data_set($this->data, 'fecha_pago', Carbon::parse($rawFecha)->format('Y-m-d'));
        } else {
            data_set($this->data, 'fecha_pago', now()->format('Y-m-d'));
        }
        if (!data_get($this->data, 'metodo_pago')) {
            data_set($this->data, 'metodo_pago', 'efectivo');
        }
        if (!data_get($this->data, 'mes_correspondiente')) {
            data_set($this->data, 'mes_correspondiente', (int) now()->month);
        }
        if (!data_get($this->data, 'ano_correspondiente')) {
            data_set($this->data, 'ano_correspondiente', (int) now()->year);
        }
        if (!data_get($this->data, 'tipo_pago')) {
            data_set($this->data, 'tipo_pago', 'alquiler');
        }
        if (data_get($this->data, 'monto_pagado') === null || data_get($this->data, 'monto_pagado') === '') {
            data_set($this->data, 'monto_pagado', 0);
        }

        $today = now()->format('Y-m-d');
        if (!$this->mobilePeriodoSeleccionado) {
            $this->mobilePeriodoSeleccionado = 'hoy';
        }
        $allowedTipoFecha = ['created_at', 'fecha_pago'];
        if (!in_array($this->mobileTipoFecha, $allowedTipoFecha, true)) {
            $this->mobileTipoFecha = 'created_at';
        }
        if (!$this->mobileDesde) {
            $this->mobileDesde = $today;
        }
        if (!$this->mobileHasta) {
            $this->mobileHasta = $today;
        }

        if (!is_bool($this->mobileFiltrarAlquilerSeleccionado)) {
            $this->mobileFiltrarAlquilerSeleccionado = false;
        }

        $currentAlquilerId = data_get($this->data, 'id_alquiler');
        if (is_numeric($currentAlquilerId) && (int) $currentAlquilerId > 0) {
            $this->selectedAlquilerId = (int) $currentAlquilerId;
            $this->mobileFiltrarAlquilerSeleccionado = true;
        }
    }

    public function updatedMobilePeriodoSeleccionado($value): void
    {
        $allowed = ['hoy', 'ayer', 'esta_semana', 'semana_pasada', 'ultimas_2_semanas', 'este_mes', 'mes_pasado', 'personalizado'];
        $periodo = in_array((string) $value, $allowed, true) ? (string) $value : 'hoy';
        $this->mobilePeriodoSeleccionado = $periodo;

        $today = now();
        if ($periodo === 'hoy') {
            $this->mobileDesde = $today->format('Y-m-d');
            $this->mobileHasta = $today->format('Y-m-d');
            return;
        }
        if ($periodo === 'ayer') {
            $y = $today->copy()->subDay();
            $this->mobileDesde = $y->format('Y-m-d');
            $this->mobileHasta = $y->format('Y-m-d');
            return;
        }
        if ($periodo === 'esta_semana') {
            $this->mobileDesde = $today->copy()->startOfWeek()->format('Y-m-d');
            $this->mobileHasta = $today->copy()->endOfWeek()->format('Y-m-d');
            return;
        }
        if ($periodo === 'semana_pasada') {
            $this->mobileDesde = $today->copy()->subWeek()->startOfWeek()->format('Y-m-d');
            $this->mobileHasta = $today->copy()->subWeek()->endOfWeek()->format('Y-m-d');
            return;
        }
        if ($periodo === 'ultimas_2_semanas') {
            $this->mobileDesde = $today->copy()->subWeeks(2)->startOfWeek()->format('Y-m-d');
            $this->mobileHasta = $today->copy()->endOfWeek()->format('Y-m-d');
            return;
        }
        if ($periodo === 'este_mes') {
            $this->mobileDesde = $today->copy()->startOfMonth()->format('Y-m-d');
            $this->mobileHasta = $today->copy()->endOfMonth()->format('Y-m-d');
            return;
        }
        if ($periodo === 'mes_pasado') {
            $this->mobileDesde = $today->copy()->subMonth()->startOfMonth()->format('Y-m-d');
            $this->mobileHasta = $today->copy()->subMonth()->endOfMonth()->format('Y-m-d');
            return;
        }
        if ($periodo === 'personalizado') {
            if (!$this->mobileDesde) {
                $this->mobileDesde = $today->format('Y-m-d');
            }
            if (!$this->mobileHasta) {
                $this->mobileHasta = $today->format('Y-m-d');
            }
        }
    }

    public function getUsuariosResumen()
    {
        $query = $this->getMobilePagosQuery();
        
        $rows = $query->select([
                'id_usuario_registro',
                'tipo_pago',
                'metodo_pago',
                \Illuminate\Support\Facades\DB::raw('SUM(monto_pagado) as total_monto'),
            ])
            ->groupBy('id_usuario_registro', 'tipo_pago', 'metodo_pago')
            ->get();

        return $rows->groupBy('id_usuario_registro')->map(function ($items) {
            $user = \App\Models\User::find($items->first()->id_usuario_registro);
            $name = $user ? $user->name : 'Usuario';
            
            $efectivo = $items->filter(function ($r) {
                return strcasecmp((string) $r->tipo_pago, 'alquiler') === 0
                    && strcasecmp((string) $r->metodo_pago, 'efectivo') === 0;
            })->sum('total_monto');
            
            $yape = $items->filter(function ($r) {
                return strcasecmp((string) $r->tipo_pago, 'alquiler') === 0
                    && strcasecmp((string) $r->metodo_pago, 'yape') === 0;
            })->sum('total_monto');
            
            $garantia = $items->filter(function ($r) {
                return strcasecmp((string) $r->tipo_pago, 'garantia') === 0;
            })->sum('total_monto');
            $impuesto = $items->filter(function ($r) {
                return strcasecmp((string) $r->tipo_pago, 'impuesto') === 0;
            })->sum('total_monto');

            $garantiaEfectivo = $items->filter(function ($r) {
                return strcasecmp((string) $r->tipo_pago, 'garantia') === 0
                    && strcasecmp((string) $r->metodo_pago, 'efectivo') === 0;
            })->sum('total_monto');
            $impuestoEfectivo = $items->filter(function ($r) {
                return strcasecmp((string) $r->tipo_pago, 'impuesto') === 0
                    && strcasecmp((string) $r->metodo_pago, 'efectivo') === 0;
            })->sum('total_monto');
            
            return [
                'name' => $name,
                'efectivo' => (float) $efectivo,
                'yape' => (float) $yape,
                'garantia' => (float) $garantia,
                'impuesto' => (float) $impuesto,
                'total_e' => (float) ($efectivo + $garantiaEfectivo + $impuestoEfectivo),
                'total' => (float) ($efectivo + $yape + $garantia + $impuesto),
            ];
        })->values();
    }

    public function updatedMobileDesde($value): void
    {
        if ($this->mobilePeriodoSeleccionado !== 'personalizado') {
            $this->mobilePeriodoSeleccionado = 'personalizado';
        }
    }

    public function updatedMobileHasta($value): void
    {
        if ($this->mobilePeriodoSeleccionado !== 'personalizado') {
            $this->mobilePeriodoSeleccionado = 'personalizado';
        }
    }

    public function resetMobileListadoFilters(): void
    {
        $this->mobilePeriodoSeleccionado = 'hoy';
        $this->mobileTipoFecha = 'created_at';
        $today = now()->format('Y-m-d');
        $this->mobileDesde = $today;
        $this->mobileHasta = $today;
        $this->mobileFiltrarAlquilerSeleccionado = false;
    }

    public function create(bool $another = false): void
    {
        if ($this->mobileCreateInProgress) {
            $this->dispatchBrowserEvent('mobile-pago-submit-finished');
            return;
        }

        $this->mobileCreateInProgress = true;
        $this->dispatchBrowserEvent('mobile-pago-submit-started');

        try {
            parent::create($another);
        } finally {
            $this->mobileCreateInProgress = false;
            $this->dispatchBrowserEvent('mobile-pago-submit-finished');
        }
    }

    public function updatedDataIdAlquiler($value): void
    {
        $alquilerId = is_numeric($value) ? (int) $value : null;
        
        // Siempre resetear el modo edición y los campos de pago al cambiar de alquiler
        $this->mobileEditingPagoId = null;
        data_set($this->data, 'metodo_pago', 'efectivo');
        data_set($this->data, 'monto_pagado', 0);
        data_set($this->data, 'referencia_pago', '');
        data_set($this->data, 'observaciones', '');
        data_set($this->data, 'es_garantia', false);
        data_set($this->data, 'es_impuesto', false);
        data_set($this->data, 'tipo_pago', 'alquiler');
        $this->mobileFoto1Upload = null;
        $this->mobileFoto2Upload = null;
        $this->mobileFoto3Upload = null;
        $this->mobileExistingFotoPaths = [];

        if (!$alquilerId) {
            $this->selectedAlquilerId = null;
            $this->mobileFiltrarAlquilerSeleccionado = false;
            $this->pagosMensuales = [];
            $this->detallesPagos = [];
            $this->garantiaData = null;
            $this->impuestoData = null;
            $this->totalAbonos = 0;
            $this->totalGenerado = 0;
            return;
        }

        $this->mobileFiltrarAlquilerSeleccionado = true;
        $this->handleAlquilerChanged($alquilerId);
    }

    public function updatedDataEsGarantia($value): void
    {
        $isGarantia = (bool) $value;
        data_set($this->data, 'tipo_pago', $isGarantia ? 'garantia' : 'alquiler');

        if ($isGarantia) {
            data_set($this->data, 'es_impuesto', false);
        }

        if (!$isGarantia) {
            return;
        }

        $fechaPago = data_get($this->data, 'fecha_pago');
        if (!$fechaPago) {
            return;
        }

        $fecha = Carbon::parse($fechaPago);
        data_set($this->data, 'mes_correspondiente', (int) $fecha->month);
        data_set($this->data, 'ano_correspondiente', (int) $fecha->year);
    }

    public function updatedDataEsImpuesto($value): void
    {
        $esImpuesto = (bool) $value;
        data_set($this->data, 'tipo_pago', $esImpuesto ? 'impuesto' : 'alquiler');

        if ($esImpuesto) {
            data_set($this->data, 'es_garantia', false);
        }
    }

    public function updatedDataFechaPago($value): void
    {
        if ($value) {
            try {
                data_set($this->data, 'fecha_pago', Carbon::parse($value)->format('Y-m-d'));
            } catch (\Throwable $e) {
            }
        }

        $tipo = (string) (data_get($this->data, 'tipo_pago') ?? 'alquiler');
        if ($tipo !== 'garantia' || !$value) {
            return;
        }

        $fecha = Carbon::parse($value);
        data_set($this->data, 'mes_correspondiente', (int) $fecha->month);
        data_set($this->data, 'ano_correspondiente', (int) $fecha->year);
    }

    public function incrementMontoPago(float $step = 10): void
    {
        $current = (float) (data_get($this->data, 'monto_pagado') ?? 0);
        data_set($this->data, 'monto_pagado', $current + $step);
    }

    public function decrementMontoPago(float $step = 10): void
    {
        $current = (float) (data_get($this->data, 'monto_pagado') ?? 0);
        $next = $current - $step;
        if ($next < 0) {
            $next = 0;
        }
        data_set($this->data, 'monto_pagado', $next);
    }

    public function setMobileListadoTab(string $tab): void
    {
        $this->mobileListadoTab = in_array($tab, ['abonos', 'alquileres'], true) ? $tab : 'abonos';
    }

    public function toggleMobileFiltrarAlquilerSeleccionado(): void
    {
        $this->mobileFiltrarAlquilerSeleccionado = ! $this->mobileFiltrarAlquilerSeleccionado;
    }

    public function getMobilePagosQuery()
    {
        $rutaId = $this->currentRutaId ?: Session::get('selected_ruta_id');
        $selectedAlquilerId = (int) (data_get($this->data, 'id_alquiler') ?? $this->selectedAlquilerId ?? 0);

        $desde = $this->mobileDesde;
        $hasta = $this->mobileHasta;
        $tipoFecha = $this->mobileTipoFecha === 'fecha_pago' ? 'fecha_pago' : 'created_at';
        
        $query = PagoAlquiler::query();
        $query->whereIn('tipo_pago', ['alquiler', 'garantia', 'impuesto']);

        if ($rutaId) {
            $query->whereHas('alquiler.departamento', function ($dq) use ($rutaId) {
                $dq->where('id_ruta', $rutaId);
            });
        }

        if ($selectedAlquilerId > 0) {
            $query->where('id_alquiler', $selectedAlquilerId);
        }

        if ($desde) {
            $query->whereDate($tipoFecha, '>=', $desde);
        }
        if ($hasta) {
            $query->whereDate($tipoFecha, '<=', $hasta);
        }

        return $query;
    }

    public function getMobilePagosListadoProperty()
    {
        $tipoFecha = $this->mobileTipoFecha === 'created_at' ? 'created_at' : 'fecha_pago';
        
        return $this->getMobilePagosQuery()
            ->with(['alquiler.departamento.edificio', 'alquiler.inquilino', 'usuarioRegistro'])
            ->orderByDesc($tipoFecha)
            ->orderByDesc('id_pago_alquiler')
            ->limit(60)
            ->get();
    }

    public function getMobileAlquileresListadoProperty()
    {
        $rutaId = $this->currentRutaId ?: Session::get('selected_ruta_id');

        $inquilinoId = null;
        $selectedAlquilerId = (int) (data_get($this->data, 'id_alquiler') ?? $this->selectedAlquilerId ?? 0);
        if ($selectedAlquilerId) {
            $alquiler = Alquiler::query()->select(['id_alquiler', 'id_cliente_alquiler'])->find($selectedAlquilerId);
            $inquilinoId = $alquiler?->id_cliente_alquiler;
        }

        if (!$inquilinoId) {
            return collect();
        }

        return Alquiler::query()
            ->with(['departamento.edificio', 'inquilino'])
            ->withSum(['pagos as garantia_pagada' => fn ($q) => $q->where('tipo_pago', 'garantia')], 'monto_pagado')
            ->when($inquilinoId, fn ($q) => $q->where('id_cliente_alquiler', $inquilinoId))
            ->orderByDesc('id_alquiler')
            ->limit(60)
            ->get();
    }

    public function editMobilePago(int $pagoId): void
    {
        $this->resetMobileEditContext();

        $user = auth()->user();
        $pago = PagoAlquiler::query()->with('alquiler')->find($pagoId);
        if (!$user || !$pago || !$user->can('update', $pago)) {
            Notification::make()
                ->title('No tienes permiso para editar')
                ->danger()
                ->send();
            return;
        }

        $this->mobileEditingPagoId = (int) $pago->id_pago_alquiler;

        data_set($this->data, 'id_alquiler', (int) $pago->id_alquiler);
        data_set($this->data, 'fecha_pago', $pago->fecha_pago ? Carbon::parse($pago->fecha_pago)->format('Y-m-d') : now()->format('Y-m-d'));
        data_set($this->data, 'metodo_pago', (string) ($pago->metodo_pago ?? 'efectivo'));
        data_set($this->data, 'monto_pagado', (float) ($pago->monto_pagado ?? 0));
        data_set($this->data, 'mes_correspondiente', (int) ($pago->mes_correspondiente ?? now()->month));
        data_set($this->data, 'ano_correspondiente', (int) ($pago->ano_correspondiente ?? now()->year));
        data_set($this->data, 'referencia_pago', (string) ($pago->referencia_pago ?? ''));
        data_set($this->data, 'observaciones', (string) ($pago->observaciones ?? ''));
        data_set($this->data, 'cuenta_bancaria_nombre', (string) ($pago->cuenta_bancaria_nombre ?? ''));
        data_set($this->data, 'cuenta_bancaria_numero', (string) ($pago->cuenta_bancaria_numero ?? ''));

        $tipoPago = (string) ($pago->tipo_pago ?? 'alquiler');
        $esGarantia = $tipoPago === 'garantia';
        $esImpuesto = $tipoPago === 'impuesto';
        data_set($this->data, 'es_garantia', $esGarantia);
        data_set($this->data, 'es_impuesto', $esImpuesto);
        data_set($this->data, 'tipo_pago', $tipoPago);

        $this->selectedAlquilerId = (int) $pago->id_alquiler;
        $this->loadResumenData((int) $pago->id_alquiler);

        $this->mobileExistingFotoPaths = [
            1 => $pago->foto_1_path ?: null,
            2 => $pago->foto_2_path ?: null,
            3 => $pago->foto_3_path ?: null,
        ];

        $this->dispatchBrowserEvent('pa-mobile-scroll-form-top');
    }

    public function cancelMobileEditPago(): void
    {
        $this->resetMobileEditContext();
    }

    public function saveMobileEditPago(): void
    {
        if ($this->mobileSaveInProgress) {
            $this->dispatchBrowserEvent('mobile-pago-submit-finished');
            return;
        }

        $this->mobileSaveInProgress = true;
        $this->dispatchBrowserEvent('mobile-pago-submit-started');

        try {
            $pagoId = (int) ($this->mobileEditingPagoId ?? 0);
            if ($pagoId <= 0) {
                return;
            }

            $user = auth()->user();
            $pago = PagoAlquiler::query()->with('alquiler')->find($pagoId);
            if (!$user || !$pago || !$user->can('update', $pago)) {
                Notification::make()
                    ->title('No tienes permiso para editar')
                    ->danger()
                    ->send();
                return;
            }

            $monto = (float) (data_get($this->data, 'monto_pagado') ?? 0);
            if ($monto <= 0) {
                throw ValidationException::withMessages([
                    'data.monto_pagado' => 'El monto debe ser mayor a 0.',
                ]);
            }

            $fechaPago = (string) (data_get($this->data, 'fecha_pago') ?? now()->format('Y-m-d'));
            try {
                $fechaPago = Carbon::parse($fechaPago)->format('Y-m-d');
            } catch (\Throwable $e) {
                $fechaPago = now()->format('Y-m-d');
            }

            $tipoPago = (string) (data_get($this->data, 'tipo_pago') ?? 'alquiler');
            if ($tipoPago === 'impuesto') {
                $estadoRegistro = $this->obtenerEstadoRegistroAbono($pagoId);
                if ($estadoRegistro['bloquear'] ?? false) {
                    throw ValidationException::withMessages([
                        'data.es_impuesto' => $estadoRegistro['mensaje'] ?? 'No se puede registrar el impuesto para el período seleccionado.',
                    ]);
                }
            }

            $pago->id_alquiler = (int) (data_get($this->data, 'id_alquiler') ?? $pago->id_alquiler);
            $pago->fecha_pago = $fechaPago;
            $pago->metodo_pago = (string) (data_get($this->data, 'metodo_pago') ?? $pago->metodo_pago);
            $pago->monto_pagado = $monto;
            $pago->mes_correspondiente = (int) (data_get($this->data, 'mes_correspondiente') ?? $pago->mes_correspondiente);
            $pago->ano_correspondiente = (int) (data_get($this->data, 'ano_correspondiente') ?? $pago->ano_correspondiente);
            $pago->tipo_pago = $tipoPago;
            $pago->referencia_pago = (string) (data_get($this->data, 'referencia_pago') ?? $pago->referencia_pago);
            $pago->observaciones = (string) (data_get($this->data, 'observaciones') ?? $pago->observaciones);

            $nuevoMetodo = (string) (data_get($this->data, 'metodo_pago') ?? $pago->metodo_pago);
            if ($nuevoMetodo === 'transferencia') {
                $pago->cuenta_bancaria_nombre = (string) (data_get($this->data, 'cuenta_bancaria_nombre') ?? $pago->cuenta_bancaria_nombre);
                $pago->cuenta_bancaria_numero = (string) (data_get($this->data, 'cuenta_bancaria_numero') ?? $pago->cuenta_bancaria_numero);
            } else {
                $pago->cuenta_bancaria_nombre = null;
                $pago->cuenta_bancaria_numero = null;
            }

            $oldFoto1 = $pago->foto_1_path ?: null;
            $oldFoto2 = $pago->foto_2_path ?: null;
            $oldFoto3 = $pago->foto_3_path ?: null;

            $nextFoto1 = null;
            $nextFoto2 = null;
            $nextFoto3 = null;

            if ($this->mobileFoto1Upload instanceof TemporaryUploadedFile) {
                $nextFoto1 = $this->mobileFoto1Upload->store('pagos_alquiler/fotos', 'public');
            } else {
                $nextFoto1 = $this->mobileExistingFotoPaths[1] ?? null;
            }

            if ($this->mobileFoto2Upload instanceof TemporaryUploadedFile) {
                $nextFoto2 = $this->mobileFoto2Upload->store('pagos_alquiler/fotos', 'public');
            } else {
                $nextFoto2 = $this->mobileExistingFotoPaths[2] ?? null;
            }

            if ($this->mobileFoto3Upload instanceof TemporaryUploadedFile) {
                $nextFoto3 = $this->mobileFoto3Upload->store('pagos_alquiler/fotos', 'public');
            } else {
                $nextFoto3 = $this->mobileExistingFotoPaths[3] ?? null;
            }

            if ($oldFoto1 && $oldFoto1 !== $nextFoto1) {
                Storage::disk('public')->delete($oldFoto1);
            }
            if ($oldFoto2 && $oldFoto2 !== $nextFoto2) {
                Storage::disk('public')->delete($oldFoto2);
            }
            if ($oldFoto3 && $oldFoto3 !== $nextFoto3) {
                Storage::disk('public')->delete($oldFoto3);
            }

            $pago->foto_1_path = $nextFoto1;
            $pago->foto_2_path = $nextFoto2;
            $pago->foto_3_path = $nextFoto3;
            $pago->save();

            $pago->loadMissing(['alquiler.departamento.edificio', 'alquiler.inquilino', 'ruta']);
            $rutaNombre = $pago->ruta?->nombre_completo ?? $pago->ruta?->nombre ?? ((string) ($pago->id_ruta ?? '---'));

            LogActividad::registrar(
                'Pagos Alquiler',
                'Editó el pago de alquiler por S/. ' . number_format((float) $pago->monto_pagado, 2) . ' del departamento ' . ($pago->alquiler?->departamento?->numero_departamento ?? '---') . ' (Ruta: ' . $rutaNombre . ')',
                [
                    'pago_id' => (int) $pago->id_pago_alquiler,
                    'alquiler_id' => (int) ($pago->id_alquiler ?? 0),
                    'ruta_id' => (int) ($pago->id_ruta ?? 0),
                    'ruta_nombre' => $rutaNombre,
                    'departamento_numero' => $pago->alquiler?->departamento?->numero_departamento ?? '---',
                    'edificio_nombre' => $pago->alquiler?->departamento?->edificio?->nombre ?? 'Sin Edificio',
                    'inquilino_nombre' => $pago->alquiler?->inquilino?->nombre_completo ?? 'Sin inquilino',
                    'monto_pagado' => (float) ($pago->monto_pagado ?? 0),
                    'fecha_pago' => $pago->fecha_pago ? Carbon::parse($pago->fecha_pago)->format('Y-m-d') : null,
                    'mes_correspondiente' => (int) ($pago->mes_correspondiente ?? 0),
                    'ano_correspondiente' => (int) ($pago->ano_correspondiente ?? 0),
                ]
            );

            $this->resetMobileEditContext();

            $this->emitSelf('$refresh');

            Notification::make()
                ->title('Pago actualizado')
                ->success()
                ->send();
        } finally {
            $this->mobileSaveInProgress = false;
            $this->dispatchBrowserEvent('mobile-pago-submit-finished');
        }
    }

    public function openMobilePagoFotos(int $pagoId): void
    {
        $user = auth()->user();
        $pago = PagoAlquiler::query()->find($pagoId);
        if (!$user || !$pago || !$user->can('view', $pago)) {
            $this->mobileViewerItems = [];
            $this->mobileViewerOpen = false;
            return;
        }

        $items = collect([
            $pago->foto_1_path,
            $pago->foto_2_path,
            $pago->foto_3_path,
        ])->filter()->values()->map(fn ($path) => asset('storage/' . $path))->all();

        $this->mobileViewerItems = $items;
        $this->mobileViewerOpen = count($items) > 0;
    }

    public function closeMobilePagoFotos(): void
    {
        $this->mobileViewerOpen = false;
        $this->mobileViewerItems = [];
    }

    public function confirmDeleteMobilePago(int $pagoId): void
    {
        $user = auth()->user();
        $pago = PagoAlquiler::query()->with('alquiler')->find($pagoId);
        if (!$user || !$pago) {
            return;
        }

        $auth = Gate::inspect('delete', $pago);
        if (! $auth->allowed()) {
            Notification::make()
                ->title($auth->message() ?: 'No tienes permiso para borrar')
                ->danger()
                ->send();
            return;
        }

        $this->mobilePagoAEliminarId = $pagoId;
        $this->mobileConfirmDeleteOpen = true;
    }

    public function cancelDeleteMobilePago(): void
    {
        $this->mobilePagoAEliminarId = null;
        $this->mobileConfirmDeleteOpen = false;
    }

    public function deleteMobilePago(): void
    {
        $pagoId = $this->mobilePagoAEliminarId;
        if ($pagoId) {
            $user = auth()->user();
            $pago = PagoAlquiler::query()->with('alquiler')->find($pagoId);
            if (!$user || !$pago) {
                $this->cancelDeleteMobilePago();
                return;
            }

            $auth = Gate::inspect('delete', $pago);
            if (! $auth->allowed()) {
                $this->cancelDeleteMobilePago();
                Notification::make()
                    ->title($auth->message() ?: 'No tienes permiso para borrar')
                    ->danger()
                    ->send();
                return;
            }

            $pago->loadMissing(['ruta']);
            $rutaNombre = $pago->ruta?->nombre_completo ?? $pago->ruta?->nombre ?? ((string) ($pago->id_ruta ?? '---'));

            $departamentoNumero = $pago->alquiler?->departamento?->numero_departamento ?? '---';
            $edificioNombre = $pago->alquiler?->departamento?->edificio?->nombre ?? 'Sin Edificio';
            $inquilinoNombre = $pago->alquiler?->inquilino?->nombre_completo ?? 'Sin inquilino';
            $fechaPago = $pago->fecha_pago ? Carbon::parse($pago->fecha_pago)->format('Y-m-d') : null;

            $pago->delete();

            LogActividad::registrar(
                'Pagos Alquiler',
                'Eliminó el pago de alquiler por S/.' . number_format((float) $pago->monto_pagado, 2) . ' del departamento ' . $departamentoNumero . ' (Ruta: ' . $rutaNombre . ')',
                [
                    'pago_id' => (int) $pagoId,
                    'alquiler_id' => (int) ($pago->id_alquiler ?? 0),
                    'ruta_id' => (int) ($pago->id_ruta ?? 0),
                    'ruta_nombre' => $rutaNombre,
                    'departamento_numero' => $departamentoNumero,
                    'edificio_nombre' => $edificioNombre,
                    'inquilino_nombre' => $inquilinoNombre,
                    'monto_pagado' => (float) ($pago->monto_pagado ?? 0),
                    'fecha_pago' => $fechaPago,
                    'mes_correspondiente' => (int) ($pago->mes_correspondiente ?? 0),
                    'ano_correspondiente' => (int) ($pago->ano_correspondiente ?? 0),
                ]
            );

            Notification::make()
                ->title('Pago eliminado')
                ->success()
                ->send();
        }

        $this->mobilePagoAEliminarId = null;
        $this->mobileConfirmDeleteOpen = false;
        $this->emitSelf('$refresh');
    }

    protected function afterCreate(): void
    {
        $tipoPago = match ((string) ($this->record->tipo_pago ?? 'alquiler')) {
            'garantia' => 'garantía',
            'impuesto' => 'impuesto',
            default => 'alquiler',
        };

        // Registrar la actividad en el log
        LogActividad::registrar(
            'Pagos Alquiler',
            'Registró un nuevo pago de ' . $tipoPago . ' por S/. ' . number_format($this->record->monto_pagado, 2) . ' para el departamento ' . $this->record->alquiler->departamento->numero_departamento,
            [
                'pago_id' => $this->record->id_pago_alquiler,
                'alquiler_id' => $this->record->id_alquiler,
                'departamento_numero' => $this->record->alquiler->departamento->numero_departamento,
                'edificio_nombre' => $this->record->alquiler->departamento->edificio ? $this->record->alquiler->departamento->edificio->nombre : 'Sin Edificio',
                'inquilino_nombre' => $this->record->alquiler->inquilino->nombre_completo ?? 'Sin inquilino',
                'monto_pagado' => $this->record->monto_pagado,
                'fecha_pago' => $this->record->fecha_pago->format('Y-m-d'),
                'mes_correspondiente' => $this->record->mes_correspondiente,
                'ano_correspondiente' => $this->record->ano_correspondiente
            ]
        );
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Asignar el usuario que registra el pago automáticamente
        $data['id_usuario_registro'] = auth()->id();

        $data['tipo_pago'] = $data['tipo_pago'] ?? 'alquiler';
        if ($data['tipo_pago'] === 'garantia') {
            $fecha = Carbon::parse($data['fecha_pago'] ?? now());
            $data['mes_correspondiente'] = (int) $fecha->month;
            $data['ano_correspondiente'] = (int) $fecha->year;
        }
        if ($data['tipo_pago'] === 'impuesto') {
            $alquiler = Alquiler::find((int) ($data['id_alquiler'] ?? 0));
            $fechaMes = Carbon::createFromDate(
                (int) ($data['ano_correspondiente'] ?? now()->year),
                (int) ($data['mes_correspondiente'] ?? now()->month),
                1
            );

            $totalImpuesto = $this->calcularImpuestoDelMes($alquiler, $fechaMes);
            $pagadoImpuesto = $alquiler
                ? (float) \App\Models\PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
                    ->where('tipo_pago', 'impuesto')
                    ->where('mes_correspondiente', $fechaMes->month)
                    ->where('ano_correspondiente', $fechaMes->year)
                    ->sum('monto_pagado')
                : 0;
            $deudaImpuesto = max($totalImpuesto - $pagadoImpuesto, 0);

            if (!$alquiler || $totalImpuesto <= 0) {
                throw ValidationException::withMessages([
                    'data.es_impuesto' => 'No hay impuesto pendiente para el período seleccionado.',
                ]);
            }

            if ($deudaImpuesto <= 0) {
                throw ValidationException::withMessages([
                    'data.es_impuesto' => 'El impuesto del período seleccionado ya fue cubierto.',
                ]);
            }
        }

        // Asignar id_ruta SOLO desde la sesión, sin valor por defecto
        $rutaId = Session::get('selected_ruta_id');
        if (!$rutaId) {
            throw new \Exception('Debe seleccionar una Ruta antes de registrar pagos de alquiler.');
        }
        $data['id_ruta'] = $rutaId;

        if (($data['metodo_pago'] ?? null) === 'transferencia') {
            $settings = app(\App\Settings\GeneralSettings::class);
            if (empty($data['cuenta_bancaria_nombre'] ?? null)) {
                $data['cuenta_bancaria_nombre'] = $settings->cuenta_bancaria_nombre;
            }
            if (empty($data['cuenta_bancaria_numero'] ?? null)) {
                $data['cuenta_bancaria_numero'] = $settings->cuenta_bancaria_numero;
            }
        } else {
            $data['cuenta_bancaria_nombre'] = null;
            $data['cuenta_bancaria_numero'] = null;
        }

        $monto = (float) ($data['monto_pagado'] ?? 0);
        if ($monto <= 0) {
            throw ValidationException::withMessages([
                'data.monto_pagado' => 'El monto debe ser mayor a 0.',
            ]);
        }

        foreach (['foto_1_path', 'foto_2_path', 'foto_3_path'] as $key) {
            $file = $data[$key] ?? null;
            if ($file instanceof TemporaryUploadedFile) {
                $data[$key] = $file->store('pagos_alquiler/fotos', 'public');
            }
        }

        if ($this->mobileFoto1Upload instanceof TemporaryUploadedFile) {
            $data['foto_1_path'] = $this->mobileFoto1Upload->store('pagos_alquiler/fotos', 'public');
        }
        if ($this->mobileFoto2Upload instanceof TemporaryUploadedFile) {
            $data['foto_2_path'] = $this->mobileFoto2Upload->store('pagos_alquiler/fotos', 'public');
        }
        if ($this->mobileFoto3Upload instanceof TemporaryUploadedFile) {
            $data['foto_3_path'] = $this->mobileFoto3Upload->store('pagos_alquiler/fotos', 'public');
        }

        return $data;
    }

    public function clearMobileFoto(int $slot): void
    {
        if ($slot === 1) {
            $this->mobileFoto1Upload = null;
            $this->mobileExistingFotoPaths[1] = null;
        } elseif ($slot === 2) {
            $this->mobileFoto2Upload = null;
            $this->mobileExistingFotoPaths[2] = null;
        } elseif ($slot === 3) {
            $this->mobileFoto3Upload = null;
            $this->mobileExistingFotoPaths[3] = null;
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Pago registrado exitosamente';
    }

    protected function getCreatedNotificationMessage(): ?string
    {
        return 'El pago ha sido registrado correctamente.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateAction(),
            $this->getCancelAction(),
        ];
    }

    protected function getCreateAction(): Actions\Action
    {
        return Actions\Action::make('create')
            ->label('Crear')
            ->action('create')
            ->keyBindings(['mod+s']);
    }

    protected function getCancelAction(): Actions\Action
    {
        return Actions\Action::make('cancel')
            ->label('Cancelar')
            ->url($this->getResource()::getUrl('index'))
            ->color('secondary');
    }


    public function updatedData($value, $key)
    {
        if ($key === 'id_alquiler' && $value) {
            $this->selectedAlquilerId = $value;
            $this->loadResumenData($value);
        }
    }

    // Método alternativo para Filament
    protected function afterStateUpdated($component, $state): void
    {
        if ($component === 'data.id_alquiler') {
            if ($state) {
                $this->selectedAlquilerId = $state;
                $this->loadResumenData($state);
            } else {
                $this->clearSelectedAlquilerSessionAndState();
                data_set($this->data, 'metodo_pago', 'efectivo');
                data_set($this->data, 'monto_pagado', 0);
            }
        }

        if (in_array($component, ['data.monto_pagado', 'data.es_garantia', 'data.mes_correspondiente', 'data.ano_correspondiente'])) {
            if ($this->selectedAlquilerId) {
                $this->loadResumenData($this->selectedAlquilerId);
            }
        }

        if ($component === 'data.es_impuesto') {
            if ($this->selectedAlquilerId) {
                $this->loadResumenData($this->selectedAlquilerId);
            }
        }
    }

    // Listeners para eventos de Livewire
    protected $listeners = ['alquilerChanged' => 'handleAlquilerChanged', 'refreshResumen' => 'refreshResumen'];

    public function refreshResumen()
    {
        if ($this->selectedAlquilerId) {
            $this->loadResumenData($this->selectedAlquilerId);
        }
    }

    public function handleAlquilerChanged($alquilerId)
    {
        $this->selectedAlquilerId = (int) $alquilerId;

        $this->loadResumenData($alquilerId);
    }

    public function loadResumenData($alquilerId)
    {
        if (!$alquilerId) {
            $this->selectedAlquilerId = null;
            $this->pagosMensuales = [];
            $this->detallesPagos = [];
            $this->garantiaData = null;
            $this->impuestoData = null;
            $this->totalAbonos = 0;
            return;
        }

        // Asegurar que selectedAlquilerId se actualice
        $this->selectedAlquilerId = (int) $alquilerId;

        $alquiler = Alquiler::with(['departamento.edificio', 'inquilino', 'pagos'])
            ->find($alquilerId);

        if (!$alquiler) {
            return;
        }

        $this->loadPagosMensuales($alquiler);
        $this->loadGarantiaData($alquiler);
        $this->loadImpuestoData($alquiler);
        $this->loadDetallesPagos($alquiler);
    }

    private function loadGarantiaData($alquiler)
    {
        $total = (float) ($alquiler->deposito_garantia ?? 0);
        $pagada = (float) PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
            ->where('tipo_pago', 'garantia')
            ->sum('monto_pagado');
        
        // Sumar el monto actual si el switch "Es garantía" está activo
        $montoActual = (float) ($this->data['monto_pagado'] ?? 0);
        $esGarantia = (bool) ($this->data['es_garantia'] ?? false);
        
        if ($esGarantia) {
            $pagada += $montoActual;
        }

        $deuda = max($total - $pagada, 0);

        $this->garantiaData = [
            'total' => $total,
            'pagado' => $pagada,
            'deuda' => $deuda,
        ];
    }

    private function loadImpuestoData($alquiler): void
    {
        $fechaMes = Carbon::createFromDate(
            (int) ($this->data['ano_correspondiente'] ?? now()->year),
            (int) ($this->data['mes_correspondiente'] ?? now()->month),
            1
        );

        $total = $this->calcularImpuestoDelMes($alquiler, $fechaMes);
        $pagado = (float) PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
            ->where('tipo_pago', 'impuesto')
            ->where('mes_correspondiente', $fechaMes->month)
            ->where('ano_correspondiente', $fechaMes->year)
            ->sum('monto_pagado');

        $montoActual = (float) ($this->data['monto_pagado'] ?? 0);
        $esImpuesto = (bool) ($this->data['es_impuesto'] ?? false);

        if ($esImpuesto) {
            $pagado += $montoActual;
        }

        $this->impuestoData = [
            'total' => round($total, 2),
            'pagado' => round($pagado, 2),
            'deuda' => round(max($total - $pagado, 0), 2),
            'periodo' => ucfirst($fechaMes->locale('es')->translatedFormat('F Y')),
        ];
    }

    private function loadPagosMensuales($alquiler)
    {
        $fechaInicio = Carbon::parse($alquiler->fecha_inicio);
        $fechaActual = Carbon::now();
        $fechaFin = $alquiler->fecha_fin ? Carbon::parse($alquiler->fecha_fin) : null;
        $pagosMensuales = [];
        $totalAbonos = 0;
        $totalGenerado = 0;

        $fechaLimite = $fechaFin && $fechaFin->lt($fechaActual) ? $fechaFin : $fechaActual;
        $fechaInicio = $fechaInicio->copy()->startOfMonth();
        $fechaMes = $fechaInicio->copy();

        $montoActual = (float) ($this->data['monto_pagado'] ?? 0);
        $esGarantia = (bool) ($this->data['es_garantia'] ?? false);
        $esImpuesto = (bool) ($this->data['es_impuesto'] ?? false);
        $mesActualForm = (int) ($this->data['mes_correspondiente'] ?? 0);
        $anoActualForm = (int) ($this->data['ano_correspondiente'] ?? 0);

        while ($fechaMes->lte($fechaLimite->startOfMonth())) {
            $mes = $fechaMes->format('Y-m');
            $nombreMes = $fechaMes->locale('es')->isoFormat('MMMM YYYY');

            $abonosDelMes = PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
                ->where('mes_correspondiente', $fechaMes->month)
                ->where('ano_correspondiente', $fechaMes->year)
                ->where('tipo_pago', 'alquiler')
                ->sum('monto_pagado');

            // Sumar monto actual si corresponde a este mes/año y no es garantía
            if (!$esGarantia && $mesActualForm === (int)$fechaMes->month && $anoActualForm === (int)$fechaMes->year) {
                $abonosDelMes += $montoActual;
            }

            // Calcular total prorrateado del mes con la regla de 30 días.
            $totalDelMes = $alquiler->calcularTotalProgramadoDelMes($fechaMes);

            // Determinar estado comparando contra el total prorrateado
            $estado = 'PENDIENTE';
            if ($abonosDelMes > 0) {
                if ($abonosDelMes >= $totalDelMes) {
                    $estado = 'CANCELADO';
                } else {
                    $estado = 'PAGO PARCIAL';
                }
            } else {
                if ($fechaMes->lt(Carbon::now()->startOfMonth())) {
                    $estado = 'DEUDA PENDIENTE';
                }
            }

            $clienteNombre = 'Cliente';
            if ($alquiler && $alquiler->inquilino) {
                $nombre = trim((string)($alquiler->inquilino->nombre ?? ''));
                $apellido = trim((string)($alquiler->inquilino->apellido ?? ''));
                $clienteNombre = trim($nombre . ' ' . $apellido);
                if ($clienteNombre === '') {
                    $clienteNombre = $alquiler->inquilino->nombre_completo ?? 'Cliente';
                }
            }
            $pagosMensuales[] = [
                'tipo' => 'Alquiler',
                'mes' => $nombreMes,
                'total' => $totalDelMes,
                'pagado' => $abonosDelMes,
                'estado' => $estado,
                'cliente' => $clienteNombre
            ];

            $totalAbonos += $abonosDelMes;
            $totalGenerado += (float) $totalDelMes;

            $impuestoGeneradoDelMes = $this->calcularImpuestoDelMes($alquiler, $fechaMes);
            $impuestoExigibleDelMes = $this->calcularImpuestoExigibleDelMes($alquiler, $fechaMes, $fechaActual);
            if ($impuestoGeneradoDelMes > 0) {
                $abonosImpuestoDelMes = (float) PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
                    ->where('mes_correspondiente', $fechaMes->month)
                    ->where('ano_correspondiente', $fechaMes->year)
                    ->where('tipo_pago', 'impuesto')
                    ->sum('monto_pagado');

                if ($esImpuesto && $mesActualForm === (int) $fechaMes->month && $anoActualForm === (int) $fechaMes->year) {
                    $abonosImpuestoDelMes += $montoActual;
                }

                $estadoImpuesto = 'PROGRAMADO';
                if ($impuestoExigibleDelMes > 0) {
                    $estadoImpuesto = 'PENDIENTE';
                    if ($abonosImpuestoDelMes > 0) {
                        $estadoImpuesto = $abonosImpuestoDelMes >= $impuestoGeneradoDelMes ? 'CANCELADO' : 'PAGO PARCIAL';
                    } elseif ($fechaMes->copy()->addMonth()->lt($fechaActual->copy()->startOfMonth())) {
                        $estadoImpuesto = 'DEUDA PENDIENTE';
                    }
                }

                $pagosMensuales[] = [
                    'tipo' => 'Impuesto',
                    'mes' => ucfirst($nombreMes),
                    'total' => $impuestoGeneradoDelMes,
                    'pagado' => $abonosImpuestoDelMes,
                    'estado' => $estadoImpuesto,
                    'cliente' => $clienteNombre,
                ];

                if ($impuestoExigibleDelMes > 0) {
                    $totalAbonos += $abonosImpuestoDelMes;
                    $totalGenerado += (float) $impuestoGeneradoDelMes;
                }
            }

            $fechaMes->addMonth();
        }

        $this->pagosMensuales = $pagosMensuales;
        $this->totalAbonos = $totalAbonos;
        $this->totalGenerado = $totalGenerado;
    }

    private function loadDetallesPagos($alquiler)
    {
        $pagos = PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
            ->with(['usuarioRegistro'])
            ->orderBy('fecha_pago', 'desc')
            ->get();

        $detallesPagos = [];
        foreach ($pagos as $pago) {
            $detallesPagos[] = [
                'cliente_nombre' => $alquiler->inquilino->nombre_completo ?? 'N/A',
                'fecha_pago' => $pago->fecha_pago->format('Y-m-d'),
                'mes_correspondiente' => $pago->mes_correspondiente,
                'ano_correspondiente' => $pago->ano_correspondiente,
                'monto_pagado' => $pago->monto_pagado,
                'metodo_pago' => $pago->metodo_pago,
                'tipo_pago' => $pago->tipo_pago,
                'cobrador_nombre' => $pago->usuarioRegistro->name ?? 'N/A',
                'observaciones' => $pago->observaciones,
                'recibo_path' => $pago->recibo_path,
                'foto_1_path' => $pago->foto_1_path,
                'foto_2_path' => $pago->foto_2_path,
                'foto_3_path' => $pago->foto_3_path,
            ];
        }

        $this->detallesPagos = $detallesPagos;
    }
}
