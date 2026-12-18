<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Events\AbonoCreated;
use App\Events\AbonoDeleted;
use App\Events\AbonoUpdated;
use App\Events\MovimientoCreated;
use App\Events\MovimientoUpdated;
use App\Events\PlanillaRecaudadorCreated;
use App\Events\PlanillaRecaudadorUpdated;

class Abonos extends Model
{
    use HasFactory;

    protected $table = 'abonos';
    protected $primaryKey = 'id_abono';

    protected $fillable = [
        'client_uuid',
        'id_credito',
        'id_cliente',
        'id_ruta',
        'id_usuario',
        'id_concepto', // Añadido para relación con conceptos
        'id_yape_cliente', // Solo el ID
        'fecha_pago',
        'segunda_fecha',
        'monto_abono',
        'saldo_anterior',
        'saldo_posterior',
        'coordenadas_gps',
        'observaciones',
        'estado',
        'activar_segundo_recorrido',
        'es_devolucion'
    ];

    protected $casts = [
        'fecha_pago' => 'datetime',
        'segunda_fecha' => 'date',
        'monto_abono' => 'decimal:2',
        'saldo_anterior' => 'decimal:2',
        'saldo_posterior' => 'decimal:2',
        'coordenadas_gps' => 'array',
        'estado' => 'boolean',
        'activar_segundo_recorrido' => 'boolean',
        'es_devolucion' => 'boolean'
    ];

