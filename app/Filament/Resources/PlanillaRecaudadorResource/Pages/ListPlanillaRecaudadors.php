<?php

namespace App\Filament\Resources\PlanillaRecaudadorResource\Pages;

use App\Events\CreditoDeleted;
use App\Filament\Resources\CreditosResource;
use App\Filament\Resources\PlanillaRecaudadorResource;
use App\Http\Livewire\Traits\RouteValidation;
use App\Models\Creditos;
use App\Models\LogActividad;
use App\Models\Ruta;
use App\Settings\GeneralSettings;
use Filament\Pages\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Response;
use App\Filament\Widgets\PlanillaRecaudadorWebSocketWidget;
use Carbon\Carbon;

class ListPlanillaRecaudadors extends ListRecords
{
    use RouteValidation;
    protected static string $resource = PlanillaRecaudadorResource::class;

    public ?string $ordenarPor = 'ruta';
    public ?string $estadoCredito = 'activos';
    public ?string $rutaId = null;
    public ?string $fechaVencimientoDesde = null;
    public ?string $fechaVencimientoHasta = null;
    public ?string $fechaPeriodo = 'personalizado';
    public ?string $diasVencidos = null;
    public ?string $diasVencidosCustom = null;
    public bool $filtrosValidos = true;
    public bool $todosRegistros = false;

    // Cuando cambia cualquier filtro, mostrar automáticamente todos los registros
    public function updatedRutaId(): void { $this->todosRegistros = true; }
    public function updatedOrdenarPor(): void { $this->todosRegistros = true; }
    public function updatedEstadoCredito(): void { $this->todosRegistros = true; }
    public function updatedFechaVencimientoDesde(): void { $this->todosRegistros = true; }
    public function updatedFechaVencimientoHasta(): void { $this->todosRegistros = true; }
    public function updatedDiasVencidos(): void
    {
        $this->todosRegistros = true;
        if ($this->diasVencidos !== 'personalizado') {
            $this->diasVencidosCustom = null;
        }
    }
    public function updatedDiasVencidosCustom(): void { $this->todosRegistros = true; }

    public function mount(): void
    {
        parent::mount();
        // Validar y corregir la ruta seleccionada usando el trait
        $this->validateAndCorrectSelectedRoute();
        
        // Verificar si hay una ruta seleccionada en la sesión
        if (!Session::has('selected_ruta_id')) {
            $user = auth()->user();
            $ruta = null;

            // 1) Priorizar la última ruta persistida en el usuario
            if (!empty($user->last_selected_ruta_id)) {
                $ruta = Ruta::find($user->last_selected_ruta_id);
            }

            // 2) Si no existe, tomar la primera ruta activa asignada al usuario
            if (!$ruta) {
                $ruta = $user->rutas()->where('activa', true)->first();
            }

            // 3) Si el usuario no tiene rutas activas, tomar la primera activa global
            if (!$ruta) {
                $ruta = Ruta::where('activa', true)->first();
            }

            if ($ruta) {
                Session::put('selected_ruta_id', $ruta->id_ruta);
                Session::put('selected_ruta_name', $ruta->nombre_completo ?? $ruta->nombre);
                
                // Disparar notificación para el usuario
                $this->notify('success', 'Ruta seleccionada: ' . ($ruta->nombre_completo ?? $ruta->nombre));
                
                // Forzar recarga de los widgets
                $this->redirect(request()->url());
            }
        }
        
        // Establecer rutaId desde la sesión
        $this->rutaId = Session::get('selected_ruta_id');
    }

