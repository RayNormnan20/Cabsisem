<?php

namespace App\Filament\Resources\PlanillaRecaudadorAlquileresResource\Pages;

use App\Filament\Resources\PlanillaRecaudadorAlquileresResource;
use App\Http\Livewire\Traits\RouteValidation;
use App\Models\PlanillaRecaudadorAlquiler;
use App\Models\Alquiler;
use App\Models\Edificio;
use App\Models\PagoAlquiler;
use App\Models\Ruta;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Filament\Resources\Pages\ListRecords;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Session;

class ListPlanillaRecaudadorAlquileres extends ListRecords
{
    use RouteValidation;

    protected static string $resource = PlanillaRecaudadorAlquileresResource::class;

    public ?string $ordenarPor = 'nombre';
    public ?string $estadoAlquiler = 'activos';
    public ?string $rutaId = null;
    public $edificioId = null;
    public bool $filtrosValidos = true;
    public bool $confirmandoEliminacionAlquiler = false;
    public ?int $alquilerAEliminarId = null;
    public bool $visualizandoImagenesAlquiler = false;
    public array $imagenesAlquiler = [];

    protected function getPlanillaStateSessionKey(): string
    {
        return 'planilla_recaudador_alquileres_state';
    }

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
        $this->edificioId = null;
        $this->resetPage();
        $this->emitSelf('$refresh');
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

    public function updatedEdificioId($value = null): void
    {
        $this->edificioId = is_numeric($value) ? (int) $value : null;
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

        $sessionState = session()->get($this->getPlanillaStateSessionKey());
        if (is_array($sessionState)) {
            $restoredRutaId = $sessionState['rutaId'] ?? null;
            if (is_numeric($restoredRutaId)) {
                $ruta = Ruta::find((int) $restoredRutaId);
                if ($ruta) {
                    Session::put('selected_ruta_id', $ruta->id_ruta);
                    Session::put('selected_ruta_name', $ruta->nombre_completo ?? $ruta->nombre);
                    $this->rutaId = (string) $ruta->id_ruta;
                }
            }

            $ordenarPor = $sessionState['ordenarPor'] ?? null;
            if (in_array($ordenarPor, ['fecha', 'nombre'], true)) {
                $this->ordenarPor = $ordenarPor;
            }

            $estado = $sessionState['estadoAlquiler'] ?? null;
            if (in_array($estado, ['activos', 'finalizados', 'todos'], true)) {
                $this->estadoAlquiler = $estado;
            }

            $edificioId = $sessionState['edificioId'] ?? null;
            $this->edificioId = is_numeric($edificioId) ? (int) $edificioId : null;
        }

        if (request()->boolean('prra_restore')) {
            $restoredRutaId = request()->filled('prra_ruta') ? (int) request()->query('prra_ruta') : null;
            if ($restoredRutaId) {
                $ruta = Ruta::find($restoredRutaId);
                if ($ruta) {
                    Session::put('selected_ruta_id', $ruta->id_ruta);
                    Session::put('selected_ruta_name', $ruta->nombre_completo ?? $ruta->nombre);
                    $this->rutaId = (string) $ruta->id_ruta;
                }
            }

            $ordenarPor = request()->query('prra_ordenar_por');
            if (in_array($ordenarPor, ['fecha', 'nombre'], true)) {
                $this->ordenarPor = $ordenarPor;
            }

            $estado = request()->query('prra_estado');
            if (in_array($estado, ['activos', 'finalizados', 'todos'], true)) {
                $this->estadoAlquiler = $estado;
            }

            $this->edificioId = request()->filled('prra_edificio') ? (int) request()->query('prra_edificio') : null;
        }
    }

    protected function getReturnUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function alquilerEstaFinalizado(Alquiler $alquiler): bool
    {
        return strtolower(trim((string) ($alquiler->estado_alquiler ?? ''))) === 'finalizado';
    }

    protected function alquilerTieneOtroActivo(Alquiler $alquiler): bool
    {
        return $alquiler->tieneOtroActivoEnDepartamento();
    }

    protected function alquilerEsUltimoDelDepartamento(Alquiler $alquiler): bool
    {
        return $alquiler->esUltimoDelDepartamento();
    }

    protected function alquilerTienePagos(Alquiler $alquiler): bool
    {
        static $cache = [];
        $key = (int) $alquiler->id_alquiler;
        if (!array_key_exists($key, $cache)) {
            $cache[$key] = PagoAlquiler::query()
                ->where('id_alquiler', $alquiler->id_alquiler)
                ->exists();
        }

        return (bool) $cache[$key];
    }

