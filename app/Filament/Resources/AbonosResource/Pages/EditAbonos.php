<?php

namespace App\Filament\Resources\AbonosResource\Pages;

use App\Filament\Resources\AbonosResource;
use App\Filament\Resources\CreditosResource;
use App\Models\Creditos;
use Filament\Pages\Actions;
use App\Models\Abonos;
use App\Models\LogActividad;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditAbonos extends EditRecord
{
    protected static string $resource = AbonosResource::class;

    public ?string $metodo_pago = null;

    public function mount($record): void
    {
        parent::mount($record);
        
        // Si no hay referer o viene directamente del AbonosResource, limpiar sesión
        $referer = request()->header('referer');
        if (!$referer || !str_contains($referer, '/creditos/')) {
            session()->forget(['return_to_credito_view', 'credito_id_return']);
        }

        if ($this->record && !$this->puedeModificarAbono($this->record)) {
            Notification::make()
                ->title('No se puede editar este abono')
                ->body($this->getMensajeBloqueo($this->record))
                ->warning()
                ->duration(8000)
                ->send();

            $this->redirect($this->getResource()::getUrl('index', [
                'cliente_id' => $this->record->id_cliente,
            ]));
        }
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $credito = Creditos::find($data['id_credito'] ?? null);

        if ($credito) {
            // Para créditos adicionales, la cuota es el porcentaje_interes (cuota diaria)
            $cuotaAMostrar = $credito->es_adicional ? $credito->porcentaje_interes : $credito->valor_cuota;
            
            $data['fecha_credito'] = $credito->fecha_credito->format('d/m/Y');
            $data['fecha_vencimiento'] = $credito->fecha_vencimiento->format('d/m/Y');
            $data['valor_cuota'] = $cuotaAMostrar;
            
            // Establecer el checkbox activar_segundo_recorrido basado en el estado del crédito
            $data['activar_segundo_recorrido'] = $credito->segundo_recorrido ?? false;
        }

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        // Verificar si viene desde el historial de abonos usando la sesión
        if (session('return_to_credito_view') && session('credito_id_return')) {
            $creditoId = session('credito_id_return');
            
            // Limpiar la sesión
            session()->forget(['return_to_credito_view', 'credito_id_return']);
            
            return CreditosResource::getUrl('view', ['record' => $creditoId]);
        }
        
        // Si no viene del historial, regresar a la vista normal de abonos con filtro de cliente
        return $this->getResource()::getUrl('index', [
            'cliente_id' => $this->record->id_cliente
        ]);
    }

    protected function beforeSave(): void
    {
        if (!$this->record || $this->puedeModificarAbono($this->record)) {
            return;
        }

        Notification::make()
            ->title('No se puede editar este abono')
            ->body($this->getMensajeBloqueo($this->record))
            ->warning()
            ->duration(8000)
            ->send();

        $this->halt();
    }

    protected function afterSave(): void
    {
        $abono = $this->record; // abono actualizado
        $credito = Creditos::find($abono->id_credito);

        if ($credito) {
            $totalAbonado = Abonos::where('id_credito', $credito->id_credito)
                ->sum('monto_abono');

            if ($credito->es_adicional) {
                // Para créditos adicionales, el saldo actual ya incluye las cuotas diarias
                // Solo necesitamos recalcular basándonos en el valor original + cuotas diarias - abonos
                // Obtener el saldo base (valor_credito + cuotas diarias acumuladas hasta hoy)
                $diasTranscurridos = now()->diffInDays($credito->fecha_credito);
                $cuotasDiariasAcumuladas = $diasTranscurridos * $credito->porcentaje_interes;
                $credito->saldo_actual = $credito->valor_credito + $cuotasDiariasAcumuladas - $totalAbonado;
            } else {
                // Para créditos normales, calcular como siempre
                $credito->saldo_actual = $credito->monto_total - $totalAbonado;
            }
            
            $credito->save();

            // Actualizar el saldo_posterior del abono también
            $abono->saldo_posterior = $credito->saldo_actual;
            $abono->save();

            $clienteNombre = $abono->cliente?->nombre . ' ' . $abono->cliente?->apellido;
            $rutaNombre = $abono->ruta?->nombre ?? 'Ruta desconocida';

            LogActividad::registrar(
                'Abonos',
                "Actualizó un abono de la ruta {$rutaNombre} para el cliente {$clienteNombre} del día " . $abono->fecha_pago->format('d M Y') . " por S/" . number_format($abono->monto_abono, 2),
                [
                    'abono_id' => $abono->id_abono,
                    'cliente_id' => $abono->id_cliente,
                    'ruta_id' => $abono->id_ruta,
                    'fecha_pago' => $abono->fecha_pago->format('Y-m-d'),
                    'monto_abono' => $abono->monto_abono
                ]
            );
            
        }
    }

    private function puedeModificarAbono(Abonos $abono): bool
    {
        $credito = $abono->credito ?? Creditos::find($abono->id_credito);

        if (!$credito) {
            return false;
        }

        return !$credito->tieneOtroCreditoActivo();
    }

    private function getMensajeBloqueo(Abonos $abono): string
    {
        $credito = $abono->credito ?? Creditos::find($abono->id_credito);
        $otroCreditoActivo = $credito?->obtenerOtroCreditoActivo();

        if ($otroCreditoActivo) {
            return 'No se puede modificar este abono porque el cliente ya tiene otro credito activo (#' . $otroCreditoActivo->id_credito . ').';
        }

        return 'No se puede modificar este abono porque el credito asociado ya no esta activo.';
    }

    // Ocultar el botón de eliminar en la página de edición
    protected function getActions(): array
    {
        return [
            // Sin DeleteAction según solicitud. Se pueden agregar otras acciones si se necesitan.
        ];
    }
}
