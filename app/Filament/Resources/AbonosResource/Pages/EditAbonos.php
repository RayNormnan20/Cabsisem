<?php

namespace App\Filament\Resources\AbonosResource\Pages;

use App\Filament\Resources\AbonosResource;
use App\Filament\Resources\AbonosResource\Pages\Concerns\HasResponsiveMobileView;
use App\Filament\Resources\CreditosResource;
use App\Models\Clientes;
use App\Models\Creditos;
use App\Settings\GeneralSettings;
use Filament\Pages\Actions;
use App\Models\Abonos;
use App\Models\LogActividad;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\DB;
use Livewire\TemporaryUploadedFile;
use Carbon\Carbon;

class EditAbonos extends EditRecord
{
    use HasResponsiveMobileView;

    protected static string $resource = AbonosResource::class;
    protected static string $view = 'filament.resources.abonos-resource.create-abonos-responsive';

    public ?int $currentRutaId = null;
    public $cliente_id = null;
    public array $clientes = [];
    public array $clientesActivos = [];
    public array $clientesDiasVencidos = [];
    public bool $showListadoMobile = false;
    public ?string $fechaDesde = null;
    public ?string $fechaHasta = null;
    public string $periodoSeleccionado = 'hoy';
    public string $tipoConceptoFiltro = '';
    public bool $viewerOpen = false;
    public array $viewerItems = [];
    public int $viewerIndex = 0;
    public bool $confirmDeleteOpen = false;
    public ?int $confirmDeleteId = null;
    public float $originalMontoAbono = 0.0;
    public bool $originalEsDevolucion = false;
    public ?int $originalCreditoId = null;

    public ?string $metodo_pago = null;
    public bool $mobileSummaryExpanded = false;
    public bool $mobileCommentsExpanded = false;
    public $mobileComprobanteUpload = null;
    public bool $mobileComprobanteRemoved = false;
    public ?string $mobileComprobantePreviewUrl = null;

