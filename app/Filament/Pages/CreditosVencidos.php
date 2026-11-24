<?php

namespace App\Filament\Pages;

use App\Http\Livewire\Traits\RouteValidation;
use App\Models\PlanillaRecaudador;
use Carbon\Carbon;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Session;

class CreditosVencidos extends Page implements HasTable
{
    use RouteValidation;
    use InteractsWithTable;

    protected const CATEGORIAS = ['7_dias', '15_dias', '30_dias', '60_dias', '90_dias'];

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
        $this->resetPage();
    }

    public function isMobileDevice(): bool
    {
        return (bool) session('is_mobile_device', false);
    }

    public function updatedSearch(): void
    {
        Session::put('creditos_vencidos_search', (string) $this->search);
        $this->resetPage();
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
            '30_dias' => $query->whereRaw("{$formula} BETWEEN 16 AND 30"),
            '60_dias' => $query->whereRaw("{$formula} BETWEEN 31 AND 60"),
            '90_dias' => $query->whereRaw("{$formula} >= 61"),
            default => $query,
        };
    }

    protected function getTableQuery(): Builder
    {
        return $this->applyCategoriaFilter($this->buildBaseQuery());
    }

    protected function getTableColumns(): array
    {
        return [
            Tables\Columns\TextColumn::make('cliente_completo')
                ->label('Cliente')
                ->sortable(true, fn (Builder $query, string $direction) => $query->reorder('vista_planillas_recaudador.cliente_completo', $direction))
                ->wrap(),

            Tables\Columns\TextColumn::make('dias_atraso')
                ->label('Días vencidos')
                ->sortable(true, fn (Builder $query, string $direction) => $query->reorder('vista_planillas_recaudador.dias_atraso', $direction))
                ->color('danger')
                ->alignRight(),

            Tables\Columns\TextColumn::make('valor_credito')
                ->label('Capital')
                ->money('PEN', true)
                ->sortable(true, fn (Builder $query, string $direction) => $query->reorder('vista_planillas_recaudador.valor_credito', $direction))
                ->alignRight(),

            Tables\Columns\TextColumn::make('total_abonos')
                ->label('Abonos')
                ->money('PEN', true)
                ->alignRight(),

            Tables\Columns\TextColumn::make('saldo_actual')
                ->label('Saldo')
                ->money('PEN', true)
                ->sortable(true, fn (Builder $query, string $direction) => $query->reorder('vista_planillas_recaudador.saldo_actual', $direction))
                ->alignRight(),

            Tables\Columns\TextColumn::make('porcentaje_interes')
                ->label('Interés %')
                ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 2, '.', ''), '0'), '.') . '%')
                ->alignRight(),

            Tables\Columns\TextColumn::make('dias_transcurridos')
                ->label('Días Trans.')
                ->formatStateUsing(function ($record) {
                    if (empty($record->fecha_credito)) {
                        return '0';
                    }
                    return (string) Carbon::parse($record->fecha_credito)->diffInDays(now());
                })
                ->alignRight(),

            Tables\Columns\TextColumn::make('usuario_creador')
                ->label('Usuario'),

            Tables\Columns\TextColumn::make('fecha_credito')
                ->label('Fecha')
                ->date('d M Y'),
        ];
    }

    protected function getTableActions(): array
    {
        return [
            Tables\Actions\Action::make('pagar')
                ->label('Pagar')
                ->icon('heroicon-o-cash')
                ->color('success')
                ->button()
                ->visible(fn ($record) => auth()->user()->can('create', \App\Models\Abonos::class)
                    && (float) ($record->saldo_actual ?? 0) > 0)
                ->url(fn ($record) => \App\Filament\Resources\AbonosResource::getUrl('create') . '?' . http_build_query([
                    'cliente_id' => $record->id_cliente,
                    'credito_id' => $record->id_credito,
                    'return_url' => url('/creditos-vencidos'),
                ])),

            Tables\Actions\Action::make('historial')
                ->label('Historial')
                ->icon('heroicon-o-clock')
                ->color('primary')
                ->button()
                ->url(fn ($record) => route('filament.resources.creditos.historial-credito', ['credito' => $record->id_credito])),
        ];
    }

    protected function getTableRecordsPerPageSelectOptions(): array
    {
        return [10, 25, 50, 100];
    }

    protected function getDefaultTableRecordsPerPageSelectOption(): int
    {
        return 25;
    }

    protected function getTableEmptyStateHeading(): ?string
    {
        return 'No se encontraron registros';
    }

    protected function getViewData(): array
    {
        $baseQuery = $this->buildBaseQuery();
        $creditos = $this->applyCategoriaFilter(clone $baseQuery)->get();

        $formula = 'DATEDIFF(CURRENT_DATE, vista_planillas_recaudador.fecha_vencimiento)';

        $count7 = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 1 AND 7")->count();
        $count15 = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 8 AND 15")->count();
        $count30 = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 16 AND 30")->count();
        $count60 = (clone $baseQuery)->whereRaw("{$formula} BETWEEN 31 AND 60")->count();
        $count90 = (clone $baseQuery)->whereRaw("{$formula} >= 61")->count();

        $contadores = [
            'verde' => $count7,
            'amarillo' => $count15,
            'rojo' => $count30,
            'morado' => $count60,
            'gris' => $count90,
        ];

        return [
            'creditos' => $creditos,
            'contadores' => $contadores,
        ];
    }
}
