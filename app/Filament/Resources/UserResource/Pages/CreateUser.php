<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Pages\Actions;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCancelFormAction(),
        ];
    }

    /**
     * 1) Validar que la contraseña (texto plano) NO exista en otro usuario.
     * 2) Luego hashear la contraseña manualmente con bcrypt.
     *
     * IMPORTANTE: el dehydrateStateUsing(bcrypt) fue quitado del formulario
     * para que aquí podamos tener el texto plano antes de hashear.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $plainPassword = $data['password'] ?? null;

        if (!is_string($plainPassword) || $plainPassword === '') {
            throw ValidationException::withMessages([
                'data.password' => 'La contraseña es obligatoria para crear un usuario.',
            ]);
        }

        $this->validateUniquePassword($plainPassword, null);

        // Hasheo manual DESPUES de la validacion.
        $data['password'] = Hash::make($plainPassword);

        // password_confirmation no va al modelo (dehydrated(false) en resource pero por seguridad tambien lo quitamos)
        unset($data['password_confirmation']);

        return $data;
    }

    private function validateUniquePassword($plainPassword, $excludeUserId): void
    {
        if (!is_string($plainPassword) || $plainPassword === '') {
            return;
        }

        $coincidencia = \App\Models\User::query()
            ->when($excludeUserId, fn($q) => $q->where('id', '!=', $excludeUserId))
            ->cursor()
            ->first(function ($user) use ($plainPassword) {
                return Hash::check($plainPassword, $user->password);
            });

        if ($coincidencia) {
            throw ValidationException::withMessages([
                'data.password' => 'No puedes usar esta contraseña. '
                    . 'Por seguridad, cada usuario debe tener una contraseña DIFERENTE. '
                    . 'Por favor elige otra.',
            ]);
        }
    }
}
