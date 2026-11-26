<?php

namespace App\Filament\Resources\PagosAlquilerResource\Pages;

use App\Filament\Resources\PagosAlquilerResource;
use App\Models\Alquiler;
use App\Models\LogActividad;
use Carbon\Carbon;
use Filament\Pages\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditPagosAlquiler extends EditRecord
{
    protected static string $resource = PagosAlquilerResource::class;

    public ?string $returnUrl = null;

    /**
     * Determina si el impuesto aplica para un mes específico.
     * Usa los campos del alquiler (aplica_impuesto_formal e impuesto_aplica_desde).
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
     * Calcula el impuesto generado en un mes (sobre el precio mensual completo).
     */
    private function calcularImpuestoDelMes($alquiler, Carbon $fechaMes): float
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

    public function mount($record): void
    {
        parent::mount($record);
        $sessionReturnUrl = session()->get('pagos_alquiler_return_url');
        session()->forget('pagos_alquiler_return_url');

        $this->returnUrl = is_string($sessionReturnUrl) && $sessionReturnUrl !== ''
            ? $sessionReturnUrl
            : request()->query('returnUrl');
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['tipo_pago'] = $data['tipo_pago'] ?? ($this->record->tipo_pago ?? 'alquiler');
        if ($data['tipo_pago'] === 'garantia') {
            $fecha = Carbon::parse($data['fecha_pago'] ?? $this->record->fecha_pago ?? now());
            $data['mes_correspondiente'] = (int) $fecha->month;
            $data['ano_correspondiente'] = (int) $fecha->year;
        }
        if ($data['tipo_pago'] === 'impuesto') {
            $alquiler = Alquiler::find((int) ($data['id_alquiler'] ?? $this->record->id_alquiler ?? 0));
            $fechaMes = Carbon::createFromDate(
                (int) ($data['ano_correspondiente'] ?? $this->record->ano_correspondiente ?? now()->year),
                (int) ($data['mes_correspondiente'] ?? $this->record->mes_correspondiente ?? now()->month),
                1
            );

            $totalImpuesto = $this->calcularImpuestoDelMes($alquiler, $fechaMes);
            $pagadoImpuesto = $alquiler
                ? (float) \App\Models\PagoAlquiler::where('id_alquiler', $alquiler->id_alquiler)
                    ->where('tipo_pago', 'impuesto')
                    ->where('mes_correspondiente', $fechaMes->month)
                    ->where('ano_correspondiente', $fechaMes->year)
                    ->where('id_pago_alquiler', '!=', $this->record->id_pago_alquiler)
                    ->sum('monto_pagado')
                : 0;
            $deudaImpuesto = max($totalImpuesto - $pagadoImpuesto, 0);

            if (!$alquiler || $totalImpuesto <= 0) {
                throw ValidationException::withMessages([
                    'data.es_impuesto' => 'No hay impuesto pendiente para el período seleccionado.',
                ]);
            }

            if ($deudaImpuesto <= 0) {
                throw ValidationException::withMessages([
                    'data.es_impuesto' => 'El impuesto del período seleccionado ya fue cubierto.',
                ]);
            }
        }

        return $data;
    }

    protected function getActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->after(function () {
                    $this->record->loadMissing('ruta');
                    $rutaNombre = $this->record->ruta?->nombre_completo ?? $this->record->ruta?->nombre ?? ((string) ($this->record->id_ruta ?? '---'));
                    // Registrar la eliminación en el log
                    LogActividad::registrar(
                        'Pagos Alquiler',
                        'Eliminó el pago de alquiler por S/.' . number_format($this->record->monto_pagado, 2) . ' del departamento ' . $this->record->alquiler->departamento->numero_departamento . ' (Ruta: ' . $rutaNombre . ')',
                        [
                            'pago_id' => $this->record->id_pago_alquiler,
                            'alquiler_id' => $this->record->id_alquiler,
                            'ruta_id' => (int) ($this->record->id_ruta ?? 0),
                            'ruta_nombre' => $rutaNombre,
                            'departamento_numero' => $this->record->alquiler->departamento->numero_departamento,
                            'edificio_nombre' => $this->record->alquiler->departamento->edificio ? $this->record->alquiler->departamento->edificio->nombre : 'Sin Edificio',
                            'inquilino_nombre' => $this->record->alquiler->inquilino->nombre_completo ?? 'Sin inquilino',
                            'monto_pagado' => $this->record->monto_pagado,
                            'fecha_pago' => $this->record->fecha_pago->format('Y-m-d'),
                            'mes_correspondiente' => $this->record->mes_correspondiente,
                            'ano_correspondiente' => $this->record->ano_correspondiente,
                        ]
                    );
                }),
        ];
    }

    protected function afterSave(): void
    {
        $this->record->loadMissing('ruta');
        $rutaNombre = $this->record->ruta?->nombre_completo ?? $this->record->ruta?->nombre ?? ((string) ($this->record->id_ruta ?? '---'));
        // Registrar la edición en el log
        LogActividad::registrar(
            'Pagos Alquiler',
            'Editó el pago de alquiler por S/. ' . number_format($this->record->monto_pagado, 2) . ' del departamento ' . $this->record->alquiler->departamento->numero_departamento . ' (Ruta: ' . $rutaNombre . ')',
            [
                'pago_id' => $this->record->id_pago_alquiler,
                'alquiler_id' => $this->record->id_alquiler,
                'ruta_id' => (int) ($this->record->id_ruta ?? 0),
                'ruta_nombre' => $rutaNombre,
                'departamento_numero' => $this->record->alquiler->departamento->numero_departamento,
                'edificio_nombre' => $this->record->alquiler->departamento->edificio ? $this->record->alquiler->departamento->edificio->nombre : 'Sin Edificio',
                'inquilino_nombre' => $this->record->alquiler->inquilino->nombre_completo ?? 'Sin inquilino',
                'monto_pagado' => $this->record->monto_pagado,
                'fecha_pago' => $this->record->fecha_pago->format('Y-m-d'),
                'mes_correspondiente' => $this->record->mes_correspondiente,
                'ano_correspondiente' => $this->record->ano_correspondiente,
            ]
        );
    }
    protected function getRedirectUrl(): string
    {
        $returnUrl = $this->returnUrl;
        if (is_string($returnUrl) && $returnUrl !== '') {
            $returnPath = (string) parse_url($returnUrl, PHP_URL_PATH);
            if (str_contains($returnPath, '/livewire/message/')) {
                $returnUrl = null;
            }
        }

        if (is_string($returnUrl) && $returnUrl !== '') {
            if (str_starts_with($returnUrl, '/')) {
                return $returnUrl;
            }

            $returnHost = parse_url($returnUrl, PHP_URL_HOST);
            if (is_string($returnHost) && $returnHost !== '') {
                $allowedHosts = array_filter([
                    (string) parse_url((string) config('app.url'), PHP_URL_HOST),
                    (string) request()->getHost(),
                ]);

                if (in_array($returnHost, $allowedHosts, true)) {
                    return $returnUrl;
                }
            }
        }

        return $this->getResource()::getUrl('index');
    }
}
