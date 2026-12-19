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
use App\Services\ComprobanteAbonoService;
use App\Settings\GeneralSettings;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\ValidationException;
use Livewire\TemporaryUploadedFile;
use Livewire\WithPagination;
use Carbon\Carbon;

class CreateAbonos extends CreateRecord
{
    public bool $rutaCerrada = false;

    use HasResponsiveMobileView, WithPagination;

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

    // Propiedades para el listado de abonos en la vista responsive
    public $fechaDesde;
    public $fechaHasta;
    public string $periodoSeleccionado = 'hoy';
    public bool $showListadoMobile = false;
    public string $mobileListadoTab = 'abonos';
    public $tipoConceptoFiltro = '';
    public string $mobileAbonosPerPage = '20';
    public $clientesActivos = [];
    public array $clientesDiasVencidos = [];
    public ?int $prefillCreditoId = null;
    public bool $mobileConceptoAbonoMode = false;
    public array $mobileConceptoAbonoForm = [
        'referencia' => '',
        'fecha_concepto' => null,
        'monto' => null,
    ];

    public bool $viewerOpen = false;
    public array $viewerItems = [];
    public int $viewerIndex = 0;
    public bool $confirmDeleteOpen = false;
    public ?int $confirmDeleteId = null;

    public function getHeading(): string
    {
        return session('is_mobile_device') ? '' : parent::getHeading();
    }

    public function getTitle(): string
    {
        return session('is_mobile_device') ? '' : parent::getTitle();
    }

    public function getView(): string
    {
        return static::$view;
    }

    public function mount(): void
    {
        parent::mount();
        $this->currentRutaId = Session::get('selected_ruta_id');

        // Inicializar fechas
        $this->aplicarPeriodo();

        // Si es móvil, expandir el listado por defecto
        if ($this->isResponsiveRequest()) {
            $this->showListadoMobile = true;
        }

        if ($this->isResponsiveRequest()) {
            $this->loadMobileClientOptions();
        } else {
            // El selector de escritorio conserva la lista completa de clientes.
            $this->clientes = Clientes::where('activo', true)
                ->when($this->currentRutaId, function ($query) {
                    $query->where('id_ruta', $this->currentRutaId);
                })
                ->orderBy('nombre')
                ->get()
                ->pluck('nombre_completo', 'id_cliente')
                ->toArray();

            $this->clientesActivos = Clientes::whereHas('creditos', fn($q) => $q->where('saldo_actual', '>', 0))
                ->when($this->currentRutaId, function ($query) {
                    $query->where('id_ruta', $this->currentRutaId);
                })
                ->pluck('id_cliente', 'id_cliente')
                ->toArray();
        }

        $this->clientesDiasVencidos = [];
        if (! $this->isResponsiveRequest()) {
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
        }

        // Obtener método de pago de la URL si existe, sino por defecto Efectivo
        $this->metodo_pago = request()->query('metodo_pago') ?? 'Efectivo';
        $this->mobileConceptoAbonoForm['fecha_concepto'] = Carbon::today()->format('Y-m-d');

        // Precargar datos si viene con cliente_id
        $this->cliente_id = request()->query('cliente_id');
        $this->prefillCreditoId = request()->query('credito_id') ? (int) request()->query('credito_id') : null;
        $this->returnUrl = $this->sanitizeReturnUrl(request()->query('return_url'));

        $rutaIdToCheck = $this->currentRutaId ? (int) $this->currentRutaId : null;
        if (! $rutaIdToCheck && $this->cliente_id) {
            $rutaIdToCheck = Clientes::where('id_cliente', (int) $this->cliente_id)->value('id_ruta');
            $rutaIdToCheck = is_numeric($rutaIdToCheck) ? (int) $rutaIdToCheck : null;
        }

        if ($rutaIdToCheck) {
            $ruta = Ruta::find($rutaIdToCheck);
            if ($ruta && $ruta->estaCerradaParaRegistrar()) {
                $this->rutaCerrada = true;

                Notification::make()
                    ->title('Ruta cerrada')
                    ->body('No se pueden registrar abonos en este horario.')
                    ->danger()
                    ->send();

                if (! $this->isResponsiveRequest()) {
                    $this->redirect($this->returnUrl ?: $this->getResource()::getUrl('index'));
                    return;
                }

                $this->showListadoMobile = true;
            }
        }

        if (! $this->cliente_id) {
            $clienteFromSession = Session::get('abonos_cliente_id');
            if (is_numeric($clienteFromSession)) {
                $this->cliente_id = (int) $clienteFromSession;
            }
        }
        if ($this->isResponsiveRequest() && $this->cliente_id && ! array_key_exists((int) $this->cliente_id, $this->clientes ?? [])) {
            $this->loadMobileClientOptions('', (int) $this->cliente_id);
        }
        if ($this->cliente_id) {
            $this->cargarDatosCliente($this->cliente_id);
        } else {
            // Inicializar datos vacíos para que no falle la vista responsive
            $this->data['id_cliente'] = null;
            $this->data['monto_abono'] = 0;
            $this->data['conceptosabonos'] = [
                [
                    'tipo_concepto' => $this->metodo_pago,
                    'monto' => 0,
                    'referencia' => '',
                    'foto_comprobante' => null
                ]
            ];
        }

        $this->syncMobileComprobantePreviewUrl();
    }

