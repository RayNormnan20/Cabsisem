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

    private function loadPagosMensuales($alquiler)
    {
        $fechaInicio = Carbon::parse($alquiler->fecha_inicio);
        $realFechaInicio = Carbon::parse($alquiler->fecha_inicio);
        $fechaActual = Carbon::now();
        $fechaFin = $alquiler->fecha_fin ? Carbon::parse($alquiler->fecha_fin) : null;
        $pagosMensuales = [];
        $totalAbonos = 0;
        $totalGenerado = 0;

        // Determinar la fecha límite (fecha fin del alquiler o fecha actual, lo que sea menor)
        $fechaLimite = $fechaFin && $fechaFin->lt($fechaActual) ? $fechaFin : $fechaActual;

        // Mostrar desde el inicio del alquiler (sin limitar a 12 meses)
        // Mantener inicio de mes para una visualización uniforme
        $fechaInicio = $fechaInicio->copy()->startOfMonth();

        // Generar meses desde el inicio del alquiler hasta la fecha límite
        $fechaMes = $fechaInicio->copy();

        while ($fechaMes->lte($fechaLimite->startOfMonth())) {
            $mes = $fechaMes->format('Y-m');
            $nombreMes = $fechaMes->locale('es')->isoFormat('MMMM YYYY');

            // Calcular la suma de abonos para este mes específico
            $abonosDelMes = PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
                ->where('mes_correspondiente', $fechaMes->month)
                ->where('ano_correspondiente', $fechaMes->year)
                ->where('tipo_pago', 'alquiler')
                ->sum('monto_pagado');

            $estado = 'PENDIENTE';
            // El estado debe compararse contra el total prorrateado del mes
            // para considerar primer/último mes y mes actual
            if ($abonosDelMes > 0) {
                // Determinar total prorrateado del mes antes de evaluar el estado
                $totalDelMesTmp = (float) $alquiler->precio_mensual;
                $diasBaseTmp = 30;
                $esPrimerMesTmp = $fechaMes->isSameMonth($realFechaInicio);
                $esUltimoMesTmp = $fechaFin && $fechaMes->isSameMonth($fechaFin);

                if ($esPrimerMesTmp) {
                    $diaInicioTmp = $realFechaInicio->day;
                    $diasCobrarTmp = max(0, $diasBaseTmp - ($diaInicioTmp - 1));
                    $totalDelMesTmp = round(($alquiler->precio_mensual / $diasBaseTmp) * $diasCobrarTmp, 2);
                } elseif ($esUltimoMesTmp) {
                    $diaFinTmp = $fechaFin->day;
                    $diasCobrarTmp = min($diaFinTmp, $diasBaseTmp);
                    $totalDelMesTmp = round(($alquiler->precio_mensual / $diasBaseTmp) * $diasCobrarTmp, 2);
                } elseif ($fechaMes->isSameMonth(Carbon::now())) {
                    $diasTranscurridosTmp = Carbon::now()->day;
                    $totalDelMesTmp = round(($alquiler->precio_mensual / $diasBaseTmp) * $diasTranscurridosTmp, 2);
                }
                $totalDelMesTmp = min($totalDelMesTmp, (float) $alquiler->precio_mensual);

                if ($abonosDelMes >= $totalDelMesTmp) {
                    $estado = 'CANCELADO';
                } else {
                    $estado = 'PAGO PARCIAL';
                }
                $totalAbonos += $abonosDelMes;
            } elseif ($fechaMes->lt(Carbon::now()->startOfMonth())) {
                $estado = 'DEUDA PENDIENTE';
            }

            $totalDelMes = (float) $alquiler->precio_mensual;
            $diasBase = 30;
            $esPrimerMes = $fechaMes->isSameMonth($realFechaInicio);
            $esUltimoMes = $fechaFin && $fechaMes->isSameMonth($fechaFin);

            if ($esPrimerMes) {
                $diaInicio = $realFechaInicio->day;
                $diasCobrar = max(0, $diasBase - ($diaInicio - 1));
                $totalDelMes = round(($alquiler->precio_mensual / $diasBase) * $diasCobrar, 2);
            } elseif ($esUltimoMes) {
                $diaFin = $fechaFin->day;
                $diasCobrar = min($diaFin, $diasBase);
                $totalDelMes = round(($alquiler->precio_mensual / $diasBase) * $diasCobrar, 2);
            } elseif ($fechaMes->isSameMonth(Carbon::now())) {
                $diasTranscurridos = Carbon::now()->day;
                $totalDelMes = round(($alquiler->precio_mensual / $diasBase) * $diasTranscurridos, 2);
            }
            // Asegurar que nunca supere el precio mensual
            $totalDelMes = min($totalDelMes, (float) $alquiler->precio_mensual);

            $clienteNombre = 'Cliente';
            if ($alquiler && $alquiler->inquilino) {
                $nombre = trim((string)($alquiler->inquilino->nombre ?? ''));
                $apellido = trim((string)($alquiler->inquilino->apellido ?? ''));
                $clienteNombre = trim($nombre . ' ' . $apellido);
                if ($clienteNombre === '') {
                    $clienteNombre = $alquiler->inquilino->nombre_completo ?? 'Cliente';
                }
            }
            $pagosMensuales[] = [
                'tipo' => 'Alquiler',
                'mes' => ucfirst($nombreMes),
                'total' => $totalDelMes,
                'pagado' => $abonosDelMes,
                'estado' => $estado,
                'fecha' => $fechaMes->copy(),
                'cliente' => $clienteNombre
            ];

            // Acumular el total programado por mes (prorrateado para el mes actual)
            $totalGenerado += (float) $totalDelMes;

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
