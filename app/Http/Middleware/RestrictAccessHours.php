<?php

namespace App\Http\Middleware;

use App\Support\RouteAccessRestrictionState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RestrictAccessHours
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (! $user) {
            return $next($request);
        }

        if ($user->hasAnyRole(['Administrador', 'Super Admin'])) {
            return $next($request);
        }

        if (! $user->hasRole('Cobrador')) {
            return $next($request);
        }

        $rutaId = session('selected_ruta_id') ?: $user->last_selected_ruta_id;
        $state = app(RouteAccessRestrictionState::class);
        $end = $user->access_end_hour ?? null;

        if (! $rutaId || ! $state->isEnabled((int) $rutaId)) {
            return $next($request);
        }

        if (! $user->rutas()->where('ruta.id_ruta', $rutaId)->exists()) {
            return $next($request);
        }

        if ($state->hasEndedForEndHour((int) $rutaId, $end)) {
            return $next($request);
        }

        return response()->view('errors.access_hours_blocked', [
            'start' => $state->get((int) $rutaId)['start_hour'],
            'end' => $end,
        ], 403);
    }
}