    protected function getActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->hidden(), // Ocultar creación ya que es una vista
        ];
    }

    protected function getHeader(): View
    {
        return view('filament.resources.planilla-recaudador-resource.header', [
            'rutas' => Ruta::all(),
            'ordenarPor' => $this->ordenarPor,
            'estadoCredito' => $this->estadoCredito, // Corregido: estaba como $this->estadoCredito
            'rutaId' => $this->rutaId,
            'fechaVencimientoDesde' => $this->fechaVencimientoDesde,
            'fechaVencimientoHasta' => $this->fechaVencimientoHasta,
            'fechaPeriodo' => $this->fechaPeriodo,
            'diasVencidos' => $this->diasVencidos,
            'diasVencidosCustom' => $this->diasVencidosCustom,
            'filtrosValidos' => $this->filtrosValidos
        ]);
    }

    protected function getHeaderWidgets(): array
    {
        return [
            PlanillaRecaudadorWebSocketWidget::class,
        ];
    }

    public function getExtraBodyAttributes(): array
    {
        return [
            'style' => 'background: white;'
        ];
    }

    protected function getFooter(): View
    {
        $query = $this->buildPlanillaQuery($this->estadoCredito === 'adicionales');

        // Por defecto 50 registros; si "Todos" está activado, mostrar todos (respetando filtros)
        $registros = $this->todosRegistros ? $query->get() : $query->take(50)->get();
        $creditosMeta = $this->loadCreditosMeta($registros);

        $creditosRegulares = $this->estadoCredito === 'adicionales'
            ? collect()
            : $registros->where('es_adicional', 0)->values();

        $creditosAdicionales = $registros->where('es_adicional', 1)->values();
        
        // Calcular totales
        $totalesRegulares = [
            'credito' => $creditosRegulares->sum('valor_credito'),
            'abonos' => $creditosRegulares->sum('total_abonos'),
            'saldo' => $creditosRegulares->sum('saldo_actual'),
            'cuota' => $creditosRegulares->sum('valor_cuota')
        ];
        
        $totalesAdicionales = [
            'credito' => $creditosAdicionales->sum('valor_credito'),
            'abonos' => $creditosAdicionales->sum('total_abonos'),
            'saldo' => $creditosAdicionales->sum('saldo_actual'),
            'cuota' => $creditosAdicionales->sum('cuota_real')
        ];
        
        // Ajustar Total General según la selección
        if ($this->estadoCredito === 'adicionales') {
            $totalGeneral = [
                'credito' => $totalesAdicionales['credito'],
                'abonos' => $totalesAdicionales['abonos'],
                'saldo' => $totalesAdicionales['saldo'],
                'cuota' => $totalesAdicionales['cuota']
            ];
        } else {
            $totalGeneral = [
                'credito' => $totalesRegulares['credito'] + $totalesAdicionales['credito'],
                'abonos' => $totalesRegulares['abonos'] + $totalesAdicionales['abonos'],
                'saldo' => $totalesRegulares['saldo'] + $totalesAdicionales['saldo'],
                'cuota' => $totalesRegulares['cuota'] + $totalesAdicionales['cuota']
            ];
        }
        
        return view('filament.resources.planilla-recaudador-resource.footer', [
            'creditosRegulares' => $creditosRegulares,
            'creditosAdicionales' => $creditosAdicionales,
            'totalesRegulares' => $totalesRegulares,
            'totalesAdicionales' => $totalesAdicionales,
            'totalGeneral' => $totalGeneral,
            'estadoCredito' => $this->estadoCredito,
            'creditosMeta' => $creditosMeta,
            'todosRegistros' => $this->todosRegistros,
            'renovacionEnabled' => $this->isRenovacionEnabled(),
            'canUpdateCreditos' => auth()->user()?->can('Actualizar Creditos') ?? false,
            'canDeleteCreditos' => auth()->user()?->can('Eliminar Creditos') ?? false,
        ]);
    }

    protected function getTableQuery(): Builder
    {
        return $this->buildPlanillaQuery($this->estadoCredito === 'adicionales');
    }

    protected function buildPlanillaQuery(bool $onlyAdicionales = false): Builder
    {
        $query = parent::getTableQuery()
            ->with('cliente')
            ->when($this->estadoCredito === 'activos', function (Builder $query) {
                return $query->where('saldo_actual', '>', 0);
            })
            ->when($this->estadoCredito === 'cancelados', function (Builder $query) {
                return $query->where('saldo_actual', '<=', 0);
            })
            ->when($this->estadoCredito === 'vencidos', function (Builder $query) {
                return $query->whereDate('fecha_vencimiento', '<', Carbon::today())
                             ->where('saldo_actual', '>', 0);
            })
            ->when($this->estadoCredito === 'adicionales', function (Builder $query) {
                return $query->where('es_adicional', 1);
            })
            ->when($this->rutaId, function (Builder $query) {
                return $query->where('id_ruta', $this->rutaId);
            })
            ->when($this->fechaVencimientoDesde && $this->fechaVencimientoHasta, function (Builder $query) {
                return $query->whereDate('fecha_vencimiento', '>=', $this->fechaVencimientoDesde)
                             ->whereDate('fecha_vencimiento', '<=', $this->fechaVencimientoHasta);
            })
            ->when($this->fechaVencimientoDesde && !$this->fechaVencimientoHasta, function (Builder $query) {
                return $query->whereDate('fecha_vencimiento', '>=', $this->fechaVencimientoDesde);
            })
            ->when(!$this->fechaVencimientoDesde && $this->fechaVencimientoHasta, function (Builder $query) {
                return $query->whereDate('fecha_vencimiento', '<=', $this->fechaVencimientoHasta);
            })
            ->when($this->diasVencidos, function (Builder $query) {
                return $this->applyDiasVencidosFilter($query);
            });

        if ($onlyAdicionales && $this->estadoCredito !== 'adicionales') {
            $query->where('es_adicional', 1);
        }

        return $this->applyPlanillaOrdering($query);
    }

    protected function applyPlanillaOrdering(Builder $query): Builder
    {
        switch ($this->ordenarPor) {
            case 'ruta':
                $query->orderBy('ruta')->orderBy('cliente_completo');
                break;
            case 'fecha':
                $query->orderBy('fecha_proximo_pago', 'desc');
                break;
            case 'nombre':
                $query->orderBy('cliente_completo');
                break;
        }

        return $query;
    }

    protected function applyDiasVencidosFilter(Builder $query): Builder
    {
        // Personalizado: el número ingresado es la cantidad exacta de días vencidos
        if ($this->diasVencidos === 'personalizado') {
            $dias = (int) $this->diasVencidosCustom;

            return $dias > 0 ? $query->where('dias_atraso', '=', $dias) : $query;
        }

        return match ($this->diasVencidos) {
            '1' => $query->whereBetween('dias_atraso', [1, 9]),
            '10' => $query->whereBetween('dias_atraso', [10, 14]),
            '15' => $query->whereBetween('dias_atraso', [15, 19]),
            '20' => $query->whereBetween('dias_atraso', [20, 29]),
            '30' => $query->where('dias_atraso', '=', 30),
            'mas_30' => $query->where('dias_atraso', '>=', 31),
            default => $query,
        };
    }

    protected function loadCreditosMeta(Collection $registros): Collection
    {
        $creditoIds = $registros
            ->pluck('id_credito')
            ->filter()
            ->unique()
            ->values();

        if ($creditoIds->isEmpty()) {
            return collect();
        }

        $creditosMeta = Creditos::query()
            ->select(['id_credito', 'id_cliente', 'saldo_actual', 'por_renovar'])
            ->withCount('abonos')
            ->whereIn('id_credito', $creditoIds)
            ->get()
            ->keyBy('id_credito');

        $clienteIds = $creditosMeta
            ->pluck('id_cliente')
            ->filter()
            ->unique()
            ->values();

        $creditosActivosPorCliente = Creditos::query()
            ->selectRaw('id_cliente, COUNT(*) as total')
            ->whereIn('id_cliente', $clienteIds)
            ->where('saldo_actual', '>', 0)
            ->groupBy('id_cliente')
            ->pluck('total', 'id_cliente');

        return $creditosMeta->map(function (Creditos $credito) use ($creditosActivosPorCliente) {
            $activosDelCliente = (int) ($creditosActivosPorCliente[$credito->id_cliente] ?? 0);
            $credito->setAttribute(
                'tiene_otro_credito_activo',
                $credito->saldo_actual > 0 ? $activosDelCliente > 1 : $activosDelCliente > 0
            );

            return $credito;
        });
    }

    protected function isRenovacionEnabled(): bool
    {
        try {
            $settings = app(GeneralSettings::class);

            return $settings->enable_renovacion_filter ?? false;
        } catch (\Throwable $exception) {
            return false;
        }
    }

    // Ocultar la tabla principal de Filament
    protected function shouldPersistTableFiltersInSession(): bool
    {
        return false;
    }

    public function getTableRecords(): \Illuminate\Contracts\Pagination\Paginator
    {
        // Retornar una colección vacía para ocultar la tabla principal
        return new \Illuminate\Pagination\LengthAwarePaginator(
            collect([]),
            0,
            50,
            1
        );
    }

    protected function getDefaultTableRecordsPerPage(): int
    {
        return 50;
    }

    protected function getTableHeading(): ?string
    {
        return null; // Ocultar el encabezado de la tabla principal
    }

    protected function getTableEmptyStateHeading(): ?string
    {
        return null; // Ocultar mensaje de estado vacío
    }

    protected function getTableEmptyStateDescription(): ?string
    {
        return null; // Ocultar descripción de estado vacío
    }

    protected function getTableEmptyStateIcon(): ?string
    {
        return null; // Ocultar icono de estado vacío
    }

    protected function getTableEmptyStateActions(): array
    {
        return []; // Ocultar acciones de estado vacío
    }

    public function getTableContentGrid(): ?array
    {
        return null; // Ocultar grid de contenido
    }

    protected function getTableFilters(): array
    {
        return []; // Ocultar filtros de tabla
    }

    protected function getTableActions(): array
    {
        return []; // Ocultar acciones de tabla
    }

    protected function getTableBulkActions(): array
    {
        return []; // Ocultar acciones en lote
    }

    protected function getEmptyTableQuery(): \Illuminate\Database\Eloquent\Builder
    {
        // Retornar una consulta vacía para ocultar completamente la tabla
        return parent::getTableQuery()->whereRaw('1 = 0');
    }

    public function validarFiltros()
    {
        $this->filtrosValidos = true;
        // Puedes agregar validaciones adicionales aquí si es necesario
    }

    public function limpiarFiltroFechasVencimiento(): void
    {
        $hoy = Carbon::today()->toDateString();
        $this->fechaVencimientoDesde = $hoy;
        $this->fechaVencimientoHasta = $hoy;
        $this->fechaPeriodo = 'hoy';
    }

    public function mostrarTodosRegistros(): void
    {
        $this->todosRegistros = !$this->todosRegistros;
    }

    public function editarCreditoDesdePlanilla(int $creditoId)
    {
        $credito = Creditos::find($creditoId);

        if (!$credito) {
            Notification::make()
                ->title('Crédito no encontrado')
                ->danger()
                ->send();
            return;
        }

        if (!auth()->user()->can('update', $credito)) {
            Notification::make()
                ->title('No autorizado')
                ->body('No tienes permiso para editar este crédito.')
                ->warning()
                ->send();
            return;
        }

        if ($credito->saldo_actual <= 0 && $this->clienteTieneOtroCreditoActivo($credito)) {
            Notification::make()
                ->title('Edicion bloqueada')
                ->body('No se puede editar este credito cancelado porque el cliente ya tiene otro credito activo.')
                ->warning()
                ->send();
            return;
        }

        session([
            'return_to_planilla_recaudador' => true,
        ]);

        return redirect()->to(CreditosResource::getUrl('edit', ['record' => $credito->id_credito]));
    }

    public function eliminarCreditoDesdePlanilla(int $creditoId): void
    {
        $credito = Creditos::find($creditoId);

        if (!$credito) {
            Notification::make()
                ->title('Crédito no encontrado')
                ->danger()
                ->send();
            return;
        }

        if (!auth()->user()->can('delete', $credito)) {
            Notification::make()
                ->title('No autorizado')
                ->body('No tienes permiso para eliminar este crédito o el crédito ya tiene abonos asociados.')
                ->warning()
                ->send();
            return;
        }

        DB::transaction(function () use ($credito) {
            if ($credito->yapeCliente) {
                $credito->yapeCliente->forceDelete();
            }

            $clienteNombre = $credito->cliente?->nombre . ' ' . $credito->cliente?->apellido;
            $rutaNombre = $credito->cliente?->ruta?->nombre ?? 'Ruta desconocida';

            LogActividad::registrar(
                'Créditos',
                "Eliminó el crédito de {$clienteNombre} desde Planilla Recaudador de la ruta {$rutaNombre}",
                [
                    'credito_id' => $credito->id_credito,
                    'cliente_id' => $credito->id_cliente,
                    'datos_eliminados' => $credito->toArray(),
                ]
            );

            $record = $credito->replicate();
            $record->id_credito = $credito->id_credito;
            $record->id_ruta = $credito->id_ruta;

            $credito->delete();

            try {
                $idRuta = $record->id_ruta;
                if (!$idRuta && $credito->cliente) {
                    $idRuta = $credito->cliente->id_ruta;
                }

                if ($idRuta) {
                    event(new CreditoDeleted($idRuta, $record->toArray()));
                }
            } catch (\Throwable $e) {
                // Silenciar errores del evento en esta vista
            }
        });

        Notification::make()
            ->title('Crédito eliminado')
            ->body('El crédito fue eliminado correctamente desde Planilla Recaudador.')
            ->success()
            ->send();
    }


   public function exportToPDF()
{
    try {
        $registros = $this->buildPlanillaQuery($this->estadoCredito === 'adicionales')->get();

        $creditosRegulares = $this->estadoCredito === 'adicionales'
            ? collect()
            : $registros->where('es_adicional', 0)->values();

        $creditosAdicionales = $registros->where('es_adicional', 1)->values();

        if ($creditosRegulares->isEmpty() && $creditosAdicionales->isEmpty()) {
            $this->notify('warning', 'No hay datos para exportar');
            return;
        }

        $rutaNombre = Ruta::find($this->rutaId)->nombre ?? 'Todas las rutas';

        Log::info('Generando PDF para la ruta: ' . $rutaNombre, [
            'creditos_regulares' => $creditosRegulares->count(),
            'creditos_adicionales' => $creditosAdicionales->count(),
            'filtros' => [
                'ruta' => $this->rutaId,
                'orden' => $this->ordenarPor,
                'estado' => $this->estadoCredito
            ]
        ]);

        // Calcular totales generales respetando selección
        if ($this->estadoCredito === 'adicionales') {
            $totalGeneral = [
                'credito' => $creditosAdicionales->sum('valor_credito'),
                'abonos' => $creditosAdicionales->sum('total_abonos'),
                'saldo' => $creditosAdicionales->sum('saldo_actual'),
                'cuota' => $creditosAdicionales->sum('cuota_real')
            ];
        } else {
            $totalGeneral = [
                'credito' => $creditosRegulares->sum('valor_credito') + $creditosAdicionales->sum('valor_credito'),
                'abonos' => $creditosRegulares->sum('total_abonos') + $creditosAdicionales->sum('total_abonos'),
                'saldo' => $creditosRegulares->sum('saldo_actual') + $creditosAdicionales->sum('saldo_actual'),
                'cuota' => $creditosRegulares->sum('valor_cuota') + $creditosAdicionales->sum('cuota_real')
            ];
        }

        $pdf = Pdf::loadView('filament.resources.pdf.planilla-recaudador', [
            'creditosRegulares' => $creditosRegulares,
            'creditosAdicionales' => $creditosAdicionales,
            'totalGeneral' => $totalGeneral,
            'rutaNombre' => $rutaNombre,
            'fecha' => now()->format('d/m/Y'),
            'orden' => $this->ordenarPor,
            'estadoCredito' => $this->estadoCredito
        ]);

        return response()->streamDownload(
            fn () => print($pdf->stream()),
            'planilla-recaudador-'.now()->format('Y-m-d').'.pdf'
        );

    } catch (\Exception $e) {
            Log::error('Error al generar PDF: ' . $e->getMessage());
            $this->notify('danger', 'Error al generar el PDF: ' . $e->getMessage());
        }
    }

    public static function handleRenovacionAction()
    {
        $request = request();
        
        if ($request->isMethod('POST') && $request->has('action') && $request->has('credito_id')) {
            $action = $request->input('action');
            $creditoId = $request->input('credito_id');
            
            $credito = \App\Models\Creditos::find($creditoId);
            
            if ($credito) {
                if ($action === 'habilitar_renovacion') {
                    $credito->por_renovar = true;
                    $credito->save();
                    
                    session()->flash('success', 'Crédito habilitado para renovación');
                } elseif ($action === 'deshabilitar_renovacion') {
                    $credito->por_renovar = false;
                    $credito->save();
                    
                    session()->flash('success', 'Crédito deshabilitado para renovación');
                }
            }
        }
        
        return redirect()->back();
    }

    protected function clienteTieneOtroCreditoActivo(Creditos $credito): bool
    {
        if (!$credito->id_cliente) {
            return false;
        }

        return Creditos::query()
            ->where('id_cliente', $credito->id_cliente)
            ->where('saldo_actual', '>', 0)
            ->where('id_credito', '!=', $credito->id_credito)
            ->exists();
    }

}
