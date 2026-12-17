<?php

namespace App\Filament\Resources\ComprobantesAbonosResource\Pages;

use App\Filament\Resources\ComprobantesAbonosResource;
use Filament\Pages\Actions;
use Filament\Resources\Pages\EditRecord;

class EditComprobantesAbonos extends EditRecord
{
    protected static string $resource = ComprobantesAbonosResource::class;

    protected function getActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