    protected function puedeEditarAlquiler(Alquiler $alquiler): bool
    {
        if (!(auth()->user()?->can('Actualizar Alquiler') ?? false)) {
            return false;
        }

        if (!$this->alquilerEsUltimoDelDepartamento($alquiler)) {
            return false;
        }

        if ($this->alquilerTieneOtroActivo($alquiler)) {
            return false;
        }

        return true;
    }

    protected function puedeEliminarAlquiler(Alquiler $alquiler): bool
    {
        if (!(auth()->user()?->can('Eliminar Alquiler') ?? false)) {
            return false;
        }

        if ($this->alquilerEstaFinalizado($alquiler)) {
            return false;
        }

        if ($this->alquilerTieneOtroActivo($alquiler)) {
            return false;
        }

        if ($this->alquilerTienePagos($alquiler)) {
            return false;
        }

        return true;
    }

    protected function mensajeNoPuedeEditar(Alquiler $alquiler): string
    {
        if (!$this->alquilerEsUltimoDelDepartamento($alquiler)) {
            return 'Solo se puede editar el ultimo alquiler del departamento.';
        }

        return 'No se puede editar este alquiler porque el departamento ya tiene otro alquiler activo.';
    }

    protected function mensajeNoPuedeEliminar(Alquiler $alquiler): string
    {
        $tienePagos = $this->alquilerTienePagos($alquiler);
        if ($tienePagos) {
            return 'Debe eliminar los abonos primero para poder eliminar el alquiler.';
        }

        if ($this->alquilerEstaFinalizado($alquiler)) {
            return 'Este alquiler no se puede eliminar porque está finalizado o el departamento ya tiene otro alquiler activo.';
        }

        return 'Este alquiler no se puede eliminar porque el departamento ya tiene otro alquiler activo.';
    }

    public function notificarEdicionDenegada(int $alquilerId): void
    {
        $alquiler = PlanillaRecaudadorAlquiler::find($alquilerId);
        if (!$alquiler) {
            return;
        }

        if (!(auth()->user()?->can('Actualizar Alquiler') ?? false)) {
            return;
        }

        Notification::make()
            ->title('No se puede editar este alquiler')
            ->body($this->mensajeNoPuedeEditar($alquiler))
            ->danger()
            ->send();
    }

    public function editarAlquilerDesdePlanilla(int $alquilerId): void
    {
        $alquiler = PlanillaRecaudadorAlquiler::find($alquilerId);
        if (!$alquiler) {
            return;
        }

        if (!$this->puedeEditarAlquiler($alquiler)) {
            Notification::make()
                ->title('No se puede editar este alquiler')
                ->body($this->mensajeNoPuedeEditar($alquiler))
                ->danger()
                ->send();
            return;
        }

        session()->put($this->getPlanillaStateSessionKey(), [
            'rutaId' => $this->rutaId,
            'ordenarPor' => $this->ordenarPor,
            'estadoAlquiler' => $this->estadoAlquiler,
            'edificioId' => $this->edificioId,
        ]);

        session()->put('alquileres_return_url', $this->getReturnUrl());

        $this->redirect(\App\Filament\Resources\AlquileresResource::getUrl('edit', [
            'record' => $alquiler->id_alquiler,
        ]));
    }

    public function notificarEliminacionDenegada(int $alquilerId): void
    {
        $alquiler = PlanillaRecaudadorAlquiler::find($alquilerId);
        if (!$alquiler) {
            return;
        }

        if (!(auth()->user()?->can('Eliminar Alquiler') ?? false)) {
            return;
        }

        Notification::make()
            ->title('No se puede eliminar este alquiler')
            ->body($this->mensajeNoPuedeEliminar($alquiler))
            ->danger()
            ->send();
    }

    public function confirmarEliminarAlquiler(int $alquilerId): void
    {
        $alquiler = PlanillaRecaudadorAlquiler::find($alquilerId);
        if (!$alquiler) {
            return;
        }

        if (!$this->puedeEliminarAlquiler($alquiler)) {
            Notification::make()
                ->title('No se puede eliminar este alquiler')
                ->body($this->mensajeNoPuedeEliminar($alquiler))
                ->danger()
                ->send();
            return;
        }

        $this->alquilerAEliminarId = (int) $alquiler->id_alquiler;
        $this->confirmandoEliminacionAlquiler = true;
    }

