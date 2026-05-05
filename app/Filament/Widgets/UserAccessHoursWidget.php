<?php

namespace App\Filament\Widgets;

use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Notifications\Notification;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

class UserAccessHoursWidget extends BaseWidget
{
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->can('Manage general settings');
    }

    protected function getTableQuery(): Builder
    {
        return User::query()
            ->select([
                'id',
                'name',
                'email',
                'access_start_hour',
                'access_end_hour',
            ]);
    }

    protected function getTableHeading(): ?string
    {
        return 'Accesos';
    }

    protected function getTableRecordsPerPageSelectOptions(): array
    {
        return [-1 => 'Todos', 10, 25, 50, 100];
    }

    protected function getDefaultTableRecordsPerPageSelectOption(): int
    {
        return -1;
    }

    protected function getTableColumns(): array
    {
        return [
            TextColumn::make('name')->label('Usuario')->searchable()->sortable(),
            IconColumn::make('activo')
                ->label('Activo')
                ->getStateUsing(fn (User $record) => $this->isRestrictionActive($record))
                ->boolean(),
            BadgeColumn::make('access_start_hour')
                ->label('Inicio')
                ->colors(['secondary'])
                ->formatStateUsing(function ($state) {
                    return is_null($state) ? 'Sin restricción' : sprintf('%02d:00', (int) $state);
                }),
            BadgeColumn::make('access_end_hour')
                ->label('Fin')
                ->colors(['secondary'])
                ->formatStateUsing(function ($state) {
                    return is_null($state) ? 'Sin restricción' : sprintf('%02d:00', (int) $state);
                }),
        ];
    }

    protected function getTableActions(): array
    {
        return [
            Action::make('configurar')
                ->label('Configurar horario')
                ->modalHeading('Configurar horario de acceso')
                ->form([
                    Select::make('access_start_hour')
                        ->label('Hora de inicio')
                        ->options($this->hourOptions())
                        ->placeholder('Sin restricción')
                        ->default(fn (User $record) => $record->access_start_hour)
                        ->nullable()
                        ->reactive(),
                    Select::make('access_end_hour')
                        ->label('Hora de fin')
                        ->options($this->hourOptions())
                        ->placeholder('Sin restricción')
                        ->default(fn (User $record) => $record->access_end_hour)
                        ->nullable(),
                ])
                ->action(function (User $record, array $data) {
                    $record->access_start_hour = $data['access_start_hour'] ?? null;
                    $record->access_end_hour = $data['access_end_hour'] ?? null;
                    $record->save();

                    Notification::make()
                        ->title('Horario actualizado para ' . $record->name)
                        ->success()
                        ->send();
                })
                ->visible(fn () => auth()->user()->can('Manage general settings')),
            Action::make('limpiar')
                ->label('Quitar restricción')
                ->requiresConfirmation()
                ->color('danger')
                ->action(function (User $record) {
                    $record->access_start_hour = null;
                    $record->access_end_hour = null;
                    $record->save();
                    Notification::make()
                        ->title('Restricciones eliminadas para ' . $record->name)
                        ->success()
                        ->send();
                })
                ->visible(fn () => auth()->user()->can('Manage general settings')),
        ];
    }

    private function hourOptions(): array
    {
        $options = ['' => 'Sin restricción'];
        for ($h = 0; $h <= 23; $h++) {
            $options[(string)$h] = sprintf('%02d:00', $h);
        }
        return $options;
    }

    private function isRestrictionActive(User $user): bool
    {
        $start = $user->access_start_hour;
        $end = $user->access_end_hour;

        if ($start === null) {
            return false;
        }

        if ($end === null) {
            return true;
        }

        $currentHour = now()->hour;

        if ($start <= $end) {
            return $currentHour >= $start && $currentHour < $end;
        }

        return $currentHour >= $start || $currentHour < $end;
    }
}
