<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AlquileresResource\Pages;
use App\Models\Alquiler;
use App\Models\PagoAlquiler;
use App\Models\Departamento;
use App\Models\ClienteAlquiler;
use Filament\Forms;
use Filament\Forms\Components\Card;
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
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class AlquileresResource extends Resource
{
    protected static ?string $model = Alquiler::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?int $navigationSort = 4;

    protected static function getNavigationLabel(): string
    {
        return __('Alquileres');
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
                    Section::make('Información del Alquiler')
                        ->schema([
                            Select::make('id_departamento')
                                ->label('Departamento')
                                ->options(function () {
                                    $rutaId = \Illuminate\Support\Facades\Session::get('selected_ruta_id');
                                    return Departamento::query()
                                        ->with(['edificio', 'estado'])
                                        ->where(function ($query) use ($rutaId) {
                                            $query->whereHas('estado', function ($q) {
                                                $q->where('nombre', 'Disponible');
                                            })
                                            ->where('activo', true)
                                            ->when($rutaId, fn ($q) => $q->where('id_ruta', $rutaId));
                                        })
                                        ->when(request()->route('record'), function ($query) {
                                            $alquiler = Alquiler::find(request()->route('record'));
                                            if ($alquiler?->id_departamento) {
                                                $query->orWhere('id_departamento', $alquiler->id_departamento);
                                            }
                                        })
                                        ->get()
                                        ->mapWithKeys(fn($d) => [
                                            $d->id_departamento =>
                                            ($d->edificio ? $d->edificio->nombre : 'Sin Edificio') . ' - Depto. ' . $d->numero_departamento . ' (Piso ' . $d->piso . ')'
                                        ]);
                                })
                                ->required()
                                ->searchable()
                                ->preload(),

                            Select::make('id_cliente_alquiler')
                                ->label('Inquilino')
                                ->options(function () {
                                    $rutaId = \Illuminate\Support\Facades\Session::get('selected_ruta_id');
                                    $disponibles = ClienteAlquiler::disponibles()
                                        ->when($rutaId, fn ($q) => $q->deRuta($rutaId));

                                    return ClienteAlquiler::query()
                                        ->where(function ($q) use ($disponibles) {
                                            $q->whereIn('id_cliente_alquiler', $disponibles->select('id_cliente_alquiler'));
                                        })
                                        ->when(request()->route('record'), function ($q) {
                                            $alquiler = Alquiler::find(request()->route('record'));
                                            if ($alquiler?->id_cliente_alquiler) {
                                                $q->orWhere('id_cliente_alquiler', $alquiler->id_cliente_alquiler);
                                            }
                                        })
                                        ->orderBy('nombre')
                                        ->get()
                                        ->mapWithKeys(fn ($c) => [$c->id_cliente_alquiler => $c->nombre_completo]);
                                })
                                ->required()
                                ->searchable()
                                ->preload()
                                ->helperText('Solo se muestran clientes que no tienen alquileres activos'),

                            Select::make('tipo_alquiler')
                                ->label('Tipo de Alquiler')
                                ->options([
                                    1 => 'Formal',
                                    0 => 'No formal',
                                ])
                                ->default(1)
                                ->reactive()
                                ->afterStateUpdated(function (callable $set, $state): void {
                                    $esFormal = (int) ($state ?? 0) === 1;
                                    $set('aplica_impuesto_formal', $esFormal);
                                    $set('porcentaje_impuesto_formal', $esFormal ? 5 : 0);
                                })
                                ->placeholder('---'),

                            Select::make('estado_alquiler')
                                ->label('Estado del Alquiler')
                                ->options([
                                    'activo' => 'Activo',
                                    'finalizado' => 'Finalizado',
                                    'suspendido' => 'Suspendido'
                                ])
                                ->default('activo')
                                ->required(),

                                Toggle::make('aplica_impuesto_formal')
                                ->label('Aplicar impuesto formal')
                                ->default(true)
                                ->visible(fn (callable $get) => (int) ($get('tipo_alquiler') ?? 0) === 1)
                                ->helperText('Activa el impuesto del alquiler formal.'),

                            TextInput::make('porcentaje_impuesto_formal')
                                ->label('Impuesto Formal (%)')
                                ->numeric()
                                ->step(0.01)
                                ->minValue(0)
                                ->default(5)
                                ->visible(fn (callable $get) => (int) ($get('tipo_alquiler') ?? 0) === 1)
                                ->required(fn (callable $get) => (int) ($get('tipo_alquiler') ?? 0) === 1 && (bool) ($get('aplica_impuesto_formal') ?? false)),

                                
                                FileUpload::make('documento_formal_path')
                                ->label('Documento Formal (PDF o imagen)')
                                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/jpg', 'image/webp'])
                                ->directory('alquileres/documentos-formales')
                                ->maxSize(10240) // 10MB
                                ->helperText('Se muestra solo si el alquiler es formal. Puedes subir un PDF o una imagen del documento formal.')
                                ->visible(fn (callable $get) => (int) ($get('tipo_alquiler') ?? 0) === 1)
                                ->columnSpanFull(),

                        ])->columns(2),

                    Section::make('Fechas y Pagos')
                        ->schema([
                            DatePicker::make('fecha_inicio')
                                ->label('Fecha de Inicio')
                                ->required()
                                ->default(now()),

                            /*
                            DatePicker::make('fecha_fin')
                                ->label('Fecha de Fin')
                                ->after('fecha_inicio'),
                            */

                            TextInput::make('precio_mensual')
                                ->label('Precio Mensual')
                                ->numeric()
                                ->step(0.01)
                                ->minValue(0)
                                ->required(),
                               // ->prefix('$'),

                            TextInput::make('deposito_garantia')
                                ->label('Depósito de Garantía')
                                ->numeric()
                                ->step(0.01)
                                ->minValue(0),
                               // ->prefix('$'),

                            /*
                            DatePicker::make('fecha_proximo_pago')
                                ->label('Fecha Próximo Pago')
                                ->required()
                                ->default(now()->addMonth()),
                            */

                            TextInput::make('impuesto_aplica_desde')
                                ->label('Aplicar impuesto desde')
                                ->type('month')
                                ->helperText('Elige el mes desde el que aplica.')
                                ->visible(fn (callable $get) => (int) ($get('tipo_alquiler') ?? 0) === 1 && (bool) ($get('aplica_impuesto_formal') ?? false)),

                            \Filament\Forms\Components\Grid::make(2)
                                ->schema([
                                    TextInput::make('vigencia_cambios_desde')
                                        ->label('Mes de aplicación')
                                        ->type('month')
                                        ->dehydrated(false)
                                        ->helperText('Desde este mes en adelante')
                                        ->visible(fn ($record) => $record !== null),

                                    Toggle::make('vigencia_solo_mes')
                                        ->label('Solo este mes')
                                        ->dehydrated(false)
                                        ->helperText('Solo ese mes')
                                        ->visible(fn ($record) => $record !== null),
                                ]),

                            /*
                            TextInput::make('dia_pago')
                                ->label('Día de Pago del Mes')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(31)
                                ->default(1)
                                ->required(),
                                */
                        ])->columns(2),

                    Section::make('Abono de Garantía')
                        ->schema([
                            Toggle::make('registrar_abono_garantia')
                                ->label('Registrar abono de garantía ahora')
                                ->dehydrated(false)
                                ->reactive()
                                ->columnSpanFull()
                                ->visible(fn ($record) => $record === null),

                            TextInput::make('garantia_monto_pagado')
                                ->label('Monto Pagado (Garantía)')
                                ->numeric()
                                ->step(0.01)
                                ->minValue(0)
                                ->dehydrated(false)
                                ->required(fn (callable $get) => (bool) $get('registrar_abono_garantia'))
                                ->visible(fn (callable $get) => (bool) $get('registrar_abono_garantia')),

                            Select::make('garantia_metodo_pago')
                                ->label('Método de Pago (Garantía)')
                                ->options([
                                    'efectivo' => 'Efectivo',
                                    'Yape' => 'Yape',
                                ])
                                ->dehydrated(false)
                                ->required(fn (callable $get) => (bool) $get('registrar_abono_garantia'))
                                ->visible(fn (callable $get) => (bool) $get('registrar_abono_garantia')),
                        ])
                        ->columns(2)
                        ->visible(fn ($record) => $record === null),

                    Section::make('Información Adicional')
                        ->schema([
                            Textarea::make('observaciones')
                                ->maxLength(1000)
                                ->rows(3)
                                ->columnSpanFull(),

                            FileUpload::make('contrato_path')
                                ->label('Contrato (PDF)')
                                ->acceptedFileTypes(['application/pdf'])
                                ->directory('contratos')
                                ->maxSize(10240) // 10MB
                                ->columnSpanFull(),
                        ])->columns(1),

                    Section::make('Multimedia del Alquiler')
                        ->schema([
                            FileUpload::make('imagen_1_path')
                                ->label('Foto 1')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/jpg'])
                                ->directory('alquileres/imagenes')
                                ->maxSize(5120) // 5MB
                                ->image()
                                ->panelLayout('compact')
                                ->imagePreviewHeight('160')
                                ->imageResizeMode('cover')
                                ->imageCropAspectRatio('16:9')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('1080')
                                ->helperText('Sube una foto clara del alquiler.')
                                ->extraAttributes([
                                    'class' => 'rounded-xl border border-gray-200 bg-gray-50 p-3',
                                ]),

                            FileUpload::make('imagen_2_path')
                                ->label('Foto 2')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/jpg'])
                                ->directory('alquileres/imagenes')
                                ->maxSize(5120) // 5MB
                                ->image()
                                ->panelLayout('compact')
                                ->imagePreviewHeight('160')
                                ->imageResizeMode('cover')
                                ->imageCropAspectRatio('16:9')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('1080')
                                ->helperText('Puedes agregar otro angulo del ambiente.')
                                ->extraAttributes([
                                    'class' => 'rounded-xl border border-gray-200 bg-gray-50 p-3',
                                ]),

                            FileUpload::make('imagen_3_path')
                                ->label('Foto 3')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/jpg'])
                                ->directory('alquileres/imagenes')
                                ->maxSize(5120) // 5MB
                                ->image()
                                ->panelLayout('compact')
                                ->imagePreviewHeight('160')
                                ->imageResizeMode('cover')
                                ->imageCropAspectRatio('16:9')
                                ->imageResizeTargetWidth('1920')
                                ->imageResizeTargetHeight('1080')
                                ->helperText('Opcional para completar la galeria.')
                                ->extraAttributes([
                                    'class' => 'rounded-xl border border-gray-200 bg-gray-50 p-3',
                                ]),

                            FileUpload::make('video_path')
                                ->label('Video')
                                ->acceptedFileTypes(['video/mp4', 'video/webm', 'video/quicktime'])
                                ->directory('alquileres/videos')
                                ->maxSize(51200) // 50MB
                                ->panelLayout('compact')
                                ->extraAttributes([
                                    'class' => 'max-w-lg rounded-xl border border-blue-100 bg-blue-50 p-3',
                                ])
                                ->helperText('Puede subir 1 video del alquiler. Duracion maxima permitida: 1 minuto. Formatos: MP4, WEBM o MOV.')
                                ->extraInputAttributes([
                                    'accept' => 'video/mp4,video/webm,video/quicktime',
                                    'x-on:change' => <<<'JS'
                                    const file = $event.target.files?.[0];
                                    if (!file) {
                                        return;
                                    }
                                    const video = document.createElement('video');
                                    video.preload = 'metadata';
                                    video.onloadedmetadata = () => {
                                        URL.revokeObjectURL(video.src);
                                        if (video.duration > 60) {
                                            alert('El video debe durar como maximo 1 minuto.');
                                            $event.target.value = '';
                                        }
                                    };
                                    video.src = URL.createObjectURL(file);
                                    JS,
                                ])
                                ->columnSpanFull(),
                        ])->columns(3)
                        ->description('Sube hasta 3 fotos y 1 video corto para mostrar mejor el alquiler.'),
                ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                /*
                TextColumn::make('id_alquiler')
                    ->label('#')
                    ->sortable(),
                    */

                TextColumn::make('departamento.edificio.nombre')
                    ->label('Edificio')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('departamento.numero_departamento')
                    ->label('N° Dep.')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('inquilino.nombre_completo')
                    ->label('Inquilino')
                    ->searchable(['inquilino.nombre', 'inquilino.apellido'])
                    ->sortable()
                    ->url(fn ($record) => url("/departamentos/{$record->id_departamento}/historial?alquilerId={$record->id_alquiler}"))
                    ->openUrlInNewTab(false)
                    ->color('primary')
                    ->tooltip('Ver historial del departamento'),

                TextColumn::make('fecha_inicio')
                    ->label('Inicio')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('precio_mensual')
                    ->label('Precio')
                    ->money('PEN', true)
                    ->sortable(),

                TextColumn::make('fecha_proximo_pago')
                    ->label('Próximo Pago')
                    ->date('d/m/Y')
                    ->sortable()
                    ->color(fn($record) => $record->fecha_proximo_pago < Carbon::now() ? 'danger' : 'success'),

                TextColumn::make('dias_atraso')
                    ->label('Días Atraso')
                    ->getStateUsing(fn($record) => $record->dias_atraso)
                    ->color(fn($record) => $record->dias_atraso > 0 ? 'danger' : 'success'),
                 BadgeColumn::make('tipo_alquiler')
                    ->label('Tipo')
                    ->getStateUsing(function ($record) {
                        $value = $record->tipo_alquiler;
                        if ($value === null) {
                            return 'sin';
                        }

                        return ((int) $value) === 1 ? 'formal' : 'no_formal';
                    })
                    ->enum([
                        'formal' => 'Formal',
                        'no_formal' => 'No formal',
                        'sin' => '---',
                    ])
                    ->colors([
                        'success' => 'formal',
                        'warning' => 'no_formal',
                        'secondary' => 'sin',
                    ]),
                BadgeColumn::make('estado_alquiler')
                    ->label('Estado')
                    ->enum([
                        'activo' => 'Activo',
                        'finalizado' => 'Finalizado',
                        'suspendido' => 'Suspendido'
                    ])
                    ->colors([
                        'success' => 'activo',
                        'danger' => 'finalizado',
                        'warning' => 'suspendido'
                    ]),


            ])
            ->filters([
                SelectFilter::make('estado_alquiler')
                    ->label('Estado')
                    ->options([
                        'activo' => 'Activos',
                        'finalizado' => 'Finalizados',
                        'suspendido' => 'Suspendidos'
                    ]),

                Filter::make('vencidos')
                    ->label('Pagos Vencidos')
                    ->query(fn (Builder $query): Builder => $query->where('fecha_proximo_pago', '<', Carbon::now())),

                Filter::make('activos')
                    ->label('Solo Activos')
                    ->query(fn (Builder $query): Builder => $query->where('estado_alquiler', 'activo')),
            ])
            ->actions([
                Tables\Actions\Action::make('edit')
                    ->label('')
                    ->icon('heroicon-o-pencil-alt')
                    ->color('primary')
                    ->size('lg')
                    ->action(function ($record, $livewire) {
                        if (method_exists($livewire, 'editarAlquilerDesdeListado')) {
                            $livewire->editarAlquilerDesdeListado((int) $record->id_alquiler);
                            return;
                        }

                        return redirect(static::getUrl('edit', ['record' => $record]));
                    })
                    ->extraAttributes([
                        'title' => 'Editar',
                        'class' => 'hover:bg-primary-50 rounded-full'
                    ])
                    ->visible(function ($record) {
                        if (!(auth()->user()?->can('Actualizar Alquiler') ?? false)) {
                            return false;
                        }

                        if (!$record->esUltimoDelDepartamento()) {
                            return false;
                        }

                        return !$record->tieneOtroActivoEnDepartamento();
                    }),

                Tables\Actions\Action::make('edit_denegado')
                    ->label('')
                    ->icon('heroicon-o-pencil-alt')
                    ->color('secondary')
                    ->size('lg')
                    ->extraAttributes([
                        'title' => 'Editar',
                        'class' => 'hover:bg-gray-50 rounded-full'
                    ])
                    ->action(function ($record) {
                        $mensaje = !$record->esUltimoDelDepartamento()
                            ? 'Solo se puede editar el ultimo alquiler del departamento.'
                            : 'No se puede editar este alquiler porque el departamento ya tiene otro alquiler activo.';

                        Notification::make()
                            ->title('No se puede editar este alquiler')
                            ->body($mensaje)
                            ->danger()
                            ->send();
                    })
                    ->visible(function ($record) {
                        if (!(auth()->user()?->can('Actualizar Alquiler') ?? false)) {
                            return false;
                        }

                        return !$record->esUltimoDelDepartamento()
                            || $record->tieneOtroActivoEnDepartamento();
                    }),

                Tables\Actions\DeleteAction::make()
                    ->label('')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->size('lg')
                    ->extraAttributes([
                        'title' => 'Borrar',
                        'class' => 'hover:bg-danger-50 rounded-full'
                    ])
                    ->visible(function ($record) {
                        if (!(auth()->user()?->can('Eliminar Alquiler') ?? false)) {
                            return false;
                        }

                        if (($record->estado_alquiler ?? null) === 'finalizado') {
                            return false;
                        }

                        static $cache = [];
                        $key = (int) $record->id_alquiler;
                        if (!array_key_exists($key, $cache)) {
                            $tieneOtroActivo = Alquiler::query()
                                ->where('id_departamento', $record->id_departamento)
                                ->where('estado_alquiler', 'activo')
                                ->where('id_alquiler', '!=', $record->id_alquiler)
                                ->exists();

                            $tienePagos = PagoAlquiler::query()
                                ->where('id_alquiler', $record->id_alquiler)
                                ->exists();

                            $cache[$key] = !$tieneOtroActivo && !$tienePagos;
                        }

                        return (bool) $cache[$key];
                    }),

                Tables\Actions\Action::make('delete_denegado')
                    ->label('')
                    ->icon('heroicon-o-trash')
                    ->color('secondary')
                    ->size('lg')
                    ->extraAttributes([
                        'title' => 'Borrar',
                        'class' => 'hover:bg-gray-50 rounded-full'
                    ])
                    ->action(function ($record) {
                        $tienePagos = PagoAlquiler::query()
                            ->where('id_alquiler', $record->id_alquiler)
                            ->exists();

                        $mensaje = $tienePagos
                            ? 'Debe eliminar los abonos primero para poder eliminar el alquiler.'
                            : 'Este alquiler no se puede eliminar porque está finalizado o el departamento ya tiene otro alquiler activo.';

                        Notification::make()
                            ->title('No se puede eliminar este alquiler')
                            ->body($mensaje)
                            ->danger()
                            ->send();
                    })
                    ->visible(function ($record) {
                        if (!(auth()->user()?->can('Eliminar Alquiler') ?? false)) {
                            return false;
                        }

                        if (($record->estado_alquiler ?? null) === 'finalizado') {
                            return true;
                        }

                        return false;
                    }),

                Tables\Actions\Action::make('delete_denegado_otros')
                    ->label('')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->size('lg')
                    ->extraAttributes([
                        'title' => 'Borrar',
                        'class' => 'hover:bg-danger-50 rounded-full'
                    ])
                    ->action(function ($record) {
                        $tienePagos = PagoAlquiler::query()
                            ->where('id_alquiler', $record->id_alquiler)
                            ->exists();

                        $mensaje = $tienePagos
                            ? 'Debe eliminar los abonos primero para poder eliminar el alquiler.'
                            : 'Este alquiler no se puede eliminar porque el departamento ya tiene otro alquiler activo.';

                        Notification::make()
                            ->title('No se puede eliminar este alquiler')
                            ->body($mensaje)
                            ->danger()
                            ->send();
                    })
                    ->visible(function ($record) {
                        if (!(auth()->user()?->can('Eliminar Alquiler') ?? false)) {
                            return false;
                        }

                        if (($record->estado_alquiler ?? null) === 'finalizado') {
                            return false;
                        }

                        static $cache = [];
                        $key = (int) $record->id_alquiler;
                        if (!array_key_exists($key, $cache)) {
                            $tieneOtroActivo = Alquiler::query()
                                ->where('id_departamento', $record->id_departamento)
                                ->where('estado_alquiler', 'activo')
                                ->where('id_alquiler', '!=', $record->id_alquiler)
                                ->exists();

                            $tienePagos = PagoAlquiler::query()
                                ->where('id_alquiler', $record->id_alquiler)
                                ->exists();

                            $cache[$key] = $tieneOtroActivo || $tienePagos;
                        }

                        return (bool) $cache[$key];
                    }),
                // Tables\Actions\ViewAction::make(), // Comentado para ocultar el botón View

                Tables\Actions\Action::make('view_documento')
                    ->label('')
                    ->icon('heroicon-o-document-text')
                    ->color(fn ($record) => $record->documento_formal_path ? 'primary' : 'gray')
                    ->size('sm')
                    ->button()
                    ->modalHeading('Documento Formal')
                    ->modalContent(function ($record) {
                        if (empty($record->documento_formal_path)) {
                            return new HtmlString('<p class="text-center text-gray-500">No hay documento formal registrado</p>');
                        }

                        $documentUrl = asset('storage/' . $record->documento_formal_path);

                        if ($record->documentoFormalEsImagen()) {
                            return new HtmlString(
                                '<div class="space-y-3">'
                                . '<p class="text-sm text-gray-500">Documento registrado como imagen.</p>'
                                . '<div class="flex justify-center">'
                                . '<img src="' . $documentUrl . '" class="rounded-lg max-h-[70vh] max-w-full object-contain border shadow-sm" alt="Documento formal">'
                                . '</div>'
                                . '<div class="flex justify-center">'
                                . '<a href="' . $documentUrl . '" target="_blank" class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">Abrir imagen</a>'
                                . '</div>'
                                . '</div>'
                            );
                        }

                        return new HtmlString(
                            '<div class="space-y-3">'
                            . '<p class="text-sm text-gray-500">Documento registrado como PDF.</p>'
                            . '<div class="overflow-hidden rounded-lg border">'
                            . '<iframe src="' . $documentUrl . '" class="h-[70vh] w-full" title="Documento formal"></iframe>'
                            . '</div>'
                            . '<div class="flex justify-center">'
                            . '<a href="' . $documentUrl . '" target="_blank" class="inline-flex items-center rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">Abrir PDF</a>'
                            . '</div>'
                            . '</div>'
                        );
                    })
                    ->modalWidth('5xl')
                    ->modalButton('Cerrar')
                    ->action(function () {
                        // El contenido se muestra en modal.
                    })
                    ->tooltip('Ver Documento Formal'),

                Tables\Actions\Action::make('view_imagenes')
                    ->label('')
                    ->icon('heroicon-o-eye')
                    ->color(fn($record) => ($record->imagen_1_path || $record->imagen_2_path || $record->imagen_3_path) ? 'primary' : 'gray')
                    ->size('sm')
                    ->button()
                    ->modalHeading('Imágenes del Alquiler')
                    ->modalContent(function ($record) {
                        $imagenes = collect([
                            ['path' => $record->imagen_1_path, 'label' => 'Imagen 1'],
                            ['path' => $record->imagen_2_path, 'label' => 'Imagen 2'],
                            ['path' => $record->imagen_3_path, 'label' => 'Imagen 3']
                        ])->filter(fn($img) => !empty($img['path']));

                        if ($imagenes->isEmpty()) {
                            return new \Illuminate\Support\HtmlString('<p class="text-center text-gray-500">No hay imágenes disponibles</p>');
                        }

                        $html = '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">';

                        foreach ($imagenes as $imagen) {
                            $imageUrl = asset('storage/' . $imagen['path']);
                            $label = $imagen['label'];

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
                    ->tooltip('Ver Imágenes'),
            ])
            ->bulkActions([
                // Deshabilitado temporalmente para evitar problemas de selección
                // Tables\Actions\DeleteBulkAction::make(),
            ])
            ->defaultSort('fecha_proximo_pago', 'asc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListAlquileres::route('/'),
            'create' => Pages\CreateAlquileres::route('/create'),
            'edit' => Pages\EditAlquileres::route('/{record}/edit'),
        ];
    }
    // REMOVER ESTAS LÍNEAS:
    // protected function mutateFormDataBeforeCreate(array $data): array
    // {
    //     $data['id_usuario_creador'] = Auth::id();
    //     return $data;
    // }
}
