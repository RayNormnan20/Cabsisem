<?php

namespace App\Http\Livewire;

use App\Models\Permission;
use App\Models\Ruta;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Livewire\Component;

class RouteButton extends Component
{
    public $buttonText = 'Ruta';
    public ?int $selectedRutaId = null;
    public ?bool $rutaActiva = null;
    public bool $canToggleRuta = false;
    public bool $confirmToggleOpen = false;

    protected $listeners = [
        'optionSelectedInModal' => 'updateButtonText',
        'globalRouteChanged' => 'updateFromSession', // <-- escucha cambios globales
    ];

    public function mount() 
    {
        try {
            Permission::firstOrCreate(['name' => 'Cerrar Rutas']);
        } catch (\Throwable $e) {
        }

        $this->updateFromSession();
    }

    public function updateButtonText($newLabel)
    {
        $this->buttonText = $newLabel;
    }

    public function updateFromSession()
    {
        $this->buttonText = session('selected_ruta_name', 'Ruta');
        $this->selectedRutaId = session('selected_ruta_id') ? (int) session('selected_ruta_id') : null;
        $this->rutaActiva = null;
        $this->canToggleRuta = false;
        if ($this->selectedRutaId) {
            $ruta = Ruta::find($this->selectedRutaId);
            $this->rutaActiva = $ruta ? (bool) $ruta->activa : null;
            $user = Auth::user();
            $this->canToggleRuta = $ruta && $user
                ? $user->can('Cerrar Rutas')
                : false;
        }
    }

    public function render()
    {
        $this->updateFromSession();
        return view('livewire.route-button');
    }

    public function openToggleConfirm(): void
    {
        $rutaId = session('selected_ruta_id') ? (int) session('selected_ruta_id') : null;
        if (! $rutaId) {
            Notification::make()
                ->title('Selecciona una ruta')
                ->warning()
                ->send();
            return;
        }

        $ruta = Ruta::find($rutaId);
        $user = Auth::user();
        if (! $ruta || ! $user || ! $user->can('Cerrar Rutas')) {
            Notification::make()
                ->title('No tienes permiso para cerrar/abrir la ruta')
                ->danger()
                ->send();
            return;
        }

        $this->confirmToggleOpen = true;
    }

    public function closeToggleConfirm(): void
    {
        $this->confirmToggleOpen = false;
    }

    public function toggleRutaActiva(): void
    {
        $rutaId = session('selected_ruta_id') ? (int) session('selected_ruta_id') : null;
        if (! $rutaId) {
            Notification::make()
                ->title('Selecciona una ruta')
                ->warning()
                ->send();
            return;
        }

        $ruta = Ruta::find($rutaId);
        if (! $ruta) {
            Notification::make()
                ->title('Ruta no encontrada')
                ->danger()
                ->send();
            return;
        }

        $user = Auth::user();
        if (! $user || ! $user->can('Cerrar Rutas')) {
            Notification::make()
                ->title('No tienes permiso')
                ->danger()
                ->send();
            return;
        }

        $isOpening = ! (bool) $ruta->activa;
        $ruta->activa = $isOpening;

        if (! $isOpening) {
            // Si estamos cerrando manualmente, guardamos el timestamp
            $ruta->ultimo_cierre_manual_at = now();
        } else {
            // Si estamos abriendo manualmente, limpiamos el timestamp de cierre
            $ruta->ultimo_cierre_manual_at = null;
        }

        $ruta->save();

        $this->rutaActiva = (bool) $ruta->activa;
        $this->emit('globalRouteChanged', $ruta->id_ruta, $ruta->nombre_completo ?? $ruta->nombre);
        $this->confirmToggleOpen = false;

        Notification::make()
            ->title(($this->rutaActiva ? 'Ruta abierta: ' : 'Ruta cerrada: ') . ($ruta->nombre_completo ?? $ruta->nombre))
            ->success()
            ->send();
    }
}
