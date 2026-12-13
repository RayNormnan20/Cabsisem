<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class AbonoResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_abono' => $this->id_abono,
            'client_uuid' => $this->client_uuid,
            'id_credito' => (int) $this->id_credito,
            'id_cliente' => (int) $this->id_cliente,
            'id_ruta' => (int) $this->id_ruta,
            'id_usuario' => (int) $this->id_usuario,
            // Nombre del usuario que registro el abono (igual que el web:
            // record.usuario.name). Lo usa el listado de abonos de la app.
            'usuario_nombre' => $this->whenLoaded('usuario', fn () => $this->usuario?->name),
            'id_concepto' => (int) $this->id_concepto,
            'id_yape_cliente' => $this->id_yape_cliente,
            'fecha_pago' => optional($this->fecha_pago)->toIso8601String(),
            'segunda_fecha' => optional($this->segunda_fecha)->format('Y-m-d'),
            'monto_abono' => (float) $this->monto_abono,
            'saldo_anterior' => (float) $this->saldo_anterior,
            'saldo_posterior' => (float) $this->saldo_posterior,
            'observaciones' => $this->observaciones,
            'es_devolucion' => (bool) $this->es_devolucion,
            'coordenadas_gps' => $this->coordenadas_gps,
            'conceptos' => ConceptoAbonoResource::collection($this->whenLoaded('conceptosabonos')),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'created_at' => optional($this->created_at)->toIso8601String(),
        ];
    }
}