    protected function shouldEnableResponsiveMobileView(): bool
    {
        return $this->isResponsiveRequest();
    }

    protected function isResponsiveRequest(): bool
    {
        if ((bool) session('is_mobile_device', false)) {
            return true;
        }

        $cookie = (string) request()->cookie('responsive_view', '');
        if ($cookie === '1') {
            return true;
        }

        return request()->boolean('responsive', false);
    }

    protected function sanitizeReturnUrl(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '/')) {
            return url($value);
        }

        $parts = parse_url($value);
        if (! is_array($parts)) {
            return null;
        }

        $host = $parts['host'] ?? null;
        if (! $host || $host !== request()->getHost()) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        $query = $parts['query'] ?? '';

        return url($path) . ($query ? ('?' . $query) : '');
    }

    public function isMobileConceptoAbonoMode(): bool
    {
        $tipo = $this->getCurrentMobileTipoConcepto();

        return $tipo !== null && in_array($tipo, $this->getMobileConceptoAbonoTipos(), true);
    }

    public function getMobileTiposRequiereCliente(): array
    {
        return [
            'Yape',
            'Efectivo',
            'Abono completar p.',
            'Abono sin firma Chis',
            'Abono no Registrado',
        ];
    }

    public function getMobileConceptoAbonoTipos(): array
    {
        return [
            'Otros egresos',
            'Otros ingresos',
            'Abono sobrante cob',
            'Abono faltante cob',
            'Sueldo cobrador',
            'Efectivo CLi. No Regis.',
            'Entrega caja COBRADOR',
            'Abono de Descuento',
            'Entrega E.',
        ];
    }

    public function aplicarPeriodo(): void
    {
        $this->resetPage('mobileAbonosPage');

        $hoy = Carbon::today();

        switch ($this->periodoSeleccionado) {
            case 'hoy':
                $this->fechaDesde = $hoy->format('Y-m-d');
                $this->fechaHasta = $hoy->format('Y-m-d');
                break;
            case 'ayer':
                $ayer = $hoy->copy()->subDay();
                $this->fechaDesde = $ayer->format('Y-m-d');
                $this->fechaHasta = $ayer->format('Y-m-d');
                break;
            case 'semana_actual':
                $this->fechaDesde = $hoy->copy()->startOfWeek()->format('Y-m-d');
                $this->fechaHasta = $hoy->copy()->endOfWeek()->format('Y-m-d');
                break;
            case 'semana_anterior':
                $this->fechaDesde = $hoy->copy()->subWeek()->startOfWeek()->format('Y-m-d');
                $this->fechaHasta = $hoy->copy()->subWeek()->endOfWeek()->format('Y-m-d');
                break;
            case 'ultimas_2_semanas':
                $this->fechaDesde = $hoy->copy()->subWeeks(2)->startOfWeek()->format('Y-m-d');
                $this->fechaHasta = $hoy->copy()->endOfWeek()->format('Y-m-d');
                break;
            case 'mes_actual':
                $this->fechaDesde = $hoy->copy()->startOfMonth()->format('Y-m-d');
                $this->fechaHasta = $hoy->copy()->endOfMonth()->format('Y-m-d');
                break;
            case 'mes_anterior':
                $this->fechaDesde = $hoy->copy()->subMonth()->startOfMonth()->format('Y-m-d');
                $this->fechaHasta = $hoy->copy()->subMonth()->endOfMonth()->format('Y-m-d');
                break;
        }
    }

    public function updatedFechaDesde(): void
    {
        $this->resetPage('mobileAbonosPage');
    }

    public function updatedFechaHasta(): void
    {
        $this->resetPage('mobileAbonosPage');
    }

    public function updatedTipoConceptoFiltro(): void
    {
        $this->resetPage('mobileAbonosPage');
    }

    public function updatedMobileAbonosPerPage(): void
    {
        $this->resetPage('mobileAbonosPage');
    }

    public function getMobileAbonosList()
    {
        $rutaId = $this->currentRutaId ?: (Session::get('selected_ruta_id') ? (int) Session::get('selected_ruta_id') : null);
        if (! $rutaId && $this->cliente_id) {
            $rutaIdFromCliente = Clientes::where('id_cliente', (int) $this->cliente_id)->value('id_ruta');
            $rutaId = is_numeric($rutaIdFromCliente) ? (int) $rutaIdFromCliente : null;
        }

        if (! $rutaId) {
            return collect();
        }

        $query = \App\Models\Abonos::query()
            ->with(['cliente', 'usuario', 'conceptosabonos', 'credito.tipoPago'])
            ->where('id_ruta', $rutaId)
            ->when($this->cliente_id, fn($q) => $q->where('id_cliente', $this->cliente_id))
            ->when($this->tipoConceptoFiltro, function ($q) {
                $q->whereHas('conceptosabonos', fn($sq) => $sq->where('tipo_concepto', $this->tipoConceptoFiltro));
            })
            ->when($this->fechaDesde, fn($q) => $q->whereDate('fecha_pago', '>=', $this->fechaDesde))
            ->when($this->fechaHasta, fn($q) => $q->whereDate('fecha_pago', '<=', $this->fechaHasta))
            ->orderBy('fecha_pago', 'desc');

        if ($this->mobileAbonosPerPage === 'all') {
            return $query->get();
        }

        return $query->simplePaginate(20, ['*'], 'mobileAbonosPage');
    }

    public function editMobileAbono($id)
    {
        $abono = \App\Models\Abonos::with(['ruta'])->findOrFail((int) $id);
        
        $ruta = $abono->ruta;
        if ($ruta && $ruta->estaCerradaParaRegistrar()) {
            Notification::make()
                ->title('Ruta cerrada')
                ->body('No se puede editar este abono cuando la ruta está cerrada.')
                ->danger()
                ->send();
            return;
        }

        if (!auth()->user()?->can('update', $abono)) {
            Notification::make()
                ->title('No tienes permiso para editar')
                ->danger()
                ->send();
            return;
        }

        return $this->redirect(AbonosResource::getUrl('edit', ['record' => $id]));
    }

    public function deleteMobileAbono($id)
    {
        try {
            DB::beginTransaction();
            $abono = \App\Models\Abonos::with(['credito', 'ruta'])->findOrFail((int) $id);

            $ruta = $abono->ruta;
            if ($ruta && $ruta->estaCerradaParaRegistrar()) {
                DB::rollBack();
                Notification::make()
                    ->title('Ruta cerrada')
                    ->body('No se puede eliminar este abono cuando la ruta está cerrada.')
                    ->danger()
                    ->send();
                return;
            }

            if (!auth()->user()?->can('delete', $abono)) {
                DB::rollBack();
                Notification::make()
                    ->title('No tienes permiso para eliminar')
                    ->danger()
                    ->send();
                return;
            }

            // Segunda comprobacion (por si el estado cambio despues de abrir el
            // modal): el cliente no debe tener ya otro credito activo.
            if (! $this->puedeModificarAbono($abono)) {
                DB::rollBack();
                Notification::make()
                    ->title('No se puede eliminar este abono')
                    ->body($this->getMensajeBloqueo($abono))
                    ->warning()
                    ->duration(8000)
                    ->send();
                return;
            }

            // Revertir el saldo del crédito
            $credito = $abono->credito()->lockForUpdate()->first();
            if ($credito && ! (bool) $abono->es_devolucion) {
                $credito->saldo_actual = round(((float) ($credito->saldo_actual ?? 0)) + (float) ($abono->monto_abono ?? 0), 2);
                $credito->save();
            }

            // Registrar log
            if (class_exists(\App\Models\LogActividad::class)) {
                $clienteNombre = ($abono->cliente?->nombre . ' ' . $abono->cliente?->apellido) ?: 'Cliente desconocido';
                \App\Models\LogActividad::registrar(
                    'Abonos',
                    "Eliminó un abono (móvil) para el cliente {$clienteNombre} por S/" . number_format($abono->monto_abono, 2),
                    ['abono_id' => $abono->id_abono]
                );
            }

            $abono->delete();
            DB::commit();

            Notification::make()
                ->title('Abono eliminado')
                ->success()
                ->send();
        } catch (\Exception $e) {
            DB::rollBack();
            Notification::make()
                ->title('Error al eliminar')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function openDeleteModal(int $id): void
    {
        $abono = \App\Models\Abonos::with('credito')->find((int) $id);

        if (!$abono) {
            Notification::make()
                ->title('Abono no encontrado')
                ->danger()
                ->send();
            return;
        }

        // Misma validacion que el listado de Abonos: no se puede eliminar un
        // abono cuyo cliente ya tiene otro credito activo (descuadraria el
        // saldo del credito). Antes esta vista movil no lo comprobaba.
        if (!$this->puedeModificarAbono($abono)) {
            Notification::make()
                ->title('No se puede eliminar este abono')
                ->body($this->getMensajeBloqueo($abono))
                ->warning()
                ->duration(8000)
                ->send();
            return;
        }

        $this->confirmDeleteId = $id;
        $this->confirmDeleteOpen = true;
    }

    public function closeDeleteModal(): void
    {
        $this->confirmDeleteOpen = false;
        $this->confirmDeleteId = null;
    }

    public function confirmDelete(): void
    {
        $id = $this->confirmDeleteId;
        $this->closeDeleteModal();
        if ($id !== null) {
            $this->deleteMobileAbono($id);
        }
    }

    public function getMobileAbonoMetodos(): array
    {
        return [
            'Yape',
            'Efectivo',
            'Abono completar p.',
            'Abono sin firma Chis',
            'Abono no Registrado',
            'Abono sobrante cob',
            'Abono faltante cob',
            'Sueldo cobrador',
            'Efectivo CLi. No Regis.',
            'Entrega caja COBRADOR',
            'Abono de Descuento',
            'ENTREGA E.',
        ];
    }

    public function updated($name)
    {
        if ($name === 'periodoSeleccionado') {
            $this->aplicarPeriodo();
        }
    }

    public function buscarClientesMobile(string $search = ''): void
    {
        if (! $this->isResponsiveRequest()) {
            return;
        }

        $this->loadMobileClientOptions($search, is_numeric($this->cliente_id) ? (int) $this->cliente_id : null);
    }

    protected function loadMobileClientOptions(string $search = '', ?int $selectedClienteId = null): void
    {
        $query = Clientes::query()
            ->where('activo', true)
            ->when($this->currentRutaId, function ($query) {
                $query->where('id_ruta', $this->currentRutaId);
            });

        $searchTerms = preg_split('/\s+/u', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($searchTerms !== []) {
            $query->where(function ($query) use ($searchTerms) {
                foreach ($searchTerms as $term) {
                    $query->where(function ($nameQuery) use ($term) {
                        $nameQuery
                            ->where('nombre', 'like', '%' . $term . '%')
                            ->orWhere('apellido', 'like', '%' . $term . '%');
                    });
                }
            });
        }

        $clientes = $query
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get();

        $this->clientes = $clientes->pluck('nombre_completo', 'id_cliente')->toArray();
        $this->clientesActivos = Clientes::query()
            ->whereIn('id_cliente', array_keys($this->clientes))
            ->whereHas('creditos', fn ($query) => $query->where('saldo_actual', '>', 0))
            ->pluck('id_cliente', 'id_cliente')
            ->toArray();
    }

    public function cargarDatosCliente($clienteId = null)
    {
        $hasArg = func_num_args() > 0;

        if (! $hasArg) {
            $clienteId = $this->data['id_cliente'] ?? null;
        }

        $clienteId = is_numeric($clienteId) ? (int) $clienteId : null;

        if (! $clienteId) {
            $this->clearMobileClienteSelection();
            return;
        }

        $cliente = Clientes::find($clienteId);

        if (!$cliente) {
            return;
        }

        $this->cliente_id = $clienteId;
        $this->resetPage('mobileAbonosPage');
        Session::put('abonos_cliente_id', (int) $clienteId);

        // Si el usuario cambia de cliente manualmente, no debemos seguir "amarrados"
        // a un crédito preseleccionado anterior (vencidos u otro flujo).
        $this->prefillCreditoId = null;
        Session::forget('abonos_vencidos_cliente_id');
        Session::forget('abonos_vencidos_credito_id');
        $creditoQuery = Creditos::where('id_cliente', $clienteId)->where('saldo_actual', '>', 0);
        if ($this->prefillCreditoId) {
            $creditoQuery->where('id_credito', $this->prefillCreditoId);
        }
        $credito = $creditoQuery->first();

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
                'id_credito' => null,
                'cliente_nombre' => $cliente->nombre,
                'saldo_anterior' => number_format(0, 2, '.', ''),
                'monto_abono' => 0,
                'valor_cuota' => 0,
                'conceptosabonos' => [
                    [
                        'tipo_concepto' => $this->metodo_pago ?: 'Efectivo',
                        'monto' => 0,
                        'referencia' => '',
                        'foto_comprobante' => null,
                    ],
                ],
                'nombre_yape' => $nombreYape,
                'id_yape_cliente' => null, // Asegurar que no hay YapeCliente seleccionado por defecto
            ]);
        }
    }

    protected function clearMobileClienteSelection(): void
    {
        $this->cliente_id = null;
        Session::forget('abonos_cliente_id');
        $this->prefillCreditoId = null;

        $this->mobileSummaryExpanded = false;
        $this->mobileCommentsExpanded = false;
        $this->mobileConceptoAbonoMode = false;
        $this->mobileListadoTab = 'abonos';

        data_set($this->data, 'id_cliente', null);
        data_set($this->data, 'id_credito', null);
        data_set($this->data, 'fecha_credito', null);
        data_set($this->data, 'fecha_vencimiento', null);
        data_set($this->data, 'saldo_anterior', 0);
        data_set($this->data, 'saldo_posterior', null);
        data_set($this->data, 'monto_abono', 0);
        data_set($this->data, 'valor_cuota', 0);
        data_set($this->data, 'cuota', null);

        data_set($this->data, 'nombres_yape_del_dia', null);
        data_set($this->data, 'id_yape_cliente', null);
        data_set($this->data, 'nombre_yape', '');
        data_set($this->data, 'mostrar_solo_completados', false);
        data_set($this->data, 'es_devolucion', false);
        data_set($this->data, 'activar_segundo_recorrido', false);

        $tipo = $this->metodo_pago ?: 'Efectivo';
        data_set($this->data, 'conceptosabonos', [
            [
                'tipo_concepto' => $tipo,
                'monto' => 0,
                'referencia' => '',
                'foto_comprobante' => null,
            ],
        ]);

        $this->mobileComprobanteUpload = null;
        $this->mobileComprobanteRemoved = false;
        $this->mobileComprobantePreviewUrl = null;

        $this->form->fill([
            'id_cliente' => null,
            'id_credito' => null,
            'fecha_credito' => null,
            'fecha_vencimiento' => null,
            'saldo_anterior' => number_format(0, 2, '.', ''),
            'monto_abono' => 0,
            'valor_cuota' => 0,
            'conceptosabonos' => [
                [
                    'tipo_concepto' => $tipo,
                    'monto' => 0,
                    'referencia' => '',
                    'foto_comprobante' => null,
                ],
            ],
            'nombre_yape' => '',
            'id_yape_cliente' => null,
            'nombres_yape_del_dia' => null,
            'mostrar_solo_completados' => false,
            'es_devolucion' => false,
            'activar_segundo_recorrido' => false,
        ]);
    }

    public function showMobileListadoAbonos(): void
    {
        $this->showListadoMobile = true;
        $this->mobileListadoTab = 'abonos';
    }

    public function showMobileListadoCreditos(): void
    {
        $clienteId = (int) (data_get($this->data, 'id_cliente') ?: ($this->cliente_id ?: 0));
        if ($clienteId <= 0) {
            return;
        }

        $this->showListadoMobile = true;
        $this->mobileListadoTab = 'creditos';
        $this->dispatchBrowserEvent('abonos-scroll-creditos');
    }

    public function getMobileCreditosList()
    {
        $clienteId = (int) (data_get($this->data, 'id_cliente') ?: ($this->cliente_id ?: 0));
        if ($clienteId <= 0) {
            return collect();
        }

        return Creditos::query()
            ->with(['cliente', 'tipoPago', 'usuarioCreador', 'conceptosCredito'])
            ->withCount('abonos')
            ->withSum(['abonos as suma_abonos' => fn ($q) => $q->where('es_devolucion', false)], 'monto_abono')
            ->where('id_cliente', $clienteId)
            ->orderByDesc('id_credito')
            ->get();
    }

    public function setClienteFiltroMobile($clienteId = null): void
    {
        $clienteId = is_numeric($clienteId) ? (int) $clienteId : null;

        $this->cliente_id = $clienteId;
        $this->resetPage('mobileAbonosPage');

        if ($clienteId) {
            Session::put('abonos_cliente_id', $clienteId);
        } else {
            Session::forget('abonos_cliente_id');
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

    public function toggleMobileSegundaFecha(): void
    {
        $next = ! (bool) data_get($this->data, 'usar_segunda_fecha', false);

        data_set($this->data, 'usar_segunda_fecha', $next);

        if (! $next) {
            data_set($this->data, 'segunda_fecha', null);
        }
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
        }, 'conceptosCredito']);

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
            $direccionPorDefecto = $cliente
                ? trim(implode(' - ', array_filter([$cliente->direccion, $cliente->direccion2])))
                : '---';

            return [
                'nombre' => '---',
                'dias_transcurridos' => '0',
                'dias_vencidos' => '0',
                'documento' => '---',
                'fecha_credito' => '---',
                'fecha_vencimiento' => '---',
                'fecha_vencimiento_vencida' => false,
                'ultimo_pago' => '---',
                'valor_credito' => 0,
                'porcentaje' => 0,
                'dias' => 0,
                'saldo' => 0,
                'abonos' => 0,
                'total_abonado' => 0,
                'cuota' => 0,
                'pagadas' => 0,
                'pendientes' => 0,
                'atrasadas' => 0,
                'usuario_creador' => '---',
                'suma_abonos' => 0,
                'direccion' => $direccionPorDefecto ?: '---',
            ];
        }

        $saldo = $this->calculateDisplayedSaldo($credito);
        $cuota = $credito->es_adicional ? (float) $credito->porcentaje_interes : (float) $credito->valor_cuota;
        $abonos = (int) $credito->abonos->where('es_devolucion', false)->count();
        $totalAbonado = (float) $credito->abonos
            ->reduce(fn($carry, $abono) => $carry + ($abono->es_devolucion ? -1 : 1) * (float) $abono->monto_abono, 0);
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
            'fecha_credito' => optional($credito->fecha_credito)->format('d/m/Y') ?: '-',
            'fecha_vencimiento' => optional($credito->fecha_vencimiento)->format('d/m/Y') ?: '-',
            'fecha_vencimiento_vencida' => $fechaVencimientoVencida,
            'ultimo_pago' => optional($credito->abonos->first()?->fecha_pago)->format('d/m/Y') ?: '-',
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
            'entrega' => $credito->conceptosCredito->map(fn($c) => "{$c->tipo_concepto}: S/ " . number_format($c->monto, 2))->join(' | '),
            'direccion' => trim(implode(' - ', array_filter([$cliente->direccion, $cliente->direccion2]))) ?: '---',
        ];
    }

    public function getMobileHistorialUrl(): ?string
    {
        $clienteId = (int) (data_get($this->data, 'id_cliente') ?: ($this->cliente_id ?: 0));

        return $clienteId > 0
            ? route('filament.resources.creditos.historial-cliente', ['cliente' => $clienteId])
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
            'Yape' => 'Yape',
            'Efectivo' => 'Efectivo',
            'Abono completar p.' => 'Abono completar p.',
            'Abono sin firma Chis' => 'Abono sin firma Chis',
            'Abono no Registrado' => 'Abono no Registrado',
            'Otros egresos' => 'Otros egresos',
            'Otros ingresos' => 'Otros ingresos',
            'Abono sobrante cob' => 'Abono sobrante cob',
            'Abono faltante cob' => 'Abono faltante cob',
            'Sueldo cobrador' => 'Sueldo cobrador',
            'Efectivo CLi. No Regis.' => 'Efectivo CLi. No Regis.',
            'Entrega caja COBRADOR' => 'Entrega caja COBRADOR',
            'Abono de Descuento' => 'Abono de Descuento',
            'Entrega E.' => 'Entrega E.',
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
            ->get();

        foreach ($yapeClientes as $yapeCliente) {
            $yapeadoReal = 0;

            foreach ($yapeCliente->abonos as $abono) {
                $yapeadoReal += $abono->es_devolucion ? -$abono->monto_abono : $abono->monto_abono;
            }

            $montoAjustado = (float) ($yapeCliente->monto ?? 0);

            if ($esDevolucion) {
                if ($yapeadoReal < $montoAjustado - 0.0001) {
                    $options[$yapeCliente->id] = $yapeCliente->nombre;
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
        $next = $current + $step;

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
            $clienteId = data_get($this->data, 'id_cliente', $this->cliente_id);
            if (blank($clienteId) && in_array($value, $this->getMobileTiposRequiereCliente(), true)) {
                data_set($this->data, 'conceptosabonos.0.tipo_concepto', $this->metodo_pago ?? 'Efectivo');
                $this->mobileConceptoAbonoMode = false;

                Notification::make()
                    ->title('Selecciona un cliente para usar ese método')
                    ->warning()
                    ->send();

                return;
            }

            $this->metodo_pago = $value;
            $this->mobileConceptoAbonoMode = $this->isMobileConceptoAbonoMode();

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

    protected function getMobileAbonoStep(): float
    {
        return max(0.01, (float) data_get($this->data, 'valor_cuota', data_get($this->data, 'monto_abono', 0.01)));
    }

    protected function syncMobileAbonoState(float $amount): void
    {
        $amount = round($amount, 2);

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

    public function submitMobileConceptoAbono(): void
    {
        if ($this->mobileSubmittingAbono) {
            return;
        }

        $this->dispatchBrowserEvent('mobile-abono-submit-started');
        $this->mobileSubmittingAbono = true;

        if (! $this->isMobileConceptoAbonoMode()) {
            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');
            return;
        }

        $tipoSeleccionado = (string) $this->getCurrentMobileTipoConcepto();

        if ($this->currentRutaId) {
            $ruta = Ruta::find((int) $this->currentRutaId);
            if ($ruta && $ruta->estaCerradaParaRegistrar()) {
                $this->mobileSubmittingAbono = false;
                $this->dispatchBrowserEvent('mobile-abono-submit-finished');
                $this->notify('danger', 'Ruta cerrada. No se pueden registrar abonos en este horario.');
                return;
            }
        }

        $this->resetErrorBag('mobileConceptoAbonoForm');

        $monto = (float) ($this->mobileConceptoAbonoForm['monto'] ?? 0);
        if ($monto <= 0) {
            $this->addError('mobileConceptoAbonoForm.monto', 'El monto debe ser mayor a 0.');
            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');
            return;
        }

        $fecha = $this->mobileConceptoAbonoForm['fecha_concepto'] ?? null;
        $fechaConcepto = $fecha ? Carbon::parse($fecha)->setTimeFrom(now()) : now();

        DB::transaction(function () use ($monto, $fechaConcepto) {
            ConceptoAbono::create([
                'id_usuario' => auth()->id(),
                'id_ruta' => $this->currentRutaId,
                'tipo_concepto' => $this->getCurrentMobileTipoConcepto(),
                'referencia' => (string) ($this->mobileConceptoAbonoForm['referencia'] ?? ''),
                'fecha_concepto' => $fechaConcepto,
                'monto' => number_format($monto, 2, '.', ''),
                'id_caja' => 1,
            ]);
        });

        $this->mobileConceptoAbonoForm['referencia'] = '';
        $this->mobileConceptoAbonoForm['fecha_concepto'] = Carbon::today()->format('Y-m-d');
        $this->mobileConceptoAbonoForm['monto'] = null;

        $message = 'Abono ' . ($tipoSeleccionado !== '' ? $tipoSeleccionado : '') . ' Creado Exitosamente';
        session()->flash('mobile_success', $message);
        $this->dispatchBrowserEvent('mobile-success', ['message' => $message]);

        $this->metodo_pago = 'Efectivo';
        data_set($this->data, 'conceptosabonos.0.tipo_concepto', 'Efectivo');
        $this->mobileConceptoAbonoMode = false;

        $this->mobileSubmittingAbono = false;
        $this->dispatchBrowserEvent('mobile-abono-submit-finished');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        $metodo = data_get($this->record?->conceptosabonos?->first(), 'tipo_concepto')
            ?? data_get($this->data, 'conceptosabonos.0.tipo_concepto')
            ?? '';

        return 'Abono ' . $metodo . ' Creado Exitosamente';
    }

    public function showMobileMetodoBloqueadoWarning(): void
    {
        Notification::make()
            ->title('Selecciona un cliente para usar este método')
            ->warning()
            ->send();
    }

    public function openComprobanteModal(int $recordId): void
    {
        $abonosQuery = \App\Models\Abonos::query()
            ->with(['cliente', 'usuario', 'conceptosabonos', 'yapeCliente'])
            ->where('id_ruta', $this->currentRutaId)
            ->whereHas('conceptosabonos', function ($q) {
                $q->where('foto_comprobante', '!=', null);
            });

        if (!empty($this->cliente_id)) {
            $abonosQuery->where('id_cliente', $this->cliente_id);
        }
        if (!empty($this->fechaDesde)) {
            $abonosQuery->whereDate('fecha_pago', '>=', $this->fechaDesde);
        }
        if (!empty($this->fechaHasta)) {
            $abonosQuery->whereDate('fecha_pago', '<=', $this->fechaHasta);
        }
        if (!empty($this->tipoConceptoFiltro)) {
            $abonosQuery->whereHas('conceptosabonos', function ($q) {
                $q->where('tipo_concepto', $this->tipoConceptoFiltro);
            });
        }

        $abonosQuery->orderBy('fecha_pago', 'desc');

        $abonos = $abonosQuery->get()
            ->filter(fn($abono) => auth()->user()?->can('view', $abono))
            ->map(function ($abono) {
                $yapeNombre = null;
                if ($abono->id_yape_cliente) {
                    $yapeNombre = optional($abono->yapeCliente)->nombre;
                }
                if (!$yapeNombre && $abono->nombre_yape) {
                    $yapeNombre = $abono->nombre_yape;
                }
                if (!$yapeNombre) {
                    $yapeNombre = 'Sin nombre Yape';
                }

                $first = $abono->conceptosabonos->firstWhere('foto_comprobante', '!=', null);
                $url = $first ? asset('storage/' . $first->foto_comprobante) : null;

                return [
                    'id' => $abono->id_abono,
                    'cliente' => optional($abono->cliente)->nombre_completo,
                    'yape_nombre' => $yapeNombre,
                    'fecha' => optional($abono->fecha_pago)->format('d/m/Y H:i'),
                    'monto' => $abono->monto_abono,
                    'usuario' => optional($abono->usuario)->name,
                    'metodos' => $abono->conceptosabonos->pluck('tipo_concepto')->implode(', '),
                    'url' => $url,
                ];
            })->values()->toArray();

        $this->viewerItems = $abonos;
        $this->viewerIndex = collect($abonos)->search(fn($a) => $a['id'] === $recordId) ?? 0;
        if ($this->viewerIndex < 0) {
            $this->viewerIndex = 0;
        }

        $this->viewerOpen = true;
    }

    public function closeComprobanteModal(): void
    {
        $this->viewerOpen = false;
    }

    public function create(bool $another = false): void
    {
        if ($this->creatingAbono) {
            return;
        }

        $montoAbono = (float) data_get($this->data, 'monto_abono', 0);
        $saldoDisponible = (float) data_get($this->data, 'saldo_anterior', 0);
        $esDevolucion = (bool) data_get($this->data, 'es_devolucion', false);

        if (
            filled(data_get($this->data, 'id_credito'))
            && ! $esDevolucion
            && $montoAbono > $saldoDisponible + 0.0001
        ) {
            Notification::make()
                ->title('🤓 El abono supera el saldo')
                ->body(
                    'Ingresaste S/ ' . number_format($montoAbono, 2)
                    . ' y el saldo disponible es S/ ' . number_format($saldoDisponible, 2)
                    . '. No se registró el abono.'
                )
                ->warning()
                ->send();

            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');

            return;
        }

        $this->creatingAbono = true;

        try {
            DB::transaction(function () use ($another) {
                parent::create($another);
            });
        } catch (ValidationException $exception) {
            $this->creatingAbono = false;
            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');

            throw $exception;
        } catch (\Throwable $exception) {
            $this->creatingAbono = false;
            $this->mobileSubmittingAbono = false;
            $this->dispatchBrowserEvent('mobile-abono-submit-finished');

            Notification::make()
                ->title('No se pudo registrar')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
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
    protected function getHeader(): ?View
    {
        if ($this->isResponsiveRequest()) {
            return null;
        }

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

        // Buscar el crédito activo del cliente (bloquear para evitar desfaces de saldo)
        $credito = Creditos::where('id_cliente', $data['id_cliente'])
            ->where('saldo_actual', '>', 0)
            ->lockForUpdate()
            ->first();

        if (!$credito) {
            throw new \Exception('El cliente no tiene créditos activos');
        }

        $rutaIdToCheck = $credito->id_ruta ? (int) $credito->id_ruta : ($this->currentRutaId ? (int) $this->currentRutaId : null);
        if ($rutaIdToCheck) {
            $ruta = Ruta::find($rutaIdToCheck);
            if ($ruta && $ruta->estaCerradaParaRegistrar()) {
                throw ValidationException::withMessages([
                    'monto_abono' => 'Ruta cerrada. No se pueden registrar abonos en este horario.',
                ]);
            }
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
            if ($montoAbono > $saldoAnterior + 0.0001) {
                throw ValidationException::withMessages([
                    'data.monto_abono' => '🤓 El abono supera el saldo actualizado. No se registró el abono.',
                ]);
            }
            $data['saldo_posterior'] = round(max(0, $saldoAnterior - $montoAbono), 2);
        }

        $data['fecha_pago'] = now();

        $segundaFechaRaw = $data['segunda_fecha'] ?? data_get($this->data, 'segunda_fecha');
        $usarSegundaFecha = (bool) ($data['usar_segunda_fecha'] ?? data_get($this->data, 'usar_segunda_fecha', false));

        if (! array_key_exists('usar_segunda_fecha', $data) && filled($segundaFechaRaw)) {
            $usarSegundaFecha = true;
        }

        if ($usarSegundaFecha && filled($segundaFechaRaw)) {
            try {
                $data['segunda_fecha'] = Carbon::parse($segundaFechaRaw)->format('Y-m-d');
            } catch (\Throwable $e) {
                throw ValidationException::withMessages([
                    'segunda_fecha' => 'La segunda fecha no es válida.',
                ]);
            }
        } else {
            $data['segunda_fecha'] = null;
        }

        unset($data['usar_segunda_fecha']);

        // Establecer el checkbox activar_segundo_recorrido basado en el estado del crédito
        $data['activar_segundo_recorrido'] = $credito->segundo_recorrido ?? false;

        // Actualizar el crédito con el nuevo saldo solo si NO es devolución
        if (! $esDevolucion) {
            $credito->saldo_actual = $data['saldo_posterior'];
            $credito->save();

            $credito->refresh();
            if (abs(((float) $credito->saldo_actual) - ((float) $data['saldo_posterior'])) > 0.01) {
                throw new \Exception('Error al actualizar el saldo del crédito. No se registró el abono.');
            }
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

        // Abono en EFECTIVO: el web tambien genera el comprobante. No se
        // pregunta si enviar o no; queda como "no enviado" y luego se puede
        // marcar como enviado desde el listado de "Comprobantes de Abonos".
        $this->generarComprobanteEfectivo();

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

        // Estos limpian la session del abono vencido tras crear
        Session::forget('abonos_vencidos_cliente_id');
        Session::forget('abonos_vencidos_credito_id');
        Session::forget('abonos_return_url');
        Session::forget('abonos_from_vencidos');
        session()->flash('mobile_success', $this->getCreatedNotificationTitle());
    }

    /**
     * Genera el comprobante del abono cuando su concepto es "Efectivo".
     *
     * Nunca interrumpe el registro del abono: si la generacion falla, solo se
     * reporta y el abono queda creado igual.
     */
    protected function generarComprobanteEfectivo(): void
    {
        if (! $this->record) {
            return;
        }

        try {
            app(ComprobanteAbonoService::class)->generarParaAbono($this->record);
        } catch (\Throwable $e) {
            report($e);
        }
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
        // Session de retornar a la página anterior al crear abono
        //session()->put('abonos_cliente_id', $this->record->id_cliente);
        if ($this->returnUrl) {
            return $this->returnUrl;
        }

        if (session('is_mobile_device')) {
            return $this->getResource()::getUrl('create');
        }

        return $this->getResource()::getUrl('index');
    }

    /**
     * Misma regla que el listado de Abonos: el abono se puede eliminar solo si
     * su credito no convive con otro credito activo del mismo cliente.
     */
    private function puedeModificarAbono(\App\Models\Abonos $abono): bool
    {
        $credito = $abono->credito;

        if (!$credito) {
            return false;
        }

        return !$credito->tieneOtroCreditoActivo();
    }

    private function getMensajeBloqueo(\App\Models\Abonos $abono): string
    {
        $credito = $abono->credito;
        $otroCreditoActivo = $credito?->obtenerOtroCreditoActivo();

        if ($otroCreditoActivo) {
            return 'No se puede modificar este abono porque el cliente ya tiene otro credito activo (#' . $otroCreditoActivo->id_credito . ').';
        }

        return 'No se puede modificar este abono porque el credito asociado ya no esta activo.';
    }
}
