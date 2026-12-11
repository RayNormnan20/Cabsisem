<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Abonos;
use App\Models\User;
use App\Services\AbonoService;
use Illuminate\Support\Facades\Storage;

/**
 * Logica compartida entre el CRUD directo de abonos y el endpoint de
 * sincronizacion por lotes (cola offline del dispositivo).
 */
trait ProcesaOperacionesAbono
{
    protected function ejecutarCrear(User $user, array $data, AbonoService $service): Abonos
    {
        $conceptos = $this->normalizarConceptos($data['conceptos'] ?? []);

        return $service->crear($user, $data, $conceptos);
    }

    protected function ejecutarActualizar(User $user, int $idAbono, array $data, AbonoService $service): Abonos
    {
        $abono = Abonos::findOrFail($idAbono);

        $conceptos = array_key_exists('conceptos', $data)
            ? $this->normalizarConceptos($data['conceptos'])
            : [];

        return $service->actualizar($user, $abono, $data, $conceptos);
    }

    protected function ejecutarEliminar(User $user, int $idAbono, AbonoService $service): void
    {
        $service->eliminar($user, Abonos::findOrFail($idAbono));
    }

    /**
     * Permite que el dispositivo envie la foto del comprobante en base64
     * (capturada sin conexion) y la guarde al sincronizar.
     */
    protected function normalizarConceptos(array $conceptos): array
    {
        return array_map(function (array $concepto) {
            if (! empty($concepto['foto_comprobante_base64'])) {
                $concepto['foto_comprobante'] = $this->guardarFotoBase64($concepto['foto_comprobante_base64']);
            }

            unset($concepto['foto_comprobante_base64']);

            return $concepto;
        }, $conceptos);
    }

    protected function guardarFotoBase64(string $base64): ?string
    {
        $extension = 'jpg';

        if (preg_match('/^data:image\/([a-zA-Z0-9]+);base64,/', $base64, $coincidencias)) {
            $extension = strtolower($coincidencias[1]) === 'jpeg' ? 'jpg' : strtolower($coincidencias[1]);
            $base64 = substr($base64, strlen($coincidencias[0]));
        }

        $binario = base64_decode($base64, true);

        if ($binario === false) {
            return null;
        }

        $ruta = 'comprobantes/abonos/' . uniqid('abono_', true) . '.' . $extension;

        Storage::disk('public')->put($ruta, $binario);

        return $ruta;
    }
}
