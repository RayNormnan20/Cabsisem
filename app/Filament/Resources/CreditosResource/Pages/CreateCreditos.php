<?php

namespace App\Filament\Resources\CreditosResource\Pages;

use App\Filament\Resources\CreditosResource;
use App\Helpers\FechaHelper;
use App\Models\Concepto;
use App\Models\Creditos;
use App\Models\LogActividad;
use App\Models\Ruta;
use App\Models\TipoPago;
use App\Models\YapeCliente;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class CreateCreditos extends CreateRecord
{
    public ?int $currentRutaId = null;

    protected static string $resource = CreditosResource::class;

    public function mount(): void
    {
        parent::mount();

        $this->currentRutaId = Session::get('selected_ruta_id');
        if ($this->currentRutaId) {
            $ruta = Ruta::find((int) $this->currentRutaId);
            if ($ruta && $ruta->estaCerradaParaRegistrar()) {
                Notification::make()
                    ->title('Ruta cerrada')
                    ->body('No se puede registrar un crédito cuando la ruta está cerrada.')
                    ->danger()
                    ->send();

                $this->redirect($this->getResource()::getUrl('index'));
                return;
            }
        }
    }

    public function create(bool $another = false): void
    {
        $this->authorizeAccess();

        try {
            DB::transaction(function (): void {
                $this->callHook('beforeValidate');

                $data = $this->form->getState();

                $this->callHook('afterValidate');

                $data = $this->mutateFormDataBeforeCreate($data);

                $this->callHook('beforeCreate');

                $this->record = $this->handleRecordCreation($data);

                $this->form->model($this->record)->saveRelationships();

                $this->callHook('afterCreate');
            });
        } catch (\Filament\Support\Exceptions\Halt $exception) {
            $this->record = null;

            return;
        } catch (\Throwable $e) {
            $this->record = null;

            \Filament\Notifications\Notification::make()
                ->title('Error al crear el crédito')
                ->body('No se pudo completar el registro del crédito y su detalle de entrega. Intente nuevamente.')
                ->danger()
                ->duration(7000)
                ->send();

            return;
        }

        $this->getCreatedNotification()?->send();

        if ($another) {
            $this->form->model($this->record::class);
            $this->record = null;

            $this->fillForm();

            return;
        }

        $this->redirect($this->getRedirectUrl());
    }

    protected function validateCreditSum(array $data): void
    {
        // Debug adicional: mostrar estructura completa
        file_put_contents(storage_path('logs/debug_credito.json'), json_encode($data, JSON_PRETTY_PRINT));
        $valorCredito = (float) ($data['valor_credito'] ?? 0);
        // Verificar diferentes posibles nombres del campo
        $conceptos = $data['conceptosCredito'] ?? $data['conceptos_credito'] ?? $data['conceptos'] ?? [];

        $sumaConceptos = 0;
        foreach ($conceptos as $index => $concepto) {
            $monto = (float) ($concepto['monto'] ?? 0);
            $sumaConceptos += $monto;
        }
        $diferencia = abs($sumaConceptos - $valorCredito);
        if ($diferencia > 0.01) {
            if ($sumaConceptos < $valorCredito) {
                \Filament\Notifications\Notification::make()
                    ->title('Error de Validación')
                    ->body("La suma de los montos (S/ {$sumaConceptos}) es menor al valor del crédito (S/ {$valorCredito}). Diferencia: S/ ".number_format($valorCredito - $sumaConceptos, 2))
                    ->danger()
                    ->duration(5000)
                    ->send();
                $this->halt();
            } else {
                \Filament\Notifications\Notification::make()
                    ->title('Error de Validación')
                    ->body("La suma de los montos (S/ {$sumaConceptos}) es mayor al valor del crédito (S/ {$valorCredito}). Diferencia: S/ ".number_format($sumaConceptos - $valorCredito, 2))
                    ->danger()
                    ->duration(5000)
                    ->send();
                $this->halt();
            }
        }
    }

    protected function validateCreditSumBeforeCreate(array $data): void
    {
        // Debug adicional: mostrar estructura completa
        file_put_contents(storage_path('logs/debug_credito_create.json'), json_encode($data, JSON_PRETTY_PRINT));
        $valorCredito = (float) ($data['valor_credito'] ?? 0);

        // Verificar diferentes posibles nombres del campo
        $conceptos = $data['conceptosCredito'] ?? $data['conceptos_credito'] ?? $data['conceptos'] ?? [];
        $sumaConceptos = 0;
        foreach ($conceptos as $index => $concepto) {
            $monto = (float) ($concepto['monto'] ?? 0);
            $sumaConceptos += $monto;
        }
        $diferencia = abs($sumaConceptos - $valorCredito);
        if ($diferencia > 0.01) {
            if ($sumaConceptos < $valorCredito) {
                \Filament\Notifications\Notification::make()
                ->title('Error de Validación')
                ->body("La suma de los montos es menor al valor del crédito (S/ {$valorCredito}). Diferencia: S/ ".number_format($valorCredito - $sumaConceptos, 2))
                ->danger()->duration(5000)->send();
                $this->halt();
            } else {
                \Filament\Notifications\Notification::make()
                ->title('Error de Validación')->body("La suma de los montos (S/ {$sumaConceptos}) es mayor al valor del crédito (S/ {$valorCredito}). Diferencia: S/ ".number_format($sumaConceptos - $valorCredito, 2))
                ->danger()
                ->duration(5000)
                ->send();
                $this->halt();
            }
        }
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Primero ejecutar la validación de suma de conceptos
        $this->validateCreditSumBeforeCreate($data);

        // BLOQUEAR creación si el cliente tiene créditos con saldo pendiente
        try {
            $clienteId = $data['id_cliente'] ?? null;
            if ($clienteId) {
                $creditosPendientes = Creditos::where('id_cliente', $clienteId)
                    ->where('saldo_actual', '>', 0)
                    ->get();

                if ($creditosPendientes->count() > 0) {
                    $detalles = $creditosPendientes->map(function ($c) {
                        $fecha = optional($c->fecha_credito)->format('d/m/Y');
                        $saldo = number_format((float) $c->saldo_actual, 2);

                        return "ID {$c->id_credito} - Fecha {$fecha} - Saldo S/ {$saldo}";
                    })->implode("\n");

                    \Filament\Notifications\Notification::make()
                        ->title('No se puede crear el crédito')
                        ->body("El cliente tiene créditos con saldo pendiente.\n\n".$detalles."\n\nDebe cancelar o renovar antes de crear uno nuevo.")
                        ->danger()
                        ->duration(7000)
                        ->send();
                    $this->halt();
                }
            }
        } catch (\Filament\Support\Exceptions\Halt $e) {
            // No capturar el Halt: re-lanzar para evitar doble notificación
            throw $e;
        } catch (\Throwable $e) {
            // Si falla la validación por algún motivo, preferimos detener la creación para evitar inconsistencias
            \Filament\Notifications\Notification::make()
                ->title('Error de validación de saldo')
                ->body('Ocurrió un problema verificando saldos del cliente. Intente nuevamente.')
                ->danger()
                ->duration(5000)
                ->send();
            $this->halt();
        }

        // Validación estricta de distribución Yape cuando hay múltiples nombres
        $this->validateYapeDistributionStrict($data);

        $tipoCredito = $data['es_adicional'] ?? false;

        if ($tipoCredito) {
            if (empty($data['valor_credito']) || empty($data['porcentaje_interes'])) {
                throw new \Exception('Para créditos adicionales, el valor del crédito y la cuota diaria son obligatorios.');
            }
        } else {
            if (
                empty($data['valor_credito']) || empty($data['porcentaje_interes']) ||
                empty($data['dias_plazo']) || empty($data['forma_pago'])
            ) {
                throw new \Exception('Todos los campos requeridos deben estar completos.');
            }
        }

        if ($tipoCredito) {
            $cuotaDiaria = (float) $data['porcentaje_interes'];
            $valorCredito = (float) $data['valor_credito'];

            $data['saldo_actual'] = $valorCredito;
            $data['porcentaje_interes'] = $cuotaDiaria;

            $data['dias_plazo'] = 0; // no aplica
            $data['numero_cuotas'] = 0; // no aplica
            $data['valor_cuota'] = 0; // no aplica
            $data['es_adicional'] = true;

            // Para créditos adicionales, el saldo inicial es igual al valor del crédito (sin interés)
            $data['saldo_actual'] = (float) $data['valor_credito'];

            // Proximo día laborable desde mañana
            $data['fecha_proximo_pago'] = FechaHelper::siguienteDiaLaborable(
                Carbon::parse($data['fecha_credito'])->addDay()
            )->format('Y-m-d');

            $data['fecha_vencimiento'] = Carbon::parse('2099-12-31');

            $data['forma_pago'] = TipoPago::where('nombre', 'Diario')->value('id_forma_pago');

            $conceptoAdicional = Concepto::where('nombre', 'Adicional')->first();

            if (! $conceptoAdicional) {
                throw new \Exception('El concepto "Adicional" no existe en la tabla de conceptos.');
            }

            $data['id_concepto'] = $conceptoAdicional->id;
        } else {
            $valorCredito = (float) $data['valor_credito'];
            $porcentaje = (float) $data['porcentaje_interes'];
            $dias = (int) $data['dias_plazo'];
            $formaPago = TipoPago::find($data['forma_pago'])->nombre;

            $data['es_adicional'] = false;

            // Calcular valor total con interés
            $valorTotal = $valorCredito * (1 + ($porcentaje / 100));
            $data['saldo_actual'] = $valorTotal;

            // Calcular número de cuotas
            switch (strtolower($formaPago)) {
                case 'diario':
                    $numeroCuotas = $dias;
                    break;
                case 'semanal':
                    $numeroCuotas = ceil($dias / 7);
                    break;
                case 'quincenal':
                    $numeroCuotas = ceil($dias / 15);
                    break;
                case 'mensual':
                    $numeroCuotas = ceil($dias / 30);
                    break;
                default:
                    $numeroCuotas = $dias;
            }

            $numeroCuotas = max(1, $numeroCuotas);

            $data['valor_cuota'] = $valorTotal / $numeroCuotas;
            $data['numero_cuotas'] = $numeroCuotas;

            $fechaCredito = Carbon::parse($data['fecha_credito']);
            $data['fecha_vencimiento'] = $fechaCredito->copy()->addDays($dias)->format('Y-m-d');

            // Calcular próxima fecha de pago
            switch (strtolower($formaPago)) {
                case 'diario':
                    $next = $fechaCredito->addDay();
                    break;
                case 'semanal':
                    $next = $fechaCredito->addWeek();
                    break;
                case 'quincenal':
                    $next = $fechaCredito->addDays(15);
                    break;
                case 'mensual':
                    $next = $fechaCredito->addMonth();
                    break;
                default:
                    $next = $fechaCredito->addDay();
            }

            $data['fecha_proximo_pago'] = $next->format('Y-m-d');

            $concepto = Concepto::where('nombre', 'Desembolso')->first();

            if (! $concepto) {
                throw new \Exception('El concepto "Desembolso" no existe en la tabla de conceptos.');
            }

            $data['id_concepto'] = $concepto->id;
        }

        $this->currentRutaId = Session::get('selected_ruta_id');
        if (! $this->currentRutaId) {
            throw new \Exception('El usuario no tiene una ruta asignada.');
        }

        $ruta = Ruta::find((int) $this->currentRutaId);
        if ($ruta && $ruta->estaCerradaParaRegistrar()) {
            Notification::make()
                ->title('Ruta cerrada')
                ->body('No se puede registrar un crédito cuando la ruta está cerrada.')
                ->danger()
                ->send();
            $this->halt();
        }

        $data['id_ruta'] = $this->currentRutaId;

        return $data;
    }

    protected function validateYapeDistributionStrict(array $data): void
    {
        // Detectar nombres seleccionados según tipo de crédito
        $nombresSeleccionados = [];
        if (! empty($data['es_adicional'])) {
            $nombresSeleccionados = $data['nombre_yape_adicional'] ?? [];
        } else {
            $nombresSeleccionados = $data['nombre_yape'] ?? [];
        }
        if (is_string($nombresSeleccionados)) {
            $nombresSeleccionados = [$nombresSeleccionados];
        }

        // Buscar monto del concepto Yape
        $conceptos = $data['conceptosCredito'] ?? $data['conceptos_credito'] ?? $data['conceptos'] ?? [];
        $yapeMonto = 0.0;
        foreach ($conceptos as $c) {
            if (($c['tipo_concepto'] ?? '') === 'Yape') {
                $yapeMonto = (float) ($c['monto'] ?? 0);
                break;
            }
        }

        // Si hay más de un nombre, exigir distribución y suma exacta
        if (is_array($nombresSeleccionados) && count($nombresSeleccionados) > 1) {
            $dist = $data['distribucion_yape'] ?? [];
            $suma = 0.0;
            if (is_array($dist)) {
                foreach ($dist as $monto) {
                    $suma += (float) $monto;
                }
            }
            if (empty($dist) || abs($suma - $yapeMonto) > 0.01) {
                \Filament\Notifications\Notification::make()
                    ->title('Error de Distribución Yape')
                    ->body('La suma asignada por Nombre Yape debe ser igual al monto del concepto Yape (S/ '.number_format($yapeMonto, 2).').')
                    ->danger()
                    ->duration(5000)
                    ->send();
                $this->halt();
            }
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            // Solo crear el crédito principal, sin manejar yape_clientes aquí
            return parent::handleRecordCreation($data);
        } catch (\DivisionByZeroError $e) {
            throw new \Exception('Error en los cálculos: Verifique los valores ingresados');
        } catch (\Exception $e) {
            throw new \Exception('Error al crear el crédito: '.$e->getMessage());
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Crédito creado exitosamente';
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    private function procesarFotoComprobante($fotoComprobante)
    {
        // Si está vacío, retornar null
        if (empty($fotoComprobante)) {
            return null;
        }

        // Si es un string, ya es la ruta del archivo
        if (is_string($fotoComprobante)) {
            return $fotoComprobante;
        }

        // Si es un array, tomar el primer elemento válido
        if (is_array($fotoComprobante)) {
            // Si el array está vacío, retornar null
            if (empty($fotoComprobante)) {
                return null;
            }

            // Buscar el primer elemento que sea string
            foreach ($fotoComprobante as $elemento) {
                if (is_string($elemento) && ! empty($elemento)) {
                    return $elemento;
                }
            }
        }

        // Si no es string ni array válido, retornar null
        return null;
    }

    protected function afterCreate(): void
    {
        // Guardar los conceptos del repeater manualmente ya que no usamos relationship()
        $conceptosData = $this->data['conceptosCredito'] ?? $this->data['conceptos_credito'] ?? $this->data['conceptos'] ?? [];

        if (empty($conceptosData) || ! is_array($conceptosData)) {
            throw new \Exception('No se registró el detalle de entrega del crédito.');
        }

        foreach ($conceptosData as $conceptoData) {
            \App\Models\ConceptoCredito::create([
                'id_credito' => $this->record->id_credito,
                'tipo_concepto' => $conceptoData['tipo_concepto'] ?? null,
                'monto' => $conceptoData['monto'] ?? 0,
                'foto_comprobante' => $this->procesarFotoComprobante($conceptoData['foto_comprobante'] ?? null),
                /// 'user_id' => auth()->id(),
            ]);
        }

        // Recargar la relación después de crear los conceptos
        try {
            $this->record->load('conceptosCredito');

            foreach ($this->record->conceptosCredito as $concepto) {
                if ($concepto->tipo_concepto === 'Yape') {
                    $nombresSeleccionados = [];
                    if ($this->record->es_adicional) {
                        $nombresSeleccionados = $this->data['nombre_yape_adicional'] ?? [];
                    } else {
                        $nombresSeleccionados = $this->data['nombre_yape'] ?? [];
                    }
                    if (is_string($nombresSeleccionados)) {
                        $nombresSeleccionados = [$nombresSeleccionados];
                    }
                    if (empty($nombresSeleccionados)) {
                        $nombresSeleccionados = [$this->record->cliente->nombre_completo];
                    }

                    $distribucion = $this->data['distribucion_yape'] ?? [];
                    $mapeoDistribucion = [];
                    if (is_array($distribucion)) {
                        foreach ($distribucion as $nombre => $monto) {
                            if (is_string($nombre)) {
                                $mapeoDistribucion[$nombre] = (float) $monto;
                            }
                        }
                    }

                    if (! empty($mapeoDistribucion) && count($nombresSeleccionados) > 1) {
                        $suma = array_sum($mapeoDistribucion);
                        $montoYape = (float) ($concepto->monto ?? 0);
                        if (abs($suma - $montoYape) > 0.01) {
                            \Filament\Notifications\Notification::make()
                                ->title('Advertencia de Distribución')
                                ->body('La suma asignada en la distribución (S/ '.number_format($suma, 2).') no coincide con el monto del concepto Yape (S/ '.number_format($montoYape, 2).'). Se guardará como está.')
                                ->warning()
                                ->send();
                        }
                    }

                    foreach ($nombresSeleccionados as $index => $nombreYape) {
                        $yapeExistente = YapeCliente::where('id_cliente', $this->record->id_cliente)
                            ->where('nombre', $nombreYape)
                            ->whereNull('id_credito')
                            ->first();

                        if (! empty($mapeoDistribucion) && count($nombresSeleccionados) > 1) {
                            $montoAsignado = (float) ($mapeoDistribucion[$nombreYape] ?? 0);
                        } else {
                            $montoAsignado = (count($nombresSeleccionados) === 1)
                                ? (float) ($concepto->monto ?? 0)
                                : ($index === 0 ? (float) ($concepto->monto ?? 0) : 0);
                        }

                        if ($yapeExistente) {
                            $yapeExistente->update([
                                'id_credito' => $this->record->id_credito,
                                'monto' => $montoAsignado,
                                'valor' => $this->record->valor_credito,
                                'entregar' => 0,
                                'user_id' => auth()->id(),
                            ]);
                        } else {
                            YapeCliente::create([
                                'id_cliente' => $this->record->id_cliente,
                                'id_credito' => $this->record->id_credito,
                                'nombre' => $nombreYape,
                                'user_id' => auth()->id(),
                                'monto' => $montoAsignado,
                                'valor' => $this->record->valor_credito,
                                'entregar' => 0,
                            ]);
                        }
                    }
                    break;
                }
            }
        } catch (\Throwable $e) {
        }

        try {
            $clienteNombre = $this->record->cliente?->nombre.' '.$this->record->cliente?->apellido;
            $rutaNombre = $this->record->cliente?->ruta?->nombre ?? 'Ruta desconocida';
            $fechaCredito = $this->record->fecha_credito ? \Carbon\Carbon::parse($this->record->fecha_credito)->format('Y-m-d') : null;

            LogActividad::registrar(
                'Créditos',
                "Registró un nuevo crédito de {$clienteNombre} de la ruta {$rutaNombre}",
                [
                    'credito_id' => $this->record->id_credito,
                    'cliente_id' => $this->record->id_cliente,
                    'valor_credito' => $this->record->valor_credito,
                    'saldo_actual' => $this->record->saldo_actual,
                    'fecha_credito' => $fechaCredito,
                ]
            );
        } catch (\Throwable $e) {
        }

        try {
            \Illuminate\Support\Facades\Session::forget('creditos_cliente_id');
            \Illuminate\Support\Facades\Session::forget('abonos_cliente_id');
            \Illuminate\Support\Facades\Session::forget('abonos_mostrar_creditos');
            \Illuminate\Support\Facades\Session::forget('creditos_mostrar_solo_activos');
        } catch (\Throwable $e) {
        }
    }

    protected function getFormActions(): array
    {
        return [
            $this->getCreateFormAction(),
            $this->getCancelFormAction(),
        ];
    }
}
