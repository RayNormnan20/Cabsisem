<?php

namespace App\Filament\Resources\ResumenAlquilerResource\Pages;

use App\Filament\Resources\ResumenAlquilerResource;
use App\Http\Livewire\Traits\RouteValidation;
use App\Models\Alquiler;
use App\Models\PagoAlquiler;
use App\Models\Edificio;
use App\Models\Departamento;
use App\Models\LogActividad;
use Filament\Resources\Pages\ListRecords;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Grid;
use Illuminate\Database\Eloquent\Collection;
use Carbon\Carbon;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Pages\Actions;
use Filament\Notifications\Notification;

class ListResumenAlquiler extends ListRecords
{
    use RouteValidation;
    protected static string $resource = ResumenAlquilerResource::class;
    protected static string $view = 'filament.pages.list-resumen-alquiler';

    public $selectedEdificio = null;
    public $selectedDepartamento = null;
    public ?int $alquilerId = null;
    public ?string $alquilerFechaInicio = null;
    public ?string $alquilerFechaFin = null;
    public $pagosMensuales = [];
    public $detallesPagos = [];
    public $totalAbonos = 0;
    public $totalGenerado = 0; // Suma de los montos totales por mes
    public string $clienteResumen = '';
    public float $garantiaTotal = 0;
    public float $garantiaPagada = 0;
    public float $garantiaPendiente = 0;
    public bool $confirmandoEliminacionPago = false;
    public ?int $pagoAEliminarId = null;

    protected function getTitle(): string
    {
        return 'Resumen de Alquiler';
    }

    protected function getSubheading(): ?string
    {
        return 'Selecciona un edificio y departamento para ver el resumen detallado';
    }

    public function mount(): void
    {
        $this->validateAndCorrectSelectedRoute();
        parent::mount();

        $qCreateAlquilerId = request()->query('pa_create_alquiler_id');
        if (is_numeric($qCreateAlquilerId)) {
            session()->put('pa_create_selected_alquiler_id', (int) $qCreateAlquilerId);
        }

        $qEdificioId = request()->query('edificio_id');
        $qDepartamentoId = request()->query('departamento_id');
        if (is_numeric($qEdificioId) && is_numeric($qDepartamentoId)) {
            session()->put('resumen_alquiler_selected', [
                'edificio_id' => (int) $qEdificioId,
                'departamento_id' => (int) $qDepartamentoId,
            ]);

            $this->redirect(ResumenAlquilerResource::getUrl('index'));

            return;
        }

        $sessionSelected = session()->pull('resumen_alquiler_selected');
        if (is_array($sessionSelected)) {
            $edificioId = $sessionSelected['edificio_id'] ?? null;
            $departamentoId = $sessionSelected['departamento_id'] ?? null;
            if (is_numeric($edificioId) && is_numeric($departamentoId)) {
                $this->selectedEdificio = (int) $edificioId;
                $this->selectedDepartamento = (int) $departamentoId;
            }
        }
        $this->loadData();
    }

    public function updatedSelectedEdificio($value)
    {
        $this->selectedDepartamento = null;
        $this->loadData();
    }

    public function updatedSelectedDepartamento($value)
    {
        $this->loadData();
    }

    public function getEdificios()
    {
        $rutaId = Session::get('selected_ruta_id');
        return Edificio::query()
            ->when($rutaId, fn($q) => $q->where('id_ruta', $rutaId))
            ->orderBy('nombre')
            ->pluck('nombre', 'id_edificio')
            ->toArray();
    }

    public function getDepartamentos()
    {
        if (!$this->selectedEdificio) {
            return [];
        }
        $rutaId = Session::get('selected_ruta_id');
        return Departamento::query()
            ->where('id_edificio', $this->selectedEdificio)
            ->when($rutaId, fn($q) => $q->where('id_ruta', $rutaId))
            ->orderBy('numero_departamento')
            ->pluck('numero_departamento', 'id_departamento')
            ->toArray();
    }

