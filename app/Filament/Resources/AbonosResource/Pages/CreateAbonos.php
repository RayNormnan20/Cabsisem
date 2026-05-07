<?php

namespace App\Filament\Resources\AbonosResource\Pages;

use App\Filament\Resources\AbonosResource;
use App\Filament\Resources\AbonosResource\Pages\Concerns\HasResponsiveMobileView;
use App\Models\Clientes;
use App\Models\Concepto;
use App\Models\ConceptoAbono;
use App\Models\Creditos;
use App\Models\Ruta;
use App\Models\LogActividad;
use App\Settings\GeneralSettings;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Session;
use Livewire\TemporaryUploadedFile;
use Carbon\Carbon;

class CreateAbonos extends CreateRecord
{
    use HasResponsiveMobileView;

    protected static string $resource = AbonosResource::class;
    protected static string $view = 'filament.resources.abonos-resource.create-abonos-responsive';

    public ?int $currentRutaId = null;
    public $cliente_id;
    public $clientes;
    public $metodo_pago; // Nueva propiedad para el método de pago
    public bool $mobileSummaryExpanded = false;
    public bool $mobileCommentsExpanded = false;
    public bool $creatingAbono = false;
    public bool $mobileSubmittingAbono = false;
    public $mobileComprobanteUpload = null;
    public bool $mobileComprobanteRemoved = false;
    public ?string $mobileComprobantePreviewUrl = null;

    public function getView(): string
    {
        return static::$view;
    }

    public function mount(): void
    {
        parent::mount();
            $this->currentRutaId = Session::get('selected_ruta_id');

        // Obtener lista de clientes con créditos activos
        $this->clientes = Clientes::whereHas('creditos', fn($q) => $q->where('saldo_actual', '>', 0))
            ->when($this->currentRutaId, function($query) {
                $query->where('id_ruta', $this->currentRutaId);
            })
            ->orderBy('nombre')
            ->get()
            ->pluck('nombre_completo', 'id_cliente')
            ->toArray();

        // Obtener método de pago de la URL si existe
        $this->metodo_pago = request()->query('metodo_pago');

        // Precargar datos si viene con cliente_id
        $this->cliente_id = request()->query('cliente_id');
        if ($this->cliente_id) {
            $this->cargarDatosCliente($this->cliente_id);
        }

        $this->syncMobileComprobantePreviewUrl();
    }

    public function cargarDatosCliente($clienteId = null)
    {
        // Si no se pasa clienteId como parámetro, intentar obtenerlo de los datos del formulario
        if (!$clienteId) {
            $clienteId = $this->data['id_cliente'] ?? null;
        }

        if (!$clienteId) {
            return;
        }

        $cliente = Clientes::find($clienteId);

        if (!$cliente) {
            return;
        }

        $this->cliente_id = $clienteId;
        $credito = Creditos::where('id_cliente', $clienteId)
            ->where('saldo_actual', '>', 0)
            ->first();

        // NO establecer automáticamente el nombre del cliente como nombre Yape
        // El usuario debe seleccionar manualmente un nombre Yape del día
        $nombreYape = '';

        if ($credito) {
            // Para créditos adicionales, la cuota es el porcentaje_interes (cuota diaria)
            $cuotaAMostrar = $credito->es_adicional ? $credito->porcentaje_interes : $credito->valor_cuota;

            // Calcular saldo según tipo de crédito
            if ($credito->es_adicional) {
                $saldoMostrar = (float) $credito->saldo_actual;
            } else {
                $montoTotalConIntereses = (float) $credito->valor_credito * (1 + ((float) $credito->porcentaje_interes / 100));
                $descuentoAplicado = (float) ($credito->descuento_aplicado ?? 0);
                $totalAbonosNoDevolucion = (float) \App\Models\Abonos::where('id_credito', $credito->id_credito)
                    ->where('es_devolucion', false)
                    ->sum('monto_abono');
                $saldoMostrar = $montoTotalConIntereses - $descuentoAplicado - $totalAbonosNoDevolucion;
            }

            $formData = [
                'id_cliente' => $clienteId,
                'id_credito' => $credito->id_credito,
                'cliente_nombre' => $cliente->nombre,
                'fecha_credito' => $credito->fecha_credito->format('d/m/Y'),
                'fecha_vencimiento' => $credito->fecha_vencimiento->format('d/m/Y'),
                'saldo_anterior' => number_format($saldoMostrar, 2, '.', ''),
                'monto_abono' => $this->formatMobileAmountForInput($cuotaAMostrar),
                'valor_cuota' => $this->formatMobileAmountForInput($cuotaAMostrar),
                'cuota' => $credito->cuota_diaria,
                'nombre_yape' => $nombreYape,
                'id_yape_cliente' => null, // Asegurar que no hay YapeCliente seleccionado por defecto
            ];

            // Si hay un método de pago específico, agregar datos iniciales
            if ($this->metodo_pago) {
                $formData['conceptosabonos'] = [
                    [
                        'tipo_concepto' => $this->metodo_pago,
                        'monto' => $cuotaAMostrar,
                        'referencia' => '',
                        'foto_comprobante' => null
                    ]
                ];
            }

            $this->form->fill($formData);
        } else {
            $this->notify('warning', 'El cliente no tiene créditos activos');
            $this->form->fill([
                'id_cliente' => $clienteId,
                'cliente_nombre' => $cliente->nombre,
                'nombre_yape' => $nombreYape,
                'id_yape_cliente' => null, // Asegurar que no hay YapeCliente seleccionado por defecto
            ]);
        }
    }

