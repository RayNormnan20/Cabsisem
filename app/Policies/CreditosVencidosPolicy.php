<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class CreditosVencidosPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user)
    {
        return $user->can('Ver Creditos Vencidos')
            ? Response::allow()
            : Response::deny('No tienes permiso para ver créditos vencidos.');
    }
}