    // Eventos del modelo
    protected static function boot()
    {
        parent::boot();

        // Cuando se crea un abono
        static::created(function ($abono) {
            // Aviso de broadcasting DESPUES del commit (`DB::afterCommit`).
            //
            // Si el aviso salia dentro de la transaccion, el dispositivo recibia
            // el evento antes de que el abono existiera de verdad: pedia su
            // sincronizacion incremental, todavia no lo encontraba y adelantaba
            // su marca de fecha; desde entonces el filtro `updated_at >= since`
            // ya no lo devolvia y el abono quedaba saltado (ni reingresando).
            // Emitiendolo despues del commit, el pull inmediato siempre lo ve.
            DB::afterCommit(function () use ($abono) {
                event(new AbonoCreated($abono));
            });
            
            // Disparar evento de movimiento para WebSocket de Ingresos y Gastos
            // Como vista_movimientos ya incluye automáticamente los abonos,
            // solo necesitamos disparar el evento WebSocket
            event(new MovimientoCreated((object) [
                'id' => $abono->id_abono,
                'tipo_movimiento' => 'Abono',
                'fecha' => $abono->fecha_pago,
                'monto' => $abono->monto_abono,
                'concepto' => $abono->concepto->nombre ?? 'Abono',
                'tipo_concepto' => $abono->concepto->tipo ?? 'Ingresos',
                'cliente' => $abono->cliente->nombre ?? 'Cliente',
                'usuario' => $abono->usuario->name ?? 'Usuario',
                'observaciones' => $abono->observaciones
            ]));
            
            // Disparar evento de planilla recaudador
            if ($abono->id_credito) {
                $planillaData = [
                    'id_credito' => $abono->id_credito,
                    'cliente_completo' => $abono->credito->cliente->nombre ?? 'Cliente',
                    'monto_abono' => $abono->monto_abono,
                    'fecha_pago' => $abono->fecha_pago
                ];
                event(new PlanillaRecaudadorCreated($planillaData));
            }
            
            if ($abono->id_credito) {
                $abono->actualizarSegundoRecorridoCredito();
                
                // Resetear el checkbox a false después de crear el abono
                if ($abono->activar_segundo_recorrido) {
                    $abono->activar_segundo_recorrido = false;
                    $abono->saveQuietly(); // Usar saveQuietly para evitar disparar eventos infinitos
                }
            }
        });

        // Al eliminar un abono, la base borra por CASCADA sus comprobantes
        // (`comprobantes_abono`.`id_abono`), pero eso ocurre sin pasar por
        // Eloquent: por eso aqui, ANTES del delete, se borran tambien sus
        // archivos del almacen para que no queden sin referencias.
        static::deleting(function ($abono) {
            $archivos = ComprobanteAbono::withTrashed()
                ->where('id_abono', $abono->id_abono)
                ->pluck('archivo');

            foreach ($archivos as $archivo) {
                if (! empty($archivo)) {
                    Storage::disk('public')->delete($archivo);
                }
            }
        });

        // Al eliminar un abono se avisa al canal de la ruta (DESPUES del commit)
        // para que el web y el aplicativo lo oculten al instante. El dispositivo
        // hace su pull incremental y, como ese id ya no viene en la lista de
        // vigentes, borra el abono de su base local.
        static::deleted(function ($abono) {
            DB::afterCommit(function () use ($abono) {
                event(new AbonoDeleted($abono));
            });
        });

        // Cuando se actualiza un abono
        static::updated(function ($abono) {
            // Aviso de broadcasting DESPUES del commit (mismo motivo que el
            // hook `created`: que el pull inmediato del dispositivo ya vea el
            // cambio y no quede saltado por adelantar su marca de fecha).
            DB::afterCommit(function () use ($abono) {
                event(new AbonoUpdated($abono));
            });
            
            // Disparar evento de movimiento para WebSocket de Ingresos y Gastos
            $movimiento = new \App\Models\Movimiento();
            $movimiento->fill([
                'id' => $abono->id_abono,
                'tipo_movimiento' => 'Abono',
                'fecha' => $abono->fecha_pago,
                'monto' => $abono->monto_abono,
                'concepto' => $abono->concepto->nombre ?? 'Abono',
                'tipo_concepto' => $abono->concepto->tipo ?? 'Ingresos'
            ]);
            event(new MovimientoUpdated($movimiento));
            
            // Disparar evento de planilla recaudador
            if ($abono->id_credito) {
                $planillaData = [
                    'id_credito' => $abono->id_credito,
                    'cliente_completo' => $abono->credito->cliente->nombre ?? 'Cliente',
                    'monto_abono' => $abono->monto_abono,
                    'fecha_pago' => $abono->fecha_pago
                ];
                event(new PlanillaRecaudadorUpdated($planillaData));
            }
            
            if ($abono->id_credito && $abono->wasChanged('activar_segundo_recorrido')) {
                $abono->actualizarSegundoRecorridoCredito();
            }
        });

        // EVENTOS DESHABILITADOS: No actualizar automáticamente el campo 'entregar'
        // El campo 'entregar' ahora representa el monto específico del Yape a entregar
        
        /*
        // Cuando se crea un abono
        static::created(function ($abono) {
            if ($abono->id_yape_cliente) {
                $abono->actualizarEntregarYapeCliente();
            }
        });

        // Cuando se actualiza un abono
        static::updated(function ($abono) {
            if ($abono->id_yape_cliente) {
                $abono->actualizarEntregarYapeCliente();
            }
        });

        // Cuando se elimina un abono
        static::deleted(function ($abono) {
            if ($abono->id_yape_cliente) {
                $abono->actualizarEntregarYapeCliente();
            }
        });
        */
    }

    /**
     * Actualiza el estado de segundo recorrido del crédito asociado
     */
    public function actualizarSegundoRecorridoCredito()
    {
        if ($this->id_credito) {
            // Actualizar el crédito según el estado del checkbox, asegurar valor booleano
            $segundoRecorrido = $this->activar_segundo_recorrido ?? false;
            Creditos::where('id_credito', $this->id_credito)
                ->update(['segundo_recorrido' => $segundoRecorrido]);
        }
    }

    // MÉTODO DESHABILITADO: No actualizar automáticamente el campo 'entregar'
    // El campo 'entregar' ahora representa el monto específico del Yape a entregar
    // y no debe ser sobrescrito con la suma de abonos
    public function actualizarEntregarYapeCliente()
    {
        // Método deshabilitado para preservar el valor original del campo 'entregar'
        // que representa el monto específico del Yape que se debe entregar
        return;
        
        /*
        if ($this->id_yape_cliente) {
            // Solo contar abonos que tienen conceptos de tipo "Yape"
            $totalEntregado = self::where('id_yape_cliente', $this->id_yape_cliente)
                ->whereHas('conceptosabonos', function($query) {
                    $query->where('tipo_concepto', 'Yape');
                })
                ->sum('monto_abono');

            YapeCliente::where('id', $this->id_yape_cliente)
                ->update(['entregar' => $totalEntregado]);
        }
        */
    }

