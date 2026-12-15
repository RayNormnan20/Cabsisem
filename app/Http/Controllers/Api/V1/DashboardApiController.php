<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Abonos;
use App\Models\Clientes;
use App\Models\Creditos;
use Illuminate\Http\Request;

/**
 * Metricas del "Escritorio" (dashboard) que la web calcula en
 * FinancialStatsWidget. Se replican aqui filtrando por la ruta del cobrador
 * para que la app movil muestre exactamente los mismos numeros.
 */
class DashboardApiController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'ruta_id' => ['nullable', 'integer'],
        ]);

        $idRuta = $data['ruta_id'] ?? null;

        if ($idRuta) {
            $tieneAcceso = $request->user()->rutas()->where('ruta.id_ruta', $idRuta)->exists();
            abort_unless($tieneAcceso, 403, 'No tiene acceso a esta ruta.');
        }

        $hoy = now()->toDateString();

        // --- Clientes de la ruta ---
        $clientesQuery = Clientes::query();
        if ($idRuta) {
            $clientesQuery->where('id_ruta', $idRuta);
        }
        $totalClientes = (clone $clientesQuery)->count();

        // --- Creditos de la ruta ---
        $creditosQuery = Creditos::query();
        if ($idRuta) {
            $creditosQuery->whereHas('cliente', fn ($query) => $query->where('id_ruta', $idRuta));
        }
        // Solo los creditos otorgados HOY (totales del dia).
        $totalCreditosCount = (clone $creditosQuery)->whereDate('created_at', $hoy)->count();
        $totalCreditosSum = (clone $creditosQuery)->whereDate('created_at', $hoy)->sum('valor_credito');

        // --- Abonos de la ruta ---
        $abonosQuery = Abonos::query();
        if ($idRuta) {
            $abonosQuery->whereHas('credito.cliente', fn ($query) => $query->where('id_ruta', $idRuta));
        }
        // Solo los abonos registrados HOY (totales del dia).
        $totalAbonosCount = (clone $abonosQuery)->whereDate('created_at', $hoy)->count();
        $totalAbonosSum = (clone $abonosQuery)->whereDate('created_at', $hoy)->sum('monto_abono');

        // --- Pagos de hoy ---
        $abonosHoyQuery = Abonos::query()->whereDate('created_at', $hoy);
        if ($idRuta) {
            $abonosHoyQuery->whereHas('credito.cliente', fn ($query) => $query->where('id_ruta', $idRuta));
        }
        $pagosHoy = (clone $abonosHoyQuery)->sum('monto_abono');

        // --- Pagos Yape del dia ---
        $yapeQuery = Abonos::query()
            ->whereDate('created_at', $hoy)
            ->whereHas('conceptosabonos', fn ($query) => $query->where('tipo_concepto', 'Yape'));
        if ($idRuta) {
            $yapeQuery->whereHas('credito.cliente', fn ($query) => $query->where('id_ruta', $idRuta));
        }
        $countYape = (clone $yapeQuery)->count();
        $totalYape = (clone $yapeQuery)->sum('monto_abono');

        // --- Pagos Efectivo del dia ---
        $efectivoQuery = Abonos::query()
            ->whereDate('created_at', $hoy)
            ->whereHas('conceptosabonos', fn ($query) => $query->where('tipo_concepto', 'Efectivo'));
        if ($idRuta) {
            $efectivoQuery->whereHas('credito.cliente', fn ($query) => $query->where('id_ruta', $idRuta));
        }
        $countEfectivo = (clone $efectivoQuery)->count();
        $totalEfectivo = (clone $efectivoQuery)->sum('monto_abono');

        // --- Cuotas: por cobrar / cuotas hoy / pagadas hoy ---
        $cuotasHoy = 0;
        $cuotasPagadasHoy = 0;
        $totalCuotasHoySum = 0.0;

        $creditosActivos = (clone $creditosQuery)
            ->where('saldo_actual', '>', 0)
            ->with('abonos')
            ->get();

        foreach ($creditosActivos as $credito) {
            $cuotasHoy += 1;
            $totalCuotasHoySum += (float) $credito->valor_cuota;

            $pagoHoy = $credito->abonos->contains(
                fn ($abono) => $abono->created_at && $abono->created_at->toDateString() === $hoy
            );

            if ($pagoHoy) {
                $cuotasPagadasHoy += 1;
            }
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'id_ruta' => $idRuta,
                'por_cobrar' => round($totalCuotasHoySum, 2),
                'pagos_hoy' => round((float) $pagosHoy, 2),
                'cuotas_hoy' => $cuotasHoy,
                'pagadas_hoy' => $cuotasPagadasHoy,
                'clientes_registrados' => $totalClientes,
                'abonos_registrados' => $totalAbonosCount,
                'abonos_abonados' => round((float) $totalAbonosSum, 2),
                'creditos_activos' => $totalCreditosCount,
                'creditos_otorgados' => round((float) $totalCreditosSum, 2),
                'yape_count' => $countYape,
                'yape_sum' => round((float) $totalYape, 2),
                'efectivo_count' => $countEfectivo,
                'efectivo_sum' => round((float) $totalEfectivo, 2),
                'generado_en' => now()->toIso8601String(),
            ],
        ]);
    }
}
