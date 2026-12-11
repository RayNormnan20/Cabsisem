<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray($request): array
    {
        // Permisos del usuario (Spatie). La app movil los usa para mostrar u
        // ocultar menus y acciones igual que la web (role_has_permission).
        $permisos = method_exists($this->resource, 'getAllPermissions')
            ? $this->resource->getAllPermissions()->pluck('name')->values()->all()
            : [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'nombres' => $this->nombres,
            'apellidos' => $this->apellidos,
            'email' => $this->email,
            'celular' => $this->celular,
            'is_active' => (bool) $this->is_active,
            'id_oficina' => $this->id_oficina,
            'permissions' => $permisos,
        ];
    }
}