    public function loadData()
    {
        if (!$this->selectedEdificio || !$this->selectedDepartamento) {
            $this->alquilerId = null;
            $this->alquilerFechaInicio = null;
            $this->alquilerFechaFin = null;
            $this->pagosMensuales = [];
            $this->detallesPagos = [];
            $this->totalAbonos = 0;
            $this->clienteResumen = '';
            $this->garantiaTotal = 0;
            $this->garantiaPagada = 0;
            $this->garantiaPendiente = 0;
            $this->confirmandoEliminacionPago = false;
            $this->pagoAEliminarId = null;
            return;
        }

        // Obtener el alquiler activo del departamento seleccionado
        $alquiler = Alquiler::where('id_departamento', $this->selectedDepartamento)
            ->where('estado_alquiler', 'activo')
            ->first();

        if (!$alquiler) {
            $this->alquilerId = null;
            $this->alquilerFechaInicio = null;
            $this->alquilerFechaFin = null;
            $this->pagosMensuales = [];
            $this->detallesPagos = [];
            $this->totalAbonos = 0;
            $this->clienteResumen = '';
            $this->garantiaTotal = 0;
            $this->garantiaPagada = 0;
            $this->garantiaPendiente = 0;
            $this->confirmandoEliminacionPago = false;
            $this->pagoAEliminarId = null;
            return;
        }

        $this->alquilerId = (int) $alquiler->id_alquiler;
        $this->alquilerFechaInicio = $alquiler->fecha_inicio ? Carbon::parse($alquiler->fecha_inicio)->format('d/m/Y') : null;
        $this->alquilerFechaFin = $alquiler->fecha_fin ? Carbon::parse($alquiler->fecha_fin)->format('d/m/Y') : null;

        $clienteNombre = 'N/A';
        if ($alquiler->inquilino) {
            $nombre = trim((string) ($alquiler->inquilino->nombre ?? ''));
            $apellido = trim((string) ($alquiler->inquilino->apellido ?? ''));
            $clienteNombre = trim($nombre . ' ' . $apellido);
            if ($clienteNombre === '') {
                $clienteNombre = $alquiler->inquilino->nombre_completo ?? 'N/A';
            }
        }
        $this->clienteResumen = $clienteNombre;

        $this->loadPagosMensuales($alquiler);
        $this->loadGarantia($alquiler);
        $this->loadDetallesPagos($alquiler);
    }

    public function confirmarEliminarPago(int $pagoId): void
    {
        $user = auth()->user();
        if (
            !$user
            || !$user->can('Eliminar Abono Resumen Alquileres')
        ) {
            return;
        }
        if (!$this->selectedDepartamento) {
            return;
        }

        $alquiler = Alquiler::where('id_departamento', (int) $this->selectedDepartamento)
            ->where('estado_alquiler', 'activo')
            ->first();
        if (!$alquiler) {
            return;
        }

        $pago = PagoAlquiler::find($pagoId);
        if (!$pago || (int) $pago->id_alquiler !== (int) $alquiler->id_alquiler) {
            return;
        }

        $this->pagoAEliminarId = (int) $pago->id_pago_alquiler;
        $this->confirmandoEliminacionPago = true;
    }

    public function cancelarEliminarPago(): void
    {
        $this->confirmandoEliminacionPago = false;
        $this->pagoAEliminarId = null;
    }

    public function eliminarPago(): void
    {
        $user = auth()->user();
        if (
            !$user
            || !$user->can('Eliminar Abono Resumen Alquileres')
        ) {
            return;
        }
        if (!$this->pagoAEliminarId) {
            return;
        }

        $pago = PagoAlquiler::find($this->pagoAEliminarId);
        if (!$pago) {
            $this->cancelarEliminarPago();
            return;
        }

        if (!$this->selectedDepartamento) {
            $this->cancelarEliminarPago();
            return;
        }

        $alquiler = Alquiler::where('id_departamento', (int) $this->selectedDepartamento)
            ->where('estado_alquiler', 'activo')
            ->first();
        if (!$alquiler || (int) $pago->id_alquiler !== (int) $alquiler->id_alquiler) {
            $this->cancelarEliminarPago();
            return;
        }

        $pago->delete();
        $this->cancelarEliminarPago();
        $this->loadData();

        Notification::make()
            ->title('Abono eliminado')
            ->success()
            ->send();
    }

    /**
     * Determina si el impuesto aplica para un mes específico.
     * Usa los campos del alquiler (aplica_impuesto_formal e impuesto_aplica_desde)
     * como fuente de verdad, sin que la configuración inicial lo anule.
     */
    private function impuestoAplicaParaMes($alquiler, Carbon $fechaMes): bool
    {
        if ((int) ($alquiler->tipo_alquiler ?? 0) !== 1) {
            return false;
        }

        if (!(bool) ($alquiler->aplica_impuesto_formal ?? false)) {
            return false;
        }

        $aplicaDesde = $alquiler->impuesto_aplica_desde
            ? Carbon::parse($alquiler->impuesto_aplica_desde)->startOfMonth()
            : null;

        if ($aplicaDesde && $fechaMes->copy()->startOfMonth()->lt($aplicaDesde)) {
            return false;
        }

        return true;
    }

