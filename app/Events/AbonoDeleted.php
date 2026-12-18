<?php

namespace App\Events;

use App\Models\Abonos;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Se emite cuando se elimina un abono (desde el web o desde el aplicativo).
 *
 * Antes no existia ningun aviso de borrado: al eliminar un abono el canal de la
 * ruta no publicaba nada, asi que el aplicativo solo lo ocultaba si por casualidad
 * llegaba otra sincronizacion. Con este evento, el dispositivo recibe el aviso y
 * hace su pull incremental, en el que ese id ya no aparece en la lista de
 * vigentes y por eso se borra de la base local.
 */
class AbonoDeleted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public int $idAbono;

    public ?int $idRuta;

    public ?int $idCredito;

    public ?int $idCliente;

    public function __construct(Abonos $abono)
    {
        // Se copian los datos sueltos (no el modelo): al tratarse de un abono
        // ya eliminado, el modelo no se puede volver a consultar mas tarde.
        $this->idAbono = (int) $abono->id_abono;
        $this->idRuta = $abono->id_ruta !== null ? (int) $abono->id_ruta : null;
        $this->idCredito = $abono->id_credito !== null ? (int) $abono->id_credito : null;
        $this->idCliente = $abono->id_cliente !== null ? (int) $abono->id_cliente : null;
    }

    /**
     * @return \Illuminate\Broadcasting\Channel
     */
    public function broadcastOn()
    {
        return new Channel('ruta.' . $this->idRuta);
    }

    public function broadcastAs()
    {
        return 'abono.deleted';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith()
    {
        return [
            'abono' => [
                'id' => $this->idAbono,
                'id_credito' => $this->idCredito,
                'id_cliente' => $this->idCliente,
                'id_ruta' => $this->idRuta,
            ],
            'message' => 'Abono eliminado',
            'timestamp' => now()->toISOString(),
        ];
    }
}