    public function cancelarEliminarAlquiler(): void
    {
        $this->confirmandoEliminacionAlquiler = false;
        $this->alquilerAEliminarId = null;
    }

    public function eliminarAlquiler(): void
    {
        if (!$this->alquilerAEliminarId) {
            return;
        }

        $alquiler = PlanillaRecaudadorAlquiler::find($this->alquilerAEliminarId);
        if (!$alquiler) {
            $this->cancelarEliminarAlquiler();
            return;
        }

        if (!$this->puedeEliminarAlquiler($alquiler)) {
            Notification::make()
                ->title('No se puede eliminar este alquiler')
                ->body($this->mensajeNoPuedeEliminar($alquiler))
                ->danger()
                ->send();
            $this->cancelarEliminarAlquiler();
            return;
        }

        $alquiler->delete();

        $this->cancelarEliminarAlquiler();
        $this->resetPage();
        $this->emitSelf('$refresh');

        Notification::make()
            ->title('Alquiler eliminado')
            ->success()
            ->send();
    }

    public function verImagenesAlquiler(int $alquilerId): void
    {
        $alquiler = PlanillaRecaudadorAlquiler::find($alquilerId);
        if (!$alquiler) {
            return;
        }

        $urls = [];
        if (!empty($alquiler->imagen_1_path)) {
            $urls[] = asset('storage/' . $alquiler->imagen_1_path);
        }
        if (!empty($alquiler->imagen_2_path)) {
            $urls[] = asset('storage/' . $alquiler->imagen_2_path);
        }
        if (!empty($alquiler->imagen_3_path)) {
            $urls[] = asset('storage/' . $alquiler->imagen_3_path);
        }

        if (empty($urls)) {
            Notification::make()
                ->title('No hay imágenes disponibles')
                ->warning()
                ->send();
            return;
        }

        $this->imagenesAlquiler = $urls;
        $this->visualizandoImagenesAlquiler = true;
    }

