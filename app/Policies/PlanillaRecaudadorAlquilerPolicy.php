<?php

namespace App\Policies;

use App\Models\PlanillaRecaudadorAlquiler;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class PlanillaRecaudadorAlquilerPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return $user->can('Listar Planilla Recaudador Alquileres')
            ? Response::allow()
            : Response::deny('No tienes permiso para listar planilla recaudador alquileres.');
    }

    public function view(User $user, PlanillaRecaudadorAlquiler $registro)
    {
        if (!$user->can('Listar Planilla Recaudador Alquileres')) {
            return Response::deny('No tienes permiso para ver esta planilla.');
        }

        $rutaId = (int) ($registro->inquilino?->id_ruta ?? ($registro->departamento?->id_ruta ?? 0));

        return ($rutaId <= 0 || $user->rutas->contains($rutaId))
            ? Response::allow()
            : Response::deny('No tienes permiso para ver esta planilla.');
    }
}
