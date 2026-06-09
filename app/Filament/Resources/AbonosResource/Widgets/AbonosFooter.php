<?php

namespace App\Filament\Resources\AbonosResource\Widgets;

use App\Models\Abonos;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Session;

class AbonosFooter extends Widget

{

    protected static string $view = 'filament.resources.abonos-resource.abonos-footer';
        protected int|string|array $columnSpan = 'full';

    
    // Agregar propiedades públicas para los filtros
    public $fechaDesde;
    public $fechaHasta;
    public $clienteId;
    public $tipoConcepto;
    protected ?\Illuminate\Support\Collection $footerDataCache = null;

    // Escuchar eventos de la tabla
    protected $listeners = [
    'filter-abonos' => 'applyFilters'
];

public function applyFilters($filters)
{
    $this->clienteId = $filters['clienteId'] ?? null;
    $this->fechaDesde = $filters['fechaDesde'] ?? null;
    $this->fechaHasta = $filters['fechaHasta'] ?? null;
    $this->tipoConcepto = $filters['tipoConcepto'] ?? null;
    $this->footerDataCache = null;
    $this->emit('$refresh');
}

    protected function getFilteredQuery(): Builder
    {
        $rutaId = Session::get('selected_ruta_id');
        
        $query = Abonos::query();
        
        $fechaDesde = $this->fechaDesde ?? request()->query('fechaDesde');
        $fechaHasta = $this->fechaHasta ?? request()->query('fechaHasta');

        if ($fechaDesde && $fechaHasta) {
            $query->where('fecha_pago', '>=', \Carbon\Carbon::parse($fechaDesde)->startOfDay())
                ->where('fecha_pago', '<', \Carbon\Carbon::parse($fechaHasta)->addDay()->startOfDay());
        } elseif ($fechaDesde) {
            $query->where('fecha_pago', '>=', \Carbon\Carbon::parse($fechaDesde)->startOfDay());
        } elseif ($fechaHasta) {
            $query->where('fecha_pago', '<', \Carbon\Carbon::parse($fechaHasta)->addDay()->startOfDay());
        } else {
            $query->where('fecha_pago', '>=', \Carbon\Carbon::today()->startOfDay())
                ->where('fecha_pago', '<', \Carbon\Carbon::tomorrow()->startOfDay());
        }

        $clienteId = $this->clienteId ?? request()->query('clienteId');
        $tipoConcepto = $this->tipoConcepto ?? request()->query('tipoConcepto');

        $query->when($clienteId, fn($q) => $q->where('id_cliente', $clienteId))
              ->when($tipoConcepto, fn($q) => $q->whereHas('conceptosabonos', fn($q2) =>
                  $q2->where('tipo_concepto', $tipoConcepto)))
              ->when($rutaId, fn($q) => $q->whereHas('cliente', fn($q2) =>
                  $q2->where('id_ruta', $rutaId)));
              
        return $query;
    }

    public function getFooterData()
    {
        if ($this->footerDataCache !== null) {
            return $this->footerDataCache;
        }

        $this->footerDataCache = $this->getFilteredQuery()
            ->select([
                'users.id',
                'users.name',
                DB::raw('SUM(abonos.monto_abono) as total_abonos'),
                DB::raw('COUNT(DISTINCT abonos.id_cliente) as clientes_count')
            ])
            ->join('users', 'abonos.id_usuario', '=', 'users.id')
            ->groupBy('users.id', 'users.name')
            ->get();

        return $this->footerDataCache;
    }

    

    public function getTotalGeneral()
    {
        return $this->getFooterData()->sum('total_abonos');
    }

    public function getTotalClientes()
    {
        return $this->getFooterData()->sum('clientes_count');
    }

    public function getRutaIdProperty()
    {
        return Session::get('selected_ruta_id');
    }
}
