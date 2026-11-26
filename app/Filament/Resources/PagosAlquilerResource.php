<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PagosAlquilerResource\Pages;
use App\Models\PagoAlquiler;
use App\Models\Alquiler;
use App\Models\LogActividad;
use Filament\Forms;
use Filament\Forms\Components\Card;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Form;
use Filament\Resources\Resource;
use Filament\Resources\Table;
use Filament\Tables;
use Filament\Tables\Columns\BadgeColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Carbon\Carbon;

class PagosAlquilerResource extends Resource
{
    protected static ?string $model = PagoAlquiler::class;
    protected static ?string $navigationIcon = 'heroicon-o-cash';
    protected static ?int $navigationSort = 5;
    public static bool $useResponsiveMobileView = true;

    public static function shouldUseResponsiveMobileView(): bool
    {
        return static::$useResponsiveMobileView;
    }

    protected static function getNavigationLabel(): string
    {
        return __('Pagos de Alquiler');
    }

    public static function getPluralLabel(): ?string
    {
        return static::getNavigationLabel();
    }

    protected static function getNavigationGroup(): ?string
    {
        return __('Alquileres');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Card::make()->schema([
                    Section::make('Información del Pago')
                        ->schema([
                            Select::make('id_alquiler')
                                ->label('Alquiler')
                                ->options(function () {
                                    $rutaId = \Illuminate\Support\Facades\Session::get('selected_ruta_id');
                                    return Alquiler::query()
                                        ->with(['departamento.edificio', 'inquilino'])
                                        ->where(function ($query) use ($rutaId) {
                                            $query->where('estado_alquiler', 'activo')
                                                ->when($rutaId, function ($subQuery) use ($rutaId) {
                                                    $subQuery->whereHas('departamento', function ($q) use ($rutaId) {
                                                        $q->where('id_ruta', $rutaId);
                                                    });
                                                });
                                        })
                                        ->when(request()->route('record'), function ($query) {
                                            $pago = \App\Models\PagoAlquiler::find(request()->route('record'));
                                            if ($pago?->id_alquiler) {
                                                $query->orWhere('id_alquiler', $pago->id_alquiler);
                                            }
                                        })
                                        ->get()
                                        ->mapWithKeys(fn($a) => [
                                            $a->id_alquiler =>
                                            ($a->departamento?->edificio?->nombre ?? 'Sin edificio') . ' - Depto. ' .
                                            ($a->departamento?->numero_departamento ?? 'S/N') . ' (' .
                                            ($a->inquilino?->nombre_completo ?? 'Sin inquilino') . ')'
                                        ]);
                                })
                                ->required()
                                ->searchable()
                                ->preload(),

                            DatePicker::make('fecha_pago')
                                ->label('Fecha de Pago')
                                ->required()
                                ->default(now())
                                ->reactive()
                                ->afterStateUpdated(function (callable $set, callable $get, $state): void {
                                    if ($get('tipo_pago') !== 'garantia' || !$state) {
                                        return;
                                    }

                                    $fecha = Carbon::parse($state);
                                    $set('mes_correspondiente', (int) $fecha->month);
                                    $set('ano_correspondiente', (int) $fecha->year);
                                }),

                            TextInput::make('monto_pagado')
                                ->label('Monto Pagado')
                                ->numeric()
                                ->step(0.01)
                                ->minValue(0)
                                ->required()
                                ->rules([
                                    fn ($get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get) {
                                        if ($get('es_garantia')) {
                                            if ((float) $value <= 0) {
                                                $fail('El monto del abono de garantía debe ser mayor a 0.');
                                                return;
                                            }

                                            $alquilerId = $get('id_alquiler');
                                            if ($alquilerId) {
                                                $alquiler = \App\Models\Alquiler::find($alquilerId);
                                                if ($alquiler && (float) ($alquiler->deposito_garantia ?? 0) <= 0) {
                                                    $fail('Este alquiler no tiene un monto de garantía configurado (es 0).');
                                                }
                                            }
                                        }
                                    },
                                ]),
                               // ->prefix('$'),

                            Select::make('metodo_pago')
                                ->label('Método de Pago')
                                ->options([
                                    'efectivo' => 'Efectivo',
                                    'Yape' => 'Yape',
                                    'transferencia' => 'Transferencia',
                                ])
                               // ->default('Efectivo')
                                ->reactive()
                                ->afterStateUpdated(function (callable $set, $state): void {
                                    if ($state !== 'transferencia') {
                                        $set('referencia_pago', null);
                                        $set('cuenta_bancaria_nombre', null);
                                        $set('cuenta_bancaria_numero', null);
                                    } else {
                                        $settings = app(\App\Settings\GeneralSettings::class);
                                        $set('cuenta_bancaria_nombre', $settings->cuenta_bancaria_nombre);
                                        $set('cuenta_bancaria_numero', $settings->cuenta_bancaria_numero);
                                    }
                                })
                                ->helperText(function (callable $get) {
                                    if ($get('metodo_pago') !== 'transferencia') {
                                        return null;
                                    }
                                    $nombre = $get('cuenta_bancaria_nombre');
                                    $numero = $get('cuenta_bancaria_numero');
                                    if (!$nombre && !$numero) {
                                        return null;
                                    }
                                    return new \Illuminate\Support\HtmlString(
                                        '<span class="text-sm font-semibold text-sky-700 dark:text-sky-400">' .
                                        ($nombre ? 'Titular: ' . e($nombre) . ' — ' : '') .
                                        ($numero ? 'Cuenta: ' . e($numero) : '') .
                                        '</span>'
                                    );
                                })
                                ->required(),

                            Hidden::make('tipo_pago')
                                ->default('alquiler'),

                            Hidden::make('cuenta_bancaria_nombre'),
                            Hidden::make('cuenta_bancaria_numero'),

                            Toggle::make('es_garantia')
                                ->label('Es garantía')
                                ->dehydrated(false)
                                ->reactive()
                                ->hint(function (callable $get) {
                                    $alquilerId = $get('id_alquiler');
                                    if (!$alquilerId || !$get('es_garantia')) return null;
                                    
                                    $alquiler = \App\Models\Alquiler::find($alquilerId);
                                    if (!$alquiler) return null;
                                    
                                    $total = (float) ($alquiler->deposito_garantia ?? 0);
                                    $pagada = (float) \App\Models\PagoAlquiler::where('id_alquiler', $alquilerId)
                                        ->where('tipo_pago', 'garantia')
                                        ->sum('monto_pagado');
                                    $deuda = max($total - $pagada, 0);
                                    
                                    if ($deuda <= 0) return null;
                                    
                                    return new \Illuminate\Support\HtmlString(
                                        '<span class="text-orange-600 font-bold">Deuda Garantía: S/ ' . number_format($deuda, 2) . '</span>'
                                    );
                                })
                                ->afterStateHydrated(function (callable $set, $record): void {
                                    $tipo = $record?->tipo_pago ?? 'alquiler';
                                    $set('tipo_pago', $tipo);
                                    $set('es_garantia', $tipo === 'garantia');
                                    $set('es_impuesto', $tipo === 'impuesto');
                                })
                                ->afterStateUpdated(function (callable $set, callable $get, $state): void {
                                    $set('tipo_pago', $state ? 'garantia' : 'alquiler');

                                    if (!$state) {
                                        return;
                                    }

                                    $set('es_impuesto', false);

                                    $fechaPago = $get('fecha_pago');
                                    if (!$fechaPago) {
                                        return;
                                    }

                                    $fecha = Carbon::parse($fechaPago);
                                    $set('mes_correspondiente', (int) $fecha->month);
                                    $set('ano_correspondiente', (int) $fecha->year);
                                }),

                            Toggle::make('es_impuesto')
                                ->label('Es impuesto')
                                ->dehydrated(false)
                                ->reactive()
                                ->visible(fn (callable $get) => (int) (\App\Models\Alquiler::find($get('id_alquiler'))?->tipo_alquiler ?? 0) === 1)
                                ->hint(function (callable $get) {
                                    $alquilerId = $get('id_alquiler');
                                    if (!$alquilerId || !$get('es_impuesto')) {
                                        return null;
                                    }

                                    $alquiler = \App\Models\Alquiler::find($alquilerId);
                                    if (!$alquiler) {
                                        return null;
                                    }

                                    $fechaMes = Carbon::createFromDate(
                                        (int) ($get('ano_correspondiente') ?? now()->year),
                                        (int) ($get('mes_correspondiente') ?? now()->month),
                                        1
                                    );

                                    $total = 0.0;
                                    if ((int) ($alquiler->tipo_alquiler ?? 0) === 1 && (bool) ($alquiler->aplica_impuesto_formal ?? false)) {
                                        $aplicaDesde = $alquiler->impuesto_aplica_desde
                                            ? \Carbon\Carbon::parse($alquiler->impuesto_aplica_desde)->startOfMonth()
                                            : null;
                                        if (!$aplicaDesde || $fechaMes->copy()->startOfMonth()->gte($aplicaDesde)) {
                                            $porcentaje = $alquiler->obtenerPorcentajeImpuestoParaMes($fechaMes);
                                            if ($porcentaje <= 0) {
                                                $porcentaje = (float) ($alquiler->porcentaje_impuesto_formal ?? 0);
                                            }
                                            if ($porcentaje > 0) {
                                                $precioMensual = $alquiler->obtenerPrecioMensualParaMes($fechaMes);
                                                $total = round(($precioMensual * $porcentaje) / 100, 2);
                                            }
                                        }
                                    }
                                    $pagado = (float) \App\Models\PagoAlquiler::where('id_alquiler', $alquilerId)
                                        ->where('tipo_pago', 'impuesto')
                                        ->where('mes_correspondiente', $fechaMes->month)
                                        ->where('ano_correspondiente', $fechaMes->year)
                                        ->sum('monto_pagado');
                                    $deuda = max($total - $pagado, 0);

                                    if ($total <= 0) {
                                        return 'No hay impuesto pendiente para el período seleccionado.';
                                    }

                                    if ($deuda <= 0) {
                                        return 'El impuesto del período seleccionado ya fue cubierto.';
                                    }

                                    return new \Illuminate\Support\HtmlString(
                                        '<span class="text-rose-600 font-bold">Pendiente de ' . ucfirst($fechaMes->locale('es')->translatedFormat('F Y')) . ': S/ ' . number_format($deuda, 2) . '</span>'
                                    );
                                })
                                ->afterStateHydrated(function (callable $set, $record): void {
                                    $tipo = $record?->tipo_pago ?? 'alquiler';
                                    $set('es_impuesto', $tipo === 'impuesto');
                                })
                                ->afterStateUpdated(function (callable $set, $state): void {
                                    $set('tipo_pago', $state ? 'impuesto' : 'alquiler');

                                    if (!$state) {
                                        return;
                                    }

                                    $set('es_garantia', false);
                                }),
                        ])->columns(2),

                    Section::make('Período Correspondiente')
                        ->schema([
                            Select::make('mes_correspondiente')
                                ->label('Mes')
                                ->options([
                                    1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo',
                                    4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
                                    7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre',
                                    10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'
                                ])
                                ->default(now()->month)
                                ->required(),

                            TextInput::make('ano_correspondiente')
                                ->label('Año')
                                ->numeric()
                                ->minValue(2020)
                                ->maxValue(2050)
                                ->default(now()->year)
                                ->required(),

                            TextInput::make('referencia_pago')
                                ->label(fn (callable $get) => $get('metodo_pago') === 'transferencia' ? 'Nro: Operacion' : 'Referencia/Número')
                                ->required(fn (callable $get) => $get('metodo_pago') === 'transferencia')
                                ->maxLength(100),
                        ])->columns(3),

                    Section::make('Información Adicional')
                        ->schema([
                            Textarea::make('observaciones')
                                ->maxLength(500)
                                ->rows(3)
                                ->columnSpanFull(),
                            /*
                            FileUpload::make('recibo_path')
                                ->label('Recibo/Comprobante')
                                ->acceptedFileTypes(['application/pdf', 'image/*'])
                                ->directory('recibos')
                                ->maxSize(5120) // 5MB
                                ->columnSpanFull(),
                                */


                            FileUpload::make('foto_1_path')
                                ->label('Foto 1')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/jpg'])
                                ->directory('pagos_alquiler/fotos')
                                ->maxSize(5120) // 5MB
                                ->image()
                                ->imageResizeMode('cover')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('1080'),

                            FileUpload::make('foto_2_path')
                                ->label('Foto 2')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/jpg'])
                                ->directory('pagos_alquiler/fotos')
                                ->maxSize(5120) // 5MB
                                ->image()
                                ->imageResizeMode('cover')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('1080'),

                            FileUpload::make('foto_3_path')
                                ->label('Foto 3')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/jpg'])
                                ->directory('pagos_alquiler/fotos')
                                ->maxSize(5120) // 5MB
                                ->image()
                                ->imageResizeMode('cover')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('1080'),
                        ])->columns(3),
                ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                /*
                TextColumn::make('id_pago_alquiler')
                    ->label('#')
                    ->sortable(),
*/
                TextColumn::make('alquiler.departamento.edificio.nombre')
                    ->label('Edificio')
                    ->searchable()
                    ->sortable()
                    ->default('Sin edificio'),

                TextColumn::make('alquiler.departamento.numero_departamento')
                    ->label('N° Dep.')
                    ->searchable()
                    ->sortable()
                    ->default('S/N'),

                TextColumn::make('alquiler.inquilino.nombre_completo')
                    ->label('Cliente')
                    ->searchable(['alquiler.inquilino.nombre', 'alquiler.inquilino.apellido'])
                    ->sortable()
                    ->default('Sin cliente'),

                TextColumn::make('usuarioRegistro.name')
                    ->label('Registrado por')
                    ->formatStateUsing(function ($record) {
                        if ($record->usuarioRegistro) {
                            return $record->usuarioRegistro->name ?? 'Usuario sin nombre';
                        }
                        return 'Sin usuario';
                    })
                    ->searchable(['usuarioRegistro.name'])
                    ->sortable()
                    ->default('Sin usuario'),

                TextColumn::make('fecha_pago')
                    ->label('Fecha Pago')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('monto_pagado')
                    ->label('Monto')
                    ->money('PEN', true)
                    ->sortable(),

                TextColumn::make('periodo')
                    ->label('Período')
                    ->getStateUsing(function ($record) {
                        $fecha = Carbon::createFromDate(
                            (int) $record->ano_correspondiente,
                            (int) $record->mes_correspondiente,
                            1
                        );

                        return ucfirst($fecha->locale('es')->translatedFormat('F Y'));
                    })
                    ->sortable(['ano_correspondiente', 'mes_correspondiente']),

                TextColumn::make('metodo_pago')
                    ->label('Método')
                    ->enum([
                        'efectivo' => 'Efectivo',
                        'Yape' => 'Yape',
                        'transferencia' => 'Transferencia',
                    ])
                    ->sortable(),

                BadgeColumn::make('tipo_pago')
                    ->label('Tipo')
                    ->enum([
                        'alquiler' => 'Alquiler',
                        'garantia' => 'Garantía',
                        'impuesto' => 'Impuesto',
                    ])
                    ->colors([
                        'primary' => 'alquiler',
                        'warning' => 'garantia',
                        'danger' => 'impuesto',
                    ])
                    ->sortable(),

                TextColumn::make('referencia_pago')
                    ->label('Referencia')
                    ->limit(20)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('cuenta_bancaria_numero')
                    ->label('Cuenta')
                    ->getStateUsing(function ($record) {
                        if (!$record->cuenta_bancaria_numero) {
                            return '';
                        }
                        return ($record->cuenta_bancaria_nombre ? $record->cuenta_bancaria_nombre . ' - ' : '') . $record->cuenta_bancaria_numero;
                    })
                    ->limit(30)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label('Registrado')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('tipo_pago')
                    ->label('Tipo')
                    ->options([
                        'alquiler' => 'Alquiler',
                        'garantia' => 'Garantía',
                        'impuesto' => 'Impuesto',
                    ]),

                SelectFilter::make('metodo_pago')
                    ->label('Método de Pago')
                    ->options([
                        'efectivo' => 'Efectivo',
                        'Yape' => 'Yape',
                        'transferencia' => 'Transferencia',
                    ]),

                Filter::make('fecha_pago')
                    ->form([
                        DatePicker::make('desde')
                            ->label('Desde'),
                        DatePicker::make('hasta')
                            ->label('Hasta'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['desde'],
                                fn (Builder $query, $date): Builder => $query->whereDate('fecha_pago', '>=', $date),
                            )
                            ->when(
                                $data['hasta'],
                                fn (Builder $query, $date): Builder => $query->whereDate('fecha_pago', '<=', $date),
                            );
                    }),

                Filter::make('mes_actual')
                    ->label('Mes Actual')
                    ->query(fn (Builder $query): Builder =>
                        $query->where('mes_correspondiente', now()->month)
                              ->where('ano_correspondiente', now()->year)
                    ),
            ])
            ->actions([
                Tables\Actions\Action::make('edit')
                    ->label('')
                    ->icon('heroicon-o-pencil-alt')
                    ->color('primary')
                    ->size('lg')
                    ->visible(fn ($record) => auth()->user()?->can('update', $record) ?? false)
                    ->action(function ($record, $livewire) {
                        if (method_exists($livewire, 'editarPagoDesdeListado')) {
                            $livewire->editarPagoDesdeListado((int) $record->id_pago_alquiler);
                            return;
                        }

                        session()->put('pagos_alquiler_return_url', static::getUrl('index'));
                        return redirect(static::getUrl('edit', ['record' => $record]));
                    })
                    ->extraAttributes([
                        'title' => 'Editar',
                        'class' => 'hover:bg-primary-50 rounded-full'
                    ]),

                Tables\Actions\Action::make('view_fotos')
                    ->label('')
                    ->icon('heroicon-o-eye')
                    ->color(fn($record) => ($record->foto_1_path || $record->foto_2_path || $record->foto_3_path) ? 'primary' : 'gray')
                    ->size('sm')
                    ->button()
                    ->visible(fn ($record) => auth()->user()?->can('view', $record) ?? false)
                    ->modalHeading('Fotos del Pago de Alquiler')
                    ->modalContent(function ($record) {
                        $fotos = collect([
                            ['path' => $record->foto_1_path, 'label' => 'Foto 1'],
                            ['path' => $record->foto_2_path, 'label' => 'Foto 2'],
                            ['path' => $record->foto_3_path, 'label' => 'Foto 3']
                        ])->filter(fn($foto) => !empty($foto['path']));

                        if ($fotos->isEmpty()) {
                            return new \Illuminate\Support\HtmlString('<div class="text-center py-8"><p class="text-gray-500 text-lg">No hay fotos disponibles para este pago</p></div>');
                        }

                        $html = '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">';

                        foreach ($fotos as $foto) {
                            $imageUrl = asset('storage/' . $foto['path']);
                            $label = $foto['label'];

                            $html .= <<<HTML
                                <div class="space-y-2">
                                    <p class="text-sm font-medium text-gray-700 text-center">{$label}</p>
                                    <div class="flex justify-center">
                                        <img src="{$imageUrl}"
                                            class="rounded-lg max-h-64 max-w-full object-contain cursor-pointer border shadow-sm"
                                            onclick="window.open(this.src, '_blank')"
                                            alt="{$label}">
                                    </div>
                                </div>
HTML;
                        }

                        $html .= '</div>';

                        return new \Illuminate\Support\HtmlString($html);
                    })
                    ->modalWidth('4xl')
                    ->modalButton('Cerrar')
                    ->action(function () {
                        // Acción vacía necesaria para el modal
                    })
                    ->tooltip(fn($record) => ($record->foto_1_path || $record->foto_2_path || $record->foto_3_path) ? 'Ver Fotos' : 'Sin fotos disponibles'),

                //Tables\Actions\ViewAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->requiresConfirmation()
                    ->modalHeading('Eliminar Pago Alquiler')
                    ->modalSubheading('¿Estás seguro de que deseas eliminar este pago de alquiler? Esta acción no se puede deshacer.')
                    ->modalButton('Sí, eliminar')
                    ->successNotificationTitle('Pago eliminado')
                    ->after(function (PagoAlquiler $record): void {
                        $record->loadMissing('ruta');
                        $rutaNombre = $record->ruta?->nombre_completo ?? $record->ruta?->nombre ?? ((string) ($record->id_ruta ?? '---'));
                        LogActividad::registrar(
                            'Pagos Alquiler',
                            'Eliminó el pago de alquiler por S/.' . number_format((float) $record->monto_pagado, 2) . ' del departamento ' . ($record->alquiler?->departamento?->numero_departamento ?? '---') . ' (Ruta: ' . $rutaNombre . ')',
                            [
                                'pago_id' => (int) $record->id_pago_alquiler,
                                'alquiler_id' => (int) $record->id_alquiler,
                                'ruta_id' => (int) ($record->id_ruta ?? 0),
                                'ruta_nombre' => $rutaNombre,
                                'departamento_numero' => $record->alquiler?->departamento?->numero_departamento ?? '---',
                                'edificio_nombre' => $record->alquiler?->departamento?->edificio?->nombre ?? 'Sin Edificio',
                                'inquilino_nombre' => $record->alquiler?->inquilino?->nombre_completo ?? 'Sin inquilino',
                                'monto_pagado' => (float) ($record->monto_pagado ?? 0),
                                'fecha_pago' => $record->fecha_pago ? $record->fecha_pago->format('Y-m-d') : null,
                                'mes_correspondiente' => (int) ($record->mes_correspondiente ?? 0),
                                'ano_correspondiente' => (int) ($record->ano_correspondiente ?? 0),
                            ]
                        );
                    })
                    ->visible(fn ($record) => auth()->user()?->can('delete', $record) ?? false),
            ])
            ->bulkActions([])
            ->defaultSort('fecha_pago', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPagosAlquilers::route('/'),
            'create' => Pages\CreatePagosAlquiler::route('/create'),
            'edit' => Pages\EditPagosAlquiler::route('/{record}/edit'),
        ];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['id_usuario_registro'] = Auth::id();
        // Asignar id_ruta SOLO desde la sesión, sin valor por defecto
        $rutaId = Session::get('selected_ruta_id');
        if (!$rutaId) {
            throw new \Exception('Debe seleccionar una Ruta antes de registrar pagos de alquiler.');
        }
        $data['id_ruta'] = $rutaId;
        return $data;
    }
    protected function getTableRecordsPerPageSelectOptions(): array
    {
        return [-1 => 'Todos', 10, 25, 50, 100];
    }

    protected function getDefaultTableRecordsPerPageSelectOption(): int
    {
        return 50;
    }
}
