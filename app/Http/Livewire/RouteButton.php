<?php

namespace App\Http\Livewire;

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

    protected $listeners = [
        'optionSelectedInModal' => 'updateButtonText',
        'globalRouteChanged' => 'updateFromSession', // <-- escucha cambios globales
    ];

    public function mount() 
    {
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
        if ($this->selectedRutaId) {
            $ruta = Ruta::find($this->selectedRutaId);
            $this->rutaActiva = $ruta ? (bool) $ruta->activa : null;
        }
    }

    public function render()
    {
        $this->updateFromSession();
        return view('livewire.route-button');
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
        if (! $user || ! $user->can('update', $ruta)) {
            Notification::make()
                ->title('No tienes permiso')
                ->danger()
                ->send();
            return;
        }

        $ruta->activa = ! (bool) $ruta->activa;
        $ruta->save();

        $this->rutaActiva = (bool) $ruta->activa;
        $this->emit('globalRouteChanged', $ruta->id_ruta, $ruta->nombre_completo ?? $ruta->nombre);

        Notification::make()
            ->title(($this->rutaActiva ? 'Ruta abierta: ' : 'Ruta cerrada: ') . ($ruta->nombre_completo ?? $ruta->nombre))
            ->success()
            ->send();
    }
}
