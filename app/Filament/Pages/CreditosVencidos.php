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

    protected const CATEGORIAS = ['7_dias', '15_dias', '1_mes', '3_meses', '3_meses_mas'];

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

        $categoriaSession = (string) Session::get('creditos_vencidos_categoria', $this->categoria);
        $this->categoria = in_array($categoriaSession, self::CATEGORIAS, true) ? $categoriaSession : '7_dias';
        $this->search = (string) Session::get('creditos_vencidos_search', $this->search);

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
        $categoria = in_array($categoria, self::CATEGORIAS, true)
            ? $categoria
            : '7_dias';

        $this->categoria = $this->categoria === $categoria ? '7_dias' : $categoria;
        Session::put('creditos_vencidos_categoria', $this->categoria);
    }

    public function updatedSearch(): void
    {
        Session::put('creditos_vencidos_search', (string) $this->search);
    }

    protected function buildBaseQuery(): Builder
    {
        $query = PlanillaRecaudador::query()
            ->leftJoin('creditos as creditos_src', 'creditos_src.id_credito', '=', 'vista_planillas_recaudador.id_credito')
            ->leftJoin('users as users_creador', 'users_creador.id', '=', 'creditos_src.id_usuario_creador')
            ->select('vista_planillas_recaudador.*', 'users_creador.name as usuario_creador')
            ->where('vista_planillas_recaudador.saldo_actual', '>', 0)
            ->whereNotNull('vista_planillas_recaudador.fecha_vencimiento')
            ->whereDate('vista_planillas_recaudador.fecha_vencimiento', '<', Carbon::now()->endOfDay());

        $rutaId = Session::get('selected_ruta_id');
        if (!$rutaId) {
            return $query->whereRaw('1 = 0');
        }

        $query->where('vista_planillas_recaudador.id_ruta', $rutaId);

        $search = trim($this->search);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('vista_planillas_recaudador.cliente_completo', 'like', '%' . $search . '%')
                    ->orWhere('vista_planillas_recaudador.telefono', 'like', '%' . $search . '%');
            });
        }

        return $query->orderByDesc('vista_planillas_recaudador.dias_atraso')->orderBy('vista_planillas_recaudador.cliente_completo');
    }

    protected function applyCategoriaFilter(Builder $query): Builder
    {
        $formula = 'DATEDIFF(CURRENT_DATE, vista_planillas_recaudador.fecha_vencimiento)';
        
        return match ($this->categoria) {
            '7_dias' => $query->whereRaw("{$formula} BETWEEN 1 AND 7"),
            '15_dias' => $query->whereRaw("{$formula} BETWEEN 8 AND 15"),
            '1_mes' => $query->whereRaw("{$formula} BETWEEN 16 AND 30"),
            '3_meses' => $query->whereRaw("{$formula} BETWEEN 31 AND 90"),
            '3_meses_mas' => $query->whereRaw("{$formula} >= 91"),
            default => $query,
        };
    }

    protected function getViewData(): array
    {
        $baseQuery = $this->buildBaseQuery();
        $creditos = $this->applyCategoriaFilter(clone $baseQuery)->get();

        $formula = 'DATEDIFF(CURRENT_DATE, vista_planillas_recaudador.fecha_vencimiento)';

        $count7 = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 1 AND 7")->count();
        $count15 = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 8 AND 15")->count();
        $count1m = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 16 AND 30")->count();
        $count3m = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 31 AND 90")->count();
        $count3mMas = (clone $baseQuery)->whereRaw("{$formula} >= 91")->count();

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
