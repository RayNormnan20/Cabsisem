<?php

namespace App\Filament\Pages;

use App\Http\Livewire\Traits\RouteValidation;
use App\Models\PlanillaRecaudador;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Session;

class CreditosVencidos extends Page
{
    use RouteValidation;

    protected static ?string $navigationIcon = 'heroicon-o-exclamation-circle';
    protected static ?string $navigationLabel = 'Créditos vencidos';
    protected static ?string $title = 'Créditos vencidos';
    protected static ?string $slug = 'creditos-vencidos';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationGroup = 'Movimientos';
    protected static string $view = 'filament.pages.creditos-vencidos';

    public string $search = '';
    public string $categoria = '7_dias';

    public function mount(): void
    {
        if (!auth()->check() || !auth()->user()->can('Ver Creditos Vencidos')) {
            abort(403);
        }
        $this->validateAndCorrectSelectedRoute();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->can('Ver Creditos Vencidos');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->can('Ver Creditos Vencidos');
    }

    protected function getHeading(): string
    {
        return '';
    }

    protected function getSubheading(): ?string
    {
        return null;
    }

    public function setCategoria(string $categoria): void
    {
        $categoria = in_array($categoria, ['7_dias', '15_dias', '1_mes', '3_meses', '3_meses_mas'], true)
            ? $categoria
            : '7_dias';

        $this->categoria = $this->categoria === $categoria ? '7_dias' : $categoria;
    }

    protected function buildBaseQuery(): Builder
    {
        $query = PlanillaRecaudador::query()
            ->where('saldo_actual', '>', 0)
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', Carbon::now()->endOfDay());

        $rutaId = Session::get('selected_ruta_id');
        if (!$rutaId) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('id_ruta', $rutaId);

        $search = trim($this->search);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('cliente_completo', 'like', '%' . $search . '%')
                    ->orWhere('telefono', 'like', '%' . $search . '%');
            });
        }

        return $query->orderByDesc('dias_atraso')->orderBy('cliente_completo');
    }

    protected function applyCategoriaFilter(Builder $query): Builder
    {
        return match ($this->categoria) {
            '7_dias' => $query->whereBetween('dias_atraso', [1, 7]),
            '15_dias' => $query->whereBetween('dias_atraso', [8, 15]),
            '1_mes' => $query->whereBetween('dias_atraso', [16, 30]),
            '3_meses' => $query->whereBetween('dias_atraso', [31, 90]),
            '3_meses_mas' => $query->where('dias_atraso', '>=', 91),
            default => $query,
        };
    }

    protected function getViewData(): array
    {
        $baseQuery = $this->buildBaseQuery();
        $baseCreditos = (clone $baseQuery)->get();
        $creditos = $this->applyCategoriaFilter(clone $baseQuery)->get();

        $count7 = $baseCreditos->whereBetween('dias_atraso', [1, 7])->count();
        $count15 = $baseCreditos->whereBetween('dias_atraso', [8, 15])->count();
        $count1m = $baseCreditos->whereBetween('dias_atraso', [16, 30])->count();
        $count3m = $baseCreditos->whereBetween('dias_atraso', [31, 90])->count();
        $count3mMas = $baseCreditos->where('dias_atraso', '>=', 91)->count();

        $contadores = [
            'verde' => $count7,
            'amarillo' => $count15,
            'rojo' => $count1m,
            'morado' => $count3m,
            'gris' => $count3mMas,
        ];

        return [
            'creditos' => $creditos,
            'contadores' => $contadores,
        ];
    }
}