    public function cerrarImagenesAlquiler(): void
    {
        $this->visualizandoImagenesAlquiler = false;
        $this->imagenesAlquiler = [];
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
        $edificios = Edificio::query()
            ->where('activo', true)
            ->when($this->rutaId, fn ($q) => $q->where('id_ruta', $this->rutaId))
            ->orderBy('nombre')
            ->pluck('nombre', 'id_edificio')
            ->toArray();

        return view('filament.resources.planilla-recaudador-alquileres-resource.header', [
            'rutas' => Ruta::all(),
            'edificios' => $edificios,
            'ordenarPor' => $this->ordenarPor,
            'estadoAlquiler' => $this->estadoAlquiler,
            'rutaId' => $this->rutaId,
            'edificioId' => $this->edificioId,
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

        $rutaId = is_numeric($this->rutaId) ? (int) $this->rutaId : null;
        if ($rutaId) {
            $query->whereHas('inquilino', function ($q) use ($rutaId) {
                $q->where('id_ruta', $rutaId);
            });
        }

        if ($this->estadoAlquiler === 'activos') {
            $query->where('estado_alquiler', 'activo');
        } elseif ($this->estadoAlquiler === 'finalizados') {
            $query->where('estado_alquiler', 'finalizado');
        }

        $edificioId = is_numeric($this->edificioId) ? (int) $this->edificioId : null;
        if ($edificioId) {
            $query->whereHas('departamento', function ($q) use ($edificioId) {
                $q->where('id_edificio', $edificioId);
            });
        }

        switch ($this->ordenarPor) {
            case 'fecha':
                $query->orderByDesc('fecha_proximo_pago')->orderByDesc('id_alquiler');
                break;
            case 'nombre':
                $query
                    ->leftJoin('clientes_alquiler as ca', 'alquileres.id_cliente_alquiler', '=', 'ca.id_cliente_alquiler')
                    ->select('alquileres.*')
                    ->orderBy('ca.nombre')
                    ->orderBy('ca.apellido')
                    ->orderByDesc('alquileres.id_alquiler');
                break;
            default:
                $query->orderBy('id_departamento')->orderByDesc('id_alquiler');
                break;
        }

        return $query;
    }

    protected function getFooter(): View
    {
        $queryBase = $this->getTableQuery();

        $alquileresFormales = $this->prepararColeccionPlanilla(
            (clone $queryBase)->where('tipo_alquiler', 1)->get()
        );
        $alquileresNoFormales = $this->prepararColeccionPlanilla(
            (clone $queryBase)
            ->where(function ($q) {
                $q->where('tipo_alquiler', 0)->orWhereNull('tipo_alquiler');
            })
            ->get()
        );

        $totalesFormales = $this->calcularTotalesPlanilla($alquileresFormales);
        $totalesNoFormales = $this->calcularTotalesPlanilla($alquileresNoFormales);
        $totalGeneral = $this->sumarTotalesPlanilla($totalesFormales, $totalesNoFormales);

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

        $alquileresFormales = $this->prepararColeccionPlanilla(
            (clone $queryBase)->where('tipo_alquiler', 1)->get()
        );
        $alquileresNoFormales = $this->prepararColeccionPlanilla(
            (clone $queryBase)
            ->where(function ($q) {
                $q->where('tipo_alquiler', 0)->orWhereNull('tipo_alquiler');
            })
            ->get()
        );

        $rutaNombre = $this->rutaId ? (Ruta::find($this->rutaId)->nombre ?? 'Ruta') : 'Todas las rutas';

        $pdf = Pdf::loadView('filament.resources.pdf.planilla-recaudador-alquileres', [
            'alquileresFormales' => $alquileresFormales,
            'alquileresNoFormales' => $alquileresNoFormales,
            'rutaNombre' => $rutaNombre,
            'fecha' => now()->format('d/m/Y'),
            'totalesFormales' => $this->calcularTotalesPlanilla($alquileresFormales),
            'totalesNoFormales' => $this->calcularTotalesPlanilla($alquileresNoFormales),
        ]);

        return response()->streamDownload(
            fn () => print($pdf->stream()),
            'planilla-recaudador-alquileres-' . now()->format('Y-m-d') . '.pdf'
        );
    }

    protected function prepararColeccionPlanilla($alquileres)
    {
        $fechaActual = Carbon::now()->startOfMonth();

        return $alquileres->map(function ($alquiler) use ($fechaActual) {
            $montoAlquiler = (float) $alquiler->obtenerPrecioMensualParaMes($fechaActual);
            $montoImpuesto = $alquiler->aplicaImpuestoParaMes($fechaActual)
                ? round(($montoAlquiler * (float) $alquiler->obtenerPorcentajeImpuestoParaMes($fechaActual)) / 100, 2)
                : 0.0;
            $impuestoPagado = (float) PagoAlquiler::query()
                ->where('id_alquiler', $alquiler->id_alquiler)
                ->where('tipo_pago', 'impuesto')
                ->sum('monto_pagado');

            $alquiler->monto_alquiler_planilla = $montoAlquiler;
            $alquiler->monto_total_impuesto_planilla = $montoImpuesto;
            $alquiler->monto_impuesto_pagado_planilla = $impuestoPagado;
            $alquiler->saldo_planilla = (float) ($alquiler->deuda_total ?? 0);

            return $alquiler;
        });
    }

    protected function calcularTotalesPlanilla($alquileres): array
    {
        return [
            'alquiler' => (float) $alquileres->sum(fn ($a) => (float) ($a->monto_alquiler_planilla ?? 0)),
            'total_impuesto' => (float) $alquileres->sum(fn ($a) => (float) ($a->monto_total_impuesto_planilla ?? 0)),
            'impuesto_pagado' => (float) $alquileres->sum(fn ($a) => (float) ($a->monto_impuesto_pagado_planilla ?? 0)),
            'saldo' => (float) $alquileres->sum(fn ($a) => (float) ($a->saldo_planilla ?? 0)),
            'garantia_cancelada' => (float) $alquileres->sum(fn ($a) => (float) (data_get($a, 'suma_garantia') ?? 0)),
        ];
    }

    protected function sumarTotalesPlanilla(array $totalesFormales, array $totalesNoFormales): array
    {
        return [
            'alquiler' => ($totalesFormales['alquiler'] ?? 0) + ($totalesNoFormales['alquiler'] ?? 0),
            'total_impuesto' => ($totalesFormales['total_impuesto'] ?? 0) + ($totalesNoFormales['total_impuesto'] ?? 0),
            'impuesto_pagado' => ($totalesFormales['impuesto_pagado'] ?? 0) + ($totalesNoFormales['impuesto_pagado'] ?? 0),
            'saldo' => ($totalesFormales['saldo'] ?? 0) + ($totalesNoFormales['saldo'] ?? 0),
            'garantia_cancelada' => ($totalesFormales['garantia_cancelada'] ?? 0) + ($totalesNoFormales['garantia_cancelada'] ?? 0),
        ];
    }
}
