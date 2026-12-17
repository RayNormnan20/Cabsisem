<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class ComprobanteAbonoResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_comprobante_abono' => $this->id_comprobante_abono,
            'client_uuid' => $this->client_uuid,
            'id_abono' => $this->id_abono === null ? null : (int) $this->id_abono,
            'id_cliente' => $this->id_cliente === null ? null : (int) $this->id_cliente,
            'id_ruta' => $this->id_ruta === null ? null : (int) $this->id_ruta,
            'id_usuario' => $this->id_usuario === null ? null : (int) $this->id_usuario,
            'usuario_nombre' => $this->relationLoaded('usuario')
                ? optional($this->usuario)->name
                : null,
            'cliente_nombre' => $this->cliente_nombre,
            'monto' => (float) $this->monto,
            'fecha_abono' => optional($this->fecha_abono)->toIso8601String(),
            'formato' => $this->formato,
            'archivo' => $this->archivo,
            'archivo_url' => $this->archivo ? asset('storage/' . ltrim($this->archivo, '/')) : null,
            'enviado' => (bool) $this->enviado,
            'fecha_envio' => optional($this->fecha_envio)->toIso8601String(),
            'canal' => $this->canal,
            'observaciones' => $this->observaciones,
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