    public function mount($record): void
    {
        parent::mount($record);

        $this->currentRutaId = (int) ($this->record?->id_ruta ?: session('selected_ruta_id'));
        $this->cliente_id = $this->record?->id_cliente;
        $this->originalMontoAbono = (float) ($this->record?->monto_abono ?? 0);
        $this->originalEsDevolucion = (bool) ($this->record?->es_devolucion ?? false);
        $this->originalCreditoId = $this->record?->id_credito ? (int) $this->record->id_credito : null;

        $this->clientes = Clientes::where('activo', true)
            ->when($this->currentRutaId, function ($query) {
                $query->where('id_ruta', $this->currentRutaId);
            })
            ->orderBy('nombre')
            ->get()
            ->pluck('nombre_completo', 'id_cliente')
            ->toArray();

        $this->clientesActivos = Clientes::whereHas('creditos', fn ($q) => $q->where('saldo_actual', '>', 0))
            ->when($this->currentRutaId, function ($query) {
                $query->where('id_ruta', $this->currentRutaId);
            })
            ->pluck('id_cliente', 'id_cliente')
            ->toArray();

        $this->clientesDiasVencidos = [];
        $creditosActivos = Creditos::query()
            ->select(['id_cliente', 'fecha_vencimiento'])
            ->where('saldo_actual', '>', 0)
            ->when($this->currentRutaId, function ($query) {
                $query->whereHas('cliente', function ($q) {
                    $q->where('id_ruta', $this->currentRutaId);
                });
            })
            ->get();

        foreach ($creditosActivos as $credito) {
            $clienteId = (int) ($credito->id_cliente ?? 0);
            if ($clienteId <= 0) {
                continue;
            }

            $dias = 0;
            if (!empty($credito->fecha_vencimiento)) {
                $fv = Carbon::parse($credito->fecha_vencimiento)->startOfDay();
                $dias = $fv->isPast() ? $fv->diffInDays(now()->startOfDay()) : 0;
            }

            $this->clientesDiasVencidos[$clienteId] = max((int) ($this->clientesDiasVencidos[$clienteId] ?? 0), (int) $dias);
        }

        $this->normalizeResponsiveConceptosState();
        $segundaFecha = $this->record?->segunda_fecha;
        data_set($this->data, 'usar_segunda_fecha', filled($segundaFecha));
        data_set(
            $this->data,
            'segunda_fecha',
            filled($segundaFecha) ? $this->formatResponsiveSegundaFechaForInput($segundaFecha) : null
        );
        $this->metodo_pago = data_get($this->data, 'conceptosabonos.0.tipo_concepto');
        $this->syncMobileComprobantePreviewUrl();
        
        // Si no hay referer o viene directamente del AbonosResource, limpiar sesión
        $referer = request()->header('referer');
        if (!$referer || !str_contains($referer, '/creditos/')) {
            session()->forget(['return_to_credito_view', 'credito_id_return']);
        }

        if ($this->record && !$this->puedeModificarAbono($this->record)) {
            Notification::make()
                ->title('No se puede editar este abono')
                ->body($this->getMensajeBloqueo($this->record))
                ->warning()
                ->duration(8000)
                ->send();

            $this->redirect($this->getResource()::getUrl('index', [
                'cliente_id' => $this->record->id_cliente,
            ]));
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (isset($data['conceptosabonos']) && is_array($data['conceptosabonos'])) {
            $data['conceptosabonos'] = array_values(array_filter(
                $data['conceptosabonos'],
                fn (array $concepto): bool => filled($concepto['tipo_concepto'] ?? null)
                    || filled($concepto['monto'] ?? null)
                    || filled($concepto['foto_comprobante'] ?? null)
                    || filled($concepto['referencia'] ?? null)
            ));
        }

        $credito = Creditos::find($data['id_credito'] ?? null);

        if ($credito) {
            // Para créditos adicionales, la cuota es el porcentaje_interes (cuota diaria)
            $cuotaAMostrar = $credito->es_adicional ? $credito->porcentaje_interes : $credito->valor_cuota;
            
            $data['fecha_credito'] = $credito->fecha_credito->format('d/m/Y');
            $data['fecha_vencimiento'] = $credito->fecha_vencimiento->format('d/m/Y');
            $data['valor_cuota'] = $cuotaAMostrar;
            $data['nombres_yape_del_dia'] = $data['id_yape_cliente'] ?? null;
            
            // Establecer el checkbox activar_segundo_recorrido basado en el estado del crédito
            $data['activar_segundo_recorrido'] = $credito->segundo_recorrido ?? false;
        }

        if (isset($data['monto_abono'])) {
            $data['monto_abono'] = $this->formatMobileAmountForInput((float) $data['monto_abono']);
        }

        if (isset($data['conceptosabonos'][0]['monto'])) {
            $data['conceptosabonos'][0]['monto'] = $this->formatMobileAmountForInput((float) $data['conceptosabonos'][0]['monto']);
        }

        return $data;
    }

    protected function normalizeResponsiveConceptosState(): void
    {
        $conceptos = data_get($this->data, 'conceptosabonos', []);

        if (! is_array($conceptos) || $conceptos === []) {
            $recordConcepto = $this->record?->conceptosabonos()->first();

            if (! $recordConcepto) {
                return;
            }

            $conceptos = [[
                'id_concepto_abono' => $recordConcepto->id_concepto_abono,
                'tipo_concepto' => $recordConcepto->tipo_concepto,
                'monto' => $this->formatMobileAmountForInput((float) $recordConcepto->monto),
                'foto_comprobante' => $recordConcepto->foto_comprobante,
                'referencia' => $recordConcepto->referencia,
            ]];
        } else {
            $conceptos = array_values(array_filter(
                $conceptos,
                fn ($concepto) => is_array($concepto)
                    && (
                        filled($concepto['tipo_concepto'] ?? null)
                        || filled($concepto['monto'] ?? null)
                        || filled($concepto['foto_comprobante'] ?? null)
                        || filled($concepto['referencia'] ?? null)
                        || filled($concepto['id_concepto_abono'] ?? null)
                    )
            ));
        }

        if ($conceptos !== []) {
            data_set($this->data, 'conceptosabonos', $conceptos);
        }
    }

    public function getView(): string
    {
        return static::$view;
    }

    public function getMobilePageTitle(): string
    {
        return 'Editar Abono';
    }

    public function getMobileSubmitLabel(): string
    {
        return 'GUARDAR';
    }

    public function shouldShowMobileHeaderActions(): bool
    {
        return false;
    }

    public function shouldShowMobileInnerHeader(): bool
    {
        return false;
    }

    public function getResponsiveFormSubmitMethod(): string
    {
        return 'save';
    }

    public function shouldShowMobileTipoConceptoSelector(): bool
    {
        return true;
    }

    public function shouldUseResponsiveCloseView(): bool
    {
        return $this->shouldEnableResponsiveMobileView();
    }

    public function toggleMobileSummary(): void
    {
        $this->mobileSummaryExpanded = ! $this->mobileSummaryExpanded;
    }

    public function toggleMobileComments(): void
    {
        $this->mobileCommentsExpanded = ! $this->mobileCommentsExpanded;
    }

    public function toggleMobileDevolucion(): void
    {
        $next = ! (bool) data_get($this->data, 'es_devolucion', false);

        data_set($this->data, 'es_devolucion', $next);
        $this->syncMobileAbonoState((float) data_get($this->data, 'monto_abono', 0));
    }

    public function toggleMobileSegundaFecha(): void
    {
        $next = ! (bool) data_get($this->data, 'usar_segunda_fecha', false);

        data_set($this->data, 'usar_segunda_fecha', $next);

        if (! $next) {
            data_set($this->data, 'segunda_fecha', null);
        }
    }

    protected function formatResponsiveSegundaFechaForInput($value): ?string
    {
        if (blank($value)) {
            return null;
        }

        $value = trim((string) $value);

        foreach (['Y-m-d H:i:s', 'Y-m-d', 'd/m/Y', 'd/m/y'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->format('Y-m-d');
            } catch (\Throwable $e) {
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return $value;
        }
    }

    public function confirmToggleMobileSegundoRecorrido(): void
    {
        $next = ! (bool) data_get($this->data, 'activar_segundo_recorrido', false);

        data_set($this->data, 'activar_segundo_recorrido', $next);
        $this->applyMobileSegundoRecorridoState($next);
    }

    public function getMobileSelectedClient(): ?Clientes
    {
        $clienteId = data_get($this->data, 'id_cliente');

        return $clienteId ? Clientes::find($clienteId) : null;
    }

    public function getMobileSelectedCredit(): ?Creditos
    {
        $creditoId = data_get($this->data, 'id_credito');

        if (! $creditoId) {
            return null;
        }

        return Creditos::query()
            ->with(['abonos' => function ($query) {
                $query->latest('fecha_pago');
            }, 'conceptosCredito'])
            ->find($creditoId);
    }

    public function getMobileClientSummary(): ?array
    {
        $cliente = $this->getMobileSelectedClient();
        $credito = $this->getMobileSelectedCredit();

        if (! $cliente || ! $credito) {
            return null;
        }

        $abonos = (int) $credito->abonos->where('es_devolucion', false)->count();
        $totalAbonado = (float) $credito->abonos
            ->reduce(fn ($carry, $abono) => $carry + ($abono->es_devolucion ? -1 : 1) * (float) $abono->monto_abono, 0);
        $pagadas = $abonos;
        $pendientes = max(0, (int) ($credito->numero_cuotas ?? 0) - $pagadas);
        $diasTranscurridos = $credito->fecha_credito
            ? max(0, Carbon::parse($credito->fecha_credito)->startOfDay()->diffInDays(now()->startOfDay()))
            : 0;
        $fechaVencimientoVencida = $credito->fecha_vencimiento
            ? Carbon::parse($credito->fecha_vencimiento)->startOfDay()->lt(now()->startOfDay())
            : false;
        $diasVencidos = 0;
        $atrasadas = 0;

        if ($credito->fecha_proximo_pago && Carbon::parse($credito->fecha_proximo_pago)->isPast()) {
            $diasVencidos = Carbon::parse($credito->fecha_proximo_pago)->startOfDay()->diffInDays(now()->startOfDay());
            $atrasadas = min(
                $pendientes,
                $diasVencidos
            );
        }

        return [
            'nombre' => $cliente->nombre_completo,
            'dias_transcurridos' => $diasTranscurridos,
            'dias_vencidos' => $diasVencidos,
            'documento' => $cliente->numero_documento ?: '-',
            'fecha_credito' => data_get($this->data, 'fecha_credito') ?: optional($credito->fecha_credito)->format('d M Y'),
            'fecha_vencimiento' => data_get($this->data, 'fecha_vencimiento') ?: optional($credito->fecha_vencimiento)->format('d M Y'),
            'fecha_vencimiento_vencida' => $fechaVencimientoVencida,
            'ultimo_pago' => optional($credito->abonos->first()?->fecha_pago)->format('d M Y') ?: '-',
            'valor_credito' => (float) $credito->valor_credito,
            'porcentaje' => (float) $credito->porcentaje_interes,
            'dias' => (int) ($credito->dias_plazo ?? 0),
            'saldo' => (float) data_get($this->data, 'saldo_anterior', $credito->saldo_actual),
            'abonos' => $abonos,
            'total_abonado' => $totalAbonado,
            'cuota' => (float) data_get($this->data, 'valor_cuota', $credito->valor_cuota),
            'pagadas' => $pagadas,
            'pendientes' => $pendientes,
            'atrasadas' => $atrasadas,
            'usuario_creador' => $credito->usuarioCreador?->name ?? '---',
            'suma_abonos' => $credito->abonos->where('es_devolucion', false)->sum('monto_abono'),
            'entrega' => $credito->conceptosCredito->map(fn($c) => "{$c->tipo_concepto}: S/ " . number_format($c->monto, 2))->join(' | '),
        ];
    }

    public function getMobileHistorialUrl(): ?string
    {
        $creditoId = data_get($this->data, 'id_credito');

        return $creditoId
            ? route('filament.resources.creditos.historial-credito', ['credito' => $creditoId])
            : null;
    }

    public function getMobileTipoConceptoOptions(): array
    {
        return [
            'Efectivo' => 'Efectivo',
            'Yape' => 'Yape',
            'Abono completar p.' => 'Abono completar p.',
            'Abono sin firma Chis' => 'Abono sin firma Chis',
            'Abono no Registrado' => 'Abono no Registrado',
        ];
    }

    public function getMobileMontoLabel(): string
    {
        return $this->getCurrentMobileTipoConcepto() ?: 'Abono';
    }

    public function getCurrentMobileTipoConcepto(): ?string
    {
        return data_get($this->data, 'conceptosabonos.0.tipo_concepto', $this->metodo_pago);
    }

    public function shouldShowMobileYapeSelector(): bool
    {
        return $this->getCurrentMobileTipoConcepto() === 'Yape';
    }

    public function shouldShowMobileComprobante(): bool
    {
        return in_array($this->getCurrentMobileTipoConcepto(), ['Yape', 'Efectivo', 'Abono no Registrado'], true);
    }

    public function shouldShowMobileYapeCompletedFilter(): bool
    {
        try {
            $settings = app(GeneralSettings::class);

            return ($settings->enable_yape_filter ?? true)
                && $this->shouldShowMobileYapeSelector()
                && ! (bool) data_get($this->data, 'es_devolucion', false);
        } catch (\Exception $e) {
            return $this->shouldShowMobileYapeSelector()
                && ! (bool) data_get($this->data, 'es_devolucion', false);
        }
    }

    public function shouldShowMobileDevolucionToggle(): bool
    {
        try {
            $settings = app(GeneralSettings::class);

            return $settings->enable_devolucion_filter ?? false;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function shouldShowMobileSegundoRecorridoToggle(): bool
    {
        try {
            $settings = app(GeneralSettings::class);

            return $settings->enable_segundo_recorrido_filter ?? false;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function getMobileYapeOptions(): array
    {
        $options = [];
        $selected = data_get($this->data, 'nombres_yape_del_dia', data_get($this->data, 'id_yape_cliente'));

        $yapeClientes = \App\Models\YapeCliente::query()
            ->whereNotNull('nombre')
            ->where('nombre', '!=', '')
            ->with('abonos')
            ->get();

        foreach ($yapeClientes as $yapeCliente) {
            $yapeadoReal = 0;

            foreach ($yapeCliente->abonos as $abono) {
                $yapeadoReal += $abono->es_devolucion ? -$abono->monto_abono : $abono->monto_abono;
            }

            if ($yapeadoReal < (float) $yapeCliente->monto || (string) $selected === (string) $yapeCliente->id) {
                $options[$yapeCliente->id] = $yapeCliente->nombre;
            }
        }

        asort($options);

        return $options;
    }

    public function decrementMobileAbono(): void
    {
        $current = (float) data_get($this->data, 'monto_abono', 0);
        $step = $this->getMobileAbonoStep();
        $next = max($step, $current - $step);

        $this->syncMobileAbonoState($next);
    }

    public function incrementMobileAbono(): void
    {
        $current = (float) data_get($this->data, 'monto_abono', 0);
        $step = $this->getMobileAbonoStep();
        $max = $this->getMobileMaxAbono();
        $next = min($max, $current + $step);

        $this->syncMobileAbonoState($next);
    }

    public function updatedData($value, $key): void
    {
        if ($key === 'monto_abono') {
            if (blank($value)) {
                data_set($this->data, 'monto_abono', null);
                data_set($this->data, 'conceptosabonos.0.monto', null);
                return;
            }
            $this->syncMobileAbonoState((float) $value);
            return;
        }

        if ($key === 'nombres_yape_del_dia') {
            $yapeCliente = $value ? \App\Models\YapeCliente::find($value) : null;

            data_set($this->data, 'id_yape_cliente', $yapeCliente?->id);
            data_set($this->data, 'nombre_yape', $yapeCliente?->nombre ?? '');
            $this->resetErrorBag('data.nombres_yape_del_dia');
            return;
        }

        if ($key === 'conceptosabonos.0.tipo_concepto') {
            $this->metodo_pago = $value;

            if ($value !== 'Yape') {
                data_set($this->data, 'nombres_yape_del_dia', null);
                data_set($this->data, 'id_yape_cliente', null);
                data_set($this->data, 'nombre_yape', '');
                data_set($this->data, 'mostrar_solo_completados', false);
                $this->resetErrorBag('data.nombres_yape_del_dia');
            }

            return;
        }

        if ($key === 'es_devolucion') {
            $monto = data_get($this->data, 'monto_abono');
            if (!blank($monto)) {
                $this->syncMobileAbonoState((float) $monto);
            }
            return;
        }

        if ($key === 'activar_segundo_recorrido') {
            $this->applyMobileSegundoRecorridoState((bool) $value);
        }
    }

    protected function getMobileMaxAbono(): float
    {
        return max(0.01, (float) data_get($this->data, 'saldo_anterior', 0.01));
    }

    protected function syncMobileAbonoState(float $amount): void
    {
        $amount = round($amount, 2);

        if (! (bool) data_get($this->data, 'es_devolucion', false)) {
            $amount = min($amount, $this->getMobileMaxAbono());
        }

        data_set($this->data, 'monto_abono', $this->formatMobileAmountForInput($amount));
        data_set($this->data, 'conceptosabonos.0.monto', $this->formatMobileAmountForInput($amount));
    }

    protected function getMobileAbonoStep(): float
    {
        return max(0.01, (float) data_get($this->data, 'valor_cuota', data_get($this->data, 'monto_abono', 0.01)));
    }

    public function getMobileComprobanteUrl(): ?string
    {
        if ($this->mobileComprobanteUpload instanceof TemporaryUploadedFile) {
            return $this->mobileComprobanteUpload->temporaryUrl();
        }

        if ($this->mobileComprobanteRemoved) {
            return null;
        }

        $comprobante = data_get($this->data, 'conceptosabonos.0.foto_comprobante');

        if (is_array($comprobante)) {
            $comprobante = reset($comprobante) ?: null;
        }

        if ($comprobante instanceof TemporaryUploadedFile) {
            return $comprobante->temporaryUrl();
        }

        if (is_string($comprobante) && filled($comprobante)) {
            return asset('storage/' . $comprobante);
        }

        $recordComprobante = $this->record?->conceptosabonos()->value('foto_comprobante');

        if (is_string($recordComprobante) && filled($recordComprobante)) {
            return asset('storage/' . $recordComprobante);
        }

        return null;
    }

    public function updatedMobileComprobanteUpload(): void
    {
        $this->mobileComprobanteRemoved = false;
        $this->mobileComprobantePreviewUrl = $this->mobileComprobanteUpload instanceof TemporaryUploadedFile
            ? $this->mobileComprobanteUpload->temporaryUrl()
            : null;
    }

    public function clearMobileComprobante(): void
    {
        $this->mobileComprobanteUpload = null;
        $this->mobileComprobanteRemoved = true;
        $this->mobileComprobantePreviewUrl = null;

        data_set($this->data, 'conceptosabonos.0.foto_comprobante', null);
    }

    public function submitMobileAbono(): void
    {
        if (! $this->validateResponsiveMobileRequirements()) {
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');
            return;
        }

        $this->syncResponsiveConceptoState();
        $this->dispatchBrowserEvent('mobile-abono-submit-started');
        $this->save();
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['conceptosabonos'] = $this->normalizeConceptosComprobanteUploads(
            $this->buildResponsiveConceptosPayload($data['conceptosabonos'] ?? [])
        );
        data_set($this->data, 'conceptosabonos', $data['conceptosabonos']);

        $usarSegundaFecha = (bool) ($data['usar_segunda_fecha'] ?? data_get($this->data, 'usar_segunda_fecha', false));
        $data['segunda_fecha'] = $usarSegundaFecha
            ? (data_get($this->data, 'segunda_fecha') ?: ($data['segunda_fecha'] ?? null))
            : null;

        unset($data['usar_segunda_fecha']);

        return $data;
    }

    protected function applyMobileSegundoRecorridoState(bool $value): void
    {
        $creditoId = data_get($this->data, 'id_credito');

        if ($creditoId) {
            Creditos::where('id_credito', $creditoId)->update([
                'segundo_recorrido' => $value,
            ]);

            Notification::make()
                ->title($value ? 'Segundo recorrido activado' : 'Segundo recorrido desactivado')
                ->body($value
                    ? 'El crédito ha sido marcado como segundo recorrido automáticamente.'
                    : 'El crédito ya no está marcado como segundo recorrido.')
                ->success()
                ->send();
        }
    }

    protected function getRedirectUrl(): string
    {
        // Verificar si viene desde el historial de abonos usando la sesión
        if (session('return_to_credito_view') && session('credito_id_return')) {
            $creditoId = session('credito_id_return');
            
            // Limpiar la sesión
            session()->forget(['return_to_credito_view', 'credito_id_return']);
            
            return CreditosResource::getUrl('view', ['record' => $creditoId]);
        }
        
        // Si no viene del historial, regresar a la vista normal de abonos con filtro de cliente
        session()->put('abonos_cliente_id', $this->record->id_cliente);

        return $this->getResource()::getUrl('index');
    }

    protected function beforeSave(): void
    {
        if (!$this->record || $this->puedeModificarAbono($this->record)) {
            return;
        }

        Notification::make()
            ->title('No se puede editar este abono')
            ->body($this->getMensajeBloqueo($this->record))
            ->warning()
            ->duration(8000)
            ->send();

        $this->halt();
    }

    protected function afterSave(): void
    {
        $abono = $this->record;
        $this->persistResponsiveComprobante();

        DB::transaction(function () use ($abono) {
            $credito = $abono->credito()->lockForUpdate()->first();
            if (! $credito) {
                throw new \Exception('Crédito asociado no encontrado.');
            }

            $oldImpact = $this->originalEsDevolucion ? 0.0 : (float) $this->originalMontoAbono;
            $newImpact = ((bool) $abono->es_devolucion) ? 0.0 : (float) $abono->monto_abono;
            $diff = round($newImpact - $oldImpact, 2);

            if ($diff > 0.0001) {
                if (((float) $credito->saldo_actual) + 0.0001 < $diff) {
                    throw new \Exception('El abono no puede superar el saldo actual');
                }
                $credito->saldo_actual = round(((float) $credito->saldo_actual) - $diff, 2);
                $credito->save();
            } elseif ($diff < -0.0001) {
                $credito->saldo_actual = round(((float) $credito->saldo_actual) + abs($diff), 2);
                $credito->save();
            }

            $saldoPosterior = (float) $credito->saldo_actual;
            $saldoAnterior = ((bool) $abono->es_devolucion) ? $saldoPosterior : round($saldoPosterior + $newImpact, 2);

            $abono->saldo_anterior = $saldoAnterior;
            $abono->saldo_posterior = $saldoPosterior;
            $abono->save();
        });

        $clienteNombre = $abono->cliente?->nombre . ' ' . $abono->cliente?->apellido;
        $rutaNombre = $abono->ruta?->nombre ?? 'Ruta desconocida';

        LogActividad::registrar(
            'Abonos',
            "Actualizó un abono de la ruta {$rutaNombre} para el cliente {$clienteNombre} del día " . $abono->fecha_pago->format('d M Y') . " por S/" . number_format($abono->monto_abono, 2),
            [
                'abono_id' => $abono->id_abono,
                'cliente_id' => $abono->id_cliente,
                'ruta_id' => $abono->id_ruta,
                'fecha_pago' => $abono->fecha_pago->format('Y-m-d'),
                'monto_abono' => $abono->monto_abono,
            ]
        );

        $this->originalMontoAbono = (float) ($abono->monto_abono ?? 0);
        $this->originalEsDevolucion = (bool) ($abono->es_devolucion ?? false);
        $this->originalCreditoId = $abono->id_credito ? (int) $abono->id_credito : null;
    }

    protected function normalizeConceptosComprobanteUploads(array $conceptos): array
    {
        if ($this->mobileComprobanteRemoved) {
            $conceptos[0]['foto_comprobante'] = null;

            return $conceptos;
        }

        foreach ($conceptos as $index => $concepto) {
            $comprobante = $concepto['foto_comprobante'] ?? null;

            if (is_array($comprobante)) {
                $comprobante = reset($comprobante) ?: null;
            }

            if ($comprobante instanceof TemporaryUploadedFile) {
                $conceptos[$index]['foto_comprobante'] = $comprobante->store('comprobantes/abonos', 'public');
            }
        }

        return $conceptos;
    }

    protected function persistResponsiveComprobante(): void
    {
        if (! $this->record) {
            return;
        }

        $conceptoAbono = $this->record->conceptosabonos()->first();

        if (! $conceptoAbono) {
            return;
        }

        if ($this->mobileComprobanteRemoved) {
            $conceptoAbono->update(['foto_comprobante' => null]);
            data_set($this->data, 'conceptosabonos.0.foto_comprobante', null);
            $this->mobileComprobantePreviewUrl = null;

            return;
        }

        if (! ($this->mobileComprobanteUpload instanceof TemporaryUploadedFile)) {
            return;
        }

        $path = $this->mobileComprobanteUpload->store('comprobantes/abonos', 'public');

        $conceptoAbono->update(['foto_comprobante' => $path]);
        data_set($this->data, 'conceptosabonos.0.foto_comprobante', $path);
        $this->mobileComprobantePreviewUrl = asset('storage/' . $path);

        $this->mobileComprobanteUpload = null;
        $this->mobileComprobanteRemoved = false;
    }

    protected function buildResponsiveConceptosPayload(array $conceptos): array
    {
        $baseConcepto = $conceptos[0] ?? [];
        $tipoConcepto = data_get($this->data, 'conceptosabonos.0.tipo_concepto', $this->metodo_pago);
        $monto = data_get($this->data, 'conceptosabonos.0.monto', data_get($this->data, 'monto_abono'));
        $referencia = data_get($this->data, 'conceptosabonos.0.referencia', '');

        $conceptos[0] = array_merge($baseConcepto, [
            'tipo_concepto' => $tipoConcepto,
            'monto' => number_format((float) $monto, 2, '.', ''),
            'referencia' => $referencia,
        ]);

        if (! array_key_exists('foto_comprobante', $conceptos[0])) {
            $conceptos[0]['foto_comprobante'] = data_get($this->data, 'conceptosabonos.0.foto_comprobante');
        }

        return $conceptos;
    }

    protected function syncResponsiveConceptoState(): void
    {
        $conceptos = $this->buildResponsiveConceptosPayload(data_get($this->data, 'conceptosabonos', []));

        data_set($this->data, 'conceptosabonos', $conceptos);
    }

    protected function validateResponsiveMobileRequirements(): bool
    {
        $this->resetErrorBag('data.nombres_yape_del_dia');

        if ($this->shouldShowMobileYapeSelector() && blank(data_get($this->data, 'nombres_yape_del_dia'))) {
            $this->addError('data.nombres_yape_del_dia', 'Selecciona un nombre Yape del dia.');

            return false;
        }

        return true;
    }

    protected function syncMobileComprobantePreviewUrl(): void
    {
        $this->mobileComprobantePreviewUrl = $this->getMobileComprobanteUrl();
    }

    protected function formatMobileAmountForInput(?float $amount): ?string
    {
        if ($amount === null) {
            return null;
        }

        $amount = round($amount, 2);

        if ((float) intval($amount) === $amount) {
            return (string) intval($amount);
        }

        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }

    private function puedeModificarAbono(Abonos $abono): bool
    {
        $credito = $abono->credito ?? Creditos::find($abono->id_credito);

        if (!$credito) {
            return false;
        }

        return !$credito->tieneOtroCreditoActivo();
    }

    private function getMensajeBloqueo(Abonos $abono): string
    {
        $credito = $abono->credito ?? Creditos::find($abono->id_credito);
        $otroCreditoActivo = $credito?->obtenerOtroCreditoActivo();

        if ($otroCreditoActivo) {
            return 'No se puede modificar este abono porque el cliente ya tiene otro credito activo (#' . $otroCreditoActivo->id_credito . ').';
        }

        return 'No se puede modificar este abono porque el credito asociado ya no esta activo.';
    }

    // Ocultar el botón de eliminar en la página de edición
    protected function getActions(): array
    {
        return [
            // Sin DeleteAction según solicitud. Se pueden agregar otras acciones si se necesitan.
        ];
    }
}
