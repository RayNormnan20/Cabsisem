<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PlanillaRecaudadorAlquileresResource\Pages;
use App\Models\PlanillaRecaudadorAlquiler;
use Filament\Resources\Resource;
use Filament\Resources\Table;

class PlanillaRecaudadorAlquileresResource extends Resource
{
    protected static ?string $model = PlanillaRecaudadorAlquiler::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-list';
    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'planilla/recaudador-alquileres';
    protected static ?string $navigationLabel = 'Planilla Recaudador Alquileres';
    protected static ?string $modelLabel = 'Reporte';
    protected static ?string $pluralModelLabel = 'Planilla Recaudador Alquileres';
    protected static ?string $navigationGroup = 'Reportes';

    public static function table(Table $table): Table
    {
        return $table->columns([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlanillaRecaudadorAlquileres::route('/'),
        ];
    }
}
