<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * "Yape del día" que ve la app movil: replica las columnas del listado del web
 * (Cliente, Nombre Yape, Cobrador, Prestamo, Por Yapear y Fecha de Registro).
 */
class YapeClienteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'id_cliente' => $this->id_cliente,
            'id_credito' => $this->id_credito,
            'cliente_nombre' => $this->whenLoaded('cliente', fn () => $this->cliente?->nombre_completo),
            'nombre' => $this->nombre,
            'cobrador' => $this->whenLoaded('user', fn () => $this->user?->name),
            'valor' => (float) ($this->valor ?? 0),
            'monto' => (float) ($this->monto ?? 0),
            'entregar' => (float) ($this->entregar ?? 0),
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
