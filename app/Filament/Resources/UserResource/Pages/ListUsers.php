<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use Filament\Pages\Actions;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getActions(): array
    {
         return [
            Actions\CreateAction::make()
                ->label('Agregar Usuario')
                ->icon('heroicon-s-plus'),
        ];
    }

    /**
     * Opciones de paginación para el listado de usuarios
     */
    protected function getTableRecordsPerPageSelectOptions(): array
    {
        return [-1 => 'Todos', 10, 25, 50, 100];
    }

    /**
     * Opción por defecto de registros por página
     */
    protected function getDefaultTableRecordsPerPageSelectOption(): int
    {
        return 25;
    }
}