    /**
     * Calcula el impuesto generado en un mes para el resumen.
     * El impuesto se calcula sobre el precio mensual COMPLETO (sin prorratear),
     * por ejemplo: alquiler 1000 con 5% = 50 de impuesto.
     * Usa el porcentaje de la configuración si es mayor a 0,
     * de lo contrario usa el porcentaje_impuesto_formal del alquiler.
     */
    private function calcularImpuestoParaResumen($alquiler, Carbon $fechaMes): float
    {
        if (!$this->impuestoAplicaParaMes($alquiler, $fechaMes)) {
            return 0.0;
        }

        $porcentaje = $alquiler->obtenerPorcentajeImpuestoParaMes($fechaMes);
        if ($porcentaje <= 0) {
            $porcentaje = (float) ($alquiler->porcentaje_impuesto_formal ?? 0);
        }
        if ($porcentaje <= 0) {
            return 0.0;
        }

        $precioMensualCompleto = $alquiler->obtenerPrecioMensualParaMes($fechaMes);

        return round(($precioMensualCompleto * $porcentaje) / 100, 2);
    }

    /**
     * Determina si el impuesto de un mes ya es exigible (cobrable),
     * es decir, si ya pasó el mes siguiente al mes evaluado.
     */
    private function calcularImpuestoExigibleParaResumen($alquiler, Carbon $fechaMes, Carbon $fechaActual): float
    {
        if (!$this->impuestoAplicaParaMes($alquiler, $fechaMes)) {
            return 0.0;
        }

        $fechaReferencia = $fechaActual->copy()->startOfMonth();
        $mesCobro = $fechaMes->copy()->startOfMonth()->addMonth();

        if (!$mesCobro->lte($fechaReferencia)) {
            return 0.0;
        }

        return $this->calcularImpuestoParaResumen($alquiler, $fechaMes);
    }

    /**
     * Busca la configuración vigente para un mes en una colección ya cargada
     * (sin consultar a la BD).
     */
    private function obtenerConfiguracionParaMesEnMemoria($configuraciones, Carbon $fechaMes)
    {
        $fechaBuscar = $fechaMes->copy()->startOfMonth();

        return $configuraciones
            ->filter(function ($configuracion) use ($fechaBuscar) {
                if (empty($configuracion->vigencia_desde)) {
                    return false;
                }

                return Carbon::parse($configuracion->vigencia_desde)
                    ->startOfMonth()
                    ->lte($fechaBuscar);
            })
            ->sortByDesc(fn ($configuracion) => Carbon::parse($configuracion->vigencia_desde)->getTimestamp())
            ->first();
    }

    /**
     * Calcula el precio mensual vigente para un mes usando la colección en memoria.
     */
    private function obtenerPrecioMensualParaMesEnMemoria($alquiler, $configuraciones, Carbon $fechaMes): float
    {
        $configuracion = $this->obtenerConfiguracionParaMesEnMemoria($configuraciones, $fechaMes);

        if ($configuracion) {
            return round((float) ($configuracion->precio_mensual ?? 0), 2);
        }

        return round((float) ($alquiler->precio_mensual ?? 0), 2);
    }

    /**
     * Calcula el porcentaje de impuesto vigente para un mes usando la colección en memoria.
     */
    private function obtenerPorcentajeImpuestoParaMesEnMemoria($alquiler, $configuraciones, Carbon $fechaMes): float
    {
        $configuracion = $this->obtenerConfiguracionParaMesEnMemoria($configuraciones, $fechaMes);

        if ($configuracion) {
            return round((float) ($configuracion->porcentaje_impuesto ?? 0), 2);
        }

        return round((float) ($alquiler->porcentaje_impuesto_formal ?? 0), 2);
    }

