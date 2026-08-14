<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Pages\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getActions(): array
    {
        return [
            Actions\ViewAction::make(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * 1) Si el admin NO escribió nueva contraseña -> eliminar la clave para que NO
     *    actualice el campo password en la BD (mantiene la que ya tenía).
     * 2) Si SÍ escribió nueva contraseña -> validar que NO esté usada por otro usuario
     *    (se excluye a sí mismo) y luego hashear manualmente con bcrypt.
     *
     * IMPORTANTE: quitamos dehydrateStateUsing(bcrypt) del formulario UserResource
     * para poder tener el TEXTO PLANO aquí y compararlo con Hash::check.
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $plainPassword = $data['password'] ?? null;

        // password_confirmation nunca va al modelo
        unset($data['password_confirmation']);

        if (!is_string($plainPassword) || trim($plainPassword) === '') {
            // No quieren cambiar la contraseña: quitar la key para no sobreescribir a vacío
            unset($data['password']);
            return $data;
        }

        // Sí quieren cambiarla -> validar que sea única (excluyendo al usuario actual)
        $this->validateUniquePassword($plainPassword, $this->record->getKey());

        // Hasheo DESPUES de la validacion
        $data['password'] = Hash::make($plainPassword);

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
