<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ComprobantesAbonosResource\Pages;
use App\Models\ComprobanteAbono;
use Filament\Forms;
use Filament\Resources\Form;
use Filament\Resources\Resource;
use Filament\Resources\Table;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gestion de los comprobantes de abono enviados al cliente (imagen o PDF).
 *
 * Permite listar, revisar el archivo subido, corregir si se envio o no, editar
 * y eliminar. La visibilidad depende de la Policy (permisos Spatie), asi que
 * solo la ven los usuarios que tengan el permiso correspondiente.
 */
class ComprobantesAbonosResource extends Resource
{
    protected static ?string $model = ComprobanteAbono::class;
    protected static ?string $navigationIcon = 'heroicon-o-share';
    protected static ?int $navigationSort = 2;

    protected static function getNavigationLabel(): string
    {
        return __('Comprobantes de Abonos');
    }

    public static function getPluralLabel(): ?string
    {
        return static::getNavigationLabel();
    }

    protected static function getNavigationGroup(): ?string
    {
        return __('Movimientos');
    }

    /**
     * Acceso a la seccion "Comprobantes de Abonos" (menu del web y listado).
     *
     * Se comprueba el permiso real de Spatie (no la Policy/Gate) para que la
     * opcion y el listado respeten la casilla del rol: "Gate::before" daria
     * acceso siempre al rol "Super Admin". La seccion depende solo de
     * "Listar Comprobantes Abonos"; dentro, cada accion se muestra segun su
     * permiso propio (ver, enviar, actualizar, eliminar), igual que la app.
     */
    public static function canViewAny(): bool
    {
        return static::tienePermiso('Listar Comprobantes Abonos');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\TextInput::make('cliente_nombre')
                    ->label('Cliente')
                    ->disabled()
                    ->dehydrated(false),

                Forms\Components\TextInput::make('monto')
                    ->label('Monto')
                    ->numeric()
                    ->required(),

                Forms\Components\DateTimePicker::make('fecha_abono')
                    ->label('Fecha del abono')
                    ->displayFormat('d/m/Y H:i')
                    ->required(),

                Forms\Components\Select::make('formato')
                    ->label('Formato')
                    ->options([
                        'imagen' => 'Imagen',
                        'pdf' => 'PDF',
                    ])
                    ->required(),

                Forms\Components\Toggle::make('enviado')
                    ->label('Enviado al cliente'),

                Forms\Components\DateTimePicker::make('fecha_envio')
                    ->label('Fecha de envío')
                    ->displayFormat('d/m/Y H:i'),

                Forms\Components\TextInput::make('canal')
                    ->label('Canal'),

                Forms\Components\TextInput::make('archivo')
                    ->label('Archivo')
                    ->disabled()
                    ->dehydrated(false)
                    ->visible(fn (?ComprobanteAbono $record) => (bool) $record?->archivo)
                    ->helperText(fn (?ComprobanteAbono $record) => $record?->archivo
                        ? new \Illuminate\Support\HtmlString(
                            '<a href="' . e(asset('storage/' . ltrim($record->archivo, '/'))) . '" target="_blank" class="text-primary-600 underline">Abrir archivo</a>'
                        )
                        : null),
            ]),

            Forms\Components\Textarea::make('observaciones')
                ->label('Observaciones')
                ->rows(3)
                ->columnSpan(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('id_comprobante_abono')
                    ->label('#')
                    ->sortable(),

                Tables\Columns\TextColumn::make('cliente_nombre')
                    ->label('Cliente')
                    ->searchable(),

                Tables\Columns\TextColumn::make('monto')
                    ->label('Monto')
                    ->sortable(),

                Tables\Columns\TextColumn::make('fecha_abono')
                    ->label('Fecha')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                Tables\Columns\BadgeColumn::make('formato')
                    ->label('Formato')
                    ->colors([
                        'primary' => 'pdf',
                        'success' => 'imagen',
                    ]),

                Tables\Columns\IconColumn::make('enviado')
                    ->label('Enviado')
                    ->boolean(),

                Tables\Columns\TextColumn::make('fecha_envio')
                    ->label('Fecha de envío')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),

                Tables\Columns\TextColumn::make('usuario.name')
                    ->label('Usuario')
                    ->searchable(),

                Tables\Columns\TextColumn::make('archivo')
                    ->label('Archivo')
                    ->url(fn (ComprobanteAbono $record) => $record->archivo
                        ? asset('storage/' . ltrim($record->archivo, '/'))
                        : null)
                    ->openUrlInNewTab()
                    ->formatStateUsing(fn ($state) => $state ? 'Ver archivo' : '—'),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Registrado')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('enviado')
                    ->label('Estado de envío')
                    ->options([
                        '1' => 'Enviado',
                        '0' => 'No enviado',
                    ]),

                SelectFilter::make('formato')
                    ->label('Formato')
                    ->options([
                        'imagen' => 'Imagen',
                        'pdf' => 'PDF',
                    ]),

                SelectFilter::make('id_usuario')
                    ->label('Filtrar por usuario')
                    ->relationship('usuario', 'name')
                    ->searchable(),

                // Filtro de fecha (Desde/Hasta), con el dia de hoy por defecto
                // igual que el aplicativo movil. Solo se muestra a quien puede
                // "Actualizar Comprobante Abono"; si no, el listado va sin
                // filtro de fecha.
                static::filtroFecha()
                    ->visible(fn (): bool => static::tienePermiso('Actualizar Comprobante Abono')),
            ])
            ->actions([
                Action::make('ver')
                    ->label('')
                    ->icon('heroicon-o-eye')
                    ->color('secondary')
                    ->visible(fn (ComprobanteAbono $record) => (bool) $record->archivo
                        && static::tienePermiso('Ver Comprobante Abono'))
                    ->url(fn (ComprobanteAbono $record) => asset('storage/' . ltrim($record->archivo, '/')))
                    ->openUrlInNewTab()
                    ->extraAttributes([
                        'title' => 'Ver archivo',
                        'class' => 'hover:bg-secondary-50 rounded-full',
                    ]),

                Action::make('enviar')
                    ->label('Enviar')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (): bool => static::tienePermiso('Enviar Comprobante Abono'))
                    ->requiresConfirmation()
                    ->modalHeading('Enviar comprobante')
                    ->modalSubheading('¿Confirmas que el comprobante se envió al cliente por WhatsApp? Se marcará como enviado.')
                    ->modalButton('Sí, enviado')
                    ->action(function (ComprobanteAbono $record) {
                        $record->forceFill([
                            'enviado' => true,
                            'fecha_envio' => now(),
                            'canal' => $record->canal ?: 'whatsapp',
                        ])->save();
                    })
                    ->successNotificationTitle('Comprobante marcado como enviado')
                    ->extraAttributes([
                        'title' => 'Enviar',
                    ]),

                EditAction::make()
                    ->label('')
                    ->icon('heroicon-o-pencil-alt')
                    ->color('primary')
                    ->size('lg')
                    ->visible(fn (): bool => static::tienePermiso('Actualizar Comprobante Abono'))
                    ->extraAttributes([
                        'title' => 'Editar',
                        'class' => 'hover:bg-primary-50 rounded-full',
                    ]),

                DeleteAction::make()
                    ->label('')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (): bool => static::tienePermiso('Eliminar Comprobante Abono'))
                    ->extraAttributes([
                        'title' => 'Eliminar',
                        'class' => 'hover:bg-danger-50 rounded-full',
                    ]),
            ]);
    }

    /**
     * Filtro de fecha del listado (Desde/Hasta).
     *
     * Arranca con el dia de hoy (igual que el aplicativo movil): al abrir el
     * listado solo se ven los comprobantes de hoy y, cambiando el rango, se ve
     * el resto. Se agrega al listado solo si el rol tiene "Actualizar
     * Comprobante Abono" (ver `table()`), por lo que se respeta la casilla.
     */
    private static function filtroFecha(): Filter
    {
        $hoy = now()->toDateString();

        return Filter::make('fecha')
            ->label('Fecha')
            ->form([
                Forms\Components\DatePicker::make('desde')
                    ->label('Desde')
                    ->displayFormat('d/m/Y')
                    ->default($hoy),

                Forms\Components\DatePicker::make('hasta')
                    ->label('Hasta')
                    ->displayFormat('d/m/Y')
                    ->default($hoy),
            ])
            ->indicateUsing(function (array $state): array {
                $desde = $state['desde'] ?? null;
                $hasta = $state['hasta'] ?? null;

                if (blank($desde) && blank($hasta)) {
                    return [];
                }

                $fecha = fn ($valor) => $valor
                    ? \Illuminate\Support\Carbon::parse($valor)->format('d/m/Y')
                    : '...';

                return ['Fecha: ' . $fecha($desde) . ' - ' . $fecha($hasta)];
            })
            ->query(function (Builder $query, array $data): Builder {
                return $query
                    ->when(
                        filled($data['desde'] ?? null),
                        fn (Builder $q) => $q->whereDate('fecha_abono', '>=', $data['desde']),
                    )
                    ->when(
                        filled($data['hasta'] ?? null),
                        fn (Builder $q) => $q->whereDate('fecha_abono', '<=', $data['hasta']),
                    );
            });
    }

    /**
     * Comprueba el permiso real del usuario autenticado (Spatie).
     *
     * No se usa Gate: "Gate::before" concede todos los permisos al rol
     * "Super Admin", por lo que las acciones se verian aunque la casilla del rol
     * estuviera desmarcada. Aqui se respeta exactamente lo asignado al rol,
     * igual que hace el aplicativo movil.
     */
    private static function tienePermiso(string $permiso): bool
    {
        $user = auth()->user();

        return $user instanceof \App\Models\User
            && $user->getAllPermissions()->contains('name', $permiso);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListComprobantesAbonos::route('/'),
            'edit' => Pages\EditComprobantesAbonos::route('/{record}/edit'),
        ];
    }
}
