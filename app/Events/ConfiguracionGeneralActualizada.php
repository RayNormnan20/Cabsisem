<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Avisa al aplicativo movil (por Pusher) que la configuracion general cambio,
 * para que aplique los ajustes al instante en vez de esperar al refresco
 * periodico. Se emite en el canal publico `configuracion`, al que el telefono
 * esta suscrito siempre (no depende de la ruta).
 */
class ConfiguracionGeneralActualizada implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public bool $preguntarComprobanteEfectivo
    ) {
    }

    public function broadcastOn()
    {
        return new Channel('configuracion');
    }

    public function broadcastAs()
    {
        return 'configuracion.actualizada';
    }

    public function broadcastWith()
    {
        return [
            'abono_flags' => [
                'preguntar_comprobante_efectivo' => $this->preguntarComprobanteEfectivo,
            ],
            'timestamp' => now()->toISOString(),
        ];
    }
}