    public function shouldUseResponsiveCloseView(): bool
    {
        if (! $this->shouldEnableResponsiveMobileView()) {
            return false;
        }

        return filled($this->cliente_id)
            && filled($this->metodo_pago);
    }

    public function getMobilePageTitle(): string
    {
        return 'Crear Abono';
    }

    public function getMobileSubmitLabel(): string
    {
        return 'PAGAR';
    }

    public function shouldShowMobileHeaderActions(): bool
    {
        return false;
    }

    public function shouldShowMobileInnerHeader(): bool
    {
        return true;
    }

    public function getResponsiveFormSubmitMethod(): string
    {
        return 'create';
    }

    public function shouldShowMobileTipoConceptoSelector(): bool
    {
        return false;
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

    public function confirmToggleMobileSegundoRecorrido(): void
    {
        $next = ! (bool) data_get($this->data, 'activar_segundo_recorrido', false);

        data_set($this->data, 'activar_segundo_recorrido', $next);
        $this->applyMobileSegundoRecorridoState($next);

        /* ESTE DE ACA DECIDE SI VA A INDEX CUANDO SE ACTIVA EL SEGUNDO RECORRIDO DEL CREDITO
        DESDE LA VISTA DE ABONOS
        if ($next && $this->shouldUseResponsiveCloseView()) {
            $this->redirect($this->getResource()::getUrl('index'));
        }
            */
    }

    public function getMobileSelectedClient(): ?Clientes
    {
        $clienteId = data_get($this->data, 'id_cliente', $this->cliente_id);

        if (! $clienteId) {
            return null;
        }

        return Clientes::find($clienteId);
    }

    public function getMobileSelectedCredit(): ?Creditos
    {
        $creditoId = data_get($this->data, 'id_credito');

        $query = Creditos::query()->with(['abonos' => function ($query) {
            $query->latest('fecha_pago');
        }]);

        if ($creditoId) {
            return $query->find($creditoId);
        }

        $clienteId = data_get($this->data, 'id_cliente', $this->cliente_id);

        if (! $clienteId) {
            return null;
        }

        return $query
            ->where('id_cliente', $clienteId)
            ->where('saldo_actual', '>', 0)
            ->first();
    }

    public function getMobileClientSummary(): ?array
    {
        $cliente = $this->getMobileSelectedClient();
        $credito = $this->getMobileSelectedCredit();

        if (! $cliente || ! $credito) {
            return null;
        }

        $saldo = $this->calculateDisplayedSaldo($credito);
        $cuota = $credito->es_adicional ? (float) $credito->porcentaje_interes : (float) $credito->valor_cuota;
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
        $diasVencidos = $credito->fecha_vencimiento && Carbon::parse($credito->fecha_vencimiento)->startOfDay()->isPast()
            ? Carbon::parse($credito->fecha_vencimiento)->startOfDay()->diffInDays(now()->startOfDay())
            : 0;

        $atrasadas = 0;
        if ($credito->fecha_proximo_pago && Carbon::parse($credito->fecha_proximo_pago)->isPast()) {
            $atrasadas = min(
                $pendientes,
                Carbon::parse($credito->fecha_proximo_pago)->startOfDay()->diffInDays(now()->startOfDay())
            );
        }

        return [
            'nombre' => $cliente->nombre_completo,
            'dias_transcurridos' => $diasTranscurridos,
            'dias_vencidos' => $diasVencidos,
            'documento' => $cliente->numero_documento ?: '-',
            'fecha_credito' => optional($credito->fecha_credito)->format('d M Y') ?: '-',
            'fecha_vencimiento' => optional($credito->fecha_vencimiento)->format('d M Y') ?: '-',
            'fecha_vencimiento_vencida' => $fechaVencimientoVencida,
            'ultimo_pago' => optional($credito->abonos->first()?->fecha_pago)->format('d M Y') ?: '-',
            'valor_credito' => (float) $credito->valor_credito,
            'porcentaje' => (float) $credito->porcentaje_interes,
            'dias' => (int) ($credito->dias_plazo ?? 0),
            'saldo' => $saldo,
            'abonos' => $abonos,
            'total_abonado' => $totalAbonado,
            'cuota' => $cuota,
            'pagadas' => $pagadas,
            'pendientes' => $pendientes,
            'atrasadas' => $atrasadas,
            'usuario_creador' => $credito->usuarioCreador?->name ?? '---',
            'suma_abonos' => $credito->abonos->where('es_devolucion', false)->sum('monto_abono'),
        ];
    }

    public function getMobileHistorialUrl(): ?string
    {
        $credito = $this->getMobileSelectedCredit();

        return $credito
            ? route('filament.resources.creditos.historial-credito', ['credito' => $credito->id_credito])
            : null;
    }

    public function getMobileMontoLabel(): string
    {
        return $this->getCurrentMobileTipoConcepto() ?: 'Abono';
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

    public function getMobileTipoConceptoOptions(): array
    {
        return [
            'Efectivo' => 'Efectivo',
            'Yape' => 'Yape',
            'Abono completar p.' => 'Abono completar p.',
            'Abono sin firma Chis' => 'Abono sin firma Chis',
            'otros egresos' => 'otros egresos',
            'otro ingresos' => 'otro ingresos',
            'Abono Sobrante COB' => 'Abono Sobrante COB',
            'Abono Faltante COB' => 'Abono Faltante COB',
            'Efectivo CLi. No Regis.' => 'Efectivo CLi. No Regis.',
            'Entrega Caja COBRADOR' => 'Entrega Caja COBRADOR',
            'Abono de Descuento' => 'Abono de Descuento',
            'ENTREGA E.' => 'ENTREGA E.',
            'Abono no Registrado' => 'Abono no Registrado',
        ];
    }

    public function getCurrentMobileTipoConcepto(): ?string
    {
        return data_get($this->data, 'conceptosabonos.0.tipo_concepto', $this->metodo_pago);
    }

    public function getMobileYapeOptions(): array
    {
        $options = [];
        $esDevolucion = (bool) data_get($this->data, 'es_devolucion', false);
        $mostrarSoloCompletados = (bool) data_get($this->data, 'mostrar_solo_completados', false);
        $clienteId = data_get($this->data, 'id_cliente', $this->cliente_id);

        $yapeClientes = \App\Models\YapeCliente::query()
            ->whereNotNull('nombre')
            ->where('nombre', '!=', '')
            ->with('abonos')
            ->when($esDevolucion && $clienteId, fn ($query) => $query->where('id_cliente', $clienteId))
            ->get();

        foreach ($yapeClientes as $yapeCliente) {
            $yapeadoReal = 0;

            foreach ($yapeCliente->abonos as $abono) {
                $yapeadoReal += $abono->es_devolucion ? -$abono->monto_abono : $abono->monto_abono;
            }

            $montoAjustado = (float) $yapeCliente->monto;

            if ($esDevolucion) {
                if ($yapeadoReal > $montoAjustado) {
                    $exceso = $yapeadoReal - $montoAjustado;
                    $options[$yapeCliente->id] = $yapeCliente->nombre . ' (Exceso: S/' . number_format($exceso, 2) . ')';
                }
                continue;
            }

            if ($mostrarSoloCompletados) {
                if ($yapeadoReal >= $montoAjustado) {
                    $options[$yapeCliente->id] = $yapeCliente->nombre;
                }
                continue;
            }

            if ($yapeadoReal < $montoAjustado) {
                $options[$yapeCliente->id] = $yapeCliente->nombre;
            }
        }

        asort($options);

        $selected = data_get($this->data, 'nombres_yape_del_dia');
        if ($selected && ! isset($options[$selected])) {
            $yapeCliente = \App\Models\YapeCliente::find($selected);
            if ($yapeCliente && $yapeCliente->nombre) {
                $options[$selected] = $yapeCliente->nombre;
            }
        }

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
        if (blank($value)) {
                data_set($this->data, 'monto_abono', null);
                data_set($this->data, 'conceptosabonos.0.monto', null);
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

    protected function getMobileAbonoStep(): float
    {
        return max(0.01, (float) data_get($this->data, 'valor_cuota', data_get($this->data, 'monto_abono', 0.01)));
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

    public function submitMobileAbono(): void
    {
        if ($this->mobileSubmittingAbono) {
            return;
        }

        if (! $this->validateResponsiveMobileRequirements()) {
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');
            return;
        }

        $this->syncResponsiveConceptoState();
        $this->dispatchBrowserEvent('mobile-abono-submit-started');
        $this->mobileSubmittingAbono = true;

        try {
            $this->create();
        } catch (\Throwable $exception) {
            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');

            throw $exception;
        }
    }

    public function create(bool $another = false): void
    {
        if ($this->creatingAbono) {
            return;
        }

        $this->creatingAbono = true;

        try {
            parent::create($another);
        } catch (\Throwable $exception) {
            $this->creatingAbono = false;
            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');

            throw $exception;
        }
    }

    protected function applyMobileSegundoRecorridoState(bool $value): void
    {
        $creditoId = data_get($this->data, 'id_credito');

        if ($creditoId) {
            Creditos::where('id_credito', $creditoId)->update([
                'segundo_recorrido' => $value,
            ]);

            \Filament\Notifications\Notification::make()
                ->title($value ? 'Segundo recorrido activado' : 'Segundo recorrido desactivado')
                ->body($value
                    ? 'El crédito ha sido marcado como segundo recorrido automáticamente.'
                    : 'El crédito ya no está marcado como segundo recorrido.')
                ->success()
                ->send();
        }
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

    protected function calculateDisplayedSaldo(Creditos $credito): float
    {
        if ($credito->es_adicional) {
            return round((float) $credito->saldo_actual, 2);
        }

        $montoTotalConIntereses = (float) $credito->valor_credito * (1 + ((float) $credito->porcentaje_interes / 100));
        $descuentoAplicado = (float) ($credito->descuento_aplicado ?? 0);
        $totalAbonosNoDevolucion = (float) \App\Models\Abonos::where('id_credito', $credito->id_credito)
            ->where('es_devolucion', false)
            ->sum('monto_abono');

        return round($montoTotalConIntereses - $descuentoAplicado - $totalAbonosNoDevolucion, 2);
    }
    protected function getHeader(): View
    {
        return view('filament.resources.abonos-resource.selector-cliente', [
            'clientes' => $this->clientes,
            'cliente_id' => $this->cliente_id,
        ]);
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['conceptosabonos'] = $this->normalizeConceptosComprobanteUploads(
            $this->buildResponsiveConceptosPayload($data['conceptosabonos'] ?? [])
        );
        data_set($this->data, 'conceptosabonos', $data['conceptosabonos']);

        if (empty($data['id_cliente'])) {
            throw new \Exception('No se especificó un cliente para el abono');
        }

        // Buscar el crédito activo del cliente
        $credito = Creditos::where('id_cliente', $data['id_cliente'])
            ->where('saldo_actual', '>', 0)
            ->first();

        if (!$credito) {
            throw new \Exception('El cliente no tiene créditos activos');
        }

       // $id_ruta = $this->obtenerIdRutaUsuario();
        $montoAbono = round((float) ($data['monto_abono'] ?? 0), 2);

        // Obtener el concepto "Abono" de la tabla conceptos
        $conceptoAbono = Concepto::where('nombre', 'Abono')->first();

        if (!$conceptoAbono) {
            throw new \Exception('El concepto "Abono" no existe en la tabla de conceptos');
        }

        // Asignar el id_concepto del abono
        $data['id_concepto'] = $conceptoAbono->id;

        // Calcular los saldos
        $data['id_credito'] = $credito->id_credito;
        $data['id_ruta'] = $this->currentRutaId;
        $data['id_usuario'] = auth()->id(); // Asignar el usuario autenticado
        // Recalcular saldo anterior usando la misma fórmula del historial para coherencia
        if ($credito->es_adicional) {
            $saldoAnterior = (float) $credito->saldo_actual;
        } else {
            $montoTotalConIntereses = (float) $credito->valor_credito * (1 + ((float) $credito->porcentaje_interes / 100));
            $descuentoAplicado = (float) ($credito->descuento_aplicado ?? 0);
            $totalAbonosNoDevolucion = (float) \App\Models\Abonos::where('id_credito', $credito->id_credito)
                ->where('es_devolucion', false)
                ->sum('monto_abono');
            $saldoAnterior = $montoTotalConIntereses - $descuentoAplicado - $totalAbonosNoDevolucion;
        }
        $data['saldo_anterior'] = round($saldoAnterior, 2);

        // Si es devolución, no descontar del saldo del crédito
        $esDevolucion = $data['es_devolucion'] ?? false;
        if ($esDevolucion) {
            $data['saldo_posterior'] = round($saldoAnterior, 2);
        } else {
            // Validar que el abono no supere el saldo
            if ($montoAbono > $saldoAnterior + 0.0001) {
                throw new \Exception('El abono no puede superar el saldo actual');
            }
            $data['saldo_posterior'] = round(max(0, $saldoAnterior - $montoAbono), 2);
        }

        $data['fecha_pago'] = now();

        // Establecer el checkbox activar_segundo_recorrido basado en el estado del crédito
        $data['activar_segundo_recorrido'] = $credito->segundo_recorrido ?? false;

        // Actualizar el crédito con el nuevo saldo y ruta solo si NO es devolución
        if (!$esDevolucion) {
            $credito->saldo_actual = $data['saldo_posterior'];
            $credito->save();
        }

        // SOLO guardar el id_yape_cliente si existe, sin crear/actualizar YapeCliente
        // El id_yape_cliente ya viene en $data desde el formulario
        // No hacemos nada más con el nombre_yape

        return $data;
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

    protected function formatMobileAmountForInput(float $amount): string
    {
        $amount = round($amount, 2);

        if ((float) intval($amount) === $amount) {
            return (string) intval($amount);
        }

        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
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
        $this->mobileComprobantePreviewUrl = asset('storage/' . $path);

        $this->mobileComprobanteUpload = null;
        $this->mobileComprobanteRemoved = false;
    }

    protected function afterCreate(): void
    {
        $this->persistResponsiveComprobante();

        // Confirmar que el crédito se actualizó correctamente
        $credito = Creditos::find($this->record->id_credito);
        if ($credito) {
            // Solo actualizar el saldo si NO es devolución
            if (!$this->record->es_devolucion) {
                $credito->saldo_actual = $this->record->saldo_posterior;
            }

            // Si el crédito tenía segundo_recorrido = true, cambiarlo a false después del abono
            if ($credito->segundo_recorrido) {
                $credito->segundo_recorrido = false;

                // Mostrar notificación
                \Filament\Notifications\Notification::make()
                    ->title('Segundo recorrido completado y desactivado')
                    ->success()
                    ->send();
            }

            $credito->save();
        }



        // Obtener nombre completo del cliente y nombre de la ruta
        $clienteNombre = $this->record->cliente?->nombre . ' ' . $this->record->cliente?->apellido;
        $rutaNombre = $this->record->ruta?->nombre ?? 'Ruta desconocida';

        // Registrar actividad del abono con nombre del cliente y ruta
        $tipoRegistro = $this->record->es_devolucion ? 'devolución' : 'abono';
        LogActividad::registrar(
            'Abonos',
            "Se creó un {$tipoRegistro} de la ruta {$rutaNombre} para el cliente {$clienteNombre} por un monto de S/" . number_format($this->record->monto_abono, 2),
            [
                'id_abono' => $this->record->id,
                'id_cliente' => $this->record->id_cliente,
                'id_credito' => $this->record->id_credito,
                'monto_abono' => $this->record->monto_abono,
                'saldo_anterior' => $this->record->saldo_anterior,
                'saldo_posterior' => $this->record->saldo_posterior,
                'id_ruta' => $this->record->id_ruta,
                'es_devolucion' => $this->record->es_devolucion,
                'id_yape_cliente' => $this->record->id_yape_cliente,
            ]
        );

        // Limpiar la selección de cliente en Abonos tras crear
        Session::forget('abonos_cliente_id');
    }



    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCancelFormAction(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        session()->put('abonos_cliente_id', $this->record->id_cliente);

        return $this->getResource()::getUrl('index');
    }
}
