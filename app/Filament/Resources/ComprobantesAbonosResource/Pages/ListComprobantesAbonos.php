<?php

namespace App\Filament\Resources\ComprobantesAbonosResource\Pages;

use App\Filament\Resources\ComprobantesAbonosResource;
use App\Http\Livewire\Traits\RouteValidation;
use App\Models\ComprobanteAbono;
use Filament\Pages\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Session;

class ListComprobantesAbonos extends ListRecords
{
    use RouteValidation;

    protected static string $resource = ComprobantesAbonosResource::class;

    /** Rango del filtro de fecha del listado (por defecto "hoy"). */
    public ?string $fechaComprobanteDesde = null;
    public ?string $fechaComprobanteHasta = null;
    public ?string $fechaComprobantePeriodo = 'hoy';

    protected $listeners = [
        'globalRouteChanged' => 'applyRouteFilter',
        'refreshComponent' => '$refresh',
        '$refresh',
    ];

    public function mount(): void
    {
        parent::mount();
        $this->validateAndCorrectSelectedRoute();

        // El filtro de fecha se muestra solo a quien puede "Filtrar
        // Comprobante Abono" (igual que el aplicativo movil). Arranca en "hoy".
        // Sin ese permiso el control no aparece y el listado va sin filtro.
        if ($this->puedeFiltrarPorFecha()) {
            $hoy = now()->toDateString();
            $this->fechaComprobanteDesde ??= $hoy;
            $this->fechaComprobanteHasta ??= $hoy;
        } else {
            $this->fechaComprobanteDesde = null;
            $this->fechaComprobanteHasta = null;
        }
    }

    public function applyRouteFilter(?int $rutaId, ?string $rutaName): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }

    public function updatedFechaComprobanteDesde(): void
    {
        $this->resetPage();
    }

    public function updatedFechaComprobanteHasta(): void
    {
        $this->resetPage();
    }

    /** Boton "Limpiar" del filtro de fecha: vuelve al dia de hoy. */
    public function limpiarFiltroFechaComprobantes(): void
    {
        $hoy = now()->toDateString();
        $this->fechaComprobanteDesde = $hoy;
        $this->fechaComprobanteHasta = $hoy;
        $this->fechaComprobantePeriodo = 'hoy';
        $this->resetPage();
    }

    /**
     * Control "Filtrar por fecha" (mismo diseno que "Vencidos por fecha" de
     * Planilla Recaudador). Devuelve null cuando el rol no puede "Actualizar
     * Comprobante Abono", de modo que el filtro no se muestra.
     */
    protected function getHeader(): ?View
    {
        if (! $this->puedeFiltrarPorFecha()) {
            return null;
        }

        return view('filament.resources.comprobantes-abonos-resource.header', [
            'fechaComprobanteDesde' => $this->fechaComprobanteDesde,
            'fechaComprobanteHasta' => $this->fechaComprobanteHasta,
            'fechaComprobantePeriodo' => $this->fechaComprobantePeriodo,
        ]);
    }

    protected function getTableQuery(): Builder
    {
        $query = ComprobanteAbono::query();

        // Igual que el resto de listados: se muestran los registros de la ruta
        // seleccionada en la sesion.
        $rutaSeleccionada = Session::get('selected_ruta_id');
        if ($rutaSeleccionada) {
            $query->where('id_ruta', $rutaSeleccionada);
        }

        // Filtro de fecha (solo si el rol puede "Actualizar Comprobante Abono").
        if ($this->puedeFiltrarPorFecha()) {
            $query
                ->when(
                    filled($this->fechaComprobanteDesde),
                    fn (Builder $q) => $q->whereDate('fecha_abono', '>=', $this->fechaComprobanteDesde),
                )
                ->when(
                    filled($this->fechaComprobanteHasta),
                    fn (Builder $q) => $q->whereDate('fecha_abono', '<=', $this->fechaComprobanteHasta),
                );
        }

        return $query;
    }

    /**
     * Comprueba el permiso real (Spatie) del usuario autenticado.
     *
     * No se usa Gate: "Gate::before" concede todos los permisos al rol
     * "Super Admin", por lo que el filtro se veria aunque la casilla del rol
     * estuviera desmarcada. Aqui se respeta exactamente lo asignado al rol,
     * igual que en el aplicativo movil.
     *
     * El filtro de fecha se rige por el permiso propio "Filtrar Comprobante
     * Abono" (ya no depende de "Actualizar Comprobante Abono").
     */
    protected function puedeFiltrarPorFecha(): bool
    {
        $user = auth()->user();

        return $user instanceof \App\Models\User
            && $user->getAllPermissions()->contains('name', 'Filtrar Comprobante Abono');
    }

    protected function getActions(): array
    {
        // El comprobante lo genera el dispositivo movil: no se crea desde el web.
        return [
            Actions\CreateAction::make()->hidden(),
        ];
    }

    protected function getTableBulkActions(): array
    {
        return [];
    }
}
