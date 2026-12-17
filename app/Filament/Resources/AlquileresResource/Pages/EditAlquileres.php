<?php

namespace App\Filament\Resources\AlquileresResource\Pages;

use App\Filament\Resources\AlquileresResource;
use App\Models\EstadoDepartamento;
use App\Models\Departamento;
use App\Models\LogActividad;
use App\Models\PagoAlquiler;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Session;

class EditAlquileres extends EditRecord
{
    protected static string $resource = AlquileresResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->record->asegurarConfiguracionInicial();

        $ultimaConfiguracion = $this->record->configuraciones()
            ->orderByDesc('vigencia_desde')
            ->first();

        $data['precio_mensual'] = $ultimaConfiguracion?->precio_mensual ?? $data['precio_mensual'] ?? 0;
        $data['aplica_impuesto_formal'] = $this->record->aplica_impuesto_formal;
        $data['porcentaje_impuesto_formal'] = $this->record->porcentaje_impuesto_formal ?? 5;
        $data['impuesto_aplica_desde'] = $this->record->impuesto_aplica_desde
            ? Carbon::parse($this->record->impuesto_aplica_desde)->format('Y-m')
            : null;
        $data['vigencia_cambios_desde'] = now()->startOfMonth()->format('Y-m');

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $esFormal = (int) ($data['tipo_alquiler'] ?? 0) === 1;
        $aplicaImpuesto = $esFormal && (bool) ($data['aplica_impuesto_formal'] ?? false);

        $data['aplica_impuesto_formal'] = $aplicaImpuesto;
        $data['porcentaje_impuesto_formal'] = $aplicaImpuesto
            ? (float) ($data['porcentaje_impuesto_formal'] ?? 5)
            : 0;
        $data['impuesto_aplica_desde'] = $aplicaImpuesto && !empty($data['impuesto_aplica_desde'])
            ? Carbon::createFromFormat('Y-m', $data['impuesto_aplica_desde'])->startOfMonth()->toDateString()
            : null;

