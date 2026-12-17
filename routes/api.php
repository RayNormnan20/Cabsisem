<?php

use App\Http\Controllers\Api\V1\AbonoApiController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CatalogoApiController;
use App\Http\Controllers\Api\V1\ClientesApiController;
use App\Http\Controllers\Api\V1\ComprobanteAbonoApiController;
use App\Http\Controllers\Api\V1\ConceptoAbonoApiController;
use App\Http\Controllers\Api\V1\CreditoApiController;
use App\Http\Controllers\Api\V1\DashboardApiController;
use App\Http\Controllers\Api\V1\RutaApiController;
use App\Http\Controllers\Api\V1\SyncController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Cache;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Endpoint para verificar estado del caché en producción
Route::get('/cache-status', function () {
    try {
        $start = microtime(true);
        
        // Probar consulta con caché
        $creditos = \App\Models\Creditos::getCreditosActivosConCache();
        $tiempo_con_cache = (microtime(true) - $start) * 1000;
        
        $start = microtime(true);
        
        // Probar consulta sin caché (directa) - CORREGIDO: usar saldo_actual en lugar de estado
        $creditos_directo = \App\Models\Creditos::where('saldo_actual', '>', 0)->get();
        $tiempo_sin_cache = (microtime(true) - $start) * 1000;
        
        $mejora = $tiempo_sin_cache > 0 ? $tiempo_sin_cache / $tiempo_con_cache : 1;
        
        return response()->json([
            'status' => 'success',
            'cache_driver' => config('cache.default'),
            'cache_funcionando' => Cache::has('creditos_activos_all'),
            'total_creditos' => $creditos->count(),
            'tiempo_con_cache_ms' => round($tiempo_con_cache, 2),
            'tiempo_sin_cache_ms' => round($tiempo_sin_cache, 2),
            'mejora_rendimiento' => round($mejora, 2) . 'x',
            'cache_keys_activas' => [
                'creditos_activos_all' => Cache::has('creditos_activos_all'),
                'estadisticas_creditos_all' => Cache::has('estadisticas_creditos_all'),
                'creditos_vencidos_all' => Cache::has('creditos_vencidos_all')
            ],
            'servidor_info' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'cache_path_exists' => file_exists(storage_path('framework/cache/data')),
                'storage_writable' => is_writable(storage_path()),
                'archivos_cache' => count(glob(storage_path('framework/cache/data/*/*')))
            ]
        ]);
        
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage(),
            'cache_driver' => config('cache.default'),
            'servidor_info' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'cache_path_exists' => file_exists(storage_path('framework/cache/data')),
                'storage_writable' => is_writable(storage_path())
            ]
        ], 500);
    }
});

