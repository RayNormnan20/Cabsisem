<?php

namespace App\Filament\Resources\DepartamentosResource\Pages;

use App\Filament\Resources\DepartamentosResource;
use Filament\Resources\Pages\Page;
use App\Models\Departamento;
use App\Models\Alquiler;
use App\Models\PagoAlquiler;
use App\Models\EstadoDepartamento;
use Filament\Notifications\Notification;

class HistorialAlquileres extends Page
{
    protected static string $resource = DepartamentosResource::class;
    protected static string $view = 'filament.pages.historial-alquiler-depto';

    public ?Departamento $departamento = null;
    public $alquileres = [];
    public $pagosCliente = [];
    public ?int $alquilerSeleccionadoId = null;
    public bool $tieneActivo = false;
    public bool $confirmandoFinalizacion = false;
    public ?int $alquilerAConfirmarId = null;
    public bool $visualizandoFotos = false;
    public array $fotosPago = [];
    public bool $confirmandoEliminacionPago = false;
    public ?int $pagoAEliminarId = null;
    public string $returnUrl = '';
    public bool $puedeModificarPagos = false;

    public function mount($record): void
    {
        $this->departamento = Departamento::with('edificio')->findOrFail($record);
        $this->alquileres = Alquiler::where('id_departamento', $record)
            ->with('inquilino')
            ->orderBy('fecha_inicio', 'desc')
            ->get();
        $this->tieneActivo = Alquiler::where('id_departamento', $record)
            ->where('estado_alquiler', 'activo')
            ->exists();

        $sessionKey = 'historial_alquiler_selected_' . (int) $record;

        // Si viene con query alquilerId, guardarlo en sesión y limpiar URL (sin query)
        $alquilerId = request()->query('alquilerId');
        if ($alquilerId) {
            $alquilerPertenece = Alquiler::where('id_alquiler', (int) $alquilerId)
                ->where('id_departamento', (int) $record)
                ->exists();
            if ($alquilerPertenece) {
                session()->put($sessionKey, (int) $alquilerId);
            }

            $this->redirect(DepartamentosResource::getUrl('historial', [
                'record' => (int) $record,
            ]));

            return;
        }

        // Preseleccionar un alquiler si viene desde sesión
        if (session()->has($sessionKey)) {
            $alquilerIdSession = (int) session()->pull($sessionKey);
            if ($alquilerIdSession) {
                $this->verPagos($alquilerIdSession);
            }
        }

        $this->syncReturnUrl();
    }

    public function verPagos(int $alquilerId): void
    {
        $this->alquilerSeleccionadoId = $alquilerId;
        $alquiler = Alquiler::find($alquilerId);
        $this->puedeModificarPagos = $alquiler && $alquiler->estado_alquiler === 'activo';
        $this->pagosCliente = PagoAlquiler::where('id_alquiler', $alquilerId)
            ->with('usuarioRegistro')
            ->orderBy('fecha_pago', 'desc')
            ->get()
            ->toArray();

        $this->syncReturnUrl();
    }

    protected function syncReturnUrl(): void
    {
        if (!$this->departamento) {
            $this->returnUrl = '';
            return;
        }

        $this->returnUrl = DepartamentosResource::getUrl('historial', [
            'record' => $this->departamento->id_departamento,
        ]);
    }

    public function confirmarEliminarPago(int $pagoId): void
    {
        $user = auth()->user();
        if (
            !$user
            || !$user->can('Eliminar Abono Historial Alquiler Dep')
        ) {
            return;
        }
        if (!$this->puedeModificarPagos) {
            return;
        }

        $pago = PagoAlquiler::find($pagoId);
        if (!$pago) {
            return;
        }
        if ($this->alquilerSeleccionadoId && (int) $pago->id_alquiler !== (int) $this->alquilerSeleccionadoId) {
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
            || !$user->can('Eliminar Abono Historial Alquiler Dep')
        ) {
            return;
        }
        if (!$this->pagoAEliminarId) {
            return;
        }

        $pago = PagoAlquiler::find($this->pagoAEliminarId);
        if ($pago) {
            if (!$this->alquilerSeleccionadoId || (int) $pago->id_alquiler === (int) $this->alquilerSeleccionadoId) {
                $pago->delete();
            }
        }

        $this->confirmandoEliminacionPago = false;
        $this->pagoAEliminarId = null;

        if ($this->alquilerSeleccionadoId) {
            $this->verPagos($this->alquilerSeleccionadoId);
        }

        Notification::make()
            ->title('Abono eliminado')
            ->success()
            ->send();
    }

    public function abrirConfirmacion(int $alquilerId): void
    {
        $this->alquilerAConfirmarId = $alquilerId;
        $this->confirmandoFinalizacion = true;
    }

    public function cancelarConfirmacion(): void
    {
        $this->alquilerAConfirmarId = null;
        $this->confirmandoFinalizacion = false;
    }

    public function abrirFotosPago(int $pagoId): void
    {
        $pago = PagoAlquiler::findOrFail($pagoId);
        $urls = [];
        if ($pago->foto_1_path) { $urls[] = asset('storage/' . $pago->foto_1_path); }
        if ($pago->foto_2_path) { $urls[] = asset('storage/' . $pago->foto_2_path); }
        if ($pago->foto_3_path) { $urls[] = asset('storage/' . $pago->foto_3_path); }
        $this->fotosPago = $urls;
        $this->visualizandoFotos = !empty($urls);
    }

    public function cerrarFotosPago(): void
    {
        $this->visualizandoFotos = false;
        $this->fotosPago = [];
    }

    public function finalizarAlquiler(int $alquilerId): void
    {
        $this->confirmandoFinalizacion = false;
        $this->alquilerAConfirmarId = null;
        $alquiler = Alquiler::with('departamento')->findOrFail($alquilerId);
        $alquiler->estado_alquiler = 'finalizado';
        if (! $alquiler->fecha_fin) {
            $alquiler->fecha_fin = \Carbon\Carbon::today();
        }
        $alquiler->save();

        $fechaInicio = \Carbon\Carbon::parse($alquiler->fecha_inicio);
        $hoy = \Carbon\Carbon::today();
        if ($fechaInicio->isSameDay($hoy)) {
            $alquiler->update([
                'fecha_proximo_pago' => $fechaInicio->copy()->addMonth()
            ]);
        }

        $estadoDisponible = EstadoDepartamento::where('nombre', 'Disponible')
            ->where('activo', true)
            ->first();
        if ($estadoDisponible && $alquiler->departamento) {
            $departamento = $alquiler->departamento;
            $departamento->id_estado_departamento = $estadoDisponible->id_estado_departamento;
            $departamento->save();
        }

        $this->alquileres = Alquiler::where('id_departamento', $this->departamento->id_departamento)
            ->with('inquilino')
            ->orderBy('fecha_inicio', 'desc')
            ->get();
        $this->tieneActivo = Alquiler::where('id_departamento', $this->departamento->id_departamento)
            ->where('estado_alquiler', 'activo')
            ->exists();
    }

    protected function getTitle(): string
    {
        return 'Historial de Alquiler';
    }
}