    /**
     * Calcula el total programado del mes (con prorrateo) usando datos en memoria.
     */
    private function calcularTotalProgramadoDelMesEnMemoria($alquiler, $configuraciones, Carbon $fechaMes, Carbon $fechaActual): float
    {
        $precioMensual = $this->obtenerPrecioMensualParaMesEnMemoria($alquiler, $configuraciones, $fechaMes);
        $fechaInicio = $alquiler->fecha_inicio ? Carbon::parse($alquiler->fecha_inicio) : null;

        if (!$fechaInicio || $precioMensual <= 0) {
            return 0.0;
        }

        $fechaReferencia = $fechaActual->copy();
        $fechaFin = $alquiler->fecha_fin ? Carbon::parse($alquiler->fecha_fin) : null;
        $mesEvaluado = $fechaMes->copy()->startOfMonth();
        $diasBase = 30;
        $totalDelMes = $precioMensual;

        if ($mesEvaluado->isSameMonth($fechaReferencia)) {
            // Mes actual: cobrar según los días transcurridos desde el inicio
            // del alquiler (o desde el inicio del mes si empezó antes).
            $diaInicioMes = $mesEvaluado->isSameMonth($fechaInicio)
                ? min(max((int) $fechaInicio->day, 1), $diasBase)
                : 1;
            $diaActual = min(max((int) $fechaReferencia->day, 1), $diasBase);
            $diasCobrar = max(1, $diaActual - $diaInicioMes + 1);
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        } elseif ($mesEvaluado->isSameMonth($fechaInicio)) {
            $diaInicio = min(max((int) $fechaInicio->day, 1), $diasBase);
            // Mes de inicio: si arranca el día 1 corresponde el mes completo (30 días);
            // si arranca otro día, se cobran los días restantes del mes (30 - día).
            $diasCobrar = $diaInicio === 1
                ? $diasBase
                : max(0, $diasBase - $diaInicio);
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        } elseif ($fechaFin && $mesEvaluado->isSameMonth($fechaFin)) {
            $diaFin = min(max((int) $fechaFin->day, 1), $diasBase);
            $diasCobrar = $diaFin;
            $totalDelMes = round(($precioMensual / $diasBase) * $diasCobrar, 2);
        }

        return round(min(max($totalDelMes, 0), $precioMensual), 2);
    }

    private function loadPagosMensuales($alquiler)
    {
        $fechaInicio = Carbon::parse($alquiler->fecha_inicio);
        $fechaActual = Carbon::now();
        $fechaFin = $alquiler->fecha_fin ? Carbon::parse($alquiler->fecha_fin) : null;
        $pagosMensuales = [];
        $totalAbonos = 0;
        $totalGenerado = 0;

        // Cargar TODAS las configuraciones del alquiler de una sola vez
        $configuraciones = $alquiler->configuraciones()
            ->orderBy('vigencia_desde')
            ->get();

        // Cargar TODOS los pagos del alquiler de una sola vez y agrupar por mes/año/tipo
        $todosLosPagos = PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)->get();
        $pagosAgrupados = [];
        foreach ($todosLosPagos as $pago) {
            $key = $pago->ano_correspondiente . '-' . str_pad((int) $pago->mes_correspondiente, 2, '0', STR_PAD_LEFT) . '-' . ($pago->tipo_pago ?? 'alquiler');
            if (!isset($pagosAgrupados[$key])) {
                $pagosAgrupados[$key] = 0.0;
            }
            $pagosAgrupados[$key] += (float) $pago->monto_pagado;
        }

        // Determinar la fecha límite (fecha fin del alquiler o fecha actual, lo que sea menor)
        $fechaLimite = $fechaFin && $fechaFin->lt($fechaActual) ? $fechaFin : $fechaActual;

        $fechaInicio = $fechaInicio->copy()->startOfMonth();
        $fechaMes = $fechaInicio->copy();

