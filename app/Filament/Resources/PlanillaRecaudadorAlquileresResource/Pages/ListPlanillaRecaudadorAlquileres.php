<?php

namespace App\Filament\Resources\PlanillaRecaudadorAlquileresResource\Pages;

use App\Filament\Resources\PlanillaRecaudadorAlquileresResource;
use App\Http\Livewire\Traits\RouteValidation;
use App\Models\PlanillaRecaudadorAlquiler;
use App\Models\Ruta;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Session;

class ListPlanillaRecaudadorAlquileres extends ListRecords
{
    use RouteValidation;

    protected static string $resource = PlanillaRecaudadorAlquileresResource::class;

    public ?string $ordenarPor = 'ruta';
    public ?string $estadoAlquiler = 'activos';
    public ?string $rutaId = null;
    public bool $filtrosValidos = true;

    public function updatedRutaId($value): void
    {
        $rutaId = is_numeric($value) ? (int) $value : null;

        if (!$rutaId) {
            return;
        }

        $ruta = Ruta::find($rutaId);
        if (!$ruta) {
            return;
        }

        Session::put('selected_ruta_id', $ruta->id_ruta);
        Session::put('selected_ruta_name', $ruta->nombre_completo ?? $ruta->nombre);
    }

    public function updatedOrdenarPor(): void
    {
        $this->resetPage();
        $this->emitSelf('$refresh');
    }

    public function updatedEstadoAlquiler(): void
    {
        $this->resetPage();
        $this->emitSelf('$refresh');
    }

    public function mount(): void
    {
        parent::mount();
        $this->validateAndCorrectSelectedRoute();

        if (!Session::has('selected_ruta_id')) {
            $user = auth()->user();
            $ruta = null;

            if (!empty($user->last_selected_ruta_id)) {
                $ruta = Ruta::find($user->last_selected_ruta_id);
            }

            if (!$ruta) {
                $ruta = $user?->rutas()?->where('activa', true)->first();
            }

            if (!$ruta) {
                $ruta = Ruta::where('activa', true)->first();
            }

            if ($ruta) {
                Session::put('selected_ruta_id', $ruta->id_ruta);
                Session::put('selected_ruta_name', $ruta->nombre_completo ?? $ruta->nombre);
                $this->redirect(request()->url());
            }
        }

        $this->rutaId = Session::get('selected_ruta_id');
    }

    protected function shouldPersistTableFiltersInSession(): bool
    {
        return false;
    }

    protected function getActions(): array
    {
        return [];
    }

    protected function getHeader(): View
    {
        return view('filament.resources.planilla-recaudador-alquileres-resource.header', [
            'rutas' => Ruta::all(),
            'ordenarPor' => $this->ordenarPor,
            'estadoAlquiler' => $this->estadoAlquiler,
            'rutaId' => $this->rutaId,
            'filtrosValidos' => $this->filtrosValidos,
        ]);
    }

    public function getTableRecords(): \Illuminate\Contracts\Pagination\Paginator
    {
        return new LengthAwarePaginator(collect([]), 0, 10, 1);
    }

    public function getTableQuery(): Builder
    {
        $query = parent::getTableQuery()
            ->with([
                'departamento.edificio',
                'inquilino',
            ])
            ->withSum(['pagos as suma_garantia' => fn ($q) => $q->where('tipo_pago', 'garantia')], 'monto_pagado');

        if ($this->rutaId) {
            $query->whereHas('inquilino', function ($q) {
                $q->where('id_ruta', $this->rutaId);
            });
        }

        if ($this->estadoAlquiler === 'activos') {
            $query->where('estado_alquiler', 'activo');
        } elseif ($this->estadoAlquiler === 'finalizados') {
            $query->where('estado_alquiler', 'finalizado');
        }

        switch ($this->ordenarPor) {
            case 'fecha':
                $query->orderByDesc('fecha_proximo_pago')->orderByDesc('id_alquiler');
                break;
            case 'nombre':
                $query->orderBy('id_cliente_alquiler')->orderByDesc('id_alquiler');
                break;
            case 'ruta':
            default:
                $query->orderBy('id_departamento')->orderByDesc('id_alquiler');
                break;
        }

        return $query;
    }

    protected function getFooter(): View
    {
        $queryBase = $this->getTableQuery();

        $alquileresFormales = (clone $queryBase)->where('tipo_alquiler', 1)->get();
        $alquileresNoFormales = (clone $queryBase)
            ->where(function ($q) {
                $q->where('tipo_alquiler', 0)->orWhereNull('tipo_alquiler');
            })
            ->get();

        $totalesFormales = [
            'alquiler' => (float) $alquileresFormales->sum('precio_mensual'),
            'saldo' => (float) $alquileresFormales->sum(fn ($a) => (float) ($a->deuda_total ?? 0)),
            'garantia_cancelada' => (float) $alquileresFormales->sum(fn ($a) => (float) (data_get($a, 'suma_garantia') ?? 0)),
        ];

        $totalesNoFormales = [
            'alquiler' => (float) $alquileresNoFormales->sum('precio_mensual'),
            'saldo' => (float) $alquileresNoFormales->sum(fn ($a) => (float) ($a->deuda_total ?? 0)),
            'garantia_cancelada' => (float) $alquileresNoFormales->sum(fn ($a) => (float) (data_get($a, 'suma_garantia') ?? 0)),
        ];

        $totalGeneral = [
            'alquiler' => $totalesFormales['alquiler'] + $totalesNoFormales['alquiler'],
            'saldo' => $totalesFormales['saldo'] + $totalesNoFormales['saldo'],
            'garantia_cancelada' => $totalesFormales['garantia_cancelada'] + $totalesNoFormales['garantia_cancelada'],
        ];

        return view('filament.resources.planilla-recaudador-alquileres-resource.footer', [
            'alquileresFormales' => $alquileresFormales,
            'alquileresNoFormales' => $alquileresNoFormales,
            'totalesFormales' => $totalesFormales,
            'totalesNoFormales' => $totalesNoFormales,
            'totalGeneral' => $totalGeneral,
        ]);
    }

    public function exportToPDF()
    {
        $queryBase = $this->getTableQuery();

        $alquileresFormales = (clone $queryBase)->where('tipo_alquiler', 1)->get();
        $alquileresNoFormales = (clone $queryBase)
            ->where(function ($q) {
                $q->where('tipo_alquiler', 0)->orWhereNull('tipo_alquiler');
            })
            ->get();

        $rutaNombre = $this->rutaId ? (Ruta::find($this->rutaId)->nombre ?? 'Ruta') : 'Todas las rutas';

        $pdf = Pdf::loadView('filament.resources.pdf.planilla-recaudador-alquileres', [
            'alquileresFormales' => $alquileresFormales,
            'alquileresNoFormales' => $alquileresNoFormales,
            'rutaNombre' => $rutaNombre,
            'fecha' => now()->format('d/m/Y'),
        ]);

        return response()->streamDownload(
            fn () => print($pdf->stream()),
            'planilla-recaudador-alquileres-' . now()->format('Y-m-d') . '.pdf'
        );
    }
}