        return $data;
    }

    protected function resolveReturnUrl(): ?string
    {
        $value = request()->query('return_url');
        if (!is_string($value) || trim($value) === '') {
            $value = session()->pull('alquileres_return_url');
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (str_starts_with($value, '/')) {
            return url($value);
        }

        $parts = parse_url($value);
        if (!is_array($parts)) {
            return null;
        }

        $host = $parts['host'] ?? null;
        if (!$host || $host !== request()->getHost()) {
            return null;
        }

        $path = $parts['path'] ?? '/';
        $query = $parts['query'] ?? '';

        return url($path) . ($query ? ('?' . $query) : '');
    }

    protected function getActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->after(function () {
                    // Registrar la eliminación en el log
                    LogActividad::registrar(
                        'Alquileres',
                        'Eliminó el alquiler del departamento ' . $this->record->departamento->numero_departamento . ' del edificio ' . ($this->record->departamento->edificio ? $this->record->departamento->edificio->nombre : 'Sin Edificio'),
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
                }),
        ];
    }

    protected function afterSave(): void
    {
        $this->record->asegurarConfiguracionInicial();
        $this->actualizarConfiguracionVigente();

        // Si se estableció depósito de garantía y no hay pago registrado, crear uno automáticamente
        $this->sincronizarDepositoGarantia();

        // Si el estado del alquiler cambió a 'finalizado' y la fecha de inicio es hoy,
        // establecer la fecha de próximo pago un mes después de la fecha de inicio
        if ($this->record->estado_alquiler === 'finalizado') {
            $fechaInicio = \Carbon\Carbon::parse($this->record->fecha_inicio);
            $hoy = \Carbon\Carbon::today();

            if ($fechaInicio->isSameDay($hoy)) {
                $this->record->update([
                    'fecha_proximo_pago' => $fechaInicio->copy()->addMonth()
                ]);
            }

        }

        $this->sincronizarEstadoDepartamento();

        // Registrar la edición en el log
        LogActividad::registrar(
            'Alquileres',
            'Editó el alquiler del departamento ' . $this->record->departamento->numero_departamento . ' del edificio ' . ($this->record->departamento->edificio ? $this->record->departamento->edificio->nombre : 'Sin Edificio'),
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

    protected function sincronizarDepositoGarantia(): void
    {
        $deposito = (float) ($this->record->deposito_garantia ?? 0);
        if ($deposito <= 0) {
            return;
        }

        // Verificar si ya existe un pago de garantía
        $pagoGarantia = PagoAlquiler::where('id_alquiler', $this->record->id_alquiler)
            ->where('tipo_pago', 'garantia')
            ->first();

        // Si no existe, crear uno automáticamente por el monto del depósito
        if (!$pagoGarantia) {
            $fechaPago = Carbon::now();
            $departamento = $this->record->departamento ?? Departamento::find($this->record->id_departamento);
            $rutaId = $departamento?->id_ruta ?? Session::get('selected_ruta_id');

            PagoAlquiler::create([
                'id_alquiler' => $this->record->id_alquiler,
                'id_ruta' => $rutaId,
                'fecha_pago' => $fechaPago->toDateString(),
                'monto_pagado' => $deposito,
                'mes_correspondiente' => (int) $fechaPago->month,
                'ano_correspondiente' => (int) $fechaPago->year,
                'metodo_pago' => 'efectivo',
                'tipo_pago' => 'garantia',
                'id_usuario_registro' => auth()->id(),
            ]);

            Notification::make()
                ->title('Depósito de garantía registrado automáticamente')
                ->success()
                ->send();
        }
    }

    protected function actualizarConfiguracionVigente(): void
    {
        $soloMes = (bool) data_get($this->data, 'vigencia_solo_mes', false);

        $vigenciaRaw = data_get($this->data, 'vigencia_cambios_desde');
        $vigenciaDesde = $vigenciaRaw
            ? Carbon::createFromFormat('Y-m', $vigenciaRaw)->startOfMonth()
            : now()->startOfMonth();

        $nuevoPrecio = round((float) ($this->record->precio_mensual ?? 0), 2);
        $aplicaImpuesto = (int) ($this->record->tipo_alquiler ?? 0) === 1
            && (bool) ($this->record->aplica_impuesto_formal ?? false);
        $porcentajeImpuesto = round((float) ($this->record->porcentaje_impuesto_formal ?? 0), 2);

        // Modo "solo ese mes": aplicar el cambio únicamente al mes seleccionado
        if ($soloMes) {
            $mes = $vigenciaDesde->format('Y-m');
            $this->record->aplicarConfiguracionEnMeses(
                [$mes],
                $nuevoPrecio,
                $aplicaImpuesto,
                $porcentajeImpuesto
            );
            return;
        }

        // Modo por defecto: aplicar desde el mes en adelante
        $ultimaConfiguracion = $this->record->configuraciones()
            ->orderByDesc('vigencia_desde')
            ->first();

        if (
            $aplicaImpuesto
            && $ultimaConfiguracion
            && !(bool) ($ultimaConfiguracion->aplica_impuesto ?? false)
            && $this->record->impuesto_aplica_desde
        ) {
            $vigenciaDesde = Carbon::parse($this->record->impuesto_aplica_desde)->startOfMonth();
        }

        // Configuración que rige actualmente en el mes seleccionado y si existen
        // configuraciones posteriores que anularían el nuevo valor.
        $configuracionVigente = $this->record->configuraciones()
            ->whereDate('vigencia_desde', '<=', $vigenciaDesde->toDateString())
            ->orderByDesc('vigencia_desde')
            ->first();

        $tieneConfiguracionesPosteriores = $this->record->configuraciones()
            ->whereDate('vigencia_desde', '>', $vigenciaDesde->toDateString())
            ->exists();

        $hayCambioDeConfiguracion = !$configuracionVigente
            || $tieneConfiguracionesPosteriores
            || round((float) ($configuracionVigente->precio_mensual ?? 0), 2) !== $nuevoPrecio
            || (bool) ($configuracionVigente->aplica_impuesto ?? false) !== $aplicaImpuesto
            || round((float) ($configuracionVigente->porcentaje_impuesto ?? 0), 2) !== $porcentajeImpuesto;

        if (!$hayCambioDeConfiguracion) {
            return;
        }

        // Al aplicar "desde este mes en adelante" se eliminan las configuraciones
        // posteriores para que el nuevo valor rija realmente desde el mes
        // seleccionado y un cambio anterior no lo vuelva a anular.
        $this->record->configuraciones()
            ->whereDate('vigencia_desde', '>', $vigenciaDesde->toDateString())
            ->delete();

        $this->crearOActualizarConfiguracion($vigenciaDesde, $nuevoPrecio, $aplicaImpuesto, $porcentajeImpuesto);
    }

    private function crearOActualizarConfiguracion(Carbon $vigenciaDesde, float $precio, bool $aplicaImpuesto, float $porcentajeImpuesto): void
    {
        $configuracionObjetivo = $this->record->configuraciones()
            ->whereDate('vigencia_desde', $vigenciaDesde->toDateString())
            ->first();

        $payload = [
            'precio_mensual' => $precio,
            'aplica_impuesto' => $aplicaImpuesto,
            'porcentaje_impuesto' => $porcentajeImpuesto,
        ];

        if ($configuracionObjetivo) {
            $configuracionObjetivo->update($payload);
            return;
        }

        $this->record->configuraciones()->create([
            'vigencia_desde' => $vigenciaDesde->toDateString(),
            ...$payload,
        ]);
    }

    protected function sincronizarEstadoDepartamento(): void
    {
        $departamento = $this->record->departamento;

        if (!$departamento) {
            return;
        }

        $nombreEstado = match ($this->record->estado_alquiler) {
            'activo' => 'Ocupado',
            'finalizado' => 'Disponible',
            default => null,
        };

        if (!$nombreEstado) {
            return;
        }

        $estadoDepartamento = EstadoDepartamento::where('nombre', $nombreEstado)
            ->where('activo', true)
            ->first();

        if (!$estadoDepartamento) {
            return;
        }

        $departamento->id_estado_departamento = $estadoDepartamento->id_estado_departamento;
        $departamento->save();
    }

    protected function getRedirectUrl(): string
    {
        return $this->resolveReturnUrl() ?: $this->getResource()::getUrl('index');
    }
}