        while ($fechaMes->lte($fechaLimite->copy()->startOfMonth())) {
            $nombreMes = $fechaMes->locale('es')->isoFormat('MMMM YYYY');
            $keyMes = $fechaMes->year . '-' . str_pad((int) $fechaMes->month, 2, '0', STR_PAD_LEFT);

            // Obtener abonos de alquiler del mes desde los datos agrupados (sin consulta)
            $abonosDelMes = (float) ($pagosAgrupados[$keyMes . '-alquiler'] ?? 0);

            // Calcular total programado del mes en memoria
            $totalDelMes = $this->calcularTotalProgramadoDelMesEnMemoria($alquiler, $configuraciones, $fechaMes, $fechaActual);

            $estado = 'PENDIENTE';
            if ($abonosDelMes > 0) {
                if ($abonosDelMes >= $totalDelMes) {
                    $estado = 'CANCELADO';
                } else {
                    $estado = 'PAGO PARCIAL';
                }
                $totalAbonos += $abonosDelMes;
            } elseif ($fechaMes->lt(Carbon::now()->startOfMonth())) {
                $estado = 'DEUDA PENDIENTE';
            }

            $clienteNombre = 'Cliente';
            if ($alquiler && $alquiler->inquilino) {
                $nombre = trim((string)($alquiler->inquilino->nombre ?? ''));
                $apellido = trim((string)($alquiler->inquilino->apellido ?? ''));
                $clienteNombre = trim($nombre . ' ' . $apellido);
                if ($clienteNombre === '') {
                    $clienteNombre = $alquiler->inquilino->nombre_completo ?? 'Cliente';
                }
            }

            $totalGenerado += (float) $totalDelMes;

            // Obtener abonos de impuesto del mes desde los datos agrupados
            $abonosImpuestoDelMes = (float) ($pagosAgrupados[$keyMes . '-impuesto'] ?? 0);

            // Calcular impuesto en memoria
            $impuestoGeneradoDelMes = 0.0;
            $impuestoExigibleDelMes = 0.0;
            $estadoImpuesto = '';

            if ($this->impuestoAplicaParaMes($alquiler, $fechaMes)) {
                $porcentaje = $this->obtenerPorcentajeImpuestoParaMesEnMemoria($alquiler, $configuraciones, $fechaMes);
                if ($porcentaje <= 0) {
                    $porcentaje = (float) ($alquiler->porcentaje_impuesto_formal ?? 0);
                }
                if ($porcentaje > 0) {
                    $precioMensualCompleto = $this->obtenerPrecioMensualParaMesEnMemoria($alquiler, $configuraciones, $fechaMes);
                    $impuestoGeneradoDelMes = round(($precioMensualCompleto * $porcentaje) / 100, 2);

                    // Verificar si el impuesto es exigible (ya pasó el mes siguiente)
                    $fechaReferencia = $fechaActual->copy()->startOfMonth();
                    $mesCobro = $fechaMes->copy()->startOfMonth()->addMonth();
                    if ($mesCobro->lte($fechaReferencia)) {
                        $impuestoExigibleDelMes = $impuestoGeneradoDelMes;
                    }
                }
            }

            if ($impuestoGeneradoDelMes > 0) {
                $estadoImpuesto = 'PROGRAMADO';
                if ($impuestoExigibleDelMes > 0) {
                    $estadoImpuesto = 'PENDIENTE';
                    if ($abonosImpuestoDelMes > 0) {
                        $estadoImpuesto = $abonosImpuestoDelMes >= $impuestoGeneradoDelMes ? 'CANCELADO' : 'PAGO PARCIAL';
                        $totalAbonos += $abonosImpuestoDelMes;
                    } elseif ($fechaMes->copy()->addMonth()->lt(Carbon::now()->startOfMonth())) {
                        $estadoImpuesto = 'DEUDA PENDIENTE';
                    }
                }

                if ($impuestoExigibleDelMes > 0) {
                    $totalGenerado += (float) $impuestoGeneradoDelMes;
                }
            }

            $pagosMensuales[] = [
                'mes' => ucfirst($nombreMes),
                'alquiler_total' => $totalDelMes,
                'alquiler_pagado' => $abonosDelMes,
                'alquiler_estado' => $estado,
                'impuesto_total' => $impuestoGeneradoDelMes,
                'impuesto_pagado' => $abonosImpuestoDelMes,
                'impuesto_estado' => $estadoImpuesto,
                'impuesto_exigible' => $impuestoExigibleDelMes > 0,
                'fecha' => $fechaMes->copy(),
                'cliente' => $clienteNombre,
            ];

            $fechaMes->addMonth();
        }

