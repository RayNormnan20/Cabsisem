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
            // Configuracion del formulario de creditos (igual que el web):
            // si la ruta permite editar el interes y el % por defecto de la
            // oficina (primer valor de `porcentajes_credito`).
            'editar_interes_credito' => (bool) ($this->editar_interes_credito ?? false),
            'porcentaje_interes_default' => $this->porcentajeInteresDefault(),
        ];
    }

    /**
     * Primer porcentaje configurado en la oficina de la ruta
     * (`porcentajes_credito`, lista separada por comas). Null si no hay.
     */
    private function porcentajeInteresDefault(): ?float
    {
        $porcentajes = $this->oficina?->porcentajes_credito;

        if (! is_string($porcentajes) || trim($porcentajes) === '') {
            return null;
        }

        $partes = array_values(array_filter(
            array_map('trim', explode(',', $porcentajes)),
            fn ($p) => $p !== ''
        ));

        if (empty($partes)) {
            return null;
        }

        $primero = str_replace('%', '', (string) $partes[0]);

        if (! is_numeric($primero)) {
            return null;
        }

        $numero = (float) $primero;

        if ($numero < 0 || $numero > 100) {
            return null;
        }

        return $numero;
    }
}
