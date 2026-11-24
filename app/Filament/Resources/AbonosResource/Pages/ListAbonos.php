<?php

namespace App\Filament\Resources\AbonosResource\Pages;

use App\Exports\AbonosExport;
use App\Filament\Resources\AbonosResource;
use App\Models\Clientes;
use App\Models\Rutas;
use App\Models\Creditos;
use App\Models\Abonos;
use App\Models\Ruta;
use App\Models\User;
use App\Support\RouteAccessRestrictionState;
use Filament\Pages\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Carbon\Carbon;
use Livewire\Component as LivewireComponent;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Log;
use App\Http\Livewire\Traits\RouteValidation;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use App\Models\LogActividad;

class ListAbonos extends ListRecords
{
    use RouteValidation;

    private const ACCESS_RESTRICTION_EXCLUDED_ROLES = [
        'Administrador',
        'Super Admin',
        'Administrador 2',
        //'Encargado de oficina',
       // 'Revisar oficina',
    ];

    protected static string $resource = AbonosResource::class;

    /**
     * Vista Blade responsive para el listado en móviles
     */
    protected static string $view = 'filament.resources.abonos-resource.list-abonos-responsive';

    public int|string|null $clienteId = null;
    public int|string|null $rutaId = null;
    public ?string $fechaDesde = null;
    public ?string $fechaHasta = null;
    public string $periodoSeleccionado = 'hoy'; // Cambiado a 'hoy' por defecto
    public ?string $tipoConcepto = null;

    // Viewer modal state for responsive "Ver comprobante"
    public bool $viewerOpen = false;
    public array $viewerItems = [];
    public int $viewerIndex = 0;

    // Modal de confirmación de eliminación (responsive)
    public bool $confirmDeleteOpen = false;
    public ?int $confirmDeleteId = null;

    // Comentar o eliminar esta propiedad para que no aparezcan los parámetros en la URL
    /*
    protected $queryString = [
        'clienteId' => ['except' => null],
        'rutaId' => ['except' => null],
        'fechaDesde' => ['except' => null],
        'fechaHasta' => ['except' => null],
        'periodoSeleccionado' => ['except' => 'hoy'],
        'tipoConcepto' => ['except' => null],
    ];
    */

    // 'goToActionRecord' es el evento emitido desde los botones del modal.
    protected $listeners = [
        'goToActionRecord',
        'refreshComponent' => '$refresh',
        'refreshAbonosTable' => '$refresh',
        'globalRouteChanged' => 'applyRouteFilter',
        'eliminarAbono' => 'eliminarAbono',
    ];

    public function mount(): void
    {
        parent::mount();

        // Validar y corregir la ruta seleccionada usando el trait
        $this->validateAndCorrectSelectedRoute();
        $this->rutaId = session('selected_ruta_id');

        // Restaurar el cliente seleccionado desde sesión si existe Y pertenece a la ruta actual
        $persistedClienteId = session()->get('abonos_cliente_id');
        $currentRutaId = session('selected_ruta_id');

        if ($persistedClienteId && empty($this->clienteId) && $currentRutaId) {
            // Verificar que el cliente pertenezca a la ruta actual
            $cliente = \App\Models\Clientes::where('id_cliente', $persistedClienteId)
                ->where('id_ruta', $currentRutaId)
                ->first();

            if ($cliente) {
                $this->clienteId = $persistedClienteId;
                // Uso único: limpiar la sesión después de restaurar
                session()->forget('abonos_cliente_id');
                
                // Forzar el refresco de la tabla para aplicar el filtro
                $this->emit('refreshAbonosTable');
            }
        }

        // Al volver desde Historial, solo restaurar el cliente; no forzar mostrar créditos
        session()->forget('abonos_mostrar_creditos');

        // Restaurar filtros adicionales desde sesión si existen
        if (empty($this->tipoConcepto) && session()->has('abonos_tipo_concepto')) {
            $this->tipoConcepto = session('abonos_tipo_concepto');
        }
        if (empty($this->fechaDesde) && session()->has('abonos_fecha_desde')) {
            $this->fechaDesde = session('abonos_fecha_desde');
        }
        if (empty($this->fechaHasta) && session()->has('abonos_fecha_hasta')) {
            $this->fechaHasta = session('abonos_fecha_hasta');
        }
        if (session()->has('abonos_periodo')) {
            $this->periodoSeleccionado = session('abonos_periodo');
        }

        // Establecer fechas del día actual si no hay filtros aplicados ni valores en sesión
        if (is_null($this->fechaDesde) && is_null($this->fechaHasta)) {
            $this->aplicarPeriodo(); // Esto establecerá automáticamente el rango del día actual
        }
    }

