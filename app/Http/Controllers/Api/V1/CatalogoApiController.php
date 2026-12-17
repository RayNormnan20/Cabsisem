<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Concepto;
use App\Models\OrdenCobro;
use App\Models\TipoDocumento;
use App\Models\TipoPago;
use App\Models\YapeCliente;
use App\Settings\GeneralSettings;

class CatalogoApiController extends Controller
{
    /**
     * Tipos de concepto (metodo de pago) disponibles para los abonos.
     * Deben coincidir EXACTAMENTE con getMobileTipoConceptoOptions() del web.
     *
     * @var array<int, string>
     */
    private const TIPOS_CONCEPTO_ABONO = [
        'Yape',
        'Efectivo',
        'Abono completar p.',
        'Abono sin firma Chis',
        'Abono no Registrado',
        'Otros egresos',
        'Otros ingresos',
        'Abono sobrante cob',
        'Abono faltante cob',
        'Sueldo cobrador',
        'Efectivo CLi. No Regis.',
        'Entrega caja COBRADOR',
        'Abono de Descuento',
        'Entrega E.',
    ];

    /**
     * Formas de entrega del desglose del credito. Deben coincidir EXACTAMENTE
     * con las opciones del select "Forma de entrega" de CreditosResource.
     *
     * @var array<int, string>
     */
    private const TIPOS_CONCEPTO_ENTREGA = [
        'Efectivo',
        'Yape',
        'Caja',
        'Caja Dueño',
        'Saldo renovación',
        'Abono para completar préstamo',
    ];

    /**
     * Catalogos que la app descarga una vez para operar sin conexion
     * (selects de la pantalla de abonos).
     *
     * Incluye ademas los flags de configuracion y las cuentas Yape para que el
     * movil pueda replicar EXACTAMENTE la logica y las opciones del formulario
     * web (getMobileYapeOptions / shouldShowMobile* de CreateAbonos).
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

                // Tipos de entrega del desglose del credito (pantalla "Crear
                // Crédito"), iguales a las del formulario web.
                'tipos_concepto_entrega' => self::TIPOS_CONCEPTO_ENTREGA,

                // Ordenes de cobro activas (select "Orden de Cobro").
                'ordenes_cobro' => OrdenCobro::query()
                    ->where('activo', true)
                    ->orderBy('nombre')
                    ->get(['id_orden_cobro', 'nombre']),

                // Visibilidad de los switches/opciones, igual que el web.
                'abono_flags' => [
                    'enable_yape_filter' => (bool) ($this->settings()->enable_yape_filter ?? true),
                    'enable_devolucion_filter' => (bool) ($this->settings()->enable_devolucion_filter ?? false),
                    'enable_segundo_recorrido_filter' => (bool) ($this->settings()->enable_segundo_recorrido_filter ?? false),

                    // Se administra en "Administrar la configuracion general" del
                    // web. Si esta activo, tras un abono en Efectivo se ofrece
                    // enviar el comprobante al cliente. La app solo lo muestra.
                    'preguntar_comprobante_efectivo' => (bool) ($this->settings()->preguntar_comprobante_efectivo ?? true),
                ],

                // Cuentas Yape con su monto y lo realmente yapeado. El movil
                // aplica el mismo filtro que getMobileYapeOptions() segun el
                // switch de devolucion y el check "solo completados".
                'yape_opciones' => $this->yapeOpciones(),
            ],
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    /**
     * Cuentas Yape del dia con su monto y lo realmente yapeado.
     *
     * Se pide aparte del catalogo (que va cacheado) para que el movil tenga
     * siempre las opciones frescas al elegir el metodo "Yape".
     */
    public function yape()
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->yapeOpciones(),
            'generado_en' => now()->toIso8601String(),
        ]);
    }

    private function settings(): GeneralSettings
    {
        return app(GeneralSettings::class);
    }

    /**
     * @return array<int, array{id:int,nombre:string,monto:float,yapeado_real:float}>
     */
    private function yapeOpciones(): array
    {
        $opciones = [];

        $yapeClientes = YapeCliente::query()
            ->whereNotNull('nombre')
            ->where('nombre', '!=', '')
            ->with('abonos')
            ->get();

        foreach ($yapeClientes as $yapeCliente) {
            $yapeadoReal = 0.0;
            foreach ($yapeCliente->abonos as $abono) {
                $yapeadoReal += $abono->es_devolucion ? -(float) $abono->monto_abono : (float) $abono->monto_abono;
            }

            $opciones[] = [
                'id' => (int) $yapeCliente->id,
                'nombre' => (string) $yapeCliente->nombre,
                'monto' => (float) ($yapeCliente->monto ?? 0),
                'yapeado_real' => round($yapeadoReal, 2),
            ];
        }

        usort($opciones, fn ($a, $b) => strcmp($a['nombre'], $b['nombre']));

        return $opciones;
    }
}
