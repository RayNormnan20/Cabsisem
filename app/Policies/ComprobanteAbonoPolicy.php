<?php

namespace App\Policies;

use App\Models\ComprobanteAbono;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class ComprobanteAbonoPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function viewAny(User $user)
    {
        return $user->can('Listar Comprobantes Abonos')
            ? Response::allow()
            : Response::deny('No tienes permiso para listar comprobantes de abonos.');
    }

    /**
     * Determine whether the user can view the model.
     *
     * @param  \App\Models\User  $user
     * @param  \App\Models\ComprobanteAbono  $comprobanteAbono
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function view(User $user, ComprobanteAbono $comprobanteAbono)
    {
        return $user->can('Ver Comprobante Abono')
            ? Response::allow()
            : Response::deny('No tienes permiso para ver este comprobante de abono.');
    }

    /**
     * Determine whether the user can create models.
     *
     * @param  \App\Models\User  $user
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function create(User $user)
    {
        return $user->can('Actualizar Comprobante Abono')
            ? Response::allow()
            : Response::deny('No tienes permiso para crear comprobantes de abonos.');
    }

    /**
     * Determine whether the user can update the model.
     *
     * @param  \App\Models\User  $user
     * @param  \App\Models\ComprobanteAbono  $comprobanteAbono
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function update(User $user, ComprobanteAbono $comprobanteAbono)
    {
        return $user->can('Actualizar Comprobante Abono')
            ? Response::allow()
            : Response::deny('No tienes permiso para actualizar este comprobante de abono.');
    }

    /**
     * Determine whether the user can delete the model.
     *
     * @param  \App\Models\User  $user
     * @param  \App\Models\ComprobanteAbono  $comprobanteAbono
     * @return \Illuminate\Auth\Access\Response|bool
     */
    public function delete(User $user, ComprobanteAbono $comprobanteAbono)
    {
        return $user->can('Eliminar Comprobante Abono')
            ? Response::allow()
            : Response::deny('No tienes permiso para eliminar este comprobante de abono.');
    }
}
