<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class ClienteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_cliente' => $this->id_cliente,
            'id_ruta' => $this->id_ruta,
            'id_tipo_documento' => $this->id_tipo_documento,
            'numero_documento' => $this->numero_documento,
            'nombre' => $this->nombre,
            'apellido' => $this->apellido,
            'nombre_completo' => $this->nombre_completo,
            'celular' => $this->celular,
            'telefono' => $this->telefono,
            'direccion' => $this->direccion,
            'direccion2' => $this->direccion2,
            'ciudad' => $this->ciudad,
            'nombre_negocio' => $this->nombre_negocio,
            'activo' => (bool) $this->activo,
            'foto1_url' => $this->foto1_url,
            'foto2_url' => $this->foto2_url,
        ];
    }
}