    public function credito()
    {
        return $this->belongsTo(Creditos::class, 'id_credito');
    }

    public function cliente()
    {
        return $this->belongsTo(Clientes::class, 'id_cliente');
    }

    public function ruta()
    {
        return $this->belongsTo(Ruta::class, 'id_ruta');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function concepto()
    {
        return $this->belongsTo(Concepto::class, 'id_concepto');
    }

    // Relación con conceptos de crédito (métodos de pago)
    public function conceptos()
    {
        return $this->hasMany(ConceptoCredito::class, 'id_abono');
    }

    // Relación con conceptos de abono (alternativa)
    public function conceptosabonos()
    {
        return $this->hasMany(ConceptoAbono::class, 'id_abono');
    }

    public function getTotalAbonadoAttribute()
    {
        return $this->conceptos->sum('monto');
    }

    public function getEstaCompletoAttribute()
    {
        // Ahora podemos usar directamente el campo estado booleano
        // o mantener esta lógica si es diferente
        return $this->estado && (abs($this->total_abonado - $this->monto_abono)) < 0.01;
    }

    public function getMetodosPagoAttribute()
    {
        return $this->conceptos->pluck('tipo_concepto')->unique()->implode(', ');
    }

    public static function registrarConConceptos(array $datosAbono, array $conceptos)
    {
        return DB::transaction(function () use ($datosAbono, $conceptos) {
            if (empty($datosAbono['id_credito'])) {
                throw new \Exception('Debe especificar un crédito para el abono');
            }

            // Asegurar que el concepto "Abono" esté asignado
            if (empty($datosAbono['id_concepto'])) {
                $conceptoAbono = Concepto::where('nombre', 'Abono')->first();
                if (!$conceptoAbono) {
                    throw new \Exception('El concepto "Abono" no existe en la base de datos');
                }
                $datosAbono['id_concepto'] = $conceptoAbono->id;
            }

            // Estado por defecto true (completo)
            $datosAbono['estado'] = true;

            $abono = self::create($datosAbono);

            foreach ($conceptos as $concepto) {
                $abono->conceptos()->create($concepto);
            }

            $abono->actualizarSaldos();

            return $abono;
        });
    }

    public function actualizarSaldos()
    {
        $this->saldo_posterior = $this->saldo_anterior - $this->total_abonado;

        // Marcar como completo si el saldo posterior es coherente
        $this->estado = abs($this->saldo_posterior - ($this->saldo_anterior - $this->total_abonado)) < 0.01;

        $this->save();

        $this->credito->actualizarSaldo();
    }

    public static function obtenerHistorialCompleto($creditoId)
    {
        return self::with(['conceptos', 'usuario', 'concepto'])
            ->where('id_credito', $creditoId)
            ->orderBy('fecha_pago', 'desc')
            ->get()
            ->map(function ($abono) {
                return [
                    'fecha' => $abono->fecha_pago->format('d/m/Y'),
                    'hora' => $abono->fecha_pago->format('H:i'),
                    'concepto_principal' => $abono->concepto->nombre ?? 'Abono',
                    'conceptos' => $abono->conceptos->map(function ($concepto) {
                        return [
                            'tipo' => $concepto->tipo_concepto,
                            'monto' => 'S/ ' . number_format($concepto->monto, 2),
                            'comprobante' => $concepto->foto_comprobante
                        ];
                    }),
                    'total' => 'S/ ' . number_format($abono->total_abonado, 2),
                    'saldo' => 'S/ ' . number_format($abono->saldo_posterior, 2),
                    'usuario' => $abono->usuario->name,
                    'completo' => $abono->estado ? 'Sí' : 'No',
                    'gps' => $abono->coordenadas_gps ? '✔' : ''
                ];
            });
    }

    public static function validarMonto($creditoId, $monto)
    {
        $credito = Creditos::findOrFail($creditoId);
        return $monto <= $credito->saldo_actual;
    }

    // Relación con YapeCliente
    public function yapeCliente()
    {
        return $this->belongsTo(\App\Models\YapeCliente::class, 'id_yape_cliente');
    }
}
