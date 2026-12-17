<?php

namespace App\Filament\Resources\ComprobantesAbonosResource\Pages;

use App\Filament\Resources\ComprobantesAbonosResource;
use App\Http\Livewire\Traits\RouteValidation;
use App\Models\ComprobanteAbono;
use Filament\Pages\Actions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Session;

class ListComprobantesAbonos extends ListRecords
{
    use RouteValidation;

    protected static string $resource = ComprobantesAbonosResource::class;

    protected $listeners = [
        'globalRouteChanged' => 'applyRouteFilter',
        'refreshComponent' => '$refresh',
        '$refresh',
    ];

    public function mount(): void
    {
        parent::mount();
        $this->validateAndCorrectSelectedRoute();
    }

    public function applyRouteFilter(?int $rutaId, ?string $rutaName): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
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

        return $query;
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