    protected function getActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Agregar Abono')
                ->button()
                ->color('primary')
                ->url(function () {
                    if (!$this->clienteId) {
                        return '#';
                    }

                    $tieneCreditos = \App\Models\Creditos::where('id_cliente', $this->clienteId)
                        ->where('saldo_actual', '>', 0)
                        ->exists();

                    if (!$tieneCreditos) {
                        $this->notify('warning', 'El cliente no tiene créditos activos');
                        return '#';
                    }

                    return AbonosResource::getUrl('create', ['cliente_id' => $this->clienteId]);
                })
                ->visible($this->clienteId !== null),
        ];
    }

    // Estado para mostrar la vista de créditos dentro de Abonos
    public bool $mostrarCreditos = false;

    public function toggleCreditos(): void
    {
        $this->mostrarCreditos = !$this->mostrarCreditos;
    }

    public function aplicarPeriodo()
    {
        $hoy = Carbon::today();

        switch ($this->periodoSeleccionado) {
            case 'hoy':
                $this->fechaDesde = $hoy->copy()->format('Y-m-d');
                $this->fechaHasta = $hoy->copy()->format('Y-m-d');
                break;
            case 'ayer':
                $this->fechaDesde = $hoy->copy()->subDay()->format('Y-m-d');
                $this->fechaHasta = $this->fechaDesde;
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
                $this->fechaDesde = $hoy->copy()->subWeeks(2)->format('Y-m-d');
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

        // Persistir en sesión
        Session::put('abonos_periodo', $this->periodoSeleccionado);
        Session::put('abonos_fecha_desde', $this->fechaDesde);
        Session::put('abonos_fecha_hasta', $this->fechaHasta);

        $this->aplicarFiltroFecha();

        $this->emit('filter-abonos', [
                'clienteId' => $this->clienteId,
                'fechaDesde' => $this->fechaDesde,
                'fechaHasta' => $this->fechaHasta,
                'tipoConcepto' => $this->tipoConcepto,
            ]);
    }

    public function aplicarFiltroFecha()
    {
        $this->resetPage();
    }

    public function resetFechas()
    {
        $this->fechaDesde = null;
        $this->fechaHasta = null;
        $this->periodoSeleccionado = 'hoy';
        $this->aplicarPeriodo();
    }

    protected function getTableQuery(): Builder
    {
        return $this->buildFilteredAbonosQuery([
            'cliente',
            'credito',
            'usuario',
            'ruta',
            'conceptosabonos',
        ])->orderBy('fecha_pago', 'desc');
    }

    protected function getHeader(): View
    {

        $rutaId = $this->getCurrentSelectedRutaId();

        $clientesQuery = \App\Models\Clientes::where('activo', true)
            ->select(['id_cliente', 'nombre', 'apellido'])
            ->withCount([
                'creditos as creditos_activos_count' => function ($q) {
                    $q->where('saldo_actual', '>', 0);
                }
            ]);

        if ($rutaId) {
            $clientesQuery->where('id_ruta', $rutaId);
        }

        $clientesLista = $clientesQuery->get();
        $clientes = $clientesLista->pluck('nombre_completo', 'id_cliente');
        $clientesActivos = $clientesLista->mapWithKeys(function ($c) {
            return [$c->id_cliente => ((int) $c->creditos_activos_count) > 0];
        });

        $selectedCliente = null;
        $selectedCreditoActivo = null;

        if ($this->clienteId) {
            $selectedCliente = Clientes::query()
                ->withCount(['creditos', 'abonos'])
                ->when($rutaId, function (Builder $query) use ($rutaId) {
                    return $query->where('id_ruta', $rutaId);
                })
                ->find($this->clienteId);

            if ($selectedCliente) {
                $selectedCreditoActivo = Creditos::query()
                    ->where('id_cliente', $selectedCliente->id_cliente)
                    ->where('saldo_actual', '>', 0)
                    ->orderByDesc('fecha_credito')
                    ->first();
            }
        }

        return view('filament.resources.abonos-resource.header', [
            'clientes' => $clientes,
            'clientesActivos' => $clientesActivos,
            'rutas' => Ruta::all()->pluck('nombre', 'id_ruta'),
            'fechaDesde' => $this->fechaDesde,
            'fechaHasta' => $this->fechaHasta,
            'clienteId' => $this->clienteId,
            'cliente' => $selectedCliente,
            'selectedCliente' => $selectedCliente,
            'selectedCreditoActivo' => $selectedCreditoActivo,
            'tipoConcepto' => $this->tipoConcepto,
            // Pasamos el estado del toggle para que el header decida si mostrar la lista de créditos
            'mostrarCreditos' => $this->mostrarCreditos,
        ]);
    }

    protected function getTableHeader(): ?View
    {
        $this->syncSelectedRouteRestrictionState();

        return null;
    }

    protected function shouldShowAccessRestrictionIndicator(): bool
    {
        return $this->hasAccessRestrictionPermission()
            && $this->getCurrentSelectedRutaId() !== null;
    }

    protected function hasAccessRestrictionPermission(): bool
    {
        return auth()->check()
            && auth()->user()->can('Gestionar Accesos Ruta');
    }

    public function canShowAccessRestrictionAction(): bool
    {
        return $this->shouldShowAccessRestrictionIndicator();
    }

    protected function getAccessRestrictionStartedAtLabel(): ?string
    {
        return app(RouteAccessRestrictionState::class)
            ->getStartHourLabel($this->getCurrentSelectedRutaId());
    }

    public function getAccessRestrictionActionLabel(): string
    {
        $this->syncSelectedRouteRestrictionState();

        $label = 'Accesos';

        if ($this->selectedRouteRestrictionIsEnabled()) {
            $startedAt = $this->getAccessRestrictionStartedAtLabel();

            return $startedAt ? $label . ' ' . $startedAt : $label . ' Activo';
        }

        return $label;
    }

    public function toggleSelectedRouteAccessRestriction(): void
    {
        if (! $this->hasAccessRestrictionPermission()) {
            Notification::make()
                ->title('No tienes permiso para gestionar accesos por ruta')
                ->danger()
                ->send();

            return;
        }

        $rutaId = $this->getCurrentSelectedRutaId();

        if (! $rutaId) {
            Notification::make()
                ->title('Selecciona una ruta')
                ->warning()
                ->send();

            return;
        }

        $query = $this->getSelectedRouteCobradoresQuery();

        if (! $query->exists()) {
            Notification::make()
                ->title('La ruta seleccionada no tiene cobradores')
                ->warning()
                ->send();

            return;
        }

        if ($this->selectedRouteRestrictionIsEnabled()) {
            app(RouteAccessRestrictionState::class)->disable($rutaId);
            $query->update([
                'access_start_hour' => null,
            ]);

            Notification::make()
                ->title('Restriccion desactivada')
                ->success()
                ->send();

            return;
        }

        $currentHour = now()->hour;

        app(RouteAccessRestrictionState::class)->enable($rutaId, $currentHour);
        $query->update([
            'access_start_hour' => $currentHour,
        ]);

        Notification::make()
            ->title('Restriccion activada para cobradores desde la hora actual hasta la hora fin')
            ->success()
            ->send();
    }

    protected function selectedRouteRestrictionIsEnabled(): bool
    {
        return app(RouteAccessRestrictionState::class)
            ->isEnabled($this->getCurrentSelectedRutaId());
    }

    public function isSelectedRouteRestrictionEnabled(): bool
    {
        $this->syncSelectedRouteRestrictionState();

        return $this->selectedRouteRestrictionIsEnabled();
    }

    protected function syncSelectedRouteRestrictionState(): void
    {
        $rutaId = $this->getCurrentSelectedRutaId();
        $state = app(RouteAccessRestrictionState::class);

        if (! $state->isEnabled($rutaId)) {
            return;
        }

        $users = $this->getSelectedRouteCobradoresQuery()
            ->get(['id', 'access_end_hour']);

        if ($users->isEmpty()) {
            $state->disable($rutaId);

            return;
        }

        if ($users->contains(fn (User $user) => $user->access_end_hour === null)) {
            return;
        }

        $hasActiveUsers = $users->contains(
            fn (User $user) => ! $state->hasEndedForEndHour($rutaId, $user->access_end_hour)
        );

        if (! $hasActiveUsers) {
            $state->disable($rutaId);
            $this->getSelectedRouteCobradoresQuery()->update([
                'access_start_hour' => null,
            ]);
        }
    }

    protected function getSelectedRouteCobradoresQuery(): Builder
    {
        $rutaId = $this->getCurrentSelectedRutaId();

        if (! $rutaId) {
            return User::query()->whereRaw('1 = 0');
        }

        return User::query()
            ->role('Cobrador')
            ->whereDoesntHave('roles', function (Builder $query) {
                $query->whereIn('name', self::ACCESS_RESTRICTION_EXCLUDED_ROLES);
            })
            ->whereHas('rutas', function (Builder $query) use ($rutaId) {
                $query->where('ruta.id_ruta', $rutaId);
            });
    }

    /**
     * Datos para la vista responsive (tarjetas móviles)
     */
    protected function getViewData(): array
    {
        return [
            'records' => method_exists($this, 'getTableRecords') ? $this->getTableRecords() : $this->getTableQuery()->get(),
        ];
    }

    /**
     * Abre un modal propio (responsive) para ver comprobantes con navegación,
     * replicando la lógica del action "view" de la tabla.
     */
    public function openComprobanteModal(int $recordId): void
    {
        $abonosQuery = $this->buildComprobanteAbonosQuery();

        $abonos = $abonosQuery->get()->map(function ($abono) {
            // Determinar nombre Yape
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
        // Índice inicial
        $this->viewerIndex = collect($abonos)->search(fn ($a) => $a['id'] === $recordId) ?? 0;
        if ($this->viewerIndex < 0) { $this->viewerIndex = 0; }

        $this->viewerOpen = true;
    }

    public function closeComprobanteModal(): void
    {
        $this->viewerOpen = false;
    }

    protected function getFooterWidgets(): array
    {
        // Ocultar el footer cuando se está mostrando la vista de créditos integrada
        if ($this->mostrarCreditos === true) {
            return [];
        }

        return [
            \App\Filament\Resources\AbonosResource\Widgets\AbonosFooter::class

        ];
    }

    protected function getListeners(): array
{
    return array_merge(parent::getListeners(), [
        'goToActionRecord'
    ]);
}

public function updated($name)
{
    if (in_array($name, ['clienteId', 'fechaDesde', 'fechaHasta', 'tipoConcepto'])) {
        $this->emit('filter-abonos', [
            'clienteId' => $this->clienteId,
            'fechaDesde' => $this->fechaDesde,
            'fechaHasta' => $this->fechaHasta,
            'tipoConcepto' => $this->tipoConcepto
        ]);
    }
}
        protected function getFooterWidgetsColumns(): int|array
    {
        return 1; // Esto hará que el widget ocupe todo el ancho
    }


    protected function shouldPersistTableFiltersInSession(): bool
    {
        return true;
    }

    protected function getTableRecordsPerPageSelectOptions(): array
    {
        return [-1 => 'Todos', 10, 25, 50, 100];
    }

    protected function getDefaultTableRecordsPerPageSelectOption(): int
    {
        return -1; // -1 representa "todos" en Filament
    }

    /**
     * Listener para el evento 'goToActionRecord' emitido por los botones de navegación del modal.
     * Este método se define en el componente de página (ListAbonos) porque es el componente padre
     * que controla el modal de la acción de tabla.
     * @param string|int|null $abonoId El ID del abono al que navegar.
     */
    public function goToActionRecord(?string $abonoId): void
    {
        if ($abonoId === 'null' || !is_numeric($abonoId)) {
            return;
        }

        $newRecord = Abonos::find((int) $abonoId);

        if ($newRecord) {

            $this->mountedTableActionRecord = $newRecord->getKey();
        }
    }

    public function aplicarRango()
    {
        if ($this->fechaDesde && $this->fechaHasta) {
            $this->periodoSeleccionado = 'personalizado';
            $this->resetPage(); // Aplicar directamente la paginación
        }
    }
    public function exportExcel()
    {
        abort_unless(auth()->user()?->can('Exportar Abonos Excel') ?? false, 403);

        $query = $this->getTableQuery();

        // Verifica que la consulta tenga resultados
        if ($query->count() === 0) {
            $this->notify('warning', 'No hay datos para exportar');
            return;
        }

        $filename = 'abonos_' . now()->format('Y-m-d_H-i') . '.xlsx';

        return Excel::download(new AbonosExport($query), $filename);
    }

    public function buildComprobanteAbonosQuery(): Builder
    {
        return $this->buildFilteredAbonosQuery([
            'cliente',
            'usuario',
            'conceptosabonos',
            'yapeCliente',
        ], function (Builder $query) {
            $query->whereHas('conceptosabonos', function (Builder $conceptosQuery) {
                $conceptosQuery->whereNotNull('foto_comprobante');

                if ($this->tipoConcepto) {
                    $conceptosQuery->where('tipo_concepto', $this->tipoConcepto);
                }
            });
        })->orderBy('fecha_pago', 'desc');
    }

    protected function buildFilteredAbonosQuery(array $with = [], ?callable $afterFilters = null): Builder
    {
        $query = parent::getTableQuery();

        if (! empty($with)) {
            $query->with($with);
        }

        $this->applyCommonAbonosFilters($query);

        if ($afterFilters !== null) {
            $afterFilters($query);
        }

        return $query;
    }

    protected function applyCommonAbonosFilters(Builder $query): Builder
    {
        if (! empty($this->clienteId)) {
            $query->where('id_cliente', $this->clienteId);
        }

        $rutaId = $this->getCurrentSelectedRutaId();
        if (! empty($rutaId)) {
            $query->whereHas('cliente', function (Builder $clienteQuery) use ($rutaId) {
                $clienteQuery->where('id_ruta', $rutaId);
            });
        }

        if (! empty($this->tipoConcepto)) {
            $query->whereHas('conceptosabonos', function (Builder $conceptosQuery) {
                $conceptosQuery->where('tipo_concepto', $this->tipoConcepto);
            });
        }

        $this->applyFechaPagoFilter($query, $this->fechaDesde, $this->fechaHasta);

        return $query;
    }

    protected function applyFechaPagoFilter(Builder $query, ?string $fechaDesde, ?string $fechaHasta): Builder
    {
        if ($fechaDesde && $fechaHasta) {
            $query->where('fecha_pago', '>=', Carbon::parse($fechaDesde)->startOfDay())
                ->where('fecha_pago', '<', Carbon::parse($fechaHasta)->addDay()->startOfDay());

            return $query;
        }

        if ($fechaDesde) {
            $query->where('fecha_pago', '>=', Carbon::parse($fechaDesde)->startOfDay());

            return $query;
        }

        if ($fechaHasta) {
            $query->where('fecha_pago', '<', Carbon::parse($fechaHasta)->addDay()->startOfDay());

            return $query;
        }

        $query->where('fecha_pago', '>=', Carbon::today()->startOfDay())
            ->where('fecha_pago', '<', Carbon::tomorrow()->startOfDay());

        return $query;
    }

    // --- Watchers de Livewire para restablecer los abonos al cambiar filtros ---
    public function updatedClienteId($value): void
    {
        $this->mostrarCreditos = false;
        // Persistir la selección de cliente para restaurarla al reingresar
        if ($this->clienteId) {
            Session::put('abonos_cliente_id', $this->clienteId);
        } else {
            Session::forget('abonos_cliente_id');
        }
        $this->emit('filter-abonos', [
            'clienteId' => $this->clienteId,
            'fechaDesde' => $this->fechaDesde,
            'fechaHasta' => $this->fechaHasta,
            'tipoConcepto' => $this->tipoConcepto
        ]);
    }

    // Limpiar selección de cliente al cambiar ruta para evitar datos de otra ruta
    public function applyRouteFilter(?int $rutaId, ?string $rutaName): void
    {
        Log::info('ListAbonos: applyRouteFilter ejecutado', [
            'rutaId' => $rutaId,
            'rutaName' => $rutaName,
            'clienteId_antes' => $this->clienteId
        ]);

        $this->rutaId = $rutaId;

        // Al cambiar de ruta, limpiar el cliente seleccionado y su persistencia
        if ($this->clienteId !== null) {
            $this->clienteId = null;
        }
        Session::forget('abonos_cliente_id');

        Log::info('ListAbonos: Cliente limpiado', [
            'clienteId_despues' => $this->clienteId
        ]);

        $this->resetPage();
    }

    protected function getCurrentSelectedRutaId(): ?int
    {
        $rutaId = Session::get('selected_ruta_id', $this->rutaId);

        return $rutaId !== null ? (int) $rutaId : null;
    }

    public function updatedFechaDesde($value): void
    {
        $this->mostrarCreditos = false;
        Session::put('abonos_fecha_desde', $this->fechaDesde);
        $this->emit('filter-abonos', [
            'clienteId' => $this->clienteId,
            'fechaDesde' => $this->fechaDesde,
            'fechaHasta' => $this->fechaHasta,
            'tipoConcepto' => $this->tipoConcepto
        ]);
    }

    public function updatedFechaHasta($value): void
    {
        $this->mostrarCreditos = false;
        Session::put('abonos_fecha_hasta', $this->fechaHasta);
        $this->emit('filter-abonos', [
            'clienteId' => $this->clienteId,
            'fechaDesde' => $this->fechaDesde,
            'fechaHasta' => $this->fechaHasta,
            'tipoConcepto' => $this->tipoConcepto
        ]);
    }

    public function updatedTipoConcepto($value): void
    {
        $this->mostrarCreditos = false;
        if ($this->tipoConcepto) {
            Session::put('abonos_tipo_concepto', $this->tipoConcepto);
        } else {
            Session::forget('abonos_tipo_concepto');
        }
        $this->emit('filter-abonos', [
            'clienteId' => $this->clienteId,
            'fechaDesde' => $this->fechaDesde,
            'fechaHasta' => $this->fechaHasta,
            'tipoConcepto' => $this->tipoConcepto
        ]);
    }

    // --- Modal de confirmación de eliminación (responsive) ---
    public function openDeleteModal(int $abonoId): void
    {
        $abono = Abonos::with('credito')->find((int) $abonoId);

        if (!$abono) {
            Notification::make()
                ->title('Abono no encontrado')
                ->danger()
                ->send();
            return;
        }

        if (!$this->puedeModificarAbono($abono)) {
            Notification::make()
                ->title('No se puede eliminar este abono')
                ->body($this->getMensajeBloqueo($abono))
                ->warning()
                ->duration(8000)
                ->send();
            return;
        }

        $this->confirmDeleteId = $abonoId;
        $this->confirmDeleteOpen = true;
    }

    public function openEditAbono(int $abonoId)
    {
        $abono = Abonos::with('credito')->find((int) $abonoId);

        if (!$abono) {
            Notification::make()
                ->title('Abono no encontrado')
                ->danger()
                ->send();
            return null;
        }

        if (!$this->puedeModificarAbono($abono)) {
            Notification::make()
                ->title('No se puede editar este abono')
                ->body($this->getMensajeBloqueo($abono))
                ->warning()
                ->duration(8000)
                ->send();
            return null;
        }

        return redirect()->to(AbonosResource::getUrl('edit', ['record' => $abono]));
    }

    public function closeDeleteModal(): void
    {
        $this->confirmDeleteOpen = false;
        $this->confirmDeleteId = null;
    }

    public function confirmDelete(): void
    {
        if ($this->confirmDeleteId) {
            $this->eliminarAbono($this->confirmDeleteId);
        }
        $this->closeDeleteModal();
    }

    public function updatedPeriodoSeleccionado($value): void
    {
        $this->mostrarCreditos = false;
    }

    // Desactivar completamente acciones masivas y ocultar los checkboxes de selección
    protected function getTableBulkActions(): array
    {
        return [];
    }

    /**
     * Eliminar abono desde la vista responsive con permisos y notificaciones
     */
    public function eliminarAbono($abonoId): void
    {
        try {
            $abono = Abonos::with(['credito'])->findOrFail((int) $abonoId);

            if (!auth()->user() || !auth()->user()->can('delete', $abono)) {
                Notification::make()
                    ->title('No autorizado')
                    ->body('No tienes permiso para eliminar abonos.')
                    ->danger()
                    ->send();
                return;
            }

            if (!$this->puedeModificarAbono($abono)) {
                Notification::make()
                    ->title('No se puede eliminar este abono')
                    ->body($this->getMensajeBloqueo($abono))
                    ->warning()
                    ->duration(8000)
                    ->send();
                return;
            }

            DB::transaction(function () use ($abono) {
                $credito = $abono->credito()->lockForUpdate()->first();
                if ($credito && ! (bool) $abono->es_devolucion) {
                    $credito->saldo_actual = round(((float) ($credito->saldo_actual ?? 0)) + (float) ($abono->monto_abono ?? 0), 2);
                    $credito->save();
                }

                if (function_exists('activity')) {
                    activity()
                        ->causedBy(auth()->user())
                        ->performedOn($abono)
                        ->event('deleted')
                        ->log('Abono eliminado desde vista responsive');
                }
                // Registrar log de actividad con detalles, como en HistorialAbonosWidget
                try {
                    $clienteNombre = ($abono->cliente?->nombre . ' ' . $abono->cliente?->apellido) ?: 'Cliente desconocido';
                    $rutaNombre = $abono->ruta?->nombre ?? 'Ruta desconocida';

                    LogActividad::registrar(
                        'Abonos',
                        "Eliminó un abono de la ruta {$rutaNombre} para el cliente {$clienteNombre} del día " . $abono->fecha_pago->format('d M Y') . " por S/" . number_format($abono->monto_abono, 2),
                        [
                            'abono_id' => $abono->id_abono,
                            'cliente_id' => $abono->id_cliente,
                            'ruta_id' => $abono->id_ruta,
                            'fecha_pago' => $abono->fecha_pago->format('Y-m-d'),
                            'monto_abono' => $abono->monto_abono,
                        ]
                    );
                } catch (\Throwable $e) {
                    // Silenciar errores de log para no afectar la eliminación
                }

                $abono->delete();
            });

            Notification::make()
                ->title('Abono eliminado')
                ->success()
                ->send();

            // Refrescar el componente mediante un listener dedicado
            try {
                $this->dispatch('refreshAbonosTable');
                $this->resetPage();
            } catch (\Throwable $e) {
                Log::warning('Post-delete refresh failed in ListAbonos', [
                    'error' => $e->getMessage(),
                ]);
                // Silenciar errores de refresco para no mostrar falsa alarma al usuario
            }
        } catch (\Throwable $e) {
            Log::error('Eliminar abono falló', ['error' => $e->getMessage()]);
            Notification::make()
                ->title('Error al eliminar')
                ->body('Ocurrió un problema al eliminar. Inténtalo nuevamente.')
                ->danger()
                ->send();
        }
    }

    private function puedeModificarAbono(Abonos $abono): bool
    {
        $credito = $abono->credito;

        if (!$credito) {
            return false;
        }

        return !$credito->tieneOtroCreditoActivo();
    }

    private function getMensajeBloqueo(Abonos $abono): string
    {
        $credito = $abono->credito;
        $otroCreditoActivo = $credito?->obtenerOtroCreditoActivo();

        if ($otroCreditoActivo) {
            return 'No se puede modificar este abono porque el cliente ya tiene otro credito activo (#' . $otroCreditoActivo->id_credito . ').';
        }

        return 'No se puede modificar este abono porque el credito asociado ya no esta activo.';
    }
}
