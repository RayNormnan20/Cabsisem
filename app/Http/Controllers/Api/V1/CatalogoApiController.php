<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Concepto;
use App\Models\TipoDocumento;
use App\Models\TipoPago;

class CatalogoApiController extends Controller
{
    /**
     * Tipos de concepto (metodo de pago) disponibles para los abonos.
     * Deben coincidir con las opciones del formulario web.
     *
     * @var array<int, string>
     */
    private const TIPOS_CONCEPTO_ABONO = [
        'Efectivo',
        'Yape',
        'Abono completar p.',
        'Abono sin firma Chis',
        'otros egresos',
        'otro ingresos',
        'Abono Sobrante COB',
        'Abono Faltante COB',
        'Efectivo CLi. No Regis.',
        'Entrega Caja COBRADOR',
        'Abono de Descuento',
        'ENTREGA E.',
        'Abono no Registrado',
    ];

    /**
     * Catalogos que la app descarga una vez para operar sin conexion
     * (selects de la pantalla de abonos).
     */
    public function index()
    {
        return response()->json([
            'status' => 'success',
            'data' => [
                'conceptos' => Concepto::query()
                    ->orderBy('nombre')
                    ->get(['id', 'nombre', 'tipo']),

                'formas_pago' => TipoPago::query()
                    ->orderBy('nombre')
                    ->get(['id_forma_pago', 'nombre', 'dias_frecuencia', 'activo']),

                'tipos_documento' => TipoDocumento::query()
                    ->orderBy('nombre')
                    ->get(['id_tipo_documento', 'nombre']),

                'tipos_concepto_abono' => self::TIPOS_CONCEPTO_ABONO,
            ],
            'generado_en' => now()->toIso8601String(),
        ]);
    }
}
