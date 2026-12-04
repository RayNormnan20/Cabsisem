<?php

namespace App\Filament\Resources\AlquileresResource\Pages;

use App\Filament\Resources\AlquileresResource;
use App\Models\Departamento;
use App\Models\EstadoDepartamento;
use App\Models\LogActividad;
use App\Models\PagoAlquiler;
use Filament\Pages\Actions;
use Filament\Resources\Pages\CreateRecord;
use Filament\Notifications\Notification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Session;
use Illuminate\Database\Eloquent\Model;

class CreateAlquileres extends CreateRecord
{
    protected static string $resource = AlquileresResource::class;

    public ?int $currentRutaId = null;

    public function mount(): void
    {
        parent::mount();
        $this->currentRutaId = Session::get('selected_ruta_id');
        $prefillDepartamento = request()->get('prefillDepartamento');
        if ($prefillDepartamento) {
            $this->form->fill(['id_departamento' => (int) $prefillDepartamento]);
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Asignar el usuario creador automáticamente
        $data['id_usuario_creador'] = auth()->id();

        $fechaInicio = isset($data['fecha_inicio'])
            ? \Carbon\Carbon::parse($data['fecha_inicio'])
            : \Carbon\Carbon::now();

        $esFormal = (int) ($data['tipo_alquiler'] ?? 0) === 1;
        $aplicaImpuesto = $esFormal && (bool) ($data['aplica_impuesto_formal'] ?? true);
        $data['aplica_impuesto_formal'] = $aplicaImpuesto;
        $data['porcentaje_impuesto_formal'] = $aplicaImpuesto
            ? (float) ($data['porcentaje_impuesto_formal'] ?? 5)
            : 0;
        $data['impuesto_aplica_desde'] = $aplicaImpuesto
            ? (!empty($data['impuesto_aplica_desde'])
                ? \Carbon\Carbon::createFromFormat('Y-m', $data['impuesto_aplica_desde'])->startOfMonth()->toDateString()
                : $fechaInicio->copy()->startOfMonth()->toDateString())
            : null;

        // Establecer siempre la fecha de próximo pago: un mes después de la fecha de inicio.
        // Antes solo se asignaba si la fecha de inicio era hoy, lo que causaba el error
        // SQLSTATE 1364: Field 'fecha_proximo_pago' doesn't have a default value
        // cuando el usuario seleccionaba una fecha de inicio distinta a la de hoy.
        if (isset($data['fecha_inicio'])) {
            $data['fecha_proximo_pago'] = $fechaInicio->copy()->addMonth()->toDateString();
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        // Cambiar el estado del departamento a "Ocupado" cuando se crea un alquiler
        $estadoOcupado = EstadoDepartamento::where('nombre', 'Ocupado')
            ->where('activo', true)
            ->first();

        if ($estadoOcupado) {
            Departamento::where('id_departamento', $this->record->id_departamento)
                ->update(['id_estado_departamento' => $estadoOcupado->id_estado_departamento]);
        }

        $this->record->configuraciones()->create([
            'vigencia_desde' => $this->record->impuesto_aplica_desde
                ? \Carbon\Carbon::parse($this->record->impuesto_aplica_desde)->startOfMonth()->toDateString()
                : ($this->record->fecha_inicio
                    ? $this->record->fecha_inicio->copy()->startOfMonth()->toDateString()
                    : now()->startOfMonth()->toDateString()),
            'precio_mensual' => (float) ($this->record->precio_mensual ?? 0),
            'aplica_impuesto' => (bool) ($this->record->aplica_impuesto_formal ?? false),
            'porcentaje_impuesto' => (float) ($this->record->porcentaje_impuesto_formal ?? 0),
        ]);

        $state = is_array($this->data ?? null) ? $this->data : [];
        $registrarGarantia = (bool) ($state['registrar_abono_garantia'] ?? false);
        if ($registrarGarantia) {
            $user = auth()->user();
            if ($user && !$user->can('Crear Pagos Alquiler')) {
                Notification::make()
                    ->title('Sin permiso para registrar garantía')
                    ->warning()
                    ->send();
            } else {
                $montoGarantia = (float) ($state['garantia_monto_pagado'] ?? 0);
                if ($montoGarantia > 0) {
                    $fechaPago = Carbon::parse($state['fecha_inicio'] ?? now());
                    $departamento = $this->record->departamento ?? Departamento::find($this->record->id_departamento);
                    $rutaId = $departamento?->id_ruta ?? Session::get('selected_ruta_id');

                    PagoAlquiler::create([
                        'id_alquiler' => $this->record->id_alquiler,
                        'id_ruta' => $rutaId,
                        'fecha_pago' => $fechaPago->toDateString(),
                        'monto_pagado' => $montoGarantia,
                        'mes_correspondiente' => (int) $fechaPago->month,
                        'ano_correspondiente' => (int) $fechaPago->year,
                        'metodo_pago' => (string) ($state['garantia_metodo_pago'] ?? 'efectivo'),
                        'tipo_pago' => 'garantia',
                        'id_usuario_registro' => auth()->id(),
                    ]);
                }
            }
        }

        // Registrar la actividad en el log
        LogActividad::registrar(
            'Alquileres',
            'Registró un nuevo alquiler para el departamento ' . $this->record->departamento->numero_departamento . ' del edificio ' . ($this->record->departamento->edificio ? $this->record->departamento->edificio->nombre : 'Sin Edificio'),
            [
                'alquiler_id' => $this->record->id_alquiler,
                'departamento_id' => $this->record->id_departamento,
                'departamento_numero' => $this->record->departamento->numero_departamento,
                'edificio_nombre' => $this->record->departamento->edificio ? $this->record->departamento->edificio->nombre : 'Sin Edificio',
                'inquilino_id' => $this->record->id_cliente_alquiler,
                'inquilino_nombre' => $this->record->inquilino->nombre_completo ?? 'Sin inquilino',
                'precio_mensual' => $this->record->precio_mensual,
                'fecha_inicio' => $this->record->fecha_inicio->format('Y-m-d'),
                'estado_alquiler' => $this->record->estado_alquiler
            ]
        );
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Alquiler registrado exitosamente';
    }

    protected function getCreatedNotificationMessage(): ?string
    {
        return 'El alquiler ha sido registrado correctamente y el departamento ha sido marcado como ocupado.';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCancelFormAction(),
        ];
    }
}
