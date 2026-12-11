<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class RutaResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_ruta' => $this->id_ruta,
            'nombre' => $this->nombre,
            'codigo' => $this->codigo,
            'nombre_completo' => $this->nombre_completo,
            'activa' => (bool) $this->activa,
            'cerrada' => $this->estaCerradaParaRegistrar(),
            'id_oficina' => $this->id_oficina,
        ];
    }
}