        $this->pagosMensuales = $pagosMensuales;
        $this->totalAbonos = $totalAbonos;
        $this->totalGenerado = $totalGenerado;
    }

    private function loadGarantia($alquiler): void
    {
        $total = (float) ($alquiler->deposito_garantia ?? 0);
        $pagada = (float) PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
            ->where('tipo_pago', 'garantia')
            ->sum('monto_pagado');

        $this->garantiaTotal = round($total, 2);
        $this->garantiaPagada = round($pagada, 2);
        $this->garantiaPendiente = round(max($total - $pagada, 0), 2);
    }

    private function loadDetallesPagos($alquiler)
    {
        $this->detallesPagos = PagoAlquiler::where('pagos_alquiler.id_alquiler', $alquiler->id_alquiler)
            ->join('alquileres', 'pagos_alquiler.id_alquiler', '=', 'alquileres.id_alquiler')
            ->join('clientes_alquiler', 'alquileres.id_cliente_alquiler', '=', 'clientes_alquiler.id_cliente_alquiler')
            ->leftJoin('users', 'pagos_alquiler.id_usuario_registro', '=', 'users.id')
            ->select(
                'pagos_alquiler.*',
                DB::raw('CONCAT(clientes_alquiler.nombre, " ", clientes_alquiler.apellido) as cliente_nombre'),
                'users.name as cobrador_nombre',
                'alquileres.imagen_1_path',
                'alquileres.imagen_2_path',
                'alquileres.imagen_3_path'
            )
            ->orderBy('pagos_alquiler.fecha_pago', 'desc')
            ->get()
            ->toArray();
    }

    protected function getActions(): array
    {
        return [
            Actions\Action::make('exportarPDF')
                ->label('Exportar a PDF')
                ->icon('heroicon-o-document')
                ->color('danger')
                ->disabled(fn () => !$this->selectedEdificio || !$this->selectedDepartamento)
                ->action('exportToPDF'),
        ];
    }

    public function exportToPDF()
    {
        try {
            if (!$this->selectedEdificio || !$this->selectedDepartamento) {
                $this->notify('warning', 'Debe seleccionar un edificio y departamento primero');
                return;
            }

            // Obtener datos del edificio y departamento
            $edificio = Edificio::find($this->selectedEdificio);
            $departamento = Departamento::find($this->selectedDepartamento);

            if (!$edificio) {
                $this->notify('error', 'No se encontró el edificio seleccionado');
                return;
            }

            if (!$departamento) {
                $this->notify('error', 'No se encontró el departamento seleccionado');
                return;
            }

            // Obtener el alquiler activo
            $alquiler = Alquiler::where('id_departamento', $this->selectedDepartamento)
                ->where('estado_alquiler', 'activo')
                ->with(['inquilino', 'departamento.edificio'])
                ->first();

            if (!$alquiler) {
                $this->notify('warning', 'No se encontró un alquiler activo para este departamento');
                return;
            }

            $data = [
                'edificio' => $edificio,
                'departamento' => $departamento,
                'alquiler' => $alquiler,
                'pagosMensuales' => $this->pagosMensuales,
                'detallesPagos' => $this->detallesPagos,
                'totalAbonos' => $this->totalAbonos,
                'fechaGeneracion' => now()->format('d/m/Y H:i:s'),
            ];

            $pdf = Pdf::loadView('filament.exports.resumen-alquiler-pdf', $data)
                     ->setPaper('a4', 'portrait')
                     ->setOptions([
                         'defaultFont' => 'Arial',
                         'isHtml5ParserEnabled' => true,
                         'isRemoteEnabled' => true,
                         'chroot' => public_path(),
                         'enable_php' => true,
                     ]);

            $fileName = 'resumen-alquiler-' . $edificio->nombre . '-depto-' . $departamento->numero_departamento . '-' . now()->format('Y-m-d') . '.pdf';

            // Registrar log de actividad para la descarga del PDF
            LogActividad::registrar(
                'Historial',
                "Descargó PDF del historial de alquiler del edificio {$edificio->nombre} - Departamento {$departamento->numero_departamento}",
                [
                    'edificio_id' => $edificio->id_edificio,
                    'edificio_nombre' => $edificio->nombre,
                    'departamento_id' => $departamento->id_departamento,
                    'departamento_numero' => $departamento->numero_departamento,
                    'alquiler_id' => $alquiler->id_alquiler,
                    'inquilino_nombre' => $alquiler->inquilino->nombre_completo ?? 'Sin cliente',
                    'archivo_generado' => $fileName,
                    'total_abonos' => $this->totalAbonos,
                    'cantidad_pagos' => count($this->detallesPagos)
                ]
            );

            return response()->streamDownload(
                fn () => print($pdf->stream()),
                $fileName,
                ['Content-Type' => 'application/pdf']
            );

        } catch (\Exception $e) {
            $this->notify('danger', 'Error al generar el PDF: ' . $e->getMessage());
        }
    }
}