// Endpoint para limpiar caché manualmente
Route::post('/cache-clear', function () {
    try {
        Cache::flush();
        return response()->json([
            'status' => 'success',
            'message' => 'Caché limpiado correctamente'
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

// ✅ NUEVAS RUTAS API CON CACHÉ (agregadas al final)

// API para obtener créditos activos con caché
Route::get('/creditos/activos', function (Request $request) {
    try {
        $rutaId = $request->get('ruta_id');
        $creditos = \App\Models\Creditos::getCreditosActivosConCache($rutaId);
        
        return response()->json([
            'status' => 'success',
            'data' => $creditos,
            'total' => $creditos->count(),
            'cached' => true,
            'ruta_filtro' => $rutaId ? "Ruta ID: $rutaId" : 'Todas las rutas'
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

// API para obtener créditos vencidos con caché
Route::get('/creditos/vencidos', function (Request $request) {
    try {
        $rutaId = $request->get('ruta_id');
        $creditos = \App\Models\Creditos::getCreditosVencidosConCache($rutaId);
        
        return response()->json([
            'status' => 'success',
            'data' => $creditos,
            'total' => $creditos->count(),
            'cached' => true,
            'ruta_filtro' => $rutaId ? "Ruta ID: $rutaId" : 'Todas las rutas'
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

// API para obtener estadísticas con caché
Route::get('/creditos/estadisticas', function (Request $request) {
    try {
        $rutaId = $request->get('ruta_id');
        $estadisticas = \App\Models\Creditos::getEstadisticasCreditosConCache($rutaId);
        
        return response()->json([
            'status' => 'success',
            'data' => $estadisticas,
            'cached' => true,
            'ruta_filtro' => $rutaId ? "Ruta ID: $rutaId" : 'Todas las rutas'
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

// API para obtener resumen completo con caché
Route::get('/creditos/resumen', function (Request $request) {
    try {
        $rutaId = $request->get('ruta_id');
        
        $start = microtime(true);
        
        $resumen = [
            'creditos_activos' => \App\Models\Creditos::getCreditosActivosConCache($rutaId),
            'creditos_vencidos' => \App\Models\Creditos::getCreditosVencidosConCache($rutaId),
            'estadisticas' => \App\Models\Creditos::getEstadisticasCreditosConCache($rutaId)
        ];
        
        $tiempo_respuesta = (microtime(true) - $start) * 1000;
        
        return response()->json([
            'status' => 'success',
            'data' => $resumen,
            'cached' => true,
            'tiempo_respuesta_ms' => round($tiempo_respuesta, 2),
            'ruta_filtro' => $rutaId ? "Ruta ID: $rutaId" : 'Todas las rutas',
            'totales' => [
                'activos' => $resumen['creditos_activos']->count(),
                'vencidos' => $resumen['creditos_vencidos']->count()
            ]
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

// API para limpiar caché específico de créditos
Route::post('/creditos/limpiar-cache', function () {
    try {
        \App\Models\Creditos::limpiarCacheCredito();
        
        return response()->json([
            'status' => 'success',
            'message' => 'Caché de créditos limpiado correctamente',
            'cache_keys_limpiadas' => [
                'creditos_activos_all',
                'creditos_vencidos_all', 
                'estadisticas_creditos_all',
                'conceptos_creditos_all'
            ]
        ]);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => $e->getMessage()
        ], 500);
    }
});

/*
|--------------------------------------------------------------------------
| API v1 - App movil (cobradores)
|--------------------------------------------------------------------------
| Autenticacion por token Sanctum. La app descarga catalogos y creditos de
| la ruta para operar sin conexion y luego sincroniza su cola de abonos.
*/

Route::prefix('v1')->group(function () {
    // Autenticacion
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/login/check', [AuthController::class, 'checkLogin']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);

        // Metricas del escritorio (dashboard) filtradas por ruta
        Route::get('/dashboard', [DashboardApiController::class, 'index']);

        // Catalogos para selects offline
        Route::get('/catalogos', [CatalogoApiController::class, 'index']);
        Route::get('/yape-opciones', [CatalogoApiController::class, 'yape']);

        // Rutas del cobrador y descarga de datos para trabajar offline
        Route::get('/rutas', [RutaApiController::class, 'index']);
        Route::get('/rutas/{idRuta}/creditos', [RutaApiController::class, 'creditos']);
        Route::get('/rutas/{idRuta}/clientes', [RutaApiController::class, 'clientes']);
        Route::get('/rutas/{idRuta}/yapes', [RutaApiController::class, 'yapes']);
        Route::get('/rutas/{idRuta}/abonos', [RutaApiController::class, 'abonos']);
        Route::patch('/creditos/{idCredito}/segundo-recorrido', [RutaApiController::class, 'segundoRecorrido']);

        // CRUD de abonos
        Route::get('/abonos', [AbonoApiController::class, 'index']);
        Route::post('/abonos', [AbonoApiController::class, 'store']);
        Route::get('/abonos/{idAbono}', [AbonoApiController::class, 'show']);
        Route::put('/abonos/{idAbono}', [AbonoApiController::class, 'update']);
        Route::delete('/abonos/{idAbono}', [AbonoApiController::class, 'destroy']);

        // CRUD de clientes (replica las reglas y permisos del panel web)
        Route::post('/clientes', [ClientesApiController::class, 'store']);
        Route::put('/clientes/{idCliente}', [ClientesApiController::class, 'update']);
        Route::delete('/clientes/{idCliente}', [ClientesApiController::class, 'destroy']);

        // Crear credito (replica reglas y formulas del panel web)
        Route::post('/creditos', [CreditoApiController::class, 'store']);

        // Gestion de creditos existentes (replica reglas del panel web)
        Route::delete('/creditos/{idCredito}', [CreditoApiController::class, 'destroy']);
        Route::post('/creditos/{idCredito}/cancelar', [CreditoApiController::class, 'cancelar']);
        Route::post('/creditos/{idCredito}/renovar', [CreditoApiController::class, 'renovar']);
        Route::post('/creditos/{idCredito}/bajo-cuenta', [CreditoApiController::class, 'bajoCuenta']);
        Route::get('/creditos/{idCredito}/comprobantes', [CreditoApiController::class, 'comprobantes']);

        // CRUD de conceptos de abonos sin cliente ni credito (conceptos de caja)
        Route::get('/conceptos-abonos', [ConceptoAbonoApiController::class, 'index']);
        Route::post('/conceptos-abonos', [ConceptoAbonoApiController::class, 'store']);
        Route::put('/conceptos-abonos/{idConcepto}', [ConceptoAbonoApiController::class, 'update']);
        Route::delete('/conceptos-abonos/{idConcepto}', [ConceptoAbonoApiController::class, 'destroy']);

        // Comprobantes de abonos enviados al cliente (imagen/PDF)
        Route::get('/comprobantes-abonos', [ComprobanteAbonoApiController::class, 'index']);
        Route::post('/comprobantes-abonos', [ComprobanteAbonoApiController::class, 'store']);
        Route::put('/comprobantes-abonos/{idComprobante}', [ComprobanteAbonoApiController::class, 'update']);
        Route::delete('/comprobantes-abonos/{idComprobante}', [ComprobanteAbonoApiController::class, 'destroy']);

        // Sincronizacion de la cola offline
        Route::post('/sync/push', [SyncController::class, 'push']);
        Route::get('/sync/pull', [SyncController::class, 'pull']);
    });
});
