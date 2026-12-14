<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LogActividad extends Model
{
    protected $table = 'log_actividades';
    protected $fillable = ['user_id', 'tipo', 'mensaje', 'metadata'];

    // ¡Añade esta línea!
    // Esto le dice a Laravel que el campo 'metadata' debe ser tratado como un array
    protected $casts = [
        'metadata' => 'array',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Método para registrar una nueva actividad
    public static function registrar($tipo, $mensaje, $metadata = null, $userId = null)
    {
        $resolvedUserId = $userId ?? auth()->id() ?? User::query()->orderBy('id')->value('id');

        // Si no hay usuario disponible (p.ej., base sin usuarios), evitar romper el flujo
        if (!$resolvedUserId) {
            return null;
        }

        // Se diferencia lo que viene de la app movil (API/APK): asi en el log de
        // actividad se ve el origen, p.ej. "MOVIL APP: Creo un abono ...".
        if (self::esOrigenMovil()) {
            $mensaje = 'MOVIL APP: ' . $mensaje;
        }

        return self::create([
            'user_id' => $resolvedUserId,
            'tipo' => $tipo,
            'mensaje' => $mensaje,
            'metadata' => $metadata // Laravel se encargará de convertir el array a JSON aquí
        ]);
    }

    /**
     * Indica si la actividad proviene de la app movil (API/APK) y no de la web.
     *
     * La app trabaja contra la API (`api/*`) y ademas envia la cabecera
     * `X-Client-App: movil`; cualquiera de las dos delata el origen movil.
     */
    private static function esOrigenMovil(): bool
    {
        if (app()->runningInConsole()) {
            return false;
        }

        $request = request();

        if (!$request) {
            return false;
        }

        if (strtolower((string) $request->header('X-Client-App', '')) === 'movil') {
            return true;
        }

        return $request->is('api/*');
    }
}