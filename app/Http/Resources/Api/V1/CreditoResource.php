<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class CreditoResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id_credito' => $this->id_credito,
            'id_cliente' => (int) $this->id_cliente,
            'id_ruta' => (int) $this->id_ruta,
            'valor_credito' => (float) $this->valor_credito,
            'porcentaje_interes' => (float) $this->porcentaje_interes,
            'saldo_actual' => (float) $this->saldo_actual,
            'descuento_aplicado' => (float) ($this->descuento_aplicado ?? 0),
            'valor_cuota' => (float) $this->valor_cuota,
            'numero_cuotas' => $this->numero_cuotas === null ? null : (int) $this->numero_cuotas,
            'forma_pago' => $this->forma_pago,
            // Nombre de la forma de pago (igual que el web: credito.tipoPago.nombre,
            // con "Diario" por defecto). Lo usa el listado de abonos de la app.
            'forma_pago_nombre' => $this->whenLoaded('tipoPago', fn () => $this->tipoPago?->nombre ?? 'Diario'),
            'fecha_credito' => optional($this->fecha_credito)->format('Y-m-d'),
            'fecha_vencimiento' => optional($this->fecha_vencimiento)->format('Y-m-d'),
            'fecha_proximo_pago' => optional($this->fecha_proximo_pago)->format('Y-m-d'),
            'segundo_recorrido' => (bool) $this->segundo_recorrido,
            'es_adicional' => (bool) $this->es_adicional,
            // Datos extra que el resumen movil del web muestra (Tipo/Usuario/Entrega).
            'dias_plazo' => $this->dias_plazo === null ? null : (int) $this->dias_plazo,
            'usuario_creador' => $this->whenLoaded('usuarioCreador', fn () => $this->usuarioCreador?->name),
            'entrega' => $this->whenLoaded('conceptosCredito', fn () => $this->conceptosCredito
                ->map(fn ($c) => "{$c->tipo_concepto}: S/ ".number_format((float) $c->monto, 2))
                ->join(' | ')),
            // Igual que el web: "Ver Comprobantes" solo se muestra si el credito
            // tiene al menos un concepto con foto de comprobante.
            'tiene_comprobantes' => $this->whenLoaded('conceptosCredito', fn () => $this->conceptosCredito
                ->contains(fn ($c) => ! empty($c->foto_comprobante))),
            'cliente' => new ClienteResource($this->whenLoaded('cliente')),
        ];
    }
}
