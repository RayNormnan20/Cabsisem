<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class ConceptoAbonoResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_concepto_abono' => $this->id_concepto_abono,
            'id_abono' => (int) $this->id_abono,
            'tipo_concepto' => $this->tipo_concepto,
            'monto' => (float) $this->monto,
            'referencia' => $this->referencia,
            'foto_comprobante' => $this->foto_comprobante,
            'foto_comprobante_url' => $this->foto_comprobante ? asset('storage/' . ltrim($this->foto_comprobante, '/')) : null,
            'fecha_concepto' => optional($this->fecha_concepto)->toIso8601String(),
        ];
    }
}
